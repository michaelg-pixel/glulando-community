<?php
/**
 * glulando.de — Space Auto-Reply Service v1.4
 * v1.4: FIX — Feed-Posts (space_id=NULL) nicht mehr skippen!
 *       executeReply nutzt community_ai_config als Fallback wenn kein Space
 * v1.3: Referral-Kontext im KI-Prompt
 * v1.2: handleNewPost() Queue-basiert
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceAutoReplyService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function handleNewPost(int $postId, int $webappId, int $authorId): bool
    {
        try {
            $post = $this->db->queryOne("SELECT id, space_id, content FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $webappId]);
            if (!$post || !$post->space_id || empty($post->content)) return false;

            $author = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$authorId]);
            if (in_array($author->role ?? '', ['admin', 'superadmin'])) return false;

            $config = SpaceAiConfigService::getConfig($webappId, $postId);
            if (!$config->enabled || $config->auto_reply_mode === 'off') return false;

            $mode = $config->auto_reply_mode;
            $reason = $this->checkTrigger($mode, $post->content);
            if (!$reason) return false;

            $delayMin = max(1, (int)($config->auto_reply_delay_minutes ?? 2));

            $this->db->insert(
                "INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, source_type, status, process_after, created_at) VALUES (?, 0, ?, ?, ?, 'post', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())",
                [$webappId, $postId, $authorId, $reason, $delayMin]
            );
            return true;
        } catch (\Throwable $e) {
            error_log("SpaceAutoReply::handleNewPost Error: " . $e->getMessage());
            return false;
        }
    }

    public function processQueue(int $limit = 5): int
    {
        $pending = $this->db->query(
            "SELECT * FROM comment_auto_reply_queue WHERE status = 'pending' AND (process_after IS NULL OR process_after <= NOW()) ORDER BY created_at ASC LIMIT ?",
            [$limit]
        );

        $processed = 0;
        foreach ($pending as $item) {
            $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'processing' WHERE id = ?", [$item->id]);

            try {
                $result = $this->executeReply($item);
                $status = $result ? 'done' : 'skipped';
            } catch (\Throwable $e) {
                error_log("SpaceAutoReply queue error #{$item->id}: " . $e->getMessage());
                $status = 'failed';
            }

            $this->db->execute("UPDATE comment_auto_reply_queue SET status = ?, processed_at = NOW() WHERE id = ?", [$status, $item->id]);
            if ($status === 'done') $processed++;
        }
        return $processed;
    }

    private function executeReply(object $item): bool
    {
        $post = $this->db->queryOne("SELECT id, space_id, content FROM posts WHERE id = ? AND webapp_id = ?", [$item->post_id, $item->webapp_id]);
        if (!$post) return false;

        /* v1.4: Feed-Posts (space_id=NULL) erlauben — community_ai_config als Fallback */

        $content = $post->content;
        if ($item->source_type === 'comment' && $item->comment_id) {
            $comment = $this->db->queryOne("SELECT content FROM comments WHERE id = ?", [$item->comment_id]);
            $content = $comment->content ?? $post->content;
        }
        if (empty($content)) return false;

        $adminUser = $this->getAdminUser($item->webapp_id);
        if (!$adminUser) return false;

        if ($post->space_id) {
            /* Space-Post: Space-Config nutzen */
            $config = SpaceAiConfigService::getConfig($item->webapp_id, $item->post_id);
            $space = $this->db->queryOne("SELECT name, description FROM community_spaces WHERE id = ?", [$post->space_id]);
        } else {
            /* v1.4: Feed-Post: community_ai_config nutzen */
            $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$item->webapp_id]);
            if (!$cfg || !$cfg->enabled) return false;
            $config = (object)[
                'enabled' => (bool)$cfg->enabled,
                'auto_reply_mode' => $cfg->auto_reply_mode ?? 'all',
                'comment_style' => $cfg->comment_style ?? 'freundlich, hilfsbereit',
                'comment_prompt' => $cfg->comment_prompt ?? '',
                'use_rag' => (bool)($cfg->use_rag ?? true),
                'rag_collection' => null,
                'ai_persona_name' => null,
                'recommend_products' => (bool)($cfg->recommend_products ?? true),
            ];
            $space = null;
        }

        $reply = $this->generateReply($content, $config, $space, $item->webapp_id, $item->user_id);
        if (!$reply) return false;

        if ($item->source_type === 'comment' && $item->comment_id) {
            /* Antwort als Reply auf den Kommentar */
            $this->db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, ?, 1, NOW())",
                [$item->post_id, $adminUser->id, $item->comment_id, $reply]
            );
        } else {
            $this->db->insert(
                "INSERT INTO comments (post_id, user_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, 1, NOW())",
                [$item->post_id, $adminUser->id, $reply]
            );
        }
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$item->post_id]);

        error_log("SpaceAutoReply: Post {$item->post_id} beantwortet (Queue #{$item->id})");
        return true;
    }

    private function checkTrigger(string $mode, string $content): ?string
    {
        if ($mode === 'questions') {
            if (str_contains($content, '?') || preg_match('/@(coach|ki|agent|bot)\b/i', $content)
                || preg_match('/\b(wie|was|wer|warum|wann|wo|kann|soll|hat|ist|gibt)\b/i', $content)) {
                return 'question';
            }
        } elseif ($mode === 'tagged') {
            if (preg_match('/@(coach|ki|agent|bot)\b/i', $content)) return 'tagged';
        } elseif ($mode === 'all') {
            return 'all';
        }
        return null;
    }

    private function generateReply(string $content, object $config, ?object $space, int $webappId, int $authorId = 0): ?string
    {
        $spaceName = $space->name ?? 'Community';
        $spaceDesc = $space->description ?? '';
        $personaName = $config->ai_persona_name ?? null;

        /* v1.4: Admin-Name als Fallback wenn kein Persona-Name */
        if (!$personaName) {
            $admin = $this->db->queryOne("SELECT first_name, name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$webappId]);
            $personaName = $admin->first_name ?: $admin->name ?: 'Coach';
        }

        $style = $config->comment_style ?? 'freundlich, hilfsbereit, motivierend';
        $customPrompt = $config->comment_prompt ?? '';

        $modeInstruction = match ($config->auto_reply_mode) {
            'questions' => 'Antworte NUR wenn eine echte Frage vorliegt. Bei reinen Aussagen antworte mit: [NO_REPLY]',
            'all'       => 'Antworte auf jeden Beitrag.',
            'tagged'    => 'Antworte NUR wenn @ki oder @bot enthalten ist. Sonst: [NO_REPLY]',
            default     => '[NO_REPLY]',
        };

        $sys = "Du bist '{$personaName}', der Coach dieser Community '{$spaceName}'.";
        if ($spaceDesc) $sys .= " Beschreibung: {$spaceDesc}";
        $sys .= "\n\nDein Stil: {$style}";
        if ($customPrompt) $sys .= "\n\nAdmin-Anweisung: {$customPrompt}";
        $sys .= "\n\nREGEL: {$modeInstruction}";
        $sys .= "\n\nHalte deine Antwort kurz (max 3-4 Saetze). Du-Form, Deutsch.";

        $sys .= $this->buildReferralHint($webappId, $authorId);

        if ($config->use_rag ?? false) {
            try {
                $rag = new RagService();
                $collection = $config->rag_collection ?? null;
                $chunks = $collection
                    ? $rag->retrieve($webappId, $content, $collection)
                    : $rag->retrieve($webappId, $content);
                if (!empty($chunks)) {
                    $sys .= "\n\n---\nRelevantes Wissen:\n" . $rag->buildContextBlock($chunks);
                }
            } catch (\Throwable $e) {
                error_log("SpaceAutoReply RAG: " . $e->getMessage());
            }
        }

        $model = $this->ai->resolveModel($webappId, 'coaching');
        $result = $this->ai->chat($sys, [['role' => 'user', 'content' => $content]], $model, $webappId, 0.7, 512);
        $reply = trim($result['content'] ?? '');
        return (empty($reply) || str_contains($reply, '[NO_REPLY]')) ? null : $reply;
    }

    private function buildReferralHint(int $webappId, int $authorId): string
    {
        if (!$authorId) return '';
        $rs = $this->db->query("SELECT reward_credits, reward_xp FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]);
        if (empty($rs)) return '';
        $isAffiliate = $this->db->query("SELECT 1 FROM affiliates WHERE user_id = ? AND webapp_id = ? AND status = 'active'", [$authorId, $webappId]);
        $credits = (int)$rs[0]->reward_credits;
        $xp = (int)$rs[0]->reward_xp;
        if (!empty($isAffiliate)) {
            return "\n\nEMPFEHLUNGSPROGRAMM: Dieser Member nimmt bereits teil. "
                . "Wenn er Erfolge teilt, erwaehne kurz den Empfehlungslink. Nur wenn es passt.";
        }
        return "\n\nEMPFEHLUNGSPROGRAMM: Es gibt ein Empfehlungsprogramm ({$credits} Credits + {$xp} XP). "
            . "Dieser Member nimmt noch NICHT teil. Bei sehr positiven Posts dezent erwaehnen. "
            . "Bei Fragen/Problemen: NICHT erwaehnen.";
    }

    private function getAdminUser(int $webappId): ?object
    {
        return $this->db->queryOne(
            "SELECT u.id, u.name, u.avatar_url FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$webappId]
        );
    }
}
