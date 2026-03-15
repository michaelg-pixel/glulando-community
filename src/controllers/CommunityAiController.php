<?php
/**
 * glulando.de — Community AI Controller v1.0
 * KI-Agent kommentiert Posts im Stil des Admins
 * - RAG-gestuetzt (Wissensdatenbank)
 * - Produktempfehlungen
 * - Admin-Stil/Prompt konfigurierbar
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

    /** POST /api/v1/admin/community-ai/comment/{postId} — Manuell KI-Kommentar generieren */
    public function generateComment(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $postId = (int)($params['postId'] ?? 0);

        $post = $this->db->queryOne("SELECT p.*, u.name as author_name FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.webapp_id = ?", [$postId, $webapp->id]);
        if (!$post) Response::error('Post nicht gefunden.', 404);

        $credits = new CreditService();
        $cost = $credits->getCost('community_ai_comment') ?: 1;
        if (!$credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benoetigt: $cost.", 402);
        }

        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$webapp->id]);
        $comment = $this->buildAiComment($post, $webapp->id, $cfg);

        if (!$comment) Response::error('KI konnte keinen Kommentar generieren.', 500);

        // Admin-User als Kommentator
        $adminUser = $this->db->queryOne("SELECT id FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [$webapp->id]);
        $commenterId = $adminUser->id ?? $user->sub;

        $this->db->insert("INSERT INTO comments (post_id, user_id, content, created_at) VALUES (?, ?, ?, NOW())", [$postId, $commenterId, $comment]);
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, ai_commented = 1 WHERE id = ?", [$postId]);
        $credits->deduct($user->sub, $webapp->id, 'community_ai_comment', "KI-Kommentar Post #{$postId}");

        Response::success(['comment' => $comment, 'post_id' => $postId], 'KI-Kommentar erstellt.');
    }

    /** POST /api/v1/admin/community-ai/suggest-comment/{postId} — Nur Vorschlag, nicht posten */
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

        // Admin-Info laden
        $admin = $this->db->queryOne("SELECT u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$webappId]);
        $adminName = $admin->first_name ?: $admin->name ?: 'Coach';

        $systemParts = [];
        $systemParts[] = "Du bist {$adminName}, Coach und Betreiber dieser Community.";
        $systemParts[] = "Du antwortest auf einen Community-Post eines Mitglieds.";

        if ($cfg && !empty($cfg->comment_prompt)) {
            $systemParts[] = "DEIN STIL UND ANWEISUNGEN:\n" . $cfg->comment_prompt;
        }
        if ($cfg && !empty($cfg->comment_style)) {
            $systemParts[] = "TONALITAET: " . $cfg->comment_style;
        }

        // RAG-Kontext
        if (!$cfg || $cfg->use_rag) {
            try {
                $rag = new RagService();
                $chunks = $rag->retrieve($webappId, $post->content);
                if (!empty($chunks)) {
                    $systemParts[] = "RELEVANTES WISSEN AUS DEINER WISSENSDATENBANK:\n" . $rag->buildContextBlock($chunks);
                }
            } catch (\Throwable $e) { error_log("CommunityAI RAG: " . $e->getMessage()); }
        }

        // Produktempfehlungen
        if (!$cfg || $cfg->recommend_products) {
            $products = $this->db->query(
                "SELECT name, description, price_display, cta_text FROM product_catalog WHERE webapp_id = ? AND active = 1 ORDER BY sort_order ASC LIMIT 5",
                [$webappId]
            );
            if (!empty($products)) {
                $pList = array_map(fn($p) => "- {$p->name}: {$p->description} ({$p->price_display})", $products);
                $systemParts[] = "DEINE PRODUKTE (empfehle nur wenn thematisch passend, nie aufdringlich):\n" . implode("\n", $pList);
            }
        }

        $systemParts[] = "REGELN:\n- Antworte warmherzig, persoenlich und kurz (2-4 Saetze).\n- Beziehe dich konkret auf den Post-Inhalt.\n- Stelle eine Folgefrage oder gib einen Tipp.\n- Empfehle Produkte nur wenn es 100% passt.\n- Nutze du/dein. Kein Marketing-Sprech.\n- Antworte NUR mit dem Kommentar-Text, keine Meta-Infos.";

        $systemPrompt = implode("\n\n", $systemParts);
        $userMsg = "Post von {$post->author_name}:\n\n{$post->content}";

        try {
            $result = $ai->chat($systemPrompt, [['role' => 'user', 'content' => $userMsg]], $model, $webappId, 0.8);
            return trim($result['content'] ?? '');
        } catch (\Throwable $e) {
            error_log("CommunityAI Error: " . $e->getMessage());
            return null;
        }
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(object $user): object { $w = Database::getInstance()->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine WebApp.', 404); exit; } return $w; }
}
