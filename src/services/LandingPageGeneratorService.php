<?php
/**
 * glulando.de — Landing Page Generator Service v1.0
 *
 * Generiert page_data JSON im exakten Page-Builder-Format.
 * Speichert als Draft → User editiert im Builder → Publish via PageCreditCalculator.
 *
 * Zwei Credit-Momente:
 *   1. KI-Generierung (dieser Service) → feature_key: landing_wizard / web_optin / web_salespage
 *   2. Publish (PageCreditCalculator)   → berechnet nach Elementen
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LandingPageGeneratorService
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;

    /** Seitentyp → Section-Struktur-Template */
    private const TEMPLATES = [
        'optin' => [
            'sections' => ['hero_2col', 'benefits', 'author', 'cta'],
            'feature_key' => 'web_optin',
        ],
        'salespage' => [
            'sections' => ['hero_2col', 'problem', 'benefits', 'testimonials', 'price_box', 'faq', 'cta'],
            'feature_key' => 'web_salespage',
        ],
        'vsl_page' => [
            'sections' => ['hero', 'video', 'cta', 'price_box'],
            'feature_key' => 'web_vsl_page',
        ],
        'thankyou' => [
            'sections' => ['hero', 'next_steps'],
            'feature_key' => 'web_thankyou',
        ],
        'funnel' => [
            'sections' => ['hero_2col', 'problem', 'benefits', 'testimonials', 'price_box', 'guarantee', 'faq', 'cta'],
            'feature_key' => 'web_funnel_complete',
        ],
    ];

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->ai      = new AiService();
        $this->credits = new CreditService();
    }

    /**
     * Generiert eine komplette Landing Page als Draft.
     *
     * @param int    $webappId
     * @param int    $userId
     * @param string $pageType   optin|salespage|vsl_page|thankyou|funnel
     * @param array  $context    {product, audience, problem, tone, price, cta_text, ...}
     * @param string $style      modern|bold|clean|dark|warm
     * @return array {page_id, slug, credits_used, editor_url}
     */
    public function generate(int $webappId, int $userId, string $pageType, array $context, string $style = 'modern'): array
    {
        $template = self::TEMPLATES[$pageType] ?? self::TEMPLATES['salespage'];
        $featureKey = $template['feature_key'];

        // Credit-Check
        $cost = $this->credits->getCost($featureKey, $webappId);
        if (!$this->credits->hasCredits($userId, $webappId, $cost)) {
            throw new \RuntimeException("Nicht genug Credits. Benoetigt: {$cost}");
        }

        // KI-Prompt bauen
        $prompt = $this->buildPrompt($pageType, $template['sections'], $context, $style);

        // KI aufrufen
        $model = $this->ai->resolveModel($webappId, 'coaching');
        $aiResult = $this->ai->chat(
            $prompt['system'],
            [['role' => 'user', 'content' => $prompt['user']]],
            $model,
            $webappId,
            0.7,
            4096
        );

        // JSON aus Antwort extrahieren
        $pageData = $this->extractPageData($aiResult['content'], $style, $context);
        if (!$pageData) {
            throw new \RuntimeException('KI-Antwort konnte nicht als page_data geparst werden.');
        }

        // Slug generieren
        $product = $context['product'] ?? 'seite';
        $slugBase = $this->slugify(mb_substr($product, 0, 40));
        $slug = $slugBase . '-' . substr(md5(microtime()), 0, 4);

        // Title aus Kontext
        $title = $context['title'] ?? $context['product'] ?? 'KI-generierte Seite';

        // In DB speichern als Draft
        $pageId = $this->db->insert(
            "INSERT INTO landing_pages (webapp_id, title, slug, page_type, page_data, status, publish_count, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, 'draft', 0, ?, NOW())",
            [$webappId, $title, $slug, $pageType, json_encode($pageData, JSON_UNESCAPED_UNICODE), $userId]
        );

        // Credits abziehen
        $desc = "KI-Generierung: {$title} ({$pageType})";
        $newBalance = $this->credits->deduct($userId, $webappId, $featureKey, $desc);

        return [
            'page_id'      => $pageId,
            'slug'         => $slug,
            'page_type'    => $pageType,
            'credits_used' => $cost,
            'balance'      => $newBalance,
            'editor_url'   => "/admin/page-builder/{$pageId}",
            'model'        => $aiResult['model'],
            'tokens'       => $aiResult['tokens_used'],
        ];
    }

    /**
     * Baut System- und User-Prompt fuer die KI.
     */
    private function buildPrompt(string $pageType, array $sectionTypes, array $ctx, string $style): array
    {
        $sectionList = implode(', ', $sectionTypes);
        $product  = $ctx['product'] ?? 'Produkt';
        $audience = $ctx['audience'] ?? 'Zielgruppe';
        $problem  = $ctx['problem'] ?? '';
        $tone     = $ctx['tone'] ?? 'professionell';
        $price    = $ctx['price'] ?? '';
        $ctaText  = $ctx['cta_text'] ?? 'Jetzt starten';

        $colorMap = [
            'modern' => ['primary' => '#8b5cf6', 'bg' => '#ffffff', 'text' => '#1f2937'],
            'bold'   => ['primary' => '#ef4444', 'bg' => '#0f172a', 'text' => '#f1f5f9'],
            'clean'  => ['primary' => '#3b82f6', 'bg' => '#ffffff', 'text' => '#334155'],
            'dark'   => ['primary' => '#a78bfa', 'bg' => '#1e1b4b', 'text' => '#e2e8f0'],
            'warm'   => ['primary' => '#f59e0b', 'bg' => '#fffbeb', 'text' => '#451a03'],
        ];
        $colors = $colorMap[$style] ?? $colorMap['modern'];

        $system = "Du bist ein Conversion-Copywriter. Erstelle eine {$pageType}-Seite als JSON.\n\n"
            . "ANTWORT-FORMAT: Antworte NUR mit einem JSON-Objekt. Kein Markdown, keine Erklaerung.\n\n"
            . "Das JSON muss exakt dieses Format haben:\n"
            . "{\n"
            . "  \"sections\": [\n"
            . "    {\n"
            . "      \"id\": \"s_XXXXX\",\n"
            . "      \"bg\": \"#ffffff\",\n"
            . "      \"padding\": \"60px 0\",\n"
            . "      \"columns\": [\n"
            . "        {\n"
            . "          \"id\": \"c_XXXXX\",\n"
            . "          \"width\": \"1\",\n"
            . "          \"elements\": [\n"
            . "            {\n"
            . "              \"id\": \"e_XXXXX\",\n"
            . "              \"type\": \"headline|text|button|image|testimonial|faq|list|price_box|divider|spacer|video\",\n"
            . "              \"content\": { ... },\n"
            . "              \"styles\": { ... }\n"
            . "            }\n"
            . "          ]\n"
            . "        }\n"
            . "      ]\n"
            . "    }\n"
            . "  ],\n"
            . "  \"globalStyles\": {\n"
            . "    \"fontFamily\": \"Inter\",\n"
            . "    \"primaryColor\": \"{$colors['primary']}\",\n"
            . "    \"bgColor\": \"{$colors['bg']}\",\n"
            . "    \"textColor\": \"{$colors['text']}\"\n"
            . "  }\n"
            . "}\n\n"
            . "ELEMENT-TYPEN:\n"
            . "- headline: {\"text\":\"...\", \"tag\":\"h1|h2|h3\", \"html\":\"...\"}, styles: {fontSize, fontWeight, textAlign, color}\n"
            . "- text: {\"text\":\"...\", \"html\":\"...\"}, styles: {fontSize, textAlign, color}\n"
            . "- button: {\"text\":\"...\", \"url\":\"#\", \"subtext\":\"\"}, styles: {bgColor, color, fontSize, padding, borderRadius}\n"
            . "- list: {\"variant\":\"check\", \"items\":[{\"text\":\"...\", \"icon\":\"✓\"}]}, styles: {iconColor}\n"
            . "- testimonial: {\"quote\":\"...\", \"author\":\"...\", \"rating\":5}\n"
            . "- faq: {\"items\":[{\"question\":\"...\", \"answer\":\"...\"}]}\n"
            . "- price_box: {\"title\":\"...\", \"price\":\"...\", \"features\":[\"...\"], \"buttonText\":\"...\", \"buttonUrl\":\"#\"}\n"
            . "- divider: {}, styles: {color, thickness}\n"
            . "- spacer: {\"height\":\"40px\"}\n\n"
            . "REGELN:\n"
            . "- Jede ID muss einzigartig sein (Format: s_XXXXX, c_XXXXX, e_XXXXX)\n"
            . "- 2-Spalten: width \"1/2\" + \"1/2\" oder \"2/3\" + \"1/3\"\n"
            . "- Texte auf Deutsch, ueberzeugend, conversion-optimiert\n"
            . "- Ton: {$tone}\n"
            . "- Sektionen die du erstellen sollst: {$sectionList}";

        $user = "Erstelle eine {$pageType}-Seite fuer:\n"
            . "- Produkt/Angebot: {$product}\n"
            . "- Zielgruppe: {$audience}\n"
            . ($problem ? "- Problem: {$problem}\n" : '')
            . ($price ? "- Preis: {$price}\n" : '')
            . "- CTA-Text: {$ctaText}\n"
            . "- Stil: {$style}\n\n"
            . "Antworte NUR mit dem JSON-Objekt.";

        return ['system' => $system, 'user' => $user];
    }

    /**
     * Extrahiert page_data JSON aus KI-Antwort.
     */
    private function extractPageData(string $aiContent, string $style, array $ctx): ?array
    {
        // Markdown-Fences entfernen
        $clean = preg_replace('/^```(?:json)?\s*/m', '', $aiContent);
        $clean = preg_replace('/```\s*$/m', '', $clean);
        $clean = trim($clean);

        $data = json_decode($clean, true);

        // Fallback: JSON innerhalb von Text finden
        if (!$data && preg_match('/\{[\s\S]*"sections"[\s\S]*\}/m', $clean, $m)) {
            $data = json_decode($m[0], true);
        }

        if (!$data || !isset($data['sections']) || !is_array($data['sections'])) {
            error_log('LandingPageGenerator: JSON parsing failed. Raw: ' . mb_substr($aiContent, 0, 500));
            return null;
        }

        // globalStyles sicherstellen
        if (!isset($data['globalStyles'])) {
            $data['globalStyles'] = [
                'fontFamily'   => 'Inter',
                'primaryColor' => '#8b5cf6',
                'bgColor'      => '#ffffff',
                'textColor'    => '#1f2937',
            ];
        }

        // IDs validieren / regenerieren
        $this->ensureUniqueIds($data['sections']);

        return $data;
    }

    /**
     * Stellt sicher dass alle IDs einzigartig sind.
     */
    private function ensureUniqueIds(array &$sections): void
    {
        $usedIds = [];
        foreach ($sections as &$sec) {
            $sec['id'] = $this->uniqueId('s', $usedIds);
            foreach ($sec['columns'] ?? [] as &$col) {
                $col['id'] = $this->uniqueId('c', $usedIds);
                foreach ($col['elements'] ?? [] as &$el) {
                    $el['id'] = $this->uniqueId('e', $usedIds);
                }
            }
        }
    }

    private function uniqueId(string $prefix, array &$used): string
    {
        do {
            $id = $prefix . '_' . substr(bin2hex(random_bytes(3)), 0, 5);
        } while (isset($used[$id]));
        $used[$id] = true;
        return $id;
    }

    private function slugify(string $text): string
    {
        $text = mb_strtolower($text);
        $map = ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'];
        $text = strtr($text, $map);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim($text, '-') ?: 'seite';
    }
}
