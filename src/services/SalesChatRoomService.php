<?php
/**
 * glulando.de — Sales Chat Room Service v1.2
 * v1.2: Compliance + Formatierung
 *       - EU AI Act Art. 50: alle Nachrichten dieses Services sind KI-generiert
 *         -> chat_room_messages.is_ai = 1 + sichtbares "KI"-Label in der Nachricht
 *       - UWG \xC2\xA75a: Werbe-Kennzeichnung + Provisionshinweis (analog SalesReplyService v2.6)
 *       - Prompt erzwingt Absaetze (Leerzeile alle 2-3 Saetze) statt Textwand
 *       - Follow-Ups tragen dieselbe Kennzeichnung
 *       Hinweis: agent_push_queue.action_data wurde per Migration ergaenzt,
 *       vorher schlug sendPush() mit SQLSTATE 42S22 fehl (kein Notification-Insert).
 * v1.1: Bugfix — null-SQL in processFollowUps, unused var in voice, empty opening guard
 * v1.0: Dedizierte Sales-Chatraeume mit Voice-Clone + Follow-Up + Cleanup
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesChatRoomService
{
    // v1.2: Kennzeichnung (EU AI Act Art. 50 + UWG \xC2\xA75a)
    private const AI_AD_PREFIX = "\xF0\x9F\xA4\x96 KI \xC2\xB7 \xF0\x9F\x93\xA2 Anzeige\n\n";
    private const AD_FOOTER    = "\n\n\xE2\x80\x94\n\xE2\x84\xB9\xEF\xB8\x8F Provisionslink \xE2\x80\x94 bei Kauf erh\xC3\xA4lt der Coach eine Verg\xC3\xBCtung.";

    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai  = new AiService();
    }

    public function createSalesRoom(int $wid, int $userId, int $courseId, string $hook, string $memberComment = ''): ?int
    {
        $existing = $this->db->queryOne(
            "SELECT id, room_id FROM sales_chat_rooms WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND status = 'active'",
            [$wid, $userId, $courseId]
        );
        if ($existing) return (int)$existing->id;

        $admin = $this->db->queryOne(
            "SELECT u.id, u.first_name, u.name, w.bubble_coach_name, w.subdomain
             FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        if (!$admin) return null;

        $course = $this->db->queryOne(
            "SELECT id, title, description, price, stripe_price_id, digistore_product_id, access_level,
                    (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) as enrollments,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count
             FROM courses c WHERE c.id = ? AND c.webapp_id = ?", [$courseId, $wid]
        );
        if (!$course) return null;

        $member = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$userId]);
        $memberFirst = $member->first_name ?: explode(' ', $member->name ?? '')[0] ?: '';
        $coachName = $admin->bubble_coach_name ?: $admin->first_name ?: $admin->name ?: 'Coach';
        $sub = $admin->subdomain ?? 'app';

        $checkoutUrl = !empty($course->stripe_price_id)
            ? "https://{$sub}.glulando.de/courses/{$courseId}/checkout"
            : (!empty($course->digistore_product_id)
                ? "https://www.digistore24.com/product/{$course->digistore_product_id}"
                : "https://{$sub}.glulando.de/courses/{$courseId}");

        $roomId = $this->db->insert(
            "INSERT INTO chat_rooms (webapp_id, type, name, description, avatar_emoji, is_public, created_by, max_members, is_active, created_at, updated_at)
             VALUES (?, 'dm', ?, 'Persoenliche Kurs-Empfehlung', '\xF0\x9F\x8E\xAF', 0, ?, 2, 1, NOW(), NOW())",
            [$wid, "{$coachName} \xE2\x80\x94 Empfehlung", $admin->id]
        );

        $this->db->execute("INSERT INTO chat_room_members (room_id, user_id, role, joined_at) VALUES (?, ?, 'owner', NOW())", [$roomId, $admin->id]);
        $this->db->execute("INSERT INTO chat_room_members (room_id, user_id, role, joined_at) VALUES (?, ?, 'member', NOW())", [$roomId, $userId]);

        $salesId = $this->db->insert(
            "INSERT INTO sales_chat_rooms (webapp_id, room_id, user_id, course_id, checkout_url, status, next_followup_at, created_at)
             VALUES (?, ?, ?, ?, ?, 'active', DATE_ADD(NOW(), INTERVAL 4 HOUR), NOW())",
            [$wid, $roomId, $userId, $courseId, $checkoutUrl]
        );

        $openingMsg = $this->generateOpening($wid, $memberFirst, $coachName, $course, $checkoutUrl, $hook, $memberComment);
        if ($openingMsg) {
            $this->sendMessage($roomId, $admin->id, $openingMsg, 'text');
        }

        $voiceUrl = $this->generateVoiceMessage($wid, $courseId, $memberFirst, $coachName, $course, $hook);
        if ($voiceUrl) {
            $this->sendMessage($roomId, $admin->id, "\xF0\x9F\x8E\xA7 Ich hab dir eine persoenliche Nachricht aufgenommen:", 'text');
            $this->sendMessage($roomId, $admin->id, $voiceUrl, 'voice', $voiceUrl);
            $this->db->execute("UPDATE sales_chat_rooms SET voice_message_url = ? WHERE id = ?", [$voiceUrl, $salesId]);
        }

        // v1.2: fail-silent — Push/Notification darf den Raum nie kaputt machen
        try {
            $this->sendPush($wid, $userId, $coachName, $roomId);
        } catch (\Throwable $e) {
            error_log("SalesChatRoom Push: " . $e->getMessage());
        }

        return $salesId;
    }

    /**
     * Follow-Ups verarbeiten. BUGFIX v1.1: Separate Queries fuer null/nicht-null next_followup_at.
     */
    public function processFollowUps(int $limit = 5): array
    {
        $stats = ['sent' => 0, 'expired' => 0];

        $due = $this->db->query(
            "SELECT scr.*, c.title as course_title
             FROM sales_chat_rooms scr
             JOIN courses c ON c.id = scr.course_id
             WHERE scr.status = 'active' AND scr.next_followup_at IS NOT NULL AND scr.next_followup_at <= NOW()
               AND scr.followup_count < scr.max_followups
             ORDER BY scr.next_followup_at ASC LIMIT ?",
            [$limit]
        );

        foreach ($due ?: [] as $room) {
            $memberReply = $this->db->queryOne(
                "SELECT id FROM chat_room_messages WHERE room_id = ? AND sender_id = ? AND created_at > ? LIMIT 1",
                [$room->room_id, $room->user_id, $room->created_at]
            );

            if ($memberReply) {
                $this->db->execute("UPDATE sales_chat_rooms SET next_followup_at = NULL WHERE id = ?", [$room->id]);
                continue;
            }

            $followupNum = (int)$room->followup_count + 1;
            $msg = $this->generateFollowUp($room->webapp_id, $room->course_title, $room->checkout_url, $followupNum);

            if ($msg) {
                $admin = $this->db->queryOne(
                    "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
                    [$room->webapp_id]
                );
                if ($admin) $this->sendMessage($room->room_id, $admin->id, $msg, 'text');
                $stats['sent']++;
            }

            // BUGFIX v1.1: Separate Queries statt null-Interpolation
            $isLastFollowup = $followupNum >= (int)$room->max_followups;
            if ($isLastFollowup) {
                $this->db->execute(
                    "UPDATE sales_chat_rooms SET followup_count = ?, next_followup_at = NULL WHERE id = ?",
                    [$followupNum, $room->id]
                );
            } else {
                $nextDelay = match ($followupNum) { 1 => 12, 2 => 24, default => 48 };
                $this->db->execute(
                    "UPDATE sales_chat_rooms SET followup_count = ?, next_followup_at = DATE_ADD(NOW(), INTERVAL ? HOUR) WHERE id = ?",
                    [$followupNum, $nextDelay, $room->id]
                );
            }
        }

        $expired = $this->db->execute(
            "UPDATE sales_chat_rooms SET status = 'expired', archived_at = NOW()
             WHERE status = 'active' AND followup_count >= max_followups AND next_followup_at IS NULL
               AND created_at < DATE_SUB(NOW(), INTERVAL 72 HOUR)"
        );
        $stats['expired'] = $expired;

        return $stats;
    }

    public static function handlePurchase(int $wid, int $userId, int $courseId): void
    {
        $db = Database::getInstance();
        $room = $db->queryOne(
            "SELECT id, room_id FROM sales_chat_rooms WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND status = 'active'",
            [$wid, $userId, $courseId]
        );
        if (!$room) return;

        $admin = $db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]);
        if ($admin) {
            $db->insert(
                "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type, is_ai, created_at) VALUES (?, ?, ?, 'text', 1, NOW())",
                [$room->room_id, $admin->id, "\xF0\x9F\x8E\x89 Glueckwunsch! Du hast den Kurs freigeschaltet. Viel Spass beim Lernen! Der Kurs wartet unter 'Kurse' auf dich."]
            );
        }

        $db->execute("UPDATE sales_chat_rooms SET status = 'purchased', purchased_at = NOW(), archived_at = DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id = ?", [$room->id]);
        SalesReplyService::trackPurchase($wid, $userId, $courseId, 0);
    }

    public static function cleanupArchived(): int
    {
        $db = Database::getInstance();
        $rooms = $db->query(
            "SELECT room_id FROM sales_chat_rooms WHERE status IN ('purchased','expired') AND archived_at IS NOT NULL AND archived_at <= NOW()"
        );
        $count = 0;
        foreach ($rooms ?: [] as $r) {
            $db->execute("UPDATE chat_rooms SET is_active = 0 WHERE id = ?", [$r->room_id]);
            $db->execute("UPDATE sales_chat_rooms SET status = 'archived' WHERE room_id = ?", [$r->room_id]);
            $count++;
        }
        return $count;
    }

    // ═══ Private Helpers ═══

    private function generateOpening(int $wid, string $memberFirst, string $coachName, object $course, string $checkoutUrl, string $hook, string $comment): ?string
    {
        // BUGFIX v1.1: Guard gegen leeren Kommentar
        if (empty(trim($comment)) && empty(trim($hook))) return null;

        $sys = "Du bist Coach '{$coachName}' in einem privaten 1:1 Chat.\n"
            . "Kurs: \"{$course->title}\" ({$course->video_count} Videos"
            . ((float)($course->price ?? 0) > 0 ? ", {$course->price} EUR" : ", kostenlos") . ")\n"
            . "Enrollments: {$course->enrollments}\nCheckout: {$checkoutUrl}\n\n"
            . "WICHTIG: Diese Nachricht ist eine Produktempfehlung mit Provisionslink (Werbung).\n"
            . "Die Plattform setzt Kennzeichnung und Provisionshinweis automatisch — schreib sie NICHT selbst.\n\n"
            . "AUFGABE: Warme Eroeffnungsnachricht.\n"
            . "- Sprich {$memberFirst} mit Namen an\n- Bezieh dich auf seinen Beitrag\n"
            . "- Gib einen echten Tipp\n- Empfiehl den Kurs als Vertiefung\n"
            . "- Ende mit Checkout-Link in einer eigenen Zeile\n- 150-250 Woerter. Wie WhatsApp.\n"
            . "- FORMAT: kurze Absaetze, nach jeweils 2-3 Saetzen eine LEERZEILE. Keine Textwand.\n"
            . "- Kein Markdown, max 2 Emojis.";

        $result = $this->ai->chat($sys,
            [['role' => 'user', 'content' => "Beitrag: \"{$comment}\"\nAufhaenger: {$hook}"]],
            '', $wid, 0.85, 350
        );
        $msg = trim($result['content'] ?? '');
        // BUGFIX v1.1: Nur zurueckgeben wenn substantieller Text vorhanden
        if (mb_strlen($msg) < 30) return null;
        if (!str_contains($msg, $checkoutUrl)) $msg .= "\n\n\xF0\x9F\x91\x89 {$checkoutUrl}";
        // v1.2: KI- + Werbe-Kennzeichnung
        return self::AI_AD_PREFIX . $msg . self::AD_FOOTER;
    }

    private function generateVoiceMessage(int $wid, int $courseId, string $memberFirst, string $coachName, object $course, string $hook): ?string
    {
        $config = $this->db->queryOne("SELECT voice_enabled, voice_provider, voice_clone_id FROM coaching_agent_config WHERE webapp_id = ?", [$wid]);
        if (!$config || !$config->voice_enabled || empty($config->voice_clone_id)) return null;

        $script = "Hey {$memberFirst}! Hier ist {$coachName}. "
            . "Ich hab gesehen dass du zum Thema \"{$course->title}\" Fragen hast. "
            . "Kurz vorab: {$hook}. "
            . "Ich hab dir oben einen Link geschickt, schau dir den Kurs an, "
            . "da ist alles drin was du brauchst. "
            . "Wenn du Fragen hast, schreib mir einfach hier. Bis gleich!";

        try {
            // BUGFIX v1.1: Direkt TtsService mit Voice-Clone-ID erstellen, kein redundanter create()-Check
            $apiKey = IntegrationKeyHelper::getKey('elevenlabs', $wid);
            if (!$apiKey) return null;

            $tts = new TtsService('elevenlabs', $apiKey, [
                'voice_id' => $config->voice_clone_id,
                'model' => 'eleven_multilingual_v2',
            ]);

            $outFile = '/home/glulando/htdocs/glulando.de/storage/audio/sales_' . $wid . '_' . $courseId . '_' . uniqid() . '.mp3';
            $result = $tts->synthesize($script, $outFile);

            if ($result['success'] && file_exists($outFile)) {
                return (getenv('APP_URL') ?: 'https://glulando.de') . '/storage/audio/' . basename($outFile);
            }
        } catch (\Throwable $e) {
            error_log("SalesChatRoom Voice: " . $e->getMessage());
        }
        return null;
    }

    private function generateFollowUp(int $wid, string $courseTitle, string $checkoutUrl, int $num): ?string
    {
        $templates = [
            1 => "Hey! Hast du dir \"{$courseTitle}\" schon angeschaut?\n\nViele starten gerade damit und sind begeistert.\n\n{$checkoutUrl}",
            2 => "Noch kurz zu \"{$courseTitle}\" — ich will nicht nerven, aber der Kurs passt wirklich gut zu deiner Frage.\n\nFalls du Bedenken hast, frag mich einfach!\n\n{$checkoutUrl}",
            3 => "Letzte Erinnerung: \"{$courseTitle}\" wartet auf dich. Danach melde ich mich nicht mehr dazu.\n\nWenn du Fragen hast bin ich hier \xF0\x9F\x91\x8B\n\n{$checkoutUrl}",
        ];
        if (!isset($templates[$num])) return null;
        // v1.2: KI- + Werbe-Kennzeichnung auch bei Follow-Ups
        return self::AI_AD_PREFIX . $templates[$num] . self::AD_FOOTER;
    }

    /**
     * v1.2: $isAi steuert chat_room_messages.is_ai (EU AI Act Art. 50).
     */
    private function sendMessage(int $roomId, int $senderId, string $content, string $type, ?string $mediaUrl = null, int $isAi = 1): void
    {
        $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type, media_url, is_ai, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$roomId, $senderId, $content, $type, $mediaUrl, $isAi]
        );
        $this->db->execute("UPDATE chat_rooms SET last_message_at = NOW() WHERE id = ?", [$roomId]);
    }

    private function sendPush(int $wid, int $userId, string $coachName, int $roomId): void
    {
        $this->db->insert(
            "INSERT INTO agent_push_queue (webapp_id, user_id, push_type, title, body, action_url, action_data, scheduled_at, status, created_at)
             VALUES (?, ?, 'sales_chat', ?, 'Persoenliche Nachricht fuer dich', ?, ?, NOW(), 'scheduled', NOW())",
            [$wid, $userId, "{$coachName} hat dir geschrieben",
             "/chat-rooms/{$roomId}", json_encode(['room_id' => $roomId, 'type' => 'sales'])]
        );
        $this->db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
             VALUES (?, ?, 'private_coach', ?, 'Persoenliche Kurs-Empfehlung', ?, 0, NOW())",
            [$userId, $wid, "\xF0\x9F\x92\xAC {$coachName}", "/chat-rooms/{$roomId}"]
        );
    }
}
