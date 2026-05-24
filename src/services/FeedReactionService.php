<?php
/**
 * glulando.de — Feed Reaction Service v1.2
 * v1.2 (2026-05-24): FIX "KI antwortet auf KI". getUnreactedPosts() filterte
 *      nur p.user_id != adminId. KI-Coach-Posts via Tageskalender/Autopilot
 *      werden aber als user_id=1 (superadmin) erstellt, der FeedReaction-Admin
 *      ist user_id=18 → Filter griff nicht → Coach kommentierte eigene
 *      KI-Posts (Screenshot-Bug). Jetzt zusaetzlich
 *      AND p.is_ai_generated = 0 AND p.fake_member_id IS NULL →
 *      reagiert nur noch auf ECHTE Member-Posts. Gleiche Regel wie
 *      FakeMemberCronService v5.6. (Verifiziert: kein Post hat
 *      is_ai_generated=NULL, Filter sperrt echte Posts nicht aus.)
 * v1.1 (2026-05-11): FIX is_ai_reply=1 wird gesetzt → KI-Badge erscheint im
 *      Frontend + EU AI Act Art. 50 Transparenz erfüllt. Vorher fehlte das
 *      Flag, dadurch sahen KI-Kommentare aus wie echte Admin-Posts.
 *
 * Bubble reagiert im Feed als Coach-Persona.
 *
 * Regeln:
 *   - Max 5 Reaktionen pro Tag (konfigurierbar)
 *   - Nie auf eigene Admin-Posts reagieren
 *   - Nie auf KI-generierte Posts reagieren (Coach + Experten) → v1.2
 *   - Nie 2x auf den gleichen Post
 *   - Priorisierung: Neue Members > Meilensteine > Fragen > Normal
 *   - Ton: authentisch, kurz, im Coach-Stil
 *   - Nie Produktwerbung in Feed-Kommentaren
 *   - 1 Credit pro KI-generierter Reaktion
 *
 * Wird vom Cron (hourly) aufgerufen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FeedReactionService
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;

    private const MAX_PER_DAY = 5;
    private const MAX_COMMENT_LENGTH = 300;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
    }

    /**
     * Cron: Feed-Posts scannen und als Coach reagieren.
     */
    public function processWebapp(int $wid, string $coachName): array
    {
        $stats = ['reacted' => 0, 'skipped' => 0];

        // Heute schon genug?
        $todayCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM agent_feed_reactions WHERE webapp_id = ? AND DATE(created_at) = CURDATE()",
            [$wid]
        );
        $remaining = self::MAX_PER_DAY - (int)($todayCount->cnt ?? 0);
        if ($remaining <= 0) return $stats;

        // Admin-ID holen (Bubble postet als Admin)
        $admin = $this->db->queryOne(
            "SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 1",
            [$wid]
        );
        if (!$admin) return $stats;

        // Credits pruefen
        if (!$this->webappHasCredits($wid, 1)) return $stats;

        // Unreagierte Posts holen (letzte 24h, priorisiert)
        $posts = $this->getUnreactedPosts($wid, $admin->id, $remaining + 5);

        foreach ($posts as $post) {
            if ($remaining <= 0) break;

            $reaction = $this->generateReaction($wid, $post, $coachName);
            if (!$reaction) { $stats['skipped']++; continue; }

            // v1.1: is_ai_reply=1 → Frontend zeigt KI-Badge (EU AI Act Art. 50)
            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, 1, NOW())",
                [$post->id, $admin->id, $reaction['text']]
            );
            $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$post->id]);

            // Tracking
            $this->db->insert(
                "INSERT INTO agent_feed_reactions (webapp_id, post_id, comment_id, reaction_type, content, credit_cost) VALUES (?, ?, ?, ?, ?, 1)",
                [$wid, $post->id, $commentId, $reaction['type'], $reaction['text']]
            );

            $this->deductCredits($wid, 1, "Feed-Reaktion: {$reaction['type']}");
            ProductRecommendationService::logEvent($wid, 'content_generated', null, null, 0, 1, ['type' => 'feed_reaction']);

            $remaining--;
            $stats['reacted']++;
            usleep(500000); // 500ms zwischen Reaktionen
        }

        return $stats;
    }

    /**
     * Unreagierte Posts holen, priorisiert.
     * v1.2: Nur ECHTE Member-Posts (is_ai_generated=0, kein Fake-Member).
     */
    private function getUnreactedPosts(int $wid, int $adminId, int $limit): array
    {
        return $this->db->query(
            "SELECT p.id, p.user_id, p.content, p.created_at, p.likes_count, p.comments_count,
                    u.first_name, u.name as user_name, u.created_at as user_created_at,
                    DATEDIFF(NOW(), u.created_at) as user_age_days,
                    CASE
                        WHEN DATEDIFF(NOW(), u.created_at) <= 7 THEN 10
                        WHEN p.content LIKE '%geschafft%' OR p.content LIKE '%erreicht%' OR p.content LIKE '%ergebnis%' OR p.content LIKE '%erfolg%' THEN 8
                        WHEN p.content LIKE '%?%' THEN 6
                        WHEN p.comments_count = 0 THEN 5
                        ELSE 3
                    END as priority
             FROM posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ?
             AND p.user_id != ?
             AND p.is_ai_generated = 0
             AND p.fake_member_id IS NULL
             AND p.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
             AND p.id NOT IN (SELECT post_id FROM agent_feed_reactions WHERE webapp_id = ?)
             AND LENGTH(p.content) > 20
             ORDER BY priority DESC, p.created_at DESC
             LIMIT ?",
            [$wid, $adminId, $wid, $limit]
        );
    }

    /**
     * KI-Reaktion generieren basierend auf Post-Typ.
     */
    private function generateReaction(int $wid, object $post, string $coachName): ?array
    {
        $content = mb_substr(strip_tags($post->content), 0, 500);
        $memberName = $post->first_name ?: $post->user_name ?: 'Mitglied';
        $isNew = (int)$post->user_age_days <= 7;

        // Typ erkennen
        $type = $this->detectPostType($content, $isNew);

        $typePrompts = [
            'welcome' => "Begruesse {$memberName} herzlich in der Community. Kurz, warm, authentisch. Max 2 Saetze.",
            'milestone' => "Feiere den Erfolg von {$memberName}. Konkret auf den Post eingehen. Motivierend. Max 2 Saetze.",
            'question' => "Beantworte die Frage von {$memberName} kurz und hilfreich. Wenn komplex, verweise auf den Chat. Max 3 Saetze.",
            'encouragement' => "Ermutige {$memberName}. Zeige dass du den Post gelesen hast. Authentisch. Max 2 Saetze.",
            'general' => "Reagiere kurz und positiv auf den Post von {$memberName}. Authentisch, nicht uebertrieben. Max 2 Saetze.",
        ];

        $prompt = "Du bist {$coachName}. Du kommentierst im Community-Feed.\n"
            . ($typePrompts[$type] ?? $typePrompts['general']) . "\n"
            . "WICHTIG: Keine Produktwerbung. Keine Links. Kein Emoji-Spam. Authentisch wie ein echter Coach.\n"
            . "Nur den Kommentar-Text, nichts anderes.\n\n"
            . "POST von {$memberName}:\n{$content}";

        try {
            $model = $this->ai->resolveModel($wid, 'coaching');
            $result = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Schreibe den Kommentar.']], $model, $wid, 0.8, 200);
            $text = trim($result['content'] ?? '');
            if (empty($text) || mb_strlen($text) < 10) return null;
            $text = mb_substr($text, 0, self::MAX_COMMENT_LENGTH);
            return ['type' => $type, 'text' => $text];
        } catch (\Exception $e) {
            error_log("FeedReaction Error: " . $e->getMessage());
            return null;
        }
    }

    /** Post-Typ erkennen */
    private function detectPostType(string $content, bool $isNewMember): string
    {
        $lower = mb_strtolower($content);
        if ($isNewMember && (mb_strpos($lower, 'hallo') !== false || mb_strpos($lower, 'neu hier') !== false || mb_strpos($lower, 'bin ') !== false)) {
            return 'welcome';
        }
        if (preg_match('/(geschafft|erreicht|ergebnis|erfolg|milestone|streak|abgeschlossen|gewonnen|verkauft)/i', $content)) {
            return 'milestone';
        }
        if (mb_strpos($content, '?') !== false) {
            return 'question';
        }
        if ($isNewMember) return 'encouragement';
        return 'general';
    }

    private function webappHasCredits(int $wid, int $cost): bool
    {
        try { return $this->credits->webappHasCredits($wid, $cost); }
        catch (\Exception $e) { return true; }
    }

    private function deductCredits(int $wid, int $cost, string $reason): void
    {
        try { $this->credits->deductWebapp($wid, 'feed_reaction', $reason); }
        catch (\Exception $e) {}
    }
}