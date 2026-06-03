<?php
/**
 * glulando.de — PostContentSanitizer v1.1 (03.06.2026)
 *
 * Deterministische 2. Schicht gegen halluzinierte Links/Assets in KI-Texten.
 *
 * v1.1 03.06.2026: + stripFakeAssetMentions(). Backstop gegen erfundene,
 *   BENANNTE Assets OHNE Link, z.B. >Nutze dazu die "Nischen-Detektiv: Die
 *   7-Schritte-Formel zur Goldgraeber-Nische".<. Der AntiHallucinationGuard
 *   verbietet das per Prompt, aber LLMs erfinden gelegentlich trotzdem einen
 *   griffigen Produkt-/Formel-/PDF-Namen in typografischen Anfuehrungszeichen.
 *   Sehr eng gefasst (Verb-Trigger + Anfuehrungs-Asset + Asset-Stichwort +
 *   KEIN http im Satz), um false positives zu vermeiden. Legitime Zitate ohne
 *   Asset-Stichwort bleiben unangetastet.
 *
 * v1.0 22.05.2026: Entfernt Platzhalter-Link-Tokens (z.B. "[Link zum Kurs]",
 *   "[hier klicken]", Fake-Markdown-Links). Reines String-Processing, KEIN
 *   Netzwerk, schnell, idempotent.
 *
 * Bewusst KONSERVATIV. Erfundene Produktnamen in reinem Freitext (ohne
 * Anfuehrungszeichen + Stichwort) deckt weiterhin der AntiHallucinationGuard
 * (Prompt-Ebene) ab.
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

        $text = self::stripPlaceholderLinks($text);
        $text = self::stripFakeAssetMentions($text);

        return $text;
    }

    /**
     * v1.0: Platzhalter-Link-Tokens & Fake-Markdown-Links entfernen.
     */
    private static function stripPlaceholderLinks(string $text): string
    {
        $orig = $text;

        // 1) Fake-Markdown-Link mit Platzhalter-Ziel: [Sichtbar](link|url|#|hier...)
        $text = preg_replace_callback(
            '/\[([^\]\n]{1,80})\]\(\s*(?:https?:\/\/)?'
            . '(?:link|url|hier(?:\s*klicken)?|dein[-\s]?link|affiliate[-\s]?link|'
            . 'kurs[-\s]?link|platzhalter|einf[u\x{00fc}]gen|#|\.{1,3})\s*\)/iu',
            static fn($m) => $m[1],
            $text
        );

        // 2) Platzhalter-Token in eckigen Klammern mit Link-Bezug.
        $text = preg_replace(
            '/\s*(?:\x{2192}|->)?\s*(?:\b(?:von|unter|siehe|hier)\s+)?'
            . '\[[^\]\n]*?(?:link|url|klick|hier|affiliate|platzhalter)[^\]\n]*?\]'
            . '\s*(?:\((?:werbung|anzeige|ad)\))?/iu',
            ' ',
            $text
        );

        if ($text === $orig) return $orig;

        $text = self::cleanupGaps($text);
        if ($text === '') return $orig;

        error_log('[PostSanitizer] placeholder link removed');
        return $text;
    }

    /**
     * v1.1: Erfundene benannte Assets OHNE Link entfernen.
     *
     * Match-Bedingung (alle muessen erfuellt sein, sonst kein Eingriff):
     *   a) Verb-Trigger am Satzanfang/-teil: nutze|hol dir|lade|sieh dir an|
     *      schau dir an|verwende|check|hol dir jetzt ...
     *   b) Asset in typografischen ODER geraden Anfuehrungszeichen.
     *   c) Asset-Stichwort im benannten Titel ODER im selben Satz:
     *      formel|checkliste|anleitung|guide|pdf|vorlage|template|methode|
     *      blueprint|leitfaden|framework|playbook|cheat[- ]?sheet|workbook
     *   d) KEIN http(s):// im selben Satz (sonst ist es ein echter Link).
     *
     * Wird die Regel erfuellt, wird der GESAMTE betroffene Satz entfernt
     * (sauberer als nur den Asset-Namen rauszuschneiden, da der Rest des
     * Satzes meist nur als Aufhaenger fuer das Fake-Asset dient).
     */
    private static function stripFakeAssetMentions(string $text): string
    {
        $orig = $text;

        // In Saetze splitten (Satzende . ! ? gefolgt von Space/Zeilenende),
        // typografische Quotes als Satzbestandteil belassen.
        $sentences = preg_split('/(?<=[.!?])\s+/u', $text);
        if (!$sentences || count($sentences) < 1) return $orig;

        $verb = '(?:nutze|hol\s+dir|lade(?:\s+dir)?|sieh\s+dir\s+an|schau\s+dir\s+an|'
              . 'verwende|check(?:\s+dir)?|sicher\s+dir|hol\s+dir\s+jetzt|'
              . 'l[a\x{00e4}]dt?\s+dir|greif\s+zu|nimm\s+dir)';
        $asset = '(?:formel|checkliste|anleitung|guide|pdf|vorlage|template|methode|'
               . 'blueprint|leitfaden|framework|playbook|cheat[-\s]?sheet|workbook|'
               . 'roadmap|toolkit|spickzettel|arbeitsblatt)';
        // typografische („ ") und gerade (" ") Anfuehrungszeichen
        $quoted = '(?:\x{201e}[^\x{201c}\n]{3,80}\x{201c}|"[^"\n]{3,80}")';

        $kept = [];
        $removed = 0;
        foreach ($sentences as $s) {
            $hasHttp  = (bool) preg_match('#https?://#i', $s);
            $hasVerb  = (bool) preg_match('/' . $verb . '\b/iu', $s);
            $hasQuote = (bool) preg_match('/' . $quoted . '/u', $s);
            // Asset-Stichwort entweder im ganzen Satz ODER im Anfuehrungstitel
            $hasAsset = (bool) preg_match('/' . $asset . '/iu', $s);

            if (!$hasHttp && $hasVerb && $hasQuote && $hasAsset) {
                $removed++;
                error_log('[PostSanitizer] fake asset mention removed: '
                    . mb_substr(trim($s), 0, 80));
                continue; // Satz verwerfen
            }
            $kept[] = $s;
        }

        if ($removed === 0) return $orig;

        $text = trim(implode(' ', $kept));
        // Mehrfache Leerzeilen/Spaces aufraeumen, die durch Entfernen entstehen
        $text = preg_replace('/[ \t]{2,}/u', ' ', $text);
        $text = preg_replace('/\n{3,}/u', "\n\n", $text);
        $text = trim($text);

        if ($text === '') return $orig; // Notbremse
        return $text;
    }

    /**
     * Aufraeumen der Luecken nach Token-Entfernung (aus v1.0).
     */
    private static function cleanupGaps(string $text): string
    {
        $text = preg_replace('/(?:\x{2192}|->)\s*(?=[\s).,!?]|$)/u', '', $text);
        $text = preg_replace('/[ \t]{2,}/u', ' ', $text);
        $text = preg_replace('/\s+([.,;:!?])/u', '$1', $text);
        $text = preg_replace('/\(\s+/u', '(', $text);
        $text = preg_replace('/\s+\)/u', ')', $text);
        $text = preg_replace('/\(\s*\)/u', '', $text);
        $text = preg_replace('/[ \t]+\n/u', "\n", $text);
        $text = preg_replace('/\n{3,}/u', "\n\n", $text);
        return trim($text);
    }
}
