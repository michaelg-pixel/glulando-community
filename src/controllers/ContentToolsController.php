<?php
/**
 * glulando.de — Content Tools Controller v1.0
 * Caption Templates, Brand Kit, Content Score, Repost
 * REGEL: < 400 Zeilen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Helpers\IntegrationKeyHelper;
use Glulando\Helpers\CreditHelper;

class ContentToolsController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }
    private function wid(): int { return (int)($GLOBALS['webapp_id'] ?? 0); }

    // ═══ CAPTION TEMPLATES ═══

    public function listCaptions(array $params = []): void
    {
        $wid = $this->wid();
        $limit = min((int)($_GET['limit'] ?? 50), 100);
        $platform = trim($_GET['platform'] ?? '');
        $where = 'webapp_id = ?'; $binds = [$wid];
        if ($platform && $platform !== 'all') { $where .= ' AND (platform = ? OR platform = "all")'; $binds[] = $platform; }
        $rows = $this->db->query("SELECT * FROM content_caption_templates WHERE {$where} ORDER BY usage_count DESC, created_at DESC LIMIT {$limit}", $binds);
        foreach ($rows as &$r) { $r->hashtags = json_decode($r->hashtags ?? '[]', true); }
        Response::success(['templates' => $rows ?: []]);
    }

    public function createCaption(array $params = []): void
    {
        $wid = $this->wid();
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $name = trim($data['name'] ?? '');
        $text = trim($data['template_text'] ?? '');
        if (!$name || !$text) { Response::error('Name + Vorlage noetig.', 422); return; }
        $this->db->insert(
            "INSERT INTO content_caption_templates (webapp_id, name, category, template_text, hashtags, platform) VALUES (?, ?, ?, ?, ?, ?)",
            [$wid, $name, $data['category'] ?? 'caption', $text, json_encode($data['hashtags'] ?? []), $data['platform'] ?? 'all']
        );
        Response::success(['id' => $this->db->lastInsertId ?? 0], 'Erstellt.');
    }

    public function updateCaption(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $sets = []; $binds = [];
        foreach (['name', 'template_text', 'category', 'platform'] as $f) {
            if (isset($data[$f])) { $sets[] = "{$f} = ?"; $binds[] = $data[$f]; }
        }
        if (isset($data['hashtags'])) { $sets[] = 'hashtags = ?'; $binds[] = json_encode($data['hashtags']); }
        if (empty($sets)) { Response::error('Nichts zu aendern.', 422); return; }
        $binds[] = $id; $binds[] = $this->wid();
        $this->db->execute("UPDATE content_caption_templates SET " . implode(',', $sets) . " WHERE id = ? AND webapp_id = ?", $binds);
        Response::success(null, 'Aktualisiert.');
    }

    public function deleteCaption(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $this->db->execute("DELETE FROM content_caption_templates WHERE id = ? AND webapp_id = ?", [$id, $this->wid()]);
        Response::success(null, 'Geloescht.');
    }

    public function useCaption(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $this->db->execute("UPDATE content_caption_templates SET usage_count = usage_count + 1 WHERE id = ? AND webapp_id = ?", [$id, $this->wid()]);
        Response::success(null);
    }

    public function generateCaptions(array $params = []): void
    {
        $wid = $this->wid();
        if (!CreditHelper::check($wid, 1)) { Response::error('Nicht genug Credits.', 402); return; }
        $apiKey = IntegrationKeyHelper::getKey($wid, 'gemini') ?: IntegrationKeyHelper::getKey($wid, 'openai');
        if (!$apiKey) { Response::error('Kein KI-API-Key.', 422); return; }
        $webapp = $this->db->queryOne("SELECT niche, name FROM webapps WHERE id = ?", [$wid]);
        $niche = $webapp->niche ?? 'Online-Business';

        $prompt = "Erstelle 5 Caption-Vorlagen fuer die Nische '{$niche}'. Antworte NUR als JSON-Array:
[{\"name\":\"Hook-Vorlage\",\"category\":\"hook\",\"template_text\":\"Text mit {thema} Platzhalter\",\"hashtags\":[\"#tag1\"]}]
Kategorien: hook, cta, caption, full. Deutsch, kreativ, verschiedene Stile.";

        $result = $this->callAi($apiKey, $prompt);
        $templates = is_array($result) ? $result : [];
        $count = 0;
        foreach ($templates as $t) {
            if (empty($t['name']) || empty($t['template_text'])) continue;
            $this->db->insert(
                "INSERT INTO content_caption_templates (webapp_id, name, category, template_text, hashtags, platform) VALUES (?, ?, ?, ?, ?, 'all')",
                [$wid, $t['name'], $t['category'] ?? 'caption', $t['template_text'], json_encode($t['hashtags'] ?? [])]
            );
            $count++;
        }
        CreditHelper::deduct($wid, 1, 'caption_templates_generate', $count . ' Vorlagen generiert');
        Response::success(['generated' => $count]);
    }

    // ═══ BRAND KIT ═══

    public function getBrandKit(array $params = []): void
    {
        $wid = $this->wid();
        $kit = $this->db->queryOne("SELECT * FROM content_brand_kit WHERE webapp_id = ?", [$wid]);
        if ($kit && isset($kit->brand_colors)) $kit->brand_colors = json_decode($kit->brand_colors, true);
        if (!$kit) {
            $webapp = $this->db->queryOne("SELECT primary_color, secondary_color, accent_color, font_family, logo_url FROM webapps WHERE id = ?", [$wid]);
            $kit = (object)[
                'brand_colors' => ['primary' => $webapp->primary_color ?? '#1E40AF', 'secondary' => $webapp->secondary_color ?? '#6B7280', 'accent' => $webapp->accent_color ?? '#F59E0B'],
                'font_headline' => $webapp->font_family ?? 'Inter', 'font_body' => 'Inter',
                'logo_url' => $webapp->logo_url ?? '', 'logo_position' => 'bottom-right', 'logo_opacity' => 0.8,
                'watermark_enabled' => 0, 'watermark_text' => '', 'default_text_color' => '#FFFFFF',
                'default_bg_overlay' => '#000000', 'style_preset' => 'modern',
            ];
        }
        Response::success(['brand_kit' => $kit]);
    }

    public function saveBrandKit(array $params = []): void
    {
        $wid = $this->wid();
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $exists = $this->db->queryOne("SELECT id FROM content_brand_kit WHERE webapp_id = ?", [$wid]);
        $colors = json_encode($data['brand_colors'] ?? []);

        if ($exists) {
            $this->db->execute("UPDATE content_brand_kit SET brand_colors=?, font_headline=?, font_body=?, logo_url=?, logo_position=?, logo_opacity=?, watermark_enabled=?, watermark_text=?, default_text_color=?, default_bg_overlay=?, style_preset=? WHERE webapp_id=?",
                [$colors, $data['font_headline']??'Inter', $data['font_body']??'Inter', $data['logo_url']??'', $data['logo_position']??'bottom-right',
                 $data['logo_opacity']??0.8, $data['watermark_enabled']??0, $data['watermark_text']??'',
                 $data['default_text_color']??'#FFFFFF', $data['default_bg_overlay']??'#000000', $data['style_preset']??'modern', $wid]);
        } else {
            $this->db->insert("INSERT INTO content_brand_kit (webapp_id, brand_colors, font_headline, font_body, logo_url, logo_position, logo_opacity, watermark_enabled, watermark_text, default_text_color, default_bg_overlay, style_preset) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
                [$wid, $colors, $data['font_headline']??'Inter', $data['font_body']??'Inter', $data['logo_url']??'', $data['logo_position']??'bottom-right',
                 $data['logo_opacity']??0.8, $data['watermark_enabled']??0, $data['watermark_text']??'',
                 $data['default_text_color']??'#FFFFFF', $data['default_bg_overlay']??'#000000', $data['style_preset']??'modern']);
        }
        Response::success(null, 'Brand Kit gespeichert.');
    }

    // ═══ CONTENT SCORE ═══

    public function score(array $params = []): void
    {
        $wid = $this->wid();
        if (!CreditHelper::check($wid, 1)) { Response::error('Nicht genug Credits.', 402); return; }
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $apiKey = IntegrationKeyHelper::getKey($wid, 'gemini') ?: IntegrationKeyHelper::getKey($wid, 'openai');
        if (!$apiKey) { Response::error('Kein KI-API-Key.', 422); return; }

        $prompt = "Bewerte diesen Social-Media Post fuer {$data['platform']}:
Titel: {$data['title']}
Caption: {$data['caption']}
Hashtags: " . implode(' ', $data['hashtags'] ?? []) . "

Antworte NUR als JSON:
{\"score\":{\"total\":75,\"hook\":80,\"readability\":70,\"cta\":65,\"hashtags\":80,\"engagement\":75},
\"improvements\":[{\"title\":\"Hook verbessern\",\"suggestion\":\"Starte mit einer Frage\",\"priority\":\"high\"}],
\"improved_caption\":\"Optimierte Version der Caption\"}
Bewerte streng aber fair, 0-100. Deutsch.";

        $result = $this->callAi($apiKey, $prompt);
        CreditHelper::deduct($wid, 1, 'content_score', $data['title'] ?? 'Score');
        Response::success($result);
    }

    // ═══ REPOST ═══

    public function repost(array $params = []): void
    {
        $wid = $this->wid();
        if (!CreditHelper::check($wid, 1)) { Response::error('Nicht genug Credits.', 402); return; }
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $contentId = (int)($data['content_id'] ?? 0);
        $targetPlatform = trim($data['target_platform'] ?? '');
        if (!$contentId || !$targetPlatform) { Response::error('content_id + target_platform noetig.', 422); return; }

        $item = $this->db->queryOne("SELECT * FROM content_calendar WHERE id = ? AND webapp_id = ?", [$contentId, $wid]);
        if (!$item) { Response::error('Content nicht gefunden.', 404); return; }

        $apiKey = IntegrationKeyHelper::getKey($wid, 'gemini') ?: IntegrationKeyHelper::getKey($wid, 'openai');
        if (!$apiKey) { Response::error('Kein KI-API-Key.', 422); return; }

        $tones = ['instagram'=>'Locker, Emojis, Hashtags','linkedin'=>'Professionell, Business','tiktok'=>'Gen-Z, kurz, catchy','facebook'=>'Community, Fragen','twitter'=>'Knapp, max 280 Zeichen','youtube'=>'SEO-optimiert, Beschreibung'];
        $tone = $tones[$targetPlatform] ?? 'passend fuer ' . $targetPlatform;

        $prompt = "Formatiere diesen {$item->platform}-Post fuer {$targetPlatform} um.
Original-Titel: {$item->title}
Original-Caption: {$item->content}
Zielton: {$tone}

Antworte NUR als JSON:
{\"caption\":\"Neue Caption\",\"hashtags\":[\"#tag1\"],\"title\":\"Neuer Titel\"}
Deutsch, plattformgerecht, gleicher Inhalt aber anderer Stil.";

        $result = $this->callAi($apiKey, $prompt);
        CreditHelper::deduct($wid, 1, 'content_repost', $item->title . ' → ' . $targetPlatform);
        Response::success(['new_content' => $result, 'credits_used' => 1]);
    }

    // ═══ HELPER ═══

    private function callAi(string $apiKey, string $prompt): array
    {
        $isGemini = strlen($apiKey) > 30 && !str_starts_with($apiKey, 'sk-');
        if ($isGemini) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}";
            $payload = ['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['temperature' => 0.6, 'maxOutputTokens' => 1000]];
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload)]);
            $resp = curl_exec($ch); curl_close($ch);
            $r = json_decode($resp, true);
            $text = $r['candidates'][0]['content']['parts'][0]['text'] ?? '';
        } else {
            $url = 'https://api.openai.com/v1/chat/completions';
            $payload = ['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]], 'max_tokens' => 1000];
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey], CURLOPT_POSTFIELDS => json_encode($payload)]);
            $resp = curl_exec($ch); curl_close($ch);
            $r = json_decode($resp, true);
            $text = $r['choices'][0]['message']['content'] ?? '';
        }
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/', $text, $m)) $text = trim($m[1]);
        $parsed = json_decode($text, true);
        return is_array($parsed) ? $parsed : ['error' => 'Parse error', 'raw' => substr($text, 0, 200)];
    }
}
