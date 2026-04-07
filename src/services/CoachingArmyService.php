<?php
/**
 * glulando.de — CoachingArmyService v1.1
 * v1.1: NicheCapabilityMap integration — niche-aware agent selection & response style
 * v1.0: Coordinated expert agent response to every real member post.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class CoachingArmyService
{
    private Database $db;

    private const RESPONSE_ROLES = [
        'empathic'   => "Reagiere mit echtem Verständnis. Zeige dass du die Situation wirklich siehst. Keine Ratschläge — nur Verbindung.",
        'practical'  => "Gib 2-3 konkrete, sofort umsetzbare Schritte. Kein Blabla. Direkt aus deinem Fachgebiet.",
        'challenger' => "Stelle eine kraftvolle Frage die zum Nachdenken bringt. Hinterfrage was wirklich dahintersteckt.",
        'story'      => "Teile eine kurze eigene Erfahrung die zum Post passt. 'Ich kenne das...' Authentisch.",
        'reframer'   => "Zeige eine andere Perspektive auf die Situation — aufbauend, ohne die Realität zu beschönigen.",
        'motivator'  => "Gib echte Energie. Spezifisch auf den Post bezogen. Mach dem Member Lust weiterzumachen.",
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(int $wid): int
    {
        $cfg = $this->db->queryOne(
            "SELECT coaching_army_mode, coaching_army_agents_per_post, coaching_army_niche, fake_members_enabled
             FROM community_ai_config WHERE webapp_id = ?", [$wid]
        );
        if (!$cfg || !$cfg->coaching_army_mode || !$cfg->fake_members_enabled) return 0;

        // v1.1: Auto-detect niche if not set
        $niche = !empty($cfg->coaching_army_niche) && NicheCapabilityMap::exists($cfg->coaching_army_niche)
            ? $cfg->coaching_army_niche
            : NicheCapabilityMap::getNicheForWebapp($wid);

        $agentsPerPost = max(1, min(5, (int)($cfg->coaching_army_agents_per_post ?? 3)));

        $posts = $this->db->query(
            "SELECT p.id as post_id, p.content, p.user_id,
                    COALESCE(u.first_name, u.name) as member_name, p.created_at
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ? AND p.fake_member_id IS NULL
               AND p.created_at >= DATE_SUB(NOW(), INTERVAL 6 HOUR)
               AND p.created_at <= DATE_SUB(NOW(), INTERVAL 4 MINUTE)
               AND NOT EXISTS (SELECT 1 FROM comments c WHERE c.post_id = p.id AND c.fake_member_id IS NOT NULL)
             ORDER BY p.created_at DESC LIMIT 5",
            [$wid]
        );
        if (empty($posts)) return 0;

        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        $deployed = 0;
        foreach ($posts as $post) {
            $deployed += $this->deployArmyOnPost($wid, $post, $agentsPerPost, $niche, $adminId);
        }
        return $deployed;
    }

    private function deployArmyOnPost(int $wid, object $post, int $count, string $niche, int $adminId): int
    {
        $agents = $this->pickAgentsForPost($wid, $post->content, $niche, $count);
        if (empty($agents)) return 0;

        $roles = array_keys(self::RESPONSE_ROLES);
        shuffle($roles);
        $deployed = 0;
        $delayMinutes = 0;

        foreach ($agents as $i => $agent) {
            $role     = $roles[$i % count($roles)];
            $response = $this->generateArmyResponse($wid, $agent, $post, $role, $niche);
            if (!$response) continue;

            if ($delayMinutes > 0) {
                $this->scheduleDelayedResponse($wid, $post->post_id, $agent, $response, $adminId, $delayMinutes);
            } else {
                $this->postResponse($wid, $post->post_id, $agent, $response, $adminId);
            }
            $delayMinutes += rand(2, 6);
            $deployed++;
        }
        return $deployed;
    }

    private function pickAgentsForPost(int $wid, string $content, string $niche, int $count): array
    {
        // v1.1: Use NicheCapabilityMap for specialty list + keyword scoring
        $nicheSpecs   = NicheCapabilityMap::getSpecialties($niche);
        $allKeywords  = NicheCapabilityMap::getAllKeywords($niche);
        $contentLower = mb_strtolower($content);

        $agents = $this->db->query(
            "SELECT id, display_name, avatar_url, specialty, expertise_prompt,
                    bio, writing_style, country, last_activity_at
             FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 AND specialty IS NOT NULL AND can_execute_tasks = 1
             ORDER BY last_activity_at ASC",
            [$wid]
        );
        if (empty($agents)) return [];

        $scored = [];
        foreach ($agents as $a) {
            if ($a->last_activity_at && (time() - strtotime($a->last_activity_at)) < 1800) continue;

            $score = 0;
            if (in_array($a->specialty, $nicheSpecs)) $score += 3;

            // v1.1: Score via NicheCapabilityMap keywords (precision)
            $keywords = $allKeywords[$a->specialty] ?? [];
            foreach ($keywords as $kw) {
                if (str_contains($contentLower, $kw)) $score += 4;
            }
            $score += ($a->last_activity_at ? 0 : 2);
            $scored[] = ['agent' => $a, 'score' => $score];
        }

        if (empty($scored)) return [];
        usort($scored, fn($a, $b) => $b['score'] - $a['score']);

        $picked = [];
        $usedSpecs = [];
        foreach ($scored as $s) {
            if (count($picked) >= $count) break;
            $spec = $s['agent']->specialty;
            if (in_array($spec, $usedSpecs)) continue;
            $picked[]    = $s['agent'];
            $usedSpecs[] = $spec;
        }
        return $picked;
    }

    private function generateArmyResponse(int $wid, object $agent, object $post, string $role, string $niche): ?string
    {
        $isDE        = in_array($agent->country ?? 'DE', ['DE','AT','CH']);
        $memberFirst = explode(' ', trim($post->member_name ?? ''))[0] ?? '';
        $roleInstr   = self::RESPONSE_ROLES[$role];

        // v1.1: Niche tone from NicheCapabilityMap
        $nicheTone = NicheCapabilityMap::getTone($niche);

        $agentBase  = !empty($agent->expertise_prompt)
            ? $agent->expertise_prompt
            : ($isDE ? "Du bist {$agent->display_name}, Experte für {$agent->specialty}." : "You are {$agent->display_name}, expert in {$agent->specialty}.");
        $agentBase .= !empty($agent->bio) ? "\nBIO: {$agent->bio}" : '';
        $agentBase .= !empty($agent->writing_style) ? "\nSTIL: {$agent->writing_style}" : '';
        $agentBase .= "\nCOMMUNITY-TON: {$nicheTone}";

        $langNote = $isDE ? 'Antworte auf Deutsch.' : 'Reply in English.';
        $sys = "{$agentBase}\n\nDEINE ROLLE: {$roleInstr}";
        $sys .= $isDE
            ? "\n\nSpezifisch auf {$memberFirst}s Post. Nicht generisch. Max 200 Wörter. Natürlich, warm. {$langNote}"
            : "\n\nSpecific to {$memberFirst}'s post. Not generic. Max 200 words. Natural, warm. {$langNote}";

        try {
            $ai    = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $r     = $ai->chat($sys, [
                ['role' => 'user', 'content' => "{$post->member_name} schreibt:\n\n\"{$post->content}\"\n\nDeine Antwort als {$agent->display_name}:"]
            ], $model, $wid, 0.88, 350);
            $reply = trim($r['content'] ?? '');
            return empty($reply) ? null : $reply;
        } catch (\Throwable $e) {
            error_log("[CoachingArmy] error: " . $e->getMessage());
            return null;
        }
    }

    private function postResponse(int $wid, int $postId, object $agent, string $content, int $adminId): void
    {
        $commentId = $this->db->insert(
            "INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, is_ai_reply, created_at)
             VALUES (?, ?, NULL, ?, ?, ?, ?, 1, NOW())",
            [$postId, $adminId, $content, $agent->id, $agent->display_name, $agent->avatar_url]
        );
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$postId]);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$agent->id]);
        $this->db->insert(
            "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, 'army_response', ?, ?, NOW())",
            [$wid, $agent->id, $postId, mb_substr($content, 0, 300)]
        );
        try { (new CommentNotificationService())->notify($postId, $commentId, $agent->display_name, $adminId, $agent->id); } catch (\Throwable $e) {}
    }

    private function scheduleDelayedResponse(int $wid, int $postId, object $agent, string $content, int $adminId, int $delayMinutes): void
    {
        $this->db->insert(
            "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, 'army_response', ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))",
            [$wid, $agent->id, $postId, $content, $delayMinutes]
        );
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$agent->id]);
    }

    public function flushPendingResponses(int $wid): int
    {
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;
        $pending = $this->db->query(
            "SELECT fa.fake_member_id, fa.target_post_id, fa.content, fm.display_name, fm.avatar_url
             FROM fake_member_activities fa JOIN fake_community_members fm ON fm.id = fa.fake_member_id
             WHERE fa.webapp_id = ? AND fa.activity_type = 'army_response' AND fa.created_at <= NOW()
               AND NOT EXISTS (SELECT 1 FROM comments c WHERE c.post_id = fa.target_post_id AND c.fake_member_id = fa.fake_member_id)
             ORDER BY fa.created_at ASC LIMIT 10",
            [$wid]
        );
        $flushed = 0;
        foreach ($pending as $p) {
            $cid = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, is_ai_reply, created_at) VALUES (?, ?, NULL, ?, ?, ?, ?, 1, NOW())",
                [$p->target_post_id, $adminId, $p->content, $p->fake_member_id, $p->display_name, $p->avatar_url]
            );
            $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$p->target_post_id]);
            $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$p->fake_member_id]);
            try { (new CommentNotificationService())->notify($p->target_post_id, $cid, $p->display_name, $adminId, $p->fake_member_id); } catch (\Throwable $e) {}
            $flushed++;
        }
        return $flushed;
    }

    /** v1.1: Delegate to NicheCapabilityMap */
    public static function autoAssignSpecialties(string $niche, int $totalCount): array
    {
        $specs  = NicheCapabilityMap::getSpecialties($niche);
        $result = [];
        for ($i = 0; $i < $totalCount; $i++) $result[] = $specs[$i % count($specs)];
        return $result;
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]);
        if ($a) return (int)$a->id;
        $t = $this->db->queryOne("SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]);
        return $t ? (int)$t->owner_user_id : null;
    }
}
