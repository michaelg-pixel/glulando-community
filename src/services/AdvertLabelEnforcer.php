<?php
/**
 * glulando.de — AdvertLabelEnforcer v1.4
 *
 * v1.4 (2026-06-07): autoLinkNamedResources() erweitertes Matching — auch OHNE
 *   Anführungszeichen. v1.3 matchte nur Titel in Quotes ("Titel"). Die KI schreibt
 *   Titel jedoch häufig ohne Quotes (z.B. "Die Affiliate-Produkt-Auswahl-Checkliste
 *   (mit Bewertungsbogen) ist ein hilfreiches Tool ..."). Lösung: nach dem
 *   Quote-Match wird zusätzlich ein Quote-freies Match versucht (case-insensitive,
 *   nur Titel >= 15 Zeichen für Eindeutigkeit). Der Link wird dann am Ende des
 *   Titels eingefügt. Reihenfolge: zuerst Quote-Match (präziser), dann Bare-Match.
 * v1.3 (2026-06-03): + autoLinkNamedResources() — deterministischer Backstop
 *   gegen "genannt aber nicht verlinkt". Die KI nannte trotz AntiHallucinationGuard-
 *   Regel ("nur MIT Link erwaehnen") gelegentlich einen ECHTEN Resource-Titel in
 *   Anfuehrungszeichen OHNE /resources/{id}-Link (z.B. Post #2051: "Mini-Guide:
 *   Marktvalidierung in 7 Tagen" ohne Link). Folge: Member liest einen PDF-Titel
 *   als Versprechen, kann ihn aber nicht abrufen -> toter Verweis. Fix: wenn
 *   enforce() mit $webappId aufgerufen wird UND der Text noch KEINEN resources-Link
 *   hat, wird der erste genannte (quotierte) echte Resource-Titel automatisch mit
 *   seinem echten Link versehen. Laeuft VOR limitResourceLinks + Labeling, damit
 *   der neue Link das Werbe-Label erhaelt. Titel-Quelle: AntiHallucinationGuard::
 *   loadResources() (gecacht). Rueckwaertskompatibel: ohne $webappId unveraendert.
 * v1.2 (25.05.2026): + limitResourceLinks() — erzwingt deterministisch MAX. EINEN
 *   /resources/{id}-Link pro Post/Kommentar. Die KI listete trotz Prompt mehrere
 *   Resource-Links in einem Post (z.B. /resources/17 UND /resources/14), teils mit
 *   totem Ziel. Ueberzaehlige Resource-URLs (+ optionales Label dahinter) werden
 *   entfernt, der erste Link bleibt. Laeuft VOR Markdown-Entpacken/Labeling.
 * v1.1 (22.05.2026): + PostContentSanitizer::clean() als ALLERERSTER Schritt
 *   (vor dem http-Early-Return), damit Platzhalter-Link-Tokens wie
 *   "[Link zum Kurs]" auch dann entfernt werden, wenn der Text gar keinen
 *   echten http-Link enthaelt. Greift dadurch fuer alle enforce()-Aufrufer
 *   (Coach-Replies, KI-Experten, Mentions, AutoPost).
 *
 * Rechtsgrundlage: UWG §5a Abs. 4 (Schleichwerbungs-Verbot)
 * Anwendung: Coach-Replies, KI-Experten-Antworten, @-Mention-Replies, Auto-Posts.
 *
 * Idempotent: Texte mit bereits korrekt gekennzeichneten Links bleiben unveraendert.
 * Auch "(Anzeige)" und "(Ad)" werden als gueltige Kennzeichnung anerkannt.
 *
 * Nutzung:
 *   $cleanText = AdvertLabelEnforcer::enforce($aiOutput);
 *   $cleanText = AdvertLabelEnforcer::enforce($aiOutput, 'en'); // -> " (Ad)"
 *   $cleanText = AdvertLabelEnforcer::enforce($aiOutput, 'de', $webappId); // + Auto-Link
 */

namespace Glulando\Services;

class AdvertLabelEnforcer
{
    /** Wie viele Zeichen nach dem Link werden auf vorhandenes Label geprueft. */
    private const LOOKAHEAD = 25;

    /** Max. erlaubte /resources/{id}-Links pro Text. */
    private const MAX_RESOURCE_LINKS = 1;

    /** Gueltige Werbe-Labels (case-insensitive). */
    private const VALID_LABELS_REGEX = '/^\s*\((?:Werbung|Anzeige|Ad|Sponsored|Werbelink)\)/iu';

    /**
     * Haengt " (Werbung)" (oder Sprach-aequivalent) hinter jeden Link, der noch
     * keine Werbe-Kennzeichnung hat. Entfernt zuvor halluzinierte Platzhalter-Links,
     * verlinkt genannte echte Resources nach (v1.3/v1.4) und reduziert ueberzaehlige
     * Resource-Links auf einen.
     *
     * @param string   $text     AI-Output
     * @param string   $lang     'de' (default) oder 'en'
     * @param int|null $webappId Wenn gesetzt: autoLinkNamedResources() aktiv.
     * @return string
     */
    public static function enforce(string $text, string $lang = 'de', ?int $webappId = null): string
    {
        // v1.1: Halluzinierte Platzhalter-/Fake-Links zuerst raus (auch ohne http).
        $text = PostContentSanitizer::clean($text);

        // v1.3/v1.4: Genannten aber unverlinkten echten Resource-Titel nachverlinken
        // (nur wenn webappId bekannt). Muss VOR limitResourceLinks + Labeling laufen.
        if ($webappId !== null && $webappId > 0) {
            $text = self::autoLinkNamedResources($text, $webappId);
        }

        // v1.2: Max. EIN Resource-Link pro Post — Ueberzaehlige entfernen.
        $text = self::limitResourceLinks($text, self::MAX_RESOURCE_LINKS);

        if ($text === '' || mb_strpos($text, 'http') === false) return $text;

        $label = $lang === 'en' ? ' (Ad)' : ' (Werbung)';

        // Markdown-Links [Title](URL) zuerst entpacken (Frontend rendert kein Markdown,
        // aber sie wuerden den Link verstecken)
        $text = preg_replace_callback(
            '/\[([^\]]+)\]\((https?:\/\/[^)]+)\)/u',
            fn($m) => $m[1] . ': ' . $m[2],
            $text
        );

        return preg_replace_callback(
            '#(https?://[^\s<>"\']+)#u',
            function ($m) use ($text, $label) {
                // Trailing punctuation aus URL holen, damit "https://x.com." nicht
                // als ".com." gilt
                $url = rtrim($m[1], '.,;:!?)');
                $trailing = substr($m[1], strlen($url));

                $pos = mb_strpos($text, $m[1]);
                if ($pos === false) return $url . $trailing . $label;

                $after = mb_substr($text, $pos + mb_strlen($m[1]), self::LOOKAHEAD);
                if (preg_match(self::VALID_LABELS_REGEX, $after)) {
                    return $m[1]; // schon korrekt gekennzeichnet
                }

                return $url . $trailing . $label;
            },
            $text
        );
    }

    /**
     * v1.3/v1.4: Sucht einen ECHTEN Resource-Titel im Text.
     *
     * Suchreihenfolge:
     *  1. Titel in Anführungszeichen (", \u{201E}, \u{201C}/\u{201D}) — präziser Match.
     *  2. Titel ohne Anführungszeichen (case-insensitive, nur Titel >= 15 Zeichen).
     *     Wird nur versucht wenn kein Quote-Match gefunden wurde.
     *
     * Ist ein Titel gefunden und noch KEIN /resources/{id}-Link vorhanden, wird
     * direkt hinter dem Titel ": {base}/resources/{id}" eingefügt. Max. EINE Resource.
     */
    private static function autoLinkNamedResources(string $text, int $webappId): string
    {
        if ($text === '') return $text;
        // Schon ein Resource-Link drin? Dann nichts tun.
        if (preg_match('#/resources/\d+#', $text)) return $text;

        try {
            $res = AntiHallucinationGuard::loadResources($webappId);
        } catch (\Throwable $e) {
            error_log('[AdvertLabel] autoLink loadResources err: ' . $e->getMessage());
            return $text;
        }
        $pdfs = $res['pdfs'] ?? [];
        $base = $res['base'] ?? '';
        if (empty($pdfs) || $base === '') return $text;

        foreach ($pdfs as $p) {
            $title = trim((string)($p->title ?? ''));
            $id    = (int)($p->id ?? 0);
            if ($id <= 0 || mb_strlen($title) < 8) continue;

            $q    = preg_quote($title, '#');
            $link = ': ' . rtrim($base, '/') . '/resources/' . $id;

            // --- 1. Quote-Match (v1.3) ---
            // Oeffnendes Quote: " oder \u{201E} oder \u{201C} ; schliessendes: " oder \u{201C} oder \u{201D}
            $patQuoted = '#(["\x{201E}\x{201C}])' . $q . '(["\x{201C}\x{201D}])#u';
            if (preg_match($patQuoted, $text, $m, PREG_OFFSET_CAPTURE)) {
                $matchEnd = $m[0][1] + strlen($m[0][0]);
                $out = substr($text, 0, $matchEnd) . $link . substr($text, $matchEnd);
                error_log('[AdvertLabel] auto-linked (quoted) resource #' . $id . ' wid=' . $webappId);
                return $out;
            }

            // --- 2. Bare-Match (v1.4) — nur für Titel >= 15 Zeichen ---
            if (mb_strlen($title) < 15) continue;
            $patBare = '#' . $q . '#iu';
            if (preg_match($patBare, $text, $m, PREG_OFFSET_CAPTURE)) {
                $matchEnd = $m[0][1] + strlen($m[0][0]);
                // Sicherstellen dass danach kein Satzzeichen direkt auf den Titel folgt,
                // das Teil des Titels sein könnte (Klammer schließen etc.)
                $charAfter = mb_substr($text, mb_strlen(mb_substr($text, 0, $matchEnd)), 1);
                if ($charAfter === ')') {
                    // Klammer gehört zum Titel (z.B. "(mit Bewertungsbogen)") — weiter scannen
                    // Offset hinter der schließenden Klammer suchen
                    $closeParen = strpos($text, ')', $matchEnd);
                    if ($closeParen !== false) {
                        $matchEnd = $closeParen + 1;
                    }
                }
                $out = substr($text, 0, $matchEnd) . $link . substr($text, $matchEnd);
                error_log('[AdvertLabel] auto-linked (bare) resource #' . $id . ' wid=' . $webappId);
                return $out;
            }
        }
        return $text;
    }

    /**
     * v1.2: Reduziert /resources/{id}-Links auf max. $max Stueck.
     * Behaelt die ersten $max, entfernt jede weitere URL inkl. evtl. direkt
     * folgendem Werbe-Label und Satzzeichen. Laeuft vor dem Labeling, daher ist
     * ein Label hinter ueberzaehligen Links nur bei Re-Processing vorhanden.
     */
    private static function limitResourceLinks(string $text, int $max = 1): string
    {
        if ($text === '' || $max < 0) return $text;
        // Vollstaendige http(s)-URL die auf /resources/{id} zeigt, inkl. evtl.
        // Satzzeichen direkt danach und optionalem Werbe-Label.
        $pattern = '#https?://[^\s<>"\']*?/resources/\d+[.,;:!?]*'
                 . '(?:\s*\((?:Werbung|Anzeige|Ad|Sponsored|Werbelink)\))?#iu';

        $count = preg_match_all($pattern, $text, $m);
        if ($count === false || $count <= $max) return $text;

        $seen = 0;
        $out = preg_replace_callback(
            $pattern,
            function ($mm) use (&$seen, $max) {
                $seen++;
                return $seen <= $max ? $mm[0] : ' ';
            },
            $text
        );
        if ($out === null) return $text;

        // Luecken aufraeumen (Doppel-Spaces, Space vor Satzzeichen, leere Klammern)
        $out = preg_replace('/[ \t]{2,}/u', ' ', $out);
        $out = preg_replace('/\s+([.,;:!?])/u', '$1', $out);
        $out = preg_replace('/\(\s*\)/u', '', $out);
        $out = preg_replace('/[ \t]+\n/u', "\n", $out);
        $out = trim($out);

        if ($out === '') return $text; // Notbremse
        error_log('[AdvertLabel] limited resource links: ' . $count . ' -> ' . $max);
        return $out;
    }

    /**
     * Pruefen ob ein Text Links ohne Label enthaelt (fuer Logging/Audits).
     */
    public static function hasUnlabeledLink(string $text): bool
    {
        if (!preg_match_all('#(https?://[^\s<>"\']+)#u', $text, $m, PREG_OFFSET_CAPTURE)) {
            return false;
        }
        foreach ($m[1] as $match) {
            $url = $match[0];
            $offset = $match[1];
            $after = mb_substr($text, mb_strlen(mb_substr($text, 0, $offset)) + mb_strlen($url), self::LOOKAHEAD);
            if (!preg_match(self::VALID_LABELS_REGEX, $after)) {
                return true;
            }
        }
        return false;
    }
}
