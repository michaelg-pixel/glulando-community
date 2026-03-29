<?php
/**
 * RagDocumentController v1.0
 * Universeller Dokument-Import ins RAG: PDF, PPTX, DOCX, TXT
 * Nutzt DocumentTextExtractor fuer automatische Format-Erkennung.
 * PPTX: Slide-Texte + Speaker Notes
 * PDF: pdftotext → Vision-Fallback fuer Bild-PDFs/PPT-Exporte
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\RagService;
use Glulando\Services\DocumentTextExtractor;

class RagDocumentController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /admin/rag/sources/document
     * Akzeptiert: PDF, PPTX, DOCX, TXT, MD, CSV
     * Bei Bild-PDFs (z.B. PPT→PDF Export): automatischer Vision-Fallback
     */
    public function importDocument(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId();

            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                $this->json(['success' => false, 'message' => 'Keine Datei hochgeladen'], 422);
                return;
            }

            $file = $_FILES['file'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowed = DocumentTextExtractor::allowedExtensions();

            if (!in_array($ext, $allowed)) {
                $this->json(['success' => false, 'message' => 'Dateityp .' . $ext . ' nicht unterstuetzt. Erlaubt: ' . implode(', ', $allowed)], 422);
                return;
            }
            if ($file['size'] > 50 * 1024 * 1024) {
                $this->json(['success' => false, 'message' => 'Datei zu gross (max. 50 MB)'], 422);
                return;
            }

            $title = $_POST['title'] ?? pathinfo($file['name'], PATHINFO_FILENAME);
            $dir = __DIR__ . '/../../storage/rag/docs/' . $wid;
            if (!is_dir($dir)) mkdir($dir, 0755, true);

            $safeName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $file['name']);
            $fp = $dir . '/' . $safeName;
            if (!move_uploaded_file($file['tmp_name'], $fp)) {
                $this->json(['success' => false, 'message' => 'Datei konnte nicht gespeichert werden'], 500);
                return;
            }

            // ── Text extrahieren (automatisch: PPTX/DOCX/PDF/TXT) ──
            $extracted = DocumentTextExtractor::extract($fp, $wid);
            $text = $extracted['text'] ?? '';
            $method = $extracted['method'] ?? 'unknown';
            $slides = $extracted['slides'] ?? null;

            if (empty(trim($text)) || mb_strlen(trim($text)) < 30) {
                @unlink($fp);
                $this->json(['success' => false, 'message' => 'Kein Text extrahierbar. Bei reinen Bild-Dokumenten nutze den Screenshot-Import.'], 400);
                return;
            }

            // ── Source-Type bestimmen ──
            $sourceType = match ($ext) {
                'pptx' => 'powerpoint',
                'docx' => 'word',
                'pdf'  => 'pdf',
                default => 'text',
            };

            $label = match ($method) {
                'pptx_xml'        => $slides ? " ({$slides} Slides)" : '',
                'vision_analysis' => ' (KI-Analyse)',
                'pdftotext_partial' => ' (teilweise)',
                default           => '',
            };

            // ── In RAG importieren ──
            $rag = new RagService();
            $sourceId = $rag->ingestText($wid, $title . $label, $text);

            // Source-Type + Dateipfad korrekt setzen
            $this->db->execute(
                "UPDATE knowledge_sources SET source_type = ?, file_path = ?, file_size = ? WHERE id = ?",
                [$sourceType, $fp, $file['size'], $sourceId]
            );

            $this->json([
                'success' => true,
                'message' => strtoupper($ext) . " importiert und indexiert{$label}",
                'data' => $rag->getSource($wid, $sourceId),
                'extraction' => [
                    'method' => $method,
                    'slides' => $slides,
                    'characters' => mb_strlen($text),
                ],
            ], 201);

        } catch (\RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            error_log("RagDocument Import Error: " . $e->getMessage());
            $this->json(['success' => false, 'message' => 'Import fehlgeschlagen: ' . $e->getMessage()], 500);
        }
    }

    private function getWebappId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) throw new \RuntimeException('Nicht autorisiert');
        if (isset($GLOBALS['webapp_id'])) return (int)$GLOBALS['webapp_id'];
        $wa = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$user->sub]);
        if (!$wa) throw new \RuntimeException('Keine WebApp');
        return (int)$wa->id;
    }

    private function json(array $d, int $c = 200): void
    {
        http_response_code($c);
        header('Content-Type: application/json');
        echo json_encode($d, JSON_UNESCAPED_UNICODE);
    }
}
