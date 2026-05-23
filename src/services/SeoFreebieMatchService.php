<?php
/**
 * glulando.de — SeoFreebieMatchService v1.0
 *
 * Wählt für eine Ratgeber-Seite den passenden Freebie-Videokurs aus der
 * SuperAdmin-Bibliothek `seo_freebie_courses` — ZUSÄTZLICH zum KI-generierten
 * PDF-Freebie. Deterministisch (kein API-Call): Silo-Bindung + Keyword-
 * Token-Überschneidung gegen title/keywords des Kurses.
 *
 * Scoring:
 *   +5  Kurs-Silo == Seiten-Silo  (Kurs ohne Silo = Wildcard, kein Bonus/Malus)
 *   +2  je gemeinsamem signifikantem Token (Keyword vs. title+keywords)
 * Höchster Score > 0 gewinnt; bei Gleichstand Silo-Treffer bevorzugt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SeoFreebieMatchService
{
    private Database $db;

    // Füllwörter, die fürs Matching ignoriert werden
    private const STOP = ['mit','und','ohne','der','die','das','für','von','im','in','zum','zur','geld',
        'verdienen','online','wie','was','ist','euro','beste','aufbauen','schritt','anfänger'];

    public function __construct() { $this->db = Database::getInstance(); }

    /** @return int|null  ID des passendsten aktiven Kurses oder null. */
    public function matchForPage(?string $silo, string $keyword): ?int
    {
        $courses = $this->db->query(
            "SELECT id, silo, title, keywords FROM seo_freebie_courses WHERE active = 1"
        );
        if (empty($courses)) return null;

        $pageTokens = $this->tokens($keyword);
        $best = null; $bestScore = 0; $bestSiloHit = false;

        foreach ($courses as $c) {
            $score = 0;
            $siloHit = (!empty($c->silo) && $c->silo === $silo);
            if ($siloHit) $score += 5;

            $courseTokens = $this->tokens(($c->title ?? '') . ' ' . ($c->keywords ?? ''));
            $overlap = array_intersect($pageTokens, $courseTokens);
            $score += 2 * count($overlap);

            if ($score > $bestScore || ($score === $bestScore && $siloHit && !$bestSiloHit)) {
                $best = (int)$c->id; $bestScore = $score; $bestSiloHit = $siloHit;
            }
        }

        return $bestScore > 0 ? $best : null;
    }

    /** Kurs-Datensatz für Auslieferung (Confirm-Seite). */
    public function getCourse(int $id): ?object
    {
        return $this->db->queryOne(
            "SELECT id, title, description, access_url, thumbnail FROM seo_freebie_courses WHERE id = ? AND active = 1",
            [$id]
        );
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
