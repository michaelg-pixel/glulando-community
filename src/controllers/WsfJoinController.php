<?php
/**
 * glulando.de — WsfJoinController v1.7 (07.09.2026)
 *
 * Magic-Link fuer Workshop-Teilnehmer.
 *
 *   GET /zugang?t={optin_token}[&to=room|replay|feed|space|stop][&s={space_id}]
 *
 * v1.7: FIX — Wiederholungs-Anmelder landeten auf "Zu diesem Link gibt es
 *       noch keinen Zugang". Ursache liegt NICHT hier, sondern am UNIQUE-
 *       Index uniq_reg (webinar_id, user_id) auf webinar_registrations:
 *       meldet sich jemand ein ZWEITES Mal zum selben Webinar an, laeuft
 *       WsfLeadOnboardService::linkRegistration() in einen Duplicate-Key,
 *       der dort fail-silent geschluckt wird — die neue Zeile behaelt
 *       user_id = NULL, obwohl der Zugang laengst existiert (der Funnel-Lauf
 *       wird korrekt angelegt, nur der Link war tot). Betraf 28 von 117
 *       Anmeldungen seit 25.08.
 *       Statt den Index zu aendern (er verhindert echte Doppel-Zeilen und
 *       wird vom Runner vorausgesetzt) loest /zugang den User jetzt selbst
 *       auf: user_id, sonst E-Mail + tenant_id der Webapp. Das repariert
 *       Alt- und Neufaelle in einem Schritt. Zurueckgeschrieben wird die
 *       user_id bewusst NICHT — genau daran scheitert der Index ja.
 * v1.6: + Ziel "space" (mit numerischer Space-ID in `s`). Der Hinweis im
 *       Webinarraum-Chat schickt Teilnehmer in den passenden Community-Space
 *       statt nur auf das Dashboard — eine Frage landet damit dort, wo sie
 *       auch beantwortet wird. Umgesetzt ueber den bestehenden Deep-Link
 *       /dashboard?openSpace={id} (community-wa-open-space-from-url.js),
 *       kein neuer Weg. Ohne gueltige ID faellt es auf den Feed zurueck.
 * v1.5: FIX — Teilnehmer landete trotz gesetztem Refresh-Cookie auf /login.
 *       Ursache lag NICHT hier, sondern im SPA-Bootstrap: auth-cross-
 *       subdomain.js loest das Cookie nur ein, wenn location.hash gesetzt
 *       ist (isPublicPage() liefert bei leerem Hash true -> Abbruch) und
 *       startet ausserdem erst nach 500 ms — die SPA hat da laengst nach
 *       /login umgeleitet. Statt am globalen JS zu drehen (betrifft alle
 *       Flows) uebergibt /zugang jetzt selbst: eine schlanke Handoff-Seite
 *       ruft /api/v1/auth/refresh auf, legt gl_token/gl_user ab und leitet
 *       erst danach weiter. Die SPA startet damit bereits angemeldet.
 *       Laeuft immer auf dem ZIEL-Host (localStorage ist origin-gebunden);
 *       weicht der aufgerufene Host ab, wird einmalig dorthin umgeleitet.
 * v1.4.1: Ablauf-Seite verweist auf /login (dort liegt "Passwort vergessen")
 *       statt auf einen geratenen Pfad.
 * v1.4: ROLLENDE GUELTIGKEIT (90 Tage). Jeder erfolgreiche Klick setzt
 *       token_expires_at neu auf jetzt + 90 Tage. Der Link ist damit kein
 *       Wegwerf-Ticket mehr, sondern der dauerhafte Zugang.
 * v1.3: to=feed leitet auf /dashboard?tour=1 — startet die Spotlight-Tour.
 * v1.2: + to=stop — Ausstieg aus dem Funnel. Beendet NUR die Sequenz.
 * v1.1: + Ziel "replay" fuer die Replay-/No-Show-Mails.
 *
 * KEIN ZWEITES AUTH-SYSTEM: dieselben Token wie beim normalen Login
 * (Auth::createRefreshTokenWithTtl) und dasselbe Refresh-Cookie. Der
 * Access-Token wandert BEWUSST NICHT in die URL — er wird erst im Browser
 * ueber /auth/refresh aus dem Cookie geholt. So steht kein Token in
 * Browser-History, Referrer oder Server-Logs.
 *
 * SICHERHEIT:
 *  - Login-Pfad nur fuer Rollen 'free'/'member'.
 *  - Redirect-Ziel auf feste interne Pfade beschraenkt (kein Open Redirect).
 *  - Token an genau eine Anmeldung gebunden, laeuft mit ihr ab.
 *  - v1.7: Der E-Mail-Fallback bleibt an die Anmeldung gebunden — es wird
 *    ausschliesslich die in DIESER Registrierung hinterlegte Adresse und
 *    nur innerhalb des Tenants der zugehoerigen Webapp aufgeloest. Der
 *    Token bleibt damit das einzige Geheimnis; es wird kein Zugang
 *    erreichbar, den dieselbe Zeile nicht ohnehin gewaehrt haette.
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

        // v1.7: email + tenant_id mitladen — Grundlage des Fallbacks unten.
        $reg = $this->db->queryOne(
            "SELECT r.id, r.user_id, r.webapp_id, r.webinar_id, r.email,
                    r.token_expires_at, r.wsf_run_id,
                    w.slug AS webinar_slug, w.replay_available,
                    wa.tenant_id AS tenant_id
             FROM webinar_registrations r
             LEFT JOIN webinars w ON w.id = r.webinar_id
             LEFT JOIN webapps wa ON wa.id = r.webapp_id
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

        $userId = $this->resolveUserId($reg);
        if ($userId <= 0) {
            $this->fail('Zu diesem Link gibt es noch keinen Zugang.');
            return;
        }

        $user = $this->auth->getUserById($userId);
        if (!$user) { $this->fail('Zugang nicht gefunden.'); return; }

        if (!in_array($user->role ?? '', ['free', 'member'], true)) {
            $this->fail('Bitte melde dich wie gewohnt mit deinem Passwort an.');
            return;
        }
        if (($user->status ?? 'active') !== 'active') {
            $this->fail('Dieser Zugang ist nicht aktiv.');
            return;
        }

        // v1.5: localStorage ist origin-gebunden. Weicht der aufgerufene Host
        // vom Ziel-Host ab, wird der Access-Token auf der falschen Domain
        // abgelegt. Deshalb einmalig auf den Ziel-Host umleiten (Guard-Param
        // h=1 verhindert jede Schleife), dort laeuft dann die Handoff-Seite.
        $targetHost = $this->host((int)$reg->webapp_id);
        $currentHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        if (str_contains($currentHost, ':')) { $currentHost = explode(':', $currentHost)[0]; }
        if ($currentHost !== $targetHost && empty($_GET['h'])) {
            // v1.6: Space-ID mitnehmen, sonst geht das Ziel beim Hostwechsel verloren.
            $sp = $this->spaceParam();
            $this->redirect('https://' . $targetHost . '/zugang?t=' . urlencode($token)
                . '&to=' . urlencode($to)
                . ($sp > 0 ? '&s=' . $sp : '')
                . '&h=1');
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

        $this->handoff($this->target($reg, $token, $to), $targetHost);
    }

    /**
     * v1.7: User zur Anmeldung bestimmen.
     *
     * Regelfall ist die verknuepfte user_id. Fehlt sie, liegt fast immer der
     * im Kopf beschriebene Duplicate-Key-Fall vor: der Zugang EXISTIERT, nur
     * die Verknuepfung konnte wegen uniq_reg (webinar_id, user_id) nicht
     * geschrieben werden. Dann wird ueber die in DIESER Zeile gespeicherte
     * Adresse aufgeloest, streng auf den Tenant der zugehoerigen Webapp
     * begrenzt. Kein Zurueckschreiben — daran scheitert der Index.
     */
    private function resolveUserId(object $reg): int
    {
        $uid = (int)($reg->user_id ?? 0);
        if ($uid > 0) return $uid;

        $email = strtolower(trim((string)($reg->email ?? '')));
        $tenantId = (int)($reg->tenant_id ?? 0);
        if ($email === '' || $tenantId <= 0) return 0;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 0;

        try {
            $row = $this->db->queryOne(
                "SELECT id FROM users WHERE email = ? AND tenant_id = ? LIMIT 1",
                [$email, $tenantId]
            );
            return $row ? (int)$row->id : 0;
        } catch (\Throwable $e) {
            error_log('[WsfJoin] resolveUserId: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * v1.5: Uebergabe an die SPA. Loest das Refresh-Cookie im Browser ein und
     * legt gl_token/gl_user ab, BEVOR die App startet — sonst sieht der
     * Bootstrap keinen Access-Token und leitet nach /login um.
     * Kein Token in der URL: der Abruf laeuft ueber das httpOnly-Cookie.
     */
    private function handoff(string $target, string $host): void
    {
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');

        $tJs   = json_encode($target, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $tHtml = htmlspecialchars($target, ENT_QUOTES, 'UTF-8');
        $login = htmlspecialchars('https://' . $host . '/login', ENT_QUOTES, 'UTF-8');

        echo "<!DOCTYPE html><html lang='de'><head><meta charset='utf-8'>"
           . "<meta name='viewport' content='width=device-width,initial-scale=1'>"
           . "<meta name='robots' content='noindex,nofollow'>"
           . "<title>Einen Moment …</title>"
           . "<style>@keyframes gl-spin{to{transform:rotate(360deg)}}"
           . ".gl-s{width:34px;height:34px;margin:0 auto 18px;border:3px solid #e2e8f0;"
           . "border-top-color:#10b981;border-radius:50%;animation:gl-spin .8s linear infinite}"
           . ".gl-b{display:inline-block;margin-top:18px;background:#10b981;color:#fff;padding:13px 28px;"
           . "border-radius:50px;font-weight:700;text-decoration:none;font-size:15px}</style></head>"
           . "<body style='margin:0;font-family:-apple-system,BlinkMacSystemFont,sans-serif;background:#f4f4f5'>"
           . "<div style='max-width:420px;margin:16vh auto;padding:28px 24px;background:#fff;"
           . "border-radius:12px;text-align:center'>"
           . "<div class='gl-s' id='glSpin'></div>"
           . "<p id='glMsg' style='font-size:15px;line-height:1.6;color:#475569;margin:0'>"
           . "Du wirst angemeldet …</p>"
           . "<div id='glFail' style='display:none'>"
           . "<p style='font-size:13.5px;line-height:1.6;color:#94a3b8;margin:12px 0 0'>"
           . "Das hat nicht geklappt. Öffne den Link bitte erneut oder melde dich über die "
           . "Login-Seite an — dort führt „Passwort vergessen\" mit deiner Workshop-Adresse weiter.</p>"
           . "<a class='gl-b' href='{$login}'>Zur Login-Seite</a></div>"
           . "<noscript><p style='font-size:13.5px;color:#94a3b8'>Bitte aktiviere JavaScript.</p>"
           . "<a class='gl-b' href='{$tHtml}'>Weiter zur Community</a></noscript>"
           . "</div><script>(function(){var T={$tJs};"
           . "function fail(){var s=document.getElementById('glSpin');if(s)s.style.display='none';"
           . "var m=document.getElementById('glMsg');if(m)m.style.display='none';"
           . "var f=document.getElementById('glFail');if(f)f.style.display='block';}"
           . "try{fetch('/api/v1/auth/refresh',{method:'POST',"
           . "headers:{'Content-Type':'application/json'},credentials:'include'})"
           . ".then(function(r){return r.ok?r.json():null;}).then(function(d){"
           . "var x=d&&d.data;if(!x||!x.access_token){fail();return;}"
           . "try{localStorage.setItem('gl_token',x.access_token);"
           . "if(x.user)localStorage.setItem('gl_user',JSON.stringify(x.user));"
           . "if(x.refresh_token)localStorage.setItem('gl_refresh',x.refresh_token);}catch(e){}"
           . "location.replace(T);}).catch(function(){fail();});}catch(e){fail();}})();</script>"
           . "</body></html>";
        exit;
    }

    /**
     * v1.4: Abgelaufener Link. Keine Sackgasse: der Teilnehmer hat nie ein
     * Passwort vergeben, deshalb fuehrt der Weg zurueck ueber
     * "Passwort vergessen" auf der Login-Seite.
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

    /** v1.6: Space-ID aus der URL, streng numerisch. 0 = nicht gesetzt. */
    private function spaceParam(): int
    {
        $raw = preg_replace('/[^0-9]/', '', (string)($_GET['s'] ?? ''));
        return $raw === '' ? 0 : (int)$raw;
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

        // v1.6: direkt in den Space. Deep-Link der SPA, ID bleibt numerisch —
        // die Zugriffspruefung macht wie ueberall die App selbst.
        if ($to === 'space') {
            $sp = $this->spaceParam();
            if ($sp > 0) return "https://{$host}/dashboard?openSpace={$sp}";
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
