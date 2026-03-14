<?php
/**
 * glulando.de — ContentFlow Auto-Pilot Controller v1.0
 * KI plant komplette Content-Strategie + generiert alle Medien automatisch
 * 
 * Flow: 1) planStrategy → AI-Plan  2) executePlan → Bilder/Videos + Kalender
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SocialMediaRenderer;
use Glulando\Services\FalAiService;
use Glulando\Services\AiKeyResolver;

class ContentAutoPilotController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Step 1: KI erstellt komplette Content-Strategie
     */
    public function planStrategy(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $niche = trim($input['niche'] ?? 'Online-Business');
        $platforms = $input['platforms'] ?? ['instagram'];
        $days = min(30, max(7, (int) ($input['days'] ?? 14)));
        $postsPerWeek = min(14, max(3, (int) ($input['posts_per_week'] ?? 5)));
        $tone = $input['tone'] ?? 'professionell und motivierend';
        $goals = $input['goals'] ?? 'Reichweite und Engagement steigern';

        $platformStr = implode(', ', $platforms);
        $totalPosts = (int) ceil(($days / 7) * $postsPerWeek);
        $startDate = date('Y-m-d');
        $endDate = date('Y-m-d', strtotime("+{$days} days"));

        $prompt = <<<PROMPT
Du bist ein Social-Media-Stratege. Erstelle einen kompletten Content-Plan.

NISCHE: {$niche}
PLATTFORMEN: {$platformStr}
ZEITRAUM: {$startDate} bis {$endDate} ({$days} Tage)
POSTS PRO WOCHE: {$postsPerWeek} (Total ca. {$totalPosts} Posts)
TONALITÄT: {$tone}
ZIELE: {$goals}

REGELN:
- Verteile Posts gleichmässig über den Zeitraum (nicht am Wochenende häufen)
- Wechsle zwischen Plattformen ab
- Mix aus: Educational (40%), Entertaining (20%), Inspirational (20%), Promotional (20%)
- Für jede Plattform die passenden Formate:
  * Instagram: instagram_post (1080x1080) ODER instagram_reel (1080x1920)
  * Facebook: facebook_post (1200x630)
  * TikTok: tiktok (1080x1920)
  * YouTube: youtube_thumbnail (1280x720) ODER youtube_short (1080x1920)
  * LinkedIn: linkedin_post (1200x627)
  * Twitter: twitter_post (1200x675)
  * Pinterest: pinterest_pin (1000x1500)

Antworte NUR als JSON-Array. Jedes Element:
{
  "date": "YYYY-MM-DD",
  "time": "HH:MM",
  "platform": "instagram",
  "format": "instagram_post",
  "media_type": "image",
  "title": "Kurzer Titel",
  "caption": "Vollständige Caption mit Emojis...",
  "hashtags": ["#tag1", "#tag2"],
  "headline": "Text AUF dem Bild (kurz, max 6 Wörter)",
  "subline": "Untertitel auf dem Bild (max 10 Wörter)",
  "image_prompt": "Englischer Prompt für KI-Bildgenerierung, beschreibe das gewünschte Bild",
  "content_type": "educational|entertaining|inspirational|promotional"
}

Für Reels/TikTok/Shorts: setze media_type auf "video".
WICHTIG: Antworte NUR mit dem JSON-Array, keine Erklärung!
PROMPT;

        $result = $this->callAI($prompt, $webappId);

        // JSON extrahieren
        $plan = $this->parseJsonArray($result);

        if (empty($plan)) {
            Response::error('KI konnte keinen Plan erstellen. Bitte erneut versuchen.', 500);
        }

        // Credits berechnen
        $imgCount = 0;
        $vidCount = 0;
        foreach ($plan as $item) {
            if (($item['media_type'] ?? 'image') === 'video') $vidCount++;
            else $imgCount++;
        }
        $estimatedCredits = $imgCount + ($vidCount * 3);

        Response::success([
            'plan' => $plan,
            'summary' => [
                'total_posts' => count($plan),
                'images' => $imgCount,
                'videos' => $vidCount,
                'platforms' => array_values(array_unique(array_column($plan, 'platform'))),
                'date_range' => $startDate . ' - ' . $endDate,
                'estimated_credits' => $estimatedCredits,
            ],
        ], 'Content-Strategie erstellt.');
    }

    /**
     * Step 2: Plan umsetzen — Medien generieren + in Kalender eintragen
     * Verarbeitet EIN Item pro Aufruf (Frontend ruft wiederholt auf)
     */
    public function executeItem(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$webappId || !$user) Response::error('Nicht autorisiert.', 401);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $item = $input['item'] ?? null;
        if (!$item || empty($item['title'])) Response::error('Kein Content-Item.', 422);

        $fal = $this->getFalService($webappId);
        $mediaUrls = [];
        $creditsUsed = 0;

        // Media generieren wenn fal.ai verfuegbar
        if ($fal) {
            $renderer = new SocialMediaRenderer($fal);
            $format = $item['format'] ?? 'instagram_post';
            $prompt = $item['image_prompt'] ?? "Professional social media visual: {$item['title']}";
            $headline = $item['headline'] ?? '';
            $subline = $item['subline'] ?? '';
            $mediaType = $item['media_type'] ?? 'image';

            if ($mediaType === 'video') {
                $result = $renderer->createVideo($format, $prompt, $headline, $subline, ['text_position' => 'bottom', 'duration' => 5]);
                $creditsUsed = 3;
            } else {
                $result = $renderer->createImage($format, $prompt, $headline, $subline, ['text_position' => 'bottom']);
                $creditsUsed = 1;
            }

            if ($result['success'] && !empty($result['url'])) {
                $mediaUrls[] = $result['url'];
                if (!empty($result['thumbnail_url'])) $mediaUrls[] = $result['thumbnail_url'];
            }
        }

        // In Kalender eintragen
        $scheduledAt = ($item['date'] ?? date('Y-m-d')) . ' ' . ($item['time'] ?? '10:00') . ':00';
        $hashtags = $item['hashtags'] ?? [];

        $id = $this->db->insert(
            "INSERT INTO content_calendar (webapp_id, user_id, title, content, platform, status, scheduled_at, media_urls, hashtags, ai_generated, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 'scheduled', ?, ?, ?, 1, NOW(), NOW())",
            [
                $webappId, $user->sub,
                $item['title'],
                $item['caption'] ?? '',
                $item['platform'] ?? 'instagram',
                $scheduledAt,
                json_encode($mediaUrls),
                json_encode($hashtags),
            ]
        );

        // Credits abziehen
        if ($creditsUsed > 0) $this->deductCredits($webappId, $creditsUsed, 'cf_autopilot');

        Response::success([
            'id' => $id,
            'media_urls' => $mediaUrls,
            'credits_used' => $creditsUsed,
            'scheduled_at' => $scheduledAt,
        ], 'Content erstellt und eingeplant.');
    }

    /**
     * Alle Medien eines Plans als ZIP zum Download
     */
    public function downloadPlan(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $ids = $input['content_ids'] ?? [];
        if (empty($ids)) Response::error('Keine Content-IDs.', 422);

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $items = $this->db->query(
            "SELECT id, title, platform, scheduled_at, media_urls FROM content_calendar WHERE id IN ({$placeholders}) AND webapp_id = ?",
            array_merge($ids, [$webappId])
        );

        $files = [];
        foreach ($items as $item) {
            $urls = json_decode($item->media_urls ?? '[]', true);
            $date = substr($item->scheduled_at ?? '', 0, 10);
            foreach ($urls as $url) {
                $files[] = [
                    'url' => $url,
                    'name' => "{$date}_{$item->platform}_{$item->id}_" . basename($url),
                ];
            }
        }

        Response::success(['files' => $files, 'count' => count($files)]);
    }

    // ═══════════════════════════════════════════════════════════

    private function parseJsonArray(string $text): array
    {
        // Versuche direkt
        $data = json_decode($text, true);
        if (is_array($data) && isset($data[0])) return $data;

        // JSON aus Markdown extrahieren
        if (preg_match('/\[[\s\S]*\]/m', $text, $m)) {
            $data = json_decode($m[0], true);
            if (is_array($data) && isset($data[0])) return $data;
        }
        return [];
    }

    private function getFalService(int $webappId): ?FalAiService
    {
        $keys = AiKeyResolver::resolve($webappId);
        $falKey = $keys->fal_api_key ?? null;
        return ($falKey && strlen($falKey) >= 10) ? new FalAiService($falKey) : null;
    }

    private function deductCredits(int $webappId, int $amount, string $featureKey): void
    {
        try {
            $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
            if ($bal && (int)$bal->balance >= $amount) {
                $this->db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$amount, $webappId]);
                $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())", [$webappId, -$amount, $featureKey, (int)$bal->balance - $amount]);
            }
        } catch (\Exception $e) {}
    }

    private function callAI(string $prompt, int $webappId): string
    {
        $geminiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $webappId);
        if ($geminiKey) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}";
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['maxOutputTokens' => 8000]]), CURLOPT_TIMEOUT => 60]);
            $resp = curl_exec($ch); curl_close($ch);
            $data = json_decode($resp, true);
            $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
            if ($text) return trim($text);
        }
        $openaiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('openai', $webappId);
        if ($openaiKey) {
            $ch = curl_init('https://api.openai.com/v1/chat/completions');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer {$openaiKey}"], CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]], 'max_tokens' => 8000]), CURLOPT_TIMEOUT => 60]);
            $resp = curl_exec($ch); curl_close($ch);
            $data = json_decode($resp, true);
            return trim($data['choices'][0]['message']['content'] ?? '');
        }
        return '';
    }
}
