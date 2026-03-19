<?php
/**
 * glulando.de — Space Auto-Reply Service v1.3
 * v1.3: Referral-Kontext im KI-Prompt fuer proaktive Empfehlungen
 * v1.2: handleNewPost() jetzt auch Queue-basiert mit Verzoegerung
 * v1.1: handleNewComment() fuer synchrone KI-Antwort
 * 
 * processQueue() wird vom Cronjob aufgerufen.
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

    /**
     * Nach Post-Erstellung: In Queue mit Verzoegerung einfuegen.
     */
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

    /**
     * Cronjob: Faellige Queue-Eintraege verarbeiten.
     */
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
        if (!$post || !$post->space_id) return false;

        $content = $post->content;
        if ($item->source_type === 'comment' && $item->comment_id) {
            $comment = $this->db->queryOne("SELECT content FROM comments WHERE id = ?", [$item->comment_id]);
            $content = $comment->content ?? $post->content;
        }
        if (empty($content)) return false;

        $config = SpaceAiConfigService::getConfig($item->webapp_id, $item->post_id);
        $space = $this->db->queryOne("SELECT name, description FROM community_spaces WHERE id = ?", [$post->space_id]);
        $adminUser = $this->getAdminUser($item->webapp_id);
        if (!$adminUser) return false;

        $reply = $this->generateReply($content, $config, $space, $item->webapp_id, $item->user_id);
        if (!$reply) return false;

        $this->db->insert(
            "INSERT INTO comments (post_id, user_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, 1, NOW())",
            [$item->post_id, $adminUser->id, $reply]
        );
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
        $spaceName = $space->name ?? 'Community Space';
        $spaceDesc = $space->description ?? '';
        $personaName = $config->ai_persona_name ?? 'KI-Coach';
        $style = $config->comment_style ?? 'freundlich, hilfsbereit, motivierend';
        $customPrompt = $config->comment_prompt ?? '';

        $modeInstruction = match ($config->auto_reply_mode) {
            'questions' => 'Antworte NUR wenn eine echte Frage vorliegt. Bei reinen Aussagen antworte mit: [NO_REPLY]',
            'all'       => 'Antworte auf jeden Beitrag.',
            'tagged'    => 'Antworte NUR wenn @ki oder @bot enthalten ist. Sonst: [NO_REPLY]',
            default     => '[NO_REPLY]',
        };

        $sys = "Du bist '{$personaName}', der KI-Assistent im Space '{$spaceName}'.";
        if ($spaceDesc) $sys .= " Space-Beschreibung: {$spaceDesc}";
        $sys .= "\n\nDein Stil: {$style}";
        if ($customPrompt) $sys .= "\n\nAdmin-Anweisung: {$customPrompt}";
        $sys .= "\n\nREGEL: {$modeInstruction}";
        $sys .= "\n\nHalte deine Antwort kurz (max 3-4 Saetze). Du-Form, Deutsch.";

        // Referral-Kontext: KI kann bei positiven Posts dezent empfehlen
        $sys .= $this->buildReferralHint($webappId, $authorId);

        if ($config->use_rag) {
            try {
                $rag = new RagService();
                $chunks = $rag->retrieve($webappId, $content, $config->rag_collection ?? null);
                if (!empty($chunks)) {
                    $sys .= "\n\n---\nRelevantes Wissen:\n" . $rag->buildContextBlock($chunks);
                }
            } catch (\Throwable $e) {
                error_log("SpaceAutoReply RAG: " . $e->getMessage());
            }
        }

        $result = $this->ai->chat($sys, [['role' => 'user', 'content' => $content]], '', $webappId, 0.7, 512);
        $reply = trim($result['content'] ?? '');
        return (empty($reply) || str_contains($reply, '[NO_REPLY]')) ? null : $reply;
    }

    /**
     * Referral-Hinweis fuer den Space-KI-Prompt.
     * Nur wenn Programm aktiv + Member noch kein Affiliate.
     * KI entscheidet selbst ob der Post ein guter Moment ist.
     */
    private function buildReferralHint(int $webappId, int $authorId): string
    {
        if (!$authorId) return '';

        $rs = $this->db->query(
            "SELECT reward_credits, reward_xp FROM referral_settings WHERE webapp_id = ? AND enabled = 1",
            [$webappId]
        );
        if (empty($rs)) return '';

        $isAffiliate = $this->db->query(
            "SELECT 1 FROM affiliates WHERE user_id = ? AND webapp_id = ? AND status = 'active'",
            [$authorId, $webappId]
        );

        $credits = (int)$rs[0]->reward_credits;
        $xp = (int)$rs[0]->reward_xp;

        if (!empty($isAffiliate)) {
            return "\n\nEMPFEHLUNGSPROGRAMM: Dieser Member nimmt bereits teil. "
                . "Wenn er Erfolge teilt oder die Plattform lobt, erwaehne kurz: "
                . "'Teile doch deinen Empfehlungslink mit anderen die das auch brauchen koennen!' "
                . "Aber NUR wenn es wirklich passt. Nicht bei normalen Fragen.";
        }

        return "\n\nEMPFEHLUNGSPROGRAMM: Es gibt ein aktives Empfehlungsprogramm ({$credits} Credits + {$xp} XP pro Empfehlung). "
            . "Dieser Member nimmt noch NICHT teil. "
            . "Wenn sein Post sehr positiv ist (Erfolg, Lob, Begeisterung, Dank), "
            . "erwaehne DEZENT am Ende: 'Uebrigens, unter Empfehlungen im Menue kannst du Credits verdienen, wenn du die Plattform weiterempfiehlst.' "
            . "Bei Fragen, Problemen oder neutralen Posts: NICHT erwaehnen. Max 1 Satz dazu.";
    }

    private function getAdminUser(int $webappId): ?object
    {
        return $this->db->queryOne(
            "SELECT u.id, u.name, u.avatar_url FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$webappId]
        );
    }
}
