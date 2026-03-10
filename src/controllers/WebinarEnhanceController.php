<?php
/**
 * glulando.de — Webinar Enhance Controller v1.0
 * KI-Add-ons fuer den manuellen Webinar-Editor
 * 
 * Endpunkte:
 * - POST /admin/webinars/{id}/enhance/description   → KI-Beschreibung (1 Cr)
 * - POST /admin/webinars/{id}/enhance/thumbnail      → KI-Thumbnail (3 Cr)
 * - POST /admin/webinars/{id}/enhance/fakechats       → Fake-Chats (2 Cr)
 * - POST /admin/webinars/{id}/enhance/cta             → CTA-Texte (1 Cr)
 * - POST /admin/webinars/{id}/enhance/scarcity        → Scarcity-Texte (1 Cr)
 * - POST /admin/webinars/{id}/enhance/all             → Alles auf einmal (8 Cr)
 * - POST /admin/webinars/{id}/clone-enhance           → Klonen + KI (2 Cr)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Helpers\IntegrationKeyHelper;

class WebinarEnhanceController
{
    private Database $db;
    private CreditService $credits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    public function description(string $id = ''): void
    {
        $webinar = $this->loadWebinar((int)$id);
        $webappId = $GLOBALS['webapp_id'];
        $this->requireCredits($webappId, 'webinar_description_generate');

        $prompt = "Schreibe eine ansprechende Webinar-Beschreibung (2-3 Saetze, deutsch) fuer: \"{$webinar->title}\". "
            . "Stil: professionell, neugierig machend, mit Nutzenversprechen.";

        $result = $this->callLLM($prompt, $webappId);
        $this->credits->deductWebapp($webappId, 'webinar_description_generate', "KI-Beschreibung: {$webinar->title}");

        $this->db->execute("UPDATE webinars SET description = ? WHERE id = ?", [$result, $webinar->id]);
        Response::success(['description' => $result, 'credits_used' => $this->credits->getCost('webinar_description_generate', $webappId)]);
    }

    public function cta(string $id = ''): void
    {
        $webinar = $this->loadWebinar((int)$id);
        $webappId = $GLOBALS['webapp_id'];
        $this->requireCredits($webappId, 'webinar_cta_generate');

        $prompt = "Generiere fuer das Webinar \"{$webinar->title}\" auf Deutsch:\n"
            . "1. cta_text: Ein dringlicher CTA-Satz (max 60 Zeichen)\n"
            . "2. cta_button_text: Button-Text (max 25 Zeichen)\n"
            . "3. offer_title: Angebotstitel (max 50 Zeichen)\n"
            . "Antwort NUR als JSON: {\"cta_text\":\"\",\"cta_button_text\":\"\",\"offer_title\":\"\"}";

        $raw = $this->callLLM($prompt, $webappId);
        $data = $this->parseJson($raw);
        $this->credits->deductWebapp($webappId, 'webinar_cta_generate', "KI-CTA: {$webinar->title}");

        $updates = [];
        if (!empty($data['cta_text'])) { $updates['cta_text'] = $data['cta_text']; }
        if (!empty($data['cta_button_text'])) { $updates['cta_button_text'] = $data['cta_button_text']; }
        if (!empty($data['offer_title'])) { $updates['offer_title'] = $data['offer_title']; }
        $this->updateWebinar($webinar->id, $updates);

        Response::success($data);
    }

    public function scarcity(string $id = ''): void
    {
        $webinar = $this->loadWebinar((int)$id);
        $webappId = $GLOBALS['webapp_id'];
        $this->requireCredits($webappId, 'webinar_scarcity_generate');

        $prompt = "Generiere fuer Webinar \"{$webinar->title}\" einen kurzen Scarcity-Text auf Deutsch (max 80 Zeichen). "
            . "Beispiel: 'Nur noch 7 Plaetze frei — Anmeldung schliesst in 10 Minuten'. "
            . "Antwort NUR als JSON: {\"scarcity_text\":\"\"}";

        $raw = $this->callLLM($prompt, $webappId);
        $data = $this->parseJson($raw);
        $this->credits->deductWebapp($webappId, 'webinar_scarcity_generate', "KI-Scarcity: {$webinar->title}");

        if (!empty($data['scarcity_text'])) {
            $this->db->execute("UPDATE webinars SET scarcity_text = ? WHERE id = ?", [$data['scarcity_text'], $webinar->id]);
        }
        Response::success($data);
    }

    public function fakechats(string $id = ''): void
    {
        $webinar = $this->loadWebinar((int)$id);
        $webappId = $GLOBALS['webapp_id'];
        $this->requireCredits($webappId, 'webinar_fakechats_generate');

        $duration = (int)($webinar->duration_minutes ?: 60);
        $prompt = "Generiere 15 realistische Chat-Nachrichten fuer ein {$duration}-Minuten Webinar \"{$webinar->title}\" (deutsch). "
            . "Verteile sie zeitlich ueber das Webinar. Mix aus Begeisterung, Fragen und Emojis. "
            . "Antwort NUR als JSON-Array: [{\"name\":\"...\",\"message\":\"...\",\"show_at_second\":0}, ...]";

        $raw = $this->callLLM($prompt, $webappId);
        $chats = $this->parseJson($raw);
        if (!is_array($chats)) { Response::error('KI-Antwort ungueltig', 500); return; }

        $this->credits->deductWebapp($webappId, 'webinar_fakechats_generate', "KI-Chats: {$webinar->title}");

        $this->db->execute("DELETE FROM webinar_fake_chats WHERE webinar_id = ? AND webapp_id = ?", [$webinar->id, $webappId]);
        $count = 0;
        foreach ($chats as $c) {
            if (empty($c['name']) || empty($c['message'])) continue;
            $this->db->insert(
                "INSERT INTO webinar_fake_chats (webinar_id, webapp_id, name, message, show_at_second) VALUES (?, ?, ?, ?, ?)",
                [$webinar->id, $webappId, $c['name'], $c['message'], (int)($c['show_at_second'] ?? 0)]
            );
            $count++;
        }
        Response::success(['chats' => $chats, 'count' => $count]);
    }

    public function thumbnail(string $id = ''): void
    {
        $webinar = $this->loadWebinar((int)$id);
        $webappId = $GLOBALS['webapp_id'];
        $this->requireCredits($webappId, 'webinar_thumbnail_generate');

        $apiKey = IntegrationKeyHelper::getKey('fal_ai', $webappId);
        if (!$apiKey) { Response::error('fal.ai API-Key nicht konfiguriert.', 503); return; }

        $imgPrompt = "Professional webinar thumbnail, modern design, text overlay area, topic: {$webinar->title}, 16:9 aspect ratio, clean corporate style";
        $imageUrl = $this->callFalAi($apiKey, $imgPrompt);
        if (!$imageUrl) { Response::error('Bild-Generierung fehlgeschlagen.', 500); return; }

        $this->credits->deductWebapp($webappId, 'webinar_thumbnail_generate', "KI-Thumbnail: {$webinar->title}");
        $this->db->execute("UPDATE webinars SET thumbnail_url = ? WHERE id = ?", [$imageUrl, $webinar->id]);

        Response::success(['thumbnail_url' => $imageUrl]);
    }

    public function enhanceAll(string $id = ''): void
    {
        $webinar = $this->loadWebinar((int)$id);
        $webappId = $GLOBALS['webapp_id'];
        $this->requireCredits($webappId, 'webinar_enhance_all');

        $prompt = "Du bist ein Webinar-Marketing-Experte. Fuer das Webinar \"{$webinar->title}\" ({$webinar->duration_minutes} Min), generiere auf Deutsch:\n"
            . "1. description: Ansprechende Beschreibung (2-3 Saetze)\n"
            . "2. cta_text: Dringlicher CTA-Satz (max 60 Zeichen)\n"
            . "3. cta_button_text: Button-Text (max 25 Zeichen)\n"
            . "4. offer_title: Angebotstitel (max 50 Zeichen)\n"
            . "5. scarcity_text: Scarcity-Text (max 80 Zeichen)\n"
            . "Antwort NUR als JSON.";

        $raw = $this->callLLM($prompt, $webappId);
        $data = $this->parseJson($raw);
        $this->credits->deductWebapp($webappId, 'webinar_enhance_all', "KI-Aufhuebschen: {$webinar->title}");

        $updates = [];
        foreach (['description', 'cta_text', 'cta_button_text', 'offer_title', 'scarcity_text'] as $f) {
            if (!empty($data[$f])) $updates[$f] = $data[$f];
        }
        $this->updateWebinar($webinar->id, $updates);

        Response::success($data);
    }

    public function cloneEnhance(string $id = ''): void
    {
        $webinar = $this->loadWebinar((int)$id);
        $webappId = $GLOBALS['webapp_id'];
        $this->requireCredits($webappId, 'webinar_clone_enhance');

        $prompt = "Optimiere fuer Webinar \"{$webinar->title}\" auf Deutsch:\n"
            . "1. title: Verbesserter Titel (klarer Nutzen, max 80 Zeichen)\n"
            . "2. description: Neue Beschreibung (2-3 Saetze)\n"
            . "3. cta_text: CTA-Satz (max 60 Zeichen)\n"
            . "Antwort NUR als JSON.";

        $raw = $this->callLLM($prompt, $webappId);
        $data = $this->parseJson($raw);

        $newTitle = $data['title'] ?? "{$webinar->title} (Kopie)";
        $newDesc = $data['description'] ?? $webinar->description;
        $newCta = $data['cta_text'] ?? $webinar->cta_text;

        $newId = $this->db->insert(
            "INSERT INTO webinars (webapp_id, title, description, thumbnail_url, video_url, duration_minutes, status, type,
             chat_enabled, fake_viewer_count, cta_timestamp, cta_text, cta_button_text, cta_url,
             offer_timestamp, offer_title, offer_price, offer_url, exit_popup_enabled, exit_popup_text,
             replay_available, registration_required, created_at)
             SELECT webapp_id, ?, ?, thumbnail_url, video_url, duration_minutes, 'upcoming', type,
             chat_enabled, fake_viewer_count, cta_timestamp, ?, cta_button_text, cta_url,
             offer_timestamp, offer_title, offer_price, offer_url, exit_popup_enabled, exit_popup_text,
             replay_available, registration_required, NOW()
             FROM webinars WHERE id = ?",
            [$newTitle, $newDesc, $newCta, $webinar->id]
        );

        $this->credits->deductWebapp($webappId, 'webinar_clone_enhance', "Klon+KI: {$webinar->title}");
        Response::success(['id' => $newId, 'title' => $newTitle, 'description' => $newDesc]);
    }

    // ─── Helpers ────────────────────────────────────────

    private function loadWebinar(int $id): object
    {
        $webappId = $GLOBALS['webapp_id'];
        $w = $this->db->queryOne("SELECT * FROM webinars WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); exit; }
        return $w;
    }

    private function requireCredits(int $webappId, string $featureKey): void
    {
        $cost = $this->credits->getCost($featureKey, $webappId);
        if (!$this->credits->webappHasCredits($webappId, $cost)) {
            Response::error("Nicht genug Credits. Benötigt: {$cost}", 402); exit;
        }
    }

    private function updateWebinar(int $id, array $data): void
    {
        if (empty($data)) return;
        $sets = []; $vals = [];
        foreach ($data as $k => $v) { $sets[] = "{$k} = ?"; $vals[] = $v; }
        $vals[] = $id;
        $this->db->execute("UPDATE webinars SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
    }

    private function callLLM(string $prompt, int $webappId): string
    {
        $apiKey = IntegrationKeyHelper::getKey('gemini', $webappId)
            ?: IntegrationKeyHelper::getKey('openai', $webappId);
        if (!$apiKey) { Response::error('Kein LLM API-Key konfiguriert.', 503); exit; }

        $isGemini = str_starts_with($apiKey, 'AI');
        if ($isGemini) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}";
            $body = json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]);
            $resp = $this->httpPost($url, $body, ['Content-Type: application/json']);
            $json = json_decode($resp, true);
            return $json['candidates'][0]['content']['parts'][0]['text'] ?? '';
        }

        $url = 'https://api.openai.com/v1/chat/completions';
        $body = json_encode(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]], 'temperature' => 0.7]);
        $resp = $this->httpPost($url, $body, ['Content-Type: application/json', "Authorization: Bearer {$apiKey}"]);
        $json = json_decode($resp, true);
        return $json['choices'][0]['message']['content'] ?? '';
    }

    private function callFalAi(string $apiKey, string $prompt): ?string
    {
        $url = 'https://fal.run/fal-ai/flux/schnell';
        $body = json_encode(['prompt' => $prompt, 'image_size' => 'landscape_16_9', 'num_images' => 1]);
        $resp = $this->httpPost($url, $body, ['Content-Type: application/json', "Authorization: Key {$apiKey}"]);
        $json = json_decode($resp, true);
        return $json['images'][0]['url'] ?? null;
    }

    private function httpPost(string $url, string $body, array $headers): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
        $resp = curl_exec($ch);
        curl_close($ch);
        return $resp ?: '';
    }

    private function parseJson(string $raw): array
    {
        $clean = preg_replace('/```json?\s*|```/', '', trim($raw));
        return json_decode($clean, true) ?: [];
    }
}
