<?php
/**
 * glulando.de — WsfJoinController v1.4.1 (07.08.2026)
 *
 * Magic-Link fuer Workshop-Teilnehmer.
 *
 *   GET /zugang?t={optin_token}[&to=room|replay|feed|stop]
 *
 * v1.4.1: Ablauf-Seite verweist auf /login (dort liegt "Passwort vergessen")
 *       statt auf einen geratenen Pfad. Ein toter Link auf der Ablauf-Seite
 *       waere die zweite Sackgasse hintereinander.
 * v1.4: ROLLENDE GUELTIGKEIT (90 Tage). Jeder erfolgreiche Klick setzt
 *       token_expires_at neu auf jetzt + 90 Tage. Der Link ist damit kein
 *       Wegwerf-Ticket mehr, sondern der dauerhafte Zugang: wer regelmaessig
 *       reinschaut, kommt immer rein; erst nach 90 Tagen ohne jeden Besuch
 *       laeuft er ab. Das loest das Zugangsdaten-Problem ohne Passwort —
 *       der Teilnehmer hat nie eins vergeben, ein zugeschicktes Passwort
 *       waere eine zusaetzliche Huerde und ein Sicherheitsrisiko.
 * v1.3: to=feed leitet auf /dashboard?tour=1 — startet die Spotlight-Tour
 *       (member-onboarding-tour.js) unabhaengig von localStorage und
 *       Checklist-Status. Ohne das Flag stand der Teilnehmer vor einer
 *       fertigen Community, ohne zu wissen, was er tun soll.
 * v1.2: + to=stop — Ausstieg aus dem Funnel. Beendet NUR die Sequenz;
 *       Mitgliedschaft und Zugang bleiben bestehen. Bewusst KEIN Login davor.
 * v1.1: + Ziel "replay" fuer die Replay-/No-Show-Mails.
 *
 * KEIN ZWEITES AUTH-SYSTEM: dieselben Token wie beim normalen Login
 * (Auth::createRefreshTokenWithTtl) und dasselbe Refresh-Cookie. Der
 * Access-Token wandert BEWUSST NICHT in die URL — die SPA holt ihn ueber
 * /auth/refresh aus dem Cookie. So steht kein Token in Browser-History,
 * Referrer oder Server-Logs.
 *
 * SICHERHEIT:
 *  - Login-Pfad nur fuer Rollen 'free'/'member'. Ein Admin, der sich mit
 *    seiner eigenen Adresse zum Webinar anmeldet, darf NIEMALS per Link
 *    eingeloggt werden — sonst waere der Token ein Admin-Zugang.
 *  - Redirect-Ziel auf feste interne Pfade beschraenkt (kein Open Redirect).
 *  - Token an genau eine Anmeldung gebunden, laeuft mit ihr ab.
 *
 * BEKANNTE SCHWAECHE (bewusst): Wer die Mail weiterleitet, verschenkt seinen
 * Zugang. Fuer einen Lead-Account vertretbar.
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Helpers\AuthCookieHelper;
use Glulando\Services\WsfRunService;

class WsfJoinController
{
    /** Rollende Gueltigkeit des Zugangslinks in Tagen. */
    private const TOKEN_DAYS = 90;

    private Database $db;
    private Auth $auth;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->auth = new Auth();
    }

    public function start(array $params = []): void
    {
        $token = preg_replace('/[^a-f0-9]/i', '', (string)($_GET['t'] ?? ''));
        if ($token === '' || strlen($token) < 16) { $this->fail('Link unvollständig.'); return; }

        $reg = $this->db->queryOne(
            "SELECT r.id, r.user_id, r.webapp_id, r.webinar_id, r.token_expires_at, r.wsf_run_id,
                    w.slug AS webinar_slug, w.replay_available
             FROM webinar_registrations r
             LEFT JOIN webinars w ON w.id = r.webinar_id
             WHERE r.optin_token = ? LIMIT 1",
            [$token]
        );
        if (!$reg) { $this->fail('Dieser Link ist nicht gültig.'); return; }

        $to = strtolower(trim((string)($_GET['to'] ?? 'feed')));

        // v1.2: Ausstieg zuerst — bewusst OHNE Login und ohne Ablauf-Pruefung.
        // Ein abgelaufener Token darf niemanden daran hindern auszusteigen.
        if ($to === 'stop') { $this->stopFunnel($reg); return; }

        if (!empty($reg->token_expires_at) && strtotime((string)$reg->token_expires_at) < time()) {
            $this->expired($reg);
            return;
        }
        if (empty($reg->user_id)) {
            $this->fail('Zu diesem Link gibt es noch keinen Zugang.');
            return;
        }

        $user = $this->auth->getUserById((int)$reg->user_id);
        if (!$user) { $this->fail('Zugang nicht gefunden.'); return; }

        if (!in_array($user->role ?? '', ['free', 'member'], true)) {
            $this->fail('Bitte melde dich wie gewohnt mit deinem Passwort an.');
            return;
        }
        if (($user->status ?? 'active') !== 'active') {
            $this->fail('Dieser Zugang ist nicht aktiv.');
            return;
        }

        // Erster Klick bestaetigt die Adresse (der Link kam per Mail dorthin).
        if (empty($user->email_verified_at)) {
            try { $this->db->execute("UPDATE users SET email_verified_at = NOW() WHERE id = ?", [$user->id]); }
            catch (\Throwable $e) { error_log('[WsfJoin] verify: ' . $e->getMessage()); }
        }

        try {
            $this->db->execute("UPDATE users SET last_login_at = NOW(), active_webapp_id = ? WHERE id = ?", [(int)$reg->webapp_id, $user->id]);
            $this->db->execute(
                "INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at)
                 VALUES (?, ?, 'member', NOW())
                 ON DUPLICATE KEY UPDATE role = IF(role='moderator','moderator',role)",
                [$user->id, (int)$reg->webapp_id]
            );
            // v1.4: rollende Gueltigkeit — jeder Besuch verlaengert den Zugang.
            $this->db->execute(
                "UPDATE webinar_registrations
                 SET token_expires_at = DATE_ADD(NOW(), INTERVAL " . self::TOKEN_DAYS . " DAY)
                 WHERE id = ?",
                [(int)$reg->id]
            );
        } catch (\Throwable $e) {
            error_log('[WsfJoin] session prep: ' . $e->getMessage());
        }

        try {
            $config = require __DIR__ . '/../config/auth.php';
            $ttl = (int)($config['jwt']['remember_me_ttl'] ?? 2592000);
            $refresh = $this->auth->createRefreshTokenWithTtl($user->id, $ttl);
            AuthCookieHelper::setRefreshCookie($refresh, $ttl);
        } catch (\Throwable $e) {
            error_log('[WsfJoin] token: ' . $e->getMessage());
            $this->fail('Anmeldung fehlgeschlagen. Bitte versuche es erneut.');
            return;
        }

        $this->redirect($this->target($reg, $token, $to));
    }

    /**
     * v1.4: Abgelaufener Link. Keine Sackgasse: der Teilnehmer hat nie ein
     * Passwort vergeben, deshalb fuehrt der Weg zurueck ueber
     * "Passwort vergessen" auf der Login-Seite — mit derselben Adresse,
     * mit der er sich zum Workshop angemeldet hat.
     */
    private function expired(object $reg): void
    {
        $host = $this->host((int)$reg->webapp_id);
        $this->page(
            'Dein Zugangslink ist abgelaufen',
            'Zugangslinks gelten ' . self::TOKEN_DAYS . ' Tage ab deinem letzten Besuch.',
            'Dein Konto besteht weiter. Wähle auf der Login-Seite „Passwort vergessen" und gib die Adresse ein, mit der du dich zum Workshop angemeldet hast — danach kommst du jederzeit normal rein.',
            'https://' . $host . '/login',
            'Zur Login-Seite'
        );
    }

    /**
     * v1.2: Funnel beenden. Nur die Sequenz — Mitgliedschaft und Zugang
     * bleiben unangetastet. Idempotent: mehrfaches Klicken ist harmlos.
     */
    private function stopFunnel(object $reg): void
    {
        $runId = (int)($reg->wsf_run_id ?? 0);
        if ($runId > 0) {
            try { (new WsfRunService())->cancel($runId); }
            catch (\Throwable $e) { error_log('[WsfJoin] stop: ' . $e->getMessage()); }
        }
        $host = $this->host((int)$reg->webapp_id);
        $this->page(
            'Abgemeldet',
            'Du bekommst keine weiteren Beiträge zu diesem Workshop.',
            'Dein Community-Zugang bleibt bestehen — du kannst jederzeit weiter mitlesen.',
            'https://' . $host . '/dashboard',
            'Zur Community'
        );
    }

    /** Nur feste interne Ziele — kein Open Redirect. */
    private function target(object $reg, string $token, string $to): string
    {
        $host = $this->host((int)$reg->webapp_id);
        $slug = preg_replace('/[^a-z0-9\-]/i', '', (string)($reg->webinar_slug ?? ''));

        if ($slug !== '') {
            if ($to === 'room') {
                return "https://{$host}/webinarraum/{$slug}/live?reg={$token}";
            }
            // Replay nur anbieten, wenn das Webinar es erlaubt — sonst landet
            // der Teilnehmer auf einer gesperrten Seite.
            if ($to === 'replay' && !empty($reg->replay_available)) {
                return "https://{$host}/webinarraum/{$slug}/replay?reg={$token}";
            }
        }
        // v1.3: tour=1 -> Spotlight-Tour startet garantiert (siehe Kopf).
        return "https://{$host}/dashboard?tour=1";
    }

    private function host(int $webappId): string
    {
        $wa = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        $sub = strtolower(trim((string)($wa->subdomain ?? '')));
        return ($sub === '' || $sub === 'glulando' || $sub === 'www') ? 'glulando.de' : "{$sub}.glulando.de";
    }

    private function redirect(string $url): void
    {
        header('Location: ' . $url, true, 302);
        header('X-Robots-Tag: noindex, nofollow');
        exit;
    }

    private function fail(string $msg): void
    {
        $this->page('Zugang nicht möglich', $msg, '', '', '', 400);
    }

    /** Schlanke, mobil-optimierte Seite — der Link wird im Browser geoeffnet. */
    private function page(string $title, string $text, string $sub = '', string $btnUrl = '', string $btnText = '', int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow');
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $btn = ($btnUrl !== '' && $btnText !== '')
            ? "<a href='{$e($btnUrl)}' style='display:inline-block;margin-top:20px;background:#10b981;color:#fff;"
              . "padding:13px 28px;border-radius:50px;font-weight:700;text-decoration:none;font-size:15px'>{$e($btnText)}</a>"
            : '';
        $subHtml = $sub !== ''
            ? "<p style='font-size:13.5px;line-height:1.6;color:#94a3b8;margin:12px 0 0'>{$e($sub)}</p>"
            : '';
        echo "<!DOCTYPE html><html lang='de'><head><meta charset='utf-8'>"
           . "<meta name='viewport' content='width=device-width,initial-scale=1'>"
           . "<title>" . $e($title) . "</title></head>"
           . "<body style='margin:0;font-family:-apple-system,BlinkMacSystemFont,sans-serif;background:#f4f4f5'>"
           . "<div style='max-width:420px;margin:14vh auto;padding:28px 24px;background:#fff;border-radius:12px;text-align:center'>"
           . "<h1 style='font-size:19px;color:#1e293b;margin:0 0 10px'>" . $e($title) . "</h1>"
           . "<p style='font-size:15px;line-height:1.6;color:#475569;margin:0'>" . $e($text) . "</p>"
           . $subHtml . $btn
           . "</div></body></html>";
        exit;
    }
}
