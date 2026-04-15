<?php
/**
 * glulando.de — Community AutoPost Controller v6.2
 * v6.2: FIX null-safe access on $cfg (crash when community_ai_config row missing)
 *       + INSERT IGNORE in testNow/preview/generate to ensure row exists
 * v6.1: saveConfig UPSERT via INSERT IGNORE + UPDATE
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class CommunityAutoPostController
{
    private Database $db;

    private static array $CAMPAIGNS = [
        'mixed'         => 'Abwechslungsreicher Mix: Tips, Fragen, Motivation, Erfahrungen.',
        'value_8020'    => 'VERKAUFSKAMPAGNE 80/20: 80% Mehrwert, 20% sanfte Produktempfehlungen.',
        'launch'        => 'LAUNCH-KAMPAGNE: Teaser, Reveal, Social Proof, Last-Call.',
        'storytelling'  => 'STORYTELLING-SERIE: Persoenliche Geschichten und Transformationen.',
        'expert_series' => 'EXPERT-SERIE: Deep-Dive Wissen, Grundlagen bis Profi-Tipps.',
        'engagement'    => 'ENGAGEMENT-BOOST: Fragen, Umfragen, Diskussionen — maximale Interaktion.',
        'onboarding'    => 'WILLKOMMENS-KAMPAGNE: Neue Mitglieder abholen und integrieren.',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function getConfig(array $params = []): void
    {
        $wid = $this->webappId();
        $cfg = $this->db->queryOne(
            "SELECT autopost_enabled, autopost_mode, autopost_frequency, autopost_days,
                    autopost_time, autopost_time_end, autopost_tone, autopost_topics,
                    autopost_campaign_type, autopost_autopilot, autopost_autopilot_reason,
                    autopost_use_courses, autopost_use_products, autopost_allow_polls,
                    autopost_allow_challenges, autopost_challenge_credits,
                    autopost_challenge_2nd_credits, autopost_challenge_participation_credits,
                    autopost_challenge_budget_weekly, autopost_challenge_max_participants,
                    autopost_comment_enabled, autopost_comment_count,
                    autopost_comment_delay_min, autopost_comment_delay_max,
                    autopost_comment_style, autopost_last_run
             FROM community_ai_config WHERE webapp_id = ?", [$wid]
        );
        $data = $cfg ? (array)$cfg : [
            'autopost_enabled' => 0, 'autopost_mode' => 'both',
            'autopost_frequency' => 3, 'autopost_days' => '1,3,5',
            'autopost_time' => '09:00', 'autopost_time_end' => '20:00',
            'autopost_tone' => '', 'autopost_topics' => '',
            'autopost_campaign_type' => 'mixed', 'autopost_autopilot' => 0,
            'autopost_comment_enabled' => 1, 'autopost_comment_count' => 2,
            'autopost_comment_delay_min' => 5, 'autopost_comment_delay_max' => 30,
            'autopost_comment_style' => 'mixed',
            'autopost_challenge_credits' => 5, 'autopost_challenge_2nd_credits' => 2,
            'autopost_challenge_participation_credits' => 1,
            'autopost_challenge_budget_weekly' => 20, 'autopost_challenge_max_participants' => 10,
        ];
        $data['campaigns'] = array_keys(self::$CAMPAIGNS);
        Response::success(['config' => $data]);
    }

    public function saveConfig(array $params = []): void
    {
        $wid = $this->webappId();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $fields = [
            'autopost_enabled' => 'int', 'autopost_mode' => 'string',
            'autopost_frequency' => 'int', 'autopost_days' => 'string',
            'autopost_time' => 'string', 'autopost_time_end' => 'string',
            'autopost_tone' => 'string', 'autopost_topics' => 'string',
            'autopost_campaign_type' => 'string', 'autopost_autopilot' => 'int',
            'autopost_use_courses' => 'int', 'autopost_use_products' => 'int',
            'autopost_allow_polls' => 'int', 'autopost_allow_challenges' => 'int',
            'autopost_challenge_credits' => 'int', 'autopost_challenge_2nd_credits' => 'int',
            'autopost_challenge_participation_credits' => 'int',
            'autopost_challenge_budget_weekly' => 'int',
            'autopost_challenge_max_participants' => 'int',
            'autopost_comment_enabled' => 'int', 'autopost_comment_count' => 'int',
            'autopost_comment_delay_min' => 'int', 'autopost_comment_delay_max' => 'int',
            'autopost_comment_style' => 'string',
        ];
        $sets = []; $vals = [];
        foreach ($fields as $f => $type) {
            if (!array_key_exists($f, $input)) continue;
            $sets[] = "$f = ?";
            $vals[] = $type === 'int' ? (int)$input[$f] : trim((string)$input[$f]);
        }
        if (empty($sets)) { Response::error('Keine Felder.', 422); return; }
        $this->db->execute("INSERT IGNORE INTO community_ai_config (webapp_id) VALUES (?)", [$wid]);
        $vals[] = $wid;
        $this->db->execute("UPDATE community_ai_config SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE webapp_id = ?", $vals);
        Response::success(null, 'Gespeichert.');
    }

    public function preview(array $params = []): void
    {
        $wid = $this->webappId();
        $this->ensureConfigRow($wid);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $content = $this->generatePostContent($wid, $cfg, $input['topic'] ?? '');
        if (!$content) { Response::error('KI konnte keinen Post generieren.', 500); return; }
        Response::success(['content' => $content]);
    }

    public function testNow(array $params = []): void
    {
        $wid = $this->webappId();
        $this->ensureConfigRow($wid);
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $content = $this->generatePostContent($wid, $cfg);
        if (!$content) { Response::error('KI konnte keinen Post generieren.', 500); return; }
        $adminRow = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]
        );
        $userId = $adminRow ? (int)$adminRow->id : (int)($GLOBALS['auth_user']->sub ?? 0);
        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, likes_count, comments_count, is_pinned, created_at, last_activity_at) VALUES (?,?,?,NULL,'none',0,0,0,NOW(),NOW())",
            [$wid, $userId, $content]
        );
        $this->db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
        Response::success(['content' => $content, 'post_id' => $postId], 'Post erstellt.');
    }

    public function generate(array $params = []): void
    {
        $wid = $this->webappId();
        $this->ensureConfigRow($wid);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $count = min(max((int)($input['count'] ?? 3), 1), 10);
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $adminRow = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]
        );
        $userId = $adminRow ? (int)$adminRow->id : (int)($GLOBALS['auth_user']->sub ?? 0);

        $dayStart  = strtotime('tomorrow 00:00:00');
        $timeStart = ($cfg->autopost_time ?? '09:00') ?: '09:00';
        $timeEnd   = ($cfg->autopost_time_end ?? '20:00') ?: '20:00';
        $winStart  = strtotime($timeStart) - strtotime('today');
        $winEnd    = strtotime($timeEnd) - strtotime('today');
        $interval  = $count > 1 ? (int)(($winEnd - $winStart) / ($count - 1)) : 0;

        $posts = [];
        for ($i = 0; $i < $count; $i++) {
            $content = $this->generatePostContent($wid, $cfg);
            if (!$content) continue;
            $schedAt = date('Y-m-d H:i:s', $dayStart + $winStart + ($i * $interval));
            $spId = $this->db->insert(
                "INSERT INTO scheduled_posts (webapp_id, user_id, content, media_url, media_type, status, scheduled_at, recurrence) VALUES (?,?,?,NULL,'none','scheduled',?,'none')",
                [$wid, $userId, $content, $schedAt]
            );
            $posts[] = ['id' => $spId, 'content' => $content, 'scheduled_at' => $schedAt];
        }
        if (empty($posts)) { Response::error('KI konnte keine Posts generieren.', 500); return; }
        Response::success(['posts' => $posts, 'count' => count($posts)], count($posts) . ' Posts geplant.');
    }

    private function generatePostContent(int $wid, ?object $cfg, string $topic = ''): ?string
    {
        $campaign = $cfg?->autopost_campaign_type ?? 'mixed';
        $tone     = trim($cfg?->autopost_tone ?? '') ?: 'motivierend und locker';
        $topics   = trim($topic ?: ($cfg?->autopost_topics ?? '')) ?: 'allgemeine Community-Themen';
        $campDesc = self::$CAMPAIGNS[$campaign] ?? self::$CAMPAIGNS['mixed'];

        $adminRow  = $this->db->queryOne(
            "SELECT u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        $coachName = trim(($adminRow->first_name ?? '') ?: ($adminRow->name ?? 'Coach'));

        $sys  = "Du bist {$coachName}, Coach dieser Community. Schreibe einen authentischen Community-Post auf Deutsch.";
        $sys .= "\n\nKAMPAGNEN-MODUS: {$campDesc}";
        $sys .= "\nTONALITAET: {$tone}";
        $sys .= "\nTHEMA: {$topics}";
        $sys .= "\n\nREGELN: Max 800 Zeichen. Keine Aufzaehlungen. Max 2 Emojis. Duzen. Optional CTA oder Frage am Ende. NUR Post-Text, keine Ueberschrift, kein Label.";

        try {
            $ai     = new AiService();
            $model  = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe den Post.']], $model, $wid, 0.85, 300);
            $text   = trim($result['content'] ?? '');
            return $text ?: null;
        } catch (\Throwable $e) {
            error_log("[AutoPost] AI Error wid={$wid}: " . $e->getMessage());
            return null;
        }
    }

    /** Ensure community_ai_config row exists for this webapp */
    private function ensureConfigRow(int $wid): void
    {
        $this->db->execute("INSERT IGNORE INTO community_ai_config (webapp_id) VALUES (?)", [$wid]);
    }

    private function webappId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        $uid = (int)$u->sub;
        $sa  = ($u->role ?? '') === 'superadmin';
        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if (!$override && !empty($GLOBALS['webapp_id'])) $override = (int)$GLOBALS['webapp_id'];
        if (!$override) {
            $row = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($row && $row->active_webapp_id) $override = (int)$row->active_webapp_id;
        }
        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$override])
                : $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ? AND t.owner_user_id = ? AND w.status = 'active'", [$override, $uid]);
            if ($w) return (int)$w->id;
        }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
