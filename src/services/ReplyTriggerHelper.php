<?php
/**
 * glulando.de — Reply-Trigger-Helper v1.1
 *
 * Zentrale Logik fuer 'auto_reply_mode'. Genutzt von:
 *  - CommentController::queueAutoReply
 *  - SpaceAutoReplyService::checkTrigger (handleNewPost)
 *
 * Modi:
 *  - off       : nie antworten
 *  - tagged    : nur bei @coach/@ki/@bot
 *  - questions : nur Fragen (?, w-Woerter) + @Admin-Mention
 *  - smart     : Fragen + Hilfegesuche (DE/EN-Pattern) + @Admin-Mention — DEFAULT
 *  - all       : auf alles antworten
 *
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
