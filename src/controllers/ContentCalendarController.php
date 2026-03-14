<?php
/**
 * glulando.de — ContentCalendar Controller v2.1
 * CRUD + Stats + AI-Ideas + AI-Caption + AI-Hashtags + Image Support
 * FIX 14.03.2026: Alle Methoden nutzen array $params (Router-kompatibel)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ContentCalendarController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);

        $input = $_GET;
        $limit = min(100, max(1, (int) ($input['limit'] ?? 50)));
        $status = $input['status'] ?? '';
        $platform = $input['platform'] ?? '';

        $where = ['cc.webapp_id = ?'];
        $binds = [$webappId];

        if ($status) { $where[] = 'cc.status = ?'; $binds[] = $status; }
        if ($platform) { $where[] = 'cc.platform = ?'; $binds[] = $platform; }

        $sql = "SELECT cc.* FROM content_calendar cc WHERE " . implode(' AND ', $where)
             . " ORDER BY CASE WHEN cc.scheduled_at IS NOT NULL THEN cc.scheduled_at ELSE cc.created_at END DESC LIMIT {$limit}";

        $items = $this->db->query($sql, $binds);

        Response::success([
            'items' => array_map(fn($i) => $this->formatItem($i), $items),
            'count' => count($items),
        ]);
    }

    public function show(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);

        $id = (int) ($params['id'] ?? 0);
        $item = $this->db->queryOne("SELECT * FROM content_calendar WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (!$item) Response::error('Nicht gefunden.', 404);

        Response::success(['item' => $this->formatItem($item)]);
    }

    public function stats(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);

        $total = $this->db->queryOne("SELECT COUNT(*) as cnt FROM content_calendar WHERE webapp_id = ?", [$webappId]);
        $ideas = $this->db->queryOne("SELECT COUNT(*) as cnt FROM content_calendar WHERE webapp_id = ? AND status = 'idea'", [$webappId]);
        $scheduled = $this->db->queryOne("SELECT COUNT(*) as cnt FROM content_calendar WHERE webapp_id = ? AND status = 'scheduled'", [$webappId]);
        $published = $this->db->queryOne("SELECT COUNT(*) as cnt FROM content_calendar WHERE webapp_id = ? AND status = 'published'", [$webappId]);

        Response::success([
            'total' => (int) $total->cnt,
            'ideas' => (int) $ideas->cnt,
            'scheduled' => (int) $scheduled->cnt,
            'published' => (int) $published->cnt,
        ]);
    }

    public function store(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$webappId || !$user) Response::error('Nicht autorisiert.', 401);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $title = trim($input['title'] ?? '');
        if (!$title) Response::error('Titel erforderlich.', 422);

        $mediaUrls = isset($input['media_urls']) ? json_encode($input['media_urls']) : '[]';
        $hashtags = isset($input['hashtags']) ? json_encode($input['hashtags']) : '[]';

        $id = $this->db->insert(
            "INSERT INTO content_calendar (webapp_id, user_id, title, content, platform, status, scheduled_at, media_urls, hashtags, ai_generated, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [
                $webappId, $user->sub, $title,
                $input['caption'] ?? $input['content'] ?? '',
                $input['platform'] ?? 'instagram',
                $input['status'] ?? 'idea',
                !empty($input['scheduled_at']) ? $input['scheduled_at'] : null,
                $mediaUrls, $hashtags, 0,
            ]
        );

        Response::success(['id' => $id], 'Content erstellt.', 201);
    }

    public function update(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);

        $id = (int) ($params['id'] ?? 0);
        $item = $this->db->queryOne("SELECT id FROM content_calendar WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (!$item) Response::error('Nicht gefunden.', 404);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $fields = [];
        $values = [];

        foreach (['title', 'platform', 'status'] as $f) {
            if (array_key_exists($f, $input)) { $fields[] = "{$f} = ?"; $values[] = $input[$f]; }
        }
        if (array_key_exists('caption', $input) || array_key_exists('content', $input)) {
            $fields[] = "content = ?";
            $values[] = $input['caption'] ?? $input['content'] ?? '';
        }
        if (array_key_exists('scheduled_at', $input)) {
            $fields[] = "scheduled_at = ?";
            $values[] = $input['scheduled_at'] ?: null;
        }
        if (array_key_exists('media_urls', $input)) {
            $fields[] = "media_urls = ?";
            $values[] = json_encode($input['media_urls']);
        }
        if (array_key_exists('hashtags', $input)) {
            $fields[] = "hashtags = ?";
            $values[] = json_encode($input['hashtags']);
        }
        if (empty($fields)) Response::error('Keine Änderungen.', 422);

        $fields[] = "updated_at = NOW()";
        $values[] = $id;
        $this->db->execute("UPDATE content_calendar SET " . implode(', ', $fields) . " WHERE id = ?", $values);

        Response::success(null, 'Aktualisiert.');
    }

    public function publish(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);

        $id = (int) ($params['id'] ?? 0);
        $item = $this->db->queryOne("SELECT id FROM content_calendar WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (!$item) Response::error('Nicht gefunden.', 404);

        $this->db->execute("UPDATE content_calendar SET status = 'published', published_at = NOW(), updated_at = NOW() WHERE id = ?", [$id]);
        Response::success(null, 'Veröffentlicht.');
    }

    public function delete(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);

        $id = (int) ($params['id'] ?? 0);
        $item = $this->db->queryOne("SELECT id FROM content_calendar WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (!$item) Response::error('Nicht gefunden.', 404);

        $this->db->execute("DELETE FROM content_calendar WHERE id = ?", [$id]);
        Response::success(null, 'Gelöscht.');
    }

    public function aiIdeas(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$webappId || !$user) Response::error('Nicht autorisiert.', 401);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $niche = $input['niche'] ?? 'Online-Business';
        $platform = $input['platform'] ?? 'instagram';
        $count = min(20, max(1, (int) ($input['count'] ?? 10)));

        $prompt = "Generiere {$count} Content-Ideen für die Nische '{$niche}' auf der Plattform '{$platform}'. "
                . "Antworte NUR als JSON-Array mit Objekten: [{\"title\":\"...\",\"caption\":\"...\"}]. Keine Erklärung.";

        $ideas = $this->callAI($prompt, $webappId);
        $parsed = json_decode($ideas, true);

        if (!is_array($parsed)) {
            $parsed = [];
            for ($i = 1; $i <= $count; $i++) {
                $parsed[] = ['title' => "Content-Idee #{$i} für {$niche}", 'caption' => ''];
            }
        }

        $inserted = 0;
        foreach ($parsed as $idea) {
            $title = trim($idea['title'] ?? '');
            if (!$title) continue;
            $this->db->insert(
                "INSERT INTO content_calendar (webapp_id, user_id, title, content, platform, status, ai_generated, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 'idea', 1, NOW(), NOW())",
                [$webappId, $user->sub, $title, $idea['caption'] ?? '', $platform]
            );
            $inserted++;
        }

        Response::success(['ideas' => $parsed, 'inserted' => $inserted], "{$inserted} Ideen generiert.");
    }

    public function aiCaption(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $contentId = (int) ($input['content_id'] ?? 0);
        $title = $input['title'] ?? '';
        $platform = $input['platform'] ?? 'instagram';

        $prompt = "Schreibe eine professionelle {$platform}-Caption für diesen Content: '{$title}'. "
                . "Verwende passende Emojis und Hashtags. Antworte NUR mit der Caption, keine Erklärung.";

        $caption = $this->callAI($prompt, $webappId);

        if ($contentId) {
            $this->db->execute("UPDATE content_calendar SET content = ?, updated_at = NOW() WHERE id = ? AND webapp_id = ?", [$caption, $contentId, $webappId]);
        }

        Response::success(['caption' => $caption], 'Caption generiert.');
    }

    public function aiHashtags(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) Response::error('Keine WebApp.', 400);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $contentId = (int) ($input['content_id'] ?? 0);
        $title = $input['title'] ?? '';
        $platform = $input['platform'] ?? 'instagram';

        $prompt = "Generiere 15-20 relevante Hashtags für diesen {$platform}-Post: '{$title}'. "
                . "Mix aus populären (>1M) und Nischen-Hashtags (<100K). "
                . "Antworte NUR als JSON-Array von Strings: [\"#hashtag1\",\"#hashtag2\",...]. Keine Erklärung.";

        $result = $this->callAI($prompt, $webappId);
        $hashtags = json_decode($result, true);
        if (!is_array($hashtags)) {
            preg_match_all('/#[\w\däöüÄÖÜ]+/u', $result, $m);
            $hashtags = $m[0] ?? [];
        }

        if ($contentId && !empty($hashtags)) {
            $this->db->execute("UPDATE content_calendar SET hashtags = ?, updated_at = NOW() WHERE id = ? AND webapp_id = ?",
                [json_encode($hashtags), $contentId, $webappId]);
        }

        Response::success(['hashtags' => $hashtags], 'Hashtags generiert.');
    }

    private function formatItem(object $i): array
    {
        return [
            'id' => $i->id,
            'title' => $i->title,
            'content' => $i->content,
            'caption' => $i->content,
            'platform' => $i->platform,
            'post_type' => $i->post_type ?? null,
            'status' => $i->status,
            'scheduled_at' => $i->scheduled_at,
            'published_at' => $i->published_at ?? null,
            'media_urls' => json_decode($i->media_urls ?? '[]', true),
            'hashtags' => json_decode($i->hashtags ?? '[]', true),
            'ai_generated' => (bool) ($i->ai_generated ?? false),
            'notes' => $i->notes ?? null,
            'created_at' => $i->created_at,
        ];
    }

    private function callAI(string $prompt, int $webappId): string
    {
        $geminiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $webappId);
        if ($geminiKey) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}";
            $payload = json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]);
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => $payload, CURLOPT_TIMEOUT => 30]);
            $resp = curl_exec($ch);
            curl_close($ch);
            $data = json_decode($resp, true);
            $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
            if ($text) return trim($text);
        }

        $openaiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('openai', $webappId);
        if ($openaiKey) {
            $ch = curl_init('https://api.openai.com/v1/chat/completions');
            $payload = json_encode(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]], 'max_tokens' => 1000]);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer {$openaiKey}"], CURLOPT_POSTFIELDS => $payload, CURLOPT_TIMEOUT => 30]);
            $resp = curl_exec($ch);
            curl_close($ch);
            $data = json_decode($resp, true);
            return trim($data['choices'][0]['message']['content'] ?? '');
        }

        return '';
    }
}
