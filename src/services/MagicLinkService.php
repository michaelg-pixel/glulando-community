<?php
/**
 * glulando.de — Magic Link Service v1.3
 * v1.3 18.08.2026: TTL von 30 Minuten auf 4 Stunden. Grund ist die
 *       Zustellzeit, nicht die Bequemlichkeit: Bei erhoehtem Sendedruck
 *       (Lead-Kampagne an eine kalte Liste) nehmen die Empfaenger-Server
 *       Mails nur noch verzoegert an ("deferred") — beobachtet am 18.08.
 *       mit mehreren Stunden Verzug, unter anderem bei Gmail. Ein Link mit
 *       30 Minuten Laufzeit ist dann bei Ankunft bereits tot, und der
 *       6-stellige Code ebenfalls, weil er an dasselbe expires_at haengt.
 *       Da /login inzwischen auf die Zugangsseite umgeleitet wird, ist das
 *       der Haupt-Login-Weg: ein abgelaufener Link sperrt Mitglieder aus
 *       ihrem bezahlten Zugang aus.
 *       Die Schutzwirkung der kurzen Laufzeit bleibt weitgehend erhalten:
 *       der Token ist weiterhin EINMALIG, wird nur als SHA-256-Hash
 *       gespeichert, jede neue Anforderung entwertet alle aelteren offenen
 *       Tokens, und der Code hat sein Versuchslimit (MAX_ATTEMPTS). Das
 *       Restrisiko einer weitergeleiteten oder in einem geteilten Postfach
 *       liegenden Mail steigt von 30 Minuten auf 4 Stunden — bewusst
 *       abgewogen gegen ausgesperrte Kunden.
 *       Die Mail nennt die Laufzeit jetzt in Stunden statt in Minuten
 *       (formatValidity()), damit Text und Technik nicht auseinanderlaufen.
 * v1.2 08.08.2026: DOKUMENTATIONSPFLICHT. Auf der Zugangsseite steht ueber
 *       dem Button der Hinweis "In dieser Community sind KI-Experten aktiv;
 *       KI-Beitraege sind mit 🤖 gekennzeichnet" — die Kenntnisnahme nach
 *       EU AI Act Art. 50. Angezeigt wurde sie, protokolliert NICHT: im
 *       consent_log landeten beim Magic-Link-Beitritt nur tos, datenschutz
 *       und ggf. marketing_email (beide erst beim DOI-Klick). Im DSGVO-
 *       Nachweis stand deshalb bei jedem so registrierten Mitglied
 *       "KI-Hinweis: nicht akzeptiert", obwohl der Hinweis sehr wohl
 *       angezeigt wurde — ein Nachweisproblem, kein Anzeigefehler.
 *       createMinimalUser() schreibt den Eintrag jetzt im Moment des
 *       Absendens: genau dann stand der Hinweis auf dem Bildschirm.
 *       Fail-silent — die Anmeldung darf hieran nie scheitern.
 * v1.1 07.08.2026: Einloese-URL zeigt auf /verify-email statt /magic. Die
 *       bestehende Standalone-Seite (public/views/verify-email.php v2.0)
 *       loest beide Token-Typen ueber /api/v1/auth/magic/verify ein. Damit
 *       ist KEIN neuer Dispatch-Block in public/index.php noetig — die Datei
 *       bleibt unangetastet (destruktives Ueberschreiben vermieden).
 * v1.0 07.08.2026: Passwortloser Zugang fuer Member.
 *
 * Zwei Faelle, EIN Endpoint (siehe MagicLinkController):
 *  a) E-Mail unbekannt  -> User wird minimal angelegt (nur E-Mail),
 *     danach laeuft der BESTEHENDE Double-Opt-in-Flow (DoubleOptinService).
 *     Kein Duplikat: Consent-Log, Membership, Welcome-Post, Autoresponder
 *     haengen unveraendert an confirmToken().
 *  b) E-Mail bekannt + verifiziert -> Login-Token aus `magic_links`.
 *
 * Sicherheit:
 *  - Token 4 Stunden gueltig (v1.3), EINMALIG, nur als SHA-256-Hash
 *    gespeichert. Die 90 Tage "eingeloggt bleiben" kommen aus dem
 *    Refresh-Cookie, NICHT aus der Token-Laufzeit (ein Dauer-Link in einer
 *    Mail waere ein Generalschluessel: Weiterleitung/geteiltes Postfach =
 *    Fremdzugang).
 *  - 6-stelliger Code als Alternative in derselben Mail. Rettet die Faelle
 *    In-App-Browser (Gmail-App oeffnet eigenen Webview -> Session landet
 *    dort statt im Standardbrowser).
 *  - Rate-Limit: 3 Anforderungen / 15 Min pro Account.
 *  - Zeiten durchgaengig UTC_TIMESTAMP() (Web=Europe/Berlin, Cron=UTC).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MagicLinkService
{
    /** v1.3: 4 Stunden statt 30 Minuten — siehe Kopfkommentar. */
    public const TTL_MINUTES   = 240;
    public const SESSION_DAYS  = 90;
    public const RATE_LIMIT    = 3;
    public const RATE_MINUTES  = 15;
    public const MAX_ATTEMPTS  = 5;

    /** v1.2: Textstand des KI-Hinweises auf der Zugangsseite. */
    public const AI_NOTICE_VERSION = '1.0';

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * v1.3: Laufzeit fuer die Mail lesbar formatieren. Bei 240 Minuten
     * "4 Stunden" statt "240 Minuten" — sonst liest sich der Hinweis wie
     * ein Fehler. Faellt bei krummen Werten auf Minuten zurueck.
     */
    public static function formatValidity(): string
    {
        $m = self::TTL_MINUTES;
        if ($m >= 120 && $m % 60 === 0) {
            return intdiv($m, 60) . ' Stunden';
        }
        if ($m === 60) return '1 Stunde';
        return $m . ' Minuten';
    }

    // ═══ ANFORDERN ═══

    /**
     * Erzeugt einen Login-Token fuer einen bestehenden, verifizierten User
     * und versendet ihn. Rueckgabe: ['ok'=>bool, 'reason'=>string]
     */
    public function sendLoginLink(object $user, int $webappId): array
    {
        if ($this->isRateLimited((int)$user->id)) {
            return ['ok' => false, 'reason' => 'rate_limit'];
        }

        $token = bin2hex(random_bytes(32));
        $code  = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // Aeltere offene Tokens entwerten -> immer nur EIN gueltiger Link.
        $this->db->execute(
            "UPDATE magic_links SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL",
            [(int)$user->id]
        );

        $this->db->insert(
            "INSERT INTO magic_links (user_id, webapp_id, token_hash, code, expires_at, ip_address, created_at)
             VALUES (?, ?, ?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE), ?, UTC_TIMESTAMP())",
            [
                (int)$user->id,
                $webappId,
                hash('sha256', $token),
                $code,
                self::TTL_MINUTES,
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]
        );

        $sent = $this->sendMail($user, $webappId, $token, $code);
        return ['ok' => $sent, 'reason' => $sent ? 'sent' : 'mail_failed'];
    }

    private function isRateLimited(int $userId): bool
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM magic_links
              WHERE user_id = ? AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MINUTE)",
            [$userId, self::RATE_MINUTES]
        );
        return $row && (int)$row->cnt >= self::RATE_LIMIT;
    }

    // ═══ EINLOESEN ═══

    /**
     * Prueft Token ODER Code. Bei Erfolg wird der Eintrag entwertet und der
     * User zurueckgegeben. Kein Treffer -> null (Grund im $reason-Ref).
     */
    public function consume(?string $token, ?string $code, ?string $email, ?string &$reason = null): ?object
    {
        $row = null;

        if ($token !== null && strlen($token) >= 32) {
            $row = $this->db->queryOne(
                "SELECT * FROM magic_links WHERE token_hash = ? LIMIT 1",
                [hash('sha256', $token)]
            );
        } elseif ($code !== null && preg_match('/^\d{6}$/', $code) && $email) {
            // Code nur zusammen mit der E-Mail -> nicht erratbar (6 Stellen
            // allein waeren bei genug Versuchen brute-forcebar).
            $row = $this->db->queryOne(
                "SELECT ml.* FROM magic_links ml
                   JOIN users u ON u.id = ml.user_id
                  WHERE ml.code = ? AND LOWER(u.email) = LOWER(?)
                    AND ml.used_at IS NULL
                  ORDER BY ml.id DESC LIMIT 1",
                [$code, trim($email)]
            );
            // Falscher Code -> Fehlversuch zaehlen. Ab MAX_ATTEMPTS wird der
            // offene Eintrag entwertet. Das ist bei der laengeren Laufzeit
            // (v1.3) noch wichtiger als vorher: der Code steht jetzt 4
            // Stunden statt 30 Minuten zum Durchprobieren bereit.
            if (!$row) $this->registerFailedCode(trim($email));
        }

        if (!$row)                { $reason = 'invalid';  return null; }
        if ($row->used_at)        { $reason = 'used';     return null; }

        $expired = $this->db->queryOne(
            "SELECT (expires_at < UTC_TIMESTAMP()) AS x FROM magic_links WHERE id = ?",
            [(int)$row->id]
        );
        if ($expired && (int)$expired->x === 1) { $reason = 'expired'; return null; }

        $user = $this->db->queryOne(
            "SELECT * FROM users WHERE id = ? LIMIT 1",
            [(int)$row->user_id]
        );
        if (!$user)                       { $reason = 'invalid'; return null; }
        if (($user->status ?? '') !== 'active') { $reason = 'blocked'; return null; }

        $this->db->execute("UPDATE magic_links SET used_at = UTC_TIMESTAMP() WHERE id = ?", [(int)$row->id]);
        $reason = 'ok';
        return $user;
    }

    private function registerFailedCode(string $email): void
    {
        if ($email === '') return;
        try {
            $this->db->execute(
                "UPDATE magic_links ml
                   JOIN users u ON u.id = ml.user_id
                    SET ml.attempts = ml.attempts + 1,
                        ml.used_at  = IF(ml.attempts + 1 >= ?, UTC_TIMESTAMP(), ml.used_at)
                  WHERE LOWER(u.email) = LOWER(?) AND ml.used_at IS NULL",
                [self::MAX_ATTEMPTS, $email]
            );
        } catch (\Throwable $e) {
            error_log('[MagicLink] attempt counter failed: ' . $e->getMessage());
        }
    }

    // ═══ USER MINIMAL ANLEGEN ═══

    /**
     * Legt einen Member nur mit E-Mail an. password bleibt NULL (Spalte ist
     * nullable) -> der Account hat bewusst kein Passwort, bis der Member
     * spaeter eines im Profil setzt. name = E-Mail-Praefix als Platzhalter.
     */
    public function createMinimalUser(string $email, object $webapp, array $utm = []): int
    {
        $local = explode('@', $email)[0];
        $name  = ucfirst(preg_replace('/[._\-\d]+/', ' ', $local));
        $name  = trim($name) !== '' ? mb_substr(trim($name), 0, 100) : 'Mitglied';

        $userId = (int)$this->db->insert(
            "INSERT INTO users
                (tenant_id, email, password, name, first_name, role, access_level, status,
                 email_verified_at, tos_accepted_at, registration_ip, signup_webapp_id,
                 signup_utm_source, signup_utm_medium, signup_utm_campaign, created_at)
             VALUES (?, ?, NULL, ?, ?, 'free', 'free', 'active', NULL, NOW(), ?, ?, ?, ?, ?, NOW())",
            [
                $webapp->tenant_id,
                $email,
                $name,
                $name,
                $_SERVER['REMOTE_ADDR'] ?? null,
                $webapp->id,
                $utm['source'] ?? null,
                $utm['medium'] ?? null,
                $utm['campaign'] ?? null,
            ]
        );

        $this->logAiNotice($userId, (int)$webapp->tenant_id);

        return $userId;
    }

    /**
     * v1.2: Kenntnisnahme des KI-Hinweises (EU AI Act Art. 50) protokollieren.
     * Zeitpunkt ist bewusst das Absenden des Formulars und nicht der spaetere
     * DOI-Klick: der Hinweis stand beim Absenden auf dem Bildschirm, beim
     * Klick in der Mail nicht mehr. AGB/Datenschutz bleiben unveraendert am
     * DOI haengen (DoubleOptinService::confirmToken).
     *
     * Fail-silent: ein fehlgeschlagener Log-Eintrag darf die Anmeldung nicht
     * abbrechen — der Member haette sonst einen Account ohne Zugangs-Mail.
     */
    private function logAiNotice(int $userId, int $tenantId): void
    {
        if ($userId <= 0) return;
        try {
            $this->db->insert(
                "INSERT INTO consent_log
                    (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
                 VALUES (?, ?, 'ai_disclosure', ?, 'accepted', ?, ?)",
                [
                    $userId,
                    $tenantId,
                    self::AI_NOTICE_VERSION,
                    $_SERVER['REMOTE_ADDR'] ?? null,
                    mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
                ]
            );
        } catch (\Throwable $e) {
            error_log('[MagicLink] ai notice log failed u#' . $userId . ': ' . $e->getMessage());
        }
    }

    // ═══ MAIL ═══

    private function sendMail(object $user, int $webappId, string $token, string $code): bool
    {
        $host  = $this->resolveHost($webappId);
        $url   = "https://{$host}/verify-email?token=" . $token;
        $name  = $user->first_name ?: ($user->name ?: 'Mitglied');
        // v1.3: lesbare Laufzeit ("4 Stunden") statt roher Minutenzahl.
        $valid = self::formatValidity();

        $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head>"
              . "<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>"
              . "<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'>"
              . "<tr><td align='center'><table role='presentation' width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;'>"
              . "<tr><td style='background:#0f0f0f;padding:20px 24px;'><span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span></td></tr>"
              . "<tr><td style='padding:32px 24px;'>"
              . "<h1 style='margin:0 0 16px;font-size:22px;color:#1e293b;'>Dein Login-Link</h1>"
              . "<div style='font-size:15px;line-height:1.6;color:#475569;'>"
              . "<p style='margin:0 0 16px;'>Hallo {$name},</p>"
              . "<p style='margin:0 0 8px;'>klicke auf den Button und du bist drin &ndash; ohne Passwort.</p></div>"
              . "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr>"
              . "<td style='background:#4f46e5;border-radius:8px;padding:14px 28px;'>"
              . "<a href='{$url}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Jetzt einloggen</a>"
              . "</td></tr></table>"
              . "<p style='margin:0 0 8px;font-size:14px;color:#475569;text-align:center;'>Button geht nicht? Gib diesen Code auf der Login-Seite ein:</p>"
              . "<p style='margin:0 0 24px;text-align:center;font-family:monospace;font-size:30px;letter-spacing:8px;color:#1e293b;font-weight:700;'>{$code}</p>"
              . "<p style='font-size:13px;line-height:1.5;color:#94a3b8;'>Link und Code sind <strong>{$valid}</strong> g&uuml;ltig und nur einmal verwendbar. "
              . "Falls du das nicht angefordert hast, ignoriere diese E-Mail einfach.</p>"
              . "<p style='font-size:12px;color:#94a3b8;word-break:break-all;'>{$url}</p>"
              . "</td></tr></table></td></tr></table></body></html>";

        try {
            // transaktional (marketing=false) -> laeuft auch bei Newsletter-Abmeldung durch
            return (new MailService())->send($user->email, $name, 'Dein Login-Link fuer glulando', $html);
        } catch (\Throwable $e) {
            error_log('[MagicLink] mail failed u#' . $user->id . ': ' . $e->getMessage());
            return false;
        }
    }

    private function resolveHost(int $webappId): string
    {
        $wa = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        $sub = strtolower(trim((string)($wa->subdomain ?? '')));
        if ($sub === '' || $sub === 'glulando' || $sub === 'www') return 'glulando.de';
        return "{$sub}.glulando.de";
    }
}
