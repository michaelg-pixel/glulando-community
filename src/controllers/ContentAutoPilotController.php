<?php
/**
 * glulando.de — ContentFlow Auto-Pilot Controller v1.1
 * v1.1: ★ Skills-Integration via SkillPromptHelper
 * v1.0: KI plant Content-Strategie + generiert Medien
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SocialMediaRenderer;
use Glulando\Services\FalAiService;
use Glulando\Services\AiKeyResolver;
use Glulando\Services\SkillPromptHelper;

class ContentAutoPilotController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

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

        // ★ Skills als Leitplanken fuer Content-Erstellung
        $skillCtx = SkillPromptHelper::forWizard($webappId, 'email');
        $skillHint = $skillCtx ? "\n\nWICHTIG — Coach-Regeln beachten:\n{$skillCtx}" : '';

        $prompt = "Du bist ein Social-Media-Stratege. Erstelle einen kompletten Content-Plan.

NISCHE: {$niche}
PLATTFORMEN: {$platformStr}
ZEITRAUM: {$startDate} bis {$endDate} ({$days} Tage)
POSTS PRO WOCHE: {$postsPerWeek} (Total ca. {$totalPosts} Posts)
TONALITÄT: {$tone}
ZIELE: {$goals}{$skillHint}

REGELN:
- Verteile Posts gleichmaessig ueber den Zeitraum
- Wechsle zwischen Plattformen ab
- Mix aus: Educational (40%), Entertaining (20%), Inspirational (20%), Promotional (20%)
- Fuer jede Plattform passende Formate nutzen

Antworte NUR als JSON-Array. Jedes Element:
{\"date\":\"YYYY-MM-DD\",\"time\":\"HH:MM\",\"platform\":\"instagram\",\"format\":\"instagram_post\",\"media_type\":\"image\",\"title\":\"...\",\"caption\":\"...\",\"hashtags\":[\"#tag1\"],\"headline\":\"Text auf Bild (max 6 Woerter)\",\"subline\":\"Untertitel (max 10 Woerter)\",\"image_prompt\":\"Englischer Prompt fuer KI-Bild\",\"content_type\":\"educational|entertaining|inspirational|promotional\"}";

        $result = $this->callAI($prompt, $webappId);
        $plan = $this->parseJsonArray($result);

        if (empty($plan)) { Response::error('KI konnte keinen Plan erstellen.', 500); }

        $imgCount = 0; $vidCount = 0;
        foreach ($plan as $item) { if (($item['media_type'] ?? 'image') === 'video') $vidCount++; else $imgCount++; }

        Response::success([
            'plan' => $plan,
            'summary' => ['total_posts' => count($plan), 'images' => $imgCount, 'videos' => $vidCount, 'platforms' => array_values(array_unique(array_column($plan, 'platform'))), 'date_range' => $startDate . ' - ' . $endDate, 'estimated_credits' => $imgCount + ($vidCount * 3)],
        ], 'Content-Strategie erstellt.');
    }

    public function executeItem(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null; $user = $GLOBALS['auth_user'] ?? null;
        if (!$webappId || !$user) Response::error('Nicht autorisiert.', 401);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $item = $input['item'] ?? null;
        if (!$item || empty($item['title'])) Response::error('Kein Content-Item.', 422);

        $fal = $this->getFalService($webappId); $mediaUrls = []; $creditsUsed = 0;
        if ($fal) {
            $renderer = new SocialMediaRenderer($fal);
            $format = $item['format'] ?? 'instagram_post'; $prompt = $item['image_prompt'] ?? "Professional social media visual: {$item['title']}";
            $headline = $item['headline'] ?? ''; $subline = $item['subline'] ?? ''; $mediaType = $item['media_type'] ?? 'image';
            if ($mediaType === 'video') { $result = $renderer->createVideo($format, $prompt, $headline, $subline, ['text_position' => 'bottom', 'duration' => 5]); $creditsUsed = 3; }
            else { $result = $renderer->createImage($format, $prompt, $headline, $subline, ['text_position' => 'bottom']); $creditsUsed = 1; }
            if ($result['success'] && !empty($result['url'])) { $mediaUrls[] = $result['url']; if (!empty($result['thumbnail_url'])) $mediaUrls[] = $result['thumbnail_url']; }
        }

        $scheduledAt = ($item['date'] ?? date('Y-m-d')) . ' ' . ($item['time'] ?? '10:00') . ':00';
        $id = $this->db->insert("INSERT INTO content_calendar (webapp_id, user_id, title, content, platform, status, scheduled_at, media_urls, hashtags, ai_generated, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'scheduled', ?, ?, ?, 1, NOW(), NOW())",
            [$webappId, $user->sub, $item['title'], $item['caption'] ?? '', $item['platform'] ?? 'instagram', $scheduledAt, json_encode($mediaUrls), json_encode($item['hashtags'] ?? [])]);
        if ($creditsUsed > 0) $this->deductCredits($webappId, $creditsUsed, 'cf_autopilot');
        Response::success(['id' => $id, 'media_urls' => $mediaUrls, 'credits_used' => $creditsUsed, 'scheduled_at' => $scheduledAt]);
    }

    public function downloadPlan(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null; if (!$webappId) Response::error('Keine WebApp.', 400);
        $input = json_decode(file_get_contents('php://input'), true) ?: []; $ids = $input['content_ids'] ?? [];
        if (empty($ids)) Response::error('Keine Content-IDs.', 422);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $items = $this->db->query("SELECT id, title, platform, scheduled_at, media_urls FROM content_calendar WHERE id IN ({$placeholders}) AND webapp_id = ?", array_merge($ids, [$webappId]));
        $files = [];
        foreach ($items as $item) { $urls = json_decode($item->media_urls ?? '[]', true); $date = substr($item->scheduled_at ?? '', 0, 10); foreach ($urls as $url) { $files[] = ['url' => $url, 'name' => "{$date}_{$item->platform}_{$item->id}_" . basename($url)]; } }
        Response::success(['files' => $files, 'count' => count($files)]);
    }

    private function parseJsonArray(string $text): array
    {
        $data = json_decode($text, true); if (is_array($data) && isset($data[0])) return $data;
        if (preg_match('/\[[\s\S]*\]/m', $text, $m)) { $data = json_decode($m[0], true); if (is_array($data) && isset($data[0])) return $data; }
        return [];
    }

    private function getFalService(int $webappId): ?FalAiService
    {
        $keys = AiKeyResolver::resolve($webappId); $falKey = $keys->fal_api_key ?? null;
        return ($falKey && strlen($falKey) >= 10) ? new FalAiService($falKey) : null;
    }

    private function deductCredits(int $webappId, int $amount, string $featureKey): void
    {
        try { $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
            if ($bal && (int)$bal->balance >= $amount) { $this->db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$amount, $webappId]); $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())", [$webappId, -$amount, $featureKey, (int)$bal->balance - $amount]); }
        } catch (\Exception $e) {}
    }

    private function callAI(string $prompt, int $webappId): string
    {
        $geminiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $webappId);
        if ($geminiKey) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}";
            $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['maxOutputTokens' => 8000]]), CURLOPT_TIMEOUT => 60]);
            $resp = curl_exec($ch); curl_close($ch); $data = json_decode($resp, true);
            $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? ''; if ($text) return trim($text);
        }
        $openaiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('openai', $webappId);
        if ($openaiKey) {
            $ch = curl_init('https://api.openai.com/v1/chat/completions'); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer {$openaiKey}"], CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]], 'max_tokens' => 8000]), CURLOPT_TIMEOUT => 60]);
            $resp = curl_exec($ch); curl_close($ch); $data = json_decode($resp, true);
            return trim($data['choices'][0]['message']['content'] ?? '');
        }
        return '';
    }
}
