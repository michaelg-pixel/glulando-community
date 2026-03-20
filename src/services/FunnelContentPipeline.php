<?php
/**
 * FunnelContentPipeline v1.0
 * Orchestriert KI-Text (AiService) + KI-Bilder (FalAiService) fuer alle Funnel-Seiten.
 * Wird nach applyTemplate() aufgerufen und ersetzt Platzhalter durch perfekten Content.
 *
 * Flow: Funnel-Steps laden → pro Seite KI-Copy generieren → Hero-Bild generieren → page_data updaten
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelContentPipeline
{
    private Database $db;
    private AiService $ai;
    private ?FalAiService $fal = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * Enriche alle Seiten eines Funnels mit KI-Content + Bildern.
     * @return array {pages_enriched, images_generated, credits_used}
     */
    public function enrich(int $funnelId, int $wid, array $wizardState): array
    {
        $niche    = $wizardState['niche'] ?? 'Business';
        $goal     = $wizardState['goal'] ?? '';
        $price    = $wizardState['price_range'] ?? '297';
        $audience = $wizardState['audience'] ?? "Menschen im Bereich {$niche}";
        $product  = $wizardState['funnel_title'] ?? "{$niche}-Angebot";

        $steps = $this->db->query(
            "SELECT fs.id, fs.step_type, fs.title, fs.linked_page_id
             FROM funnel_steps fs WHERE fs.funnel_id = ? AND fs.linked_page_id IS NOT NULL",
            [$funnelId]
        );

        $this->initFal($wid);
        $pagesEnriched = 0;
        $imagesGenerated = 0;

        foreach ($steps as $step) {
            $page = $this->db->queryOne(
                "SELECT id, page_data FROM landing_pages WHERE id = ?", [$step->linked_page_id]
            );
            if (!$page || empty($page->page_data)) continue;

            $pageData = json_decode($page->page_data, true);
            if (!$pageData || empty($pageData['sections'])) continue;

            // 1) KI-Copy generieren
            $aiContent = $this->generateCopy($step->step_type, $niche, $goal, $price, $audience, $product, $step->title, $wid);
            if ($aiContent) {
                $pageData = $this->applyCopy($pageData, $aiContent, $step->step_type);
                $pagesEnriched++;
            }

            // 2) Hero-Bild generieren
            $imageUrl = $this->generateImage($step->step_type, $niche, $product, $wid);
            if ($imageUrl) {
                $pageData = $this->applyImage($pageData, $imageUrl);
                $imagesGenerated++;
            }

            // 3) page_data updaten
            $this->db->execute(
                "UPDATE landing_pages SET page_data = ? WHERE id = ?",
                [json_encode($pageData, JSON_UNESCAPED_UNICODE), $page->id]
            );
        }

        return ['pages_enriched' => $pagesEnriched, 'images_generated' => $imagesGenerated, 'credits_used' => $pagesEnriched + $imagesGenerated];
    }

    // ─── KI-Copy generieren ───────────────────────────────────

    private function generateCopy(string $type, string $niche, string $goal, string $price, string $audience, string $product, string $title, int $wid): ?array
    {
        $typeLabel = $this->typeLabel($type);
        $system = "Du bist ein Elite-Conversion-Copywriter fuer den DACH-Markt. Deutsch, Du-Form.\n"
            . "Erstelle Texte fuer eine {$typeLabel}-Seite.\n\n"
            . "KONTEXT:\n"
            . "- Nische: {$niche}\n- Ziel: {$goal}\n- Preis: {$price}\n"
            . "- Zielgruppe: {$audience}\n- Produkt: {$product}\n- Seitentitel: {$title}\n\n"
            . "REGELN:\n"
            . "- Ueberzeugend, emotional, conversion-optimiert\n"
            . "- Spezifisch fuer die Nische (keine generischen Texte!)\n"
            . "- Konkrete Zahlen und Ergebnisse wenn moeglich\n"
            . "- Power-Words, Dringlichkeit, Social Proof\n\n"
            . "ANTWORT als JSON (NUR JSON, kein Markdown):\n"
            . $this->copySchema($type);

        try {
            $result = $this->ai->chat($system, [['role' => 'user', 'content' => "Erstelle jetzt die Texte fuer die {$typeLabel}-Seite."]], '', $wid, 0.8, 2048);
            $content = $result['content'] ?? '';
            $clean = preg_replace('/^```(?:json)?\s*/m', '', $content);
            $clean = preg_replace('/```\s*$/m', '', trim($clean));
            $parsed = json_decode($clean, true);
            if (!$parsed && preg_match('/\{[\s\S]*\}/m', $clean, $m)) {
                $parsed = json_decode($m[0], true);
            }
            return $parsed;
        } catch (\Throwable $e) {
            error_log("FunnelContentPipeline copy error: " . $e->getMessage());
            return null;
        }
    }

    private function copySchema(string $type): string
    {
        return match ($type) {
            'optin' => '{"headline":"...","subheadline":"...","benefits":["...","...","...","..."],"cta_text":"...","cta_subtext":"...","testimonial_quote":"...","testimonial_author":"..."}',
            'salespage' => '{"headline":"...","subheadline":"...","problem":"...","solution":"...","benefits":["...","...","...","...","..."],"cta_text":"...","testimonials":[{"quote":"...","author":"..."},{"quote":"...","author":"..."}],"faq":[{"q":"...","a":"..."},{"q":"...","a":"..."},{"q":"...","a":"..."}]}',
            'vsl' => '{"headline":"...","subheadline":"...","cta_text":"...","cta_subtext":"..."}',
            'thankyou' => '{"headline":"...","subheadline":"...","steps":["...","...","..."]}',
            'checkout' => '{"headline":"...","trust_points":["...","...","..."]}',
            'upsell' => '{"headline":"...","offer_text":"...","cta_text":"...","features":["...","...","..."]}',
            'downsell' => '{"headline":"...","offer_text":"...","cta_text":"...","features":["...","...","..."]}',
            default => '{"headline":"...","subheadline":"...","cta_text":"..."}',
        };
    }

    // ─── Copy auf page_data anwenden ──────────────────────────

    private function applyCopy(array $pageData, array $copy, string $type): array
    {
        foreach ($pageData['sections'] as &$sec) {
            foreach ($sec['columns'] ?? [] as &$col) {
                foreach ($col['elements'] ?? [] as &$el) {
                    $this->patchElement($el, $copy, $type);
                }
            }
        }
        return $pageData;
    }

    private function patchElement(array &$el, array $copy, string $type): void
    {
        $t = $el['type'] ?? '';
        $c = &$el['content'];

        if ($t === 'headline' && !empty($copy['headline']) && ($c['tag'] ?? '') === 'h1') {
            $c['text'] = $copy['headline'];
        }
        if ($t === 'headline' && !empty($copy['subheadline']) && ($c['tag'] ?? '') === 'h2' && str_contains(mb_strtolower($c['text'] ?? ''), 'kennst')) {
            $c['text'] = $copy['subheadline'] ?? $c['text'];
        }
        if ($t === 'text' && !empty($copy['problem']) && str_contains($c['html'] ?? '', 'versucht')) {
            $c['html'] = '<p>' . $copy['problem'] . '</p>' . (!empty($copy['solution']) ? '<p><strong>' . $copy['solution'] . '</strong></p>' : '');
        }
        if ($t === 'list' && !empty($copy['benefits'])) {
            $c['items'] = is_array($copy['benefits'][0] ?? null) ? $copy['benefits'] : array_map(fn($b) => $b, $copy['benefits']);
        }
        if ($t === 'button' && !empty($copy['cta_text'])) {
            $c['text'] = $copy['cta_text'];
            if (!empty($copy['cta_subtext'])) $c['subtext'] = $copy['cta_subtext'];
        }
        if ($t === 'testimonial' && !empty($copy['testimonials'][0])) {
            $tm = array_shift($copy['testimonials']);
            $c['quote'] = $tm['quote'] ?? $c['quote'];
            $c['author'] = $tm['author'] ?? $c['author'];
        } elseif ($t === 'testimonial' && !empty($copy['testimonial_quote'])) {
            $c['quote'] = $copy['testimonial_quote'];
            $c['author'] = $copy['testimonial_author'] ?? $c['author'];
        }
        if ($t === 'faq' && !empty($copy['faq'])) {
            $c['items'] = array_map(fn($f) => ['q' => $f['q'], 'a' => $f['a']], $copy['faq']);
        }
    }

    // ─── KI-Bild generieren ───────────────────────────────────

    private function generateImage(string $type, string $niche, string $product, int $wid): ?string
    {
        if (!$this->fal) return null;
        $shouldGenerate = in_array($type, ['optin', 'salespage', 'vsl', 'upsell']);
        if (!$shouldGenerate) return null;

        $promptMap = [
            'optin'     => "Professional hero image for a free guide about {$niche}. Clean, modern, inspiring, lifestyle photography style. No text.",
            'salespage' => "Premium hero image for an online program about {$niche}. Aspirational, successful, transformation. No text overlay.",
            'vsl'       => "Cinematic thumbnail for a video about {$niche} success secrets. Bold, attention-grabbing, professional. No text.",
            'upsell'    => "Exclusive premium offer visual for {$niche}. Gold/premium feel, luxurious, VIP. No text.",
        ];
        $prompt = $promptMap[$type] ?? "Professional image for {$niche}. Modern, clean. No text.";

        try {
            $result = $this->fal->generateImage($prompt, [
                'model' => 'fal-ai/flux/schnell',
                'size' => 'landscape_16_9',
                'count' => 1,
            ]);
            return $result['data']['images'][0]['url'] ?? null;
        } catch (\Throwable $e) {
            error_log("FunnelContentPipeline image error: " . $e->getMessage());
            return null;
        }
    }

    private function applyImage(array $pageData, string $imageUrl): array
    {
        $applied = false;
        foreach ($pageData['sections'] as &$sec) {
            if ($applied) break;
            foreach ($sec['columns'] ?? [] as &$col) {
                foreach ($col['elements'] ?? [] as &$el) {
                    if (($el['type'] ?? '') === 'image' && empty($el['content']['src'])) {
                        $el['content']['src'] = $imageUrl;
                        $applied = true;
                        break 2;
                    }
                }
            }
        }
        // Kein leeres image-Element? Bild in erste Section einfuegen
        if (!$applied && !empty($pageData['sections'][0]['columns'][0]['elements'])) {
            $imgEl = [
                'id' => 'e_img_' . substr(md5(uniqid((string)mt_rand(), true)), 0, 6),
                'type' => 'image',
                'content' => ['src' => $imageUrl, 'alt' => 'Hero Image', 'borderRadius' => '16px'],
                'styles' => (object)['maxWidth' => '100%'],
            ];
            array_splice($pageData['sections'][0]['columns'][0]['elements'], 1, 0, [$imgEl]);
        }
        return $pageData;
    }

    // ─── Helpers ──────────────────────────────────────────────

    private function initFal(int $wid): void
    {
        try {
            $key = IntegrationKeyHelper::getKey($wid, 'fal_ai');
            if (!$key) $key = getenv('FAL_AI_API_KEY') ?: '';
            if ($key) $this->fal = new FalAiService($key);
        } catch (\Throwable $e) {
            $this->fal = null;
        }
    }

    private function typeLabel(string $type): string
    {
        return match ($type) {
            'optin' => 'Opt-in / Lead-Magnet',
            'salespage' => 'Sales-Page',
            'vsl' => 'Video Sales Letter',
            'thankyou' => 'Danke-Seite',
            'checkout' => 'Checkout',
            'upsell' => 'Upsell',
            'downsell' => 'Downsell',
            default => $type,
        };
    }
}
