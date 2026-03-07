<?php
/**
 * glulando.de — RAG Image Controller v1.1
 * Bilder als Wissensquelle hochladen.
 * Vision-API (Gemini Flash → OpenAI Fallback) beschreibt das Bild → Text wird in Qdrant indexiert.
 * v1.1: Retry mit Backoff bei 429 + OpenAI Vision Fallback
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\RagService;
use Glulando\Services\IntegrationKeyHelper;

class RagImageController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function importImage(mixed $params = []): void
    {
        try {
            $webappId = $this->getWebappId();

            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                $this->json(['success' => false, 'message' => 'Keine Bilddatei hochgeladen'], 422);
                return;
            }

            $file = $_FILES['file'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

            if (!in_array($ext, $allowed)) {
                $this->json(['success' => false, 'message' => 'Nur JPG, PNG, WebP oder GIF erlaubt'], 422);
                return;
            }
            if ($file['size'] > 20 * 1024 * 1024) {
                $this->json(['success' => false, 'message' => 'Bild darf max. 20 MB groß sein'], 422);
                return;
            }

            $uploadDir = __DIR__ . '/../../storage/rag/images/' . $webappId;
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $safeName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $file['name']);
            $filePath = $uploadDir . '/' . $safeName;

            if (!move_uploaded_file($file['tmp_name'], $filePath)) {
                $this->json(['success' => false, 'message' => 'Datei konnte nicht gespeichert werden'], 500);
                return;
            }

            $title = trim($_POST['title'] ?? '') ?: pathinfo($file['name'], PATHINFO_FILENAME);

            // Vision-API: Gemini zuerst, bei 429 → OpenAI Fallback
            $description = $this->describeImage($filePath, $ext, $webappId);

            if (empty(trim($description))) {
                $this->json(['success' => false, 'message' => 'Bildbeschreibung konnte nicht generiert werden'], 500);
                return;
            }

            $rawText = "## Bild: {$title}\n\nTyp: Referenzbild / Screenshot\nDatei: {$safeName}\n\n### Beschreibung:\n{$description}";
            $hash = hash('sha256', $rawText);

            $sourceId = $this->db->insert(
                "INSERT INTO knowledge_sources (webapp_id, source_type, title, file_path, file_size, raw_text, content_hash, status) VALUES (?, 'image', ?, ?, ?, ?, ?, 'processing')",
                [$webappId, $title, $filePath, filesize($filePath) ?: 0, $rawText, $hash]
            );

            $rag = new RagService();
            $rag->reindexSource($webappId, $sourceId);
            $source = $rag->getSource($webappId, $sourceId);

            $this->json(['success' => true, 'message' => 'Bild importiert und indexiert', 'data' => $source], 201);

        } catch (\RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            error_log("RagImageController Error: " . $e->getMessage());
            $this->json(['success' => false, 'message' => 'Bild-Import fehlgeschlagen: ' . $e->getMessage()], 500);
        }
    }

    private function describeImage(string $filePath, string $ext, int $webappId): string
    {
        // 1. Gemini mit Retry
        try {
            return $this->describeWithGemini($filePath, $ext, $webappId);
        } catch (\RuntimeException $e) {
            error_log("Gemini Vision failed: " . $e->getMessage() . " — trying OpenAI fallback");
        }

        // 2. OpenAI Vision Fallback
        try {
            return $this->describeWithOpenAI($filePath, $ext, $webappId);
        } catch (\RuntimeException $e) {
            error_log("OpenAI Vision fallback also failed: " . $e->getMessage());
            throw new \RuntimeException('Bildbeschreibung fehlgeschlagen (Gemini + OpenAI). Bitte später erneut versuchen.');
        }
    }

    private function describeWithGemini(string $filePath, string $ext, int $webappId): string
    {
        $geminiKey = IntegrationKeyHelper::getKey('gemini', $webappId);
        if (!$geminiKey) throw new \RuntimeException('Gemini API-Key nicht konfiguriert');

        $imageData = base64_encode(file_get_contents($filePath));
        $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
        $mime = $mimeMap[$ext] ?? 'image/jpeg';

        $apiUrl = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}";
        $payload = json_encode([
            'contents' => [['parts' => [
                ['inline_data' => ['mime_type' => $mime, 'data' => $imageData]],
                ['text' => $this->getVisionPrompt()],
            ]]],
            'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 4096],
        ]);

        // Retry mit Backoff: 3 Versuche (2s, 5s Pause)
        $delays = [0, 2, 5];
        $lastCode = 0;
        foreach ($delays as $i => $delay) {
            if ($delay > 0) sleep($delay);

            $ch = curl_init($apiUrl);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 60,
            ]);
            $result = curl_exec($ch);
            $lastCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error) throw new \RuntimeException("Vision API cURL: {$error}");

            // Erfolg
            if ($lastCode >= 200 && $lastCode < 300) {
                $data = json_decode($result, true);
                $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
                if (!empty(trim($text))) return $text;
            }

            // Nur bei 429 retry, andere Fehler sofort werfen
            if ($lastCode !== 429) {
                throw new \RuntimeException("Gemini Vision HTTP {$lastCode}");
            }

            error_log("Gemini 429 — Retry " . ($i + 1) . "/3 nach {$delays[$i + 1] ?? '?'}s");
        }

        throw new \RuntimeException("Gemini Vision Rate Limit (429) nach 3 Versuchen");
    }

    private function describeWithOpenAI(string $filePath, string $ext, int $webappId): string
    {
        $openaiKey = IntegrationKeyHelper::getKey('openai', $webappId);
        if (!$openaiKey) throw new \RuntimeException('OpenAI API-Key nicht verfügbar für Fallback');

        $imageData = base64_encode(file_get_contents($filePath));
        $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
        $mime = $mimeMap[$ext] ?? 'image/jpeg';

        $payload = json_encode([
            'model' => 'gpt-4o-mini',
            'messages' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'image_url', 'image_url' => ['url' => "data:{$mime};base64,{$imageData}", 'detail' => 'high']],
                    ['type' => 'text', 'text' => $this->getVisionPrompt()],
                ],
            ]],
            'max_tokens' => 4096,
            'temperature' => 0.2,
        ]);

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $openaiKey],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
        ]);
        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode >= 400) throw new \RuntimeException("OpenAI Vision HTTP {$httpCode}");

        $data = json_decode($result, true);
        return $data['choices'][0]['message']['content'] ?? '';
    }

    private function getVisionPrompt(): string
    {
        return "Analysiere dieses Bild sehr detailliert auf Deutsch. Beschreibe:\n"
            . "1. Was genau ist auf dem Bild zu sehen? (Layout, Elemente, Farben, Text)\n"
            . "2. Wenn es ein Screenshot einer Webseite/App ist: Beschreibe die UI-Elemente, Navigation, Inhalte\n"
            . "3. Wenn es ein Produktbild/Cover ist: Beschreibe das Produkt, Design, Branding\n"
            . "4. Extrahiere sichtbaren Text wörtlich\n"
            . "5. Fasse die Kernaussage / den Zweck des Bildes zusammen\n\n"
            . "Sei sehr detailliert und präzise. Die Beschreibung wird als Wissensquelle für einen KI-Coaching-Agenten genutzt.";
    }

    private function getWebappId(): int
    {
        if (isset($GLOBALS['webapp_id'])) return (int)$GLOBALS['webapp_id'];
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) throw new \RuntimeException('Nicht autorisiert');
        $webapp = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) throw new \RuntimeException('Keine aktive WebApp gefunden');
        return (int)$webapp->id;
    }

    private function json(array $data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}
