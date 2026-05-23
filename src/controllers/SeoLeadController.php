<?php
/**
 * glulando.de — SeoLeadController v1.5
 * v1.5 23.05.2026: Beim DOI-Confirm wird das Freebie (PDF/HTML bzw. Videokurs)
 *       ZUSAETZLICH per Mail im Hintergrund ausgeliefert (sendFreebieMail).
 *       Grund: Member klickt auf der Erfolgsseite oft sofort "Community
 *       beitreten" weiter und haette das PDF sonst nie im Postfach. Mail feuert
 *       nur beim ERSTEN Confirm (im not-confirmed-Block) → kein Doppelversand
 *       bei wiederholtem Link-Klick. Neue Mail-Helfer mailShell()/mailButton().
 * v1.4 23.05.2026: Freebie-Button-Label richtet sich nach der tatsaechlichen
 *       Dateiendung von freebie_ref: .pdf → "PDF herunterladen ↓",
 *       .html/.htm → "Anleitung öffnen ↓" (HTML-Fallback ohne wkhtmltopdf),
 *       video_course → "Zum Videokurs →". Behebt irrefuehrendes "PDF"-Label.
 * v1.3 23.05.2026: Confirm armt die Nurture-Strecke — bei DOI-Bestaetigung
 *       wird nurture_step=0 + nurture_next_at=NOW()+3 Tage gesetzt. Der
 *       SeoNurtureRunner (daily) versendet danach bis zu 10 Mails alle 3 Tage,
 *       jede mit Community-CTA. Stop bei converted_to_user_id oder Abmeldung.
 * v1.2 23.05.2026: Community-Button auf der Confirm-Erfolgsseite haengt jetzt
 *       &src=seo_lead an die /register-URL (Funnel-Brücke + Attribution).
 *       Lead wird NICHT automatisch Member — der aufklaerende, getrackte
 *       KI-Consent-Flow auf /register bleibt Pflicht (DSGVO Art.7/9, EU AI Act
 *       Art.50). E-Mail wird nur vorbefuellt (weniger Reibung).
 * v1.1 23.05.2026: Confirm liefert ZUSÄTZLICH den passenden Freebie-Videokurs
 *       (seo_pages.freebie_course_id -> seo_freebie_courses) neben dem KI-PDF.
 * v1.0: Lead-Opt-in + DOI-Confirm + Freebie-Auslieferung (isoliert vom Signup-DOI).
 *
 * Routen (Router, host-agnostisch — Aufruf von glulando.de):
 *   POST /api/seo-lead          → optin()
 *   GET  /api/seo-lead/confirm  → confirm()  (?token=… → HTML-Erfolgsseite)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\MailService;
use Glulando\Services\AutoresponderService;
use Glulando\Services\SeoFreebieMatchService;

class SeoLeadController
{
    private Database $db;
    private const SEO_WEBAPP_ID = 1;         // Glulando-Community (glulando.de)
    private const TOKEN_TTL_HOURS = 48;
    private const RATE_LIMIT = 5;            // pro IP / Stunde

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /api/seo-lead — Opt-in entgegennehmen, DOI-Mail senden. */
    public function optin(): void
    {
        header('Content-Type: application/json; charset=UTF-8');

        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        // Honeypot: echte Nutzer lassen das Feld leer
        if (!empty($in['company'])) { echo json_encode(['success' => true]); return; }

        $email = strtolower(trim((string)($in['email'] ?? '')));
        $name  = trim((string)($in['name'] ?? ''));
        $name  = $name !== '' ? mb_substr($name, 0, 120) : '';
        $pageId = (int)($in['page_id'] ?? 0);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Bitte gib eine gültige E-Mail-Adresse ein.']);
            return;
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

        // Rate-Limit pro IP
        if ($ip !== '') {
            $rl = $this->db->queryOne(
                "SELECT COUNT(*) AS c FROM seo_leads WHERE ip = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
                [$ip]
            );
            if ($rl && (int)$rl->c >= self::RATE_LIMIT) {
                echo json_encode(['success' => false, 'message' => 'Zu viele Anfragen. Bitte versuche es später erneut.']);
                return;
            }
        }

        // Zugehörige Ratgeber-Seite (für Freebie-Kontext)
        $page = null;
        if ($pageId > 0) {
            $page = $this->db->queryOne(
                "SELECT id, silo, slug, h1, freebie_type, freebie_ref FROM seo_pages WHERE id = ? AND status = 'live'",
                [$pageId]
            );
        }

        $token = bin2hex(random_bytes(20)); // 40 Zeichen
        $this->db->insert(
            "INSERT INTO seo_leads (email, name, seo_page_id, silo, slug, freebie_type, freebie_ref, doi_token, ip, user_agent)
             VALUES (?,?,?,?,?,?,?,?,?,?)",
            [
                $email, $name ?: null,
                $page->id ?? null, $page->silo ?? null, $page->slug ?? null,
                $page->freebie_type ?? 'pdf', $page->freebie_ref ?? null,
                $token, $ip ?: null, $ua ?: null,
            ]
        );

        $this->sendDoiMail($email, $name ?: 'Hallo', $token, $page->h1 ?? null);

        // Generische Erfolgsmeldung — keine Account-Enumeration
        echo json_encode(['success' => true, 'message' => 'Fast geschafft! Bitte bestätige die E-Mail in deinem Postfach.']);
    }

    /** GET /api/seo-lead/confirm?token=… — bestätigen + Freebie ausliefern. */
    public function confirm(): void
    {
        $token = preg_replace('/[^a-f0-9]/', '', (string)($_GET['token'] ?? ''));
        $lead = strlen($token) === 40
            ? $this->db->queryOne("SELECT * FROM seo_leads WHERE doi_token = ?", [$token])
            : null;

        if (!$lead) { $this->renderError('Dieser Bestätigungslink ist ungültig.'); return; }

        // Passenden Freebie-Videokurs der Seite laden (zusätzlich zum PDF).
        // v1.5: vor den Confirm-Block gezogen, damit die Freebie-Mail ihn nutzen kann.
        $course = null;
        if (!empty($lead->seo_page_id)) {
            $pg = $this->db->queryOne("SELECT freebie_course_id FROM seo_pages WHERE id = ?", [$lead->seo_page_id]);
            if ($pg && !empty($pg->freebie_course_id)) {
                try { $course = (new SeoFreebieMatchService())->getCourse((int)$pg->freebie_course_id); }
                catch (\Throwable $e) { error_log('[SeoLead] getCourse failed: ' . $e->getMessage()); }
            }
        }

        // Ablauf prüfen (nur wenn noch nicht bestätigt)
        if (empty($lead->confirmed_at)) {
            $age = time() - strtotime($lead->created_at);
            if ($age > self::TOKEN_TTL_HOURS * 3600) {
                $this->renderError('Dieser Bestätigungslink ist abgelaufen. Fordere das Freebie bitte erneut an.');
                return;
            }
            // v1.3: confirmen + Nurture-Strecke armen (erste Mail in 3 Tagen).
            $this->db->execute(
                "UPDATE seo_leads SET confirmed_at = NOW(), nurture_step = 0, nurture_next_at = DATE_ADD(NOW(), INTERVAL 3 DAY) WHERE id = ?",
                [$lead->id]
            );
            $name = $lead->name ?: 'Hallo';
            try { (new AutoresponderService())->subscribe(self::SEO_WEBAPP_ID, $lead->email, $name); }
            catch (\Throwable $e) { error_log('[SeoLead] subscribe failed: ' . $e->getMessage()); }

            // v1.5: Freebie zusätzlich per Mail im Hintergrund ausliefern — nur beim
            // ERSTEN Confirm, damit Member es auch bei sofortigem Weiterklick erhält.
            try { $this->sendFreebieMail($lead, $course); }
            catch (\Throwable $e) { error_log('[SeoLead] freebie mail failed: ' . $e->getMessage()); }
        }

        $this->renderSuccess($lead, $course);
    }

    // ───────────────────────── Mail ─────────────────────────

    private function sendDoiMail(string $email, string $name, string $token, ?string $pageTitle): void
    {
        $confirmUrl = 'https://glulando.de/api/seo-lead/confirm?token=' . $token;
        $topic = $pageTitle ? (' zum Thema „' . htmlspecialchars($pageTitle, ENT_QUOTES) . '"') : '';
        $body = "<p>Hallo " . htmlspecialchars($name, ENT_QUOTES) . ",</p>"
              . "<p>fast geschafft! Bestätige kurz deine E-Mail-Adresse mit einem Klick — "
              . "danach schalten wir dir dein kostenloses Praxis-Paket{$topic} sofort frei.</p>"
              . $this->mailButton($confirmUrl, 'Jetzt bestätigen &amp; Freebie sichern')
              . "<p style='color:#64748b;font-size:13px;'>Der Link ist 48 Stunden gültig. "
              . "Falls du das nicht angefordert hast, ignoriere diese E-Mail einfach.</p>"
              . "<p style='color:#94a3b8;font-size:12px;'>Impressum: https://glulando.de/legal/impressum</p>";

        try {
            (new MailService())->send($email, $name, 'Bitte bestätige deine E-Mail-Adresse', $this->mailShell($body));
        } catch (\Throwable $e) {
            error_log('[SeoLead] DOI mail failed: ' . $e->getMessage());
        }
    }

    /** v1.5: Liefert das versprochene Freebie per Mail (PDF/HTML + optional Videokurs). */
    private function sendFreebieMail(object $lead, ?object $course = null): void
    {
        $e   = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $ref = trim((string)($lead->freebie_ref ?? ''));
        $hasPdf    = $ref !== '';
        $hasCourse = $course && !empty($course->access_url);
        if (!$hasPdf && !$hasCourse) { return; } // nichts auszuliefern → keine Mail

        $name = $lead->name ?: 'Hallo';
        $buttons = '';

        if ($hasPdf) {
            $url = strpos($ref, 'http') === 0 ? $ref : 'https://glulando.de/' . ltrim($ref, '/');
            if ($lead->freebie_type === 'video_course') {
                $label = 'Zum Videokurs →';
            } elseif (preg_match('/\.html?(\?|$)/i', $ref)) {
                $label = 'Anleitung öffnen ↓';
            } else {
                $label = 'PDF herunterladen ↓';
            }
            $buttons .= $this->mailButton($url, $label);
        }
        if ($hasCourse) {
            $buttons .= $this->mailButton((string)$course->access_url, '🎁 Gratis-Videokurs: ' . $e($course->title));
        }

        $communityUrl = 'https://community.glulando.de/register?email=' . rawurlencode($lead->email) . '&src=seo_lead';
        $buttons .= $this->mailButton($communityUrl, 'Jetzt der Community beitreten', false);

        $body = "<p>Hallo " . $e($name) . ",</p>"
              . "<p>wie versprochen — hier ist dein kostenloses Praxis-Paket. Lade es dir herunter und leg direkt los:</p>"
              . $buttons
              . "<p style='color:#64748b;font-size:13px;margin-top:18px;'>Tipp: In unserer Community bekommst du Schritt-für-Schritt-Hilfe und alle weiteren Vorlagen.</p>"
              . "<p style='color:#94a3b8;font-size:12px;'>Abmelden jederzeit per Link in unseren Mails · Impressum: https://glulando.de/legal/impressum</p>";

        (new MailService())->send($lead->email, $name, 'Dein kostenloses Paket ist da 🎁', $this->mailShell($body));
    }

    /** Einheitlicher CTA-Button für Mails. $label darf bereits escapte HTML-Entities enthalten. */
    private function mailButton(string $url, string $label, bool $primary = true): string
    {
        $bg = $primary ? '#a48530' : '#334155';
        return "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:12px 0;'><tr>"
             . "<td style='background-color:{$bg};border-radius:8px;padding:13px 26px;'>"
             . "<a href='" . htmlspecialchars($url, ENT_QUOTES) . "' style='color:#fff;text-decoration:none;font-weight:700;font-size:15px;'>{$label}</a>"
             . "</td></tr></table>";
    }

    /** Einheitlicher HTML-Rahmen (Header + Card) für alle SEO-Lead-Mails. */
    private function mailShell(string $body): string
    {
        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head>"
             . "<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,sans-serif;'>"
             . "<table role='presentation' width='100%' cellpadding='0' cellspacing='0' style='background:#f4f4f5;padding:32px 16px;'><tr><td align='center'>"
             . "<table role='presentation' width='560' cellpadding='0' cellspacing='0' style='background:#fff;border-radius:8px;overflow:hidden;'>"
             . "<tr><td style='background:#0f0f0f;padding:20px 24px;'><span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span></td></tr>"
             . "<tr><td style='padding:32px 24px;font-size:15px;line-height:1.6;color:#475569;'>{$body}</td></tr>"
             . "</table></td></tr></table></body></html>";
    }

    // ───────────────────────── Views ─────────────────────────

    private function renderSuccess(object $lead, ?object $course = null): void
    {
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

        $freebieBtn = '';
        if (!empty($lead->freebie_ref)) {
            $ref = (string)$lead->freebie_ref;
            // v1.4: Label nach echtem Typ/Endung — kein irrefuehrendes "PDF" bei HTML-Fallback.
            if ($lead->freebie_type === 'video_course') {
                $label = 'Zum Videokurs →';
            } elseif (preg_match('/\.html?(\?|$)/i', $ref)) {
                $label = 'Anleitung öffnen ↓';
            } else {
                $label = 'PDF herunterladen ↓';
            }
            $target = (strpos($ref, 'http') === 0 || $lead->freebie_type === 'video_course') ? ' target="_blank" rel="noopener"' : '';
            $freebieBtn = '<a href="' . $e($ref) . '" class="btn"' . $target . '>' . $label . '</a>';
        }

        $courseBtn = '';
        if ($course && !empty($course->access_url)) {
            $courseBtn = '<a href="' . $e($course->access_url) . '" class="btn" target="_blank" rel="noopener">🎁 Gratis-Videokurs: ' . $e($course->title) . '</a>';
        }

        // v1.2: Funnel-Brücke — E-Mail vorbefüllen + Quelle markieren.
        // KI-Consent wird auf /register weiterhin aktiv abgefragt + getrackt.
        $communityUrl = 'https://community.glulando.de/register?email=' . rawurlencode($lead->email) . '&src=seo_lead';
        $hasFreebie = $freebieBtn !== '' || $courseBtn !== '';

        echo $this->head('Bestätigt — deine Inhalte sind freigeschaltet');
        echo '<body><div class="card">';
        echo '<div class="ok">✓</div>';
        echo '<h1>Geschafft!</h1>';
        echo '<p class="desc">Deine E-Mail ist bestätigt. ' . ($hasFreebie ? 'Hol dir jetzt deine kostenlosen Inhalte — sie sind auch unterwegs in dein Postfach:' : 'Willkommen — schön, dass du dabei bist.') . '</p>';
        echo $freebieBtn;
        echo $courseBtn;
        echo '<a href="' . $e($communityUrl) . '" class="btn btn-2">Jetzt der Community beitreten</a>';
        echo '<p class="foot">Powered by <a href="https://glulando.de">glulando</a></p>';
        echo '</div></body></html>';
    }

    private function renderError(string $msg): void
    {
        echo $this->head('Bestätigung fehlgeschlagen');
        echo '<body><div class="card">';
        echo '<div class="ok" style="color:#ef4444">!</div>';
        echo '<h1>Hoppla</h1>';
        echo '<p class="desc">' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p>';
        echo '<a href="https://glulando.de/ratgeber/" class="btn">Zur Ratgeber-Übersicht</a>';
        echo '<p class="foot">Powered by <a href="https://glulando.de">glulando</a></p>';
        echo '</div></body></html>';
    }

    private function head(string $title): string
    {
        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        if (!headers_sent()) header('Content-Type: text/html; charset=UTF-8');
        return <<<HTML
<!DOCTYPE html><html lang="de"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>{$t}</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,'Inter',sans-serif;background:#0F172A;color:#E2E8F0;min-height:100dvh;display:flex;align-items:center;justify-content:center;padding:24px}
.card{background:#1E293B;border-radius:24px;padding:40px 32px;max-width:420px;width:100%;text-align:center;box-shadow:0 25px 60px rgba(0,0,0,.4)}
.ok{font-size:54px;line-height:1;color:#10b981;font-weight:800;margin-bottom:8px}
h1{font-size:22px;font-weight:800;margin-bottom:10px}
.desc{font-size:14.5px;color:#94A3B8;line-height:1.6;margin-bottom:22px}
.btn{display:block;width:100%;padding:15px;background:#a48530;color:#fff;font-size:16px;font-weight:700;border-radius:14px;text-decoration:none;margin-bottom:12px;transition:transform .15s,opacity .15s}
.btn:hover{opacity:.92;transform:translateY(-1px)}
.btn-2{background:transparent;border:1.5px solid #334155;color:#E2E8F0}
.foot{margin-top:10px;font-size:12px;color:#475569}
.foot a{color:#a48530;text-decoration:none}
@media(max-width:480px){.card{padding:28px 20px;border-radius:20px}h1{font-size:19px}}
</style></head>
HTML;
    }
}
