<?php
/**
 * glulando.de — Sales Chat Room Service v1.3
 * v1.3: Anti-Nerv-Paket (UX)
 *       - Max. 2 Follow-Ups statt 3 (Code-Cap, unabhaengig von DB-Wert)
 *       - Intervalle entzerrt: Opening -> 24h -> 72h (statt 4h/12h/24h)
 *       - Ruhezeiten: Versand nur 09:00-20:00 Europe/Berlin (DB laeuft UTC)
 *       - Follow-Up 1 ohne Link/Werbung: reine Rueckfrage + Opt-Out-Angebot
 *       - Opt-Out: "stopp"/"kein interesse" etc. in Member-Antwort -> Raum beendet
 *       - Global-Cooldown: max. 1 Sales-Raum pro Member / 7 Tage (alle Kurse)
 * v1.2: Compliance + Formatierung (EU AI Act Art. 50, UWG §5a)
 * v1.1: Bugfix — null-SQL in processFollowUps, unused var in voice, empty opening guard
 * v1.0: Dedizierte Sales-Chatraeume mit Voice-Clone + Follow-Up + Cleanup
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesChatRoomService
{
    // Kennzeichnung (EU AI Act Art. 50 + UWG \xC2\xA75a)
    private const AI_AD_PREFIX = "\xF0\x9F\xA4\x96 KI \xC2\xB7 \xF0\x9F\x93\xA2 Anzeige\n\n";
    // v1.3: nur KI-Kennzeichnung (Nachricht ohne Werbelink)
    private const AI_PREFIX    = "\xF0\x9F\xA4\x96 KI\n\n";
    private const AD_FOOTER    = "\n\n\xE2\x80\x94\n\xE2\x84\xB9\xEF\xB8\x8F Provisionslink \xE2\x80\x94 bei Kauf erh\xC3\xA4lt der Coach eine Verg\xC3\xBCtung.";

    // v1.3: harte Obergrenze + Ruhezeiten
    private const MAX_FOLLOWUPS = 2;
    private const QUIET_FROM_H  = 20; // ab 20:00 Berlin kein Versand
    private const QUIET_TO_H    = 9;  // vor 09:00 Berlin kein Versand
    private const COOLDOWN_DAYS = 7;

    private const STOP_WORDS = [
        'stopp', 'stop', 'kein interesse', 'nicht interessiert', 'kein bedarf',
        'bitte nicht mehr', 'nervt', 'lass mich', 'abbestellen', 'keine werbung',
    ];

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

        // v1.3: Global-Cooldown — nie zwei Pitches parallel, 7 Tage Pause nach dem letzten
        $busy = $this->db->queryOne(
            "SELECT id FROM sales_chat_rooms
             WHERE webapp_id = ? AND user_id = ?
               AND (status = 'active' OR created_at > DATE_SUB(NOW(), INTERVAL " . self::COOLDOWN_DAYS . " DAY))
             LIMIT 1",
            [$wid, $userId]
        );
        if ($busy) return null;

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

        // v1.3: erstes Follow-Up erst nach 24h (vorher 4h)
        $salesId = $this->db->insert(
            "INSERT INTO sales_chat_rooms (webapp_id, room_id, user_id, course_id, checkout_url, status, max_followups, next_followup_at, created_at)
             VALUES (?, ?, ?, ?, ?, 'active', ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())",
            [$wid, $roomId, $userId, $courseId, $checkoutUrl, self::MAX_FOLLOWUPS]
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

        // fail-silent — Push/Notification darf den Raum nie kaputt machen
        try {
            $this->sendPush($wid, $userId, $coachName, $roomId);
        } catch (\Throwable $e) {
            error_log("SalesChatRoom Push: " . $e->getMessage());
        }

        return $salesId;
    }

    /**
     * Follow-Ups verarbeiten.
     * v1.3: Ruhezeiten, Opt-Out-Erkennung, Cap auf MAX_FOLLOWUPS.
     */
    public function processFollowUps(int $limit = 5): array
    {
        $stats = ['sent' => 0, 'expired' => 0, 'stopped' => 0, 'deferred' => 0];

        // v1.3: Ruhezeiten (DB laeuft UTC, Zielzone Europe/Berlin)
        if (!$this->isSendWindowOpen()) {
            $stats['deferred'] = (int)$this->db->execute(
                "UPDATE sales_chat_rooms SET next_followup_at = ?
                 WHERE status = 'active' AND next_followup_at IS NOT NULL AND next_followup_at <= NOW()",
                [$this->nextWindowStartUtc()]
            );
            return $stats;
        }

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
                "SELECT id, content FROM chat_room_messages
                 WHERE room_id = ? AND sender_id = ? AND created_at > ?
                 ORDER BY id DESC LIMIT 1",
                [$room->room_id, $room->user_id, $room->created_at]
            );

            if ($memberReply) {
                if ($this->isOptOut((string)($memberReply->content ?? ''))) {
                    $this->db->execute(
                        "UPDATE sales_chat_rooms SET status = 'expired', next_followup_at = NULL, archived_at = NOW() WHERE id = ?",
                        [$room->id]
                    );
                    $stats['stopped']++;
                } else {
                    // Member ist im Gespraech -> keine automatischen Nachfassen mehr
                    $this->db->execute("UPDATE sales_chat_rooms SET next_followup_at = NULL WHERE id = ?", [$room->id]);
                }
                continue;
            }

            $maxFollowups = min((int)$room->max_followups, self::MAX_FOLLOWUPS);
            $followupNum  = (int)$room->followup_count + 1;
            if ($followupNum > $maxFollowups) {
                $this->db->execute("UPDATE sales_chat_rooms SET next_followup_at = NULL WHERE id = ?", [$room->id]);
                continue;
            }

            $msg = $this->generateFollowUp($room->course_title, $room->checkout_url, $followupNum, $maxFollowups);

            if ($msg) {
                $admin = $this->db->queryOne(
                    "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
                    [$room->webapp_id]
                );
                if ($admin) $this->sendMessage($room->room_id, $admin->id, $msg, 'text');
                $stats['sent']++;
            }

            if ($followupNum >= $maxFollowups) {
                $this->db->execute(
                    "UPDATE sales_chat_rooms SET followup_count = ?, next_followup_at = NULL WHERE id = ?",
                    [$followupNum, $room->id]
                );
            } else {
                // v1.3: 72h Abstand statt 12/24h
                $this->db->execute(
                    "UPDATE sales_chat_rooms SET followup_count = ?, next_followup_at = DATE_ADD(NOW(), INTERVAL 72 HOUR) WHERE id = ?",
                    [$followupNum, $room->id]
                );
            }
        }

        $expired = $this->db->execute(
            "UPDATE sales_chat_rooms SET status = 'expired', archived_at = NOW()
             WHERE status = 'active' AND followup_count >= max_followups AND next_followup_at IS NULL
               AND created_at < DATE_SUB(NOW(), INTERVAL 72 HOUR)"
        );
        $stats['expired'] = (int)$expired;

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

    /** v1.3: Sendefenster 09:00-20:00 Europe/Berlin, berechnet auf Basis der DB-Zeit (UTC). */
    private function isSendWindowOpen(): bool
    {
        $h = (int)$this->dbNowBerlin()->format('G');
        return $h >= self::QUIET_TO_H && $h < self::QUIET_FROM_H;
    }

    /** Naechster Fensterstart (09:00 Berlin) als UTC-String 'Y-m-d H:i:s'. */
    private function nextWindowStartUtc(): string
    {
        $berlin = $this->dbNowBerlin();
        $target = (clone $berlin)->setTime(self::QUIET_TO_H, 0, 0);
        if ($berlin >= $target) $target->modify('+1 day')->setTime(self::QUIET_TO_H, 0, 0);
        $target->setTimezone(new \DateTimeZone('UTC'));
        return $target->format('Y-m-d H:i:s');
    }

    private function dbNowBerlin(): \DateTime
    {
        try {
            $row = $this->db->queryOne("SELECT NOW() AS n");
            $dt = new \DateTime((string)($row->n ?? 'now'), new \DateTimeZone('UTC'));
        } catch (\Throwable $e) {
            $dt = new \DateTime('now', new \DateTimeZone('UTC'));
        }
        $dt->setTimezone(new \DateTimeZone('Europe/Berlin'));
        return $dt;
    }

    private function isOptOut(string $text): bool
    {
        $t = mb_strtolower(trim($text));
        if ($t === '') return false;
        foreach (self::STOP_WORDS as $w) {
            if (str_contains($t, $w)) return true;
        }
        return false;
    }

    private function generateOpening(int $wid, string $memberFirst, string $coachName, object $course, string $checkoutUrl, string $hook, string $comment): ?string
    {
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
        if (mb_strlen($msg) < 30) return null;
        if (!str_contains($msg, $checkoutUrl)) $msg .= "\n\n\xF0\x9F\x91\x89 {$checkoutUrl}";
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

    /**
     * v1.3: Follow-Up 1 = reine Rueckfrage OHNE Link/Werbung (nur KI-Label).
     *       Letztes Follow-Up = ein einziger Link + Werbe-Kennzeichnung + Opt-Out.
     */
    private function generateFollowUp(string $courseTitle, string $checkoutUrl, int $num, int $maxFollowups): ?string
    {
        $isLast = $num >= $maxFollowups;

        if (!$isLast) {
            $txt = "Kurze Rueckfrage: bist du beim Thema \"{$courseTitle}\" noch dran?\n\n"
                 . "Wenn ja, schreib mir einfach — dann helfe ich dir direkt weiter.\n\n"
                 . "Und wenn's gerade nicht passt, antworte mit \"Stopp\", dann lass ich dich damit in Ruhe \xF0\x9F\x91\x8D";
            return self::AI_PREFIX . $txt;
        }

        $txt = "Letzte Nachricht dazu, versprochen: falls \"{$courseTitle}\" fuer dich interessant ist, findest du ihn hier.\n\n"
             . "{$checkoutUrl}\n\n"
             . "Danach melde ich mich dazu nicht mehr. Bei Fragen bin ich aber jederzeit hier \xF0\x9F\x91\x8B";
        return self::AI_AD_PREFIX . $txt . self::AD_FOOTER;
    }

    /**
     * $isAi steuert chat_room_messages.is_ai (EU AI Act Art. 50).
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
