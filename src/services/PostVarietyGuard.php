<?php
/**
 * glulando.de — PostVarietyGuard v1.0 (2026-07-25)
 *
 * Verhindert Wiederholungen bei KI-Auto-Posts (gleiche Hook-Floskel,
 * gleiches Thema zweimal):
 *  - promptBlock(): haengt die Einstiegssaetze der letzten KI-Posts als
 *    Negativliste in den System-Prompt + gibt einen rotierenden HOOK-STIL vor
 *    (verhindert "Kennst du das Gefuehl, wenn ..."-Monokultur).
 *  - isDuplicate(): blockt fertige Posts, deren Einstieg ODER Wortprofil zu
 *    nah an einem bestehenden Post liegt (posts + geplante scheduled_posts).
 *
 * Fail-silent: jeder Fehler -> '' bzw. false. Der Post laeuft dann exakt wie
 * vorher weiter, nie ein Abbruch wegen dieser Schicht.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PostVarietyGuard
{
    /** Rotierende Hook-Vorgabe — pro Post zufaellig einer davon. */
    private const HOOK_STYLES = [
        'Starte mit einer konkreten Zahl oder einem ueberraschenden Fakt.',
        'Starte mit einer Mini-Szene aus dem Alltag (ein Satz, konkret, bildhaft).',
        'Starte mit einer klaren These, die dem Bauchgefuehl widerspricht.',
        'Starte mit einem eigenen Fehler ("Ich habe lange ... falsch gemacht").',
        'Starte direkt mit dem Tipp — ohne jede Einleitung.',
        'Starte mit einer Beobachtung aus der Community ("Mir faellt auf, dass ...").',
        'Starte mit einem Vergleich oder Bild ("X ist wie Y").',
        'Starte mit einem kurzen Zitat-Gedanken oder einer Faustregel.',
    ];

    /** Verbotene Einstiegs-Floskeln (normalisiert). */
    private const BANNED_HOOKS = [
        'kennst du das gefuehl',
        'kennst du das',
        'wer kennt es nicht',
        'hand aufs herz',
        'mal ehrlich',
    ];

    private const HOOK_SIM_THRESHOLD  = 72.0; // % Aehnlichkeit erster Satz
    private const TOPIC_OVERLAP_LIMIT = 0.50; // Wort-Ueberschneidung Thema

    /**
     * Negativliste + Hook-Stil fuer den System-Prompt.
     */
    public static function promptBlock(int $wid, int $limit = 12): string
    {
        try {
            $recent = self::recent($wid, $limit);
            $style  = self::HOOK_STYLES[array_rand(self::HOOK_STYLES)];

            $out = 'ANTI-WIEDERHOLUNG (PFLICHT):';
            if (!empty($recent)) {
                $out .= "\nDiese Posts gibt es bereits — weder Thema noch Einstieg wiederholen:";
                foreach ($recent as $t) {
                    $line = trim(self::firstLine($t));
                    if ($line === '') continue;
                    $out .= "\n- " . mb_substr($line, 0, 90);
                }
                $out .= "\nWaehle ein Thema oder einen Blickwinkel, der oben NICHT vorkommt. "
                      . 'Zwei Posts zum selben Thema sind verboten.';
            }
            $out .= "\nVerbotene Einstiegs-Floskeln: \"Kennst du das Gefuehl, wenn ...\", "
                  . "\"Kennst du das?\", \"Wer kennt es nicht\", \"Hand aufs Herz\", \"Mal ehrlich\". "
                  . 'Nicht jeder Post darf mit einer rhetorischen Frage beginnen.';
            $out .= "\nHOOK-STIL FUER DIESEN POST: {$style}";
            return $out;
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * true, wenn der neue Text einem bestehenden Post zu aehnlich ist.
     */
    public static function isDuplicate(int $wid, string $text, int $limit = 20): bool
    {
        try {
            $newHook = self::norm(self::firstLine($text));
            if ($newHook === '') return false;

            foreach (self::BANNED_HOOKS as $b) {
                if (strpos($newHook, $b) === 0) return true;
            }

            $newWords = self::topWords($text);
            foreach (self::recent($wid, $limit) as $old) {
                $oldHook = self::norm(self::firstLine($old));
                if ($oldHook !== '') {
                    $p = 0.0;
                    similar_text($newHook, $oldHook, $p);
                    if ($p >= self::HOOK_SIM_THRESHOLD) return true;
                }
                if (self::overlap($newWords, self::topWords($old)) >= self::TOPIC_OVERLAP_LIMIT) {
                    return true;
                }
            }
            return false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Letzte KI-Posts (veroeffentlicht + geplant). */
    private static function recent(int $wid, int $limit): array
    {
        $limit = max(1, min(40, $limit));
        $db    = Database::getInstance();
        $out   = [];

        $rows = $db->query(
            "SELECT content FROM posts
             WHERE webapp_id = ? AND is_ai_generated = 1
               AND created_at >= DATE_SUB(NOW(), INTERVAL 45 DAY)
             ORDER BY created_at DESC LIMIT {$limit}",
            [$wid]
        );
        foreach (($rows ?: []) as $r) {
            $c = trim((string)($r->content ?? ''));
            if ($c !== '') $out[] = $c;
        }

        try {
            $sp = $db->query(
                "SELECT content FROM scheduled_posts
                 WHERE webapp_id = ? AND status = 'scheduled' AND is_ai_generated = 1
                 ORDER BY scheduled_at DESC LIMIT {$limit}",
                [$wid]
            );
            foreach (($sp ?: []) as $r) {
                $c = trim((string)($r->content ?? ''));
                if ($c !== '') $out[] = $c;
            }
        } catch (\Throwable $e) { /* optional */ }

        return $out;
    }

    private static function firstLine(string $t): string
    {
        $t     = trim($t);
        $parts = preg_split('/\r?\n/', $t, 2);
        return trim($parts[0] ?? '');
    }

    private static function norm(string $t): string
    {
        $t = mb_strtolower($t, 'UTF-8');
        $t = strtr($t, [
            "\u{00e4}" => 'ae', "\u{00f6}" => 'oe', "\u{00fc}" => 'ue',
            "\u{00df}" => 'ss',
        ]);
        $t = preg_replace('/[^a-z0-9 ]+/u', ' ', $t) ?? '';
        $t = preg_replace('/\s+/', ' ', $t) ?? '';
        return trim($t);
    }

    /** Inhaltswoerter (>=6 Zeichen) als Themen-Fingerprint. */
    private static function topWords(string $text, int $max = 14): array
    {
        $norm  = self::norm(mb_substr($text, 0, 1200));
        if ($norm === '') return [];
        $freq = [];
        foreach (explode(' ', $norm) as $w) {
            if (mb_strlen($w) < 6) continue;
            $freq[$w] = ($freq[$w] ?? 0) + 1;
        }
        if (empty($freq)) return [];
        arsort($freq);
        return array_slice(array_keys($freq), 0, $max);
    }

    /** Overlap-Koeffizient 0..1 */
    private static function overlap(array $a, array $b): float
    {
        if (empty($a) || empty($b)) return 0.0;
        $min = min(count($a), count($b));
        if ($min < 5) return 0.0; // zu wenig Signal
        return count(array_intersect($a, $b)) / $min;
    }
}
