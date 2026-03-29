<?php
/**
 * RagVisionBridge v1.0
 * Verbindet VisionAnalysisService mit RagService:
 * Screenshots/Bilder → KI analysiert Layout, Texte, Struktur →
 * Ergebnis wird als Text-Chunk in Qdrant indexiert.
 *
 * Use Cases:
 * 1. Admin laedt Screenshot einer Beispiel-Salespage hoch →
 *    KI extrahiert: Headline-Stil, CTA-Formulierung, Aufbau, Farbschema
 *    → Business Builder nutzt das als Inspiration
 * 2. Admin laedt Kurs-Slides/Screenshots hoch →
 *    KI extrahiert: Inhalte, Gliederung, Lernziele
 *    → RAG liefert das als Kontext fuer neue Kurs-Erstellung
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class RagVisionBridge
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Bild/Screenshot ins RAG importieren
     * Flow: Base64-Bild → VisionAnalysis → Strukturierter Text → RagService.ingestText
     *
     * @param int    $wid       WebApp-ID
     * @param string $base64    Base64-encodiertes Bild
     * @param string $mediaType z.B. image/png, image/jpeg
     * @param string $title     Titel fuer die Quelle
     * @param string $purpose   Kontext: 'salespage_example', 'course_slide', 'funnel_screenshot', 'general'
     * @return int sourceId
     */
    public function ingestImage(int $wid, string $base64, string $mediaType, string $title = '', string $purpose = 'general'): int
    {
        $vision = new VisionAnalysisService();
        $prompt = $this->buildPrompt($purpose);

        $result = $vision->analyze($wid, $base64, $mediaType, $prompt['user'], $prompt['system']);
        $analysisText = $result['text'] ?? '';

        if (empty(trim($analysisText))) {
            throw new \RuntimeException('Bild-Analyse lieferte keinen verwertbaren Text.');
        }

        // Prefix mit Kontext
        $prefix = match ($purpose) {
            'salespage_example' => "[BEISPIEL-SALESPAGE] ",
            'course_slide'      => "[KURS-SLIDE] ",
            'funnel_screenshot' => "[FUNNEL-BEISPIEL] ",
            'landing_page'      => "[LANDING-PAGE-BEISPIEL] ",
            'webinar_slide'     => "[WEBINAR-SLIDE] ",
            default             => "[BILD-ANALYSE] ",
        };

        $fullText = $prefix . ($title ? "Titel: {$title}\n\n" : '') . $analysisText;

        // In RAG als Text-Quelle importieren
        $rag = new RagService();
        $sourceTitle = $title ?: match ($purpose) {
            'salespage_example' => 'Salespage-Beispiel (Screenshot)',
            'course_slide'      => 'Kurs-Slide (Screenshot)',
            'funnel_screenshot' => 'Funnel-Beispiel (Screenshot)',
            'landing_page'      => 'Landing-Page-Beispiel (Screenshot)',
            default             => 'Bild-Analyse',
        };

        return $rag->ingestText($wid, $sourceTitle, $fullText);
    }

    /**
     * Mehrere Bilder auf einmal importieren (z.B. kompletter Slide-Deck)
     */
    public function ingestImageBatch(int $wid, array $images, string $purpose = 'course_slide'): array
    {
        $imported = 0;
        $errors = [];

        foreach ($images as $i => $img) {
            try {
                $this->ingestImage(
                    $wid,
                    $img['base64'],
                    $img['media_type'] ?? 'image/png',
                    $img['title'] ?? "Slide " . ($i + 1),
                    $purpose
                );
                $imported++;
            } catch (\Throwable $e) {
                $errors[] = "Bild " . ($i + 1) . ": " . $e->getMessage();
            }
        }

        return ['imported' => $imported, 'errors' => $errors];
    }

    /**
     * Bild von URL importieren (z.B. Bunny/S3/Cloudflare-Link)
     */
    public function ingestImageUrl(int $wid, string $imageUrl, string $title = '', string $purpose = 'general'): int
    {
        $data = @file_get_contents($imageUrl);
        if (!$data) throw new \RuntimeException('Bild konnte nicht geladen werden.');

        $base64 = base64_encode($data);

        // Media-Type erkennen
        $ext = strtolower(pathinfo(parse_url($imageUrl, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
        $mediaType = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png'         => 'image/png',
            'webp'        => 'image/webp',
            'gif'         => 'image/gif',
            default       => 'image/png',
        };

        return $this->ingestImage($wid, $base64, $mediaType, $title, $purpose);
    }

    /**
     * Prompts je nach Purpose — damit die KI weiss was sie extrahieren soll
     */
    private function buildPrompt(string $purpose): array
    {
        $system = match ($purpose) {
            'salespage_example' =>
                "Du bist ein Conversion-Experte. Analysiere diesen Screenshot einer Verkaufsseite.\n"
                . "Extrahiere ALLES was fuer die Erstellung aehnlicher Seiten relevant ist:\n"
                . "1. Headline-Stil und Formulierung\n"
                . "2. Subheadline und Value Proposition\n"
                . "3. CTA-Buttons (Text, Farbe, Positionierung)\n"
                . "4. Aufbau/Struktur der Seite (Sektionen-Reihenfolge)\n"
                . "5. Social Proof (Testimonials, Logos, Zahlen)\n"
                . "6. Farbschema und Design-Stil\n"
                . "7. Preisdarstellung (wie wird der Preis praesentiert)\n"
                . "8. Trust-Elemente (Garantien, Siegel, FAQ)\n"
                . "Antworte ausfuehrlich auf Deutsch.",

            'course_slide' =>
                "Du bist ein E-Learning-Experte. Analysiere diesen Kurs-Slide/Screenshot.\n"
                . "Extrahiere:\n"
                . "1. Hauptthema und Lernziel\n"
                . "2. Kernaussagen und Fakten\n"
                . "3. Gliederung/Struktur\n"
                . "4. Fachbegriffe und Definitionen\n"
                . "5. Beispiele oder Fallstudien\n"
                . "Antworte ausfuehrlich auf Deutsch. Strukturiere den Inhalt logisch.",

            'funnel_screenshot' =>
                "Du bist ein Funnel-Stratege. Analysiere diesen Funnel-Screenshot.\n"
                . "Extrahiere:\n"
                . "1. Funnel-Typ (Webinar, VSL, Challenge, etc.)\n"
                . "2. Step-Reihenfolge und Flow\n"
                . "3. Conversion-Elemente pro Step\n"
                . "4. CTAs und Uebergaenge\n"
                . "5. Besondere Features oder Taktiken\n"
                . "Antworte auf Deutsch.",

            'landing_page' =>
                "Du bist ein Landing-Page-Experte. Analysiere diesen Screenshot.\n"
                . "Extrahiere:\n"
                . "1. Above-the-fold Elemente (Headline, Bild, CTA)\n"
                . "2. Seitenstruktur und Sektionen\n"
                . "3. Texte und Formulierungen\n"
                . "4. Design-Entscheidungen (Farben, Layout, Whitespace)\n"
                . "5. Conversion-Optimierungen\n"
                . "Antworte ausfuehrlich auf Deutsch.",

            'webinar_slide' =>
                "Du bist ein Webinar-Experte. Analysiere diesen Webinar-Slide.\n"
                . "Extrahiere:\n"
                . "1. Thema und Kernbotschaft\n"
                . "2. Praesentierten Content (Fakten, Daten, Tipps)\n"
                . "3. Storytelling-Elemente\n"
                . "4. Call-to-Action falls vorhanden\n"
                . "Antworte auf Deutsch.",

            default =>
                "Analysiere dieses Bild ausfuehrlich. Extrahiere alle relevanten Informationen, "
                . "Texte, Strukturen und visuellen Elemente. Antworte auf Deutsch.",
        };

        $user = match ($purpose) {
            'salespage_example' => "Analysiere diese Verkaufsseite und extrahiere alle Elemente die ich fuer eigene Seiten nutzen kann.",
            'course_slide'      => "Analysiere diesen Kurs-Slide und extrahiere den kompletten Inhalt.",
            'funnel_screenshot' => "Analysiere diesen Funnel und beschreibe die Struktur und Strategie.",
            'landing_page'      => "Analysiere diese Landing Page und extrahiere die Conversion-Elemente.",
            'webinar_slide'     => "Analysiere diesen Webinar-Slide und extrahiere den Inhalt.",
            default             => "Analysiere dieses Bild und beschreibe den Inhalt ausfuehrlich.",
        };

        return ['system' => $system, 'user' => $user];
    }
}
