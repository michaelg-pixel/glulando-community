<?php
/**
 * glulando.de — ExpertCourseRecommender v1.0
 *
 * Findet passende Kurse (kostenlos + kostenpflichtig) fuer eine Experten-Antwort.
 * Strategie:
 *   - Kostenlose Kurse dienen als ANFUETTER (Lead-Magnet).
 *   - Kostenpflichtige Kurse haben IMMER Verkaufs-Prioritaet am Ende.
 *   - Wenn beide vorhanden: free als Einstieg, paid als Deep-Dive/Hauptempfehlung.
 *   - Wenn nur free: als Einstieg mit Hinweis auf vertiefenden Folgeinhalt.
 *   - Wenn nur paid: direkt bewerben.
 *   - Wenn nichts: keine Empfehlung.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ExpertCourseRecommender
{
    private Database $db;

    /** Specialty-Normalisierung -> Match-Keywords fuer title/description/niche */
    private const SPECIALTY_TOPIC_MAP = [
        'seo'        => ['seo','ranking','google','suchmaschine'],
        'copywriting'=> ['copy','text','headline','verkaufstext','werbetexte'],
        'ads'        => ['ads','facebook','meta','google ads','werbung','performance'],
        'analytics'  => ['analytics','tracking','daten','metrik','kpi'],
        'finance'    => ['finanzen','umsatz','pricing','preis','roi'],
        'mindset'    => ['mindset','motivation','fokus','burnout'],
        'tech'       => ['tech','api','automat','ki','ai','tool'],
        'design'     => ['design','branding','logo','canva'],
        'sales'      => ['sales','verkauf','closing','funnel','lead'],
        'strategy'   => ['strategie','business','skalier','nische','wachstum'],
        'content'    => ['content','social','youtube','instagram','reel','reichweite'],
        'email'      => ['email','newsletter','autoresponder','sequenz'],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Findet je einen passenden kostenlosen + kostenpflichtigen Kurs.
     *
     * @return array{free: ?array, paid: ?array}
     *   Kurs-Struktur: ['id','title','url','price','is_free']
     */
    public function findRelevantCourses(int $wid, string $specialty, string $question): array
    {
        $courses = $this->db->query(
            "SELECT id, title, description, category, niche, access_level, price, launch_price
             FROM courses
             WHERE webapp_id = ? AND status = 'published'
             LIMIT 100", [$wid]
        );
        if (empty($courses)) return ['free' => null, 'paid' => null];

        $canonSpec = $this->canonicalSpecialty($specialty);
        $qLower = mb_strtolower($question);
        $qWords = array_filter(
            preg_split('/[\s,;.!?\-]+/', $qLower),
            fn($w) => mb_strlen($w) >= 4
        );

        $specTopics = self::SPECIALTY_TOPIC_MAP[$canonSpec] ?? [];

        $scoredFree = []; $scoredPaid = [];
        foreach ($courses as $c) {
            $score = $this->scoreCourse($c, $qLower, $qWords, $specTopics);
            if ($score < 2) continue; // zu schwach

            $isFree = $this->isFreeCourse($c);
            $item = [
                'id'      => (int)$c->id,
                'title'   => $c->title,
                'url'     => "/courses/{$c->id}",
                'price'   => $isFree ? 0.0 : (float)($c->launch_price ?: $c->price ?: 0),
                'is_free' => $isFree,
                '_score'  => $score,
            ];
            if ($isFree) $scoredFree[] = $item;
            else $scoredPaid[] = $item;
        }

        usort($scoredFree, fn($a, $b) => $b['_score'] - $a['_score']);
        usort($scoredPaid, fn($a, $b) => $b['_score'] - $a['_score']);

        $free = $scoredFree[0] ?? null;
        $paid = $scoredPaid[0] ?? null;
        if ($free) unset($free['_score']);
        if ($paid) unset($paid['_score']);

        return ['free' => $free, 'paid' => $paid];
    }

    /**
     * Baut einen Prompt-Block fuer die KI, der die Verkaufs-Strategie klar vorgibt.
     * Wird in FakeMemberExpertReplyService vor dem AI-Call angehaengt.
     */
    public function buildPromptBlock(array $recs): string
    {
        $free = $recs['free'] ?? null;
        $paid = $recs['paid'] ?? null;
        if (!$free && !$paid) return '';

        $out = "\n\nVERFUEGBARE KURSE (nutze am Ende der Antwort, natuerlich eingebunden):";

        if ($paid && $free) {
            $out .= "\n- KOSTENLOS (Anfuetter, NUR als Einstieg kurz erwaehnen): \"{$free['title']}\" — Link: {$free['url']}";
            $out .= "\n- KOSTENPFLICHTIG (HAUPTEMPFEHLUNG, " . $this->fmtPrice($paid['price']) . "): \"{$paid['title']}\" — Link: {$paid['url']}";
            $out .= "\n\nSTRATEGIE: Erwaehne kurz den kostenlosen Kurs als Einstieg (1 Satz), dann empfehle den kostenpflichtigen als die eigentliche Loesung ('wenn du es ernsthaft angehen willst'). VERKAUF HAT PRIORITAET — der bezahlte Kurs ist das Ziel.";
        } elseif ($paid) {
            $out .= "\n- KOSTENPFLICHTIG (" . $this->fmtPrice($paid['price']) . "): \"{$paid['title']}\" — Link: {$paid['url']}";
            $out .= "\n\nSTRATEGIE: Empfehle diesen Kurs am Ende als die Komplett-Loesung. 1-2 Saetze warum er weiterhilft. Link einbinden.";
        } elseif ($free) {
            $out .= "\n- KOSTENLOS: \"{$free['title']}\" — Link: {$free['url']}";
            $out .= "\n\nSTRATEGIE: Erwaehne diesen kostenlosen Kurs am Ende als 'guten Einstieg'. Hinweis dass es weiterfuehrende, vertiefende Inhalte gibt (ohne konkret zu werden). Soll Neugier wecken.";
        }

        $out .= "\n\nFORMAT: Link als einfachen Text in eckigen Klammern anhaengen, Beispiel: 'Schau dir XY an: {$paid['url'] ?? $free['url']}'. KEIN Markdown.";
        return $out;
    }

    /** Post-Processing: Erkennt Kaufsignale in Folge-Kommentaren (fuer Sales-Agent Handover) */
    public function detectBuyingSignal(string $text): bool
    {
        $lower = mb_strtolower($text);
        $patterns = [
            'was kostet','wie teuer','preis','kosten','wo kann ich kaufen',
            'wie buche ich','wie bestelle','zahlung','rabatt','gutschein',
            'angebot','bezahl','checkout','kaufen','bestellen',
            'how much','price','buy','order','checkout','discount',
        ];
        foreach ($patterns as $p) { if (str_contains($lower, $p)) return true; }
        return false;
    }

    // ────── Helpers ──────

    private function scoreCourse(object $c, string $qLower, array $qWords, array $specTopics): int
    {
        $score = 0;
        $haystack = mb_strtolower(
            ($c->title ?? '') . ' ' . ($c->description ?? '') . ' '
            . ($c->category ?? '') . ' ' . ($c->niche ?? '')
        );

        // Specialty-Topic-Match (starkes Signal)
        foreach ($specTopics as $topic) {
            if (str_contains($haystack, $topic)) $score += 10;
        }

        // Frage-Keywords im Kurs
        foreach ($qWords as $w) {
            if (str_contains($haystack, $w)) $score += 3;
        }

        // Ganze Phrase in Kurs
        if (mb_strlen($qLower) > 15 && str_contains($haystack, mb_substr($qLower, 0, 30))) {
            $score += 5;
        }

        return $score;
    }

    private function isFreeCourse(object $c): bool
    {
        if (($c->access_level ?? '') === 'free') return true;
        $price = (float)($c->launch_price ?: $c->price ?: 0);
        return $price <= 0;
    }

    private function canonicalSpecialty(string $raw): string
    {
        if ($raw === '') return '';
        $lower = mb_strtolower($raw);
        if (isset(self::SPECIALTY_TOPIC_MAP[$lower])) return $lower;
        $map = [
            'seo' => ['seo','search'],
            'copywriting' => ['copy','text','schocktherapeut','headline'],
            'ads' => ['ads','performance','werbung','paid'],
            'analytics' => ['analytics','daten','detektiv','metrik'],
            'finance' => ['finance','finanz','pricing'],
            'mindset' => ['mindset','motivation'],
            'tech' => ['tech','ki-','ai-','automat'],
            'design' => ['design','brand','branding','positionierung'],
            'sales' => ['sales','verkauf','conversion','hacker','funnel-architek','closer'],
            'strategy' => ['strategy','strategie','nische','business','lead magnet'],
            'content' => ['content','social','reichweit','video'],
            'email' => ['email','e-mail','newsletter','rebell'],
        ];
        foreach ($map as $canonical => $needles) {
            foreach ($needles as $n) { if (str_contains($lower, $n)) return $canonical; }
        }
        return '';
    }

    private function fmtPrice(float $p): string
    {
        if ($p <= 0) return 'Preis auf Anfrage';
        return number_format($p, 0, ',', '.') . '\u{20ac}';
    }
}
