<?php
/**
 * glulando.de — Affiliate AI Enricher v1.0 (LITE Phase 3.1)
 *
 * Reichert Produkt-Daten aus dem DS24-Sales-Page-Fetch mit KI an:
 *  - generiert Pitch-Hint ("wann soll KI das empfehlen")
 *  - verbessert Beschreibung wenn OG-Description zu werblich/leer
 *
 * Nutzt bestehenden AiService (Tenant-Key oder Plattform-Fallback).
 * Bei Fehlern: returnt einfach Original-Daten ohne Enrichment —
 * Admin kann manuell ausfuellen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AffiliateAiEnricher
{
    private AiService $ai;
    private Database $db;

    public function __construct()
    {
        $this->ai = new AiService();
        $this->db = Database::getInstance();
    }

    /**
     * Reichert Produkt-Daten an. Returnt das Original-Array mit
     * zusaetzlichen Keys: 'ai_pitch_hint', 'description_improved'.
     *
     * @param array $product  Output von Ds24SalesPageFetcher::fetchByPromolink
     * @param int   $webappId Tenant-Webapp fuer AiService-Key-Resolution
     */
    public function enrich(array $product, int $webappId): array
    {
        $product['ai_pitch_hint'] = '';
        $product['ai_enriched']   = false;

        $name = trim((string)($product['name'] ?? ''));
        $description = trim((string)($product['description'] ?? ''));
        if ($name === '' && $description === '') return $product;

        $niche = $this->getWebappNiche($webappId);
        $audienceLabel = self::nicheToAudience($niche);

        $systemPrompt = "Du bist Affiliate-Marketing-Experte. Du erhaeltst ein DS24-Produkt und musst entscheiden, wann eine KI dieses Produkt einem Community-Member empfehlen sollte.\n\n"
            . "REGELN:\n"
            . "- Antworte AUSSCHLIESSLICH im JSON-Format. Kein Markdown, keine Erklaerung.\n"
            . "- Pitch-Hint: max 220 Zeichen, Format \"Wenn jemand nach X, Y oder Z fragt, empfehle das Produkt fuer ...\"\n"
            . "- Beschreibung: 1-2 sachliche Saetze, max 200 Zeichen, KEIN Werbe-Sprech.";

        $userMsg = "PRODUKT:\nName: {$name}\nBeschreibung: " . mb_substr($description, 0, 800) . "\n\n"
            . "COMMUNITY-ZIELGRUPPE: {$audienceLabel}\n\n"
            . "Antworte im JSON-Format:\n"
            . '{"pitch_hint": "...", "description": "..."}';

        try {
            $model = $this->ai->resolveModel($webappId, 'coaching');
            $res = $this->ai->chat($systemPrompt, [['role' => 'user', 'content' => $userMsg]], $model, $webappId, 0.4, 350);
            $content = trim($res['content'] ?? '');
            $parsed = self::parseJsonResponse($content);

            if (!empty($parsed['pitch_hint'])) {
                $product['ai_pitch_hint'] = mb_substr(trim($parsed['pitch_hint']), 0, 250);
                $product['ai_enriched']   = true;
            }
            if (!empty($parsed['description']) && mb_strlen($parsed['description']) > 20) {
                $product['description_improved'] = mb_substr(trim($parsed['description']), 0, 220);
            }
        } catch (\Throwable $e) {
            error_log('[AffiliateAiEnricher] enrich failed: ' . $e->getMessage());
            // Fallback: kein Enrichment — Admin fuellt manuell
        }

        return $product;
    }

    private function getWebappNiche(int $webappId): string
    {
        if ($webappId <= 0) return '';
        $row = $this->db->queryOne('SELECT niche FROM webapps WHERE id = ?', [$webappId]);
        return $row ? trim((string)($row->niche ?? '')) : '';
    }

    /**
     * Niche-Slug → menschenlesbare Zielgruppen-Beschreibung.
     */
    private static function nicheToAudience(string $niche): string
    {
        $map = [
            'fitness'         => 'Fitness- und Sport-Begeisterte, die ihren Koerper trainieren wollen',
            'ernaehrung'      => 'Menschen die sich gesund ernaehren und abnehmen wollen',
            'yoga'            => 'Yoga- und Meditations-Praktizierende',
            'mindset'         => 'Menschen mit Fokus auf Persoenlichkeitsentwicklung',
            'finanzen'        => 'Anleger und Menschen die ihre Finanzen optimieren wollen',
            'krypto'          => 'Krypto-Investoren und Trader',
            'online_business' => 'Online-Unternehmer, Coaches, Selbststaendige',
            'marketing'       => 'Marketer und Online-Werbetreibende',
            'social_media'    => 'Social-Media-Manager und Content-Creator',
            'immobilien'      => 'Immobilien-Investoren und Kaeufer',
            'beziehung'       => 'Singles und Paare zum Thema Beziehung',
            'eltern'          => 'Eltern und Familien',
            'gesundheit'      => 'Gesundheits-bewusste Menschen',
            'beauty'          => 'Beauty- und Kosmetik-Interessierte',
            'reisen'          => 'Reisende und Lifestyle-Interessierte',
            'kreativ'         => 'Kreative und Kuenstler',
            'musik'           => 'Musiker und Musik-Lernende',
            'sprachen'        => 'Sprachen-Lernende',
            'spiritualitaet'  => 'Spirituell Interessierte',
            'haustiere'       => 'Haustier-Besitzer',
            'garten'          => 'Garten- und DIY-Begeisterte',
            'tech'            => 'Tech-Enthusiasten und Programmierer',
            'ki'              => 'KI- und Tech-Interessierte',
            'coaching'        => 'Coaches, Berater und ihre Kunden',
        ];
        return $map[$niche] ?? 'Online-Community-Mitglieder';
    }

    /**
     * Robuster JSON-Parser fuer LLM-Output. Entfernt Markdown-Fences
     * und extrahiert das erste JSON-Objekt.
     */
    private static function parseJsonResponse(string $raw): ?array
    {
        if ($raw === '') return null;
        $clean = preg_replace('/```(?:json)?/', '', $raw);
        $clean = trim((string)$clean);

        $data = json_decode($clean, true);
        if (is_array($data)) return $data;

        // Fallback: erstes {...}-Objekt extrahieren
        if (preg_match('/\{.*\}/s', $clean, $m)) {
            $data = json_decode($m[0], true);
            if (is_array($data)) return $data;
        }
        return null;
    }
}
