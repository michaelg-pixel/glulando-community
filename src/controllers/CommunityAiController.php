<?php
/**
 * glulando.de — Community AI Controller v1.5
 * v1.5: + SpaceAiConfigService (per-Space Prompt, Persona, RAG)
 * v1.4: + MemberContext in buildAiReply, + SpaceCreditHelper (paid = free)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\CreditService;
use Glulando\Services\SpaceCreditHelper;
use Glulando\Services\MemberContextService;
use Glulando\Services\SpaceAiConfigService;

class CommunityAiController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /api/v1/admin/community-ai/config */
    public function getConfig(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$webapp->id]);
        Response::success(['config' => $cfg ? (array)$cfg : [
            'enabled'=>0,'auto_comment'=>0,'comment_style'=>'','comment_prompt'=>'',
            'max_comments_per_day'=>10,'recommend_products'=>1,'use_rag'=>1,
            'auto_reply_mode'=>'off','auto_reply_cooldown_minutes'=>60,
        ]]);
    }

    /** POST /api/v1/admin/community-ai/config */
    public function saveConfig(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $fields = ['enabled','auto_comment','comment_style','comment_prompt','max_comments_per_day','recommend_products','use_rag','auto_reply_mode','auto_reply_cooldown_minutes'];
        $existing = $this->db->queryOne("SELECT id FROM community_ai_config WHERE webapp_id = ?", [$webapp->id]);
        if ($existing) {
            $sets = []; $vals = [];
            foreach ($fields as $f) { if (isset($input[$f])) { $sets[] = "$f = ?"; $vals[] = $input[$f]; } }
            if (!empty($sets)) { $vals[] = $webapp->id; $this->db->execute("UPDATE community_ai_config SET " . implode(', ', $sets) . " WHERE webapp_id = ?", $vals); }
        } else {
            $this->db->insert("INSERT INTO community_ai_config (webapp_id, enabled, auto_comment, comment_style, comment_prompt, max_comments_per_day, recommend_products, use_rag, auto_reply_mode, auto_reply_cooldown_minutes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", [
                $webapp->id, $input['enabled']??0, $input['auto_comment']??0,
                $input['comment_style']??'', $input['comment_prompt']??'',
                $input['max_comments_per_day']??10, $input['recommend_products']??1, $input['use_rag']??1,
                $input['auto_reply_mode']??'off', $input['auto_reply_cooldown_minutes']??60,
            ]);
        }
        Response::success(null, 'Gespeichert.');
    }

    /** GET /api/v1/admin/spaces/{id}/ai-config */
    public function getSpaceAiConfig(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $spaceId = (int)($params['id'] ?? 0);
        $cfg = SpaceAiConfigService::getSpaceConfig($spaceId);
        Response::success(['config' => $cfg ? (array)$cfg : null]);
    }

    /** POST /api/v1/admin/spaces/{id}/ai-config */
    public function saveSpaceAiConfig(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $spaceId = (int)($params['id'] ?? 0);
        $space = $this->db->queryOne("SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ?", [$spaceId, $webapp->id]);
        if (!$space) Response::error('Space nicht gefunden.', 404);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        SpaceAiConfigService::saveSpaceConfig($spaceId, $webapp->id, $input);
        Response::success(null, 'Space-KI-Config gespeichert.');
    }

    /** POST /api/v1/community/improve-text */
    public function improveText(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $text = trim($input['text'] ?? ''); $linkedType = $input['linked_type'] ?? null; $linkedName = $input['linked_name'] ?? null;
        if (empty($text) && empty($linkedName)) { Response::error('Text erforderlich.', 422); return; }
        $credits = new CreditService();
        $cost = $credits->getCost('community_post_improve', $webapp->id);
        if (!$credits->webappHasCredits($webapp->id, $cost)) { Response::error("Nicht genug Credits ({$cost}).", 402); return; }
        $typeLabels = ['course'=>'Videokurs','webinar'=>'Webinar','vsl'=>'VSL','coaching'=>'Group Coaching'];
        if ($linkedName && !$text) { $prompt = "Schreibe einen engagierenden Community-Post fuer meinen " . ($typeLabels[$linkedType]??$linkedType) . " \"{$linkedName}\". Neugier wecken, CTA, Hashtags. NUR Post-Text."; }
        elseif ($linkedName && $text) { $prompt = "Verbessere diesen Post fuer " . ($typeLabels[$linkedType]??$linkedType) . " \"{$linkedName}\". Klarer, engagierender, CTA+Hashtags. NUR Text:\n\n{$text}"; }
        else { $prompt = "Verbessere diesen Community-Post. Klarer, engagierender, Hashtags. NUR Text:\n\n{$text}"; }
        try {
            $ai = new AiService(); $model = $ai->resolveModel($webapp->id, 'coaching');
            $result = $ai->chat('Du bist ein Community-Experte. Authentische Posts. Duzen.', [['role'=>'user','content'=>$prompt]], $model, $webapp->id, 0.8);
            $improved = trim($result['content'] ?? '');
        } catch (\Throwable $e) { Response::error('KI nicht verfuegbar.', 503); return; }
        if (empty($improved)) { Response::error('KI konnte nichts generieren.', 500); return; }
        try { $newBalance = $credits->deductWebapp($webapp->id, 'community_post_improve', 'KI Post-Verbesserung'); } catch (\Throwable $e) {}
        Response::success(['improved_text'=>$improved,'credits_used'=>$cost,'balance'=>$newBalance??null], 'Text verbessert.');
    }

    /** POST /api/v1/community/ai-reply/{commentId} */
    public function replyToComment(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $commentId = (int)($params['commentId'] ?? 0);
        $comment = $this->db->queryOne(
            "SELECT c.*, u.name as author_name, u.first_name as author_first_name,
                    p.id as post_id, p.content as post_content
             FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id
             WHERE c.id = ? AND p.webapp_id = ?", [$commentId, $webapp->id]
        );
        if (!$comment) { Response::error('Kommentar nicht gefunden.', 404); return; }
        if (!SpaceCreditHelper::canAfford($webapp->id, (int)$comment->post_id, 'community_ai_comment')) {
            $credits = new CreditService();
            $cost = $credits->getCost('community_ai_comment', $webapp->id) ?: 1;
            Response::error("Credits: {$cost} noetig.", 402); return;
        }
        $displayName = $comment->author_first_name ?: $comment->author_name;
        $reply = self::buildAiReply($webapp->id, (int)$comment->post_id, $comment->post_content, $comment->content, $displayName, (int)$comment->user_id);
        if (!$reply) { Response::error('KI nicht verfuegbar.', 503); return; }
        $adminId = self::getAdminId($webapp->id) ?? $user->sub;
        $newId = $this->db->insert("INSERT INTO comments (post_id, user_id, parent_id, content, created_at) VALUES (?, ?, ?, ?, NOW())", [$comment->post_id, $adminId, $commentId, $reply]);
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$comment->post_id]);
        SpaceCreditHelper::chargeIfNeeded($webapp->id, (int)$comment->post_id, 'community_ai_comment', "KI-Antwort #{$commentId}");
        $isPaid = SpaceCreditHelper::isPaidSpace((int)$comment->post_id);
        $credits = new CreditService();
        $cost = $credits->getCost('community_ai_comment', $webapp->id) ?: 1;
        Response::success(['reply'=>$reply,'comment_id'=>$newId,'parent_id'=>$commentId,'post_id'=>$comment->post_id,'credits_used'=>$isPaid ? 0 : $cost], 'KI-Antwort erstellt.');
    }

    /** POST /api/v1/admin/community-ai/comment/{postId} */
    public function generateComment(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $postId = (int)($params['postId'] ?? 0);
        $post = $this->db->queryOne("SELECT p.*, u.name as author_name FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.webapp_id = ?", [$postId, $webapp->id]);
        if (!$post) Response::error('Post nicht gefunden.', 404);
        if (!SpaceCreditHelper::canAfford($webapp->id, $postId, 'community_ai_comment')) {
            Response::error('Nicht genug Credits.', 402);
        }
        $comment = $this->buildAiComment($post, $webapp->id, $postId);
        if (!$comment) Response::error('KI konnte nicht generieren.', 500);
        $commenterId = self::getAdminId($webapp->id) ?? $user->sub;
        $this->db->insert("INSERT INTO comments (post_id, user_id, content, created_at) VALUES (?, ?, ?, NOW())", [$postId, $commenterId, $comment]);
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, ai_commented = 1 WHERE id = ?", [$postId]);
        SpaceCreditHelper::chargeIfNeeded($webapp->id, $postId, 'community_ai_comment', "KI-Kommentar Post #{$postId}");
        Response::success(['comment'=>$comment,'post_id'=>$postId], 'KI-Kommentar erstellt.');
    }

    /** POST /api/v1/admin/community-ai/suggest-comment/{postId} */
    public function suggestComment(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $postId = (int)($params['postId'] ?? 0);
        $post = $this->db->queryOne("SELECT p.*, u.name as author_name FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.webapp_id = ?", [$postId, $webapp->id]);
        if (!$post) Response::error('Post nicht gefunden.', 404);
        Response::success(['suggestion' => $this->buildAiComment($post, $webapp->id, $postId)]);
    }

    // ═══════════════════════════════════════════════════════
    // v1.5: Space-aware buildAiReply mit Persona + RAG-Collection
    // ═══════════════════════════════════════════════════════
    public static function buildAiReply(int $webappId, int $postId, string $postContent, string $commentContent, string $authorName, int $commentUserId = 0): ?string
    {
        $db = Database::getInstance();
        // v1.5: Merged Space+Webapp Config
        $cfg = SpaceAiConfigService::getConfig($webappId, $postId);

        // Persona: Space-eigener Name oder Admin-Name
        if (!empty($cfg->ai_persona_name)) {
            $coachName = $cfg->ai_persona_name;
        } else {
            $admin = $db->queryOne("SELECT u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$webappId]);
            $coachName = $admin->first_name ?: $admin->name ?: 'Coach';
        }

        $sys = ["Du bist {$coachName}, Coach dieser Community.", "Du antwortest auf den Kommentar eines Mitglieds."];
        if (!empty($cfg->comment_prompt)) $sys[] = "STIL:\n" . $cfg->comment_prompt;
        if (!empty($cfg->comment_style)) $sys[] = "TONALITAET: " . $cfg->comment_style;

        // Member-Kontext
        if ($commentUserId > 0) {
            try {
                $mcs = new MemberContextService();
                $memberBlock = $mcs->getContextBlock($commentUserId, $webappId);
                if ($memberBlock) $sys[] = $memberBlock;
            } catch (\Throwable $e) {
                error_log("AutoReply MemberContext: " . $e->getMessage());
            }
        }

        // RAG: Space-eigene Collection oder Webapp-Default
        if ($cfg->use_rag) {
            try {
                $rag = new RagService();
                $collection = $cfg->rag_collection ?: null;
                $chunks = $collection
                    ? $rag->retrieve($webappId, $commentContent, $collection)
                    : $rag->retrieve($webappId, $commentContent);
                if (!empty($chunks)) $sys[] = "WISSEN:\n" . $rag->buildContextBlock($chunks);
            } catch (\Throwable $e) { error_log("AutoReply RAG: " . $e->getMessage()); }
        }

        $sys[] = "REGELN:\n- Warmherzig, kurz (2-4 Saetze). Konkret auf den Kommentar eingehen.\n- Wenn du den Kursfortschritt des Users kennst, beziehe dich darauf.\n- Tipp oder Folgefrage. Duzen. Kein Marketing. NUR Antwort-Text.";

        try {
            $ai = new AiService(); $model = $ai->resolveModel($webappId, 'coaching');
            $result = $ai->chat(implode("\n\n", $sys), [['role'=>'user','content'=>"Post:\n{$postContent}\n\nKommentar von {$authorName}:\n{$commentContent}"]], $model, $webappId, 0.8);
            return trim($result['content'] ?? '') ?: null;
        } catch (\Throwable $e) { error_log("AutoReply AI: " . $e->getMessage()); return null; }
    }

    public static function getAdminId(int $webappId): ?int
    {
        $admin = Database::getInstance()->queryOne("SELECT id FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [$webappId]);
        return $admin ? (int)$admin->id : null;
    }

    // v1.5: Post-Level mit Space-Config
    private function buildAiComment(object $post, int $webappId, int $postId): ?string
    {
        $cfg = SpaceAiConfigService::getConfig($webappId, $postId);
        $coachName = $cfg->ai_persona_name ?: null;
        if (!$coachName) {
            $admin = $this->db->queryOne("SELECT u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$webappId]);
            $coachName = $admin->first_name ?: $admin->name ?: 'Coach';
        }
        $sys = ["Du bist {$coachName}, Coach dieser Community.", "Du antwortest auf einen Post."];
        if (!empty($cfg->comment_prompt)) $sys[] = "STIL:\n" . $cfg->comment_prompt;
        if (!empty($cfg->comment_style)) $sys[] = "TONALITAET: " . $cfg->comment_style;
        try {
            $mcs = new MemberContextService();
            $memberBlock = $mcs->getContextBlock((int)$post->user_id, $webappId);
            if ($memberBlock) $sys[] = $memberBlock;
        } catch (\Throwable $e) {}
        if ($cfg->use_rag) {
            try { $rag = new RagService();
                $collection = $cfg->rag_collection ?: null;
                $chunks = $collection ? $rag->retrieve($webappId, $post->content, $collection) : $rag->retrieve($webappId, $post->content);
                if (!empty($chunks)) $sys[] = "WISSEN:\n" . $rag->buildContextBlock($chunks);
            } catch (\Throwable $e) {}
        }
        if ($cfg->recommend_products ?? true) {
            $products = $this->db->query("SELECT name, description, price_display FROM product_catalog WHERE webapp_id = ? AND active = 1 LIMIT 5", [$webappId]);
            if (!empty($products)) { $sys[] = "PRODUKTE:\n" . implode("\n", array_map(fn($p)=>"- {$p->name}: {$p->description} ({$p->price_display})", $products)); }
        }
        $sys[] = "REGELN:\n- Warmherzig, kurz (2-4 Saetze). Konkret auf den Post. Folgefrage/Tipp. Duzen. NUR Text.";
        try { $ai = new AiService(); $model = $ai->resolveModel($webappId, 'coaching');
            $result = $ai->chat(implode("\n\n", $sys), [['role'=>'user','content'=>"Post von {$post->author_name}:\n\n{$post->content}"]], $model, $webappId, 0.8);
            return trim($result['content'] ?? '') ?: null;
        } catch (\Throwable $e) { error_log("CommunityAI: " . $e->getMessage()); return null; }
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(object $user): object { $w = Database::getInstance()->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine WebApp.', 404); exit; } return $w; }
}
