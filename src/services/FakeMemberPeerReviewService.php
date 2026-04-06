<?php
/**
 * glulando.de — FakeMemberPeerReviewService v1.0
 * Agents review each other's answers: complement, correct, add perspective.
 * Called from FakeMemberCronService after expert replies.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberPeerReviewService
{
    private Database $db;
    private const MAX_REVIEWS_PER_RUN = 2;
    private const MIN_DELAY_MINUTES = 8;
    private const MAX_RESPONSE_CHARS = 400;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Find recent agent answers that could benefit from a second expert opinion.
     * Only triggers when a different-specialty agent with peer_review_enabled exists.
     */
    public function handlePeerReviews(int $wid): int
    {
        // Find recent agent comments that haven't been peer-reviewed yet
        $agentComments = $this->db->query(
            "SELECT c.id, c.post_id, c.content, c.fake_member_id, c.parent_id,
                    fm.specialty as original_specialty, fm.display_name as original_name
             FROM comments c
             JOIN fake_community_members fm ON fm.id = c.fake_member_id
             WHERE c.fake_member_id IS NOT NULL
               AND fm.webapp_id = ?
               AND fm.specialty IS NOT NULL
               AND c.created_at >= DATE_SUB(NOW(), INTERVAL 6 HOUR)
               AND c.created_at <= DATE_SUB(NOW(), INTERVAL ? MINUTE)
               AND NOT EXISTS (
                   SELECT 1 FROM fake_member_activities fma
                   WHERE fma.webapp_id = ? AND fma.activity_type = 'peer_review'
                     AND fma.target_post_id = c.post_id
               )
             ORDER BY c.created_at DESC LIMIT 8",
            [$wid, self::MIN_DELAY_MINUTES, $wid]
        );

        if (empty($agentComments)) return 0;

        // Find agents that can peer-review
        $reviewers = $this->db->query(
            "SELECT id, display_name, avatar_url, bio, interests, specialty,
                    expertise_prompt, writing_style, agent_role, country, language, last_activity_at
             FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 AND peer_review_enabled = 1 AND specialty IS NOT NULL",
            [$wid]
        );
        if (empty($reviewers)) return 0;

        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;
        $reviewed = 0;

        foreach ($agentComments as $ac) {
            if ($reviewed >= self::MAX_REVIEWS_PER_RUN) break;

            // Find a reviewer with DIFFERENT specialty
            $reviewer = $this->findReviewer($reviewers, $ac);
            if (!$reviewer) continue;

            // Cooldown
            if ($reviewer->last_activity_at && (time() - strtotime($reviewer->last_activity_at)) < 600) continue;

            // Already commented on this post?
            $dup = $this->db->queryOne(
                "SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1",
                [$ac->post_id, $reviewer->id]
            );
            if ($dup) continue;

            // Get the original question for context
            $originalQ = $this->getOriginalQuestion($ac);

            $review = $this->generateReview($wid, $reviewer, $ac, $originalQ);
            if (!$review) continue;

            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                [$ac->post_id, $adminId, $ac->id, $review, $reviewer->id, $reviewer->display_name, $reviewer->avatar_url]
            );

            $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$ac->post_id]);
            $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$reviewer->id]);

            $this->db->insert(
                "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
                 VALUES (?, ?, 'peer_review', ?, ?, NOW())",
                [$wid, $reviewer->id, $ac->post_id, mb_substr($review, 0, 500)]
            );

            try {
                (new CommentNotificationService())->notify($ac->post_id, $commentId, $reviewer->display_name, $adminId, $reviewer->id);
            } catch (\Throwable $e) {}

            $reviewed++;
        }

        return $reviewed;
    }

    private function findReviewer(array $reviewers, object $agentComment): ?object
    {
        $candidates = [];
        foreach ($reviewers as $r) {
            // Must be different agent AND different specialty
            if ((int)$r->id === (int)$agentComment->fake_member_id) continue;
            if ($r->specialty === $agentComment->original_specialty) continue;

            // Check if this reviewer's specialty adds value
            if ($this->specialtiesComplement($r->specialty, $agentComment->original_specialty)) {
                $candidates[] = $r;
            }
        }
        if (empty($candidates)) return null;
        return $candidates[array_rand($candidates)];
    }

    /** Determine if two specialties complement each other for cross-review */
    private function specialtiesComplement(string $reviewer, string $original): bool
    {
        $pairs = [
            'ads'       => ['analytics','finance','copywriting','strategy'],
            'analytics' => ['ads','strategy','seo','content'],
            'copywriting'=> ['seo','ads','design','email','sales'],
            'seo'       => ['content','copywriting','tech','analytics'],
            'finance'   => ['ads','strategy','sales'],
            'mindset'   => ['strategy','sales','content'],
            'tech'      => ['seo','design','analytics'],
            'design'    => ['copywriting','content','ads'],
            'sales'     => ['copywriting','ads','strategy','mindset'],
            'strategy'  => ['finance','ads','analytics','sales','content'],
            'content'   => ['seo','copywriting','design','analytics'],
            'email'     => ['copywriting','sales','analytics'],
        ];
        return in_array($original, $pairs[$reviewer] ?? [], true);
    }

    private function getOriginalQuestion(object $agentComment): string
    {
        // Try to get the parent comment (the actual question)
        if ($agentComment->parent_id) {
            $parent = $this->db->queryOne("SELECT content FROM comments WHERE id = ?", [$agentComment->parent_id]);
            if ($parent) return $parent->content;
        }
        // Fallback: get the post
        $post = $this->db->queryOne("SELECT content FROM posts WHERE id = ?", [$agentComment->post_id]);
        return $post->content ?? '';
    }

    private function generateReview(int $wid, object $reviewer, object $agentComment, string $originalQ): ?string
    {
        $c = $reviewer->country ?? 'DE';
        $isDE = in_array($c, ['DE','AT','CH']);
        $rSpec = $isDE ? FakeMemberExpertReplyService::specialtyLabelDEPublic($reviewer->specialty) : $reviewer->specialty;

        $sys = !empty($reviewer->expertise_prompt) ? $reviewer->expertise_prompt : '';
        $sys .= $isDE
            ? "\nDu bist {$reviewer->display_name}, Experte f\u{00fc}r {$rSpec}."
            : "\nYou are {$reviewer->display_name}, expert in {$reviewer->specialty}.";

        $sys .= $isDE
            ? "\n\nAUFGABE: Ein anderer Experte ({$agentComment->original_name}, {$agentComment->original_specialty}) hat eine Antwort gegeben. "
              . "Erg\u{00e4}nze aus DEINER Fachperspektive ({$rSpec}). "
              . "Stimme zu wo es passt, korrigiere sachlich wo n\u{00f6}tig, erg\u{00e4}nze was fehlt."
            : "\n\nTASK: Another expert ({$agentComment->original_name}, {$agentComment->original_specialty}) gave an answer. "
              . "Add YOUR perspective from {$reviewer->specialty}. "
              . "Agree where appropriate, correct factually where needed, add what's missing.";

        $sys .= "\n\nREGELN:";
        $sys .= "\n- MAX " . self::MAX_RESPONSE_CHARS . " Zeichen.";
        $sys .= $isDE
            ? "\n- Referenziere {$agentComment->original_name} nat\u{00fc}rlich: 'Wie {$agentComment->original_name} richtig sagt...' oder 'Erg\u{00e4}nzend dazu...'"
            : "\n- Reference {$agentComment->original_name} naturally: 'As {$agentComment->original_name} correctly notes...' or 'Adding to that...'";
        $sys .= $isDE ? "\n- Du-Form. Konkret. Kein Geschwurbel." : "\n- Be specific. No fluff.";
        $sys .= "\n- NUR Antwort-Text.";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $prompt = "Urspr\u{00fc}ngliche Frage: \"{$originalQ}\"\n\n"
                    . "{$agentComment->original_name} ({$agentComment->original_specialty}) antwortete:\n\"{$agentComment->content}\"\n\n"
                    . "Deine erg\u{00e4}nzende Einsch\u{00e4}tzung als {$rSpec}-Experte:";

            $r = $ai->chat($sys, [['role' => 'user', 'content' => $prompt]], $model, $wid, 0.85, 250);
            $reply = trim($r['content'] ?? '');
            if (empty($reply)) return null;
            return self::enforceCharLimit($reply);
        } catch (\Throwable $e) {
            error_log("[PeerReview] generate error: " . $e->getMessage());
            return null;
        }
    }

    private static function enforceCharLimit(string $text): string
    {
        $text = trim($text, "\"'\xE2\x80\x9C\xE2\x80\x9D");
        if (mb_strlen($text) <= self::MAX_RESPONSE_CHARS) return $text;
        $cut = mb_substr($text, 0, self::MAX_RESPONSE_CHARS);
        $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?'));
        return $lastDot > 40 ? mb_substr($cut, 0, $lastDot + 1) : $cut;
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
            [$wid]
        );
        if ($a) return (int)$a->id;
        $t = $this->db->queryOne("SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]);
        return $t ? (int)$t->owner_user_id : null;
    }
}
