<?php
/**
 * glulando.de — Marketing Consent Controller v1.1
 * v1.1 07.08.2026: "Spaeter" ist jetzt wirklich "spaeter", nicht "nie".
 *       Bisher setzte auch das Wegtippen newsletter_prompt_seen=1 — der
 *       Member wurde nie wieder gefragt, obwohl er sich gar nicht entschieden
 *       hatte. Jetzt: { postpone: true } merkt nur den Zeitpunkt, nach
 *       POSTPONE_DAYS wird erneut gefragt. Endgueltig ist die Sache erst,
 *       wenn der Member aktiv zugestimmt oder abgelehnt hat.
 * v1.0 07.08.2026: Nachgelagertes Newsletter-Opt-in.
 *
 * Hintergrund: Die Newsletter-Checkbox sass frueher im Registrierungs-
 * formular. Mit dem Magic-Link-Zugang (ein Feld, keine Checkboxen) fiel sie
 * weg — damit landete kein neuer Member mehr im Autoresponder. Zurueck ins
 * Formular gehoert sie nicht: genau solche Haekchen druecken die Conversion,
 * und ein vorangekreuztes Kaestchen waere nach DSGVO ohnehin unwirksam.
 *
 * Stattdessen wird die Einwilligung eingeholt, NACHDEM der Member drin ist
 * und Wert gesehen hat — als wegklickbare Karte im Feed. Das ist ein aktives
 * Opt-in mit dokumentierter IP + User-Agent (Art. 7 Abs. 1 DSGVO).
 *
 * Widerruf laeuft ueber den 1-Klick-Abmeldelink, der ohnehin in jeder Mail
 * steht (UnsubscribeService, RFC 8058) — dafuer braucht es keinen zweiten
 * Schalter im Profil. Seit UnsubscribeService v1.1 wird auch der Widerruf
 * im consent_log protokolliert.
 *
 * Endpoints (alle auth-pflichtig):
 *   GET  /api/v1/consent/marketing  -> { show: bool }
 *   POST /api/v1/consent/marketing  -> { accepted: bool } | { postpone: true }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AutoresponderService;

class MarketingConsentController
{
    private Database $db;

    private const CONSENT_VERSION = '1.0';

    /** Nach einem "Spaeter" wird erst nach dieser Frist erneut gefragt. */
    private const POSTPONE_DAYS = 7;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/consent/marketing
     * Zeigt die Karte nur, wenn der Member sie noch nie beantwortet hat und
     * noch keine Marketing-Einwilligung vorliegt.
     */
    public function status(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) Response::error('Nicht autorisiert', 401);

        $userId = (int)$authUser->sub;

        $user = $this->db->queryOne(
            "SELECT newsletter_prompt_seen, role,
                    (newsletter_prompt_at IS NOT NULL
                     AND newsletter_prompt_at > DATE_SUB(NOW(), INTERVAL ? DAY)) AS snoozed
               FROM users WHERE id = ? LIMIT 1",
            [self::POSTPONE_DAYS, $userId]
        );
        if (!$user) Response::error('Benutzer nicht gefunden', 404);

        // Admins bekommen die Karte nicht — sie ist ein Member-Feature.
        $isMember = in_array($user->role ?? '', ['free', 'member'], true);

        $show = $isMember
            && (int)($user->newsletter_prompt_seen ?? 0) === 0
            && (int)($user->snoozed ?? 0) === 0
            && !$this->hasConsent($userId);

        Response::success(['show' => $show]);
    }

    /**
     * POST /api/v1/consent/marketing
     * Body: { accepted: true|false } ODER { postpone: true }
     *
     * accepted true/false = Entscheidung -> newsletter_prompt_seen, nie wieder.
     * postpone = keine Entscheidung -> nur Zeitpunkt merken, nach
     * POSTPONE_DAYS wird erneut gefragt.
     *
     * Ein "Nein" wird bewusst NICHT als revoked protokolliert: es gab nie
     * eine Einwilligung, die widerrufen werden koennte.
     */
    public function submit(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) Response::error('Nicht autorisiert', 401);

        $input    = json_decode(file_get_contents('php://input'), true) ?: [];
        $accepted = !empty($input['accepted']);
        $postpone = !empty($input['postpone']);
        $userId   = (int)$authUser->sub;

        $user = $this->db->queryOne(
            "SELECT id, tenant_id, email, first_name, name, role FROM users WHERE id = ? LIMIT 1",
            [$userId]
        );
        if (!$user) Response::error('Benutzer nicht gefunden', 404);

        // v1.1: "Spaeter" — keine Entscheidung, nur vertagen.
        if ($postpone) {
            $this->db->execute(
                "UPDATE users SET newsletter_prompt_at = NOW() WHERE id = ?",
                [$userId]
            );
            Response::success(['postponed' => true, 'days' => self::POSTPONE_DAYS], 'Wir fragen sp&#xE4;ter nochmal.');
        }

        $this->db->execute(
            "UPDATE users SET newsletter_prompt_seen = 1, newsletter_prompt_at = NOW() WHERE id = ?",
            [$userId]
        );

        if (!$accepted) {
            Response::success(['subscribed' => false], 'Alles klar, wir melden uns nicht per E-Mail.');
        }

        // Doppelte Einwilligung vermeiden (Karte zweimal abgeschickt).
        if ($this->hasConsent($userId)) {
            Response::success(['subscribed' => true], 'Du bist bereits angemeldet.');
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        $this->db->insert(
            "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
             VALUES (?, ?, 'marketing_email', ?, 'accepted', ?, ?)",
            [$userId, $user->tenant_id, self::CONSENT_VERSION, $ip, $ua]
        );

        // Autoresponder-Push (Quentn/KlickTipp/Brevo/...) — identisch zum Pfad
        // in DoubleOptinService::confirmToken(). Fail-silent: die Einwilligung
        // ist protokolliert, auch wenn der externe Dienst gerade klemmt.
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($webappId > 0) {
            try {
                $name = $user->first_name ?: ($user->name ?: 'Mitglied');
                (new AutoresponderService())->subscribe($webappId, (string)$user->email, $name);
            } catch (\Throwable $e) {
                error_log('[MarketingConsent] autoresponder failed u#' . $userId . ': ' . $e->getMessage());
            }
        }

        Response::success(['subscribed' => true], 'Danke! Du bekommst ab jetzt unsere Tipps per E-Mail.');
    }

    // ═══ PRIVATE ═══

    private function hasConsent(int $userId): bool
    {
        if ($userId <= 0) return false;
        try {
            $row = $this->db->queryOne(
                "SELECT action FROM consent_log
                  WHERE user_id = ? AND consent_type = 'marketing_email'
                  ORDER BY id DESC LIMIT 1",
                [$userId]
            );
            return $row && ($row->action ?? '') === 'accepted';
        } catch (\Throwable $e) {
            error_log('[MarketingConsent] check failed u#' . $userId . ': ' . $e->getMessage());
            return false;
        }
    }
}
