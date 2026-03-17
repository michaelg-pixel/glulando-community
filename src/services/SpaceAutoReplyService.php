<?php
/**
 * glulando.de — Space Auto-Reply Service v1.1
 * v1.1: + handleNewComment() fuer synchrone KI-Antwort auf Kommentare
 * 
 * Prueft ob Space auto_reply_mode aktiv ist.
 * KI entscheidet ob Frage oder Kommentar.
 * Bei Frage: Kommentar als Admin-Bot.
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
     * Nach Post-Erstellung aufrufen. Gibt true zurueck wenn Reply erstellt.
     */
    public function handleNewPost(int $postId, int $webappId, int $authorId): bool
    {
        $result = $this->processAutoReply($postId, $webappId, $authorId, null);
        return $result !== null;
    }

    /**
     * Nach Kommentar-Erstellung aufrufen.
     * Gibt das AI-Kommentar-Array zurueck (oder null wenn kein Reply).
     */
    public function handleNewComment(int $postId, int $webappId, int $authorId, string $commentContent): ?array
    {
        return $this->processAutoReply($postId, $webappId, $authorId, $commentContent);
    }

    /**
     * Zentrale Logik fuer Post- und Kommentar-Auto-Reply.
     * $commentContent = null bedeutet: Post-Content verwenden.
     * Gibt Kommentar-Array zurueck oder null.
     */
    private function processAutoReply(int $postId, int $webappId, int $authorId, ?string $commentContent): ?array
    {
        try {
            $post = $this->db->queryOne(
                "SELECT id, space_id, content FROM posts WHERE id = ? AND webapp_id = ?",
                [$postId, $webappId]
            );
            if (!$post || !$post->space_id) return null;

            $content = $commentContent ?? $post->content;
            if (empty($content)) return null;

            // Nicht auf Admin-Posts/Kommentare antworten
            $author = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$authorId]);
            if (in_array($author->role ?? '', ['admin', 'superadmin'])) return null;

            // Config laden (Space-Config mit Webapp-Fallback)
            $config = SpaceAiConfigService::getConfig($webappId, $postId);
            if (!$config->enabled || $config->auto_reply_mode === 'off') return null;

            // Tageslimit
            $maxPerDay = $config->max_comments_per_day ?? 10;
            $todayCount = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM comments WHERE post_id IN (SELECT id FROM posts WHERE space_id = ? AND webapp_id = ?) AND is_ai_reply = 1 AND created_at >= CURDATE()",
                [$post->space_id, $webappId]
            );
            if (($todayCount->cnt ?? 0) >= $maxPerDay) return null;

            $adminUser = $this->getAdminUser($webappId);
            if (!$adminUser) return null;

            $space = $this->db->queryOne(
                "SELECT name, description FROM community_spaces WHERE id = ?",
                [$post->space_id]
            );

            $reply = $this->generateReply($content, $config, $space, $webappId);
            if (!$reply) return null;

            $replyId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, 1, NOW())",
                [$postId, $adminUser->id, $reply]
            );
            $this->db->execute(
                "UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?",
                [$postId]
            );

            error_log("SpaceAutoReply: Post {$postId} beantwortet (Space {$post->space_id})");

            return [
                'id' => $replyId,
                'parent_id' => null,
                'content' => $reply,
                'is_mine' => false,
                'is_ai_reply' => true,
                'author' => [
                    'id' => $adminUser->id,
                    'name' => $adminUser->name,
                    'avatar' => $adminUser->avatar_url ?? null,
                    'role' => 'admin',
                ],
                'created_at' => date('Y-m-d H:i:s'),
            ];
        } catch (\Throwable $e) {
            error_log("SpaceAutoReplyService Error: " . $e->getMessage());
            return null;
        }
    }

    private function generateReply(string $content, object $config, ?object $space, int $webappId): ?string
    {
        $spaceName = $space->name ?? 'Community Space';
        $spaceDesc = $space->description ?? '';
        $personaName = $config->ai_persona_name ?? 'KI-Coach';
        $style = $config->comment_style ?? 'freundlich, hilfsbereit, motivierend';
        $customPrompt = $config->comment_prompt ?? '';

        $modeInstruction = match ($config->auto_reply_mode) {
            'questions' => 'Antworte NUR wenn der Beitrag eine echte Frage enthaelt (erkennbar an Fragezeichen, Fragewort wie wer/was/wie/warum/wann/wo/kann/soll/hat, oder Bitte um Hilfe). Bei reinen Kommentaren, Aussagen oder Meinungen antworte mit exakt: [NO_REPLY]',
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

    private function getAdminUser(int $webappId): ?object
    {
        return $this->db->queryOne(
            "SELECT u.id, u.name, u.avatar_url FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$webappId]
        );
    }
}
