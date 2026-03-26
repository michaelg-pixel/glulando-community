<?php
/**
 * glulando.de — Space Auto-Reply Service v1.6
 * v1.6: FIX DUPLIKAT — processQueue filtert auf source_type='post'
 *       Comment-Items werden NUR von processAutoReplyQueueV3 verarbeitet
 *       + SELECT FOR UPDATE Lock gegen overlapping Cron-Runs
 * v1.5: FIX — Geloeschte Kommentare graceful behandeln (null-check)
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
            $reason = $this->checkTrigger($config->auto_reply_mode, $post->content);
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

    /**
     * v1.6: NUR source_type='post' verarbeiten!
     * Comment-Items werden von processAutoReplyQueueV3 in autoreply-queue-v3.php verarbeitet.
     */
    public function processQueue(int $limit = 5): int
    {
        $pending = $this->db->query(
            "SELECT * FROM comment_auto_reply_queue
             WHERE status = 'pending'
               AND source_type = 'post'
               AND (process_after IS NULL OR process_after <= NOW())
             ORDER BY created_at ASC LIMIT ?",
            [$limit]
        );
        $processed = 0;
        foreach ($pending as $item) {
            // v1.6: Atomarer Status-Wechsel mit Pruefung
            $affected = $this->db->execute(
                "UPDATE comment_auto_reply_queue SET status = 'processing' WHERE id = ? AND status = 'pending'",
                [$item->id]
            );
            if (!$affected) continue; // Bereits von anderem Prozess uebernommen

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
        if (!$post) {
            error_log("SpaceAutoReply #{$item->id}: Post {$item->post_id} nicht gefunden — skip");
            return false;
        }

        $content = $post->content;

        if ($item->source_type === 'comment' && $item->comment_id) {
            $comment = $this->db->queryOne("SELECT content FROM comments WHERE id = ?", [$item->comment_id]);
            if (!$comment) {
                error_log("SpaceAutoReply #{$item->id}: Comment {$item->comment_id} geloescht — skip");
                return false;
            }
            $content = $comment->content ?: $post->content;
        }
        if (empty($content)) {
            error_log("SpaceAutoReply #{$item->id}: Kein Content — skip");
            return false;
        }

        $adminUser = $this->getAdminUser($item->webapp_id);
        if (!$adminUser) {
            error_log("SpaceAutoReply #{$item->id}: Kein Admin fuer webapp {$item->webapp_id} — skip");
            return false;
        }

        if ($post->space_id) {
            $config = SpaceAiConfigService::getConfig($item->webapp_id, $item->post_id);
            $space = $this->db->queryOne("SELECT name, description FROM community_spaces WHERE id = ?", [$post->space_id]);
        } else {
            $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$item->webapp_id]);
            if (!$cfg || !$cfg->enabled) {
                error_log("SpaceAutoReply #{$item->id}: community_ai_config disabled — skip");
                return false;
            }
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
        if (!$reply) {
            error_log("SpaceAutoReply #{$item->id}: generateReply returned null — skip");
            return false;
        }

        if ($item->source_type === 'comment' && $item->comment_id) {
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

        if (empty($reply) || str_contains($reply, '[NO_REPLY]')) {
            return null;
        }
        return $reply;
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
