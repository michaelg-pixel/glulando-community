<?php
/**
 * glulando.de — German Umlaut Fixer v1.0
 *
 * Ersetzt gaengige deutsche ae/oe/ue/ss-Schreibweisen durch echte Umlaute (ä/ö/ü/ß).
 * Wird zentral von PushService genutzt, damit alle Push-Services ohne Einzel-Patches
 * korrekte Umlaute ausliefern.
 *
 * Design:
 *   - Whitelist-basiert (Regex mit Wort-Grenzen \b) — keine Fehlersetzungen
 *     bei englischen Strings wie "Queue", "true", "message".
 *   - Case-sensitive fuer Wortanfang (Oeffnen -> Öffnen, oeffnen -> öffnen).
 *   - Unicode-Escapes (\u{...}) in Double-Quoted Strings — robust gegen
 *     MCP-Bridge-Konvertierung von echten Umlauten zu JSON-Escapes.
 *
 * Erweiterbar: neue Paare einfach zu self::MAP hinzufuegen.
 */

namespace Glulando\Services;

class GermanUmlautFixer
{
    /**
     * Mapping: ASCII-Schreibweise -> echter Umlaut.
     * Format: 'WortFormen' => 'Replacement'
     * Fuer alle Mappings wird automatisch eine case-variante (ucfirst) generiert.
     */
    private const MAP = [
        // oe/Oe -> ö/Ö
        'oeffnen'     => "\u{00f6}ffnen",
        'oeffne'      => "\u{00f6}ffne",
        'oeffnet'     => "\u{00f6}ffnet",
        'oeffnest'    => "\u{00f6}ffnest",
        'koennen'     => "k\u{00f6}nnen",
        'koennt'      => "k\u{00f6}nnt",
        'koennte'     => "k\u{00f6}nnte",
        'moechte'     => "m\u{00f6}chte",
        'moechtest'   => "m\u{00f6}chtest",
        'groesser'    => "gr\u{00f6}sser",
        'groesste'    => "gr\u{00f6}sste",
        'noetig'      => "n\u{00f6}tig",
        'loesen'      => "l\u{00f6}sen",
        'loest'       => "l\u{00f6}st",
        'aufhoeren'   => "aufh\u{00f6}ren",
        'hoeren'      => "h\u{00f6}ren",
        'hoer'        => "h\u{00f6}r",
        'schoen'      => "sch\u{00f6}n",

        // ue/Ue -> ü/Ü
        'ueber'       => "\u{00fc}ber",
        'uebrig'      => "\u{00fc}brig",
        'uebung'      => "\u{00fc}bung",
        'fuer'        => "f\u{00fc}r",
        'zurueck'     => "zur\u{00fc}ck",
        'muessen'     => "m\u{00fc}ssen",
        'muesst'      => "m\u{00fc}sst",
        'musst'       => 'musst',           // placeholder, kein fix noetig
        'duerfen'     => "d\u{00fc}rfen",
        'gluecklich'  => "gl\u{00fc}cklich",
        'glueckwunsch'=> "gl\u{00fc}ckwunsch",
        'gluetig'     => "g\u{00fc}tig",
        'genuegt'     => "gen\u{00fc}gt",
        'genuegend'   => "gen\u{00fc}gend",
        'gueltig'     => "g\u{00fc}ltig",
        'tueren'      => "t\u{00fc}ren",
        'tuer'        => "t\u{00fc}r",
        'natuerlich'  => "nat\u{00fc}rlich",
        'gruesse'     => "gr\u{00fc}sse",
        'gruss'       => "gru\u{00df}",
        'fruehstueck' => "fr\u{00fc}hst\u{00fc}ck",
        'frueher'     => "fr\u{00fc}her",
        'mueheld'     => "m\u{00fc}held",
        'muehelos'    => "m\u{00fc}helos",
        'fuehlen'     => "f\u{00fc}hlen",
        'fuehl'       => "f\u{00fc}hl",
        'fuehlst'     => "f\u{00fc}hlst",
        'verfuegbar'  => "verf\u{00fc}gbar",
        'einfuehrung' => "einf\u{00fc}hrung",
        'ausfuehren'  => "ausf\u{00fc}hren",
        'fuehrung'    => "f\u{00fc}hrung",
        'ausfuehrlich'=> "ausf\u{00fc}hrlich",

        // ae/Ae -> ä/Ä
        'spaeter'     => "sp\u{00e4}ter",
        'spaet'       => "sp\u{00e4}t",
        'naechst'     => "n\u{00e4}chst",
        'naechste'    => "n\u{00e4}chste",
        'naechster'   => "n\u{00e4}chster",
        'naechsten'   => "n\u{00e4}chsten",
        'taeglich'    => "t\u{00e4}glich",
        'waehrend'    => "w\u{00e4}hrend",
        'waehlen'     => "w\u{00e4}hlen",
        'waehle'      => "w\u{00e4}hle",
        'aendern'     => "\u{00e4}ndern",
        'aendert'     => "\u{00e4}ndert",
        'aenderung'   => "\u{00e4}nderung",
        'haeufig'     => "h\u{00e4}ufig",
        'erklaeren'   => "erkl\u{00e4}ren",
        'erklaert'    => "erkl\u{00e4}rt",
        'erklaerung'  => "erkl\u{00e4}rung",
        'ergaenzen'   => "erg\u{00e4}nzen",
        'ergaenzt'    => "erg\u{00e4}nzt",
        'laeuft'      => "l\u{00e4}uft",
        'staerk'      => "st\u{00e4}rk",
        'staerker'    => "st\u{00e4}rker",
        'aengstlich'  => "\u{00e4}ngstlich",
        'verkaeufer'  => "verk\u{00e4}ufer",
        'verkauef'    => "verk\u{00e4}uf",
        'hoert'       => "h\u{00f6}rt",
        'regelmaessig'=> "regelm\u{00e4}\u{00df}ig",

        // ss -> ß (nur ganze, eindeutige Woerter)
        'strasse'     => "stra\u{00df}e",
        'strassen'    => "stra\u{00df}en",
        'grosse'      => "gro\u{00df}e",
        'grossen'     => "gro\u{00df}en",
        'grosser'     => "gro\u{00df}er",
        'heisst'      => "hei\u{00df}t",
        'weiss'       => "wei\u{00df}",
        'weisst'      => "wei\u{00df}t",
        'fuss'        => "fu\u{00df}",
        'schliesslich'=> "schlie\u{00df}lich",
        'beschliessen'=> "beschlie\u{00df}en",
        'schliesst'   => "schlie\u{00df}t",
        'schliesse'   => "schlie\u{00df}e",
        'ausschliesslich'=> "ausschlie\u{00df}lich",
    ];

    /**
     * Ersetzt alle bekannten Wortformen im Text durch die Umlaut-Variante.
     * Behandelt Gross-/Kleinschreibung am Wortanfang automatisch.
     */
    public static function fix(string $text): string
    {
        if ($text === '' || (strpos($text, 'e') === false && strpos($text, 's') === false)) {
            return $text;
        }

        foreach (self::MAP as $ascii => $umlaut) {
            if ($ascii === $umlaut) continue; // Placeholder wie 'musst' -> 'musst'

            // Kleinschreibung
            $text = preg_replace(
                '/\b' . preg_quote($ascii, '/') . '\b/u',
                $umlaut,
                $text
            );
            // Grossschreibung am Wortanfang (z.B. "Oeffnen" -> "Öffnen")
            $text = preg_replace(
                '/\b' . preg_quote(ucfirst($ascii), '/') . '\b/u',
                mb_convert_case($umlaut, MB_CASE_TITLE, 'UTF-8'),
                $text
            );
        }

        return $text;
    }

    /**
     * Wendet fix() rekursiv auf alle String-Werte in einem Array an.
     * Nuetzlich fuer komplexe Payloads mit Title, Body, Actions etc.
     */
    public static function fixArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = self::fix($value);
            } elseif (is_array($value)) {
                $data[$key] = self::fixArray($value);
            }
        }
        return $data;
    }
}
