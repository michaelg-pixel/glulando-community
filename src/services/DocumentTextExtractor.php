<?php
/**
 * DocumentTextExtractor v1.1
 * v1.1: + JPG/PNG/WebP/GIF via Vision-Analyse (Gemini/GPT-4o)
 * Extrahiert Text aus allen Formaten:
 * - PDF, PPTX, DOCX, TXT/MD/CSV (wie v1.0)
 * - JPG/PNG/WebP/GIF → Vision-Analyse → strukturierter Text
 */

namespace Glulando\Services;

class DocumentTextExtractor
{
    /**
     * Text aus beliebigem Dokument/Bild extrahieren
     */
    public static function extract(string $filePath, int $wid = 0, string $purpose = 'general'): array
    {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        return match ($ext) {
            'pdf'  => self::extractPdf($filePath, $wid),
            'pptx' => self::extractPptx($filePath),
            'docx' => self::extractDocx($filePath),
            'txt', 'md', 'csv', 'json' => self::extractPlainText($filePath),
            'jpg', 'jpeg', 'png', 'webp', 'gif' => self::extractImage($filePath, $wid, $purpose),
            default => throw new \RuntimeException("Dateityp .{$ext} nicht unterstuetzt."),
        };
    }

    /**
     * Bild: Vision-Analyse → strukturierter Text
     */
    private static function extractImage(string $fp, int $wid, string $purpose): array
    {
        if (!file_exists($fp)) throw new \RuntimeException("Datei nicht gefunden");
        if ($wid <= 0) throw new \RuntimeException("Vision-Analyse benoetigt webapp_id");

        $base64 = base64_encode(file_get_contents($fp));
        $ext = strtolower(pathinfo($fp, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/png',
        };

        // RagVisionBridge hat die spezialisierten Prompts
        $bridge = new RagVisionBridge();
        $prompt = self::imagePrompt($purpose);

        $vision = new VisionAnalysisService();
        $result = $vision->analyze($wid, $base64, $mime, $prompt['user'], $prompt['system']);
        $text = $result['text'] ?? '';

        if (empty(trim($text))) {
            throw new \RuntimeException("Bild-Analyse lieferte keinen verwertbaren Text.");
        }

        return ['text' => $text, 'method' => 'vision_analysis', 'model' => $result['model'] ?? ''];
    }

    private static function imagePrompt(string $purpose): array
    {
        $system = match ($purpose) {
            'salespage_example' =>
                "Du analysierst einen Screenshot einer Verkaufsseite. Extrahiere: "
                . "Headline-Stil, CTA-Texte, Seitenaufbau, Preisdarstellung, Trust-Elemente, Farbschema. Deutsch, ausfuehrlich.",
            'course_slide' =>
                "Du analysierst einen Kurs-Slide. Extrahiere: "
                . "Hauptthema, Kernaussagen, Fakten, Gliederung, Fachbegriffe. Deutsch, strukturiert.",
            'funnel_screenshot' =>
                "Du analysierst einen Funnel-Screenshot. Extrahiere: "
                . "Funnel-Typ, Steps, Conversion-Elemente, CTAs. Deutsch.",
            'landing_page' =>
                "Du analysierst eine Landing Page. Extrahiere: "
                . "Above-the-fold, Seitenstruktur, Texte, Design, Conversion-Optimierungen. Deutsch.",
            default =>
                "Analysiere dieses Bild ausfuehrlich. Extrahiere alle Texte, Strukturen und visuellen Elemente. Deutsch.",
        };
        $user = "Analysiere dieses Bild und extrahiere den kompletten Inhalt.";
        return ['system' => $system, 'user' => $user];
    }

    // ── PDF ──

    private static function extractPdf(string $fp, int $wid): array
    {
        if (!file_exists($fp)) throw new \RuntimeException("Datei nicht gefunden");
        $text = trim(shell_exec("pdftotext -enc UTF-8 " . escapeshellarg($fp) . " - 2>&1") ?: '');
        if (mb_strlen($text) >= 100) return ['text' => $text, 'method' => 'pdftotext'];
        if ($wid > 0) {
            $vt = self::pdfToVision($fp, $wid);
            if (!empty($vt)) return ['text' => $vt, 'method' => 'vision_analysis'];
        }
        if (!empty($text)) return ['text' => $text, 'method' => 'pdftotext_partial'];
        throw new \RuntimeException("PDF enthaelt keinen extrahierbaren Text.");
    }

    private static function pdfToVision(string $fp, int $wid): string
    {
        $tmpDir = sys_get_temp_dir() . '/rag_pdf_' . uniqid();
        @mkdir($tmpDir, 0755, true);
        $texts = [];
        try {
            exec(sprintf('pdftoppm -png -r 150 -l 5 %s %s/slide 2>&1', escapeshellarg($fp), escapeshellarg($tmpDir)), $output, $code);
            if ($code !== 0) return '';
            $images = glob("{$tmpDir}/slide-*.png"); sort($images);
            $vision = new VisionAnalysisService();
            foreach (array_slice($images, 0, 5) as $i => $imgPath) {
                try {
                    $r = $vision->analyze($wid, base64_encode(file_get_contents($imgPath)), 'image/png',
                        "Extrahiere ALLEN Text von Seite " . ($i + 1) . ". Deutsch.",
                        "Extrahiere den kompletten Textinhalt dieser Dokumentseite. Alle Ueberschriften, Aufzaehlungen, Zahlen.");
                    if (!empty($r['text'])) $texts[] = "--- Seite " . ($i + 1) . " ---\n" . $r['text'];
                } catch (\Throwable $e) {}
            }
        } finally { array_map('unlink', glob("{$tmpDir}/*") ?: []); @rmdir($tmpDir); }
        return implode("\n\n", $texts);
    }

    // ── PPTX ──

    private static function extractPptx(string $fp): array
    {
        if (!file_exists($fp)) throw new \RuntimeException("Datei nicht gefunden");
        $zip = new \ZipArchive();
        if ($zip->open($fp) !== true) throw new \RuntimeException("PPTX konnte nicht geoeffnet werden");
        $slides = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('/^ppt\/slides\/slide(\d+)\.xml$/', $name, $m)) $slides[(int)$m[1]] = $name;
        }
        ksort($slides);
        if (empty($slides)) { $zip->close(); throw new \RuntimeException("Keine Slides gefunden"); }

        $slideTexts = [];
        foreach ($slides as $num => $path) {
            $xml = $zip->getFromName($path); if (!$xml) continue;
            $t = self::extractTextFromXml($xml);
            if (!empty(trim($t))) $slideTexts[] = "--- Slide {$num} ---\n{$t}";
        }
        foreach ($slides as $num => $path) {
            $notesXml = $zip->getFromName(str_replace('slides/slide', 'notesSlides/notesSlide', $path));
            if ($notesXml) { $nt = self::extractTextFromXml($notesXml); if (!empty(trim($nt))) $slideTexts[] = "--- Notizen Slide {$num} ---\n{$nt}"; }
        }
        $zip->close();
        $fullText = implode("\n\n", $slideTexts);
        if (empty(trim($fullText))) throw new \RuntimeException("PPTX enthaelt keinen Text.");
        return ['text' => $fullText, 'method' => 'pptx_xml', 'slides' => count($slides)];
    }

    // ── DOCX ──

    private static function extractDocx(string $fp): array
    {
        if (!file_exists($fp)) throw new \RuntimeException("Datei nicht gefunden");
        $zip = new \ZipArchive();
        if ($zip->open($fp) !== true) throw new \RuntimeException("DOCX konnte nicht geoeffnet werden");
        $xml = $zip->getFromName('word/document.xml'); $zip->close();
        if (!$xml) throw new \RuntimeException("Kein document.xml gefunden");
        $text = self::extractTextFromXml($xml);
        if (empty(trim($text))) throw new \RuntimeException("DOCX enthaelt keinen Text");
        return ['text' => $text, 'method' => 'docx_xml'];
    }

    // ── Plaintext ──

    private static function extractPlainText(string $fp): array
    {
        $text = file_get_contents($fp);
        if ($text === false) throw new \RuntimeException("Datei konnte nicht gelesen werden");
        return ['text' => $text, 'method' => 'plaintext'];
    }

    // ── XML Parser ──

    private static function extractTextFromXml(string $xml): string
    {
        $xml = preg_replace('/xmlns[^=]*="[^"]*"/', '', $xml);
        $xml = preg_replace('/<[a-zA-Z0-9]+:/', '<', $xml);
        $xml = preg_replace('/<\/[a-zA-Z0-9]+:/', '</', $xml);
        libxml_use_internal_errors(true);
        $doc = new \DOMDocument(); $doc->loadXML($xml); libxml_clear_errors();
        $texts = []; $cur = ''; $prev = null;
        foreach ($doc->getElementsByTagName('t') as $node) {
            $parent = $node->parentNode?->parentNode;
            if ($parent !== $prev && !empty($cur)) { $texts[] = trim($cur); $cur = ''; }
            $prev = $parent; $cur .= $node->textContent;
        }
        if (!empty(trim($cur))) $texts[] = trim($cur);
        return implode("\n", array_filter($texts, fn($t) => !empty(trim($t))));
    }

    // ── Erlaubte Formate ──

    public static function allowedExtensions(): array
    {
        return ['pdf', 'pptx', 'docx', 'txt', 'md', 'csv', 'jpg', 'jpeg', 'png', 'webp', 'gif'];
    }

    public static function allowedMimeTypes(): array
    {
        return [
            'application/pdf',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'text/plain', 'text/markdown', 'text/csv',
            'image/jpeg', 'image/png', 'image/webp', 'image/gif',
        ];
    }

    public static function isImage(string $ext): bool
    {
        return in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'webp', 'gif']);
    }
}
