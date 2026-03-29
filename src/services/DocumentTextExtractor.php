<?php
/**
 * DocumentTextExtractor v1.0
 * Extrahiert Text aus verschiedenen Dokumentformaten:
 * - PDF (pdftotext, Fallback: Vision-Analyse fuer Bild-PDFs)
 * - PPTX (ZipArchive + XML-Parsing)
 * - DOCX (ZipArchive + XML-Parsing)
 * - TXT/MD/CSV (direkt lesen)
 *
 * Bei Bild-basierten Dokumenten (gescannte PDFs, PPTX mit nur Bildern)
 * wird automatisch Vision-Analyse als Fallback genutzt.
 */

namespace Glulando\Services;

class DocumentTextExtractor
{
    /**
     * Text aus beliebigem Dokument extrahieren
     * @return array{text: string, method: string, slides?: int}
     */
    public static function extract(string $filePath, int $wid = 0): array
    {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        return match ($ext) {
            'pdf'  => self::extractPdf($filePath, $wid),
            'pptx' => self::extractPptx($filePath),
            'docx' => self::extractDocx($filePath),
            'txt', 'md', 'csv', 'json' => self::extractPlainText($filePath),
            default => throw new \RuntimeException("Dateityp .{$ext} nicht unterstuetzt. Erlaubt: PDF, PPTX, DOCX, TXT"),
        };
    }

    /**
     * PDF: pdftotext → Fallback Vision fuer Bild-PDFs
     */
    private static function extractPdf(string $fp, int $wid): array
    {
        if (!file_exists($fp)) throw new \RuntimeException("Datei nicht gefunden");

        // 1. pdftotext versuchen
        $text = shell_exec("pdftotext -enc UTF-8 " . escapeshellarg($fp) . " - 2>&1") ?: '';
        $text = trim($text);

        // Genuegend Text? → fertig
        if (mb_strlen($text) >= 100) {
            return ['text' => $text, 'method' => 'pdftotext'];
        }

        // 2. Zu wenig Text = wahrscheinlich Bild-PDF (gescannt oder PPT-Export)
        // Vision-Analyse als Fallback (erste 5 Seiten)
        if ($wid > 0) {
            $visionText = self::pdfToVision($fp, $wid);
            if (!empty($visionText)) {
                return ['text' => $visionText, 'method' => 'vision_analysis'];
            }
        }

        // 3. Auch Vision hat nichts → das was wir haben
        if (!empty($text)) return ['text' => $text, 'method' => 'pdftotext_partial'];
        throw new \RuntimeException("PDF enthaelt keinen extrahierbaren Text (auch nicht als Bild).");
    }

    /**
     * PDF-Seiten als Bilder rendern und per Vision analysieren
     */
    private static function pdfToVision(string $fp, int $wid): string
    {
        $tmpDir = sys_get_temp_dir() . '/rag_pdf_' . uniqid();
        @mkdir($tmpDir, 0755, true);
        $texts = [];

        try {
            // pdftoppm: PDF → PNG (max 5 Seiten, 150dpi fuer Speed)
            exec(sprintf(
                'pdftoppm -png -r 150 -l 5 %s %s/slide 2>&1',
                escapeshellarg($fp), escapeshellarg($tmpDir)
            ), $output, $code);

            if ($code !== 0) return '';

            $images = glob("{$tmpDir}/slide-*.png");
            sort($images);

            $vision = new VisionAnalysisService();
            foreach (array_slice($images, 0, 5) as $i => $imgPath) {
                $base64 = base64_encode(file_get_contents($imgPath));
                try {
                    $result = $vision->analyze($wid, $base64, 'image/png',
                        "Extrahiere ALLEN Text und Inhalt von Slide " . ($i + 1) . ". Deutsch.",
                        "Du analysierst eine Praesentationsfolie/Dokumentseite. Extrahiere den kompletten Textinhalt, alle Aufzaehlungen, Ueberschriften, Zahlen und Fakten. Strukturiere den Output logisch."
                    );
                    if (!empty($result['text'])) {
                        $texts[] = "--- Seite " . ($i + 1) . " ---\n" . $result['text'];
                    }
                } catch (\Throwable $e) {
                    error_log("PDF Vision Seite " . ($i + 1) . ": " . $e->getMessage());
                }
            }
        } finally {
            // Cleanup
            array_map('unlink', glob("{$tmpDir}/*"));
            @rmdir($tmpDir);
        }

        return implode("\n\n", $texts);
    }

    /**
     * PPTX: ZipArchive → slide XML → Text extrahieren
     */
    private static function extractPptx(string $fp): array
    {
        if (!file_exists($fp)) throw new \RuntimeException("Datei nicht gefunden");
        if (!class_exists('ZipArchive')) throw new \RuntimeException("ZipArchive PHP-Extension nicht installiert");

        $zip = new \ZipArchive();
        if ($zip->open($fp) !== true) throw new \RuntimeException("PPTX konnte nicht geoeffnet werden");

        $slides = [];
        $slideTexts = [];

        // Alle Slide-Dateien finden
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('/^ppt\/slides\/slide(\d+)\.xml$/', $name, $m)) {
                $slides[(int)$m[1]] = $name;
            }
        }
        ksort($slides);

        if (empty($slides)) {
            $zip->close();
            throw new \RuntimeException("Keine Slides in PPTX gefunden");
        }

        foreach ($slides as $num => $slidePath) {
            $xml = $zip->getFromName($slidePath);
            if (!$xml) continue;

            $text = self::extractTextFromXml($xml);
            if (!empty(trim($text))) {
                $slideTexts[] = "--- Slide {$num} ---\n{$text}";
            }
        }

        // Speaker Notes extrahieren
        foreach ($slides as $num => $slidePath) {
            $notesPath = str_replace('slides/slide', 'notesSlides/notesSlide', $slidePath);
            $notesXml = $zip->getFromName($notesPath);
            if ($notesXml) {
                $notesText = self::extractTextFromXml($notesXml);
                if (!empty(trim($notesText))) {
                    $slideTexts[] = "--- Notizen Slide {$num} ---\n{$notesText}";
                }
            }
        }

        $zip->close();

        $fullText = implode("\n\n", $slideTexts);
        if (empty(trim($fullText))) {
            throw new \RuntimeException("PPTX enthaelt keinen extrahierbaren Text (nur Bilder?).");
        }

        return ['text' => $fullText, 'method' => 'pptx_xml', 'slides' => count($slides)];
    }

    /**
     * DOCX: ZipArchive → document.xml → Text extrahieren
     */
    private static function extractDocx(string $fp): array
    {
        if (!file_exists($fp)) throw new \RuntimeException("Datei nicht gefunden");

        $zip = new \ZipArchive();
        if ($zip->open($fp) !== true) throw new \RuntimeException("DOCX konnte nicht geoeffnet werden");

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (!$xml) throw new \RuntimeException("Kein document.xml in DOCX gefunden");

        $text = self::extractTextFromXml($xml);
        if (empty(trim($text))) throw new \RuntimeException("DOCX enthaelt keinen Text");

        return ['text' => $text, 'method' => 'docx_xml'];
    }

    /**
     * Plaintext-Dateien direkt lesen
     */
    private static function extractPlainText(string $fp): array
    {
        $text = file_get_contents($fp);
        if ($text === false) throw new \RuntimeException("Datei konnte nicht gelesen werden");
        return ['text' => $text, 'method' => 'plaintext'];
    }

    /**
     * Text aus Office-XML extrahieren (OOXML: pptx, docx)
     * Liest alle <a:t> und <w:t> Elemente
     */
    private static function extractTextFromXml(string $xml): string
    {
        // XML-Namespace-Probleme umgehen
        $xml = preg_replace('/xmlns[^=]*="[^"]*"/', '', $xml);
        $xml = preg_replace('/<[a-zA-Z0-9]+:/', '<', $xml);
        $xml = preg_replace('/<\/[a-zA-Z0-9]+:/', '</', $xml);

        libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        $doc->loadXML($xml);
        libxml_clear_errors();

        $texts = [];
        $currentParagraph = '';

        // Alle <t> Elemente (Text-Runs in OOXML)
        $nodes = $doc->getElementsByTagName('t');
        $prevParent = null;

        foreach ($nodes as $node) {
            $parent = $node->parentNode?->parentNode; // r → p

            // Neuer Paragraph?
            if ($parent !== $prevParent && !empty($currentParagraph)) {
                $texts[] = trim($currentParagraph);
                $currentParagraph = '';
            }
            $prevParent = $parent;

            $currentParagraph .= $node->textContent;
        }
        if (!empty(trim($currentParagraph))) {
            $texts[] = trim($currentParagraph);
        }

        return implode("\n", array_filter($texts, fn($t) => !empty(trim($t))));
    }

    /**
     * Erlaubte Dateitypen fuer RAG-Import
     */
    public static function allowedExtensions(): array
    {
        return ['pdf', 'pptx', 'docx', 'txt', 'md', 'csv'];
    }

    /**
     * MIME-Type Validierung
     */
    public static function allowedMimeTypes(): array
    {
        return [
            'application/pdf',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation', // pptx
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document', // docx
            'text/plain',
            'text/markdown',
            'text/csv',
        ];
    }
}
