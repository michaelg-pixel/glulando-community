<?php
/**
 * glulando.de — Community AI Controller v1.2
 * v1.2: + replyToComment für alle User (Member + Admin)
 * v1.1: + improveText endpoint with credit deduction
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\CreditService;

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
            'enabled' => 0, 'auto_comment' => 0, 'comment_style' => '',
            'comment_prompt' => '', 'max_comments_per_day' => 10,
            'recommend_products' => 1, 'use_rag' => 1,
        ]]);
    }

    /** POST /api/v1/admin/community-ai/config */
    public function saveConfig(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $fields = ['enabled','auto_comment','comment_style','comment_prompt','max_comments_per_day','recommend_products','use_rag'];
        $existing = $this->db->queryOne("SELECT id FROM community_ai_config WHERE webapp_id = ?", [$webapp->id]);

        if ($existing) {
            $sets = []; $vals = [];
            foreach ($fields as $f) {
                if (isset($input[$f])) { $sets[] = "$f = ?"; $vals[] = $input[$f]; }
            }
            if (!empty($sets)) { $vals[] = $webapp->id; $this->db->execute("UPDATE community_ai_config SET " . implode(', ', $sets) . " WHERE webapp_id = ?", $vals); }
        } else {
            $this->db->insert("INSERT INTO community_ai_config (webapp_id, enabled, auto_comment, comment_style, comment_prompt, max_comments_per_day, recommend_products, use_rag) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", [
                $webapp->id, $input['enabled'] ?? 0, $input['auto_comment'] ?? 0,
                $input['comment_style'] ?? '', $input['comment_prompt'] ?? '',
                $input['max_comments_per_day'] ?? 10, $input['recommend_products'] ?? 1, $input['use_rag'] ?? 1,
            ]);
        }
        Response::success(null, 'Gespeichert.');
    }

    /**
     * POST /api/v1/community/improve-text
     * KI-Textverbesserung — zugänglich für Admin UND Member
     */
    public function improveText(): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $text = trim($input['text'] ?? '');
        $linkedType = $input['linked_type'] ?? null;
        $linkedName = $input['linked_name'] ?? null;

        if (empty($text) && empty($linkedName)) {
            Response::error('Text oder verknüpfter Inhalt erforderlich.', 422);
            return;
        }

        $credits = new CreditService();
        $cost = $credits->getCost('community_post_improve', $webapp->id);

        if (!$credits->webappHasCredits($webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benötigt: {$cost}.", 402);
            return;
        }

        $typeLabels = ['course'=>'Videokurs','webinar'=>'Webinar','vsl'=>'VSL','coaching'=>'Group Coaching'];
        if ($linkedName && !$text) {
            $label = $typeLabels[$linkedType] ?? $linkedType;
            $prompt = "Schreibe einen engagierenden Community-Post für meinen {$label} \"{$linkedName}\". Neugier wecken, klarer CTA, passende Hashtags. Antworte NUR mit dem Post-Text.";
        } elseif ($linkedName && $text) {
            $label = $typeLabels[$linkedType] ?? $linkedType;
            $prompt = "Verbessere diesen Community-Post für meinen {$label} \"{$linkedName}\". Mach ihn klarer, engagierender, füge einen CTA und Hashtags hinzu. Antworte NUR mit dem verbesserten Text:\n\n{$text}";
        } else {
            $prompt = "Verbessere diesen Community-Post. Mach ihn klarer, engagierender und füge passende Hashtags hinzu. Antworte NUR mit dem verbesserten Text:\n\n{$text}";
        }

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($webapp->id, 'coaching');
            $result = $ai->chat(
                'Du bist ein Community-Experte. Schreibe engagierende, authentische Posts. Kein Marketing-Sprech. Duzen.',
                [['role' => 'user', 'content' => $prompt]],
                $model, $webapp->id, 0.8
            );
            $improved = trim($result['content'] ?? '');
        } catch (\Throwable $e) {
            error_log("CommunityAI improveText: " . $e->getMessage());
            Response::error('KI nicht verfügbar.', 503);
            return;
        }

        if (empty($improved)) {
            Response::error('KI konnte keinen Text generieren.', 500);
            return;
        }

        try {
            $newBalance = $credits->deductWebapp($webapp->id, 'community_post_improve', 'KI Post-Verbesserung');
        } catch (\Throwable $e) {
            error_log("CommunityAI credit deduct failed: " . $e->getMessage());
        }

        Response::success([
            'improved_text' => $improved,
            'credits_used'  => $cost,
            'balance'       => $newBalance ?? null,
        ], 'Text verbessert.');
    }

    /**
     * POST /api/v1/community/ai-reply/{commentId}
     * KI-Antwort auf einen Kommentar — zugänglich für ALLE auth. User
     * Erstellt einen verschachtelten Kommentar (parent_id) als Coach
     */
    public function replyToComment(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $commentId = (int)($params['commentId'] ?? 0);

        // Kommentar + Post laden
        $comment = $this->db->queryOne(
            "SELECT c.*, u.name as author_name, p.id as post_id, p.content as post_content, p.webapp_id
             FROM comments c
             JOIN users u ON u.id = c.user_id
             JOIN posts p ON p.id = c.post_id
             WHERE c.id = ? AND p.webapp_id = ?",
            [$commentId, $webapp->id]
        );

        if (!$comment) {
            Response::error('Kommentar nicht gefunden.', 404);
            return;
        }

        // Credit-Check
        $credits = new CreditService();
        $cost = $credits->getCost('community_ai_comment', $webapp->id) ?: 1;

        if (!$credits->webappHasCredits($webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benötigt: {$cost}.", 402);
            return;
        }

        // KI-Config + Coach-Name laden
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$webapp->id]);
        $admin = $this->db->queryOne(
            "SELECT u.id, u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$webapp->id]
        );
        $adminName = $admin->first_name ?: $admin->name ?: 'Coach';
        $adminId = $admin->id ?? $user->sub;

        // System-Prompt bauen
        $systemParts = [];
        $systemParts[] = "Du bist {$adminName}, Coach und Betreiber dieser Community.";
        $systemParts[] = "Du antwortest auf den Kommentar eines Mitglieds in der Community.";
        if ($cfg && !empty($cfg->comment_prompt)) $systemParts[] = "DEIN STIL:\n" . $cfg->comment_prompt;
        if ($cfg && !empty($cfg->comment_style)) $systemParts[] = "TONALITAET: " . $cfg->comment_style;

        // RAG Kontext
        if (!$cfg || $cfg->use_rag) {
            try {
                $rag = new RagService();
                $chunks = $rag->retrieve($webapp->id, $comment->content);
                if (!empty($chunks)) $systemParts[] = "RELEVANTES WISSEN:\n" . $rag->buildContextBlock($chunks);
            } catch (\Throwable $e) { error_log("CommunityAI RAG reply: " . $e->getMessage()); }
        }

        $systemParts[] = "REGELN:\n- Warmherzig, persoenlich, kurz (2-4 Saetze).\n- Beziehe dich konkret auf den Kommentar.\n- Gib einen hilfreichen Tipp oder stelle eine Folgefrage.\n- Kein Marketing-Sprech. Duzen.\n- NUR Antwort-Text, keine Anrede wie 'Hallo'.";

        // User-Prompt mit Kontext
        $userPrompt = "Original-Post:\n{$comment->post_content}\n\nKommentar von {$comment->author_name}:\n{$comment->content}";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($webapp->id, 'coaching');
            $result = $ai->chat(
                implode("\n\n", $systemParts),
                [['role' => 'user', 'content' => $userPrompt]],
                $model, $webapp->id, 0.8
            );
            $reply = trim($result['content'] ?? '');
        } catch (\Throwable $e) {
            error_log("CommunityAI replyToComment: " . $e->getMessage());
            Response::error('KI nicht verfügbar.', 503);
            return;
        }

        if (empty($reply)) {
            Response::error('KI konnte keine Antwort generieren.', 500);
            return;
        }

        // Kommentar als verschachtelte Antwort speichern (als Coach)
        $newId = $this->db->insert(
            "INSERT INTO comments (post_id, user_id, parent_id, content, created_at) VALUES (?, ?, ?, ?, NOW())",
            [$comment->post_id, $adminId, $commentId, $reply]
        );
        $this->db->execute(
            "UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?",
            [$comment->post_id]
        );

        // Credits abziehen
        try {
            $credits->deductWebapp($webapp->id, 'community_ai_comment', "KI-Antwort Kommentar #{$commentId}");
        } catch (\Throwable $e) {
            error_log("CommunityAI credit deduct reply: " . $e->getMessage());
        }

        Response::success([
            'reply'        => $reply,
            'comment_id'   => $newId,
            'parent_id'    => $commentId,
            'post_id'      => $comment->post_id,
            'credits_used' => $cost,
        ], 'KI-Antwort erstellt.');
    }

    /** POST /api/v1/admin/community-ai/comment/{postId} */
    public function generateComment(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $postId = (int)($params['postId'] ?? 0);

        $post = $this->db->queryOne("SELECT p.*, u.name as author_name FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.webapp_id = ?", [$postId, $webapp->id]);
        if (!$post) Response::error('Post nicht gefunden.', 404);

        $credits = new CreditService();
        $cost = $credits->getCost('community_ai_comment') ?: 1;
        if (!$credits->webappHasCredits($webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benötigt: $cost.", 402);
        }

        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$webapp->id]);
        $comment = $this->buildAiComment($post, $webapp->id, $cfg);
        if (!$comment) Response::error('KI konnte keinen Kommentar generieren.', 500);

        $adminUser = $this->db->queryOne("SELECT id FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [$webapp->id]);
        $commenterId = $adminUser->id ?? $user->sub;

        $this->db->insert("INSERT INTO comments (post_id, user_id, content, created_at) VALUES (?, ?, ?, NOW())", [$postId, $commenterId, $comment]);
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, ai_commented = 1 WHERE id = ?", [$postId]);
        $credits->deductWebapp($webapp->id, 'community_ai_comment', "KI-Kommentar Post #{$postId}");

        Response::success(['comment' => $comment, 'post_id' => $postId], 'KI-Kommentar erstellt.');
    }

    /** POST /api/v1/admin/community-ai/suggest-comment/{postId} */
    public function suggestComment(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $postId = (int)($params['postId'] ?? 0);

        $post = $this->db->queryOne("SELECT p.*, u.name as author_name FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.webapp_id = ?", [$postId, $webapp->id]);
        if (!$post) Response::error('Post nicht gefunden.', 404);

        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$webapp->id]);
        $comment = $this->buildAiComment($post, $webapp->id, $cfg);
        Response::success(['suggestion' => $comment]);
    }

    private function buildAiComment(object $post, int $webappId, ?object $cfg): ?string
    {
        $ai = new AiService();
        $model = $ai->resolveModel($webappId, 'coaching');
        $admin = $this->db->queryOne("SELECT u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$webappId]);
        $adminName = $admin->first_name ?: $admin->name ?: 'Coach';

        $systemParts = [];
        $systemParts[] = "Du bist {$adminName}, Coach und Betreiber dieser Community.";
        $systemParts[] = "Du antwortest auf einen Community-Post eines Mitglieds.";
        if ($cfg && !empty($cfg->comment_prompt)) $systemParts[] = "DEIN STIL UND ANWEISUNGEN:\n" . $cfg->comment_prompt;
        if ($cfg && !empty($cfg->comment_style)) $systemParts[] = "TONALITAET: " . $cfg->comment_style;

        if (!$cfg || $cfg->use_rag) {
            try { $rag = new RagService(); $chunks = $rag->retrieve($webappId, $post->content);
                if (!empty($chunks)) $systemParts[] = "RELEVANTES WISSEN:\n" . $rag->buildContextBlock($chunks);
            } catch (\Throwable $e) { error_log("CommunityAI RAG: " . $e->getMessage()); }
        }
        if (!$cfg || $cfg->recommend_products) {
            $products = $this->db->query("SELECT name, description, price_display FROM product_catalog WHERE webapp_id = ? AND active = 1 ORDER BY sort_order ASC LIMIT 5", [$webappId]);
            if (!empty($products)) { $pList = array_map(fn($p) => "- {$p->name}: {$p->description} ({$p->price_display})", $products);
                $systemParts[] = "DEINE PRODUKTE (nur wenn thematisch passend):\n" . implode("\n", $pList); }
        }
        $systemParts[] = "REGELN:\n- Warmherzig, persoenlich, kurz (2-4 Saetze).\n- Beziehe dich konkret auf den Post.\n- Stelle eine Folgefrage oder gib einen Tipp.\n- Kein Marketing-Sprech. Duzen.\n- NUR Kommentar-Text.";

        try { $result = $ai->chat(implode("\n\n", $systemParts), [['role' => 'user', 'content' => "Post von {$post->author_name}:\n\n{$post->content}"]], $model, $webappId, 0.8);
            return trim($result['content'] ?? '');
        } catch (\Throwable $e) { error_log("CommunityAI Error: " . $e->getMessage()); return null; }
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(object $user): object { $w = Database::getInstance()->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine WebApp.', 404); exit; } return $w; }
}