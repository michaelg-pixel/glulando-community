<?php
/**
 * glulando.de — RAG Controller
 * Admin-Endpoints für Wissensdatenbank-Verwaltung.
 * 
 * Alle Endpoints erfordern Admin-Rolle + webapp_id.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\RagService;

class RagController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // GET /api/v1/admin/rag/stats — Dashboard-Statistiken
    // ═══════════════════════════════════════════════════════════

    public function stats(array $params): void
    {
        try {
            $webappId = $this->getWebappId($params);
            $rag = new RagService();
            $stats = $rag->getStats($webappId);

            $this->json(['success' => true, 'data' => $stats]);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // GET /api/v1/admin/rag/sources — Alle Quellen auflisten
    // ═══════════════════════════════════════════════════════════

    public function listSources(array $params): void
    {
        try {
            $webappId = $this->getWebappId($params);
            $status = $_GET['status'] ?? '';
            
            $rag = new RagService();
            $sources = $rag->getSources($webappId, $status);

            $this->json(['success' => true, 'data' => $sources]);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // POST /api/v1/admin/rag/sources/text — Text importieren
    // ═══════════════════════════════════════════════════════════

    public function importText(array $params): void
    {
        try {
            $webappId = $this->getWebappId($params);
            $input = $this->getJsonInput();

            if (empty($input['title'])) {
                $this->error('Titel ist erforderlich', 422);
                return;
            }
            if (empty($input['text'])) {
                $this->error('Text ist erforderlich', 422);
                return;
            }
            if (mb_strlen($input['text']) < 50) {
                $this->error('Text muss mindestens 50 Zeichen lang sein', 422);
                return;
            }

            $rag = new RagService();
            $sourceId = $rag->ingestText($webappId, $input['title'], $input['text']);

            $source = $rag->getSource($webappId, $sourceId);
            $this->json(['success' => true, 'message' => 'Text importiert und indexiert', 'data' => $source], 201);

        } catch (\RuntimeException $e) {
            $this->error($e->getMessage(), 400);
        } catch (\Exception $e) {
            error_log("RagController importText Error: " . $e->getMessage());
            $this->error('Import fehlgeschlagen: ' . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // POST /api/v1/admin/rag/sources/pdf — PDF hochladen
    // ═══════════════════════════════════════════════════════════

    public function importPdf(array $params): void
    {
        try {
            $webappId = $this->getWebappId($params);

            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                $this->error('Keine PDF-Datei hochgeladen', 422);
                return;
            }

            $file = $_FILES['file'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if ($ext !== 'pdf') {
                $this->error('Nur PDF-Dateien erlaubt', 422);
                return;
            }

            // Max 50 MB
            if ($file['size'] > 50 * 1024 * 1024) {
                $this->error('PDF darf max. 50 MB groß sein', 422);
                return;
            }

            $title = $_POST['title'] ?? pathinfo($file['name'], PATHINFO_FILENAME);
            
            // Datei speichern
            $uploadDir = __DIR__ . '/../../storage/rag/pdf/' . $webappId;
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            
            $fileName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $file['name']);
            $filePath = $uploadDir . '/' . $fileName;
            
            if (!move_uploaded_file($file['tmp_name'], $filePath)) {
                $this->error('Datei konnte nicht gespeichert werden');
                return;
            }

            $rag = new RagService();
            $sourceId = $rag->ingestPdf($webappId, $title, $filePath);

            $source = $rag->getSource($webappId, $sourceId);
            $this->json(['success' => true, 'message' => 'PDF importiert und indexiert', 'data' => $source], 201);

        } catch (\RuntimeException $e) {
            $this->error($e->getMessage(), 400);
        } catch (\Exception $e) {
            error_log("RagController importPdf Error: " . $e->getMessage());
            $this->error('PDF-Import fehlgeschlagen: ' . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // POST /api/v1/admin/rag/sources/youtube — YouTube importieren
    // ═══════════════════════════════════════════════════════════

    public function importYouTube(array $params): void
    {
        try {
            $webappId = $this->getWebappId($params);
            $input = $this->getJsonInput();

            if (empty($input['url'])) {
                $this->error('YouTube-URL ist erforderlich', 422);
                return;
            }

            // URL validieren
            $url = $input['url'];
            if (!preg_match('/^https?:\/\/(www\.)?(youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/shorts\/)/', $url)) {
                $this->error('Ungültige YouTube-URL', 422);
                return;
            }

            $title = $input['title'] ?? '';

            $rag = new RagService();
            $sourceId = $rag->ingestYouTube($webappId, $url, $title);

            $source = $rag->getSource($webappId, $sourceId);
            $this->json(['success' => true, 'message' => 'YouTube-Video wird verarbeitet', 'data' => $source], 201);

        } catch (\RuntimeException $e) {
            $this->error($e->getMessage(), 400);
        } catch (\Exception $e) {
            error_log("RagController importYouTube Error: " . $e->getMessage());
            $this->error('YouTube-Import fehlgeschlagen: ' . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // POST /api/v1/admin/rag/sources/url — Website-URL importieren
    // ═══════════════════════════════════════════════════════════

    public function importUrl(array $params): void
    {
        try {
            $webappId = $this->getWebappId($params);
            $input = $this->getJsonInput();

            if (empty($input['url'])) {
                $this->error('URL ist erforderlich', 422);
                return;
            }

            $url = $input['url'];
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                $this->error('Ungültige URL', 422);
                return;
            }

            $title = $input['title'] ?? '';

            $rag = new RagService();
            $sourceId = $rag->ingestUrl($webappId, $url, $title);

            $source = $rag->getSource($webappId, $sourceId);
            $this->json(['success' => true, 'message' => 'URL importiert und indexiert', 'data' => $source], 201);

        } catch (\RuntimeException $e) {
            $this->error($e->getMessage(), 400);
        } catch (\Exception $e) {
            error_log("RagController importUrl Error: " . $e->getMessage());
            $this->error('URL-Import fehlgeschlagen: ' . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // DELETE /api/v1/admin/rag/sources/{id} — Quelle löschen
    // ═══════════════════════════════════════════════════════════

    public function deleteSource(array $params): void
    {
        try {
            $webappId = $this->getWebappId($params);
            $sourceId = (int)($params['id'] ?? 0);

            if (!$sourceId) {
                $this->error('Source-ID fehlt', 422);
                return;
            }

            $rag = new RagService();
            $source = $rag->getSource($webappId, $sourceId);
            if (!$source) {
                $this->error('Quelle nicht gefunden', 404);
                return;
            }

            $rag->deleteSource($webappId, $sourceId);
            $this->json(['success' => true, 'message' => "Quelle '{$source->title}' gelöscht"]);

        } catch (\Exception $e) {
            $this->error('Löschen fehlgeschlagen: ' . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // POST /api/v1/admin/rag/sources/{id}/reindex — Neu indexieren
    // ═══════════════════════════════════════════════════════════

    public function reindexSource(array $params): void
    {
        try {
            $webappId = $this->getWebappId($params);
            $sourceId = (int)($params['id'] ?? 0);

            if (!$sourceId) {
                $this->error('Source-ID fehlt', 422);
                return;
            }

            $rag = new RagService();
            $success = $rag->reindexSource($webappId, $sourceId);

            if (!$success) {
                $this->error('Quelle nicht gefunden oder kein Rohtext vorhanden', 404);
                return;
            }

            $source = $rag->getSource($webappId, $sourceId);
            $this->json(['success' => true, 'message' => 'Quelle neu indexiert', 'data' => $source]);

        } catch (\Exception $e) {
            $this->error('Neu-Indexierung fehlgeschlagen: ' . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // GET /api/v1/admin/rag/settings — Einstellungen lesen
    // ═══════════════════════════════════════════════════════════

    public function getSettings(array $params): void
    {
        try {
            $webappId = $this->getWebappId($params);
            $rag = new RagService();
            $settings = $rag->getRagSettings($webappId);

            if (!$settings) {
                $settings = (object)[
                    'rag_enabled' => true,
                    'top_k' => 5,
                    'similarity_threshold' => 0.70,
                    'chunk_size' => 500,
                    'chunk_overlap' => 50,
                    'max_sources' => 100,
                ];
            }

            $this->json(['success' => true, 'data' => $settings]);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // PATCH /api/v1/admin/rag/settings — Einstellungen ändern
    // ═══════════════════════════════════════════════════════════

    public function updateSettings(array $params): void
    {
        try {
            $webappId = $this->getWebappId($params);
            $input = $this->getJsonInput();

            $rag = new RagService();
            $rag->updateRagSettings($webappId, $input);

            $settings = $rag->getRagSettings($webappId);
            $this->json(['success' => true, 'message' => 'Einstellungen gespeichert', 'data' => $settings]);

        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // HELPER
    // ═══════════════════════════════════════════════════════════

    private function getWebappId(array $params): int
    {
        // Konsistent mit allen anderen Admin-Controllern: $GLOBALS['webapp_id'] nutzen
        $webappId = (int)($GLOBALS['webapp_id'] ?? $params['webapp_id'] ?? $params['webappId'] ?? 0);
        if (!$webappId) {
            throw new \RuntimeException('webapp_id fehlt');
        }
        return $webappId;
    }

    private function getJsonInput(): array
    {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    private function json(array $data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    private function error(string $message, int $code = 500): void
    {
        $this->json(['success' => false, 'message' => $message], $code);
    }
}
