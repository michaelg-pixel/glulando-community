<?php
/**
 * glulando.de — Reply-Trigger-Helper v1.0
 *
 * Zentrale Logik fuer 'auto_reply_mode'. Genutzt von:
 *  - CommentController::queueAutoReply
 *  - SpaceAutoReplyService::checkTrigger (handleNewPost)
 *
 * Modi:
 *  - off       : nie antworten
 *  - tagged    : nur bei @coach/@ki/@bot
 *  - questions : nur Fragen (?, w-Woerter)
 *  - smart     : Fragen + Hilfegesuche (DE/EN-Pattern) — DEFAULT
 *  - all       : auf alles antworten
 */

namespace Glulando\Services;

class ReplyTriggerHelper
{
    /** Tagged-Pattern (zaehlt fuer alle Modi ausser 'off') */
    private const TAGGED_RE = '/@(coach|ki|agent|bot)\b/i';

    /** Fragen-Marker: w-Woerter + Modalverben (DE) */
    private const QUESTION_RE = '/\b(wie|was|wer|warum|wann|wo|welche|kann|soll|hat|ist|gibt|how|what|why|when|where|which)\b/iu';

    /**
     * Smart = Frage ODER Hilfegesuch.
     * Erkennt: "kaempfe mit X", "Problem mit Y", "tipps?", "kennt jemand", "stuck",
     * "funktioniert nicht", "brauche rat", "ratlos", "anyone tried" usw.
     */
    private const SMART_HELP_RE = '/\b(kennt|jemand|tipp|tipps|hilfe|empfehl|rat|kaempfe|k\x{00e4}mpfe|problem|probleme|funktioniert nicht|geht nicht|klappt nicht|fest|stuck|erfahrung|ratlos|verstehe nicht|brauche|verzweif|help|tip|recommend|advice|anyone|struggl|stuck on|cant figure)\b/iu';

    /**
     * Liefert den Trigger-Grund oder null.
     * @return string|null  z.B. 'question', 'tagged', 'smart', 'all'
     */
    public static function getReason(string $mode, string $content): ?string
    {
        if ($mode === 'off' || $content === '') return null;

        $hasTag = (bool)preg_match(self::TAGGED_RE, $content);
        if ($hasTag) return 'tagged';

        if ($mode === 'tagged') return null;

        if ($mode === 'all') return 'all';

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
}
