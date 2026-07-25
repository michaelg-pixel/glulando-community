<?php
/**
 * glulando.de — ResourcePushSelector v1.0 (2026-07-25)
 *
 * Problem: AntiHallucinationGuard listet zwar alle echten Resources im Prompt,
 * formuliert aber rein defensiv ("nur wenn thematisch wirklich passt",
 * "lieber GAR KEINE Resource verlinken als zwei"). Es gibt keine Aufforderung
 * zum Verlinken -> LLM waehlt im Zweifel "kein Link". Folge: pdf_resources
 * wurden faktisch nie verlinkt (last_linked_at = NULL).
 *
 * Loesung: Die Auswahl wird dem LLM abgenommen. Dieser Selector waehlt
 * DETERMINISTISCH genau EINE thematisch passende Resource vor und liefert
 * einen Pflicht-Satz fuer den System-Prompt.
 *
 * Regeln:
 * - greift nur, wenn ein echter Keyword-Treffer vorliegt (Score > 0)
 * - ohne Topic-Hint passiert NICHTS (Reply-/Kommentar-Pfade bleiben unberuehrt)
 * - Wahrscheinlichkeit steuerbar (Default 40%), damit es nicht nach
 *   Dauerwerbung aussieht
 * - Reihenfolge aus AntiHallucinationGuard::loadResources() bleibt erhalten
 *   (nie/selten verlinkte zuerst) -> Rotation ohne Extra-Logik
 * - MUSS NACH AntiHallucinationGuard::block() an den Prompt gehaengt werden
 *   (Recency: die letzte Anweisung gewinnt)
 *
 * Aufruf: $sys .= ResourcePushSelector::rule($webappId, $topicHint, 40);
 */

namespace Glulando\Services;

class ResourcePushSelector
{
    private const MIN_TOKEN_LEN = 4;

    private const STOPWORDS = [
        'oder','aber','auch','beim','dein','deine','mein','meine','nicht','mehr',
        'sehr','wenn','wie','was','alle','jede','jeder','ohne','ueber','durch',
        'dass','diese','dieser','dieses','einen','eine','einer','sind','wird',
        'werden','kann','koennen','soll','sollte','hast','habe','haben','dich',
        'sich','ihre','ihren','zum','zur','vom','den','dem','der','die','das',
        'und','mit','fuer','von','auf','ist','als','bei','aus','nach','vor',
        'inhalte','content','post','posts','space','thema','themen','keine',
    ];

    public static function rule(
        int $webappId,
        string $topicHint,
        int $chancePercent = 40,
        bool $isDE = true
    ): string {
        $hint = trim($topicHint);
        if ($webappId <= 0 || $hint === '') return '';
        if (mt_rand(1, 100) > max(0, min(100, $chancePercent))) return '';

        try {
            $res = AntiHallucinationGuard::loadResources($webappId);
        } catch (\Throwable $e) {
            error_log('[ResourcePush] load: ' . $e->getMessage());
            return '';
        }

        $pdfs = $res['pdfs'] ?? [];
        $base = $res['base'] ?? '';
        if (empty($pdfs) || $base === '') return '';

        $tokens = self::tokenize($hint);
        if (empty($tokens)) return '';

        $best = null; $bestScore = 0;
        foreach ($pdfs as $p) {
            $score = self::score($tokens, (string)($p->title ?? ''), (string)($p->description ?? ''));
            // > statt >= : bei Gleichstand gewinnt der frueher gelistete
            // (= laenger nicht verlinkt) Eintrag.
            if ($score > $bestScore) { $bestScore = $score; $best = $p; }
        }
        if (!$best || $bestScore <= 0) return '';

        $title = (string)$best->title;
        $link  = $base . '/resources/' . (int)$best->id;

        if ($isDE) {
            return "\n\n## RESOURCE-EMPFEHLUNG (PFLICHT — hat Vorrang)\n"
                 . "Diese Resource passt thematisch zu diesem Post. Erwaehne sie natuerlich im Text\n"
                 . "und verlinke sie GENAU EINMAL am Ende:\n"
                 . "- \"{$title}\"\n"
                 . "  Link: {$link}\n"
                 . "Kein zweiter Link, keine weitere Resource. Kein Klammer-Format: Link am\n"
                 . "Satzende nach Doppelpunkt oder auf eigener Zeile.\n";
        }

        return "\n\n## RESOURCE RECOMMENDATION (MANDATORY — takes precedence)\n"
             . "This resource fits the topic of this post. Mention it naturally and link it\n"
             . "EXACTLY ONCE at the end:\n"
             . "- \"{$title}\"\n"
             . "  Link: {$link}\n"
             . "No second link, no other resource. No brackets around the URL.\n";
    }

    /**
     * Normalisiert (Umlaute, Kleinschreibung) und zerlegt in Tokens.
     */
    private static function tokenize(string $text): array
    {
        $t = self::normalize($text);
        $parts = preg_split('/[^a-z0-9]+/', $t) ?: [];
        $out = [];
        foreach ($parts as $w) {
            if (mb_strlen($w) < self::MIN_TOKEN_LEN) continue;
            if (in_array($w, self::STOPWORDS, true)) continue;
            $out[$w] = true;
        }
        return array_keys($out);
    }

    private static function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s));
        return strtr($s, [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
            'é' => 'e', 'è' => 'e', 'á' => 'a', 'à' => 'a',
        ]);
    }

    /**
     * Titel-Treffer zaehlen doppelt, Beschreibung einfach.
     */
    private static function score(array $tokens, string $title, string $desc): int
    {
        $t = self::normalize($title);
        $d = self::normalize($desc);
        $score = 0;
        foreach ($tokens as $tok) {
            if ($t !== '' && str_contains($t, $tok)) $score += 2;
            elseif ($d !== '' && str_contains($d, $tok)) $score += 1;
        }
        return $score;
    }
}
