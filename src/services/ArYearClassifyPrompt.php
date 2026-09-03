<?php
/**
 * ArYearClassifyPrompt v1.0 (03.09.2026)
 *
 * Die Anweisung, mit der Angebotsseiten einer Dauer-Kampagne eingeordnet
 * werden.
 *
 * WARUM AUSGELAGERT: der Text ist die eigentliche Arbeit an der Qualitaet
 * der Bibliothek und wird sich oefter aendern als der Ablauf drumherum.
 * In ArYearImportService stand er mitten in der Ablaufsteuerung und liess
 * die Datei ueber die Groessengrenze wachsen.
 *
 * WARUM DIE SCHLAGWORTE GROB SEIN MUESSEN: sie sind das Bindeglied zum
 * Klickverhalten. Bekommt jedes Angebot eigene, feine Begriffe, findet die
 * Wertung nie zwei Angebote zum selben Interesse — und die Personalisierung
 * faellt still auf Zufall zurueck.
 */

namespace Glulando\Services;

class ArYearClassifyPrompt
{
    public static function system(): string
    {
        return "Du ordnest Affiliate-Angebote fuer eine deutschsprachige "
            . "E-Mail-Kampagne ein (DACH). Zu jedem Angebot bekommst du einen "
            . "Auszug der Angebotsseite.\n\n"
            . "JE ANGEBOT:\n"
            . "- title: kurzer, sprechender Name (max. 12 Woerter).\n"
            . "- topics: 2 bis 4 GROBE Schlagworte in Kleinbuchstaben, ein Wort je "
            . "Eintrag, ohne Umlaute-Sonderzeichen. Verwende fuer verwandte Angebote "
            . "DIESELBEN Schlagworte — sie messen spaeter das Interesse des Lesers. "
            . "Beispiele: altersvorsorge, etf, kredit, versicherung, immobilien, "
            . "steuern, krypto, abnehmen, fitness, ernaehrung, software, weiterbildung.\n"
            . "- months: Kalendermonate 1..12, in denen der Bedarf von selbst da ist. "
            . "Leer lassen, wenn das Angebot ganzjaehrig traegt — das ist haeufig "
            . "richtig und besser als eine erfundene Saison.\n"
            . "  Anhaltspunkte: Januar Vorsaetze und Finanzordnung, Maerz Steuern, "
            . "Mai Sommervorbereitung, September zweiter Neuanfang und Weiterbildung, "
            . "November Black Friday, Dezember Geschenke und Jahresende.\n"
            . "- strength: 1 bis 10, erwarteter Ertrag (Provision mal Kaufbereitschaft).\n"
            . "- hook: der staerkste Aufhaenger in EINEM Satz, aus dem Seitentext.\n\n"
            . "Ist der Auszug so duenn, dass du das Thema nicht erkennst, gib trotzdem "
            . "einen Eintrag zurueck: title aus dem Seitentitel, topics leer. Ein "
            . "geratenes Thema waere schlimmer als gar keines — es verzerrt die "
            . "Interessenmessung aller anderen Angebote mit.\n\n"
            . "ZUSAETZLICH EINMAL persona: die Absenderfigur, die das ganze Jahr "
            . "schreibt. rolle wer, ton wie, story zwei bis drei Saetze Hintergrund.\n\n"
            . "VERBOTEN: erfundene Zahlen, Preise, Renditen, Erfolge oder Testimonials. "
            . "Keine Heils-, Gesundheits- oder Einkommensversprechen (UWG).\n\n"
            . "Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown:\n"
            . '{"persona":{"rolle":"","ton":"","story":""},'
            . '"offers":[{"i":0,"title":"","topics":[""],"months":[],"strength":5,"hook":""}]}'
            . "\nDas Feld i ist die Nummer aus der Liste. Gib zu JEDEM Angebot einen Eintrag.";
    }
}
