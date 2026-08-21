<?php
/**
 * glulando.de — Marketing Consent Controller v1.3
 * v1.3 21.08.2026: PUSH-NACHFASSEN + EHRLICHE PUNKTE-ANZEIGE.
 *       Problem: Das Sheet zeigte "+50" fuer Push, ein "Passt so" setzte
 *       aber newsletter_prompt_seen=1 — auch wenn die Push-Aktivierung im
 *       Browser scheiterte (Permission verweigert, iOS ohne PWA, Prompt
 *       ignoriert). Ergebnis: keine Subscription, keine Punkte, und der
 *       Member wurde nie wieder gefragt. Real: user 409/410 haben
 *       newsletter_optin-Punkte, aber KEINE Zeile in push_subscriptions.
 *       Neu:
 *         - status() liefert mail_active + push_active (Ist-Zustand).
 *           Das Sheet blendet damit erledigte Zeilen aus und zeigt "+X"
 *           nur fuer das, was tatsaechlich noch zu holen ist.
 *         - Fehlt die Push-Subscription, wird nach PUSH_RETRY_DAYS erneut
 *           gefragt — maximal MAX_PUSH_PROMPTS mal (users.push_prompt_count).
 *           Danach ist Ruhe. Die E-Mail-Frage bleibt einmalig wie bisher.
 *         - POSTPONE_DAYS 7 -> 3: Wegklicken heisst wieder "spaeter".
 * v1.2 21.08.2026: Punkte fuer das E-Mail-Opt-in (Earn-Rule
 *       'newsletter_optin', is_once). GET liefert die Punktwerte beider
 *       Regeln, damit das Sheet sie nicht im Frontend duplizieren muss.
 * v1.1 07.08.2026: "Spaeter" ist wirklich "spaeter", nicht "nie".
 *       { postpone: true } merkt nur den Zeitpunkt.
 * v1.0 07.08.2026: Nachgelagertes Newsletter-Opt-in.
 *
 * Hintergrund: Die Newsletter-Checkbox sass frueher im Registrierungs-
 * formular. Mit dem Magic-Link-Zugang fiel sie weg — damit landete kein
 * neuer Member mehr im Autoresponder. Zurueck ins Formular gehoert sie
 * nicht: solche Haekchen druecken die Conversion, vorangekreuzt waeren sie
 * nach DSGVO ohnehin unwirksam. Stattdessen: aktives Opt-in NACHDEM der
 * Member drin ist, mit dokumentierter IP + User-Agent (Art. 7 Abs. 1).
 *
 * Die Punkte sind KEINE Bedingung fuer die Einwilligung — Ablehnen ist
 * gleichwertig moeglich und kostet nichts (Art. 7 Abs. 4).
 * Widerruf laeuft ueber den 1-Klick-Abmeldelink (UnsubscribeService).
 *
 * Endpoints (alle auth-pflichtig):
 *   GET  /api/v1/consent/marketing
 *        -> { show, points_mail, points_push, mail_active, push_active }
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
    private const POSTPONE_DAYS = 3;

    /** v1.3: Abstand, bis wegen fehlender Push-Subscription nachgefasst wird. */
    private const PUSH_RETRY_DAYS = 3;

    /** v1.3: So oft wird wegen Push maximal nachgefasst, dann ist Ruhe. */
    private const MAX_PUSH_PROMPTS = 4;

    /** Earn-Rule fuer das E-Mail-Opt-in (is_once). */
    private const EARN_KEY = 'newsletter_optin';

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/consent/marketing
     *
     * Zwei Gruende, das Sheet zu zeigen:
     *  1. Der Member hat die Frage noch nie beantwortet (wie bisher).
     *  2. v1.3: Push ist trotz frueherer Zusage nicht aktiv — dann wird
     *     begrenzt nachgefasst, damit der angezeigte Bonus auch einloesbar ist.
     */
    public function status(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) Response::error('Nicht autorisiert', 401);

        $userId = (int)$authUser->sub;

        $user = $this->db->queryOne(
            "SELECT newsletter_prompt_seen, role, push_prompt_count, newsletter_prompt_at,
                    (newsletter_prompt_at IS NOT NULL
                     AND newsletter_prompt_at > DATE_SUB(NOW(), INTERVAL ? DAY)) AS snoozed,
                    (newsletter_prompt_at IS NULL
                     OR newsletter_prompt_at <= DATE_SUB(NOW(), INTERVAL ? DAY)) AS push_due
               FROM users WHERE id = ? LIMIT 1",
            [self::POSTPONE_DAYS, self::PUSH_RETRY_DAYS, $userId]
        );
        if (!$user) Response::error('Benutzer nicht gefunden', 404);

        // Admins bekommen das Sheet nicht — es ist ein Member-Feature.
        $isMember = in_array($user->role ?? '', ['free', 'member'], true);

        $webappId   = $this->webappId($userId);
        $mailActive = $this->hasConsent($userId);
        $pushActive = $this->hasPushSub($userId, $webappId);

        $firstAsk = (int)($user->newsletter_prompt_seen ?? 0) === 0
            && (int)($user->snoozed ?? 0) === 0
            && !$mailActive;

        // v1.3: Nachfassen nur wegen Push, begrenzt oft.
        $pushRetry = !$pushActive
            && (int)($user->push_due ?? 0) === 1
            && (int)($user->push_prompt_count ?? 0) < self::MAX_PUSH_PROMPTS;

        $show = $isMember && ($firstAsk || $pushRetry);

        Response::success([
            'show'        => $show,
            'points_mail' => $this->rulePoints($webappId, self::EARN_KEY),
            'points_push' => $this->rulePoints($webappId, 'push_enabled'),
            'mail_active' => $mailActive,
            'push_active' => $pushActive,
        ]);
    }

    /**
     * POST /api/v1/consent/marketing
     * Body: { accepted: true|false } ODER { postpone: true }
     *
     * accepted true/false = Entscheidung -> newsletter_prompt_seen, die
     * E-Mail-Frage kommt nicht wieder. Die Push-Frage haengt allein an der
     * Subscription (siehe status()).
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

        // v1.3: Jede Anzeige, bei der Push noch nicht aktiv war, zaehlt —
        // so laeuft das Nachfassen garantiert aus.
        $this->countPushPrompt($userId);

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
        // in DoubleOptinService::confirmToken(). Fail-silent.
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
     * v1.3: Zaehlt eine Push-Nachfrage, solange keine Subscription existiert.
     * Fail-silent — der Consent-Flow darf daran nie haengen.
     */
    private function countPushPrompt(int $userId): void
    {
        try {
            $webappId = $this->webappId($userId);
            if ($this->hasPushSub($userId, $webappId)) return;
            $this->db->execute(
                "UPDATE users SET push_prompt_count = LEAST(push_prompt_count + 1, 250) WHERE id = ?",
                [$userId]
            );
        } catch (\Throwable $e) {
            error_log('[MarketingConsent] countPushPrompt u#' . $userId . ': ' . $e->getMessage());
        }
    }

    /** v1.3: Existiert serverseitig eine Push-Subscription? */
    private function hasPushSub(int $userId, int $webappId): bool
    {
        if ($userId <= 0) return false;
        try {
            $sql = "SELECT id FROM push_subscriptions WHERE user_id = ?";
            $par = [$userId];
            if ($webappId > 0) { $sql .= " AND webapp_id = ?"; $par[] = $webappId; }
            $row = $this->db->queryOne($sql . " LIMIT 1", $par);
            return (bool)$row;
        } catch (\Throwable $e) {
            // Im Zweifel "vorhanden" annehmen -> lieber nicht nachfassen
            // als bei einem DB-Fehler dauerhaft nerven.
            return true;
        }
    }

    /**
     * Punkte fuer das Opt-in. Die Earn-Rule ist is_once — award() liefert
     * beim zweiten Aufruf null, Doppelvergabe ist ausgeschlossen.
     * Fail-silent: die Einwilligung steht bereits.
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
