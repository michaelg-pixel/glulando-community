<?php
/**
 * glulando.de — WpPluginWelcomeDmService v1.1 (13.06.2026)
 *
 * v1.1: Em-Dash im DM-Fallback-Text auf \u{2014} umgestellt (Konsistenz +
 *       sichere Multibyte-Uebertragung). Sonst unveraendert zu v1.0.
 *
 * Schickt einem frisch verifizierten WP-Plugin-Kaeufer EINE persoenliche
 * Willkommens-DM vom KI-Coach (kein Feed-Post -> keine Feed-Flut). Ziel:
 * den Kaeufer aus dem reinen "Plugin-Setup"-Modus in den Community-Modus
 * holen und seine ERSTE Business-Frage provozieren — denn erst wenn er
 * fragt, greifen die KI-Experten und empfehlen Kurse/Produkte.
 *
 * Idempotenz: user_perks-Marker (perk_type='wp_welcome_dm_sent'), einmal
 * pro User & Webapp. Kein neues Schema noetig.
 *
 * Andockpunkt: EmailVerifyController::verify() nach enrollPluginCourses().
 * Fail-silent: darf den Verify-Login NIEMALS gefaehrden.
 *
 * Muster wiederverwendet aus CoachDmController (DM-Room) und
 * CommunityAutoPostController (KI-Autor + AiService).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginWelcomeDmService
{
    private const PERK_TYPE = 'wp_welcome_dm_sent';
    private const MAX_MSG_LENGTH = 1500;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Sendet die Welcome-DM, sofern Voraussetzungen erfuellt sind.
     * @return bool true wenn eine NEUE DM gesendet wurde.
     */
    public function sendIfEligible(int $userId, string $email): bool
    {
        if ($userId <= 0) return false;
        $email = strtolower(trim($email));

        // 1) Hat der User ueberhaupt eine aktive Plugin-Lizenz? Sonst raus.
        //    (Matching ueber user_id ODER customer_email — DOI-Flow.)
        $lic = $this->db->queryOne(
            "SELECT l.id FROM wp_plugin_licenses l
              WHERE (l.user_id = ? OR (? <> '' AND l.customer_email = ?))
                AND l.status = 'active'
                AND l.plan <> 'trial'
                AND (l.expires_at IS NULL OR l.expires_at >= NOW())
              LIMIT 1",
            [$userId, $email, $email]
        );
        if (!$lic) return false;

        // 2) Webapp + Tenant des Users aufloesen (Master-Community).
        $ctx = $this->db->queryOne(
            "SELECT w.id AS webapp_id, w.tenant_id, w.niche, w.name AS webapp_name
               FROM webapps w
               JOIN users u ON u.tenant_id = w.tenant_id
              WHERE u.id = ? AND w.status = 'active'
              LIMIT 1",
            [$userId]
        );
        if (!$ctx) return false;
        $webappId = (int)$ctx->webapp_id;
        $tenantId = (int)$ctx->tenant_id;

        // 3) Idempotenz: schon eine Welcome-DM bekommen? -> nichts tun.
        $already = $this->db->queryOne(
            "SELECT id FROM user_perks
              WHERE user_id = ? AND webapp_id = ? AND perk_type = ?
              LIMIT 1",
            [$userId, $webappId, self::PERK_TYPE]
        );
        if ($already) return false;

        // 4) Coach (echter Admin/Owner) als DM-Gegenstelle finden.
        $coachId = $this->resolveCoachId($tenantId, $userId);
        if ($coachId <= 0) return false;

        // 5) Marker SOFORT setzen (vor dem teuren KI-Call) — verhindert
        //    Doppel-DMs bei parallelen Requests / Retries. Wenn spaeter
        //    etwas schiefgeht, bleibt der Marker (kein DM-Spam) — bewusst.
        try {
            $this->db->insert(
                "INSERT INTO user_perks (webapp_id, user_id, perk_type, created_at)
                 VALUES (?, ?, ?, NOW())",
                [$webappId, $userId, self::PERK_TYPE]
            );
        } catch (\Throwable $e) {
            // Race: anderer Request war schneller -> abbrechen, kein zweiter DM.
            return false;
        }

        // 6) Vorname des Kaeufers fuer persoenliche Ansprache.
        $u = $this->db->queryOne(
            "SELECT first_name, name FROM users WHERE id = ? LIMIT 1",
            [$userId]
        );
        $firstName = trim((string)($u->first_name ?? '')) ?: trim((string)($u->name ?? ''));
        $firstName = $firstName !== '' ? explode(' ', $firstName)[0] : '';

        // 7) Coach-Anzeigename.
        $coachRow = $this->db->queryOne(
            "SELECT first_name, name FROM users WHERE id = ? LIMIT 1",
            [$coachId]
        );
        $coachName = trim((string)($coachRow->first_name ?? '')) ?: (trim((string)($coachRow->name ?? '')) ?: 'Coach');

        // 8) DM-Text generieren (KI mit Fallback).
        $message = $this->generateMessage($webappId, $firstName, $coachName,
            trim((string)$ctx->niche), trim((string)$ctx->webapp_name));

        // 9) DM-Room finden/anlegen + Nachricht + Notification.
        $roomId = $this->findOrCreateDmRoom($userId, $coachId, $webappId);
        if ($roomId <= 0) return false;

        try {
            $this->db->insert(
                "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type, created_at)
                 VALUES (?, ?, ?, 'text', NOW())",
                [$roomId, $coachId, $message]
            );
        } catch (\Throwable $e) {
            error_log("[WpWelcomeDm] message insert failed u#{$userId}: " . $e->getMessage());
            return false;
        }

        // Notification fuer den Kaeufer (Schema kann variieren -> fail-silent).
        try {
            $this->db->insert(
                "INSERT INTO notifications (webapp_id, user_id, type, title, message, link, is_read, created_at)
                 VALUES (?, ?, 'coach_welcome_dm', ?, ?, ?, 0, NOW())",
                [
                    $webappId, $userId,
                    "\u{1F4AC} Willkommen! Eine Nachricht von {$coachName}",
                    mb_substr($message, 0, 180) . (mb_strlen($message) > 180 ? '…' : ''),
                    '/chat-rooms/' . $roomId,
                ]
            );
        } catch (\Throwable $e) { /* schema variiert — nicht kritisch */ }

        return true;
    }

    /** Generiert die persoenliche Begruessung. KI bevorzugt, sonst Fallback. */
    private function generateMessage(int $wid, string $firstName, string $coachName,
                                      string $niche, string $communityName): string
    {
        $hi = $firstName !== '' ? "Hi {$firstName}" : "Hi";

        try {
            $sys = "Du bist {$coachName}, der Coach der Community \""
                 . ($communityName ?: 'unserer Community') . "\". Schreibe eine SEHR persoenliche, "
                 . "kurze Willkommens-Direktnachricht (DM) auf Deutsch an ein neues Mitglied, "
                 . "das gerade ein WordPress-Plugin gekauft hat.";
            if ($niche !== '') {
                $sys .= "\n\nNISCHE der Community: \"{$niche}\". Beziehe dich natuerlich darauf.";
            }
            $sys .= "\n\nZIEL: Das Mitglied soll sich abgeholt fuehlen UND animiert werden, "
                  . "seine erste Frage zu seinem Business/Projekt hier in der Community zu stellen. "
                  . "Mach klar, dass es hier nicht nur um das Plugin geht, sondern um den Aufbau "
                  . "seines Online-Business — und dass es jederzeit fragen kann.";
            $sys .= "\n\nREGELN: Max 400 Zeichen. Duzen. Locker, warm, echt. "
                  . "Eine konkrete offene Frage am Ende (z.B. 'Woran arbeitest du gerade?'). "
                  . "Max 1 Emoji. KEINE Anrede-Zeile wie 'Betreff'. Nur der reine Nachrichtentext. "
                  . "Beginne mit \"{$hi}\".";

            $ai    = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $res   = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe die Willkommens-DM.']], $model, $wid, 0.8, 300);
            $text  = trim((string)($res['content'] ?? ''));
            if ($text !== '') {
                return mb_substr($text, 0, self::MAX_MSG_LENGTH);
            }
        } catch (\Throwable $e) {
            error_log("[WpWelcomeDm] AI failed wid={$wid}: " . $e->getMessage());
        }

        // Fallback ohne KI — niemals leer.
        $nicheLine = $niche !== ''
            ? " Hier dreht sich alles um {$niche} \u{2014} und ich helfe dir, dein Business aufzubauen."
            : " Ich helfe dir hier, dein Business aufzubauen.";
        return "{$hi}, schoen dass du da bist! \u{1F44B}\n\n"
             . "Danke fuer deinen Kauf.{$nicheLine} "
             . "Das Plugin ist nur der Anfang \u{2014} stell mir jederzeit deine Fragen, "
             . "ich (und die Experten hier) antworten dir.\n\n"
             . "Woran arbeitest du gerade? Erzaehl mir kurz von deinem Projekt.";
    }

    /** Echten Coach (Admin/Owner) des Tenants finden, nicht den Kaeufer selbst. */
    private function resolveCoachId(int $tenantId, int $excludeUserId): int
    {
        // Bevorzugt der Tenant-Owner.
        $row = $this->db->queryOne(
            "SELECT owner_user_id AS id FROM tenants WHERE id = ? AND owner_user_id IS NOT NULL LIMIT 1",
            [$tenantId]
        );
        if ($row && (int)$row->id > 0 && (int)$row->id !== $excludeUserId) {
            return (int)$row->id;
        }
        // Fallback: irgendein Admin/Superadmin des Tenants.
        $row = $this->db->queryOne(
            "SELECT id FROM users
              WHERE tenant_id = ? AND role IN ('admin','superadmin') AND id <> ?
              ORDER BY (role = 'admin') DESC, id ASC LIMIT 1",
            [$tenantId, $excludeUserId]
        );
        return $row ? (int)$row->id : 0;
    }

    /** DM-Room finden oder anlegen (Muster aus CoachDmController). */
    private function findOrCreateDmRoom(int $memberId, int $coachId, int $webappId): int
    {
        $existing = $this->db->queryOne(
            "SELECT cr.id FROM chat_rooms cr
               JOIN chat_room_members m1 ON m1.room_id = cr.id AND m1.user_id = ?
               JOIN chat_room_members m2 ON m2.room_id = cr.id AND m2.user_id = ?
              WHERE cr.type = 'dm' AND cr.webapp_id = ?
              LIMIT 1",
            [$memberId, $coachId, $webappId]
        );
        if ($existing) return (int)$existing->id;

        try {
            $roomId = (int)$this->db->insert(
                "INSERT INTO chat_rooms (webapp_id, name, type, created_by, created_at)
                 VALUES (?, '', 'dm', ?, NOW())",
                [$webappId, $coachId]
            );
            $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, joined_at) VALUES (?, ?, NOW())", [$roomId, $memberId]);
            $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, joined_at) VALUES (?, ?, NOW())", [$roomId, $coachId]);
            return $roomId;
        } catch (\Throwable $e) {
            error_log("[WpWelcomeDm] room create failed: " . $e->getMessage());
            return 0;
        }
    }
}
