<?php
/**
 * glulando.de — Sales Chat Room Service v1.0
 * Erstellt dedizierte 1:1 Sales-Chatraeume fuer potentielle Kaeufer.
 *
 * Flow:
 *  1. SalesSignalDetector erkennt Kaufsignal
 *  2. Privater DM-Chatraum wird erstellt (Member + Coach)
 *  3. KI sendet ueberzeugende Eroeffnungsnachricht
 *  4. Voice-Clone-Nachricht vom Coach wird generiert + gesendet
 *  5. Auto-Follow-Up wenn keine Antwort (max 3x in 48h)
 *  6. Nach Kauf: Chatraum wird archiviert + bereinigt
 *
 * Wird vom SalesSignalDetector und Cron aufgerufen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesChatRoomService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai  = new AiService();
    }

    /**
     * Erstellt einen Sales-Chatraum und sendet Eroeffnung + Voice.
     * Returnt die sales_chat_rooms.id oder null.
     */
    public function createSalesRoom(int $wid, int $userId, int $courseId, string $hook, string $memberComment = ''): ?int
    {
        // Existiert schon ein aktiver Sales-Room fuer diesen Kurs?
        $existing = $this->db->queryOne(
            "SELECT id, room_id FROM sales_chat_rooms WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND status = 'active'",
            [$wid, $userId, $courseId]
        );
        if ($existing) return (int)$existing->id;

        // Admin + Kurs laden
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

        // Checkout-URL
        $checkoutUrl = !empty($course->stripe_price_id)
            ? "https://{$sub}.glulando.de/courses/{$courseId}/checkout"
            : (!empty($course->digistore_product_id)
                ? "https://www.digistore24.com/product/{$course->digistore_product_id}"
                : "https://{$sub}.glulando.de/courses/{$courseId}");

        // 1. Chat-Room erstellen (privater DM)
        $roomId = $this->db->insert(
            "INSERT INTO chat_rooms (webapp_id, type, name, description, avatar_emoji, is_public, created_by, max_members, is_active, created_at, updated_at)
             VALUES (?, 'dm', ?, ?, '\xF0\x9F\x8E\xAF', 0, ?, 2, 1, NOW(), NOW())",
            [$wid, "{$coachName} \xE2\x80\x94 Empfehlung", "Persoenliche Kurs-Empfehlung", $admin->id]
        );

        // Members hinzufuegen
        $this->db->execute("INSERT INTO chat_room_members (room_id, user_id, role, joined_at) VALUES (?, ?, 'owner', NOW())", [$roomId, $admin->id]);
        $this->db->execute("INSERT INTO chat_room_members (room_id, user_id, role, joined_at) VALUES (?, ?, 'member', NOW())", [$roomId, $userId]);

        // 2. Sales-Room tracken
        $salesId = $this->db->insert(
            "INSERT INTO sales_chat_rooms (webapp_id, room_id, user_id, course_id, checkout_url, status, next_followup_at, created_at)
             VALUES (?, ?, ?, ?, ?, 'active', DATE_ADD(NOW(), INTERVAL 4 HOUR), NOW())",
            [$wid, $roomId, $userId, $courseId, $checkoutUrl]
        );

        // 3. KI-Eroeffnungsnachricht generieren
        $openingMsg = $this->generateOpening($wid, $memberFirst, $coachName, $course, $checkoutUrl, $hook, $memberComment);
        if ($openingMsg) {
            $this->sendMessage($roomId, $admin->id, $openingMsg, 'text');
        }

        // 4. Voice-Clone-Nachricht generieren (async-freundlich, aber sofort)
        $voiceUrl = $this->generateVoiceMessage($wid, $courseId, $memberFirst, $coachName, $course, $hook);
        if ($voiceUrl) {
            $this->sendMessage($roomId, $admin->id, "\xF0\x9F\x8E\xA7 Ich hab dir eine persoenliche Nachricht aufgenommen:", 'text');
            $this->sendMessage($roomId, $admin->id, $voiceUrl, 'voice', $voiceUrl);
            $this->db->execute("UPDATE sales_chat_rooms SET voice_message_url = ? WHERE id = ?", [$voiceUrl, $salesId]);
        }

        // 5. Push an Member senden
        $this->sendPush($wid, $userId, $coachName, $roomId);

        return $salesId;
    }

    /**
     * Verarbeitet Follow-Ups fuer aktive Sales-Rooms (minutely Cron).
     */
    public function processFollowUps(int $limit = 5): array
    {
        $stats = ['sent' => 0, 'expired' => 0];

        $due = $this->db->query(
            "SELECT scr.*, c.title as course_title
             FROM sales_chat_rooms scr
             JOIN courses c ON c.id = scr.course_id
             WHERE scr.status = 'active' AND scr.next_followup_at <= NOW()
               AND scr.followup_count < scr.max_followups
             ORDER BY scr.next_followup_at ASC LIMIT ?",
            [$limit]
        );

        foreach ($due ?: [] as $room) {
            // Hat Member geantwortet? Dann kein Auto-Follow-Up
            $memberReply = $this->db->queryOne(
                "SELECT id FROM chat_room_messages WHERE room_id = ? AND sender_id = ? AND created_at > ? LIMIT 1",
                [$room->room_id, $room->user_id, $room->created_at]
            );

            if ($memberReply) {
                // Member hat geantwortet → Agent-Kontext ist aktiv, kein Follow-Up noetig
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

            // Naechstes Follow-Up planen oder expiren
            $nextDelay = match ($followupNum) { 1 => 12, 2 => 24, default => 48 }; // Stunden
            $nextFollowup = $followupNum >= $room->max_followups ? null : "DATE_ADD(NOW(), INTERVAL {$nextDelay} HOUR)";

            $this->db->execute(
                "UPDATE sales_chat_rooms SET followup_count = ?, next_followup_at = {$nextFollowup} WHERE id = ?",
                [$followupNum, $room->id]
            );
        }

        // Alte Rooms expiren (48h ohne Antwort + max Follow-Ups erreicht)
        $expired = $this->db->execute(
            "UPDATE sales_chat_rooms SET status = 'expired', archived_at = NOW()
             WHERE status = 'active' AND followup_count >= max_followups AND next_followup_at IS NULL
               AND created_at < DATE_SUB(NOW(), INTERVAL 72 HOUR)"
        );
        $stats['expired'] = $expired;

        return $stats;
    }

    /**
     * Wird vom Kauf-Webhook aufgerufen → archiviert den Sales-Room.
     */
    public static function handlePurchase(int $wid, int $userId, int $courseId): void
    {
        $db = Database::getInstance();
        $room = $db->queryOne(
            "SELECT id, room_id FROM sales_chat_rooms WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND status = 'active'",
            [$wid, $userId, $courseId]
        );
        if (!$room) return;

        // Glueckwunsch-Nachricht senden
        $admin = $db->queryOne("SELECT u.id, w.bubble_coach_name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]);
        if ($admin) {
            $db->insert(
                "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type, created_at) VALUES (?, ?, ?, 'text', NOW())",
                [$room->room_id, $admin->id, "\xF0\x9F\x8E\x89 Glueckwunsch! Du hast den Kurs freigeschaltet. Ich hab dir den Zugang eingerichtet — viel Spass beim Lernen! Der Kurs wartet unter 'Kurse' auf dich."]
            );
        }

        // Status auf purchased
        $db->execute("UPDATE sales_chat_rooms SET status = 'purchased', purchased_at = NOW() WHERE id = ?", [$room->id]);

        // Chat-Room nach 24h archivieren (nicht sofort — Member soll Glueckwunsch sehen)
        $db->execute("UPDATE sales_chat_rooms SET archived_at = DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id = ?", [$room->id]);

        // Conversion tracken
        SalesReplyService::trackPurchase($wid, $userId, $courseId, 0);
    }

    /**
     * Cleanup: Archivierte Rooms deaktivieren (daily Cron).
     */
    public static function cleanupArchived(): int
    {
        $db = Database::getInstance();
        // Rooms deren Archivierungszeit abgelaufen ist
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
        $sys = "Du bist Coach '{$coachName}' in einem privaten 1:1 Chat mit einem Member.\n"
            . "KONTEXT: Der Member hat in der Community etwas geschrieben das zeigt, dass er Hilfe braucht.\n"
            . "Kurs: \"{$course->title}\" ({$course->video_count} Videos"
            . ((float)($course->price ?? 0) > 0 ? ", {$course->price} EUR" : ", kostenlos") . ")\n"
            . "Enrollments: {$course->enrollments}\n"
            . "Checkout: {$checkoutUrl}\n\n"
            . "AUFGABE: Schreibe eine warme, persoenliche Eroeffnungsnachricht.\n"
            . "- Sprich {$memberFirst} mit Namen an\n"
            . "- Bezieh dich auf seinen Community-Beitrag\n"
            . "- Gib einen echten Tipp (Mehrwert zuerst!)\n"
            . "- Empfiehl den Kurs als Vertiefung, nicht als Werbung\n"
            . "- Ende mit dem Checkout-Link\n"
            . "- 150-250 Woerter. Wie eine echte WhatsApp von einem Coach.\n"
            . "- Kein Markdown, max 2 Emojis.";

        $result = $this->ai->chat($sys,
            [['role' => 'user', 'content' => "Sein Beitrag: \"{$comment}\"\nAufhaenger: {$hook}"]],
            '', $wid, 0.85, 350
        );
        $msg = trim($result['content'] ?? '');
        if (!str_contains($msg, $checkoutUrl)) $msg .= "\n\n\xF0\x9F\x91\x89 {$checkoutUrl}";
        return $msg ?: null;
    }

    private function generateVoiceMessage(int $wid, int $courseId, string $memberFirst, string $coachName, object $course, string $hook): ?string
    {
        $config = $this->db->queryOne("SELECT voice_enabled, voice_provider, voice_clone_id FROM coaching_agent_config WHERE webapp_id = ?", [$wid]);
        if (!$config || !$config->voice_enabled || empty($config->voice_clone_id)) return null;

        // Kurzes Voice-Skript generieren (30-45 Sek)
        $script = "Hey {$memberFirst}! Hier ist {$coachName}. "
            . "Ich hab gesehen dass du zum Thema \"{$course->title}\" Fragen hast. "
            . "Kurz vorab: {$hook}. "
            . "Ich hab dir oben einen Link geschickt — schau dir den Kurs an, "
            . "da ist alles drin was du brauchst. "
            . "Wenn du Fragen hast, schreib mir einfach hier. Bis gleich!";

        try {
            $voice = new CoachingVoiceService();
            $outFile = '/home/glulando/htdocs/glulando.de/storage/audio/sales_' . $wid . '_' . $courseId . '_' . uniqid() . '.mp3';
            $tts = TtsService::create($wid, 'elevenlabs');
            if (!$tts) return null;
            $tts = new TtsService('elevenlabs', IntegrationKeyHelper::getKey('elevenlabs', $wid), [
                'voice_id' => $config->voice_clone_id, 'model' => 'eleven_multilingual_v2',
            ]);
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
            1 => "Hey! Hast du dir \"{$courseTitle}\" schon angeschaut? Viele starten gerade damit und sind begeistert. Hier nochmal der Link: {$checkoutUrl}",
            2 => "Noch kurz zu \"{$courseTitle}\" — ich will nicht nerven, aber der Kurs passt wirklich perfekt zu deiner Frage. Falls du Bedenken hast, frag mich einfach!",
            3 => "Letzte Erinnerung: \"{$courseTitle}\" wartet auf dich. Danach melde ich mich nicht mehr dazu. Wenn du Fragen hast bin ich hier \xF0\x9F\x91\x8B {$checkoutUrl}",
        ];
        return $templates[$num] ?? null;
    }

    private function sendMessage(int $roomId, int $senderId, string $content, string $type, ?string $mediaUrl = null): void
    {
        $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type, media_url, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
            [$roomId, $senderId, $content, $type, $mediaUrl]
        );
        $this->db->execute("UPDATE chat_rooms SET last_message_at = NOW() WHERE id = ?", [$roomId]);
    }

    private function sendPush(int $wid, int $userId, string $coachName, int $roomId): void
    {
        $this->db->insert(
            "INSERT INTO agent_push_queue (webapp_id, user_id, push_type, title, body, action_url, action_data, scheduled_at, status, created_at)
             VALUES (?, ?, 'sales_chat', ?, '\xF0\x9F\x8E\xA7 + persoenliche Nachricht fuer dich', ?, ?, NOW(), 'scheduled', NOW())",
            [$wid, $userId, "{$coachName} hat dir geschrieben",
             "/chat-rooms/{$roomId}", json_encode(['room_id' => $roomId, 'type' => 'sales'])]
        );
        $this->db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
             VALUES (?, ?, 'private_coach', ?, 'Persoenliche Kurs-Empfehlung + Sprachnachricht', ?, 0, NOW())",
            [$userId, $wid, "\xF0\x9F\x92\xAC {$coachName}", "/chat-rooms/{$roomId}"]
        );
    }
}
