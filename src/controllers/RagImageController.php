<?php
/**
 * glulando.de — RAG Image Controller v2.0
 * v2.0: Design-Extraktion fuer Webseiten-Screenshots (Farben, Layout, Sections, CTA, Typografie)
 * Vision-API (Gemini Flash → OpenAI Fallback) beschreibt das Bild → Text wird in Qdrant indexiert.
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
                $this->json(['success' => false, 'message' => 'Bild darf max. 20 MB gross sein'], 422);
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
            $category = trim($_POST['category'] ?? '');

            $prompt = $this->selectPrompt($category);
            $description = $this->describeImage($filePath, $ext, $webappId, $prompt);

            if (empty(trim($description))) {
                $this->json(['success' => false, 'message' => 'Bildbeschreibung konnte nicht generiert werden'], 500);
                return;
            }

            $typeTag = $this->detectType($category, $description);
            $rawText = "## Bild: {$title}\n\nTyp: {$typeTag}\nDatei: {$safeName}\n\n### Analyse:\n{$description}";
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

    private function selectPrompt(string $category): string
    {
        return match ($category) {
            'website', 'salespage', 'landingpage', 'optin', 'funnel' => $this->getWebDesignPrompt(),
            'product', 'cover', 'mockup' => $this->getProductPrompt(),
            default => $this->getSmartPrompt(),
        };
    }

    private function detectType(string $category, string $desc): string
    {
        if ($category) {
            $map = [
                'website' => 'Website-Screenshot / Design-Referenz',
                'salespage' => 'Salespage-Screenshot / Design-Referenz',
                'landingpage' => 'Landing-Page-Screenshot / Design-Referenz',
                'optin' => 'Opt-in-Page-Screenshot / Design-Referenz',
                'funnel' => 'Funnel-Screenshot / Design-Referenz',
                'product' => 'Produktbild / Cover',
                'cover' => 'Produktbild / Cover',
                'mockup' => 'Mockup / Produktvisualisierung',
            ];
            return $map[$category] ?? 'Referenzbild';
        }
        $lower = strtolower($desc);
        if (str_contains($lower, 'section-reihenfolge') || str_contains($lower, 'hero-bereich') || str_contains($lower, 'farbpalette:')) {
            return 'Website-Screenshot / Design-Referenz';
        }
        return 'Referenzbild / Screenshot';
    }

    private function getSmartPrompt(): string
    {
        return <<<PROMPT
Analysiere dieses Bild sehr detailliert auf Deutsch. Entscheide zuerst: Ist es ein Screenshot einer Webseite/Landing Page, oder ein anderes Bild?

WENN WEBSEITE/LANDING PAGE — extrahiere strukturiert:

1. LAYOUT & STRUKTUR
- Section-Reihenfolge von oben nach unten (z.B. Hero → Problem → Benefits → Testimonials → Pricing → FAQ → CTA)
- Spalten-Layout pro Section (1-spaltig, 2-spaltig, 3er-Grid etc.)
- Gesamtbreite (Full-Width oder zentriert mit max-width)

2. FARBPALETTE
- Farbpalette: Primary-Farbe (HEX schaetzen), Hintergrundfarbe, Textfarbe, Akzentfarbe
- Gradient vorhanden? Wenn ja: Richtung und Farben
- Dark Mode oder Light Mode?

3. TYPOGRAFIE
- Schriftart-Kategorie: Sans-Serif, Serif, Monospace, Display
- Ueberschriften: geschaetzte Groesse, Gewicht (Bold/Extrabold), Gross-/Kleinschreibung
- Fliesstext: geschaetzte Groesse, Zeilenhoehe

4. HERO-BEREICH
- Layout: Text links + Bild rechts? Zentriert? Vollbild-Hintergrund?
- Headline-Stil: kurz/lang, emotional/sachlich, mit Pre-Headline?
- CTA-Button: Text, Farbe, Form (rund/eckig), Groesse, Position
- Subtext unter Button vorhanden?

5. CONVERSION-ELEMENTE
- Trust-Badges / Logos / Partner vorhanden?
- Testimonials: Stil (Karten, Zitate, mit Foto?)
- Social Proof: Zahlen, Kundenzaehler, Bewertungen?
- Countdown / Scarcity / Urgency?
- Preisbox: Gestaltung, Hervorhebung, Vergleichspreis?
- Garantie-Badge?
- FAQ-Stil: Akkordeon, offen, mit Icons?

6. CALL-TO-ACTION
- Wie viele CTAs auf der Seite?
- Button-Stil: Farbe, Groesse, Text, Schatten, Hover-Effekt erkennbar?
- Sticky Header/Footer mit CTA?

7. SICHTBARER TEXT
- Extrahiere die wichtigsten Headlines und CTA-Texte woertlich

8. GESAMTEINDRUCK
- Welche Branche / Zielgruppe spricht die Seite an?
- Wirkt die Seite: Premium, Verspielt, Minimalistisch, Aggressiv, Vertrauenswuerdig?
- Conversion-Optimierung: Was faellt positiv auf? Was fehlt?

WENN KEIN WEBSEITEN-SCREENSHOT — beschreibe:
1. Was ist auf dem Bild zu sehen?
2. Farben, Stil, Stimmung
3. Sichtbarer Text woertlich extrahieren
4. Kernaussage / Zweck zusammenfassen

Antworte strukturiert mit den obigen Ueberschriften. Sei sehr praezise bei Farbschaetzungen (HEX-Werte).
PROMPT;
    }

    private function getWebDesignPrompt(): string
    {
        return <<<PROMPT
Du bist ein Webdesign-Analyst. Analysiere diesen Screenshot einer Webseite/Landing Page auf Deutsch. Extrahiere ALLE Design-Details strukturiert:

1. SECTION-REIHENFOLGE
Liste jede sichtbare Section von oben nach unten:
- Typ (Hero, Problem, Benefits, Video, Testimonials, Pricing, FAQ, CTA, Footer etc.)
- Layout (1-spaltig zentriert, 2-spaltig, 3er-Grid, Full-Width)
- Hintergrund (Farbe, Gradient, Bild)

2. FARBPALETTE
- Farbpalette: Primary: #??? | Secondary: #??? | Background: #??? | Text: #??? | Akzent: #???
- Gradients: ja/nein, Richtung und Farben
- Dark/Light Mode

3. TYPOGRAFIE
- Schriftart-Kategorie (Sans-Serif/Serif/Display)
- H1: ~??px, Gewicht, Farbe
- H2: ~??px, Gewicht
- Body: ~??px, Zeilenhoehe ~??
- Spezial: Uppercase, Letter-Spacing, Kursiv?

4. HERO-BEREICH (DETAIL)
- Layout-Typ: [text-links-bild-rechts | zentriert | vollbild | video-bg]
- Pre-Headline vorhanden? Text?
- Headline: Text, Stil (emotional/sachlich/provokant)
- Subheadline: Text
- CTA-Button: Text, Farbe #???, Radius ~??px, Groesse
- Sekundaerer Button/Link vorhanden?
- Hero-Bild/Video: Position, Stil (Mockup, Foto, Illustration, Screenshot)

5. TRUST & SOCIAL PROOF
- Logos-Leiste? Welche Art?
- Testimonials: Anzahl, Format (Karte/Zitat/Slider), mit Fotos?
- Zahlen/Stats vorhanden? (z.B. "10.000+ Kunden")
- Sterne-Bewertungen?

6. CONVERSION-ELEMENTE
- Countdown-Timer?
- Scarcity ("Nur noch X Plaetze")?
- Exit-Intent sichtbar?
- Sticky CTA (Header/Footer)?
- Preisbox: Gestaltung, Streichpreis, Badges
- Garantie-Siegel?

7. SICHTBARE TEXTE
- Alle Headlines woertlich
- CTA-Button-Texte woertlich
- Wichtige Subheadlines

8. DESIGN-ZUSAMMENFASSUNG
- Branche: ???
- Zielgruppe: ???
- Stil: [Premium/Minimalistisch/Bold/Verspielt/Corporate/Warm]
- Staerken: Was macht die Seite gut?
- Nachbaubar mit Sections: [hero, problem, benefits, video, testimonials, price_box, faq, cta] — welche?

Sei extrem praezise bei Farben (HEX schaetzen) und Groessen (px schaetzen).
PROMPT;
    }

    private function getProductPrompt(): string
    {
        return <<<PROMPT
Analysiere dieses Produktbild/Cover/Mockup detailliert auf Deutsch:

1. Was ist das Produkt? (Buch, Kurs-Cover, Software-Mockup, physisches Produkt)
2. Design-Stil: Farben (HEX schaetzen), Schriftarten, Layout
3. Branding: Logo, Markenname, Claim sichtbar?
4. Sichtbarer Text woertlich extrahieren
5. Qualitaetseindruck: Professionell, Handgemacht, Premium, Budget?
6. Verwendungszweck: Wofuer koennte das Bild eingesetzt werden? (Hero, Produktseite, Social Media)

Sei detailliert und praezise.
PROMPT;
    }

    private function describeImage(string $filePath, string $ext, int $webappId, string $prompt): string
    {
        try {
            return $this->describeWithGemini($filePath, $ext, $webappId, $prompt);
        } catch (\RuntimeException $e) {
            error_log("Gemini Vision failed: " . $e->getMessage() . " — trying OpenAI fallback");
        }

        try {
            return $this->describeWithOpenAI($filePath, $ext, $webappId, $prompt);
        } catch (\RuntimeException $e) {
            error_log("OpenAI Vision fallback also failed: " . $e->getMessage());
            throw new \RuntimeException('Bildbeschreibung fehlgeschlagen (Gemini + OpenAI). Bitte spaeter erneut versuchen.');
        }
    }

    private function describeWithGemini(string $filePath, string $ext, int $webappId, string $prompt): string
    {
        $geminiKey = IntegrationKeyHelper::getKey('gemini', $webappId);
        if (!$geminiKey) throw new \RuntimeException('Gemini API-Key nicht konfiguriert');

        $imageData = base64_encode(file_get_contents($filePath));
        $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
        $mime = $mimeMap[$ext] ?? 'image/jpeg';

        $apiUrl = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=" . $geminiKey;
        $payload = json_encode([
            'contents' => [['parts' => [
                ['inline_data' => ['mime_type' => $mime, 'data' => $imageData]],
                ['text' => $prompt],
            ]]],
            'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 4096],
        ]);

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

            if ($error) throw new \RuntimeException("Vision API cURL: " . $error);

            if ($lastCode >= 200 && $lastCode < 300) {
                $data = json_decode($result, true);
                $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
                if (!empty(trim($text))) return $text;
            }

            if ($lastCode !== 429) {
                throw new \RuntimeException("Gemini Vision HTTP " . $lastCode);
            }

            $nextDelay = isset($delays[$i + 1]) ? $delays[$i + 1] : 0;
            error_log("Gemini 429 — Retry " . ($i + 1) . "/3 nach " . $nextDelay . "s");
        }

        throw new \RuntimeException("Gemini Vision Rate Limit (429) nach 3 Versuchen");
    }

    private function describeWithOpenAI(string $filePath, string $ext, int $webappId, string $prompt): string
    {
        $openaiKey = IntegrationKeyHelper::getKey('openai', $webappId);
        if (!$openaiKey) throw new \RuntimeException('OpenAI API-Key nicht verfuegbar fuer Fallback');

        $imageData = base64_encode(file_get_contents($filePath));
        $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
        $mime = $mimeMap[$ext] ?? 'image/jpeg';

        $dataUrl = "data:" . $mime . ";base64," . $imageData;
        $payload = json_encode([
            'model' => 'gpt-4o-mini',
            'messages' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'image_url', 'image_url' => ['url' => $dataUrl, 'detail' => 'high']],
                    ['type' => 'text', 'text' => $prompt],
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

        if ($httpCode >= 400) throw new \RuntimeException("OpenAI Vision HTTP " . $httpCode);

        $data = json_decode($result, true);
        return $data['choices'][0]['message']['content'] ?? '';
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
