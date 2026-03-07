<?php
/**
 * glulando.de — RAG Image Controller
 * Bilder als Wissensquelle hochladen.
 * Vision-API (Gemini Flash) beschreibt das Bild → Text wird in Qdrant indexiert.
 *
 * Endpoint: POST /api/v1/admin/rag/sources/image
 * Accepts: multipart/form-data (file + optional title)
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

    /**
     * POST /api/v1/admin/rag/sources/image
     * Upload: file (jpg/png/webp/gif), title (optional)
     */
    public function importImage(mixed $params = []): void
    {
        try {
            $webappId = $this->getWebappId();

            // Validierung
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

            // Datei speichern
            $uploadDir = __DIR__ . '/../../storage/rag/images/' . $webappId;
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $safeName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $file['name']);
            $filePath = $uploadDir . '/' . $safeName;

            if (!move_uploaded_file($file['tmp_name'], $filePath)) {
                $this->json(['success' => false, 'message' => 'Datei konnte nicht gespeichert werden'], 500);
                return;
            }

            $title = trim($_POST['title'] ?? '') ?: pathinfo($file['name'], PATHINFO_FILENAME);

            // Vision-API: Bild beschreiben lassen
            $description = $this->describeImageWithVision($filePath, $ext, $webappId);

            if (empty(trim($description))) {
                $this->json(['success' => false, 'message' => 'Bildbeschreibung konnte nicht generiert werden'], 500);
                return;
            }

            // Kontext-Text zusammenbauen
            $rawText = "## Bild: {$title}\n\n"
                     . "Typ: Referenzbild / Screenshot\n"
                     . "Datei: {$safeName}\n\n"
                     . "### Beschreibung:\n{$description}";

            $hash = hash('sha256', $rawText);

            // In DB einfügen
            $sourceId = $this->db->insert(
                "INSERT INTO knowledge_sources (webapp_id, source_type, title, file_path, file_size, raw_text, content_hash, status) VALUES (?, 'image', ?, ?, ?, ?, ?, 'processing')",
                [$webappId, $title, $filePath, filesize($filePath) ?: 0, $rawText, $hash]
            );

            // Über RagService indexieren (reindex liest raw_text aus DB)
            $rag = new RagService();
            $rag->reindexSource($webappId, $sourceId);

            $source = $rag->getSource($webappId, $sourceId);

            $this->json([
                'success' => true,
                'message' => 'Bild importiert und indexiert',
                'data' => $source,
            ], 201);

        } catch (\RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            error_log("RagImageController importImage Error: " . $e->getMessage());
            $this->json(['success' => false, 'message' => 'Bild-Import fehlgeschlagen: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Gemini Flash Vision: Bild analysieren und beschreiben
     */
    private function describeImageWithVision(string $filePath, string $ext, int $webappId): string
    {
        $geminiKey = IntegrationKeyHelper::getKey('gemini', $webappId);
        if (!$geminiKey) {
            throw new \RuntimeException('Gemini API-Key nicht konfiguriert');
        }

        $imageData = base64_encode(file_get_contents($filePath));
        $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
        $mime = $mimeMap[$ext] ?? 'image/jpeg';

        $apiUrl = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}";

        $payload = [
            'contents' => [[
                'parts' => [
                    ['inline_data' => ['mime_type' => $mime, 'data' => $imageData]],
                    ['text' => "Analysiere dieses Bild sehr detailliert auf Deutsch. Beschreibe:\n"
                        . "1. Was genau ist auf dem Bild zu sehen? (Layout, Elemente, Farben, Text)\n"
                        . "2. Wenn es ein Screenshot einer Webseite/App ist: Beschreibe die UI-Elemente, Navigation, Inhalte\n"
                        . "3. Wenn es ein Produktbild/Cover ist: Beschreibe das Produkt, Design, Branding\n"
                        . "4. Extrahiere sichtbaren Text wörtlich\n"
                        . "5. Fasse die Kernaussage / den Zweck des Bildes zusammen\n\n"
                        . "Sei sehr detailliert und präzise. Die Beschreibung wird als Wissensquelle für einen KI-Coaching-Agenten genutzt."],
                ],
            ]],
            'generationConfig' => [
                'temperature' => 0.2,
                'maxOutputTokens' => 4096,
            ],
        ];

        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
        ]);

        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \RuntimeException("Vision API Fehler: {$error}");
        }
        if ($httpCode >= 400) {
            throw new \RuntimeException("Vision API HTTP {$httpCode}");
        }

        $data = json_decode($result, true);
        return $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
    }

    // ─── Helper ───────────────────────────────────────

    private function getWebappId(): int
    {
        if (isset($GLOBALS['webapp_id'])) {
            return (int)$GLOBALS['webapp_id'];
        }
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
