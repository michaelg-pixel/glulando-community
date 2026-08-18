<?php
/**
 * glulando.de — Double Opt-in Service v1.8
 * v1.8 18.08.2026: FEHLERGRUND DURCHREICHEN. sendVerificationEmail() lieferte
 *       nur true/false. Der Klartext-Grund eines Fehlschlags steckte in der
 *       gekapselten MailService-Instanz ($this->mail) und war von aussen nicht
 *       erreichbar — Aufrufer wie MagicLinkController konnten also nur
 *       protokollieren DASS es schiefging, nicht WARUM. Genau daran hing am
 *       18.08. die Suche nach der ausgebliebenen Empfehlungs-Opt-in-Mail.
 *       Neu:
 *         - lastMailError(): Klartext von MailService v3.1 (getLastError),
 *           plus eigener Grund, wenn der Versand gar nicht erst startete
 *           (User weg / kein Token).
 *         - resend() gibt bei Mail-Fehlschlag 'reason' => 'mail_failed'
 *           zurueck; vorher kam nur ['ok'=>false] ohne jede Erklaerung.
 *       Signaturen und Verhalten sonst unveraendert — reine Diagnose.
 * v1.7 24.07.2026: BUGFIX Willkommens-Post — falscher Name im Text.
 *       postWelcomeGreeting() setzte display_name_override korrekt aus der DB
 *       (fake_community_members #418), im Post-TEXT stand der Vorname aber
 *       hartcodiert als "Sandra". Persona #418 wurde zwischenzeitlich in
 *       "Petra Lindemann" umbenannt -> Post erschien unter "Petra Lindemann",
 *       im Text stellte sie sich aber als "Sandra" vor. Betraf alle
 *       Willkommens-Posts (bestaetigt: Posts 3407, 3490, 3492, 3495).
 *       Fix: Vorname wird jetzt aus $fm->display_name abgeleitet — Name im
 *       Text und Autorenzeile koennen nicht mehr auseinanderlaufen, auch
 *       wenn die Persona erneut umbenannt wird. Fallback auf einen neutralen
 *       Satz ohne Namen, falls display_name leer ist.
 *       Nur der Content-Aufbau geaendert, keine Logik/Query sonst.
 * v1.6 26.06.2026: confirmToken() postet jetzt EINMALIG einen persoenlichen
 *       KI-Begruessungs-Post (fake_member 418) in die Vorstellungsrunde
 *       (space 59) der Plattform-Community (webapp_id=1).
 *       Grund: Daten zeigten, dass neue Member beim Eintritt von NICHTS
 *       empfangen wurden (Welcome-Mail/DM/KI-Post ueber Versionen entfernt,
 *       Welcome-Popup feuerte frontendseitig unzuverlaessig -> alle 53 hatten
 *       member_welcome_seen=0). Der Post stellt eine konkrete Frage und
 *       aktiviert so neue Member. Idempotent ueber metadata.welcome_for_user_id,
 *       fail-silent. NUR webapp_id=1 (Tenant-Communities unberuehrt).
 * v1.5 16.06.2026: Tote Credits-Inserts in confirmToken() entfernt
 *       (user_credits + credit_transactions "10 Gratis-Credits"). Kein
 *       Credits-Modell mehr in Lite. Membership, members_count und
 *       user_intent_profiles bleiben unveraendert.
 * v1.4 16.06.2026: confirmToken() versendet nach erfolgreicher Verifikation
 *       zusaetzlich eine transaktionale Willkommens-Mail mit dynamischem
 *       Login-Link je Community (webapps.subdomain -> {sub}.glulando.de/login).
 *       Grund: Member kommt per DOI sofort rein, vergisst aber spaeter den
 *       Login-Link. Fail-silent — die Verifikation darf nie scheitern.
 * v1.3 13.06.2026: confirmToken() — Autoresponder-Push jetzt NUR mit
 *       dokumentierter Marketing-Einwilligung (consent_log
 *       consent_type='marketing_email'). Vorher wurde JEDER verifizierte
 *       Member an den externen Autoresponder des Admins uebergeben, auch
 *       ohne Newsletter-Opt-in — DSGVO-kritisch. Member ohne Opt-in landen
 *       weiterhin in der Community, aber NICHT im Marketing-Autoresponder.
 *       (Der separate transaktionale Mailjet-Contact-Sync im
 *       EmailVerifyController bleibt unveraendert.)
 * v1.2 05.05.2026: sendWelcome()-Aufruf ENTFERNT (Lite-Cleanup).
 *       Begruessung erfolgt jetzt ausschliesslich ueber den Welcome-Post
 *       des KI-Coaches im Community-Feed (siehe LITE_PLAN §8).
 *       Die alte "Du hast 10 Credits"-Mail nach Email-Verifikation
 *       entfaellt — kein Credits-Modell mehr in Lite.
 * v1.1: FIX audit_log column: user_id → admin_user_id
 * v1.0: Initial — Email-Bestaetigungs-Flow fuer Member-Registrierungen
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class DoubleOptinService
{
    private Database $db;
    private MailService $mail;

    /** v1.8: Grund, wenn der Versand gar nicht erst bis Mailjet kam. */
    private string $preSendError = '';

    public const TOKEN_TTL_HOURS = 48;
    public const RESEND_LIMIT = 3;
    public const RESEND_WINDOW_SECONDS = 3600;

    // v1.6: Plattform-Community-Begruessung (nur webapp_id=1).
    private const WELCOME_WEBAPP_ID = 1;   // eigene Insider-Community
    private const WELCOME_SPACE_ID  = 59;  // "Vorstellungsrunde"
    private const WELCOME_FAKE_ID   = 418; // Gastgeberin (Name kommt aus DB)
    private const WELCOME_HOST_UID  = 18;  // user_id, auf dem KI-Posts laufen

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->mail = new MailService();
    }

    /**
     * v1.8: Klartext-Grund des letzten fehlgeschlagenen Versands.
     * Leerer String = kein Fehler bekannt. Reihenfolge: eigener Grund
     * (Versand startete nie) vor dem Mailjet-Grund aus MailService v3.1.
     */
    public function lastMailError(): string
    {
        if ($this->preSendError !== '') return $this->preSendError;
        return $this->mail->getLastError();
    }

    public function createToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db->execute(
            "UPDATE users SET email_verification_token = ?, email_verification_sent_at = NOW() WHERE id = ?",
            [$token, $userId]
        );
        return $token;
    }

    public function buildVerifyUrl(int $webappId, string $token, string $email): string
    {
        $host = $this->resolveHost($webappId);
        return "https://{$host}/verify-email?token={$token}&email=" . urlencode($email);
    }

    private function resolveHost(int $webappId): string
    {
        $webapp = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp || !$webapp->subdomain) return 'glulando.de';
        $sub = strtolower(trim($webapp->subdomain));
        if ($sub === '' || $sub === 'glulando' || $sub === 'www') return 'glulando.de';
        return "{$sub}.glulando.de";
    }

    public function sendVerificationEmail(int $userId, int $webappId): bool
    {
        $this->preSendError = '';

        $user = $this->db->queryOne(
            "SELECT id, email, first_name, name, email_verification_token FROM users WHERE id = ?",
            [$userId]
        );
        // v1.8: Diese beiden Faelle sahen bisher wie ein Mailjet-Fehler aus,
        // sind aber keiner — der Versand startete nie.
        if (!$user) {
            $this->preSendError = 'User #' . $userId . ' nicht gefunden';
            return false;
        }
        if (!$user->email_verification_token) {
            $this->preSendError = 'Kein Verifikations-Token gesetzt (createToken vergessen?)';
            return false;
        }

        $name = $user->first_name ?: ($user->name ?: 'Nutzer');
        $url = $this->buildVerifyUrl($webappId, $user->email_verification_token, $user->email);

        return $this->mail->sendDoubleOptin($user->email, $name, $url, $webappId);
    }

    public function resend(string $email, int $tenantId, int $webappId): array
    {
        $user = $this->db->queryOne(
            "SELECT id, email_verified_at, email_verification_sent_at FROM users WHERE LOWER(email) = LOWER(?) AND tenant_id = ?",
            [$email, $tenantId]
        );
        if (!$user) return ['ok' => false, 'reason' => 'not_found'];
        if ($user->email_verified_at) return ['ok' => false, 'reason' => 'already_verified'];

        // v1.1: FIX column name admin_user_id
        $recent = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM audit_log
             WHERE admin_user_id = ? AND action = 'email_verification_sent'
             AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)",
            [$user->id, self::RESEND_WINDOW_SECONDS]
        );
        if ($recent && (int)$recent->cnt >= self::RESEND_LIMIT) {
            return ['ok' => false, 'reason' => 'rate_limit', 'retry_after' => self::RESEND_WINDOW_SECONDS];
        }

        $this->createToken((int)$user->id);
        $sent = $this->sendVerificationEmail((int)$user->id, $webappId);
        if ($sent) {
            $this->db->insert(
                "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, created_at) VALUES (?, 'email_verification_sent', 'user', ?, NOW())",
                [$user->id, $user->id]
            );
            return ['ok' => true, 'reason' => 'sent'];
        }

        // v1.8: Vorher kam hier nur ['ok'=>false] — ohne jeden Hinweis, was
        // schiefging. Der Aufrufer konnte den Fehlschlag nicht einordnen.
        return ['ok' => false, 'reason' => 'mail_failed', 'detail' => $this->lastMailError()];
    }

    public function confirmToken(string $token): ?object
    {
        if (strlen($token) < 32) return null;

        $user = $this->db->queryOne(
            "SELECT id, tenant_id, email, first_name, name, email_verified_at,
                    email_verification_sent_at, signup_webapp_id, registration_ip
             FROM users WHERE email_verification_token = ?",
            [$token]
        );
        if (!$user) return null;

        if ($user->email_verified_at) return $user;

        if ($user->email_verification_sent_at) {
            $sentAt = strtotime($user->email_verification_sent_at);
            if ($sentAt && (time() - $sentAt) > (self::TOKEN_TTL_HOURS * 3600)) return null;
        }

        $webappId = (int)($user->signup_webapp_id ?? 0);
        if ($webappId <= 0) {
            $wa = $this->db->queryOne("SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' ORDER BY id LIMIT 1", [$user->tenant_id]);
            $webappId = (int)($wa->id ?? 0);
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? $user->registration_ip;
        $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        $this->db->execute("UPDATE users SET email_verified_at = NOW(), email_verification_token = NULL WHERE id = ?", [$user->id]);

        $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'tos', '1.0', 'accepted', ?, ?)", [$user->id, $user->tenant_id, $ip, $ua]);
        $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'datenschutz', '1.0', 'accepted', ?, ?)", [$user->id, $user->tenant_id, $ip, $ua]);

        // v1.5: Credits-Inserts entfernt (kein Credits-Modell in Lite).
        if ($webappId > 0) {
            $this->db->execute("INSERT IGNORE INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())", [$user->id, $webappId]);
            $this->db->execute("UPDATE webapps SET members_count = members_count + 1 WHERE id = ?", [$webappId]);
            $this->db->insert("INSERT IGNORE INTO user_intent_profiles (user_id, intent, detected_via) VALUES (?, 'explorer', 'registration')", [$user->id]);
        }

        // v1.1: FIX column name admin_user_id
        $this->db->insert("INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, ip_address, created_at) VALUES (?, 'email_verified', 'user', ?, ?, NOW())", [$user->id, $user->id, $ip]);

        // v1.6: Persoenlicher KI-Begruessungs-Post in der Vorstellungsrunde —
        //       NUR Plattform-Community (webapp_id=1). Aktiviert neue Member
        //       mit einer konkreten Frage. Idempotent + fail-silent.
        if ($webappId === self::WELCOME_WEBAPP_ID) {
            $this->postWelcomeGreeting((int)$user->id, (string)($user->first_name ?: ($user->name ?: '')));
        }

        // v1.2: sendWelcome() entfernt — keine "10 Credits"-Mail mehr.
        //       Begruessung erfolgt durch Welcome-Post des KI-Coaches im Feed.
        //
        // v1.4: Zusaetzliche transaktionale Willkommens-Mail mit dynamischem
        //       Login-Link je Community (Member vergisst sonst den Login-Link).
        //       Fail-silent — die Verifikation darf nie scheitern.
        if ($webappId > 0) {
            try {
                $wa = $this->db->queryOne("SELECT name, subdomain FROM webapps WHERE id = ?", [$webappId]);
                $cname = trim((string)($wa->name ?? '')) ?: 'Community';
                $sub = strtolower(trim((string)($wa->subdomain ?? '')));
                $host = ($sub === '' || $sub === 'glulando' || $sub === 'www') ? 'glulando.de' : "{$sub}.glulando.de";
                $loginUrl = "https://{$host}/login";
                $wname = $user->first_name ?: ($user->name ?: 'Nutzer');
                (new MailService())->sendCommunityWelcome($user->email, $wname, $cname, $loginUrl, $webappId);
            } catch (\Throwable $e) {
                error_log("[DoubleOptin] welcome mail failed u#{$user->id}: " . $e->getMessage());
            }
        }

        // v1.3: Externer Autoresponder des Admins (Quentn/KlickTipp/Brevo/...)
        //       NUR mit dokumentierter Newsletter-Einwilligung. Member ohne
        //       marketing_email-Consent werden NICHT exportiert (DSGVO).
        //       Fail-silent — die Verifikation darf nie scheitern.
        if ($webappId > 0 && $this->hasMarketingConsent((int)$user->id)) {
            $name = $user->first_name ?: ($user->name ?: 'Nutzer');
            try {
                (new AutoresponderService())->subscribe($webappId, $user->email, $name);
            } catch (\Throwable $e) {
                error_log("[DoubleOptin] Autoresponder failed u#{$user->id}: " . $e->getMessage());
            }
        }

        return $user;
    }

    /**
     * v1.6: Postet EINMALIG einen persoenlichen Begruessungs-Post der
     * KI-Gastgeberin in die Vorstellungsrunde der Plattform-Community.
     * Stellt eine konkrete Frage -> aktiviert neue Member statt stillem
     * Eintritt. Idempotent ueber metadata.welcome_for_user_id (JSON-Extract,
     * kein Plain-=). Fail-silent: die Verifikation darf NIE an diesem Post
     * scheitern.
     *
     * v1.7: Der Vorname der Gastgeberin wird aus $fm->display_name abgeleitet
     * statt hartcodiert. Vorher stand "Sandra" fest im Text, waehrend die
     * Autorenzeile den echten DB-Namen zeigte — nach Umbenennung der Persona
     * (#418 -> "Petra Lindemann") stellte sich Petra im Text als Sandra vor.
     */
    private function postWelcomeGreeting(int $newUserId, string $firstName): void
    {
        if ($newUserId <= 0) return;

        try {
            // Doppel-Post vermeiden (z.B. falls confirmToken doppelt laeuft).
            $exists = $this->db->queryOne(
                "SELECT id FROM posts
                  WHERE webapp_id = ? AND space_id = ?
                    AND JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.welcome_for_user_id')) = ?
                  LIMIT 1",
                [self::WELCOME_WEBAPP_ID, self::WELCOME_SPACE_ID, (string)$newUserId]
            );
            if ($exists) return;

            $fm = $this->db->queryOne(
                "SELECT display_name, avatar_url FROM fake_community_members WHERE id = ? AND is_active = 1",
                [self::WELCOME_FAKE_ID]
            );
            if (!$fm) return; // Gastgeberin inaktiv -> still ueberspringen

            $name = trim($firstName);
            $greet = $name !== '' ? $name : 'und herzlich willkommen';

            // v1.7: Vorname der Gastgeberin aus der DB (erstes Wort des
            // display_name). Leerer Name -> Satz ohne Eigenname.
            $hostFirst = trim((string)($fm->display_name ?? ''));
            if ($hostFirst !== '') {
                $parts = preg_split('/\s+/u', $hostFirst, -1, PREG_SPLIT_NO_EMPTY);
                $hostFirst = $parts ? (string)$parts[0] : '';
            }
            $intro = $hostFirst !== ''
                ? "Ich bin {$hostFirst} aus der Community."
                : "Schön, dass du zur Community dazugehörst.";

            $content = "Hey {$greet}, schön dass du da bist! 👋\n\n"
                     . $intro . " Verrate uns gern in einem Satz: "
                     . "Woran arbeitest du gerade – und was möchtest du hier erreichen?\n\n"
                     . "Wir freuen uns auf dich! 🚀";

            $meta = json_encode(
                ['welcome_for_user_id' => $newUserId, 'auto' => 'welcome_greeting'],
                JSON_UNESCAPED_UNICODE
            );

            $this->db->insert(
                "INSERT INTO posts
                   (webapp_id, space_id, user_id, fake_member_id, content, media_type,
                    is_ai_generated, moderation_status, is_public, metadata,
                    created_at, last_activity_at, display_name_override, avatar_url_override)
                 VALUES (?, ?, ?, ?, ?, 'none', 1, 'approved', 0, ?, NOW(), NOW(), ?, ?)",
                [
                    self::WELCOME_WEBAPP_ID,
                    self::WELCOME_SPACE_ID,
                    self::WELCOME_HOST_UID,
                    self::WELCOME_FAKE_ID,
                    $content,
                    $meta,
                    $fm->display_name,
                    $fm->avatar_url,
                ]
            );
        } catch (\Throwable $e) {
            error_log("[DoubleOptin] welcome greeting post failed u#{$newUserId}: " . $e->getMessage());
        }
    }

    /**
     * v1.3: Prueft, ob der Member eine dokumentierte Marketing-Einwilligung
     * (Newsletter-Opt-in) gegeben hat. Quelle: consent_log, gesetzt beim
     * Register (AuthController::register, consent_type='marketing_email').
     */
    private function hasMarketingConsent(int $userId): bool
    {
        if ($userId <= 0) return false;
        try {
            $row = $this->db->queryOne(
                "SELECT 1 AS ok FROM consent_log
                  WHERE user_id = ? AND consent_type = 'marketing_email' AND action = 'accepted'
                  ORDER BY id DESC LIMIT 1",
                [$userId]
            );
            return (bool)($row->ok ?? false);
        } catch (\Throwable $e) {
            error_log("[DoubleOptin] consent check failed u#{$userId}: " . $e->getMessage());
            return false; // im Zweifel NICHT exportieren
        }
    }

    public static function requiresVerification(?object $user): bool
    {
        if (!$user) return false;
        if (!empty($user->email_verified_at)) return false;
        if (in_array($user->role ?? '', ['admin', 'superadmin'], true)) return false;
        return true;
    }
}
