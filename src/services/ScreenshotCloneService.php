<?php
/**
 * glulando.de — Screenshot Clone Service v1.0
 * 1:1-Nachbau von Webseiten-Screenshots direkt ins Page-Builder page_data JSON.
 *
 * Pipeline:
 *   1. Screenshot wird bei Bedarf in vertikale Segmente geschnitten (GD, Overlap)
 *   2. Pro Segment: Vision-Call (Gemini 2.5/2.0 Flash → OpenAI GPT-4o Fallback)
 *      mit striktem JSON-Schema = exakt das Builder-Schema (sections/columns/elements)
 *   3. Segmente werden gemergt (Overlap-Dedupe über Headline-Vergleich)
 *   4. Validator normalisiert alles auf erlaubte Typen/Spaltenbreiten — kein
 *      kaputtes JSON kann den Builder crashen.
 *
 * KEIN Umweg über RAG/Qdrant — Struktur bleibt zu 100% erhalten.
 */

namespace Glulando\Services;

class ScreenshotCloneService
{
    private const MAX_SEGMENTS   = 6;
    private const SEG_HEIGHT     = 1800;   // px pro Segment
    private const SEG_OVERLAP    = 140;    // px Überlappung
    private const MAX_WIDTH      = 1400;   // Bild wird serverseitig zusätzlich begrenzt
    private const VISION_TIMEOUT = 90;

    private const ALLOWED_TYPES = [
        'headline','text','image','button','video','divider','spacer','list',
        'testimonial','faq','price_box','icon','countdown','star_rating',
        'counter','email_optin','trust_badges','html',
    ];

    private const ALLOWED_WIDTHS = ['1','1/2','1/3','2/3','1/4','3/4','2/4'];

    /** @var string[] Bereits erkannte Section-Signaturen (für Overlap-Dedupe) */
    private array $seenSignatures = [];

    private array $meta = ['segments' => 0, 'model' => '', 'tokens' => 0];

    /**
     * Hauptmethode: Screenshot → validiertes page_data Array.
     *
     * @throws \RuntimeException bei Vision-Fehlern
     */
    public function clone(int $wid, string $imagePath): array
    {
        $raw = file_get_contents($imagePath);
        if (!$raw) throw new \RuntimeException('Screenshot konnte nicht gelesen werden.');

        $segments = $this->segmentImage($raw);
        $this->meta['segments'] = count($segments);

        $globalStyles = null;
        $sections = [];

        foreach ($segments as $i => $jpegData) {
            $prevHeads = array_slice($this->seenSignatures, -6);
            $result = $this->analyzeSegment(
                $wid,
                base64_encode($jpegData),
                $i + 1,
                count($segments),
                $prevHeads
            );
            if (!$result) continue;

            if ($globalStyles === null && !empty($result['globalStyles'])) {
                $globalStyles = $result['globalStyles'];
            }
            foreach (($result['sections'] ?? []) as $sec) {
                $sig = $this->sectionSignature($sec);
                if ($sig && in_array($sig, $this->seenSignatures, true)) continue; // Overlap-Duplikat
                if ($sig) $this->seenSignatures[] = $sig;
                $sections[] = $sec;
            }
        }

        if (empty($sections)) {
            throw new \RuntimeException('Keine Sections erkannt. Bitte einen vollständigen Seiten-Screenshot verwenden.');
        }

        $pageData = [
            'globalStyles' => $this->validateGlobalStyles($globalStyles ?? []),
            'sections'     => array_map(fn($s) => $this->validateSection($s), $sections),
        ];
        $pageData['sections'] = array_values(array_filter($pageData['sections']));

        return $pageData;
    }

    public function getMeta(): array { return $this->meta; }

    // ═══════════════════════════════════════════════════════════
    // BILD-SEGMENTIERUNG (GD)
    // ═══════════════════════════════════════════════════════════

    /** @return string[] JPEG-Binärdaten pro Segment */
    private function segmentImage(string $raw): array
    {
        if (!function_exists('imagecreatefromstring')) return [$raw]; // GD fehlt → ganzes Bild

        $img = @imagecreatefromstring($raw);
        if (!$img) return [$raw];

        $w = imagesx($img); $h = imagesy($img);

        // Breite begrenzen (spart Vision-Tokens, Client skaliert bereits vor)
        if ($w > self::MAX_WIDTH) {
            $img = imagescale($img, self::MAX_WIDTH);
            $w = imagesx($img); $h = imagesy($img);
        }

        // Kurzes Bild → 1 Segment
        if ($h <= self::SEG_HEIGHT + self::SEG_OVERLAP) {
            return [$this->toJpeg($img)];
        }

        $segments = [];
        $y = 0;
        while ($y < $h && count($segments) < self::MAX_SEGMENTS) {
            $segH = min(self::SEG_HEIGHT, $h - $y);
            // Letztes Segment bei Cap: Rest komplett mitnehmen (bis max 2x SEG_HEIGHT)
            if (count($segments) === self::MAX_SEGMENTS - 1 && ($h - $y) <= self::SEG_HEIGHT * 2) {
                $segH = $h - $y;
            }
            $crop = imagecrop($img, ['x' => 0, 'y' => $y, 'width' => $w, 'height' => $segH]);
            if ($crop) $segments[] = $this->toJpeg($crop);
            $y += self::SEG_HEIGHT - self::SEG_OVERLAP;
        }
        imagedestroy($img);
        return $segments ?: [$raw];
    }

    private function toJpeg($gdImage): string
    {
        ob_start();
        imagejpeg($gdImage, null, 82);
        $data = ob_get_clean();
        imagedestroy($gdImage);
        return $data ?: '';
    }

    // ═══════════════════════════════════════════════════════════
    // VISION-ANALYSE
    // ═══════════════════════════════════════════════════════════

    private function analyzeSegment(int $wid, string $b64, int $segNo, int $segTotal, array $prevHeads): ?array
    {
        $prompt = $this->buildPrompt($segNo, $segTotal, $prevHeads);
        $text = $this->callVision($wid, $b64, $prompt);
        if (!$text) return null;

        $parsed = $this->parseJson($text);
        return is_array($parsed) ? $parsed : null;
    }

    private function buildPrompt(int $segNo, int $segTotal, array $prevHeads): string
    {
        $segInfo = $segTotal > 1
            ? "Dies ist Segment {$segNo} von {$segTotal} eines langen Seiten-Screenshots (von oben nach unten geschnitten, mit Überlappung)."
            : "Dies ist der komplette Screenshot der Seite.";

        $dedupe = '';
        if (!empty($prevHeads)) {
            $list = implode("\n- ", $prevHeads);
            $dedupe = "\nBEREITS ERFASSTE SECTIONS (aus vorherigen Segmenten — NICHT erneut ausgeben, auch wenn sie oben im Bild angeschnitten sichtbar sind):\n- {$list}\n";
        }
        $skipPartial = $segTotal > 1 && $segNo > 1
            ? "Wenn die oberste Section nur angeschnitten/unvollständig sichtbar ist UND sie in der Liste oben steht: überspringen.\n"
            : '';

        return <<<PROMPT
Du bist ein Pixel-genauer Webdesign-Analyst. Baue diesen Webseiten-Screenshot 1:1 als JSON im folgenden Page-Builder-Schema nach. {$segInfo}
{$dedupe}{$skipPartial}
ANTWORTE AUSSCHLIESSLICH MIT VALIDEM JSON. Kein Markdown, keine Kommentare, kein Text davor/danach.

SCHEMA:
{
  "globalStyles": {"primaryColor":"#hex","bgColor":"#hex","textColor":"#hex","fontFamily":"Inter|Poppins|Montserrat|DM Sans|Roboto|Open Sans"},
  "sections": [
    {
      "bg": "#hex ODER linear-gradient(...)",
      "padding": "z.B. 80px 0",
      "columns": [
        {"width": "1", "elements": [ ...Elemente... ]}
      ]
    }
  ]
}

ERLAUBTE SPALTENBREITEN pro Section: "1" | "1/2" | "1/3" | "2/3" | "1/4" | "3/4"
2-spaltiges Hero (Text links, Bild rechts) = zwei Columns mit "1/2". 3er-Karten-Grid = drei Columns "1/3".

ERLAUBTE ELEMENT-TYPEN (exakte content/styles Felder):
- headline: {"type":"headline","content":{"text":"...","tag":"h1|h2|h3"},"styles":{"fontSize":"42px","fontWeight":"800","color":"#hex","textAlign":"left|center|right","lineHeight":"1.15","margin":"0 0 16px"}}
- text: {"type":"text","content":{"text":"..."},"styles":{"fontSize":"16px","color":"#hex","textAlign":"...","lineHeight":"1.7","maxWidth":"640px","margin":"0 auto"}}
- button: {"type":"button","content":{"text":"...","url":"#"},"styles":{"bgColor":"#hex oder linear-gradient(...)","color":"#hex","padding":"16px 36px","borderRadius":"12px","fontSize":"17px","textAlign":"left|center|right"}}
- image: {"type":"image","content":{"src":"","alt":"kurze Beschreibung des Bildes im Original","borderRadius":"16px"},"styles":{"maxWidth":"100%","textAlign":"center"}} — src IMMER leer lassen!
- video: {"type":"video","content":{"embedUrl":""}}
- list: {"type":"list","content":{"items":["Punkt 1","Punkt 2"],"icon":"✓"},"styles":{"fontSize":"16px","maxWidth":"620px","margin":"0 auto"}}
- testimonial: {"type":"testimonial","content":{"quote":"...","author":"...","rating":5}}
- faq: {"type":"faq","content":{"items":[{"question":"...","answer":"..."}]},"styles":{"maxWidth":"700px","margin":"0 auto"}}
- price_box: {"type":"price_box","content":{"title":"...","price":"€97","features":["..."],"buttonText":"...","buttonUrl":"#"},"styles":{"maxWidth":"420px","margin":"0 auto"}}
- icon: {"type":"icon","content":{"icon":"🛡️"},"styles":{"fontSize":"48px","textAlign":"center"}}
- countdown: {"type":"countdown","content":{"label":"Angebot endet in:"}}
- star_rating: {"type":"star_rating","content":{"rating":4.8,"count":1200,"label":"Bewertungen"}}
- counter: {"type":"counter","content":{"items":[{"number":"10000","suffix":"+","label":"Kunden"}]}}
- spacer: {"type":"spacer","content":{"height":"32px"}}
- divider: {"type":"divider","styles":{"color":"#e2e8f0"}}
- email_optin: {"type":"email_optin","content":{"headline":"...","btn_text":"...","btn_color":"#hex","placeholder":"Deine E-Mail"}}

REGELN FÜR MAXIMALE PRÄZISION:
1. Gehe den Screenshot Section für Section von OBEN nach UNTEN durch. Jede visuell abgegrenzte Zone (Farbwechsel, großer Abstand) = eigene Section.
2. TEXTE WÖRTLICH übernehmen — jede Headline, jeden Button-Text, jede Subheadline, jeden Listenpunkt exakt wie im Bild (gleiche Sprache, gleiche Schreibweise).
3. FARBEN als HEX präzise schätzen: Section-Hintergründe, Textfarben, Button-Farben. Gradients als linear-gradient(135deg,#a,#b) angeben.
4. GRÖSSEN in px schätzen: Headline-Größen, Button-Padding, Border-Radius, Section-Padding.
5. SPALTEN-LAYOUT exakt abbilden: Text neben Bild = 2 Columns. Karten nebeneinander = mehrere Columns. Untereinander = 1 Column.
6. Ausrichtung (textAlign) pro Element wie im Original.
7. Bilder: src leer, aber alt beschreibt präzise was zu sehen ist (z.B. "Portraitfoto Coach, lächelnd, Büro-Hintergrund").
8. Navigation/Header oben und Footer unten NICHT als Section ausgeben — nur der Seiteninhalt dazwischen.
9. Nichts erfinden, nichts weglassen, nichts "verbessern" — 1:1 wie im Screenshot.
PROMPT;
    }

    /**
     * Vision-Call: Gemini 2.5 Flash → Gemini 2.0 Flash → OpenAI GPT-4o.
     */
    private function callVision(int $wid, string $b64, string $prompt): ?string
    {
        $errors = [];

        $geminiKey = IntegrationKeyHelper::getKey('gemini', $wid);
        if ($geminiKey) {
            foreach (['gemini-2.5-flash', 'gemini-2.0-flash'] as $model) {
                try {
                    $text = $this->callGemini($geminiKey, $model, $b64, $prompt);
                    if ($text) { $this->meta['model'] = $model; return $text; }
                } catch (\Throwable $e) {
                    $errors[] = "{$model}: " . $e->getMessage();
                }
            }
        } else { $errors[] = 'Gemini: kein Key'; }

        $openaiKey = IntegrationKeyHelper::getKey('openai', $wid);
        if ($openaiKey) {
            try {
                $text = $this->callOpenAI($openaiKey, $b64, $prompt);
                if ($text) { $this->meta['model'] = 'gpt-4o'; return $text; }
            } catch (\Throwable $e) {
                $errors[] = 'gpt-4o: ' . $e->getMessage();
            }
        } else { $errors[] = 'OpenAI: kein Key'; }

        error_log('[ScreenshotClone] Vision fehlgeschlagen: ' . implode(' | ', $errors));
        throw new \RuntimeException('Bild-Analyse fehlgeschlagen: ' . implode(' | ', $errors));
    }

    private function callGemini(string $key, string $model, string $b64, string $prompt): ?string
    {
        $payload = json_encode([
            'contents' => [[ 'parts' => [
                ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => $b64]],
                ['text' => $prompt],
            ]]],
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 8192,
                'responseMimeType' => 'application/json',
            ],
        ]);
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => self::VISION_TIMEOUT,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err) throw new \RuntimeException('cURL: ' . $err);
        if ($code >= 400) {
            $d = json_decode($body, true);
            throw new \RuntimeException($d['error']['message'] ?? "HTTP {$code}");
        }
        $d = json_decode($body, true);
        $text = $d['candidates'][0]['content']['parts'][0]['text'] ?? null;
        $this->meta['tokens'] += ($d['usageMetadata']['promptTokenCount'] ?? 0) + ($d['usageMetadata']['candidatesTokenCount'] ?? 0);
        return $text ? trim($text) : null;
    }

    private function callOpenAI(string $key, string $b64, string $prompt): ?string
    {
        $payload = json_encode([
            'model' => 'gpt-4o',
            'max_tokens' => 8192,
            'temperature' => 0.1,
            'response_format' => ['type' => 'json_object'],
            'messages' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'image_url', 'image_url' => ['url' => "data:image/jpeg;base64,{$b64}", 'detail' => 'high']],
                    ['type' => 'text', 'text' => $prompt],
                ],
            ]],
        ]);
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => self::VISION_TIMEOUT,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code >= 400) {
            $d = json_decode($body, true);
            throw new \RuntimeException($d['error']['message'] ?? "HTTP {$code}");
        }
        $d = json_decode($body, true);
        $text = $d['choices'][0]['message']['content'] ?? null;
        $this->meta['tokens'] += ($d['usage']['prompt_tokens'] ?? 0) + ($d['usage']['completion_tokens'] ?? 0);
        return $text ? trim($text) : null;
    }

    // ═══════════════════════════════════════════════════════════
    // MERGE + VALIDIERUNG
    // ═══════════════════════════════════════════════════════════

    /** Signatur einer Section = erster nicht-leerer Headline/Text (normalisiert). */
    private function sectionSignature(array $sec): string
    {
        foreach (($sec['columns'] ?? []) as $col) {
            foreach (($col['elements'] ?? []) as $el) {
                $t = $el['type'] ?? '';
                $txt = $el['content']['text'] ?? $el['content']['quote'] ?? $el['content']['title'] ?? '';
                if (in_array($t, ['headline', 'text', 'testimonial', 'price_box']) && trim($txt) !== '') {
                    return mb_strtolower(preg_replace('/\s+/u', ' ', mb_substr(trim($txt), 0, 60)));
                }
            }
        }
        return '';
    }

    private function validateGlobalStyles(array $gs): array
    {
        return [
            'primaryColor' => $this->safeColor($gs['primaryColor'] ?? '', '#8b5cf6'),
            'bgColor'      => $this->safeColor($gs['bgColor'] ?? '', '#ffffff'),
            'textColor'    => $this->safeColor($gs['textColor'] ?? '', '#1f2937'),
            'fontFamily'   => $this->safeFont($gs['fontFamily'] ?? 'Inter'),
        ];
    }

    private function validateSection(array $sec): ?array
    {
        $cols = [];
        foreach (array_slice((array)($sec['columns'] ?? []), 0, 4) as $col) {
            $els = [];
            foreach (array_slice((array)($col['elements'] ?? []), 0, 30) as $el) {
                $v = $this->validateElement($el);
                if ($v) $els[] = $v;
            }
            if (empty($els)) continue;
            $w = (string)($col['width'] ?? '1');
            if (!in_array($w, self::ALLOWED_WIDTHS, true)) $w = '1';
            $cols[] = ['id' => 'c_' . $this->rid(), 'width' => $w, 'elements' => $els];
        }
        if (empty($cols)) return null;

        $bg = (string)($sec['bg'] ?? '#ffffff');
        if (!$this->isColorOrGradient($bg)) $bg = '#ffffff';
        $pad = (string)($sec['padding'] ?? '60px 0');
        if (!preg_match('/^[0-9a-z% .-]+$/i', $pad)) $pad = '60px 0';

        return ['id' => 's_' . $this->rid(), 'bg' => $bg, 'padding' => $pad, 'bgImage' => '', 'columns' => $cols];
    }

    private function validateElement(array $el): ?array
    {
        $type = (string)($el['type'] ?? '');
        $content = is_array($el['content'] ?? null) ? $el['content'] : [];
        $styles  = is_array($el['styles'] ?? null) ? $el['styles'] : [];

        // Unbekannter Typ mit Text → als text-Element retten, sonst verwerfen
        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            $txt = trim((string)($content['text'] ?? ''));
            if ($txt === '') return null;
            $type = 'text';
            $content = ['text' => $txt];
        }

        // html-Elemente aus Vision nicht zulassen (XSS-Risiko + kaum editierbar)
        if ($type === 'html') return null;

        // Styles: nur skalare Werte, gefährliche Zeichen raus
        $safeStyles = [];
        foreach ($styles as $k => $v) {
            if (!is_scalar($v)) continue;
            $v = trim((string)$v);
            if ($v === '' || mb_strlen($v) > 120) continue;
            if (preg_match('/[<>;{}]|url\s*\(/i', $v) && !str_starts_with($v, 'linear-gradient')) continue;
            $safeStyles[preg_replace('/[^a-zA-Z]/', '', (string)$k)] = $v;
        }

        // Bild: src nie aus Vision übernehmen → neutraler Platzhalter, alt behalten
        if ($type === 'image') {
            $alt = mb_substr(trim((string)($content['alt'] ?? 'Bild')), 0, 200);
            $content = [
                'src' => 'https://placehold.co/900x560/f1f5f9/94a3b8?text=' . rawurlencode('Bild ersetzen'),
                'alt' => $alt ?: 'Bild',
                'borderRadius' => (string)($content['borderRadius'] ?? '12px'),
            ];
        }

        // Video: nur leere oder https-Embed-URLs
        if ($type === 'video') {
            $u = trim((string)($content['embedUrl'] ?? ''));
            $content['embedUrl'] = (str_starts_with($u, 'https://')) ? $u : '';
        }

        // Listen/FAQ/Features: Strings normalisieren
        if ($type === 'list' && isset($content['items'])) {
            $content['items'] = array_values(array_filter(array_map(
                fn($i) => is_string($i) ? $i : (string)($i['text'] ?? ''),
                (array)$content['items']
            ), fn($s) => trim($s) !== ''));
        }
        if ($type === 'faq' && isset($content['items'])) {
            $content['items'] = array_values(array_filter(array_map(function ($f) {
                $q = trim((string)($f['question'] ?? $f['q'] ?? ''));
                $a = trim((string)($f['answer'] ?? $f['a'] ?? ''));
                return $q !== '' ? ['question' => $q, 'answer' => $a] : null;
            }, (array)$content['items'])));
        }

        return ['id' => 'e_' . $this->rid(), 'type' => $type, 'content' => $content, 'styles' => $safeStyles];
    }

    private function safeColor(string $c, string $fallback): string
    {
        $c = trim($c);
        return preg_match('/^#[0-9a-fA-F]{3,8}$/', $c) ? $c : $fallback;
    }

    private function isColorOrGradient(string $v): bool
    {
        $v = trim($v);
        if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $v)) return true;
        if (preg_match('/^linear-gradient\([0-9a-zA-Z#,.\s%()-]+\)$/', $v)) return true;
        return false;
    }

    private function safeFont(string $f): string
    {
        $allowed = ['Inter','Poppins','Montserrat','DM Sans','Roboto','Open Sans','Lato','Nunito'];
        $f = trim($f);
        foreach ($allowed as $a) { if (strcasecmp($a, $f) === 0) return $a; }
        return 'Inter';
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', trim($c));
        $c = preg_replace('/\s*```$/m', '', $c);
        $p = json_decode($c, true);
        if (!is_array($p) && preg_match('/\{[\s\S]*\}/m', $c, $m)) $p = json_decode($m[0], true);
        return is_array($p) ? $p : null;
    }

    private function rid(): string { return substr(md5(microtime() . random_int(0, 999999)), 0, 6); }
}
