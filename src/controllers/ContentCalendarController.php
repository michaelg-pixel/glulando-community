<?php
/**
 * glulando.de — ContentCalendar Controller v2.3
 * CRUD + Stats + AI + Social Media Bild/Video Generierung mit Text-Overlay
 * v2.3: user_id Filter — jeder User sieht nur seine eigenen Eintraege
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SocialMediaRenderer;
use Glulando\Services\FalAiService;
use Glulando\Services\AiKeyResolver;

class ContentCalendarController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function getUserId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user || empty($user->sub)) { Response::error('Nicht autorisiert.', 401); exit; }
        return (int) $user->sub;
    }

    public function index(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);
        $userId = $this->getUserId();
        $input = $_GET;
        $limit = min(100, max(1, (int) ($input['limit'] ?? 50)));
        $where = ['cc.webapp_id = ?', 'cc.user_id = ?']; $binds = [$webappId, $userId];
        if (!empty($input['status'])) { $where[] = 'cc.status = ?'; $binds[] = $input['status']; }
        if (!empty($input['platform'])) { $where[] = 'cc.platform = ?'; $binds[] = $input['platform']; }
        $sql = "SELECT cc.* FROM content_calendar cc WHERE " . implode(' AND ', $where)
             . " ORDER BY CASE WHEN cc.scheduled_at IS NOT NULL THEN cc.scheduled_at ELSE cc.created_at END DESC LIMIT {$limit}";
        $items = $this->db->query($sql, $binds);
        Response::success(['items' => array_map(fn($i) => $this->formatItem($i), $items), 'count' => count($items)]);
    }

    public function show(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);
        $userId = $this->getUserId();
        $id = (int) ($params['id'] ?? 0);
        $item = $this->db->queryOne("SELECT * FROM content_calendar WHERE id = ? AND webapp_id = ? AND user_id = ?", [$id, $webappId, $userId]);
        if (!$item) Response::error('Nicht gefunden.', 404);
        Response::success(['item' => $this->formatItem($item)]);
    }

    public function stats(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);
        $userId = $this->getUserId();
        $t = $this->db->queryOne("SELECT COUNT(*) as c FROM content_calendar WHERE webapp_id = ? AND user_id = ?", [$webappId, $userId]);
        $i = $this->db->queryOne("SELECT COUNT(*) as c FROM content_calendar WHERE webapp_id = ? AND user_id = ? AND status = 'idea'", [$webappId, $userId]);
        $s = $this->db->queryOne("SELECT COUNT(*) as c FROM content_calendar WHERE webapp_id = ? AND user_id = ? AND status = 'scheduled'", [$webappId, $userId]);
        $p = $this->db->queryOne("SELECT COUNT(*) as c FROM content_calendar WHERE webapp_id = ? AND user_id = ? AND status = 'published'", [$webappId, $userId]);
        Response::success(['total'=>(int)$t->c, 'ideas'=>(int)$i->c, 'scheduled'=>(int)$s->c, 'published'=>(int)$p->c]);
    }

    public function store(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);
        $userId = $this->getUserId();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $title = trim($input['title'] ?? '');
        if (!$title) Response::error('Titel erforderlich.', 422);
        $id = $this->db->insert(
            "INSERT INTO content_calendar (webapp_id, user_id, title, content, platform, status, scheduled_at, media_urls, hashtags, ai_generated, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [$webappId, $userId, $title, $input['caption']??$input['content']??'', $input['platform']??'instagram', $input['status']??'idea', !empty($input['scheduled_at'])?$input['scheduled_at']:null, json_encode($input['media_urls']??[]), json_encode($input['hashtags']??[]), 0]
        );
        Response::success(['id' => $id], 'Content erstellt.', 201);
    }

    public function update(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);
        $userId = $this->getUserId();
        $id = (int) ($params['id'] ?? 0);
        $item = $this->db->queryOne("SELECT id FROM content_calendar WHERE id = ? AND webapp_id = ? AND user_id = ?", [$id, $webappId, $userId]);
        if (!$item) Response::error('Nicht gefunden.', 404);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $fields = []; $values = [];
        foreach (['title', 'platform', 'status'] as $f) { if (array_key_exists($f, $input)) { $fields[] = "{$f} = ?"; $values[] = $input[$f]; } }
        if (array_key_exists('caption', $input) || array_key_exists('content', $input)) { $fields[] = "content = ?"; $values[] = $input['caption'] ?? $input['content'] ?? ''; }
        if (array_key_exists('scheduled_at', $input)) { $fields[] = "scheduled_at = ?"; $values[] = $input['scheduled_at'] ?: null; }
        if (array_key_exists('media_urls', $input)) { $fields[] = "media_urls = ?"; $values[] = json_encode($input['media_urls']); }
        if (array_key_exists('hashtags', $input)) { $fields[] = "hashtags = ?"; $values[] = json_encode($input['hashtags']); }
        if (empty($fields)) Response::error('Keine Aenderungen.', 422);
        $fields[] = "updated_at = NOW()"; $values[] = $id; $values[] = $userId;
        $this->db->execute("UPDATE content_calendar SET " . implode(', ', $fields) . " WHERE id = ? AND user_id = ?", $values);
        Response::success(null, 'Aktualisiert.');
    }

    public function publish(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);
        $userId = $this->getUserId();
        $id = (int) ($params['id'] ?? 0);
        $item = $this->db->queryOne("SELECT id FROM content_calendar WHERE id = ? AND webapp_id = ? AND user_id = ?", [$id, $webappId, $userId]);
        if (!$item) Response::error('Nicht gefunden.', 404);
        $this->db->execute("UPDATE content_calendar SET status = 'published', published_at = NOW(), updated_at = NOW() WHERE id = ? AND user_id = ?", [$id, $userId]);
        Response::success(null, 'Veroeffentlicht.');
    }

    public function delete(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);
        $userId = $this->getUserId();
        $id = (int) ($params['id'] ?? 0);
        $item = $this->db->queryOne("SELECT id FROM content_calendar WHERE id = ? AND webapp_id = ? AND user_id = ?", [$id, $webappId, $userId]);
        if (!$item) Response::error('Nicht gefunden.', 404);
        $this->db->execute("DELETE FROM content_calendar WHERE id = ? AND user_id = ?", [$id, $userId]);
        Response::success(null, 'Geloescht.');
    }

    // ================================================================
    // SOCIAL MEDIA GENERATOR
    // ================================================================

    public function generateMedia(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);
        $userId = $this->getUserId();

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $mediaType = $input['media_type'] ?? 'image';
        $format = $input['format'] ?? 'instagram_post';
        $headline = trim($input['headline'] ?? '');
        $subline = trim($input['subline'] ?? '');
        $prompt = trim($input['prompt'] ?? '');
        $title = trim($input['title'] ?? '');
        $textPosition = $input['text_position'] ?? 'bottom';
        $videoDuration = (int) ($input['duration'] ?? 5);

        if (!$prompt && !$title) Response::error('Prompt oder Titel erforderlich.', 422);
        if (!$prompt) $prompt = "Professional social media visual for: {$title}. Modern, clean, eye-catching, vibrant colors. No text in image.";

        $fal = $this->getFalService($webappId);
        if (!$fal) Response::error('fal.ai API-Key nicht konfiguriert. Bitte unter Einstellungen hinterlegen.', 422);

        $renderer = new SocialMediaRenderer($fal);

        if ($mediaType === 'video') {
            $result = $renderer->createVideo($format, $prompt, $headline, $subline, ['text_position' => $textPosition, 'duration' => $videoDuration]);
            $credits = $videoDuration <= 5 ? 3 : ($videoDuration <= 15 ? 4 : 9);
        } else {
            $result = $renderer->createImage($format, $prompt, $headline, $subline, ['text_position' => $textPosition]);
            $credits = 1;
        }

        if (!$result['success']) Response::error('Generierung fehlgeschlagen: ' . ($result['error'] ?? ''), 500);

        $this->deductCredits($webappId, $credits, $mediaType === 'video' ? 'cf_video' : 'cf_image');

        $contentId = (int) ($input['content_id'] ?? 0);
        if ($contentId) {
            $existing = $this->db->queryOne("SELECT media_urls FROM content_calendar WHERE id = ? AND webapp_id = ? AND user_id = ?", [$contentId, $webappId, $userId]);
            if ($existing) {
                $urls = json_decode($existing->media_urls ?? '[]', true);
                $urls[] = $result['url'];
                if (isset($result['thumbnail_url'])) $urls[] = $result['thumbnail_url'];
                $this->db->execute("UPDATE content_calendar SET media_urls = ?, updated_at = NOW() WHERE id = ?", [json_encode($urls), $contentId]);
            }
        }

        Response::success([
            'url' => $result['url'],
            'thumbnail_url' => $result['thumbnail_url'] ?? null,
            'width' => $result['width'],
            'height' => $result['height'],
            'format' => $result['format'],
            'media_type' => $mediaType,
            'credits_used' => $credits,
        ], ucfirst($mediaType) . ' generiert.');
    }

    public function mediaFormats(array $params = []): void
    {
        Response::success(['formats' => SocialMediaRenderer::formats()]);
    }

    // ================================================================
    // AI FEATURES
    // ================================================================

    public function aiIdeas(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);
        $userId = $this->getUserId();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $niche = $input['niche'] ?? 'Online-Business'; $platform = $input['platform'] ?? 'instagram';
        $count = min(20, max(1, (int) ($input['count'] ?? 10)));
        $prompt = "Generiere {$count} Content-Ideen fuer die Nische '{$niche}' auf '{$platform}'. Antworte NUR als JSON-Array: [{\"title\":\"...\",\"caption\":\"...\"}].";
        $ideas = $this->callAI($prompt, $webappId);
        $parsed = json_decode($ideas, true);
        if (!is_array($parsed)) { $parsed = []; for ($ii = 1; $ii <= $count; $ii++) $parsed[] = ['title' => "Content-Idee #{$ii} fuer {$niche}", 'caption' => '']; }
        $inserted = 0;
        foreach ($parsed as $idea) { $t = trim($idea['title'] ?? ''); if (!$t) continue; $this->db->insert("INSERT INTO content_calendar (webapp_id, user_id, title, content, platform, status, ai_generated, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'idea', 1, NOW(), NOW())", [$webappId, $userId, $t, $idea['caption'] ?? '', $platform]); $inserted++; }
        Response::success(['ideas' => $parsed, 'inserted' => $inserted], "{$inserted} Ideen generiert.");
    }

    public function aiCaption(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);
        $userId = $this->getUserId();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $contentId = (int) ($input['content_id'] ?? 0); $title = $input['title'] ?? ''; $platform = $input['platform'] ?? 'instagram';
        $caption = $this->callAI("Schreibe eine professionelle {$platform}-Caption fuer: '{$title}'. Mit Emojis und Hashtags. NUR Caption, keine Erklaerung.", $webappId);
        if ($contentId) $this->db->execute("UPDATE content_calendar SET content = ?, updated_at = NOW() WHERE id = ? AND webapp_id = ? AND user_id = ?", [$caption, $contentId, $webappId, $userId]);
        Response::success(['caption' => $caption], 'Caption generiert.');
    }

    public function aiHashtags(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);
        $userId = $this->getUserId();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $contentId = (int) ($input['content_id'] ?? 0); $title = $input['title'] ?? ''; $platform = $input['platform'] ?? 'instagram';
        $result = $this->callAI("Generiere 15-20 Hashtags fuer {$platform}-Post: '{$title}'. Mix populaer+Nische. NUR JSON-Array: [\"#tag\",...]. Keine Erklaerung.", $webappId);
        $hashtags = json_decode($result, true);
        if (!is_array($hashtags)) { preg_match_all('/#[\w\d]+/u', $result, $m); $hashtags = $m[0] ?? []; }
        if ($contentId && !empty($hashtags)) $this->db->execute("UPDATE content_calendar SET hashtags = ?, updated_at = NOW() WHERE id = ? AND webapp_id = ? AND user_id = ?", [json_encode($hashtags), $contentId, $webappId, $userId]);
        Response::success(['hashtags' => $hashtags], 'Hashtags generiert.');
    }

    // ================================================================
    // HELPERS
    // ================================================================

    private function formatItem(object $i): array
    {
        return ['id'=>$i->id, 'title'=>$i->title, 'content'=>$i->content, 'caption'=>$i->content, 'platform'=>$i->platform, 'post_type'=>$i->post_type??null, 'status'=>$i->status, 'scheduled_at'=>$i->scheduled_at, 'published_at'=>$i->published_at??null, 'media_urls'=>json_decode($i->media_urls??'[]',true), 'hashtags'=>json_decode($i->hashtags??'[]',true), 'ai_generated'=>(bool)($i->ai_generated??false), 'notes'=>$i->notes??null, 'created_at'=>$i->created_at];
    }

    private function getFalService(int $webappId): ?FalAiService
    {
        $keys = AiKeyResolver::resolve($webappId);
        $falKey = $keys->fal_api_key ?? null;
        if (!$falKey || strlen($falKey) < 10) return null;
        return new FalAiService($falKey);
    }

    private function deductCredits(int $webappId, int $amount, string $featureKey): void
    {
        try {
            $balance = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
            if ($balance && (int)$balance->balance >= $amount) {
                $this->db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$amount, $webappId]);
                $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())", [$webappId, -$amount, $featureKey, (int)$balance->balance - $amount]);
            }
        } catch (\Exception $e) {}
    }

    private function callAI(string $prompt, int $webappId): string
    {
        $geminiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $webappId);
        if ($geminiKey) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}";
            $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_HTTPHEADER=>['Content-Type: application/json'], CURLOPT_POSTFIELDS=>json_encode(['contents'=>[['parts'=>[['text'=>$prompt]]]]]), CURLOPT_TIMEOUT=>30]);
            $resp = curl_exec($ch); curl_close($ch); $data = json_decode($resp, true);
            $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
            if ($text) return trim($text);
        }
        $openaiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('openai', $webappId);
        if ($openaiKey) {
            $ch = curl_init('https://api.openai.com/v1/chat/completions'); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_HTTPHEADER=>['Content-Type: application/json', "Authorization: Bearer {$openaiKey}"], CURLOPT_POSTFIELDS=>json_encode(['model'=>'gpt-4o-mini', 'messages'=>[['role'=>'user', 'content'=>$prompt]], 'max_tokens'=>1000]), CURLOPT_TIMEOUT=>30]);
            $resp = curl_exec($ch); curl_close($ch); $data = json_decode($resp, true);
            return trim($data['choices'][0]['message']['content'] ?? '');
        }
        return '';
    }
}
