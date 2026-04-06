<?php
/**
 * glulando.de — Group Coaching i18n Helper v1.0
 * Liefert sprachgesteuerte Prompts und Labels fuer Gruppencoaching-KI.
 * Sprache wird aus webapps.language gelesen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class GroupCoachingI18nHelper
{
    /**
     * Ermittelt Sprache fuer eine webapp_id
     */
    public static function lang(int $webappId): string
    {
        $db = Database::getInstance();
        $wa = $db->queryOne("SELECT language FROM webapps WHERE id = ?", [$webappId]);
        return ($wa && ($wa->language ?? 'de') === 'en') ? 'en' : 'de';
    }

    /**
     * System-Prompt fuer die Live-Gruppencoaching-KI
     */
    public static function systemPrompt(string $lang, string $title, string $participants, string $userName): string
    {
        if ($lang === 'en') {
            return "You are an AI coaching agent in a LIVE group coaching session.\n"
                . "Session: \"{$title}\"\n"
                . "Participants: {$participants}\n"
                . "Current question from: {$userName}\n\n";
        }
        return "Du bist ein KI-Coaching-Agent in einer LIVE-Gruppencoaching-Session.\n"
            . "Session: \"{$title}\"\n"
            . "Teilnehmer: {$participants}\n"
            . "Aktuelle Frage von: {$userName}\n\n";
    }

    /**
     * Kontext-Block-Header fuer den System-Prompt
     */
    public static function contextHeaders(string $lang): array
    {
        if ($lang === 'en') {
            return [
                'coach_context'  => "--- Coach Context ---\n",
                'user_knowledge' => "--- What you know about %s ---\n",
                'instruction'    => "Respond concisely (max 200 words), motivating and action-oriented.\nAddress %s directly, keep in mind everyone is reading along.\n",
            ];
        }
        return [
            'coach_context'  => "--- Coach-Kontext ---\n",
            'user_knowledge' => "--- Was du \u{00fc}ber %s wei\u{00df}t ---\n",
            'instruction'    => "Antworte pr\u{00e4}gnant (max 200 W\u{00f6}rter), motivierend und umsetzungsorientiert.\nAdressiere %s direkt, bedenke dass alle mitlesen.\n",
        ];
    }

    /**
     * Labels fuer User-Context-Memories (coach_memory.memory_type)
     */
    public static function memoryLabels(string $lang): array
    {
        if ($lang === 'en') {
            return [
                'goal'        => 'Goal',
                'niche'       => 'Niche',
                'struggle'    => 'Challenge',
                'preference'  => 'Preference',
                'achievement' => 'Achievement',
                'context'     => 'Context',
                'blocker'     => 'Blocker',
            ];
        }
        return [
            'goal'        => 'Ziel',
            'niche'       => 'Nische',
            'struggle'    => 'Herausforderung',
            'preference'  => 'Pr\u{00e4}ferenz',
            'achievement' => 'Erfolg',
            'context'     => 'Kontext',
            'blocker'     => 'Blocker',
        ];
    }

    /**
     * Summary-Prompt fuer Session-Zusammenfassung
     */
    public static function summaryPrompt(string $lang): array
    {
        if ($lang === 'en') {
            return [
                'system' => 'Respond ONLY as valid JSON. Respond in English.',
                'user'   => 'Summarize this coaching session as JSON: {"summary_text":"...","key_topics":[...],"action_items":[...]}'
            ];
        }
        return [
            'system' => 'Antworte NUR als valides JSON.',
            'user'   => 'Zusammenfassung als JSON: {"summary_text":"...","key_topics":[...],"action_items":[...]}'
        ];
    }

    /**
     * Fallback-Label fuer unbekannte Teilnehmer
     */
    public static function participantLabel(string $lang): string
    {
        return $lang === 'en' ? 'Participant' : 'Teilnehmer';
    }
}
