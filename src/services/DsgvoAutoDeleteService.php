<?php
/**
 * glulando — DSGVO Auto-Delete Service v1.2 (2026-07-30)
 *
 * v1.2: BUGFIX — executeDeletion() ist seit Bau an posts/comments gescheitert:
 *       "SQLSTATE[23000] Column 'user_id' cannot be null". posts.user_id und
 *       comments.user_id sind NOT NULL, der Code setzte sie aber auf NULL.
 *       Folge: JEDE faellige Loeschung schlug fehl (Antrag #2 hing 23 Tage,
 *       DSGVO Art. 17 Frist!). Fix ohne Schema-Eingriff: user_id bleibt stehen,
 *       der User-Record wird ohnehin anonymisiert (deleted_{id}@anonymized.local,
 *       Name "Geloescht DSGVO") -> kein Personenbezug mehr. posts.user_id
 *       nullable zu machen haette Feed-Queries und JOINs systemweit betroffen.
 *       + display_name_override / avatar_url_override werden geleert (dort
 *         steht sonst der Klarname bzw. das Profilbild weiter drin).
 *       + posts.image_url wird ebenfalls geleert (war nur media_url).
 * v1.1: + Stuck-Recovery in executePending() (faengt Cron-Crashes ab)
 *       + cancelByUserId() — eingeloggte User koennen ohne Email-Token stornieren
 *         (Workaround fuer unsubscribed User, die keine Bestaetigungsmail bekommen)
 *
 * Vollautomatische Datenloeschung mit 7-Tage-Cooling-Off:
 *   - User beantragt Loeschung → Eintrag mit deletion_scheduled_at = NOW + 7d
 *   - Bestaetigungs-Email mit Cancel-Link wird verschickt (falls nicht unsubscribed)
 *   - User kann ueber Token-Link ODER /profile → Datenschutz stornieren
 *   - Cron laeuft taeglich → loescht alle 'pending' mit scheduled_at <= NOW()
 *   - Final-Email "Daten wurden geloescht" geht raus
 *
 * Aufbewahrungspflichten (10 Jahre §147 AO):
 *   - digistore_purchases, stripe_payments → NICHT angefasst (Buchhaltung)
 *   - audit_log → bleibt
 *   - User-Account wird anonymisiert, nicht physisch geloescht
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class DsgvoAutoDeleteService
{
    /** Cooling-Off-Periode in Tagen vor automatischer Loeschung. */
    public const COOLING_OFF_DAYS = 7;

    /**
     * Neue Loeschanfrage anlegen + Bestaetigungs-Email senden.
     * @return array{request_id:int,scheduled_at:string,cancel_token:string}|null  null wenn bereits offene Anfrage existiert
     */
    public static function requestDeletion(int $userId, int $tenantId, ?string $reason = null): ?array
    {
        $db = Database::getInstance();

        $existing = $db->queryOne(
            "SELECT id FROM data_deletion_requests WHERE user_id = ? AND status IN ('pending','processing') LIMIT 1",
            [$userId]
        );
        if ($existing) return null;

        $token = bin2hex(random_bytes(24));
        $scheduledAt = date('Y-m-d H:i:s', time() + self::COOLING_OFF_DAYS * 86400);

        $db->execute(
            "INSERT INTO data_deletion_requests
              (user_id, tenant_id, reason, deletion_scheduled_at, cancel_token, status)
             VALUES (?, ?, ?, ?, ?, 'pending')",
            [$userId, $tenantId, $reason, $scheduledAt, $token]
        );
        $requestId = (int)$db->lastInsertId();

        $user = $db->queryOne("SELECT email, first_name, last_name FROM users WHERE id = ? LIMIT 1", [$userId]);
        if ($user && !empty($user->email)) {
            self::sendConfirmationEmail(
                $user->email,
                trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: 'Mitglied',
                $token,
                $scheduledAt
            );
        }

        return [
            'request_id'   => $requestId,
            'scheduled_at' => $scheduledAt,
            'cancel_token' => $token,
        ];
    }

    /**
     * Cancel-Link aus Email (token-basiert).
     */
    public static function cancelByToken(string $token): array
    {
        if (strlen($token) < 32) return ['ok' => false, 'message' => 'Ungültiger Token.'];

        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT id, user_id, status FROM data_deletion_requests WHERE cancel_token = ? LIMIT 1",
            [$token]
        );
        if (!$row) return ['ok' => false, 'message' => 'Anfrage nicht gefunden.'];
        if ($row->status !== 'pending') {
            return ['ok' => false, 'message' => 'Anfrage wurde bereits ' . $row->status . '.'];
        }

        $db->execute(
            "UPDATE data_deletion_requests
             SET status = 'cancelled', cancelled_at = NOW(), cancel_token = NULL
             WHERE id = ?",
            [$row->id]
        );
        return ['ok' => true, 'message' => 'Deine Löschanfrage wurde storniert. Deine Daten bleiben erhalten.'];
    }

    /**
     * v1.1: Cancel-Methode fuer eingeloggte User (ohne Token).
     * Workaround fuer User, die sich vom Newsletter abgemeldet haben und
     * deshalb keine Bestaetigungsmail mit Cancel-Link bekommen.
     */
    public static function cancelByUserId(int $userId): array
    {
        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT id FROM data_deletion_requests WHERE user_id = ? AND status = 'pending' LIMIT 1",
            [$userId]
        );
        if (!$row) return ['ok' => false, 'message' => 'Keine offene L\u{00f6}schanfrage gefunden.'];

        $db->execute(
            "UPDATE data_deletion_requests
             SET status = 'cancelled', cancelled_at = NOW(), cancel_token = NULL
             WHERE id = ?",
            [$row->id]
        );
        return ['ok' => true, 'message' => 'Deine L\u{00f6}schanfrage wurde storniert.'];
    }

    /**
     * Cron-Einstieg: alle faelligen Anfragen ausfuehren.
     */
    public static function executePending(): array
    {
        $db = Database::getInstance();

        // v1.1: Stuck-Recovery — Eintraege laenger als 1h auf 'processing'
        // (Cron-Crash, OOM, Server-Restart) zuruecksetzen auf 'pending'.
        // Anonymisierung ist idempotent, ein erneuter Lauf ist sicher.
        $stuck = $db->execute(
            "UPDATE data_deletion_requests
             SET status = 'pending'
             WHERE status = 'processing'
               AND processed_at IS NULL
               AND deletion_scheduled_at <= DATE_SUB(NOW(), INTERVAL 1 HOUR)"
        );
        if ($stuck > 0) {
            error_log("[DsgvoAutoDelete] Stuck recovery: {$stuck} requests reset to 'pending'");
        }

        $due = $db->query(
            "SELECT id, user_id, tenant_id FROM data_deletion_requests
             WHERE status = 'pending'
               AND deletion_scheduled_at IS NOT NULL
               AND deletion_scheduled_at <= NOW()
             ORDER BY deletion_scheduled_at ASC
             LIMIT 50"
        );
        $ok = 0; $fail = 0;
        foreach ($due as $r) {
            // Atomic Claim: nur dieser Worker bekommt die Zeile.
            $claimed = $db->execute(
                "UPDATE data_deletion_requests SET status = 'processing'
                 WHERE id = ? AND status = 'pending'",
                [$r->id]
            );
            if ($claimed !== 1) continue;

            try {
                $user = $db->queryOne("SELECT email, first_name FROM users WHERE id = ? LIMIT 1", [$r->user_id]);
                $email = $user->email ?? null;
                $firstName = $user->first_name ?? 'Mitglied';

                self::executeDeletion((int)$r->user_id);

                $db->execute(
                    "UPDATE data_deletion_requests
                     SET status = 'completed', processed_at = NOW(), cancel_token = NULL,
                         deletion_log = ?
                     WHERE id = ?",
                    [json_encode(['executed_by' => 'cron-auto', 'at' => date('c')]), $r->id]
                );

                if ($email && stripos($email, '@anonymized.local') === false) {
                    self::sendCompletionEmail($email, $firstName);
                }
                $ok++;
            } catch (\Throwable $e) {
                error_log("[DsgvoAutoDelete #{$r->id}] " . $e->getMessage());
                $db->execute("UPDATE data_deletion_requests SET status = 'pending' WHERE id = ?", [$r->id]);
                $fail++;
            }
        }
        return ['processed' => $ok, 'failed' => $fail];
    }

    /**
     * Die eigentliche Loeschlogik. Idempotent — kann mehrfach ausgefuehrt werden.
     * Aufbewahrungspflichtige Tabellen (digistore_purchases etc.) werden NICHT angefasst.
     *
     * v1.2: posts.user_id / comments.user_id sind NOT NULL und duerfen NICHT auf
     * NULL gesetzt werden. Der Personenbezug faellt weg, weil der users-Datensatz
     * am Ende dieser Methode anonymisiert wird. Zusaetzlich werden die
     * Anzeige-Overrides geleert, da sie den Klarnamen/Avatar duplizieren.
     */
    public static function executeDeletion(int $userId): void
    {
        $db = Database::getInstance();
        $db->execute("DELETE FROM chat_messages WHERE user_id = ?", [$userId]);
        $db->execute("DELETE FROM coach_memory WHERE user_id = ?", [$userId]);
        $db->execute("UPDATE support_messages SET message = '[gel\u{00f6}scht]', sender_id = NULL, media_url = NULL WHERE sender_id = ? AND sender_type = 'user'", [$userId]);
        $db->execute("UPDATE support_tickets SET user_id = NULL, satisfaction_comment = NULL WHERE user_id = ?", [$userId]);
        $db->execute("UPDATE posts SET content = '[gel\u{00f6}scht]', media_url = NULL, image_url = NULL, display_name_override = NULL, avatar_url_override = NULL WHERE user_id = ?", [$userId]);
        $db->execute("UPDATE comments SET content = '[gel\u{00f6}scht]', media_url = NULL, display_name_override = NULL, avatar_url_override = NULL WHERE user_id = ?", [$userId]);
        $db->execute("DELETE FROM likes WHERE user_id = ?", [$userId]);
        $db->execute("DELETE FROM notifications WHERE user_id = ?", [$userId]);
        $db->execute("DELETE FROM push_subscriptions WHERE user_id = ?", [$userId]);
        $db->execute("DELETE FROM course_progress WHERE user_id = ?", [$userId]);
        $db->execute("DELETE FROM user_intent_profiles WHERE user_id = ?", [$userId]);
        $db->execute("DELETE FROM cookie_consents WHERE user_id = ?", [$userId]);
        $db->execute("DELETE FROM member_engagement_log WHERE user_id = ?", [$userId]);
        $db->execute(
            "UPDATE users SET email = CONCAT('deleted_', id, '@anonymized.local'),
             first_name = 'Gel\u{00f6}scht', last_name = 'DSGVO', password = '',
             avatar_url = NULL, status = 'deleted' WHERE id = ?",
            [$userId]
        );
    }

    private static function sendConfirmationEmail(string $email, string $name, string $token, string $scheduledAt): void
    {
        try {
            $mail = new MailService();
            if (!$mail->isConfigured()) return;
            $cancelUrl = 'https://glulando.de/api/v1/privacy/delete-cancel/' . urlencode($token);
            $deleteDate = date('d.m.Y', strtotime($scheduledAt));
            $subject = 'Best\u{00e4}tigung deiner Datenl\u{00f6}schungsanfrage';
            $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="font-family:-apple-system,sans-serif;background:#f4f4f5;padding:32px 16px;">'
                  . '<table width="560" cellspacing="0" cellpadding="0" align="center" style="background:#fff;border-radius:8px;overflow:hidden;">'
                  . '<tr><td style="background:#0f0f0f;padding:20px 24px;"><span style="color:#e8c97a;font-size:20px;font-weight:700;">glulando</span></td></tr>'
                  . '<tr><td style="padding:32px 24px;font-size:15px;line-height:1.6;color:#475569;">'
                  . '<h1 style="margin:0 0 16px;font-size:22px;color:#1e293b;">Hallo ' . htmlspecialchars($name) . ',</h1>'
                  . '<p>du hast die L\u{00f6}schung deiner Daten beantragt. Wir werden diese gem\u{00e4}\u{00df} DSGVO Art. 17 verarbeiten.</p>'
                  . '<div style="background:#fef3c7;border-left:4px solid #f59e0b;padding:14px 18px;margin:20px 0;border-radius:4px;">'
                  . '<strong style="color:#92400e;">Geplantes L\u{00f6}schdatum: ' . $deleteDate . '</strong><br>'
                  . '<span style="font-size:13px;color:#78350f;">Du hast 7 Tage Zeit, um deine Entscheidung zu \u{00fc}berdenken.</span>'
                  . '</div>'
                  . '<p>Falls du es dir anders \u{00fc}berlegt hast oder die Anfrage versehentlich gesendet wurde, kannst du sie jetzt stornieren:</p>'
                  . '<table cellspacing="0" cellpadding="0" style="margin:24px auto;"><tr><td style="background:#4f46e5;border-radius:8px;padding:14px 28px;">'
                  . '<a href="' . $cancelUrl . '" style="color:#fff;text-decoration:none;font-weight:600;font-size:16px;">L\u{00f6}schanfrage stornieren</a>'
                  . '</td></tr></table>'
                  . '<p style="font-size:13px;color:#94a3b8;">Du kannst die Anfrage auch jederzeit im Profil → Datenschutz stornieren. '
                  . 'Was wird gel\u{00f6}scht: Posts, Kommentare, Chat-Verl\u{00e4}ufe, Profil und alle pers\u{00f6}nlichen Daten. '
                  . 'Steuerlich relevante Daten (Rechnungen) werden gem\u{00e4}\u{00df} \u{00a7}147 AO 10 Jahre aufbewahrt.</p>'
                  . '</td></tr></table></body></html>';
            $mail->sendRaw($email, $name, $subject, $html);
        } catch (\Throwable $e) {
            error_log('[DsgvoAutoDelete] Confirmation-Mail: ' . $e->getMessage());
        }
    }

    private static function sendCompletionEmail(string $email, string $name): void
    {
        try {
            $mail = new MailService();
            if (!$mail->isConfigured()) return;
            $subject = 'Deine Daten wurden gel\u{00f6}scht';
            $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="font-family:-apple-system,sans-serif;background:#f4f4f5;padding:32px 16px;">'
                  . '<table width="560" cellspacing="0" cellpadding="0" align="center" style="background:#fff;border-radius:8px;overflow:hidden;">'
                  . '<tr><td style="background:#0f0f0f;padding:20px 24px;"><span style="color:#e8c97a;font-size:20px;font-weight:700;">glulando</span></td></tr>'
                  . '<tr><td style="padding:32px 24px;font-size:15px;line-height:1.6;color:#475569;">'
                  . '<h1 style="margin:0 0 16px;font-size:22px;color:#1e293b;">L\u{00f6}schung abgeschlossen</h1>'
                  . '<p>Hallo ' . htmlspecialchars($name) . ',</p>'
                  . '<p>wie von dir beantragt wurden deine pers\u{00f6}nlichen Daten gel\u{00f6}scht bzw. anonymisiert.</p>'
                  . '<p style="font-size:13px;color:#94a3b8;">Hinweis: Steuerlich relevante Daten (Rechnungen, Zahlungen) m\u{00fc}ssen gem\u{00e4}\u{00df} \u{00a7}147 AO 10 Jahre aufbewahrt werden.</p>'
                  . '<p>Danke, dass du Teil von glulando warst.</p>'
                  . '</td></tr></table></body></html>';
            $mail->sendRaw($email, $name, $subject, $html);
        } catch (\Throwable $e) {
            error_log('[DsgvoAutoDelete] Completion-Mail: ' . $e->getMessage());
        }
    }
}
