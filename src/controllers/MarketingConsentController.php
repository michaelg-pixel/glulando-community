<?php
/**
 * glulando.de — Marketing Consent Controller v1.2
 * v1.2 21.08.2026: PUNKTE FUER DAS E-MAIL-OPT-IN.
 *       Das Bottom-Sheet fragt Push UND E-Mail in einem Zug ab. Push wird seit
 *       jeher belohnt (Earn-Rule 'push_enabled'), E-Mail bisher nicht — die
 *       zweite Zeile im selben Sheet stand also ohne jeden Anreiz da, obwohl
 *       sie fuer den Autoresponder die wertvollere ist.
 *       Neu: Earn-Rule 'newsletter_optin' (is_once) wird bei 'accepted'
 *       vergeben. GET liefert zusaetzlich die Punktwerte beider Regeln,
 *       damit das Sheet "+X Punkte" anzeigen kann, ohne die Zahlen im
 *       Frontend zu duplizieren.
 *       Fail-silent: die Einwilligung darf nie an der Gamification scheitern.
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
 * und Wert gesehen hat — als wegklickbares Sheet. Das ist ein aktives
 * Opt-in mit dokumentierter IP + User-Agent (Art. 7 Abs. 1 DSGVO).
 *
 * Die Punkte sind KEINE Bedingung fuer die Einwilligung — Ablehnen ist
 * gleichwertig moeglich und kostet nichts. Ein Bonus fuer eine freiwillige
 * Zusatzhandlung ist zulaessig (kein Kopplungsverbot-Verstoss, Art. 7 Abs. 4).
 *
 * Widerruf laeuft ueber den 1-Klick-Abmeldelink, der ohnehin in jeder Mail
 * steht (UnsubscribeService, RFC 8058).
 *
 * Endpoints (alle auth-pflichtig):
 *   GET  /api/v1/consent/marketing  -> { show, points_mail, points_push }
 *   POST /api/v1/consent/marketing  -> { accepted: bool } | { postpone: true }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AutoresponderService;
use Glulando\Services\GamificationService;

class MarketingConsentController
{
    private Database $db;

    private const CONSENT_VERSION = '1.0';

    /** Nach einem "Spaeter" wird erst nach dieser Frist erneut gefragt. */
    private const POSTPONE_DAYS = 7;

    /** Earn-Rule fuer das E-Mail-Opt-in (is_once). */
    private const EARN_KEY = 'newsletter_optin';

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/consent/marketing
     * Zeigt das Sheet nur, wenn der Member es noch nie beantwortet hat und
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

        // Admins bekommen das Sheet nicht — es ist ein Member-Feature.
        $isMember = in_array($user->role ?? '', ['free', 'member'], true);

        $show = $isMember
            && (int)($user->newsletter_prompt_seen ?? 0) === 0
            && (int)($user->snoozed ?? 0) === 0
            && !$this->hasConsent($userId);

        $webappId = $this->webappId($userId);

        Response::success([
            'show'        => $show,
            'points_mail' => $this->rulePoints($webappId, self::EARN_KEY),
            'points_push' => $this->rulePoints($webappId, 'push_enabled'),
        ]);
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

        // Doppelte Einwilligung vermeiden (Sheet zweimal abgeschickt).
        // Punkte trotzdem pruefen: die Earn-Rule ist is_once, ein zweiter
        // Aufruf vergibt nichts — aber wer beim ersten Mal vor dem
        // Gamification-Teil abgebrochen ist, bekommt sie hier nachtraeglich.
        if ($this->hasConsent($userId)) {
            $pts = $this->awardPoints($userId);
            Response::success(['subscribed' => true, 'points' => $pts], 'Du bist bereits angemeldet.');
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
        $webappId = $this->webappId($userId);
        if ($webappId > 0) {
            try {
                $name = $user->first_name ?: ($user->name ?: 'Mitglied');
                (new AutoresponderService())->subscribe($webappId, (string)$user->email, $name);
            } catch (\Throwable $e) {
                error_log('[MarketingConsent] autoresponder failed u#' . $userId . ': ' . $e->getMessage());
            }
        }

        $points = $this->awardPoints($userId);

        Response::success(
            ['subscribed' => true, 'points' => $points],
            'Danke! Du bekommst ab jetzt unsere Tipps per E-Mail.'
        );
    }

    // ═══ PRIVATE ═══

    /**
     * Punkte fuer das Opt-in. Die Earn-Rule ist is_once — award() liefert
     * beim zweiten Aufruf null, Doppelvergabe ist damit ausgeschlossen.
     * Fail-silent: die Einwilligung steht bereits, daran darf die Antwort
     * nicht mehr scheitern.
     */
    private function awardPoints(int $userId): int
    {
        try {
            $webappId = $this->webappId($userId);
            if ($webappId <= 0) return 0;
            $res = (new GamificationService())->award($webappId, $userId, self::EARN_KEY);
            return (int)($res['points'] ?? 0);
        } catch (\Throwable $e) {
            error_log('[MarketingConsent] award failed u#' . $userId . ': ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * WebApp des Members. $GLOBALS['webapp_id'] ist nicht auf jedem Pfad
     * gesetzt (Subdomain-abhaengig), deshalb Fallback ueber tenant_id.
     */
    private function webappId(int $userId): int
    {
        $id = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($id > 0) return $id;
        try {
            $row = $this->db->queryOne(
                "SELECT w.id FROM webapps w
                   JOIN users u ON u.tenant_id = w.tenant_id
                  WHERE u.id = ? AND w.status = 'active'
                  ORDER BY w.id ASC LIMIT 1",
                [$userId]
            );
            return (int)($row->id ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Punktwert einer Earn-Rule (webapp-spezifisch, sonst global). */
    private function rulePoints(int $webappId, string $key): int
    {
        try {
            $row = $this->db->queryOne(
                "SELECT points FROM gamification_earn_rules
                  WHERE action_key = ? AND (webapp_id = ? OR webapp_id = 0) AND status = 'active'
                  ORDER BY webapp_id DESC LIMIT 1",
                [$key, $webappId]
            );
            return (int)($row->points ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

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
