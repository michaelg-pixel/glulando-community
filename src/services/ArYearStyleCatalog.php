<?php
/**
 * ArYearStyleCatalog v1.0 (03.09.2026)
 *
 * Waehlbare Textbauweise ("Stil") und Erzaehlstimme ("Stimme") einer
 * Dauer-Kampagne.
 *
 * WARUM WAEHLBAR: bisher stand EIN Aufbau fest im Prompt — Mehrwert, dann
 * Angebot. Der traegt lange, aber er klingt bei hundert Mails im Jahr
 * irgendwann wie eine Zeitschriftenkolumne. Wer eine Liste hat, die auf
 * Geschichten anspringt, oder eine, die kurze Direktheit will, konnte das
 * nicht sagen.
 *
 * WARUM STIL UND STIMME GETRENNT: der Stil bestimmt die REIHENFOLGE der
 * Gedanken (erst Problem, dann Loesung — oder erst Szene, dann Lehre). Die
 * Stimme bestimmt den KLANG. Beides in eine Liste zu werfen haette dreissig
 * Kombinationen als dreissig Eintraege bedeutet, von denen die Haelfte
 * sinnlos ist.
 *
 * WARUM KEINE ECHTEN NAMEN BEKANNTER MARKETER: "schreib wie <Name>" liefert
 * in der Praxis eine Karikatur — das Modell greift nach den auffaelligen
 * Ticks (Ausrufezeichen, Superlative, Dringlichkeitsfloskeln), nicht nach
 * dem, was den Text gut macht. Genau diese Ticks sind im deutschen Recht
 * heikel und kosten Zustellbarkeit. Die Archetypen unten beschreiben
 * stattdessen, WAS eine Stimme tut. Das ist steuerbar und wiederholbar.
 *
 * WAS HIER NICHT STEHT: die rechtlichen Regeln (keine erfundenen Zahlen,
 * keine Einkommensversprechen, UWG) bleiben in ArYearMailService. Kein
 * Stil darf sie ueberschreiben — sonst waere die Wahl einer Stilrichtung
 * ein Weg, die Bremse zu loesen.
 */

namespace Glulando\Services;

class ArYearStyleCatalog
{
    public const DEFAULT_STYLE = 'value';
    public const DEFAULT_VOICE = 'mentor';

    /** Aufbau der Mail. label/hint gehen in die Oberflaeche, prompt an die KI. */
    private const STYLES = [
        'value' => [
            'label' => 'Ratgeber',
            'hint'  => 'Erst echter Nutzwert, dann das Angebot als Folge daraus.',
            'prompt' =>
                "1. Ein Einstieg, der den Leser in seiner Lage abholt.\n" .
                "2. Echter Mehrwert: eine Regel, ein Vorgehen, eine Einordnung — " .
                "etwas, das auch ohne Kauf nuetzt. Das ist der laengste Teil.\n" .
                "3. Das Angebot als logische Folge daraus, nicht als Bruch.\n" .
                "4. Genau EINMAL {{LINK}}.",
        ],
        'story' => [
            'label' => 'Storytelling',
            'hint'  => 'Eine kurze Szene, eine Wendung, daraus die Lehre.',
            'prompt' =>
                "1. Eine konkrete kleine Szene: ein Mensch, ein Moment, ein Satz. " .
                "Erfinde keine nachpruefbaren Details (keine Namen echter Personen, " .
                "keine Orte mit Zahlen) — eine typische Situation genuegt.\n" .
                "2. Die Wendung: was in der Szene schiefging oder klickte.\n" .
                "3. Die Lehre daraus, in einem Satz, allgemein gueltig.\n" .
                "4. Das Angebot als das Werkzeug zu dieser Lehre, dann {{LINK}}.\n" .
                "Erzaehl in der Vergangenheit, halte die Szene unter 80 Woertern.",
        ],
        'aida' => [
            'label' => 'AIDA',
            'hint'  => 'Aufmerksamkeit, Interesse, Verlangen, Handlung.',
            'prompt' =>
                "Folge AIDA in genau dieser Reihenfolge, ohne die Stufen zu " .
                "benennen:\n" .
                "1. AUFMERKSAMKEIT: ein Satz, der den Leser anhalten laesst — eine " .
                "unerwartete Beobachtung, keine Schlagzeile.\n" .
                "2. INTERESSE: warum das gerade IHN betrifft.\n" .
                "3. VERLANGEN: wie es waere, wenn das Problem weg ist. Beschreibe " .
                "den Zustand, nicht das Produkt.\n" .
                "4. HANDLUNG: ein klarer, ruhiger naechster Schritt mit {{LINK}}.\n" .
                "Kein Druck, keine Fristen, keine kuenstliche Knappheit.",
        ],
        'pas' => [
            'label' => "Problem \u{2192} L\u{00F6}sung",
            'hint'  => 'Problem benennen, zuspitzen, dann aufloesen (PAS).',
            'prompt' =>
                "Folge PAS:\n" .
                "1. PROBLEM: benenne es so genau, dass der Leser denkt 'das kenne ich'.\n" .
                "2. ZUSPITZUNG: was es kostet, wenn es so bleibt — sachlich, in " .
                "Zeit, Muehe oder verpassten Moeglichkeiten. Keine Angstmache, keine " .
                "Katastrophen.\n" .
                "3. LOESUNG: der Weg heraus, und das Angebot als Abkuerzung darauf, " .
                "dann {{LINK}}.",
        ],
        'bab' => [
            'label' => "Vorher \u{2192} Nachher",
            'hint'  => 'Ausgangslage, Zielbild, Bruecke dazwischen.',
            'prompt' =>
                "Folge Vorher-Nachher-Bruecke:\n" .
                "1. VORHER: die Lage, in der der Leser jetzt steckt.\n" .
                "2. NACHHER: wie es stattdessen aussehen koennte. Beschreibe den " .
                "Alltag, nicht Ergebnisse in Zahlen.\n" .
                "3. BRUECKE: der erste konkrete Schritt von hier nach dort — und das " .
                "Angebot als diese Bruecke, dann {{LINK}}.",
        ],
        'cliffhanger' => [
            'label' => 'Cliffhanger',
            'hint'  => 'Endet mit einer offenen Frage auf die naechste Mail.',
            'prompt' =>
                "1. Steig mitten im Gedanken ein, als waere das Gespraech nie " .
                "unterbrochen worden.\n" .
                "2. Loese EINE Frage vollstaendig auf — der Leser muss diese Mail " .
                "als abgeschlossen empfinden.\n" .
                "3. Das Angebot als das Naheliegende dazu, mit {{LINK}}.\n" .
                "4. Der LETZTE Satz oeffnet eine neue Schleife: eine Frage oder ein " .
                "Widerspruch, den du beim naechsten Mal aufloest. Nenne dabei KEIN " .
                "Datum und kein Thema der naechsten Mail — welche als naechste kommt, " .
                "entscheidet die Kampagne erst beim Versand.",
        ],
    ];

    /** Klang. Archetypen statt Namen, siehe Kopfkommentar. */
    private const VOICES = [
        'mentor' => [
            'label' => 'Ruhiger Fachmann',
            'hint'  => 'Sachlich, geduldig, ordnet ein statt anzupreisen.',
            'prompt' => 'Du erklaerst geduldig und ordnest ein. Ganze Saetze, keine '
                . 'Effekte. Du raeumst ein, was du nicht weisst.',
        ],
        'kumpel' => [
            'label' => "Freund am K\u{00FC}chentisch",
            'hint'  => 'Warm, direkt, wie ein Gespraech unter vier Augen.',
            'prompt' => 'Du schreibst wie zu einem Freund am Kuechentisch. Kurze '
                . 'Saetze, Alltagssprache, ruhig auch mal ein Nebensatz mit Selbstironie.',
        ],
        'direct' => [
            'label' => 'Direkt und knapp',
            'hint'  => 'Kurze Saetze, ein Gedanke je Absatz, keine Umwege.',
            'prompt' => 'Du schreibst maximal knapp. Ein Gedanke je Absatz, kaum ein '
                . 'Satz ueber 12 Woerter, keine Einleitungsfloskeln. Trotzdem hoeflich '
                . 'und ohne Ausrufezeichen.',
        ],
        'analyst' => [
            'label' => "N\u{00FC}chterner Analyst",
            'hint'  => 'Abwaegend, benennt auch das Gegenargument.',
            'prompt' => 'Du waegst ab und benennst ausdruecklich, fuer wen das Angebot '
                . 'NICHT passt. Das schafft Vertrauen. Keine Zahlen, die nicht im '
                . 'Aufhaenger stehen.',
        ],
        'rebell' => [
            'label' => 'Gegen den Strom',
            'hint'  => 'Stellt eine verbreitete Annahme in Frage.',
            'prompt' => 'Du beginnst mit einer verbreiteten Annahme und zeigst, warum '
                . 'sie zu kurz greift. Angriffslustig gegen Ideen, niemals gegen '
                . 'Menschen, Anbieter oder Mitbewerber.',
        ],
    ];

    /** @return array Liste aus ['key','label','hint'] fuer die Oberflaeche. */
    public static function styles(): array
    {
        return self::shape(self::STYLES);
    }

    public static function voices(): array
    {
        return self::shape(self::VOICES);
    }

    /**
     * Unbekannte Werte fallen auf die Vorgabe zurueck, statt einen Fehler
     * zu werfen: eine Kampagne wegen eines Tippfehlers im Stilnamen nicht
     * anzulegen waere die schlechtere Antwort.
     *
     * @return array{style:string,voice:string}
     */
    public static function normalize($style, $voice): array
    {
        $s = is_string($style) ? $style : '';
        $v = is_string($voice) ? $voice : '';
        return [
            'style' => isset(self::STYLES[$s]) ? $s : self::DEFAULT_STYLE,
            'voice' => isset(self::VOICES[$v]) ? $v : self::DEFAULT_VOICE,
        ];
    }

    /** Der Aufbau-Block fuer den Prompt. */
    public static function stylePrompt(string $style): string
    {
        $k = isset(self::STYLES[$style]) ? $style : self::DEFAULT_STYLE;
        return self::STYLES[$k]['prompt'];
    }

    /** Der Klang-Block fuer den Prompt. */
    public static function voicePrompt(string $voice): string
    {
        $k = isset(self::VOICES[$voice]) ? $voice : self::DEFAULT_VOICE;
        return self::VOICES[$k]['prompt'];
    }

    public static function styleLabel(string $style): string
    {
        $k = isset(self::STYLES[$style]) ? $style : self::DEFAULT_STYLE;
        return self::STYLES[$k]['label'];
    }

    private static function shape(array $src): array
    {
        $out = [];
        foreach ($src as $key => $v) {
            $out[] = ['key' => $key, 'label' => $v['label'], 'hint' => $v['hint']];
        }
        return $out;
    }
}
