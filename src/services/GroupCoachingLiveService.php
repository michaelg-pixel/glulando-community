<?php
/**
 * GroupCoachingLiveService v3.1
 * v3.1: FIX Cover-Bild + Promo-Video werden jetzt direkt in posts.image_url/media_url gespeichert
 *        — funktioniert auch ohne JS-Patch (Detailansicht, Mobile-Listen)
 * v3.0: + 24h-Reminder, Evergreen-Video-Support, Room-Duplikation
 * v2.1: FIX Unicode-Escapes
 * v2.0: RSVP, klickbare Links, Reminder-Cron
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class GroupCoachingLiveService
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function onGoLive(int $roomId): array
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) return ['notifications' => 0, 'post' => false];

        // ★ v3.1: Bild + Video auch beim Live-Update setzen
        $media = $this->resolvePostMedia($room);
        $this->db->execute(
            "UPDATE posts SET content = ?, image_url = COALESCE(?, image_url),
                    media_url = COALESCE(?, media_url), media_type = COALESCE(?, media_type),
                    is_pinned = 1, updated_at = NOW()
             WHERE webapp_id = ? AND linked_type = 'coaching' AND linked_id = ? ORDER BY id DESC LIMIT 1",
            [
                $this->buildPostContent($room, 'live'),
                $media['image_url'], $media['media_url'], $media['media_type'],
                $room->webapp_id, $room->id
            ]
        );

        $registered = $this->db->query("SELECT user_id FROM group_coaching_participants WHERE room_id = ? AND status IN ('registered','active')", [$roomId]);
        $pushCount = 0;
        try {
            $push = new PushService();
            foreach ($registered as $r) {
                $push->sendToUser((int)$r->user_id, $room->webapp_id, [
                    'title' => "LIVE: {$room->title}", 'body' => 'Die Session hat begonnen - jetzt beitreten!',
                    'url' => '/group-coaching/' . $room->id, 'tag' => 'gc-live-' . $room->id
                ]);
                $pushCount++;
            }
            $push->sendToWebapp($room->webapp_id, "Coaching LIVE: {$room->title}", 'Jetzt beitreten!', '/group-coaching/' . $room->id, 'member');
        } catch (\Throwable $e) {}
        return ['notifications' => $pushCount, 'post' => true];
    }

    public function onScheduled(int $roomId): int
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room || !$room->scheduled_at) return 0;
        $admin = $this->db->queryOne("SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 1", [$room->webapp_id]);
        if ($admin) {
            $this->db->execute("DELETE FROM posts WHERE webapp_id = ? AND linked_type = 'coaching' AND linked_id = ?", [$room->webapp_id, $room->id]);
            // ★ v3.1: image_url + media_url + media_type direkt setzen
            $media = $this->resolvePostMedia($room);
            $this->db->insert(
                "INSERT INTO posts (webapp_id, user_id, content, image_url, media_url, media_type, linked_type, linked_id, is_pinned)
                 VALUES (?, ?, ?, ?, ?, ?, 'coaching', ?, 1)",
                [
                    $room->webapp_id, $admin->id, $this->buildPostContent($room, 'scheduled'),
                    $media['image_url'], $media['media_url'], $media['media_type'] ?: 'none',
                    $room->id
                ]
            );
        }
        $dt = date('d.m. H:i', strtotime($room->scheduled_at));
        return $this->notifyAll($room->webapp_id, 'group_coaching_scheduled', 'Neue Coaching-Session', "\"{$room->title}\" am {$dt} Uhr", '/group-coaching');
    }

    /** RSVP mit 24h + 1h + 5min Reminder */
    public function register(int $roomId, int $userId): array
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) return ['success' => false, 'error' => 'Nicht gefunden'];
        if (!in_array($room->status, ['scheduled', 'live'])) return ['success' => false, 'error' => 'Nicht verfuegbar'];

        if ($room->max_participants > 0) {
            $cnt = $this->db->queryOne("SELECT COUNT(*) as c FROM group_coaching_participants WHERE room_id = ? AND status IN ('registered','active')", [$roomId]);
            if (($cnt->c ?? 0) >= $room->max_participants) {
                if ($room->waitlist_enabled) return ['success' => true, 'waitlisted' => true, 'position' => (new CoachingNotificationService())->addToWaitlist($roomId, $userId)['position'] ?? 0];
                return ['success' => false, 'error' => 'Voll'];
            }
        }

        $existing = $this->db->queryOne("SELECT id, status FROM group_coaching_participants WHERE room_id = ? AND user_id = ?", [$roomId, $userId]);
        if ($existing) {
            if ($existing->status === 'registered') return ['success' => true, 'already' => true];
            $this->db->execute("UPDATE group_coaching_participants SET status = 'registered', left_at = NULL WHERE id = ?", [$existing->id]);
        } else {
            $this->db->insert("INSERT INTO group_coaching_participants (room_id, user_id, status) VALUES (?, ?, 'registered')", [$roomId, $userId]);
        }

        if ($room->reminder_enabled && $room->scheduled_at) {
            $ts = strtotime($room->scheduled_at);
            if ($ts > time() + 86500) $this->scheduleReminder($roomId, $userId, 'reminder_24h', $ts - 86400);
            if ($ts > time() + 3700)  $this->scheduleReminder($roomId, $userId, 'reminder_1h', $ts - 3600);
            if ($ts > time() + 400)   $this->scheduleReminder($roomId, $userId, 'reminder_5min', $ts - 300);
        }

        $count = $this->db->queryOne("SELECT COUNT(*) as c FROM group_coaching_participants WHERE room_id = ? AND status IN ('registered','active')", [$roomId]);
        return ['success' => true, 'registered' => true, 'participant_count' => (int)($count->c ?? 0), 'max' => (int)$room->max_participants];
    }

    public function unregister(int $roomId, int $userId): array
    {
        $this->db->execute("UPDATE group_coaching_participants SET status = 'left', left_at = NOW() WHERE room_id = ? AND user_id = ? AND status = 'registered'", [$roomId, $userId]);
        $this->db->execute("DELETE FROM group_coaching_reminders WHERE room_id = ? AND user_id = ? AND status = 'scheduled'", [$roomId, $userId]);
        (new CoachingNotificationService())->promoteFromWaitlist($roomId);
        return ['success' => true];
    }

    /** Reminder senden — 24h, 1h, 5min */
    public function processReminders(): array
    {
        $stats = ['sent' => 0, 'failed' => 0];
        $due = $this->db->query(
            "SELECT r.*, gcr.title as room_title, gcr.webapp_id, gcr.session_mode, gcr.evergreen_enabled
             FROM group_coaching_reminders r
             JOIN group_coaching_rooms gcr ON gcr.id = r.room_id
             WHERE r.status = 'scheduled' AND r.channel = 'push'
             AND r.scheduled_for <= NOW() AND gcr.status IN ('scheduled', 'live') LIMIT 50"
        );
        $push = new PushService();
        foreach ($due as $rem) {
            try {
                $title = match($rem->type) {
                    'reminder_24h' => "Morgen: {$rem->room_title}",
                    'reminder_5min' => "In 5 Min: {$rem->room_title}",
                    default => "In 1 Stunde: {$rem->room_title}",
                };
                $isEvergreen = $rem->evergreen_enabled || $rem->session_mode === 'evergreen';
                $body = match($rem->type) {
                    'reminder_24h' => $isEvergreen ? 'Morgen startet dein Video-Coaching. Bereite deine Fragen vor!' : 'Morgen findet deine Coaching-Session statt. Sei dabei!',
                    'reminder_5min' => 'Gleich geht es los! Jetzt beitreten.',
                    default => $rem->personalization_text ?: 'Deine Session startet in einer Stunde!',
                };
                $push->sendToUser((int)$rem->user_id, (int)$rem->webapp_id, [
                    'title' => $title, 'body' => $body, 'url' => '/group-coaching/' . $rem->room_id, 'tag' => 'gc-rem-' . $rem->room_id
                ]);
                $this->db->execute("UPDATE group_coaching_reminders SET status = 'sent', sent_at = NOW() WHERE id = ?", [$rem->id]);
                $stats['sent']++;
            } catch (\Throwable $e) {
                $this->db->execute("UPDATE group_coaching_reminders SET status = 'failed' WHERE id = ?", [$rem->id]);
                $stats['failed']++;
            }
        }
        return $stats;
    }

    /** Room duplizieren (Evergreen: gleiche Einstellungen, neuer Termin) */
    public function duplicateRoom(int $roomId, ?string $newScheduledAt = null): ?int
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) return null;

        $newId = $this->db->insert(
            "INSERT INTO group_coaching_rooms (webapp_id, title, description, thumbnail_url, scheduled_at, duration_minutes, max_participants, access_level, pricing_type,
             ai_enabled, ai_provider, ai_model, ai_system_prompt, rag_enabled, voice_enabled, voice_provider, voice_id, voice_auto_play,
             context_loading_enabled, context_max_memories, moderation_mode, allow_direct_messages, waitlist_enabled, pre_questions_enabled, reminder_enabled, noshow_followup_enabled,
             auto_pitch_enabled, meeting_type, meeting_url, video_enabled, video_provider, video_room_name,
             evergreen_video_url, evergreen_video_thumbnail, evergreen_enabled, template_room_id, session_mode,
             credit_tier, status, created_by)
             VALUES (?,?,?,?,?,?,?,?,?, ?,?,?,?,?,?,?,?,?, ?,?,?,?,?,?,?,?, ?,?,?,?,?,?, ?,?,?,?,?, ?,?,?)",
            [
                $room->webapp_id, $room->title, $room->description, $room->thumbnail_url,
                $newScheduledAt ?: null, $room->duration_minutes, $room->max_participants, $room->access_level, $room->pricing_type,
                $room->ai_enabled, $room->ai_provider, $room->ai_model, $room->ai_system_prompt, $room->rag_enabled,
                $room->voice_enabled, $room->voice_provider, $room->voice_id, $room->voice_auto_play,
                $room->context_loading_enabled, $room->context_max_memories, $room->moderation_mode, $room->allow_direct_messages,
                $room->waitlist_enabled, $room->pre_questions_enabled, $room->reminder_enabled, $room->noshow_followup_enabled,
                $room->auto_pitch_enabled, $room->meeting_type, $room->meeting_url,
                $room->video_enabled, $room->video_provider, $room->video_enabled ? 'glulando-gc-' . time() . '-' . substr(md5(time()), 0, 6) : null,
                $room->evergreen_video_url, $room->evergreen_video_thumbnail, $room->evergreen_enabled, $roomId, $room->session_mode,
                $room->credit_tier, $newScheduledAt ? 'scheduled' : 'draft', $room->created_by
            ]
        );

        if ($newScheduledAt && $newId) {
            $this->onScheduled($newId);
        }

        return $newId;
    }

    // ═══ Helpers ═══

    /** ★ v3.1: Auflösung von Cover/Video → image_url + media_url für posts-Tabelle */
    private function resolvePostMedia(object $room): array
    {
        $thumb = $room->thumbnail_url ?: ($room->evergreen_video_thumbnail ?? null);
        $video = $room->evergreen_video_url ?? null;

        // Bild bevorzugt aus thumbnail_url, fallback auf Video-Thumbnail
        $imageUrl = $thumb ?: null;

        // Video → media_url + media_type
        $mediaUrl = null;
        $mediaType = null;
        if ($video) {
            $mediaUrl = $video;
            $mediaType = 'video';
        }

        return [
            'image_url'  => $imageUrl,
            'media_url'  => $mediaUrl,
            'media_type' => $mediaType,
        ];
    }

    private function buildPostContent(object $room, string $mode): string
    {
        $isEvergreen = ($room->session_mode ?? '') === 'evergreen' || ($room->evergreen_enabled ?? false);
        $c = '';
        if ($mode === 'live') {
            $c .= "\u{1F534} **LIVE: {$room->title}**\n\n";
            $c .= ($room->description ? "{$room->description}\n\n" : '');
            $voice = $room->voice_enabled ? ' mit Voice-Antworten' : '';
            $video = $isEvergreen ? ' Video-Coaching + KI-Chat.' : '';
            $maxP = $room->max_participants > 0 ? " (max. {$room->max_participants} Teilnehmer)" : '';
            $c .= ($isEvergreen ? "Video-Coaching mit KI-Begleitung{$maxP}." : "KI-Coach antwortet auf deine Fragen{$voice}{$maxP}.") . "\n\n";
            $c .= "[gc-join:{$room->id}]";
        } else {
            $dt = date('d.m.Y', strtotime($room->scheduled_at));
            $time = date('H:i', strtotime($room->scheduled_at));
            $c .= "\u{1F4C5} **{$room->title}**\n\n";
            $c .= ($room->description ? "{$room->description}\n\n" : '');
            $type = $isEvergreen ? 'Video-Coaching' : ($room->voice_enabled ? 'Voice-Coaching' : 'KI-Coaching');
            $maxP = $room->max_participants > 0 ? " (max. {$room->max_participants} Pl\u{00E4}tze)" : '';
            $c .= "\u{1F4C6} **{$dt} um {$time} Uhr** \u{2014} {$type}{$maxP}\n\n";
            $c .= "[gc-rsvp:{$room->id}]";
        }
        return $c;
    }

    private function scheduleReminder(int $rid, int $uid, string $type, int $ts): void
    {
        $this->db->insert(
            "INSERT INTO group_coaching_reminders (room_id, user_id, type, channel, status, scheduled_for) VALUES (?, ?, ?, 'push', 'scheduled', FROM_UNIXTIME(?))
             ON DUPLICATE KEY UPDATE status = 'scheduled', scheduled_for = VALUES(scheduled_for)",
            [$rid, $uid, $type, $ts]
        );
    }

    private function notifyAll(int $wid, string $type, string $title, string $msg, string $link): int
    {
        $members = $this->db->query("SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'member' AND u.status = 'active'", [$wid]);
        foreach ($members as $m) $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link) VALUES (?, ?, ?, ?, ?, ?)", [$m->id, $wid, $type, $title, $msg, $link]);
        return count($members);
    }
}
