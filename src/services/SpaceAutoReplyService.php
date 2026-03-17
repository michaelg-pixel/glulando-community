<?php
/**
 * glulando.de — Space Auto-Reply Service v1.0
 * 
 * Wird nach Post-Erstellung aufgerufen.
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
     * Haupteinstieg: Nach Post-Erstellung aufrufen.
     * Gibt true zurueck wenn Auto-Reply erstellt wurde.
     */
    public function handleNewPost(int $postId, int $webappId, int $authorId): bool
    {
        try {
            $post = $this->db->queryOne(
                "SELECT id, space_id, content, user_id FROM posts WHERE id = ? AND webapp_id = ?",
                [$postId, $webappId]
            );
            if (!$post || !$post->space_id || empty($post->content)) return false;

            // Nicht auf eigene Admin-Posts antworten
            $author = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$authorId]);
            if (in_array($author->role ?? '', ['admin', 'superadmin'])) return false;

            // Config laden
            $config = SpaceAiConfigService::getConfig($webappId, $postId);
            if (!$config->enabled) return false;
            if ($config->auto_reply_mode === 'off') return false;

            // Tageslimit pruefen
            $maxPerDay = $config->max_comments_per_day ?? 10;
            $todayCount = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM comments WHERE post_id IN (SELECT id FROM posts WHERE space_id = ? AND webapp_id = ?) AND is_ai_reply = 1 AND created_at >= CURDATE()",
                [$post->space_id, $webappId]
            );
            if (($todayCount->cnt ?? 0) >= $maxPerDay) return false;

            // Admin-User fuer diesen Tenant finden
            $adminUser = $this->getAdminUser($webappId);
            if (!$adminUser) return false;

            // Space-Info fuer Kontext
            $space = $this->db->queryOne(
                "SELECT name, description FROM community_spaces WHERE id = ?",
                [$post->space_id]
            );

            // KI aufrufen — entscheidet selbst ob Antwort noetig
            $reply = $this->generateReply($post->content, $config, $space, $webappId);
            if (!$reply) return false;

            // Kommentar einfuegen
            $this->db->insert(
                "INSERT INTO comments (post_id, user_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, 1, NOW())",
                [$postId, $adminUser->id, $reply]
            );
            $this->db->execute(
                "UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?",
                [$postId]
            );

            error_log("SpaceAutoReply: Post {$postId} beantwortet (Space {$post->space_id})");
            return true;

        } catch (\Throwable $e) {
            error_log("SpaceAutoReplyService Error: " . $e->getMessage());
            return false;
        }
    }

    private function generateReply(string $postContent, object $config, ?object $space, int $webappId): ?string
    {
        $spaceName = $space->name ?? 'Community Space';
        $spaceDesc = $space->description ?? '';
        $personaName = $config->ai_persona_name ?? 'KI-Coach';
        $style = $config->comment_style ?? 'freundlich, hilfsbereit, motivierend';
        $customPrompt = $config->comment_prompt ?? '';

        $modeInstruction = match ($config->auto_reply_mode) {
            'questions' => 'Antworte NUR wenn der Beitrag eine echte Frage enthaelt (erkennbar an Fragezeichen, Fragewort wie wer/was/wie/warum/wann/wo/kann/soll/hat, oder Bitte um Hilfe). Bei reinen Kommentaren, Aussagen oder Meinungen antworte mit exakt: [NO_REPLY]',
            'all'       => 'Antworte auf jeden Beitrag — egal ob Frage oder Kommentar.',
            'tagged'    => 'Antworte NUR wenn der Beitrag @ki oder @bot enthaelt. Sonst antworte mit exakt: [NO_REPLY]',
            default     => 'Antworte mit exakt: [NO_REPLY]',
        };

        $systemPrompt = "Du bist '{$personaName}', der KI-Assistent im Space '{$spaceName}'.";
        if ($spaceDesc) $systemPrompt .= " Beschreibung des Spaces: {$spaceDesc}";
        $systemPrompt .= "\n\nDein Stil: {$style}";
        if ($customPrompt) $systemPrompt .= "\n\nZusaetzliche Anweisung vom Admin: {$customPrompt}";
        $systemPrompt .= "\n\nREGEL: {$modeInstruction}";
        $systemPrompt .= "\n\nWichtig: Halte deine Antwort kurz (max 3-4 Saetze). Sei hilfreich aber nicht aufdringlich. Schreib in Du-Form auf Deutsch.";

        // RAG-Kontext einbinden
        if ($config->use_rag) {
            try {
                $rag = new RagService();
                $collection = $config->rag_collection ?? null;
                $chunks = $rag->retrieve($webappId, $postContent, $collection);
                if (!empty($chunks)) {
                    $systemPrompt .= "\n\n---\nRelevantes Wissen:\n" . $rag->buildContextBlock($chunks);
                }
            } catch (\Throwable $e) {
                error_log("SpaceAutoReply RAG Error: " . $e->getMessage());
            }
        }

        $messages = [['role' => 'user', 'content' => $postContent]];
        $result = $this->ai->chat($systemPrompt, $messages, '', $webappId, 0.7, 512);

        $reply = trim($result['content'] ?? '');
        if (empty($reply) || str_contains($reply, '[NO_REPLY]')) return null;

        return $reply;
    }

    private function getAdminUser(int $webappId): ?object
    {
        return $this->db->queryOne(
            "SELECT u.id, u.name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$webappId]
        );
    }
}
