<?php
/**
 * glulando.de — PostContentSanitizer v1.0 (22.05.2026)
 *
 * Deterministische 2. Schicht gegen halluzinierte Links in KI-Texten.
 * Entfernt Platzhalter-Link-Tokens, die LLMs trotz Prompt-Verbot manchmal
 * erzeugen (z.B. "[Link zum Kurs]", "[hier klicken]", Fake-Markdown-Links).
 * Reines String-Processing, KEIN Netzwerk, schnell, idempotent.
 *
 * Bewusst KONSERVATIV: entfernt nur Klammer-Token, deren Inhalt eindeutig auf
 * einen Link/CTA hindeutet (link/url/klick/hier/affiliate/platzhalter).
 * Legitime eckige Klammern ([Update], [wichtig]) bleiben unangetastet.
 * Erfundene Produktnamen in Freitext kann diese Schicht NICHT erkennen — das
 * deckt der AntiHallucinationGuard (Prompt-Ebene) ab.
 *
 * Aufgerufen von:
 *   - AdvertLabelEnforcer::enforce()  (Coach-/Experten-Replies, Mentions, AutoPost)
 *   - SpaceAutoPostService::generateContent()
 */

namespace Glulando\Services;

class PostContentSanitizer
{
    public static function clean(string $text): string
    {
        if ($text === '') return $text;
        $orig = $text;

        // 1) Fake-Markdown-Link mit Platzhalter-Ziel: [Sichtbar](link|url|#|hier...)
        //    -> nur sichtbaren Text behalten. Echte Markdown-Links (...)(https://realdomain)
        //    werden NICHT getroffen und bleiben fuer AdvertLabelEnforcer erhalten.
        $text = preg_replace_callback(
            '/\[([^\]\n]{1,80})\]\(\s*(?:https?:\/\/)?'
            . '(?:link|url|hier(?:\s*klicken)?|dein[-\s]?link|affiliate[-\s]?link|'
            . 'kurs[-\s]?link|platzhalter|einf[u\x{00fc}]gen|#|\.{1,3})\s*\)/iu',
            static fn($m) => $m[1],
            $text
        );

        // 2) Platzhalter-Token in eckigen Klammern mit Link-Bezug, optional mit
        //    fuehrendem "von/unter/siehe/hier" + Pfeil und nachgestelltem (Werbung).
        //    Beispiele: "[Link zum Kurs]", "von [Link] (Werbung)", "-> [hier klicken]"
        $text = preg_replace(
            '/\s*(?:\x{2192}|->)?\s*(?:\b(?:von|unter|siehe|hier)\s+)?'
            . '\[[^\]\n]*?(?:link|url|klick|hier|affiliate|platzhalter)[^\]\n]*?\]'
            . '\s*(?:\((?:werbung|anzeige|ad)\))?/iu',
            ' ',
            $text
        );

        if ($text === $orig) return $orig; // nichts entfernt -> Original unangetastet

        // 3) Aufraeumen der entstandenen Luecken
        $text = preg_replace('/(?:\x{2192}|->)\s*(?=[\s).,!?]|$)/u', '', $text); // Pfeil ins Leere
        $text = preg_replace('/[ \t]{2,}/u', ' ', $text);                        // Doppel-Spaces
        $text = preg_replace('/\s+([.,;:!?])/u', '$1', $text);                   // " ." -> "."
        $text = preg_replace('/\(\s+/u', '(', $text);
        $text = preg_replace('/\s+\)/u', ')', $text);
        $text = preg_replace('/\(\s*\)/u', '', $text);                           // leere ()
        $text = preg_replace('/[ \t]+\n/u', "\n", $text);                        // Zeilenende-Spaces
        $text = preg_replace('/\n{3,}/u', "\n\n", $text);

        $text = trim($text);
        if ($text === '') return $orig; // Notbremse: nie leeren String liefern

        error_log('[PostSanitizer] placeholder link removed');
        return $text;
    }
}
