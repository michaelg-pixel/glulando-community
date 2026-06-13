<?php
/**
 * glulando.de — Reply-Trigger-Helper v1.2
 *
 * Zentrale Logik fuer 'auto_reply_mode'. Genutzt von:
 *  - CommentController::queueAutoReply
 *  - SpaceAutoReplyService::checkTrigger (handleNewPost)
 *  - SpaceAutoReplyService::humanHasReplied (v4.x, Substanz-Check)
 *  - autoreply-queue-v3 humanRepliedToComment (v4.x, Substanz-Check)
 *
 * Modi:
 *  - off       : nie antworten
 *  - tagged    : nur bei @coach/@ki/@bot
 *  - questions : nur Fragen (?, w-Woerter) + @Admin-Mention
 *  - smart     : Fragen + Hilfegesuche (DE/EN-Pattern) + @Admin-Mention — DEFAULT
 *  - all       : auf alles antworten
 *
 * v1.2 (2026-06-13): + isSubstantialAnswer(). Heuristik (Variante A), die einen
 *      Member-Kommentar als "echte Antwort" einstuft. Smalltalk-Floskeln wie
 *      "hab das auch", "+1", "genau" zaehlen NICHT -> KI hilft trotzdem. Genutzt
 *      vom Community-First-Guard in beiden Auto-Reply-Pfaden, damit ein reiner
 *      Smalltalk-Kommentar die KI nicht faelschlich stoppt, waehrend die
 *      eigentliche Frage unbeantwortet bleibt. Manuelle Admin/Coach-Replies
 *      werden NICHT hierdurch geprueft (zaehlen im Worker immer als Antwort).
 * v1.1 (2026-05-10): Optionaler Parameter $adminNames. @<Admin-Name> triggert
 *      in smart/questions/tagged jetzt ebenfalls eine KI-Antwort. Loest:
 *      "@MichaelGluska und Keto" -> bekommt im smart-Mode keine Antwort.
 *      Backward-compatible (Parameter optional, leerer Default).
 */

namespace Glulando\Services;

class ReplyTriggerHelper
{
    /** Tagged-Pattern (Bot/Coach generisch) */
    private const TAGGED_RE = '/@(coach|ki|agent|bot)\b/i';

    /** Fragen-Marker: w-Woerter + Modalverben (DE) */
    private const QUESTION_RE = '/\b(wie|was|wer|warum|wann|wo|welche|kann|soll|hat|ist|gibt|how|what|why|when|where|which)\b/iu';

    /**
     * Smart = Frage ODER Hilfegesuch.
     */
    private const SMART_HELP_RE = '/\b(kennt|jemand|tipp|tipps|hilfe|empfehl|rat|kaempfe|k\x{00e4}mpfe|problem|probleme|funktioniert nicht|geht nicht|klappt nicht|fest|stuck|erfahrung|ratlos|verstehe nicht|brauche|verzweif|help|tip|recommend|advice|anyone|struggl|stuck on|cant figure)\b/iu';

    /**
     * v1.2: Mindestlaenge (nach Normalisierung), ab der ein Kommentar ueberhaupt
     * als potenziell substanziell gilt. Darunter -> Smalltalk.
     */
    private const MIN_SUBSTANTIAL_CHARS = 80;

    /**
     * v1.2: Reine Smalltalk-/Zustimmungs-Floskeln (DE/EN). Wird der gesamte
     * normalisierte Kommentar von einer dieser Floskeln abgedeckt, ist er kein
     * echter Hilfe-Beitrag. Bewusst als ganze Phrasen, damit "genau das Problem
     * hatte ich, und so hab ich es geloest..." NICHT faelschlich matcht.
     */
    private const SMALLTALK_PHRASES = [
        // Zustimmung
        'genau', 'genau richtig', 'genau das', 'genau so', 'genauso', 'richtig',
        'stimmt', 'stimmt genau', 'absolut', 'eben', 'sehe ich auch so',
        'sehe ich genauso', 'so ist es', 'jep', 'jup', 'yep', 'jo', 'true',
        'dito', 'same', 'same here', 'plus eins', 'this',
        // "geht mir auch so" / "hab das auch"
        'hab das auch', 'habe das auch', 'geht mir auch so', 'mir auch',
        'kenne ich', 'kenn ich', 'kenne ich auch', 'das kenne ich',
        'das kenne ich auch', 'hab ich auch', 'habe ich auch',
        'hab das gleiche problem', 'habe das gleiche problem',
        'gleiches problem', 'selbes problem', 'das gleiche bei mir',
        'bei mir auch', 'me too', 'same problem', 'i have the same',
        // Dank / Reaktion
        'danke', 'danke dir', 'vielen dank', 'merci', 'thx', 'thanks',
        'top', 'super', 'cool', 'nice', 'stark', 'klasse', 'perfekt',
        'mega', 'geil', 'sehr gut', 'gut', 'spannend', 'interessant',
        'wow', 'krass', 'toll', 'schoen', 'great', 'awesome', 'amazing',
        // Motivation
        'viel erfolg', 'good luck', 'du schaffst das', 'weiter so',
        'bleib dran', 'daumen druecken', 'go for it',
    ];

    /**
     * Liefert den Trigger-Grund oder null.
     * @param string $mode         off|tagged|questions|smart|all
     * @param string $content      Post- oder Kommentar-Inhalt
     * @param array  $adminNames   Echte Admin/SuperAdmin-Namen der Webapp
     *                             (z.B. ['Michael Gluska', 'Michael']).
     *                             Wird @<Name> erkannt -> 'admin_mention'.
     * @return string|null
     */
    public static function getReason(string $mode, string $content, array $adminNames = []): ?string
    {
        if ($mode === 'off' || $content === '') return null;

        // 1) Generisches Bot-Tag (@coach/@ki/@bot/@agent)
        if (preg_match(self::TAGGED_RE, $content)) return 'tagged';

        // 2) Echter Admin/SuperAdmin der Webapp gemented (@MichaelGluska, @Michael ...)
        //    Triggert in allen Modi ausser 'off' — auch 'smart' und 'questions'.
        if (!empty($adminNames) && self::mentionsAdmin($content, $adminNames)) {
            return 'admin_mention';
        }

        if ($mode === 'tagged') return null;
        if ($mode === 'all')    return 'all';

        $hasQuestion = str_contains($content, '?') || (bool)preg_match(self::QUESTION_RE, $content);
        if ($mode === 'questions') {
            return $hasQuestion ? 'question' : null;
        }

        if ($mode === 'smart') {
            if ($hasQuestion) return 'question';
            if (preg_match(self::SMART_HELP_RE, $content)) return 'help';
            return null;
        }

        return null;
    }

    /**
     * v1.2: Heuristik (Variante A) — ist dieser Kommentar eine echte,
     * substanzielle Antwort oder nur Smalltalk?
     *
     * true  = substanziell (echte Hilfe/Inhalt) -> KI darf sich zurueckhalten.
     * false = Smalltalk/Floskel -> KI sollte trotzdem antworten, da die
     *         eigentliche Frage damit nicht beantwortet ist.
     *
     * Vorgehen:
     *  1) Normalisieren: trim, lowercase, Emojis/Satzzeichen am Rand weg.
     *  2) Exakte Floskel? (ganzer Text == eine SMALLTALK_PHRASE) -> false.
     *  3) Laenge < MIN_SUBSTANTIAL_CHARS -> false (zu kurz fuer echte Hilfe).
     *  4) Sonst -> true.
     */
    public static function isSubstantialAnswer(string $content): bool
    {
        $norm = self::normalizeForSmalltalk($content);
        if ($norm === '') return false;

        // 2) Ganzer Kommentar ist exakt eine bekannte Floskel
        if (in_array($norm, self::SMALLTALK_PHRASES, true)) return false;

        // 3) Zu kurz -> als Smalltalk werten. Laenge am Originaltext (getrimmt)
        //    messen, damit Inhalte mit Zahlen/Links nicht durch die Normalisierung
        //    faelschlich verkuerzt werden.
        if (mb_strlen(trim($content)) < self::MIN_SUBSTANTIAL_CHARS) return false;

        // 4) Lang genug und keine reine Floskel -> substanziell.
        return true;
    }

    /**
     * Normalisiert Text fuer den Floskel-Vergleich: lowercase, Emojis und
     * fuehrende/abschliessende Satzzeichen/Whitespace entfernen, Mehrfach-
     * Leerzeichen reduzieren.
     */
    private static function normalizeForSmalltalk(string $content): string
    {
        $t = mb_strtolower(trim($content));
        // Emojis / Symbole grob entfernen (alles ausser Buchstaben, Zahlen,
        // Leerzeichen und @). \p{L}\p{N} = Unicode-Buchstaben/-Zahlen.
        $t = preg_replace('/[^\p{L}\p{N}\s@]+/u', ' ', $t);
        $t = preg_replace('/\s+/u', ' ', $t);
        return trim($t);
    }

    /**
     * Prueft ob im Content ein @-Tag auf einen der uebergebenen Admin-Namen
     * verweist. Akzeptiert: voller Name, voller Name ohne Spaces, Vorname.
     * Logik analog zu CommentController::mentionsFakeMember.
     */
    private static function mentionsAdmin(string $content, array $adminNames): bool
    {
        if (!str_contains($content, '@')) return false;
        if (!preg_match_all('/@([\p{L}][\p{L}\d_]+)/u', $content, $m)) return false;

        // Lookup-Set bauen (lowercase): voller Name, name-ohne-spaces, Vorname
        $needles = [];
        foreach ($adminNames as $name) {
            if (!is_string($name) || $name === '') continue;
            $low = mb_strtolower(trim($name));
            if ($low === '') continue;
            $needles[$low] = 1;
            $needles[str_replace(' ', '', $low)] = 1;
            $first = explode(' ', $low)[0] ?? '';
            if ($first !== '' && mb_strlen($first) >= 3) $needles[$first] = 1;
        }
        if (empty($needles)) return false;

        foreach ($m[1] as $tag) {
            if (isset($needles[mb_strtolower($tag)])) return true;
        }
        return false;
    }
}
