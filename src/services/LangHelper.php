<?php
/**
 * glulando.de — LangHelper v1.0
 * Zentrale Sprach-Logik fuer alle Services.
 * Sprache wird pro WebApp gesetzt (webapps.language).
 *
 * Usage:
 *   $lang = LangHelper::get($webappId);           // 'de' oder 'en'
 *   $hint = LangHelper::promptHint($webappId);     // KI-Prompt Sprach-Anweisung
 *   $label = LangHelper::t($webappId, 'greeting'); // UI-String
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LangHelper
{
    private static array $cache = [];

    /** WebApp-Sprache laden (gecacht) */
    public static function get(int $webappId): string
    {
        if (isset(self::$cache[$webappId])) return self::$cache[$webappId];
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT language FROM webapps WHERE id = ?", [$webappId]);
        $lang = ($row && in_array($row->language, ['de', 'en'])) ? $row->language : 'de';
        self::$cache[$webappId] = $lang;
        return $lang;
    }

    /** KI-Prompt Sprach-Anweisung */
    public static function promptHint(int $webappId): string
    {
        $lang = self::get($webappId);
        if ($lang === 'en') {
            return "LANGUAGE: Respond in English. Use casual you/your tone. "
                 . "Be warm, personal, and professional. "
                 . "Do NOT use German words or phrases.";
        }
        return "SPRACHE: Antworte auf Deutsch. Du-Form. Warm und professionell.";
    }

    /** Fake-Member Prompt Sprach-Anweisung */
    public static function fakePromptHint(int $webappId): string
    {
        $lang = self::get($webappId);
        if ($lang === 'en') {
            return "LANGUAGE: Write in English. Casual internet style. "
                 . "Use contractions (I'm, don't, that's). "
                 . "Examples: 'same here', 'so true', 'lol yeah', 'wait really?', 'this is fire'";
        }
        return "SPRACHE: Schreibe auf Deutsch. Lockerer Umgangston. "
             . "Abkuerzungen: 'hab', 'gibts', 'ne', 'find ich'. "
             . "Beispiele: 'geht mir auch so', 'ja krass', 'stimmt irgendwie'";
    }

    /** Kurs-Generierung Sprach-Anweisung */
    public static function coursePromptHint(int $webappId): string
    {
        $lang = self::get($webappId);
        if ($lang === 'en') {
            return "Write ALL scripts in English. Professional, engaging tone. "
                 . "Target audience: English-speaking market.";
        }
        return "Schreibe ALLE Skripte auf Deutsch. Professionell, du-Form.";
    }

    /** Einfache UI-Strings nach Sprache */
    public static function t(int $webappId, string $key): string
    {
        $lang = self::get($webappId);
        return self::STRINGS[$lang][$key] ?? self::STRINGS['de'][$key] ?? $key;
    }

    private const STRINGS = [
        'de' => [
            'greeting_morning'  => 'Guten Morgen',
            'greeting_day'      => 'Hallo',
            'greeting_evening'  => 'Guten Abend',
            'limit_reached'     => 'Tageslimit erreicht',
            'limit_hint'        => 'Morgen kannst du wieder Fragen stellen!',
            'no_credits'        => 'Nicht genug Credits.',
            'members'           => 'Mitglieder',
            'courses'           => 'Kurse',
            'lessons'           => 'Lektionen',
            'bonus_tools'       => 'Bonus-Tools',
            'videos'            => 'Videos',
            'online'            => 'Online',
            'send'              => 'Senden',
            'message_placeholder' => 'Nachricht eingeben...',
            'search'            => 'Suchen',
            'settings'          => 'Einstellungen',
            'profile'           => 'Profil',
            'logout'            => 'Abmelden',
            'community'         => 'Community',
            'write_post'        => 'Schreib etwas...',
            'comment'           => 'Kommentar',
            'like'              => 'Gefaellt mir',
            'share'             => 'Teilen',
            'reply'             => 'Antworten',
            'delete'            => 'Loeschen',
            'cancel'            => 'Abbrechen',
            'save'              => 'Speichern',
            'close'             => 'Schliessen',
            'loading'           => 'Lade...',
            'no_posts'          => 'Keine Beitraege',
            'ask_question'      => 'Frag zum Video...',
            'coach_ready'       => 'Bereit? Stell mir gerne Fragen!',
            'video_complete'    => 'Video abgeschlossen!',
            'next_lesson'       => 'Weiter',
            'summary'           => 'Zusammenfassung',
            'welcome_back'      => 'Willkommen zurueck!',
            'continue_at'       => 'Du warst bei',
            'from_start'        => 'Von vorn',
        ],
        'en' => [
            'greeting_morning'  => 'Good morning',
            'greeting_day'      => 'Hello',
            'greeting_evening'  => 'Good evening',
            'limit_reached'     => 'Daily limit reached',
            'limit_hint'        => 'You can ask questions again tomorrow!',
            'no_credits'        => 'Not enough credits.',
            'members'           => 'Members',
            'courses'           => 'Courses',
            'lessons'           => 'Lessons',
            'bonus_tools'       => 'Bonus Tools',
            'videos'            => 'Videos',
            'online'            => 'Online',
            'send'              => 'Send',
            'message_placeholder' => 'Type a message...',
            'search'            => 'Search',
            'settings'          => 'Settings',
            'profile'           => 'Profile',
            'logout'            => 'Log out',
            'community'         => 'Community',
            'write_post'        => 'Write something...',
            'comment'           => 'Comment',
            'like'              => 'Like',
            'share'             => 'Share',
            'reply'             => 'Reply',
            'delete'            => 'Delete',
            'cancel'            => 'Cancel',
            'save'              => 'Save',
            'close'             => 'Close',
            'loading'           => 'Loading...',
            'no_posts'          => 'No posts yet',
            'ask_question'      => 'Ask about the video...',
            'coach_ready'       => 'Ready? Feel free to ask questions!',
            'video_complete'    => 'Video completed!',
            'next_lesson'       => 'Next',
            'summary'           => 'Summary',
            'welcome_back'      => 'Welcome back!',
            'continue_at'       => 'You were at',
            'from_start'        => 'Start over',
        ],
    ];
}
