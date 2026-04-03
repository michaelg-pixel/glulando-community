<?php
/**
 * glulando.de — FakeMember Language Patch v1.0
 * Injiziert Sprach-Anweisung in FakeMember-Prompts via AiService-Wrapper.
 *
 * Statt die riesige FakeMemberCronService zu modifizieren,
 * hookt sich dieser Patch in den AiService::chat() Call ein
 * und erkennt FakeMember-Prompts am Marker "ECHTES Community-Mitglied".
 *
 * Einbinden in run.php: require_once 'FakeMemberLangPatch.php';
 * Aufrufen: FakeMemberLangPatch::register();
 */

namespace Glulando\Services;

class FakeMemberLangPatch
{
    private static bool $registered = false;

    /**
     * Registriert den Patch. Muss VOR dem FakeMemberCronService::run() aufgerufen werden.
     * Setzt einen globalen Pre-Processor fuer AiService::chat() System-Prompts.
     */
    public static function register(): void
    {
        if (self::$registered) return;
        self::$registered = true;

        // Globaler Hook: wird von AiService geprueft
        $GLOBALS['__gl_prompt_preprocessors'][] = function (string $systemPrompt, int $webappId): string {
            // Nur FakeMember-Prompts patchen (Marker-Erkennung)
            if (!str_contains($systemPrompt, 'ECHTES Community-Mitglied') &&
                !str_contains($systemPrompt, 'Vorstellungs-Post') &&
                !str_contains($systemPrompt, 'Community-Post')) {
                return $systemPrompt;
            }

            $lang = LangHelper::get($webappId);
            if ($lang === 'de') return $systemPrompt; // Schon Deutsch

            $hint = LangHelper::fakePromptHint($webappId);

            // Deutsche Prompt-Teile durch englische ersetzen
            $replacements = [
                'Du bist ' => 'You are ',
                'ein ECHTES Community-Mitglied' => 'a REAL community member',
                'PERSONA: ' => 'PERSONA: ',
                'BIO: ' => 'BIO: ',
                'INTERESSEN: ' => 'INTERESTS: ',
                'SCHREIBSTIL: ' => 'WRITING STYLE: ',
                'MENSCHLICH: ' => 'AUTHENTIC: ',
                'WICHTIG: Echter Mensch' => 'IMPORTANT: Real person',
                'Keine Floskeln' => 'No cliches',
                'Kein \'Hey [Name]!\' am Anfang' => 'No \'Hey [Name]!\' at the start',
                'Kein \'Danke fuers Teilen\'' => 'No \'Thanks for sharing\'',
                'Kein \'Toller Beitrag\'' => 'No \'Great post\'',
                'Kommentiere diesen Post' => 'Comment on this post',
                'Antworte auf diesen Kommentar' => 'Reply to this comment',
                'Schreibe einen Community-Post' => 'Write a community post',
                'Stelle dich der Community vor' => 'Introduce yourself to the community',
                'NUR Post-Text' => 'ONLY post text',
                'NUR Kommentar-Text' => 'ONLY comment text',
                'NUR Antwort' => 'ONLY reply',
                'Duzen.' => 'Casual tone.',
                'KREATIV.' => 'CREATIVE.',
                'DIREKT.' => 'DIRECT.',
                'Keine runden perfekten Saetze' => 'No perfect polished sentences',
                'Keine runden Saetze' => 'No polished sentences',
            ];

            foreach ($replacements as $de => $en) {
                $systemPrompt = str_replace($de, $en, $systemPrompt);
            }

            return $hint . "\n\n" . $systemPrompt;
        };
    }
}
