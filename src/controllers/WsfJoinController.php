<?php
/**
 * glulando.de — WsfJoinController v1.1 (06.08.2026)
 *
 * Magic-Link-Login fuer Workshop-Teilnehmer.
 *
 *   GET /zugang?t={optin_token}[&to=room|replay|feed]
 *
 * v1.1: + Ziel "replay". Die Replay-/No-Show-Mails
 *       (WebinarEmailService) verlinken auf die Aufzeichnung — auch dieser
 *       Weg soll den Teilnehmer eingeloggt zuruecklassen, damit er nach dem
 *       Anschauen direkt im Feed landet und den Funnel sieht.
 *
 * Der Teilnehmer hat sich ueber das Webinar-Formular angemeldet (Name,
 * E-Mail, Termin) und dabei automatisch einen passwortlosen Community-Zugang
 * bekommen (WsfLeadOnboardService). Dieser Link loggt ihn ein, ohne dass er
 * je ein Passwort setzen muss — genau die zweite Registrierung, die vorher
 * die Huerde war.
 *
 * KEIN ZWEITES AUTH-SYSTEM: es werden exakt dieselben Token erzeugt wie beim
 * normalen Login (Auth::createRefreshTokenWithTtl) und dasselbe
 * Refresh-Cookie gesetzt. Der Access-Token wandert BEWUSST NICHT in die URL —
 * die SPA holt ihn sich beim Laden ueber /auth/refresh aus dem Cookie. So
 * steht kein Token in Browser-History, Referrer oder Server-Logs.
 *
 * SICHERHEIT:
 *  - Nur Rollen 'free'/'member'. Ein Admin, der sich mit seiner eigenen
 *    Adresse zum Webinar anmeldet, darf NIEMALS per Link eingeloggt werden —
 *    sonst waere der 30 Tage gueltige Token ein Admin-Zugang.
 *  - Redirect-Ziel ist auf feste interne Pfade beschraenkt (kein Open Redirect).
 *  - Token ist an genau eine Anmeldung gebunden und laeuft mit ihr ab.
 *
 * BEKANNTE SCHWAECHE (bewusst): Wer die Mail weiterleitet, verschenkt seinen
 * Zugang. Fuer einen Lead-Account vertretbar; sobald jemand ein echtes
 * Passwort setzt, sollte der Link-Login fuer ihn abgeschaltet werden.
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Helpers\AuthCookieHelper;

class WsfJoinController
{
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
            "SELECT r.id, r.user_id, r.webapp_id, r.webinar_id, r.token_expires_at,
                    w.slug AS webinar_slug, w.replay_available
             FROM webinar_registrations r
             LEFT JOIN webinars w ON w.id = r.webinar_id
             WHERE r.optin_token = ? LIMIT 1",
            [$token]
        );
        if (!$reg) { $this->fail('Dieser Link ist nicht gültig.'); return; }

        if (!empty($reg->token_expires_at) && strtotime((string)$reg->token_expires_at) < time()) {
            $this->fail('Dieser Link ist abgelaufen. Melde dich einfach erneut an.');
            return;
        }
        if (empty($reg->user_id)) {
            $this->fail('Zu diesem Link gibt es noch keinen Zugang.');
            return;
        }

        $user = $this->auth->getUserById((int)$reg->user_id);
        if (!$user) { $this->fail('Zugang nicht gefunden.'); return; }

        // Privilegien-Schutz: Link-Login gilt nur fuer Teilnehmer-Accounts.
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
        } catch (\Throwable $e) {
            error_log('[WsfJoin] session prep: ' . $e->getMessage());
        }

        // Gleiche Token wie beim regulaeren Login.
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

        $this->redirect($this->target($reg, $token));
    }

    /** Nur feste interne Ziele — kein Open Redirect. */
    private function target(object $reg, string $token): string
    {
        $host = $this->host((int)$reg->webapp_id);
        $to = strtolower(trim((string)($_GET['to'] ?? 'feed')));
        $slug = preg_replace('/[^a-z0-9\-]/i', '', (string)($reg->webinar_slug ?? ''));

        if ($slug !== '') {
            if ($to === 'room') {
                return "https://{$host}/webinarraum/{$slug}/live?reg={$token}";
            }
            // Replay nur anbieten, wenn das Webinar es erlaubt — sonst wuerde
            // der Teilnehmer auf einer gesperrten Seite landen.
            if ($to === 'replay' && !empty($reg->replay_available)) {
                return "https://{$host}/webinarraum/{$slug}/replay?reg={$token}";
            }
        }
        return "https://{$host}/dashboard";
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

    /** Schlanke Fehlerseite statt JSON — der Link wird im Browser geoeffnet. */
    private function fail(string $msg): void
    {
        http_response_code(400);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow');
        $m = htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
        echo "<!DOCTYPE html><html lang='de'><head><meta charset='utf-8'>"
           . "<meta name='viewport' content='width=device-width,initial-scale=1'>"
           . "<title>Zugang</title></head>"
           . "<body style='margin:0;font-family:-apple-system,BlinkMacSystemFont,sans-serif;background:#f4f4f5;'>"
           . "<div style='max-width:420px;margin:15vh auto;padding:28px 24px;background:#fff;border-radius:12px;text-align:center'>"
           . "<h1 style='font-size:19px;color:#1e293b;margin:0 0 10px'>Zugang nicht möglich</h1>"
           . "<p style='font-size:15px;line-height:1.6;color:#475569;margin:0'>{$m}</p>"
           . "</div></body></html>";
        exit;
    }
}
