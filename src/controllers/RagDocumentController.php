<?php
/**
 * RagDocumentController v1.1
 * v1.1: + JPG/PNG/WebP/GIF Support (Vision-Analyse)
 * Universeller Dokument-Import: PDF, PPTX, DOCX, TXT, JPG, PNG
 * EIN Endpoint fuer ALLES — erkennt Format automatisch.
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
     * Akzeptiert: PDF, PPTX, DOCX, TXT, MD, CSV, JPG, PNG, WebP, GIF
     * Bei Bildern: Vision-Analyse (Gemini/GPT-4o) → Text → Qdrant
     * Bei Bild-PDFs: automatischer Vision-Fallback
     * purpose: salespage_example, course_slide, funnel_screenshot, landing_page, general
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
                $this->json(['success' => false, 'message' => '.' . $ext . ' nicht unterstuetzt. Erlaubt: ' . implode(', ', $allowed)], 422);
                return;
            }

            $maxSize = DocumentTextExtractor::isImage($ext) ? 20 : 50;
            if ($file['size'] > $maxSize * 1024 * 1024) {
                $this->json(['success' => false, 'message' => "Max. {$maxSize} MB"], 422);
                return;
            }

            $title = $_POST['title'] ?? pathinfo($file['name'], PATHINFO_FILENAME);
            $purpose = $_POST['purpose'] ?? 'general';

            // Datei speichern
            $subDir = DocumentTextExtractor::isImage($ext) ? 'images' : 'docs';
            $dir = __DIR__ . '/../../storage/rag/' . $subDir . '/' . $wid;
            if (!is_dir($dir)) mkdir($dir, 0755, true);

            $safeName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $file['name']);
            $fp = $dir . '/' . $safeName;
            if (!move_uploaded_file($file['tmp_name'], $fp)) {
                $this->json(['success' => false, 'message' => 'Datei konnte nicht gespeichert werden'], 500);
                return;
            }

            // ── Text extrahieren (ALLES automatisch) ──
            $extracted = DocumentTextExtractor::extract($fp, $wid, $purpose);
            $text = $extracted['text'] ?? '';
            $method = $extracted['method'] ?? 'unknown';
            $slides = $extracted['slides'] ?? null;

            if (empty(trim($text)) || mb_strlen(trim($text)) < 30) {
                @unlink($fp);
                $this->json(['success' => false, 'message' => 'Kein verwertbarer Text extrahierbar.'], 400);
                return;
            }

            // ── Source-Type ──
            $sourceType = match (true) {
                DocumentTextExtractor::isImage($ext) => 'image_analysis',
                $ext === 'pptx' => 'powerpoint',
                $ext === 'docx' => 'word',
                $ext === 'pdf'  => 'pdf',
                default => 'text',
            };

            // Label fuer den Titel
            $label = match ($method) {
                'pptx_xml' => $slides ? " ({$slides} Slides)" : '',
                'vision_analysis' => DocumentTextExtractor::isImage($ext) ? ' (KI-Analyse)' : ' (Bild-PDF, KI-Analyse)',
                default => '',
            };

            // Prefix bei Bild-Analysen (damit RAG den Kontext versteht)
            if (DocumentTextExtractor::isImage($ext)) {
                $prefix = match ($purpose) {
                    'salespage_example' => "[BEISPIEL-SALESPAGE] ",
                    'course_slide'      => "[KURS-SLIDE] ",
                    'funnel_screenshot' => "[FUNNEL-BEISPIEL] ",
                    'landing_page'      => "[LANDING-PAGE-BEISPIEL] ",
                    default             => "[BILD-ANALYSE] ",
                };
                $text = $prefix . "Titel: {$title}\n\n" . $text;
            }

            // ── In RAG importieren ──
            $rag = new RagService();
            $sourceId = $rag->ingestText($wid, $title . $label, $text);

            $this->db->execute(
                "UPDATE knowledge_sources SET source_type = ?, file_path = ?, file_size = ? WHERE id = ?",
                [$sourceType, $fp, $file['size'], $sourceId]
            );

            $this->json([
                'success' => true,
                'message' => strtoupper($ext) . " importiert{$label}",
                'data' => $rag->getSource($wid, $sourceId),
                'extraction' => ['method' => $method, 'slides' => $slides, 'characters' => mb_strlen($text)],
            ], 201);

        } catch (\RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            error_log("RagDocument Import: " . $e->getMessage());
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
