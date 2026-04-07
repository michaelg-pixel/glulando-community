<?php
/**
 * glulando.de — CoachingArmyService v1.0
 * Coordinated expert agent response to every real member post.
 * Coaching army mode: agents only react, never post randomly.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class CoachingArmyService
{
    private Database $db;

    /** Response roles each agent can take — distributed across agents per post */
    private const RESPONSE_ROLES = [
        'empathic'   => "Reagiere mit echtem Verständnis. Zeige dass du die Situation des Members wirklich siehst. Keine Ratschläge — nur Verbindung und das Gefühl: 'Ich sehe dich.'",
        'practical'  => "Gib 2-3 konkrete, sofort umsetzbare Schritte. Kein Blabla. Direkt und hilfreich.",
        'challenger' => "Stelle eine kraftvolle Frage die zum Nachdenken bringt. Nicht kritisieren — hinterfragen was dahintersteckt.",
        'story'      => "Teile eine kurze eigene Erfahrung die zum Post passt. 'Ich kenne das...' Authentisch und menschlich.",
        'reframer'   => "Zeige dem Member eine andere Perspektive auf seine Situation — positiv, aufbauend, ohne die Realität zu beschönigen.",
        'motivator'  => "Gib echte Energie. Nicht generisch — spezifisch auf den Post bezogen. Mach dem Member Lust weiterzumachen.",
    ];

    /** Niche → specialties mapping */
    private const NICHE_SPECIALTIES = [
        'persoenlichkeitsentwicklung' => ['mindset','habits','goals','relationships','confidence','productivity','emotional','resilience','identity','spirituality','communication','leadership','motivation','boundaries','selfcare'],
        'fitness'     => ['fitness','nutrition','weightloss','mindset','habits','resilience','productivity','goals'],
        'business'    => ['strategy','marketing','sales','finance','mindset','productivity','leadership','content'],
        'crypto'      => ['crypto','investing','finance','strategy','tech','mindset'],
        'coaching'    => ['mindset','goals','relationships','confidence','communication','emotional','resilience','identity'],
        'default'     => ['mindset','strategy','goals','habits','motivation','resilience','productivity','communication'],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Main entry: find unattended real member posts, deploy coaching army
     */
    public function run(int $wid): int
    {
        $cfg = $this->db->queryOne(
            "SELECT coaching_army_mode, coaching_army_agents_per_post, coaching_army_niche, fake_members_enabled
             FROM community_ai_config WHERE webapp_id = ?", [$wid]
        );
        if (!$cfg || !$cfg->coaching_army_mode || !$cfg->fake_members_enabled) return 0;

        $agentsPerPost = max(1, min(5, (int)($cfg->coaching_army_agents_per_post ?? 3)));
        $niche = $cfg->coaching_army_niche ?? 'default';

        // Find real member posts with no agent response yet (last 6 hours)
        $posts = $this->db->query(
            "SELECT p.id as post_id, p.content, p.user_id,
                    COALESCE(u.first_name, u.name) as member_name,
                    p.created_at
             FROM posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ? AND p.fake_member_id IS NULL
               AND p.created_at >= DATE_SUB(NOW(), INTERVAL 6 HOUR)
               AND p.created_at <= DATE_SUB(NOW(), INTERVAL 4 MINUTE)
               AND NOT EXISTS (
                 SELECT 1 FROM comments c
                 WHERE c.post_id = p.id AND c.fake_member_id IS NOT NULL
               )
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

    /**
     * Deploy N agents on a single post — each with a different response role
     */
    private function deployArmyOnPost(int $wid, object $post, int $count, string $niche, int $adminId): int
    {
        $agents = $this->pickAgentsForPost($wid, $post->content, $niche, $count);
        if (empty($agents)) return 0;

        $roles = array_keys(self::RESPONSE_ROLES);
        shuffle($roles);

        $deployed = 0;
        $delayMinutes = 0;

        foreach ($agents as $i => $agent) {
            $role = $roles[$i % count($roles)];
            $roleInstruction = self::RESPONSE_ROLES[$role];

            $response = $this->generateArmyResponse($wid, $agent, $post, $role, $roleInstruction);
            if (!$response) continue;

            // Stagger: first agent immediately, others +2–6 min apart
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

    /**
     * Pick the most relevant agents for this post content
     */
    private function pickAgentsForPost(int $wid, string $content, string $niche, int $count): array
    {
        $nicheSpecs = self::NICHE_SPECIALTIES[$niche] ?? self::NICHE_SPECIALTIES['default'];

        // Load all active army agents for this webapp
        $agents = $this->db->query(
            "SELECT id, display_name, avatar_url, specialty, expertise_prompt,
                    bio, writing_style, country, last_activity_at
             FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1
               AND specialty IS NOT NULL
               AND can_execute_tasks = 1
             ORDER BY last_activity_at ASC",
            [$wid]
        );
        if (empty($agents)) return [];

        // Score agents by content relevance + cooldown
        $contentLower = mb_strtolower($content);
        $scored = [];
        foreach ($agents as $a) {
            // Cooldown: army agents need 30 min rest between responses
            if ($a->last_activity_at && (time() - strtotime($a->last_activity_at)) < 1800) continue;

            $score = 0;
            // Specialty in niche list
            if (in_array($a->specialty, $nicheSpecs)) $score += 3;
            // Specialty keywords appear in content
            $specWords = explode('_', $a->specialty);
            foreach ($specWords as $w) {
                if (mb_strlen($w) > 3 && str_contains($contentLower, $w)) $score += 5;
            }
            // Variety: prefer agents that haven't responded recently
            $score += ($a->last_activity_at ? 0 : 2);

            $scored[] = ['agent' => $a, 'score' => $score];
        }

        if (empty($scored)) return [];

        // Sort by score desc, pick top N — ensure specialty variety
        usort($scored, fn($a, $b) => $b['score'] - $a['score']);
        $picked = [];
        $usedSpecs = [];
        foreach ($scored as $s) {
            if (count($picked) >= $count) break;
            $spec = $s['agent']->specialty;
            if (in_array($spec, $usedSpecs)) continue; // one agent per specialty
            $picked[] = $s['agent'];
            $usedSpecs[] = $spec;
        }
        return $picked;
    }

    /**
     * Generate the expert army response for a specific role
     */
    private function generateArmyResponse(int $wid, object $agent, object $post, string $role, string $roleInstruction): ?string
    {
        $isDE = in_array($agent->country ?? 'DE', ['DE','AT','CH']);
        $memberFirst = explode(' ', trim($post->member_name ?? ''))[0] ?? '';

        $agentBase = !empty($agent->expertise_prompt)
            ? $agent->expertise_prompt
            : ($isDE
                ? "Du bist {$agent->display_name}, Experte für {$agent->specialty}."
                : "You are {$agent->display_name}, expert in {$agent->specialty}.");

        $agentBase .= !empty($agent->bio) ? "\nBIO: {$agent->bio}" : '';
        $agentBase .= !empty($agent->writing_style) ? "\nSTIL: {$agent->writing_style}" : '';

        $langNote = $isDE ? 'Antworte auf Deutsch.' : 'Reply in English.';
        $sys = $agentBase . "\n\nDEINE ROLLE BEI DIESEM POST:\n" . $roleInstruction;
        $sys .= $isDE
            ? "\n\nWICHTIG: Du bist ein echter Community-Experte der einem Menschen wirklich helfen will. Nicht generisch. Nicht oberflächlich. Spezifisch auf das was {$memberFirst} geschrieben hat. Max 200 Wörter. Natürlich, warm, direkt. {$langNote}"
            : "\n\nIMPORTANT: You are a real community expert genuinely helping a person. Not generic. Not shallow. Specific to what {$memberFirst} wrote. Max 200 words. Natural, warm, direct. {$langNote}";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [
                ['role' => 'user', 'content' => "{$post->member_name} schreibt in der Community:\n\n\"{$post->content}\"\n\nDeine Antwort als {$agent->display_name}:"]
            ], $model, $wid, 0.88, 350);
            $reply = trim($r['content'] ?? '');
            return empty($reply) ? null : $reply;
        } catch (\Throwable $e) {
            error_log("[CoachingArmy] generate error: " . $e->getMessage());
            return null;
        }
    }

    /** Post response immediately */
    private function postResponse(int $wid, int $postId, object $agent, string $content, int $adminId): void
    {
        $commentId = $this->db->insert(
            "INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id,
              display_name_override, avatar_url_override, is_ai_reply, created_at)
             VALUES (?, ?, NULL, ?, ?, ?, ?, 1, NOW())",
            [$postId, $adminId, $content, $agent->id, $agent->display_name, $agent->avatar_url]
        );
        $this->db->execute(
            "UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?",
            [$postId]
        );
        $this->db->execute(
            "UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?",
            [$agent->id]
        );
        $this->db->insert(
            "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
             VALUES (?, ?, 'army_response', ?, ?, NOW())",
            [$wid, $agent->id, $postId, mb_substr($content, 0, 300)]
        );
        try {
            (new CommentNotificationService())->notify($postId, $commentId, $agent->display_name, $adminId, $agent->id);
        } catch (\Throwable $e) {}
    }

    /** Schedule delayed response via comment_auto_reply_queue workaround — stored for next cron run */
    private function scheduleDelayedResponse(int $wid, int $postId, object $agent, string $content, int $adminId, int $delayMinutes): void
    {
        // Store as pending in fake_member_activities with future timestamp
        $this->db->insert(
            "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
             VALUES (?, ?, 'army_response', ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))",
            [$wid, $agent->id, $postId, $content, $delayMinutes]
        );
        // Update last_activity_at to prevent other army runs from also picking this agent
        $this->db->execute(
            "UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?",
            [$agent->id]
        );
    }

    /**
     * Flush pending delayed responses (called every cron run)
     */
    public function flushPendingResponses(int $wid): int
    {
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        $pending = $this->db->query(
            "SELECT fa.fake_member_id, fa.target_post_id, fa.content, fa.id as activity_id,
                    fm.display_name, fm.avatar_url
             FROM fake_member_activities fa
             JOIN fake_community_members fm ON fm.id = fa.fake_member_id
             WHERE fa.webapp_id = ? AND fa.activity_type = 'army_response'
               AND fa.created_at <= NOW()
               AND NOT EXISTS (
                 SELECT 1 FROM comments c
                 WHERE c.post_id = fa.target_post_id AND c.fake_member_id = fa.fake_member_id
               )
             ORDER BY fa.created_at ASC LIMIT 10",
            [$wid]
        );
        if (empty($pending)) return 0;

        $flushed = 0;
        foreach ($pending as $p) {
            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id,
                  display_name_override, avatar_url_override, is_ai_reply, created_at)
                 VALUES (?, ?, NULL, ?, ?, ?, ?, 1, NOW())",
                [$p->target_post_id, $adminId, $p->content, $p->fake_member_id, $p->display_name, $p->avatar_url]
            );
            $this->db->execute(
                "UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?",
                [$p->target_post_id]
            );
            $this->db->execute(
                "UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?",
                [$p->fake_member_id]
            );
            try {
                (new CommentNotificationService())->notify($p->target_post_id, $commentId, $p->display_name, $adminId, $p->fake_member_id);
            } catch (\Throwable $e) {}
            $flushed++;
        }
        return $flushed;
    }

    /** Auto-assign specialties distributed across niche when creating bulk fake members */
    public static function autoAssignSpecialties(string $niche, int $totalCount): array
    {
        $specs = self::NICHE_SPECIALTIES[$niche] ?? self::NICHE_SPECIALTIES['default'];
        $result = [];
        for ($i = 0; $i < $totalCount; $i++) {
            $result[] = $specs[$i % count($specs)];
        }
        return $result;
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]
        );
        if ($a) return (int)$a->id;
        $t = $this->db->queryOne(
            "SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]
        );
        return $t ? (int)$t->owner_user_id : null;
    }
}
