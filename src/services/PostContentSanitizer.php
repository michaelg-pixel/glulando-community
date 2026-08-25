<?php
/**
 * glulando.de — PostContentSanitizer v1.3 (25.08.2026)
 *
 * Deterministische 2. Schicht gegen halluzinierte Links/Assets in KI-Texten.
 *
 * v1.3 25.08.2026: + fixCourseLinks(). Zentrale Reparatur toter Kurs-Links.
 *   KI-Texte enthielten "/courses/{ID}" (z.B. "Schau dir das an: /courses/76").
 *   Die SPA-Route /courses/{slug} loest AUSSCHLIESSLICH ueber den Slug auf
 *   (MemberCourseController::getCourse) — die numerische ID landete immer bei
 *   "Kurs nicht gefunden". Jetzt wird jede numerische Kurs-ID beim Speichern
 *   auf ein tatsaechlich erreichbares Ziel umgeschrieben:
 *     1. Community-Space vom Typ 'course' -> /dashboard?openSpace={id}
 *        (Leser bleibt im Feed, kein Wechsel in die Standalone-Ansicht)
 *     2. sonst /courses/{slug}
 *   Absolute wie relative Links werden erfasst, der Host bleibt erhalten.
 *   /courses/{ID}/checkout bleibt UNANGETASTET (negative Lookahead).
 *   Pro Aufruf gecacht, fail-safe: bei DB-Fehler bleibt der Text unveraendert.
 *
 * v1.2 01.08.2026: + stripUnprovenClaims(). Backstop gegen unbelegte
 *   Erfolgsversprechen und erfundenen Social Proof in KI-Kommentaren, z.B.
 *   >Viele Mitglieder haben bereits positive Erfahrungen gemacht ... Das
 *   koennte der Schluessel zu deinem Erfolg sein.< Beides ist ohne Nachweis
 *   irrefuehrende Werbung (UWG §5) und bei Gesundheits-/Geld-Themen besonders
 *   riskant. Es werden NUR die betroffenen Saetze entfernt, Zeilenumbrueche
 *   bleiben erhalten (DELIM_CAPTURE). Notbremsen: max. 50% des Textes duerfen
 *   wegfallen, Restlaenge >= 40 Zeichen — sonst Originaltext.
 *   Ausnahme: Saetze mit "nicht garantiert"/"keine Garantie" bleiben stehen
 *   (das sind gewollte Disclaimer).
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
    /** v1.2: Notbremsen fuer stripUnprovenClaims(). */
    private const CLAIM_MIN_KEEP_CHARS = 40;
    private const CLAIM_MAX_REMOVE_RATIO = 0.5;

    /** v1.3: Aufgeloeste Kurs-Ziele pro Request. */
    private static array $courseTargetCache = [];

    /** v1.2: Saetze mit diesen Formulierungen sind gewollte Disclaimer. */
    private const CLAIM_WHITELIST = '/(nicht garantiert|keine garantie|ohne garantie|no guarantee|individuell verschieden|keine heilversprechen)/iu';

    /** v1.2: Unbelegter Social Proof + Erfolgsversprechen. */
    private const CLAIM_PATTERNS = [
        // --- Erfundener Social Proof ---
        '/(viele|zahlreiche|etliche|hunderte|tausende)\s+(mitglieder|member|teilnehmer\w*|kund\w+|leser\w*|leute|frauen|m(?:ae|\x{00e4})nner)\s+(haben|hatten|berichten|erz(?:ae|\x{00e4})hlen|sagen|schw(?:oe|\x{00f6})ren|konnten)/iu',
        '/(andere|weitere|einige)\s+(mitglieder|member|teilnehmer\w*)\s+(haben|berichten|erz(?:ae|\x{00e4})hlen)/iu',
        '/many\s+(members|participants|customers|people)\s+(have|report|say)/i',
        // --- Erfolgsversprechen ---
        '/schl(?:ue|\x{00fc})ssel zu (deinem|ihrem|eurem|dem) erfolg/iu',
        '/key to (your|the) success/i',
        '/(dein|ihr) (pers(?:oe|\x{00f6})nlicher )?durchbruch/iu',
        '/(erfolg|ergebnis\w*|resultat\w*|abnehmen|umsatz|einkommen)[^.!?]{0,60}\bgarantiert\b/iu',
        '/\bgarantiert\b[^.!?]{0,60}(erfolg|ergebnis|abnehmen|umsatz|einkommen)/iu',
        '/funktioniert (bei|f(?:ue|\x{00fc})r) jed(em|en|er)\b/iu',
        '/(ich )?verspreche (dir|euch|ihnen)\b/iu',
        '/du wirst (es )?(definitiv|garantiert|sicher|auf jeden fall)\b/iu',
        '/endlich (klappt|funktioniert) es\b/iu',
    ];

    public static function clean(string $text): string
    {
        if ($text === '') return $text;

        $text = self::fixCourseLinks($text);
        $text = self::stripPlaceholderLinks($text);
        $text = self::stripFakeAssetMentions($text);
        $text = self::stripUnprovenClaims($text);

        return $text;
    }

    /**
     * v1.3: "/courses/{ID}" -> erreichbares Ziel (Kurse-Space bevorzugt).
     *
     * Der negative Lookahead schuetzt laengere Pfade: /courses/12/checkout und
     * /courses/12/player bleiben unveraendert. Ein bereits korrekter
     * Slug-Link (/courses/mein-kurs) matcht ohnehin nicht.
     */
    private static function fixCourseLinks(string $text): string
    {
        if (!preg_match('#/courses/\d+#', $text)) return $text;

        $out = preg_replace_callback(
            '#(https?://[a-z0-9\.\-]+)?/courses/(\d+)(?![\w/\-])#i',
            static function ($m) {
                $target = self::resolveCourseTarget((int)$m[2]);
                if ($target === null) return $m[0];
                return ($m[1] ?? '') . $target;
            },
            $text
        );

        if (!is_string($out) || $out === '') return $text;   // Notbremse
        if ($out !== $text) error_log('[PostSanitizer] numerischer Kurs-Link umgeschrieben');
        return $out;
    }

    /** v1.3: Ziel fuer eine Kurs-ID. null = unbekannt -> Text unveraendert. */
    private static function resolveCourseTarget(int $courseId): ?string
    {
        if ($courseId <= 0) return null;
        if (array_key_exists($courseId, self::$courseTargetCache)) {
            return self::$courseTargetCache[$courseId];
        }

        $target = null;
        try {
            $db = \Glulando\Core\Database::getInstance();
            $course = $db->queryOne(
                "SELECT webapp_id, slug FROM courses WHERE id = ?",
                [$courseId]
            );
            if ($course) {
                $space = $db->queryOne(
                    "SELECT id FROM community_spaces
                      WHERE webapp_id = ? AND space_type = 'course' AND status = 'active'
                      ORDER BY sort_order ASC, id ASC LIMIT 1",
                    [(int)$course->webapp_id]
                );
                if ($space && (int)$space->id > 0) {
                    $target = '/dashboard?openSpace=' . (int)$space->id;
                } elseif (!empty($course->slug)) {
                    $target = '/courses/' . $course->slug;
                }
            }
        } catch (\Throwable $e) {
            error_log('[PostSanitizer] Kurs-Link-Aufloesung fehlgeschlagen: ' . $e->getMessage());
        }

        self::$courseTargetCache[$courseId] = $target;
        return $target;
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
     * v1.2: Unbelegte Erfolgsversprechen + erfundenen Social Proof entfernen.
     *
     * Arbeitet satzweise. Trennzeichen (inkl. Zeilenumbrueche) werden per
     * PREG_SPLIT_DELIM_CAPTURE erhalten, damit Absaetze nicht kollabieren.
     */
    private static function stripUnprovenClaims(string $text): string
    {
        $orig = $text;
        if (trim($text) === '') return $orig;

        $parts = preg_split('/(?<=[.!?])(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts) || count($parts) < 1) return $orig;

        $out = '';
        $removed = 0;

        for ($i = 0, $n = count($parts); $i < $n; $i += 2) {
            $sentence = $parts[$i];
            $sep = $parts[$i + 1] ?? '';

            if (self::isUnprovenClaim($sentence)) {
                $removed++;
                error_log('[PostSanitizer] unproven claim removed: '
                    . mb_substr(trim($sentence), 0, 80));
                continue;
            }
            $out .= $sentence . $sep;
        }

        if ($removed === 0) return $orig;

        $out = self::cleanupGaps($out);

        // Notbremsen: nichts kaputt machen.
        $origLen = mb_strlen(trim($orig));
        $newLen  = mb_strlen($out);
        if ($newLen < self::CLAIM_MIN_KEEP_CHARS) return $orig;
        if ($origLen > 0 && (1 - ($newLen / $origLen)) > self::CLAIM_MAX_REMOVE_RATIO) return $orig;

        return $out;
    }

    private static function isUnprovenClaim(string $sentence): bool
    {
        if (trim($sentence) === '') return false;
        if (preg_match(self::CLAIM_WHITELIST, $sentence)) return false;

        foreach (self::CLAIM_PATTERNS as $pattern) {
            if (preg_match($pattern, $sentence)) return true;
        }
        return false;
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
