<?php
/**
 * glulando.de — Niche Research Controller v1.3
 * v1.3: Markt wird in DB gespeichert + bei loadMore wiederverwendet
 * v1.2: + Zielmarkt-Awareness
 * v1.1: + Preisstruktur-Awareness
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CoursePricingStrategy;

class NicheResearchController
{
    private Database $db;
    private AiService $ai;

    public const MARKET_CONTEXT = [
        'DE' => ['name' => 'Deutschland/DACH', 'currency' => 'EUR', 'symbol' => "\u{20AC}", 'ppp' => 1.0,
            'notes' => 'Hohe Kaufkraft. Zertifikate/Weiterbildung sehr gefragt. Datenschutz wichtig. Preise wie EU-Standard.'],
        'US' => ['name' => 'USA', 'currency' => 'USD', 'symbol' => '$', 'ppp' => 1.0,
            'notes' => 'Groesster Markt. High-Ticket Coaching beliebt. Preise koennen hoch sein ($97-$2000). Self-improvement Kultur.'],
        'UK' => ['name' => 'Grossbritannien', 'currency' => 'GBP', 'symbol' => "\u{00A3}", 'ppp' => 0.95,
            'notes' => 'Aehnlich wie USA, etwas preissensibler. Professional Development stark.'],
        'IN' => ['name' => 'Indien', 'currency' => 'INR', 'symbol' => "\u{20B9}", 'ppp' => 0.22,
            'notes' => 'SEHR preissensibel. Kurse typisch 299-4999 INR (3-55 EUR). Exam Prep, Spoken English, Govt Job Coaching, IT/Coding extrem beliebt. Mobile-first Markt. Grosse Volumina moeglich.'],
        'BR' => ['name' => 'Brasilien', 'currency' => 'BRL', 'symbol' => 'R$', 'ppp' => 0.30,
            'notes' => 'Preise typisch R$47-497 (8-90 EUR). Social Media Marketing, Confeitaria, Emagrecimento beliebt. Instagram-Kultur.'],
        'MX' => ['name' => 'Mexiko/Latam', 'currency' => 'MXN', 'symbol' => '$', 'ppp' => 0.35,
            'notes' => 'Preise typisch $297-2997 MXN (15-150 EUR). Emprendimiento, Marketing Digital, Desarrollo Personal beliebt.'],
        'NG' => ['name' => 'Nigeria/Westafrika', 'currency' => 'NGN', 'symbol' => "\u{20A6}", 'ppp' => 0.15,
            'notes' => 'Sehr preissensibel. Tech Skills, Forex Trading, Social Media Marketing, Side Hustle beliebt. Mobile-only Markt.'],
        'PH' => ['name' => 'Philippinen', 'currency' => 'PHP', 'symbol' => "\u{20B1}", 'ppp' => 0.25,
            'notes' => 'VA/Freelancing Skills, English Teaching, E-Commerce beliebt. Preise 500-5000 PHP (8-80 EUR).'],
        'ID' => ['name' => 'Indonesien', 'currency' => 'IDR', 'symbol' => 'Rp', 'ppp' => 0.20,
            'notes' => 'Digital Marketing, Desain Grafis, Programming beliebt. Preise Rp50k-500k (3-30 EUR). Grosse Bevoelkerung.'],
        'TR' => ['name' => 'Tuerkei', 'currency' => 'TRY', 'symbol' => "\u{20BA}", 'ppp' => 0.25,
            'notes' => 'E-Ticaret, Dijital Pazarlama, Yazilim beliebt. Inflation beachten. Preise 199-2999 TRY.'],
        'PL' => ['name' => 'Polen', 'currency' => 'PLN', 'symbol' => "z\u{0142}", 'ppp' => 0.50,
            'notes' => 'IT/Programming, Business, Marketing beliebt. Preise 97-997 PLN (22-220 EUR).'],
        'ZA' => ['name' => 'Suedafrika', 'currency' => 'ZAR', 'symbol' => 'R', 'ppp' => 0.30,
            'notes' => 'Entrepreneurship, Digital Skills, Financial Literacy beliebt. Preise R199-R4999 (10-250 EUR).'],
        'AE' => ['name' => 'VAE/Golfregion', 'currency' => 'AED', 'symbol' => 'AED', 'ppp' => 0.90,
            'notes' => 'Hohe Kaufkraft. Business, Real Estate, Luxury Lifestyle beliebt. Premium-Preise moeglich.'],
        'JP' => ['name' => 'Japan', 'currency' => 'JPY', 'symbol' => "\u{00A5}", 'ppp' => 0.70,
            'notes' => 'Qualitaetsbewusst. Business Skills, Programmierung, Selbstentwicklung. Preise 2980-49800 JPY.'],
        'KR' => ['name' => 'Suedkorea', 'currency' => 'KRW', 'symbol' => "\u{20A9}", 'ppp' => 0.65,
            'notes' => 'Zertifikats-Kultur, Pruefungsvorbereitung, Tech Skills. Preise 19900-390000 KRW.'],
        'AU' => ['name' => 'Australien', 'currency' => 'AUD', 'symbol' => 'A$', 'ppp' => 0.90,
            'notes' => 'Aehnlich wie USA/UK. Preise A$47-997. Professional Development, Wellness, Business.'],
        'FR' => ['name' => 'Frankreich', 'currency' => 'EUR', 'symbol' => "\u{20AC}", 'ppp' => 0.85,
            'notes' => 'Aehnlich DACH. Formation professionnelle, CPF-foerderbar. Preise wie EU-Standard.'],
        'ES' => ['name' => 'Spanien/Latam', 'currency' => 'EUR', 'symbol' => "\u{20AC}", 'ppp' => 0.70,
            'notes' => 'Marketing Digital, Desarrollo Personal, Emprendimiento. Preise etwas unter DACH.'],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function analyze(array $params): void
    {
        $user = $this->auth();
        $wid  = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $niche    = trim($input['niche'] ?? '');
        $language = in_array($input['language'] ?? '', ['de','en']) ? $input['language'] : 'de';
        $count    = max(5, min(100, (int)($input['count'] ?? 20)));
        $market   = trim($input['market'] ?? '');
        if (empty($niche)) { Response::error('Bitte gib eine Nische ein.', 422); return; }

        $researchId = $this->db->insert(
            "INSERT INTO niche_research (webapp_id, niche_input, language, market, status, total_courses) VALUES (?, ?, ?, ?, 'researching', ?)",
            [$wid, $niche, $language, $market, $count]
        );

        $batchSize = min($count, 20);
        $suggestions = $this->generateSuggestions($wid, $niche, $language, $batchSize, [], $market);

        $this->db->execute("UPDATE niche_research SET course_suggestions = ?, status = 'ready' WHERE id = ?", [json_encode($suggestions), $researchId]);

        Response::success(['research_id' => $researchId, 'niche' => $niche, 'suggestions' => $suggestions, 'count' => count($suggestions), 'total_target' => $count]);
    }

    public function loadMore(array $params): void
    {
        $this->auth();
        $wid   = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $researchId = (int)($input['research_id'] ?? 0);
        $count      = max(5, min(30, (int)($input['count'] ?? 20)));

        $research = $this->db->queryOne("SELECT * FROM niche_research WHERE id = ? AND webapp_id = ?", [$researchId, $wid]);
        if (!$research) { Response::error('Nicht gefunden.', 404); return; }

        $existing    = json_decode($research->course_suggestions ?: '[]', true);
        $existTitles = array_column($existing, 'title');
        $storedMarket = $research->market ?? '';
        $newBatch = $this->generateSuggestions($wid, $research->niche_input, $research->language, $count, $existTitles, $storedMarket);
        $merged   = array_merge($existing, $newBatch);

        $this->db->execute("UPDATE niche_research SET course_suggestions = ?, total_courses = ? WHERE id = ?", [json_encode($merged), count($merged), $researchId]);
        Response::success(['new_suggestions' => $newBatch, 'total' => count($merged)]);
    }

    public function selectCourses(array $params): void
    {
        $this->auth();
        $wid   = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $researchId = (int)($input['research_id'] ?? 0);
        $selected   = $input['selected'] ?? [];

        $research = $this->db->queryOne("SELECT * FROM niche_research WHERE id = ? AND webapp_id = ?", [$researchId, $wid]);
        if (!$research) { Response::error('Nicht gefunden.', 404); return; }

        $all = json_decode($research->course_suggestions ?: '[]', true);
        $picked = [];
        foreach ($selected as $idx) { if (isset($all[$idx])) $picked[] = $all[$idx]; }

        $this->db->execute("UPDATE niche_research SET selected_courses = ?, total_courses = ? WHERE id = ?", [json_encode($picked), count($picked), $researchId]);

        $totalCredits = 0;
        foreach ($picked as $p) {
            $ch = (int)($p['chapters'] ?? 5);
            $totalCredits += 1 + ($ch * 7);
        }
        $balance = $this->getCredits($wid);

        Response::success(['selected_count' => count($picked), 'credits_needed' => $totalCredits, 'credits_balance' => $balance, 'can_produce' => $balance >= $totalCredits]);
    }

    public function listResearch(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $list = $this->db->query("SELECT id, niche_input, language, market, status, total_courses, completed_courses, created_at FROM niche_research WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 20", [$wid]);
        Response::success(['researches' => $list]);
    }

    public function getResearch(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $id  = (int)($params['id'] ?? 0);
        $research = $this->db->queryOne("SELECT * FROM niche_research WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$research) { Response::error('Nicht gefunden.', 404); return; }
        $research->course_suggestions = json_decode($research->course_suggestions ?: '[]', true);
        $research->selected_courses   = json_decode($research->selected_courses ?: '[]', true);
        Response::success($research);
    }

    /**
     * Baut den Markt-Prompt-Block fuer externe Nutzung (z.B. Pipeline)
     */
    public static function getMarketPromptBlock(string $market): string
    {
        if (empty($market) || !isset(self::MARKET_CONTEXT[$market])) return '';
        $m = self::MARKET_CONTEXT[$market];
        return "\nZIELMARKT: {$m['name']}\nWaehrung: {$m['currency']} ({$m['symbol']})\nKaufkraft: {$m['ppp']}x\nMarkt-Info: {$m['notes']}\nWICHTIG: Passe alle Inhalte, Beispiele und Referenzen an diesen Markt an. Verwende kulturell relevante Beispiele.";
    }

    private function generateSuggestions(int $wid, string $niche, string $lang, int $count, array $exclude, string $market = ''): array
    {
        $langLabel = $lang === 'en' ? 'English' : 'German';
        $excludeBlock = '';
        if (!empty($exclude)) {
            $list = implode(', ', array_slice($exclude, 0, 50));
            $excludeBlock = "\n\nBereits vorgeschlagen (NICHT wiederholen): {$list}";
        }

        $pricingBlock = CoursePricingStrategy::getPromptBlock($wid);
        $marketBlock = '';
        if (!empty($market) && isset(self::MARKET_CONTEXT[$market])) {
            $m = self::MARKET_CONTEXT[$market];
            $marketBlock = "\n\nZIELMARKT: {$m['name']}
Waehrung: {$m['currency']} ({$m['symbol']})
Kaufkraft-Faktor: {$m['ppp']} (1.0 = EU/USA Niveau)
Markt-Info: {$m['notes']}
WICHTIG: Passe ALLE price_suggestion Werte an diesen Markt an! Verwende die lokale Waehrung.
Schlage Nischen vor, die in DIESEM Markt tatsaechlich gefragt sind — nicht generische westliche Themen.";
        }

        $system = "Du bist ein Experte fuer profitable Online-Videokurse. Antworte NUR mit einem JSON-Array, kein Markdown, kein Text drumherum.";

        $prompt = "Analysiere die Nische \"{$niche}\" und schlage {$count} profitable Videokurs-Themen vor.
Sprache der Kurse: {$langLabel}
{$pricingBlock}{$marketBlock}

WICHTIG — Erstelle einen STRATEGISCHEN MIX:
- Viele guenstige Einstiegskurse (Leads generieren)
- Mittlere Kurse als Hauptumsatz
- Wenige teure Premium-Kurse (hohe Marge)
- Passe 'chapters' EXAKT an die Preisstufe an!

Ausgabe NUR als JSON-Array:
[{{
  \"title\": \"Kurstitel\",
  \"subtitle\": \"Kurze Beschreibung (1 Satz)\",
  \"target_audience\": \"Fuer wen\",
  \"chapters\": 5,
  \"difficulty\": \"beginner|intermediate|advanced\",
  \"price_suggestion\": 47,
  \"selling_point\": \"Warum kauft jemand das\"
}}]{$excludeBlock}";

        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.9, 4096);
            $parsed = $this->parseJson($r['content'] ?? '');
            if (is_array($parsed) && count($parsed) > 0) {
                foreach ($parsed as &$course) {
                    $tierId = CoursePricingStrategy::suggestTier($wid, (int)($course['chapters'] ?? 5), (float)($course['price_suggestion'] ?? 0));
                    if ($tierId) $course['tier_id'] = $tierId;
                }
                return $parsed;
            }
        } catch (\Throwable $e) {
            error_log("NicheResearch AI Error: " . $e->getMessage());
        }

        return [['title' => "{$niche} — Grundlagen", 'subtitle' => 'Einstiegskurs', 'target_audience' => 'Einsteiger', 'chapters' => 5, 'difficulty' => 'beginner', 'price_suggestion' => 47, 'selling_point' => 'Schneller Einstieg']];
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/\[[\s\S]*\]/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }

    private function getCredits(int $wid): int
    {
        $row = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        return $row ? (int)$row->balance : 0;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
