<?php
/**
 * glulando.de — SeoFreebieMatchService v2.0
 *
 * Wählt für eine Ratgeber-Seite den passenden Freebie-Videokurs aus den
 * ECHTEN Kursen der eigenen Community (courses WHERE webapp_id = 1) —
 * ZUSÄTZLICH zum KI-generierten PDF. Deterministisch (kein API-Call):
 * Token-Überschneidung zwischen Seiten-Keyword und Kurs-Titel/Kategorie.
 *
 * v2.0 23.05.2026: Quelle = courses (webapp 1) statt seo_freebie_courses.
 *     Kurs-Silo entfällt (Kurse haben keinen Silo); reines Keyword-Matching.
 *
 * Scoring:
 *   +2  je gemeinsamem signifikantem Token (Keyword vs. title+category)
 *   +1  wenn Kurs published (leichter Vorzug vor draft)
 * Höchster Score > 0 gewinnt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SeoFreebieMatchService
{
    private const PLATFORM_WEBAPP_ID = 1;

    // Füllwörter, die fürs Matching ignoriert werden
    private const STOP = ['mit','und','ohne','der','die','das','für','von','im','in','zum','zur','geld',
        'verdienen','online','wie','was','ist','euro','beste','aufbauen','schritt','anfänger'];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** @return int|null  courses.id des passendsten Kurses oder null. */
    public function matchForPage(?string $silo, string $keyword): ?int
    {
        $courses = $this->db->query(
            "SELECT id, title, category, status
             FROM courses
             WHERE webapp_id = ? AND status IN ('draft','published')",
            [self::PLATFORM_WEBAPP_ID]
        );
        if (empty($courses)) return null;

        $pageTokens = $this->tokens($keyword);
        if (empty($pageTokens)) return null;

        $best = null; $bestScore = 0;
        foreach ($courses as $c) {
            $courseTokens = $this->tokens(($c->title ?? '') . ' ' . ($c->category ?? ''));
            $overlap = array_intersect($pageTokens, $courseTokens);
            $score = 2 * count($overlap);
            if ($score > 0 && $c->status === 'published') $score += 1;

            if ($score > $bestScore) { $best = (int)$c->id; $bestScore = $score; }
        }

        return $bestScore > 0 ? $best : null;
    }

    /** Kurs-Datensatz für Auslieferung (Confirm-Seite). access_url aus slug. */
    public function getCourse(int $id): ?object
    {
        $c = $this->db->queryOne(
            "SELECT id, title, slug, description, thumbnail_url
             FROM courses
             WHERE id = ? AND webapp_id = ? AND status IN ('draft','published')",
            [$id, self::PLATFORM_WEBAPP_ID]
        );
        if (!$c) return null;
        // Auslieferungs-Objekt im Format, das SeoLeadController erwartet
        return (object)[
            'id'         => (int)$c->id,
            'title'      => $c->title ?? ('Kurs #' . $c->id),
            'description'=> $c->description,
            'access_url' => 'https://community.glulando.de/courses/' . ($c->slug ?: $c->id),
            'thumbnail'  => $c->thumbnail_url ?? null,
        ];
    }

    /** Normalisiert Text → signifikante Tokens (>=4 Zeichen, ohne Stopwörter). */
    private function tokens(string $text): array
    {
        $text = mb_strtolower($text);
        $text = strtr($text, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $text = preg_replace('/[^a-z0-9]+/', ' ', $text);
        $parts = preg_split('/\s+/', trim($text)) ?: [];
        $out = [];
        foreach ($parts as $p) {
            if (mb_strlen($p) < 4) continue;
            if (in_array($p, self::STOP, true)) continue;
            $out[$p] = true;
        }
        return array_keys($out);
    }
}
