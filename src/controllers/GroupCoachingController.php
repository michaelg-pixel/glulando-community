<?php
/**
 * glulando.de — GroupCoachingController v2.1
 * 
 * v2.1: Boolean-Felder werden zu int gecastet (MySQL tinyint Kompatibilität)
 * v2.0: Credit-Tier, Warteliste, Pre-Questions, Reminder-Kaskade, No-Show Follow-Up
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CoachingNotificationService;
use Glulando\Services\CreditService;

class GroupCoachingController
{
    private Database $db;

    /** Felder die als tinyint(1) in der DB liegen */
    private const BOOL_FIELDS = [
        'ai_enabled','rag_enabled','voice_enabled','voice_auto_play',
        'context_loading_enabled','allow_direct_messages',
        'waitlist_enabled','pre_questions_enabled','reminder_enabled','noshow_followup_enabled'
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Castet Boolean-Felder zu 0/1 für MySQL tinyint */
    private function castBools(array &$d): void
    {
        foreach (self::BOOL_FIELDS as $f) {
            if (array_key_exists($f, $d)) {
                $d[$f] = (int)(bool)$d[$f];
            }
        }
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN: Räume verwalten
    // ═══════════════════════════════════════════════════════════

    public function adminListRooms(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);

        $rooms = $this->db->query(
            "SELECT gcr.*, u.name AS created_by_name,
                    (SELECT COUNT(*) FROM group_coaching_participants p
                     WHERE p.room_id = gcr.id AND p.status = 'active') AS active_participants,
                    (SELECT COUNT(*) FROM group_coaching_messages m
                     WHERE m.room_id = gcr.id) AS total_messages,
                    (SELECT COUNT(*) FROM group_coaching_waitlist w
                     WHERE w.room_id = gcr.id AND w.status = 'waiting') AS waitlist_count,
                    (SELECT COUNT(*) FROM group_coaching_pre_questions pq
                     WHERE pq.room_id = gcr.id AND pq.status = 'open') AS pre_question_count
             FROM group_coaching_rooms gcr
             LEFT JOIN users u ON gcr.created_by = u.id
             WHERE gcr.webapp_id = ?
             ORDER BY gcr.status = 'live' DESC, gcr.scheduled_at DESC, gcr.created_at DESC",
            [$webapp->id]
        );

        $credits = (new CreditService())->getWebappBalance($webapp->id);
        Response::success(['rooms' => $rooms, 'credit_balance' => $credits]);
    }

    public function adminCreateRoom(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $d      = $this->input();
        $this->castBools($d);

        if (empty($d['title'])) Response::error('Titel ist erforderlich', 422);

        $voiceId = $d['voice_id'] ?? null;
        if (!$voiceId) {
            $cfg = $this->db->queryOne(
                "SELECT elevenlabs_voice_id FROM webapp_api_configs WHERE webapp_id = ?",
                [$webapp->id]
            );
            $voiceId = $cfg->elevenlabs_voice_id ?? null;
        }

        $tier = $d['credit_tier'] ?? 'basic';
        if (!in_array($tier, ['basic', 'smart', 'premium'])) $tier = 'basic';

        if ($tier !== 'basic') {
            $featureKey = $tier === 'premium' ? 'coaching_premium' : 'coaching_smart';
            $cs = new CreditService();
            $cost = $cs->getCost($featureKey);
            if (!$cs->webappHasCredits($webapp->id, $cost)) {
                Response::error("Nicht genug Credits. Benötigt: {$cost}", 402);
            }
        }

        $roomId = $this->db->insert(
            "INSERT INTO group_coaching_rooms
             (webapp_id, title, description, thumbnail_url, scheduled_at, duration_minutes,
              max_participants, access_level, ai_enabled, ai_provider, ai_model, ai_system_prompt,
              rag_enabled, voice_enabled, voice_provider, voice_id, voice_auto_play,
              context_loading_enabled, context_max_memories, moderation_mode,
              allow_direct_messages, waitlist_enabled, pre_questions_enabled,
              reminder_enabled, noshow_followup_enabled, credit_tier, status, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [
                $webapp->id, $d['title'], $d['description'] ?? null, $d['thumbnail_url'] ?? null,
                $d['scheduled_at'] ?? null, (int)($d['duration_minutes'] ?? 60),
                (int)($d['max_participants'] ?? 10), $d['access_level'] ?? 'member',
                $d['ai_enabled'] ?? 1, $d['ai_provider'] ?? 'gemini',
                $d['ai_model'] ?? 'gemini-2.0-flash', $d['ai_system_prompt'] ?? null,
                $d['rag_enabled'] ?? 1, $d['voice_enabled'] ?? 1,
                $d['voice_provider'] ?? 'elevenlabs', $voiceId, $d['voice_auto_play'] ?? 0,
                $d['context_loading_enabled'] ?? 1, (int)($d['context_max_memories'] ?? 10),
                $d['moderation_mode'] ?? 'open', $d['allow_direct_messages'] ?? 0,
                $d['waitlist_enabled'] ?? 1, $d['pre_questions_enabled'] ?? 1,
                $d['reminder_enabled'] ?? 1, $d['noshow_followup_enabled'] ?? 1,
                $tier,
                !empty($d['scheduled_at']) ? 'scheduled' : 'draft', $user->sub
            ]
        );

        $notifStats = null;
        if (!empty($d['scheduled_at']) && $tier !== 'basic') {
            $notifStats = (new CoachingNotificationService())->onSessionCreated($roomId);
        }

        Response::success([
            'id' => $roomId,
            'credit_tier' => $tier,
            'notifications' => $notifStats
        ], 'Coaching-Raum erstellt', 201);
    }

    public function adminUpdateRoom(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $d      = $this->input();
        $this->castBools($d);
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT id FROM group_coaching_rooms WHERE id = ? AND webapp_id = ?",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden', 404);

        $allowed = ['title','description','thumbnail_url','scheduled_at','duration_minutes',
                    'max_participants','access_level','ai_enabled','ai_provider','ai_model',
                    'ai_system_prompt','rag_enabled','voice_enabled','voice_provider','voice_id',
                    'voice_auto_play','context_loading_enabled','context_max_memories',
                    'moderation_mode','allow_direct_messages','credit_tier',
                    'waitlist_enabled','pre_questions_enabled','reminder_enabled','noshow_followup_enabled'];

        $sets = []; $bind = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $d)) { $sets[] = "$f = ?"; $bind[] = $d[$f]; }
        }
        if (empty($sets)) Response::error('Keine Aenderungen', 422);

        $bind[] = $roomId;
        $this->db->execute("UPDATE group_coaching_rooms SET " . implode(', ', $sets) . " WHERE id = ?", $bind);
        Response::success(null, 'Raum aktualisiert');
    }

    public function adminUpdateRoomStatus(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $d      = $this->input();
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT * FROM group_coaching_rooms WHERE id = ? AND webapp_id = ?",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden', 404);

        $newStatus = $d['status'] ?? '';
        $valid = [
            'draft' => ['scheduled','live'], 'scheduled' => ['live','draft'],
            'live' => ['ended'], 'ended' => ['archived'],
        ];
        if (!in_array($newStatus, $valid[$room->status] ?? [])) {
            Response::error("Ungueltiger Status-Wechsel: {$room->status} -> {$newStatus}", 422);
        }

        $extra = '';
        if ($newStatus === 'live')  $extra = ', started_at = NOW()';
        if ($newStatus === 'ended') $extra = ', ended_at = NOW()';

        $this->db->execute(
            "UPDATE group_coaching_rooms SET status = ? $extra WHERE id = ?",
            [$newStatus, $roomId]
        );

        $notifStats = null;
        if ($newStatus === 'ended') {
            $this->generateSummary($roomId);
            $notifStats = (new CoachingNotificationService())->onSessionEnded($roomId);
        }

        Response::success(['notifications' => $notifStats], "Status auf '$newStatus' gesetzt");
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN: Pre-Questions + Agenda
    // ═══════════════════════════════════════════════════════════

    public function adminPreQuestions(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $ns = new CoachingNotificationService();
        $questions = $ns->getPreQuestions($roomId);
        Response::success(['questions' => $questions]);
    }

    public function adminGenerateAgenda(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $ns = new CoachingNotificationService();
        $agenda = $ns->generateAgendaFromQuestions($roomId);
        Response::success(['agenda' => $agenda]);
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN: Credit-Vorschau
    // ═══════════════════════════════════════════════════════════

    public function adminCreditPreview(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $cs     = new CreditService();

        $tiers = [
            'basic'   => ['credits' => 0, 'features' => ['Manuelles Einladen', 'Kein Voice', 'Keine KI-Moderation']],
            'smart'   => [
                'credits'  => $cs->getCost('coaching_smart'),
                'features' => ['Google TTS Voice-Einladung', 'KI-Agenda', 'Reminder-Kaskade', 'Session-Zusammenfassung'],
                'margin'   => $cs->getCostDetails('coaching_smart')['margin_pct']
            ],
            'premium' => [
                'credits'  => $cs->getCost('coaching_premium'),
                'features' => ['ElevenLabs Voice Clone', 'Personalisierte Nachrichten', 'KI-Moderation live', 'Transkription', 'No-Show Follow-Up'],
                'noshow_per_member' => $cs->getCost('coaching_noshow_voice'),
                'margin' => $cs->getCostDetails('coaching_premium')['margin_pct']
            ],
        ];

        Response::success([
            'tiers' => $tiers,
            'balance' => $cs->getWebappBalance($webapp->id)
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN: Moderation
    // ═══════════════════════════════════════════════════════════

    public function adminParticipants(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $participants = $this->db->query(
            "SELECT p.*, u.name, u.avatar_url, uip.niche, uip.experience_level,
                    (SELECT COUNT(*) FROM group_coaching_messages m
                     WHERE m.room_id = p.room_id AND m.user_id = p.user_id) AS msg_count
             FROM group_coaching_participants p
             JOIN users u ON p.user_id = u.id
             LEFT JOIN user_intent_profiles uip ON p.user_id = uip.user_id
             JOIN group_coaching_rooms r ON p.room_id = r.id
             WHERE p.room_id = ? AND r.webapp_id = ?
             ORDER BY p.status = 'hand_raised' DESC, p.joined_at ASC",
            [$roomId, $webapp->id]
        );

        $handRaises = $this->db->query(
            "SELECT h.*, u.name FROM group_coaching_hand_raises h
             JOIN users u ON h.user_id = u.id
             WHERE h.room_id = ? AND h.status = 'waiting' ORDER BY h.position ASC",
            [$roomId]
        );

        $waitlist = $this->db->query(
            "SELECT w.*, u.name FROM group_coaching_waitlist w
             JOIN users u ON w.user_id = u.id
             WHERE w.room_id = ? AND w.status = 'waiting' ORDER BY w.position ASC",
            [$roomId]
        );

        Response::success([
            'participants' => $participants,
            'hand_raises' => $handRaises,
            'waitlist' => $waitlist,
            'count' => count($participants)
        ]);
    }

    public function adminUpdateParticipant(array $params): void
    {
        $d = $this->input();
        $roomId = (int)($params['id'] ?? 0);
        $userId = (int)($params['userId'] ?? 0);
        $status = $d['status'] ?? '';

        if (!in_array($status, ['active','muted','kicked'])) {
            Response::error('Ungueltiger Status', 422);
        }

        $this->db->execute(
            "UPDATE group_coaching_participants SET status = ? WHERE room_id = ? AND user_id = ?",
            [$status, $roomId, $userId]
        );

        if ($status === 'kicked') {
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message)
                 SELECT ?, r.webapp_id, 'group_coaching_kicked', 'Coaching-Session beendet',
                        'Du wurdest aus der Coaching-Session entfernt.'
                 FROM group_coaching_rooms r WHERE r.id = ?",
                [$userId, $roomId]
            );
            (new CoachingNotificationService())->promoteFromWaitlist($roomId);
        }

        Response::success(null, "Teilnehmer-Status: $status");
    }

    public function adminHandleHandRaise(array $params): void
    {
        $d = $this->input();
        $roomId = (int)($params['id'] ?? 0);
        $raiseId = (int)($params['raiseId'] ?? 0);
        $action = $d['action'] ?? '';

        if ($action === 'activate') {
            $this->db->execute(
                "UPDATE group_coaching_hand_raises SET status = 'active', activated_at = NOW() WHERE id = ? AND room_id = ?",
                [$raiseId, $roomId]
            );
            $raise = $this->db->queryOne("SELECT user_id FROM group_coaching_hand_raises WHERE id = ?", [$raiseId]);
            if ($raise) {
                $this->db->execute(
                    "UPDATE group_coaching_participants SET status = 'active' WHERE room_id = ? AND user_id = ?",
                    [$roomId, $raise->user_id]
                );
            }
        } elseif ($action === 'dismiss') {
            $this->db->execute(
                "UPDATE group_coaching_hand_raises SET status = 'dismissed' WHERE id = ? AND room_id = ?",
                [$raiseId, $roomId]
            );
        }

        Response::success(null, "Hand-Raise $action");
    }

    public function adminModerateMessage(array $params): void
    {
        $user = $this->auth();
        $d    = $this->input();
        $roomId    = (int)($params['id'] ?? 0);
        $messageId = (int)($params['messageId'] ?? 0);
        $status    = $d['status'] ?? '';

        if (!in_array($status, ['approved','rejected'])) {
            Response::error('Ungueltiger Moderationsstatus', 422);
        }

        $this->db->execute(
            "UPDATE group_coaching_messages SET moderation_status = ?, moderated_by = ? WHERE id = ? AND room_id = ?",
            [$status, $user->sub, $messageId, $roomId]
        );

        if ($status === 'approved') {
            $msg = $this->db->queryOne("SELECT * FROM group_coaching_messages WHERE id = ?", [$messageId]);
            if ($msg && $msg->role === 'user') {
                $aiResponse = $this->generateAiResponse($roomId, $msg);
                Response::success(['ai_response' => $aiResponse], "Nachricht freigegeben");
                return;
            }
        }

        Response::success(null, "Nachricht $status");
    }

    // ═══════════════════════════════════════════════════════════
    // MEMBER: Räume & Interaktion
    // ═══════════════════════════════════════════════════════════

    public function listAvailableRooms(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);

        $userObj = $this->db->queryOne("SELECT access_level FROM users WHERE id = ?", [$user->sub]);
        $levels = "'free','member'";
        if ($userObj && $userObj->access_level === 'premium') $levels .= ",'premium'";

        $rooms = $this->db->query(
            "SELECT r.id, r.title, r.description, r.thumbnail_url, r.scheduled_at,
                    r.duration_minutes, r.max_participants, r.status, r.voice_enabled,
                    r.moderation_mode, r.pre_questions_enabled, r.waitlist_enabled,
                    (SELECT COUNT(*) FROM group_coaching_participants p
                     WHERE p.room_id = r.id AND p.status = 'active') AS participant_count,
                    (SELECT 1 FROM group_coaching_participants p2
                     WHERE p2.room_id = r.id AND p2.user_id = ?) AS is_joined,
                    (SELECT 1 FROM group_coaching_waitlist w
                     WHERE w.room_id = r.id AND w.user_id = ? AND w.status = 'waiting') AS is_waitlisted
             FROM group_coaching_rooms r
             WHERE r.webapp_id = ? AND r.status IN ('scheduled','live')
             AND r.access_level IN ($levels)
             ORDER BY r.status = 'live' DESC, r.scheduled_at ASC",
            [$user->sub, $user->sub, $webapp->id]
        );

        Response::success(['rooms' => $rooms]);
    }

    public function joinRoom(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT * FROM group_coaching_rooms WHERE id = ? AND webapp_id = ?",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden', 404);
        if ($room->status !== 'live') Response::error('Raum ist nicht aktiv', 403);

        if ($room->max_participants > 0) {
            $cnt = $this->db->queryOne(
                "SELECT COUNT(*) AS c FROM group_coaching_participants WHERE room_id = ? AND status = 'active'",
                [$roomId]
            );
            if ($cnt->c >= $room->max_participants) {
                if ($room->waitlist_enabled) {
                    $ns = new CoachingNotificationService();
                    $result = $ns->addToWaitlist($roomId, $user->sub);
                    Response::success(['waitlisted' => true, 'position' => $result['position']],
                        'Raum ist voll. Du bist auf der Warteliste.');
                    return;
                }
                Response::error('Raum ist voll', 403);
            }
        }

        $existing = $this->db->queryOne(
            "SELECT id, status FROM group_coaching_participants WHERE room_id = ? AND user_id = ?",
            [$roomId, $user->sub]
        );
        if ($existing) {
            if ($existing->status === 'kicked') Response::error('Du wurdest entfernt', 403);
            $this->db->execute(
                "UPDATE group_coaching_participants SET status = 'active', left_at = NULL, last_activity_at = NOW() WHERE id = ?",
                [$existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO group_coaching_participants (room_id, user_id) VALUES (?, ?)",
                [$roomId, $user->sub]
            );
        }

        $messages = $this->loadMessages($roomId, 50);
        $participants = $this->db->query(
            "SELECT p.user_id, u.name, u.avatar_url, p.status
             FROM group_coaching_participants p JOIN users u ON p.user_id = u.id
             WHERE p.room_id = ? AND p.status IN ('active','hand_raised')
             ORDER BY p.joined_at ASC",
            [$roomId]
        );

        Response::success(['room' => $room, 'messages' => $messages, 'participants' => $participants, 'joined' => true]);
    }

    public function leaveRoom(array $params): void
    {
        $user   = $this->auth();
        $roomId = (int)($params['id'] ?? 0);

        $this->db->execute(
            "UPDATE group_coaching_participants SET left_at = NOW() WHERE room_id = ? AND user_id = ?",
            [$roomId, $user->sub]
        );
        $this->db->execute(
            "UPDATE group_coaching_hand_raises SET status = 'dismissed' WHERE room_id = ? AND user_id = ? AND status = 'waiting'",
            [$roomId, $user->sub]
        );

        (new CoachingNotificationService())->promoteFromWaitlist($roomId);
        Response::success(null, 'Raum verlassen');
    }

    public function submitPreQuestion(array $params): void
    {
        $user   = $this->auth();
        $d      = $this->input();
        $roomId = (int)($params['id'] ?? 0);
        $question = trim($d['question'] ?? '');

        if (empty($question)) Response::error('Frage darf nicht leer sein', 422);

        $ns = new CoachingNotificationService();
        $id = $ns->submitPreQuestion($roomId, $user->sub, $question);
        Response::success(['id' => $id], 'Frage eingereicht');
    }

    public function getPreQuestions(array $params): void
    {
        $roomId = (int)($params['id'] ?? 0);
        $ns = new CoachingNotificationService();
        Response::success(['questions' => $ns->getPreQuestions($roomId)]);
    }

    public function upvotePreQuestion(array $params): void
    {
        $qId = (int)($params['questionId'] ?? 0);
        $this->db->execute(
            "UPDATE group_coaching_pre_questions SET upvotes = upvotes + 1 WHERE id = ?", [$qId]
        );
        Response::success(null, 'Upvote');
    }

    public function joinWaitlist(array $params): void
    {
        $user   = $this->auth();
        $roomId = (int)($params['id'] ?? 0);

        $ns = new CoachingNotificationService();
        $result = $ns->addToWaitlist($roomId, $user->sub);
        Response::success($result);
    }

    public function sendMessage(array $params): void
    {
        $user   = $this->auth();
        $d      = $this->input();
        $roomId = (int)($params['id'] ?? 0);
        $content = trim($d['content'] ?? '');

        if (empty($content)) Response::error('Nachricht darf nicht leer sein', 422);

        $participant = $this->db->queryOne(
            "SELECT status FROM group_coaching_participants WHERE room_id = ? AND user_id = ?",
            [$roomId, $user->sub]
        );
        if (!$participant || !in_array($participant->status, ['active','hand_raised'])) {
            Response::error('Du bist nicht in diesem Raum oder stumm geschaltet', 403);
        }

        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ? AND status = 'live'", [$roomId]);
        if (!$room) Response::error('Raum ist nicht aktiv', 403);

        $modStatus = ($room->moderation_mode === 'moderated') ? 'pending' : 'approved';

        $msgId = $this->db->insert(
            "INSERT INTO group_coaching_messages (room_id, user_id, role, content, moderation_status) VALUES (?,?,'user',?,?)",
            [$roomId, $user->sub, $content, $modStatus]
        );

        $this->db->execute(
            "UPDATE group_coaching_participants SET messages_sent = messages_sent + 1, last_activity_at = NOW() WHERE room_id = ? AND user_id = ?",
            [$roomId, $user->sub]
        );

        $userMsg = $this->db->queryOne(
            "SELECT m.*, u.name AS user_name FROM group_coaching_messages m JOIN users u ON m.user_id = u.id WHERE m.id = ?",
            [$msgId]
        );

        if ($modStatus === 'pending') {
            Response::success(['message' => $userMsg, 'ai_response' => null, 'moderation' => 'pending']);
            return;
        }

        $aiResponse = null;
        if ($room->ai_enabled) {
            $aiResponse = $this->generateAiResponse($roomId, $userMsg);
        }

        Response::success(['message' => $userMsg, 'ai_response' => $aiResponse, 'moderation' => 'approved']);
    }

    public function getMessages(array $params): void
    {
        $roomId  = (int)($params['id'] ?? 0);
        $afterId = (int)($_GET['after_id'] ?? 0);
        $limit   = min((int)($_GET['limit'] ?? 50), 100);
        Response::success(['messages' => $this->loadMessages($roomId, $limit, $afterId)]);
    }

    public function raiseHand(array $params): void
    {
        $user   = $this->auth();
        $d      = $this->input();
        $roomId = (int)($params['id'] ?? 0);

        $existing = $this->db->queryOne(
            "SELECT id FROM group_coaching_hand_raises WHERE room_id = ? AND user_id = ? AND status = 'waiting'",
            [$roomId, $user->sub]
        );
        if ($existing) Response::error('Du hast bereits die Hand gehoben', 409);

        $maxPos = $this->db->queryOne(
            "SELECT COALESCE(MAX(position),0) AS p FROM group_coaching_hand_raises WHERE room_id = ? AND status = 'waiting'",
            [$roomId]
        );

        $raiseId = $this->db->insert(
            "INSERT INTO group_coaching_hand_raises (room_id, user_id, question_preview, position) VALUES (?,?,?,?)",
            [$roomId, $user->sub, $d['question_preview'] ?? null, $maxPos->p + 1]
        );

        $this->db->execute(
            "UPDATE group_coaching_participants SET status = 'hand_raised' WHERE room_id = ? AND user_id = ?",
            [$roomId, $user->sub]
        );

        Response::success(['raise_id' => $raiseId, 'position' => $maxPos->p + 1]);
    }

    public function lowerHand(array $params): void
    {
        $user   = $this->auth();
        $roomId = (int)($params['id'] ?? 0);

        $this->db->execute(
            "UPDATE group_coaching_hand_raises SET status = 'dismissed' WHERE room_id = ? AND user_id = ? AND status = 'waiting'",
            [$roomId, $user->sub]
        );
        $this->db->execute(
            "UPDATE group_coaching_participants SET status = 'active' WHERE room_id = ? AND user_id = ?",
            [$roomId, $user->sub]
        );

        Response::success(null, 'Hand gesenkt');
    }

    // ═══════════════════════════════════════════════════════════
    // KI-Agent mit RAG, Voice, User-Kontext
    // ═══════════════════════════════════════════════════════════

    private function generateAiResponse(int $roomId, object $userMsg): ?object
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) return null;

        $apiCfg = $this->db->queryOne("SELECT * FROM webapp_api_configs WHERE webapp_id = ?", [$room->webapp_id]);

        $userContext = '';
        $ctxSnapshot = null;
        if ($room->context_loading_enabled && $userMsg->user_id) {
            $memories = $this->db->query(
                "SELECT memory_type, content FROM coach_memory WHERE user_id = ? AND webapp_id = ? ORDER BY importance_score DESC LIMIT ?",
                [$userMsg->user_id, $room->webapp_id, $room->context_max_memories]
            );
            if ($memories) {
                $labels = ['goal'=>'Ziel','niche'=>'Nische','struggle'=>'Herausforderung','preference'=>'Präferenz','achievement'=>'Erfolg','context'=>'Kontext','blocker'=>'Blocker'];
                foreach ($memories as $m) {
                    $l = $labels[$m->memory_type] ?? $m->memory_type;
                    $userContext .= "- {$l}: {$m->content}\n";
                }
                $ctxSnapshot = array_map(fn($m) => ['type' => $m->memory_type, 'content' => $m->content], $memories);
            }
        }

        $recent = $this->db->query(
            "SELECT m.role, m.content, u.name AS user_name FROM group_coaching_messages m
             LEFT JOIN users u ON m.user_id = u.id
             WHERE m.room_id = ? AND m.moderation_status = 'approved'
             ORDER BY m.created_at DESC LIMIT 20",
            [$roomId]
        );
        $recent = array_reverse($recent);

        $parts = $this->db->query(
            "SELECT u.name FROM group_coaching_participants p JOIN users u ON p.user_id = u.id
             WHERE p.room_id = ? AND p.status IN ('active','hand_raised')", [$roomId]
        );
        $partNames = array_map(fn($p) => $p->name, $parts);
        $userName = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$userMsg->user_id])->name ?? 'Teilnehmer';

        $sys = "Du bist ein KI-Coaching-Agent in einer LIVE-Gruppencoaching-Session.\n";
        $sys .= "Session: \"{$room->title}\"\nTeilnehmer: " . implode(', ', $partNames) . "\n";
        $sys .= "Aktuelle Frage von: {$userName}\n\n";
        if ($room->ai_system_prompt) $sys .= "--- Coach-Kontext ---\n{$room->ai_system_prompt}\n\n";
        if ($userContext) $sys .= "--- Was du über {$userName} weißt ---\n{$userContext}\n\n";
        $sys .= "Antworte prägnant (max 200 Wörter), motivierend und umsetzungsorientiert.\n";
        $sys .= "Adressiere {$userName} direkt, bedenke dass alle mitlesen.\n";

        $chatMsgs = [];
        foreach ($recent as $m) {
            $role = $m->role === 'assistant' ? 'assistant' : 'user';
            $prefix = ($m->role === 'user' && $m->user_name) ? "[{$m->user_name}]: " : '';
            $chatMsgs[] = ['role' => $role, 'content' => $prefix . $m->content];
        }

        $aiText = $this->callAi($room->ai_provider, $room->ai_model, $sys, $chatMsgs, $apiCfg);
        if (!$aiText) return null;

        $aiMsgId = $this->db->insert(
            "INSERT INTO group_coaching_messages (room_id, user_id, role, content, user_context_snapshot, addressed_to_user_id)
             VALUES (?, NULL, 'assistant', ?, ?, ?)",
            [$roomId, $aiText, json_encode($ctxSnapshot), $userMsg->user_id]
        );

        $voiceUrl = null;
        if ($room->voice_enabled && $room->voice_id) {
            $voiceUrl = $this->generateVoice($aiMsgId, $roomId, $aiText, $room->voice_provider, $room->voice_id, $apiCfg);
            if ($voiceUrl) {
                $this->db->execute(
                    "UPDATE group_coaching_messages SET voice_url = ?, voice_provider = ? WHERE id = ?",
                    [$voiceUrl, $room->voice_provider, $aiMsgId]
                );
            }
        }

        return $this->db->queryOne("SELECT * FROM group_coaching_messages WHERE id = ?", [$aiMsgId]);
    }

    private function callAi(string $provider, string $model, string $sys, array $msgs, ?object $cfg): ?string
    {
        return match($provider) {
            'gemini' => $this->callGemini($model, $sys, $msgs, $cfg),
            'claude' => $this->callClaude($model, $sys, $msgs, $cfg),
            'openai' => $this->callOpenAi($model, $sys, $msgs, $cfg),
            default  => null,
        };
    }

    private function callGemini(string $model, string $sys, array $msgs, ?object $cfg): ?string
    {
        $key = $cfg->gemini_api_key ?? getenv('GEMINI_API_KEY');
        if (!$key) return null;
        $contents = [];
        foreach ($msgs as $m) {
            $contents[] = ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => $m['content']]]];
        }
        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent?key=$key");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'system_instruction' => ['parts' => [['text' => $sys]]],
                'contents' => $contents,
                'generationConfig' => ['maxOutputTokens' => 800, 'temperature' => 0.7]
            ])
        ]);
        $res = json_decode(curl_exec($ch), true); curl_close($ch);
        return $res['candidates'][0]['content']['parts'][0]['text'] ?? null;
    }

    private function callClaude(string $model, string $sys, array $msgs, ?object $cfg): ?string
    {
        $key = $cfg->claude_api_key ?? getenv('ANTHROPIC_API_KEY');
        if (!$key) return null;
        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "x-api-key: $key", 'anthropic-version: 2023-06-01'],
            CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'max_tokens' => 800, 'system' => $sys, 'messages' => $msgs])
        ]);
        $res = json_decode(curl_exec($ch), true); curl_close($ch);
        return $res['content'][0]['text'] ?? null;
    }

    private function callOpenAi(string $model, string $sys, array $msgs, ?object $cfg): ?string
    {
        $key = $cfg->openai_api_key ?? getenv('OPENAI_API_KEY');
        if (!$key) return null;
        $all = array_merge([['role' => 'system', 'content' => $sys]], $msgs);
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer $key"],
            CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'max_tokens' => 800, 'messages' => $all, 'temperature' => 0.7])
        ]);
        $res = json_decode(curl_exec($ch), true); curl_close($ch);
        return $res['choices'][0]['message']['content'] ?? null;
    }

    private function generateVoice(int $msgId, int $roomId, string $text, string $provider, string $voiceId, ?object $cfg): ?string
    {
        $this->db->insert(
            "INSERT INTO group_coaching_voice_queue (message_id, room_id, text_content, voice_provider, voice_id, characters_count, status) VALUES (?,?,?,?,?,?,'processing')",
            [$msgId, $roomId, $text, $provider, $voiceId, mb_strlen($text)]
        );
        try {
            if ($provider === 'elevenlabs') {
                $key = $cfg->elevenlabs_api_key ?? getenv('ELEVENLABS_API_KEY');
                if (!$key) return null;
                $ch = curl_init("https://api.elevenlabs.io/v1/text-to-speech/$voiceId");
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json', "xi-api-key: $key"],
                    CURLOPT_POSTFIELDS => json_encode([
                        'text' => $text, 'model_id' => 'eleven_multilingual_v2',
                        'voice_settings' => ['stability' => 0.5, 'similarity_boost' => 0.75, 'style' => 0.3]
                    ])
                ]);
                $audio = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                if ($code !== 200 || !$audio) return null;
                $dir = getenv('UPLOAD_PATH') ?: '/var/www/html/uploads/voice';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $file = 'gc_voice_' . uniqid() . '.mp3';
                file_put_contents("$dir/$file", $audio);
                $url = (getenv('APP_URL') ?: 'https://glulando.de') . "/uploads/voice/$file";
                $this->db->execute("UPDATE group_coaching_voice_queue SET status = 'completed', audio_url = ?, completed_at = NOW() WHERE message_id = ?", [$url, $msgId]);
                return $url;
            }
            if ($provider === 'openai_tts') {
                $key = $cfg->openai_api_key ?? getenv('OPENAI_API_KEY');
                if (!$key) return null;
                $ch = curl_init('https://api.openai.com/v1/audio/speech');
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer $key"],
                    CURLOPT_POSTFIELDS => json_encode(['model' => 'tts-1', 'input' => $text, 'voice' => 'alloy', 'response_format' => 'mp3'])
                ]);
                $audio = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                if ($code !== 200) return null;
                $dir = getenv('UPLOAD_PATH') ?: '/var/www/html/uploads/voice';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $file = 'gc_voice_' . uniqid() . '.mp3';
                file_put_contents("$dir/$file", $audio);
                $url = (getenv('APP_URL') ?: 'https://glulando.de') . "/uploads/voice/$file";
                $this->db->execute("UPDATE group_coaching_voice_queue SET status = 'completed', audio_url = ?, completed_at = NOW() WHERE message_id = ?", [$url, $msgId]);
                return $url;
            }
        } catch (\Exception $e) { error_log("Voice Error: " . $e->getMessage()); }
        return null;
    }

    private function generateSummary(int $roomId): void
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) return;
        $messages = $this->db->query(
            "SELECT m.role, m.content, u.name AS user_name FROM group_coaching_messages m
             LEFT JOIN users u ON m.user_id = u.id
             WHERE m.room_id = ? AND m.moderation_status = 'approved' ORDER BY m.created_at ASC", [$roomId]
        );
        $pCount = $this->db->queryOne("SELECT COUNT(DISTINCT user_id) AS c FROM group_coaching_participants WHERE room_id = ?", [$roomId])->c;
        $transcript = '';
        foreach ($messages as $m) {
            $name = $m->role === 'assistant' ? 'KI-Coach' : ($m->user_name ?? 'User');
            $transcript .= "[$name]: {$m->content}\n";
        }
        $apiCfg = $this->db->queryOne("SELECT * FROM webapp_api_configs WHERE webapp_id = ?", [$room->webapp_id]);
        $prompt = "Erstelle eine Zusammenfassung als JSON: {\"summary_text\":\"...\",\"key_topics\":[...],\"action_items\":[{\"user_name\":\"...\",\"task\":\"...\"}]}\n\n$transcript";
        $result = $this->callAi($room->ai_provider, $room->ai_model, 'Antworte NUR als valides JSON.', [['role' => 'user', 'content' => $prompt]], $apiCfg);
        if ($result) {
            $parsed = json_decode($result, true);
            $this->db->insert(
                "INSERT INTO group_coaching_summaries (room_id, summary_text, key_topics, action_items, participant_count, message_count) VALUES (?,?,?,?,?,?)",
                [$roomId, $parsed['summary_text'] ?? $result, json_encode($parsed['key_topics'] ?? null), json_encode($parsed['action_items'] ?? null), $pCount, count($messages)]
            );
        }
    }

    // ═══════════════════════════════════════════════════════════
    // Helpers
    // ═══════════════════════════════════════════════════════════

    private function loadMessages(int $roomId, int $limit, int $afterId = 0): array
    {
        $w = "m.room_id = ?"; $b = [$roomId];
        if ($afterId > 0) { $w .= " AND m.id > ?"; $b[] = $afterId; }
        $b[] = $limit;
        return $this->db->query(
            "SELECT m.*, u.name AS user_name, u.avatar_url
             FROM group_coaching_messages m LEFT JOIN users u ON m.user_id = u.id
             WHERE $w AND (m.moderation_status = 'approved' OR m.role != 'user')
             ORDER BY m.created_at ASC LIMIT ?", $b
        );
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function webapp(object $user): object
    {
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp', 404); exit; }
        return $w;
    }

    private function input(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
