<?php
/**
 * glulando.de — Space Auto-Reply Service v1.8
 * v1.8: CommentNotificationService — push + in-app for comment authors
 * v1.7: Better coach prompt — varied, shorter
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceAutoReplyService
{
    private Database $db;
    private AiService $ai;

    public function __construct() { $this->db = Database::getInstance(); $this->ai = new AiService(); }

    public function handleNewPost(int $postId, int $webappId, int $authorId): bool
    { try { $post = $this->db->queryOne("SELECT id, space_id, content FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $webappId]); if (!$post || !$post->space_id || empty($post->content)) return false; $author = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$authorId]); if (in_array($author->role ?? '', ['admin', 'superadmin'])) return false; $config = SpaceAiConfigService::getConfig($webappId, $postId); if (!$config->enabled || $config->auto_reply_mode === 'off') return false; $reason = $this->checkTrigger($config->auto_reply_mode, $post->content); if (!$reason) return false; $delayMin = max(1, (int)($config->auto_reply_delay_minutes ?? 2)); $this->db->insert("INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, source_type, status, process_after, created_at) VALUES (?, 0, ?, ?, ?, 'post', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())", [$webappId, $postId, $authorId, $reason, $delayMin]); return true; } catch (\Throwable $e) { error_log("SpaceAutoReply::handleNewPost: " . $e->getMessage()); return false; } }

    public function processQueue(int $limit = 5): int
    { $pending = $this->db->query("SELECT * FROM comment_auto_reply_queue WHERE status = 'pending' AND source_type = 'post' AND (process_after IS NULL OR process_after <= NOW()) ORDER BY created_at ASC LIMIT ?", [$limit]); $processed = 0; foreach ($pending as $item) { $affected = $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'processing' WHERE id = ? AND status = 'pending'", [$item->id]); if (!$affected) continue; try { $result = $this->executeReply($item); $status = $result ? 'done' : 'skipped'; } catch (\Throwable $e) { error_log("SpaceAutoReply queue #{$item->id}: " . $e->getMessage()); $status = 'failed'; } $this->db->execute("UPDATE comment_auto_reply_queue SET status = ?, processed_at = NOW() WHERE id = ?", [$status, $item->id]); if ($status === 'done') $processed++; } return $processed; }

    /**
     * v1.8: + CommentNotificationService after coach reply
     */
    private function executeReply(object $item): bool
    {
        $post = $this->db->queryOne("SELECT id, space_id, content FROM posts WHERE id = ? AND webapp_id = ?", [$item->post_id, $item->webapp_id]);
        if (!$post) return false;
        $content = $post->content;
        if ($item->source_type === 'comment' && $item->comment_id) {
            $comment = $this->db->queryOne("SELECT content FROM comments WHERE id = ?", [$item->comment_id]);
            if (!$comment) return false;
            $content = $comment->content ?: $post->content;
        }
        if (empty($content)) return false;
        $adminUser = $this->getAdminUser($item->webapp_id);
        if (!$adminUser) return false;

        if ($post->space_id) {
            $config = SpaceAiConfigService::getConfig($item->webapp_id, $item->post_id);
            $space = $this->db->queryOne("SELECT name, description FROM community_spaces WHERE id = ?", [$post->space_id]);
        } else {
            $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$item->webapp_id]);
            if (!$cfg || !$cfg->enabled) return false;
            $config = (object)['enabled' => (bool)$cfg->enabled, 'auto_reply_mode' => $cfg->auto_reply_mode ?? 'all', 'comment_style' => $cfg->comment_style ?? 'freundlich, hilfsbereit', 'comment_prompt' => $cfg->comment_prompt ?? '', 'use_rag' => (bool)($cfg->use_rag ?? true), 'rag_collection' => null, 'ai_persona_name' => null, 'recommend_products' => (bool)($cfg->recommend_products ?? true)];
            $space = null;
        }

        $reply = $this->generateReply($content, $config, $space, $item->webapp_id, $item->user_id);
        if (!$reply) return false;

        $commentId = 0;
        if ($item->source_type === 'comment' && $item->comment_id) {
            $commentId = $this->db->insert("INSERT INTO comments (post_id, user_id, parent_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, ?, 1, NOW())", [$item->post_id, $adminUser->id, $item->comment_id, $reply]);
        } else {
            $commentId = $this->db->insert("INSERT INTO comments (post_id, user_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, 1, NOW())", [$item->post_id, $adminUser->id, $reply]);
        }
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$item->post_id]);

        // v1.8: Notify post/comment author about coach reply
        if ($commentId) {
            $coachName = $adminUser->name ?? 'Coach';
            try { (new CommentNotificationService())->notify($item->post_id, $commentId, $coachName, (int)$adminUser->id); } catch (\Throwable $e) {}
        }
        return true;
    }

    private function checkTrigger(string $mode, string $content): ?string
    { if ($mode === 'questions') { if (str_contains($content, '?') || preg_match('/@(coach|ki|agent|bot)\b/i', $content) || preg_match('/\b(wie|was|wer|warum|wann|wo|kann|soll|hat|ist|gibt)\b/i', $content)) return 'question'; } elseif ($mode === 'tagged') { if (preg_match('/@(coach|ki|agent|bot)\b/i', $content)) return 'tagged'; } elseif ($mode === 'all') return 'all'; return null; }

    private function generateReply(string $content, object $config, ?object $space, int $webappId, int $authorId = 0): ?string
    {
        $spaceName = $space->name ?? 'Community'; $spaceDesc = $space->description ?? '';
        $personaName = $config->ai_persona_name ?? null;
        if (!$personaName) { $admin = $this->db->queryOne("SELECT first_name, name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$webappId]); $personaName = $admin->first_name ?: $admin->name ?: 'Coach'; }
        $style = $config->comment_style ?? 'freundlich, hilfsbereit, motivierend';
        $customPrompt = $config->comment_prompt ?? '';
        $modeInstruction = match ($config->auto_reply_mode) { 'questions' => 'Antworte NUR bei echten Fragen. Bei reinen Aussagen: [NO_REPLY]', 'all' => 'Antworte auf jeden Beitrag.', 'tagged' => 'Antworte NUR wenn @ki/@bot enthalten. Sonst: [NO_REPLY]', default => '[NO_REPLY]' };
        $sys = "Du bist '{$personaName}', Coach der Community '{$spaceName}'.";
        if ($spaceDesc) $sys .= " Thema: {$spaceDesc}";
        $sys .= "\nStil: {$style}";
        if ($customPrompt) $sys .= "\nAdmin-Vorgabe: {$customPrompt}";
        $sys .= "\n\nREGEL: {$modeInstruction}";
        $sys .= "\n\nWICHTIG — Antworte wie ein echter Coach:";
        $sys .= "\n- VARIIERE den Anfang. NICHT immer 'Hey [Name]!' oder 'Hey [Name]! \xF0\x9F\x98\x8A'";
        $sys .= "\n- Manchmal direkt inhaltlich einsteigen ohne Begruessung";
        $sys .= "\n- KURZ: Max 3 Saetze. Weniger ist besser.";
        $sys .= "\n- Du-Form, locker, wie in einer WhatsApp-Gruppe";
        $sys .= $this->buildReferralHint($webappId, $authorId);
        if ($config->use_rag ?? false) { try { $rag = new RagService(); $collection = $config->rag_collection ?? null; $chunks = $collection ? $rag->retrieve($webappId, $content, $collection) : $rag->retrieve($webappId, $content); if (!empty($chunks)) $sys .= "\n\n---\nRelevantes Wissen:\n" . $rag->buildContextBlock($chunks); } catch (\Throwable $e) {} }
        $model = $this->ai->resolveModel($webappId, 'coaching');
        $result = $this->ai->chat($sys, [['role' => 'user', 'content' => $content]], $model, $webappId, 0.8, 300);
        $reply = trim($result['content'] ?? '');
        return (empty($reply) || str_contains($reply, '[NO_REPLY]')) ? null : $reply;
    }

    private function buildReferralHint(int $webappId, int $authorId): string
    { if (!$authorId) return ''; $rs = $this->db->query("SELECT reward_credits, reward_xp FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]); if (empty($rs)) return ''; $isAffiliate = $this->db->query("SELECT 1 FROM affiliates WHERE user_id = ? AND webapp_id = ? AND status = 'active'", [$authorId, $webappId]); $credits = (int)$rs[0]->reward_credits; $xp = (int)$rs[0]->reward_xp; if (!empty($isAffiliate)) return "\n\nEMPFEHLUNGSPROGRAMM: Member nimmt teil. Bei Erfolgen Empfehlungslink erwaehnen."; return "\n\nEMPFEHLUNGSPROGRAMM: Programm vorhanden ({$credits} Credits + {$xp} XP). Bei positiven Posts dezent erwaehnen."; }

    private function getAdminUser(int $webappId): ?object
    { return $this->db->queryOne("SELECT u.id, u.name, u.avatar_url FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$webappId]); }
}
