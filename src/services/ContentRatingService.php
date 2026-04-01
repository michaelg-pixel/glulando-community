<?php
/**
 * glulando.de — Content Rating Service v1.0
 * Feature 8: KI bewertet Admin-Content (Posts, Captions, Hooks) und gibt Verbesserungsvorschlaege.
 * Kann auch Engagement-Vorhersagen machen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContentRatingService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Social-Media-Post bewerten (Caption, Hook, Hashtags) */
    public function ratePost(int $wid, array $input): ?array
    {
        $caption = trim($input['caption'] ?? '');
        $platform = $input['platform'] ?? 'instagram';
        $hook = $input['hook'] ?? '';
        $hashtags = $input['hashtags'] ?? [];
        if (empty($caption) && empty($hook)) return null;

        $sys = "Du bist ein Social-Media-Analyse-Experte. Bewerte Content und gib konkrete Verbesserungsvorschlaege. Auf Deutsch. NUR JSON.";

        $prompt = "Bewerte diesen {$platform}-Post:\n\n"
            . ($hook ? "HOOK: {$hook}\n" : '')
            . "CAPTION:\n{$caption}\n"
            . (!empty($hashtags) ? "HASHTAGS: " . implode(' ', $hashtags) . "\n" : '')
            . "\nBewerte auf einer Skala 1-10 und gib konkrete Verbesserungen.\n\n"
            . "JSON: {\"scores\":{\"hook_strength\":8,\"emotional_trigger\":7,\"cta_clarity\":6,\"readability\":8,\"platform_fit\":7,\"hashtag_quality\":6},"
            . "\"overall_score\":7,\"engagement_prediction\":\"mittel\","
            . "\"strengths\":[\"...\"],\"weaknesses\":[\"...\"],"
            . "\"improved_caption\":\"...\",\"improved_hook\":\"...\","
            . "\"suggested_hashtags\":[\"#...\"],\"tips\":[\"...\"]}";

        $result = AiServiceHelper::callJson($wid, $sys, $prompt);
        if (!$result) return null;

        // Log
        try {
            $this->db->insert(
                "INSERT INTO content_reviews (webapp_id, content_type, score, passed, review_data, created_at) VALUES (?, 'social_post', ?, ?, ?, NOW())",
                [$wid, $result['overall_score'] ?? 5, ($result['overall_score'] ?? 5) >= 7 ? 1 : 0, json_encode($result, JSON_UNESCAPED_UNICODE)]
            );
        } catch (\Throwable $e) {}

        return $result;
    }

    /** Community-Post bewerten (fuer Admin-Dashboard) */
    public function rateCommunityPost(int $wid, int $postId): ?array
    {
        $post = $this->db->queryOne(
            "SELECT p.content, p.media_urls, u.name as author,
                    (SELECT COUNT(*) FROM likes l WHERE l.post_id = p.id) as likes,
                    (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) as comments
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.id = ? AND p.webapp_id = ?", [$postId, $wid]
        );
        if (!$post) return null;

        $sys = "Du bist Community-Manager. Bewerte diesen Community-Post. Auf Deutsch. NUR JSON.";
        $prompt = "Post von {$post->author}:\n\"{$post->content}\"\n\nEngagement: {$post->likes} Likes, {$post->comments} Kommentare\n\n"
            . "JSON: {\"quality_score\":7,\"engagement_score\":6,\"suggestions\":[\"...\"],\"reply_suggestion\":\"...\"}";

        return AiServiceHelper::callJson($wid, $sys, $prompt);
    }

    /** Batch: Alle Content-Kalender-Eintraege bewerten */
    public function rateBatch(int $wid, int $limit = 10): array
    {
        $items = $this->db->query(
            "SELECT id, title, content as caption, platform, hashtags
             FROM content_calendar WHERE webapp_id = ? AND status IN ('draft','idea')
             ORDER BY created_at DESC LIMIT ?", [$wid, $limit]
        );

        $results = [];
        foreach ($items as $item) {
            $rating = $this->ratePost($wid, [
                'caption' => $item->caption ?? $item->title ?? '',
                'platform' => $item->platform ?? 'instagram',
                'hashtags' => $item->hashtags ? json_decode($item->hashtags, true) : [],
            ]);
            if ($rating) {
                $results[] = [
                    'content_id' => (int)$item->id,
                    'title' => $item->title,
                    'score' => $rating['overall_score'] ?? 0,
                    'prediction' => $rating['engagement_prediction'] ?? '',
                    'top_tip' => $rating['tips'][0] ?? '',
                    'improved_caption' => $rating['improved_caption'] ?? '',
                ];
            }
            usleep(300000);
        }
        return $results;
    }

    /** Engagement-Vorhersage basierend auf historischen Daten */
    public function predictEngagement(int $wid, string $caption, string $platform): ?array
    {
        // Historische Performance laden
        $avg = $this->db->queryOne(
            "SELECT AVG(JSON_LENGTH(IFNULL(media_urls,'[]'))) as avg_media,
                    COUNT(*) as total_posts
             FROM content_calendar WHERE webapp_id = ? AND status = 'published' AND platform = ?", [$wid, $platform]
        );

        $sys = "Du bist ein Social-Media-Analytics-Experte. Auf Deutsch. NUR JSON.";
        $prompt = "Vorhersage fuer diesen {$platform}-Post:\n\"{$caption}\"\n\n"
            . "Historische Daten: {$avg->total_posts} bisherige Posts auf {$platform}.\n\n"
            . "JSON: {\"predicted_engagement\":\"hoch|mittel|niedrig\",\"estimated_reach_multiplier\":1.5,"
            . "\"best_posting_time\":\"18:00\",\"best_day\":\"Dienstag\","
            . "\"viral_potential\":\"niedrig|mittel|hoch\",\"reasoning\":\"...\"}";

        return AiServiceHelper::callJson($wid, $sys, $prompt);
    }
}
