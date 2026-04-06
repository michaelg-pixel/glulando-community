<?php
/**
 * glulando.de — FakeMemberPeerReviewService v1.1
 * v1.1: Own specialtyLabel method (no cross-class dependency)
 * v1.0: Agents review each other's answers: complement, correct, add perspective.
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

    public function handlePeerReviews(int $wid): int
    {
        $agentComments = $this->db->query(
            "SELECT c.id, c.post_id, c.content, c.fake_member_id, c.parent_id,
                    fm.specialty as original_specialty, fm.display_name as original_name
             FROM comments c
             JOIN fake_community_members fm ON fm.id = c.fake_member_id
             WHERE c.fake_member_id IS NOT NULL
               AND fm.webapp_id = ? AND fm.specialty IS NOT NULL
               AND c.created_at >= DATE_SUB(NOW(), INTERVAL 6 HOUR)
               AND c.created_at <= DATE_SUB(NOW(), INTERVAL ? MINUTE)
               AND NOT EXISTS (
                   SELECT 1 FROM fake_member_activities fma
                   WHERE fma.webapp_id = ? AND fma.activity_type = 'peer_review' AND fma.target_post_id = c.post_id
               )
             ORDER BY c.created_at DESC LIMIT 8",
            [$wid, self::MIN_DELAY_MINUTES, $wid]
        );
        if (empty($agentComments)) return 0;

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
            $reviewer = $this->findReviewer($reviewers, $ac);
            if (!$reviewer) continue;
            if ($reviewer->last_activity_at && (time() - strtotime($reviewer->last_activity_at)) < 600) continue;
            $dup = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$ac->post_id, $reviewer->id]);
            if ($dup) continue;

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
            try { (new CommentNotificationService())->notify($ac->post_id, $commentId, $reviewer->display_name, $adminId, $reviewer->id); } catch (\Throwable $e) {}
            $reviewed++;
        }
        return $reviewed;
    }

    private function findReviewer(array $reviewers, object $ac): ?object
    {
        $candidates = [];
        foreach ($reviewers as $r) {
            if ((int)$r->id === (int)$ac->fake_member_id) continue;
            if ($r->specialty === $ac->original_specialty) continue;
            if ($this->specialtiesComplement($r->specialty, $ac->original_specialty)) $candidates[] = $r;
        }
        return !empty($candidates) ? $candidates[array_rand($candidates)] : null;
    }

    private function specialtiesComplement(string $reviewer, string $original): bool
    {
        $pairs = [
            'ads'        => ['analytics','finance','copywriting','strategy'],
            'analytics'  => ['ads','strategy','seo','content'],
            'copywriting'=> ['seo','ads','design','email','sales'],
            'seo'        => ['content','copywriting','tech','analytics'],
            'finance'    => ['ads','strategy','sales'],
            'mindset'    => ['strategy','sales','content'],
            'tech'       => ['seo','design','analytics'],
            'design'     => ['copywriting','content','ads'],
            'sales'      => ['copywriting','ads','strategy','mindset'],
            'strategy'   => ['finance','ads','analytics','sales','content'],
            'content'    => ['seo','copywriting','design','analytics'],
            'email'      => ['copywriting','sales','analytics'],
        ];
        return in_array($original, $pairs[$reviewer] ?? [], true);
    }

    private function getOriginalQuestion(object $ac): string
    {
        if ($ac->parent_id) {
            $parent = $this->db->queryOne("SELECT content FROM comments WHERE id = ?", [$ac->parent_id]);
            if ($parent) return $parent->content;
        }
        $post = $this->db->queryOne("SELECT content FROM posts WHERE id = ?", [$ac->post_id]);
        return $post->content ?? '';
    }

    private function generateReview(int $wid, object $reviewer, object $ac, string $originalQ): ?string
    {
        $c = $reviewer->country ?? 'DE';
        $isDE = in_array($c, ['DE','AT','CH']);
        $rSpec = $isDE ? self::specialtyLabelDE($reviewer->specialty) : $reviewer->specialty;
        $oSpec = $isDE ? self::specialtyLabelDE($ac->original_specialty) : $ac->original_specialty;

        $sys = !empty($reviewer->expertise_prompt) ? $reviewer->expertise_prompt : '';
        $sys .= $isDE
            ? "\nDu bist {$reviewer->display_name}, Experte f\u{00fc}r {$rSpec}."
            : "\nYou are {$reviewer->display_name}, expert in {$reviewer->specialty}.";
        $sys .= $isDE
            ? "\n\nAUFGABE: {$ac->original_name} ({$oSpec}) hat eine Antwort gegeben. Erg\u{00e4}nze aus DEINER Fachperspektive ({$rSpec}). Stimme zu wo es passt, korrigiere sachlich wo n\u{00f6}tig, erg\u{00e4}nze was fehlt."
            : "\n\nTASK: {$ac->original_name} ({$oSpec}) gave an answer. Add YOUR perspective from {$reviewer->specialty}. Agree where appropriate, correct where needed, add what's missing.";
        $sys .= "\n\nREGELN:\n- MAX " . self::MAX_RESPONSE_CHARS . " Zeichen.";
        $sys .= $isDE
            ? "\n- Referenziere {$ac->original_name}: 'Wie {$ac->original_name} richtig sagt...' oder 'Erg\u{00e4}nzend dazu...'"
            : "\n- Reference {$ac->original_name}: 'As {$ac->original_name} notes...' or 'Adding to that...'";
        $sys .= $isDE ? "\n- Du-Form. Konkret. NUR Antwort-Text." : "\n- Be specific. ONLY answer text.";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $prompt = ($isDE ? "Frage" : "Question") . ": \"{$originalQ}\"\n\n"
                    . "{$ac->original_name} ({$oSpec}):\n\"{$ac->content}\"\n\n"
                    . ($isDE ? "Deine erg\u{00e4}nzende Einsch\u{00e4}tzung:" : "Your complementary assessment:");
            $r = $ai->chat($sys, [['role' => 'user', 'content' => $prompt]], $model, $wid, 0.85, 250);
            $reply = trim($r['content'] ?? '');
            if (empty($reply)) return null;
            return self::enforceCharLimit($reply);
        } catch (\Throwable $e) {
            error_log("[PeerReview] generate error: " . $e->getMessage());
            return null;
        }
    }

    private static function specialtyLabelDE(string $spec): string
    {
        return match ($spec) {
            'seo' => 'SEO', 'copywriting' => 'Copywriting', 'ads' => 'Ads',
            'analytics' => 'Datenanalyse', 'finance' => 'Finanzen', 'mindset' => 'Mindset',
            'tech' => 'Technik', 'design' => 'Design', 'sales' => 'Vertrieb',
            'strategy' => 'Strategie', 'content' => 'Content', 'email' => 'E-Mail-Marketing',
            default => $spec,
        };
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
        $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]);
        if ($a) return (int)$a->id;
        $t = $this->db->queryOne("SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]);
        return $t ? (int)$t->owner_user_id : null;
    }
}
