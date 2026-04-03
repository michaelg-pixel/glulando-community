<?php
/**
 * GroupCoachingAutopilotController v1.0
 * KI analysiert Community und erstellt selbstständig Gruppencoaching-Sessions.
 * Signale: Member-Aktivität, Themen-Trends, Engagement, offene Fragen.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class GroupCoachingAutopilotController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** Autopilot-Status + offene Vorschläge laden */
    public function getStatus(): void
    {
        $wid = $this->wid();
        $cfg = $this->db->queryOne(
            "SELECT gc_autopilot_enabled, gc_autopilot_auto_approve, gc_autopilot_max_per_week, gc_autopilot_last_run FROM community_ai_config WHERE webapp_id = ?",
            [$wid]
        );
        $proposals = $this->db->query(
            "SELECT p.*, r.status AS room_status FROM gc_autopilot_proposals p LEFT JOIN group_coaching_rooms r ON p.room_id = r.id WHERE p.webapp_id = ? ORDER BY p.created_at DESC LIMIT 10",
            [$wid]
        );
        $thisWeek = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM group_coaching_rooms WHERE webapp_id = ? AND ai_generated = 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$wid]
        );
        Response::success([
            'enabled'      => (bool)($cfg->gc_autopilot_enabled ?? 0),
            'auto_approve' => (bool)($cfg->gc_autopilot_auto_approve ?? 0),
            'max_per_week' => (int)($cfg->gc_autopilot_max_per_week ?? 2),
            'last_run'     => $cfg->gc_autopilot_last_run ?? null,
            'proposals'    => $proposals,
            'created_this_week' => (int)($thisWeek->c ?? 0),
        ]);
    }

    /** Autopilot an/aus + Einstellungen */
    public function toggle(): void
    {
        $wid = $this->wid(); $d = $this->input();
        $this->db->execute(
            "UPDATE community_ai_config SET gc_autopilot_enabled = ?, gc_autopilot_auto_approve = ?, gc_autopilot_max_per_week = ? WHERE webapp_id = ?",
            [(int)!empty($d['enabled']), (int)!empty($d['auto_approve']), min(7, max(1, (int)($d['max_per_week'] ?? 2))), $wid]
        );
        Response::success(['ok' => true]);
    }

    /** KI generiert neuen Session-Vorschlag */
    public function generateProposal(): void
    {
        $wid = $this->wid();
        $signals = $this->gatherSignals($wid);
        $proposal = $this->askAiForProposal($wid, $signals);
        if (!$proposal) { Response::error('KI konnte keinen Vorschlag erstellen.', 500); return; }

        $id = $this->db->insert(
            "INSERT INTO gc_autopilot_proposals (webapp_id, title, description, ai_system_prompt, suggested_max_participants, suggested_duration_minutes, suggested_scheduled_at, pitch_text, push_text, reasoning, community_signals) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
            [$wid, $proposal['title'], $proposal['description'], $proposal['system_prompt'], (int)($proposal['max_participants'] ?? 10), (int)($proposal['duration'] ?? 60), $proposal['scheduled_at'] ?? null, $proposal['pitch_text'] ?? '', $proposal['push_text'] ?? '', $proposal['reasoning'] ?? '', json_encode($signals, JSON_UNESCAPED_UNICODE)]
        );
        $row = $this->db->queryOne("SELECT * FROM gc_autopilot_proposals WHERE id = ?", [$id]);
        Response::success(['proposal' => $row], 'Vorschlag generiert');
    }

    /** Vorschlag genehmigen → Raum erstellen + Push */
    public function approveProposal(array $params): void
    {
        $wid = $this->wid(); $pid = (int)($params['id'] ?? 0);
        $p = $this->db->queryOne("SELECT * FROM gc_autopilot_proposals WHERE id = ? AND webapp_id = ? AND status = 'pending'", [$pid, $wid]);
        if (!$p) { Response::error('Vorschlag nicht gefunden', 404); return; }

        $user = $GLOBALS['auth_user'];
        $roomId = $this->db->insert(
            "INSERT INTO group_coaching_rooms (webapp_id, title, description, scheduled_at, duration_minutes, max_participants, ai_enabled, ai_system_prompt, rag_enabled, voice_enabled, context_loading_enabled, pre_questions_enabled, reminder_enabled, waitlist_enabled, ai_generated, status, created_by) VALUES (?,?,?,?,?,?,1,?,1,1,1,1,1,1,1,'scheduled',?)",
            [$wid, $p->title, $p->description, $p->suggested_scheduled_at, (int)$p->suggested_duration_minutes, (int)$p->suggested_max_participants, $p->ai_system_prompt, $user->sub]
        );
        $this->db->execute("UPDATE gc_autopilot_proposals SET status = 'approved', room_id = ? WHERE id = ?", [$roomId, $pid]);

        // Push an alle Members senden
        if ($p->push_text) {
            $this->db->insert(
                "INSERT INTO notifications (webapp_id, type, title, message, target_role, created_at) VALUES (?, 'gc_autopilot', ?, ?, 'member', NOW())",
                [$wid, $p->title, $p->push_text]
            );
        }
        Response::success(['room_id' => $roomId, 'proposal_id' => $pid], 'Session erstellt & angek\u00fcndigt');
    }

    /** Vorschlag ablehnen */
    public function rejectProposal(array $params): void
    {
        $wid = $this->wid(); $pid = (int)($params['id'] ?? 0);
        $this->db->execute("UPDATE gc_autopilot_proposals SET status = 'rejected' WHERE id = ? AND webapp_id = ?", [$pid, $wid]);
        Response::success(['ok' => true]);
    }

    /** Cron: Für alle aktiven Communities prüfen */
    public static function cronCheck(): int
    {
        $db = Database::getInstance();
        $cfgs = $db->query("SELECT webapp_id FROM community_ai_config WHERE gc_autopilot_enabled = 1");
        $count = 0;
        foreach ($cfgs as $cfg) {
            try {
                $ctrl = new self();
                $wid = (int)$cfg->webapp_id;
                $thisWeek = $db->queryOne("SELECT COUNT(*) AS c FROM group_coaching_rooms WHERE webapp_id = ? AND ai_generated = 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
                $max = $db->queryOne("SELECT gc_autopilot_max_per_week FROM community_ai_config WHERE webapp_id = ?", [$wid]);
                if ((int)($thisWeek->c ?? 0) >= (int)($max->gc_autopilot_max_per_week ?? 2)) continue;

                $signals = $ctrl->gatherSignals($wid);
                if (!$ctrl->communityReady($signals)) continue;

                $proposal = $ctrl->askAiForProposal($wid, $signals);
                if (!$proposal) continue;

                $pid = $db->insert(
                    "INSERT INTO gc_autopilot_proposals (webapp_id, title, description, ai_system_prompt, suggested_max_participants, suggested_duration_minutes, suggested_scheduled_at, pitch_text, push_text, reasoning, community_signals) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
                    [$wid, $proposal['title'], $proposal['description'], $proposal['system_prompt'], (int)($proposal['max_participants'] ?? 10), (int)($proposal['duration'] ?? 60), $proposal['scheduled_at'] ?? null, $proposal['pitch_text'] ?? '', $proposal['push_text'] ?? '', $proposal['reasoning'] ?? '', json_encode($signals, JSON_UNESCAPED_UNICODE)]
                );

                $autoApprove = $db->queryOne("SELECT gc_autopilot_auto_approve FROM community_ai_config WHERE webapp_id = ?", [$wid]);
                if ((int)($autoApprove->gc_autopilot_auto_approve ?? 0)) {
                    $roomId = $db->insert(
                        "INSERT INTO group_coaching_rooms (webapp_id, title, description, scheduled_at, duration_minutes, max_participants, ai_enabled, ai_system_prompt, rag_enabled, voice_enabled, context_loading_enabled, pre_questions_enabled, reminder_enabled, waitlist_enabled, ai_generated, status) VALUES (?,?,?,?,?,?,1,?,1,1,1,1,1,1,1,'scheduled')",
                        [$wid, $proposal['title'], $proposal['description'], $proposal['scheduled_at'], (int)($proposal['duration'] ?? 60), (int)($proposal['max_participants'] ?? 10), $proposal['system_prompt']]
                    );
                    $db->execute("UPDATE gc_autopilot_proposals SET status = 'approved', room_id = ? WHERE id = ?", [$roomId, $pid]);
                    if ($proposal['push_text']) {
                        $db->insert("INSERT INTO notifications (webapp_id, type, title, message, target_role, created_at) VALUES (?, 'gc_autopilot', ?, ?, 'member', NOW())", [$wid, $proposal['title'], $proposal['push_text']]);
                    }
                }
                $db->execute("UPDATE community_ai_config SET gc_autopilot_last_run = NOW() WHERE webapp_id = ?", [$wid]);
                $count++;
            } catch (\Throwable $e) { error_log("[GC-Autopilot] wid={$cfg->webapp_id}: " . $e->getMessage()); }
        }
        return $count;
    }

    // ═══ Signale sammeln ═══
    private function gatherSignals(int $wid): array
    {
        $s = [];
        $s['members_total'] = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM users u JOIN webapps w ON w.tenant_id=u.tenant_id WHERE w.id=? AND u.role='member'", [$wid])->c ?? 0);
        $s['active_7d'] = (int)($this->db->queryOne("SELECT COUNT(DISTINCT user_id) AS c FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)", [$wid])->c ?? 0);
        $s['posts_7d'] = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)", [$wid])->c ?? 0);
        $s['avg_comments'] = round((float)($this->db->queryOne("SELECT AVG(comments_count) AS a FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)", [$wid])->a ?? 0), 1);
        $s['chat_sessions_7d'] = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM chat_sessions WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)", [$wid])->c ?? 0);
        $s['courses'] = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM courses WHERE webapp_id=? AND status='published'", [$wid])->c ?? 0);
        $s['last_gc'] = $this->db->queryOne("SELECT MAX(scheduled_at) AS d FROM group_coaching_rooms WHERE webapp_id=? AND status IN('scheduled','live','ended')", [$wid])->d ?? null;
        $s['days_since_gc'] = $s['last_gc'] ? (int)((time()-strtotime($s['last_gc']))/86400) : 999;

        // Top-Themen aus letzten Posts
        $topics = $this->db->query("SELECT content FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY) ORDER BY comments_count DESC LIMIT 5", [$wid]);
        $s['top_topics'] = array_map(fn($p) => mb_substr($p->content, 0, 100), $topics);

        // Häufige Fragen aus Chat
        $questions = $this->db->query("SELECT content FROM chat_messages WHERE session_id IN (SELECT id FROM chat_sessions WHERE webapp_id=?) AND role='user' AND content LIKE '%?%' AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY created_at DESC LIMIT 5", [$wid]);
        $s['recent_questions'] = array_map(fn($q) => mb_substr($q->content, 0, 100), $questions);

        return $s;
    }

    /** Ist die Community bereit für ein Gruppencoaching? */
    private function communityReady(array $s): bool
    {
        if ($s['members_total'] < 3) return false;
        if ($s['active_7d'] < 2) return false;
        if ($s['days_since_gc'] < 3) return false;
        return true;
    }

    /** KI generiert Vorschlag basierend auf Signalen */
    private function askAiForProposal(int $wid, array $s): ?array
    {
        $key = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $wid);
        if (!$key) return null;

        $nextSlot = date('Y-m-d', strtotime('+3 days')) . 'T18:00:00';
        $prompt = "Du bist der KI-Community-Agent einer Online-Coaching-Plattform.
Analysiere diese Community-Daten und erstelle ein PASSENDES Gruppencoaching-Thema.

COMMUNITY-DATEN:
- Members: {$s['members_total']}, aktiv (7T): {$s['active_7d']}
- Posts (7T): {$s['posts_7d']}, Ø Kommentare: {$s['avg_comments']}
- Chat-Sessions (7T): {$s['chat_sessions_7d']}, Kurse: {$s['courses']}
- Tage seit letztem GC: {$s['days_since_gc']}
- Trending-Themen: " . implode(' | ', $s['top_topics']) . "
- Häufige Fragen: " . implode(' | ', $s['recent_questions']) . "

AUFGABE:
1. Finde das BESTE Thema basierend auf den Trends + Fragen
2. Passe Teilnehmerzahl an Community-Größe an (min 3, max " . min(30, $s['members_total']) . ")
3. Erstelle einen Push-Text (max 160 Zeichen) der Members zur Teilnahme motiviert
4. Erstelle einen Pitch-Text (3-4 Sätze) für die Session-Beschreibung
5. Schreibe einen System-Prompt für den KI-Agent der die Session moderiert

Antworte NUR als JSON:
{\"title\":\"...\",\"description\":\"...\",\"system_prompt\":\"...\",\"max_participants\":N,\"duration\":N,\"scheduled_at\":\"{$nextSlot}\",\"pitch_text\":\"...\",\"push_text\":\"...\",\"reasoning\":\"...\"}";

        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$key}");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_HTTPHEADER=>['Content-Type: application/json'], CURLOPT_TIMEOUT=>30,
            CURLOPT_POSTFIELDS=>json_encode(['contents'=>[['parts'=>[['text'=>$prompt]]]], 'generationConfig'=>['maxOutputTokens'=>1500, 'temperature'=>0.8]])]);
        $res = curl_exec($ch); curl_close($ch);
        $data = json_decode($res, true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if (!$text) return null;

        // JSON extrahieren
        if (preg_match('/\{[\s\S]*\}/m', $text, $m)) {
            $parsed = json_decode($m[0], true);
            if ($parsed && !empty($parsed['title'])) return $parsed;
        }
        return null;
    }

    // ═══ Helpers ═══
    private function wid(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$u->sub]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
    private function input(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
