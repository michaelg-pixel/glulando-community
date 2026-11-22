<?php
/**
 * ArFunnelAiPrompt v1.0 (22.11.2026)
 *
 * Texte fuer die KI im KI-Funnel. Ausgelagert aus ArFunnelAiService, weil
 * die Strecke jetzt in ZWEI Aufrufen entsteht:
 *
 *   Teil A: Art der Seite, Name, Tag und die Hauptstrecke seq1.
 *   Teil B: die Strecken nach der Bedingung (seq2, seq3) und die Dankes-Mail.
 *
 * WARUM ZWEI AUFRUFE: in einem Zug waren das bis zu 12 Mails mit je bis zu
 * 300 Woertern. Die Antwort brauchte oft laenger als das Zeitlimit oder
 * brach am Token-Limit ab — dann war das JSON unvollstaendig und der
 * Nutzer sah nur "502". Zwei halb so lange Antworten sind schneller fertig
 * und brechen nicht mitten im JSON ab.
 */

namespace Glulando\Services;

class ArFunnelAiPrompt
{
    private const INTRO = "Du bist E-Mail-Texter fuer den deutschen Markt (DACH). "
        . "Du bekommst den Text einer Angebotsseite und schreibst daraus E-Mails "
        . "in DEUTSCH, Du-Form, warm und konkret.\n\n";

    private const RULES = "IMMER:\n"
        . "- body_html: einfaches HTML, nur <p>, <strong>, <ul>, <li>, <br>. "
        . "120 bis 220 Woerter je Mail. {name} wird durch den Vornamen ersetzt.\n"
        . "- Setze in jede Mail genau EINMAL den Platzhalter {{LINK}} an der Stelle, "
        . "an der der Link zum Angebot stehen soll (nicht in der Dankes-Mail). "
        . "ERFINDE NIEMALS URLs, Preise, Zahlen, Studien oder Testimonials, die "
        . "nicht im Seitentext oder in den bekannten Angaben stehen.\n"
        . "- Keine Heils-, Gesundheits- oder Einkommensversprechen (UWG). "
        . "Keine Wortkombinationen wie 'garantiert reich' oder 'sicheres Einkommen'. "
        . "Auch wenn im Seitentext konkrete Verdienstzahlen stehen: NICHT "
        . "uebernehmen und nicht umschreiben.\n"
        . "- delay_amount/delay_unit ist der Abstand zur VORHERIGEN Mail. "
        . "Erste Mail je Strecke: 0. Danach 1 bis 2 Tage.\n\n"
        . "Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown.";

    private const STEP = '{"subject":"","body_html":"","delay_amount":0,"delay_unit":"days"}';

    /** Teil A: Seitenart bestimmen und die Hauptstrecke schreiben. */
    public static function partA(): string
    {
        return self::INTRO
            . "SCHRITT 1 — Art der Seite bestimmen:\n"
            . "- sale: die Seite verkauft etwas (Preis, Kaufen-Knopf, Bestellung).\n"
            . "- lead: die Seite verschenkt etwas gegen die E-Mail-Adresse "
            . "(Freebie, PDF, Checkliste, Webinar-Anmeldung, Warteliste).\n"
            . "Im Zweifel sale.\n\n"
            . "SCHRITT 2 — die Hauptstrecke seq1 schreiben:\n"
            . "- BEI sale: 5 Mails: 1) Einstieg und Nutzen 2) Problem und Loesung "
            . "3) Beweis/Beispiel 4) Einwaende entkraeften 5) klare Kaufaufforderung.\n"
            . "- BEI lead: 4 Mails: 1) das Versprochene ausliefern, Link zuerst, kurz halten "
            . "2) erster schneller Nutzen daraus 3) haeufigster Fehler oder Missverstaendnis "
            . "4) weicher Hinweis auf den naechsten Schritt. KEINE Kaufaufforderung, "
            . "kein Preis, keine Dringlichkeit.\n\n"
            . self::RULES . "\n"
            . '{"name":"Kampagnenname","type":"sale","tag":"kurz-slug-des-produkts",'
            . '"seq1":[' . self::STEP . ']}';
    }

    /** Teil B: was nach der Bedingung kommt. $type stammt aus Teil A. */
    public static function partB(string $type): string
    {
        if ($type === 'lead') {
            $what = "Die Seite ist eine Freebie-/Anmeldeseite (lead). Nach der Hauptstrecke "
                . "verzweigt der Ablauf danach, ob der Empfaenger den Link geklickt hat.\n"
                . "- seq3 = 3 Mails fuer alle, die GEKLICKT haben. Sie haben sich das Angebot "
                . "bereits angesehen: 1) an das Gesehene anknuepfen und den groessten Nutzen "
                . "vertiefen 2) ein konkretes Beispiel oder der haeufigste Einwand "
                . "3) klare, freundliche Handlungsaufforderung.\n"
                . "- seq2 = 3 Mails fuer alle, die NICHT geklickt haben: 1) freundlich erinnern "
                . "und den Nutzen neu formulieren 2) ein anderer Blickwinkel auf dasselbe "
                . "Problem 3) letzte Erinnerung, ohne Druck.\n"
                . "- thanks: subject und body_html leer lassen.\n\n";
        } else {
            $what = "Die Seite verkauft etwas (sale). Nach der Hauptstrecke verzweigt der "
                . "Ablauf danach, ob gekauft wurde.\n"
                . "- seq2 = 3 Mails fuer alle, die NICHT gekauft haben: letzte Einwaende, "
                . "Zusammenfassung, letzte Erinnerung.\n"
                . "- seq3 = leeres Array.\n"
                . "- thanks = 1 kurze Dankes-Mail nach dem Kauf (ohne {{LINK}}).\n\n";
        }
        return self::INTRO . $what
            . "Die Hauptstrecke ist schon geschrieben, ihre Betreffzeilen stehen unten. "
            . "Wiederhole sie nicht, knuepfe an sie an.\n\n"
            . self::RULES . "\n"
            . '{"seq2":[' . self::STEP . '],"seq3":[' . self::STEP . '],'
            . '"thanks":{"subject":"","body_html":""}}';
    }

    /** Nutzernachricht: Seite, gesicherte Angaben, Vorgabe des Nutzers. */
    public static function user(string $url, string $page, string $extra, array $prod): string
    {
        $user = "Seite: " . $url . "\n\nSeitentext:\n" . $page;

        // Gesicherte Angaben aus dem Haendlersystem. Nur was hier steht, darf
        // als Zahl genannt werden — alles andere waere geraten.
        $facts = [];
        if (($prod['name'] ?? '') !== '')  $facts[] = 'Produktname: ' . $prod['name'];
        if (($prod['price'] ?? 0) > 0)     $facts[] = 'Preis: ' . number_format((float)$prod['price'], 2, ',', '.') . ' EUR';
        if ($facts) {
            $user .= "\n\nBekannte Angaben (gesichert, duerfen genannt werden):\n" . implode("\n", $facts);
        }
        if ($extra !== '') {
            $user .= "\n\nZusaetzliche Vorgabe des Nutzers:\n" . mb_substr($extra, 0, 600);
        }
        return $user;
    }

    /** Betreffzeilen der Hauptstrecke als Anschluss fuer Teil B. */
    public static function seq1Subjects(array $seq1): string
    {
        $lines = [];
        foreach ($seq1 as $i => $s) {
            if (is_array($s) && trim((string)($s['subject'] ?? '')) !== '') {
                $lines[] = ($i + 1) . ') ' . mb_substr(trim((string)$s['subject']), 0, 200);
            }
        }
        return "\n\nHauptstrecke seq1 (Betreffzeilen):\n" . implode("\n", $lines);
    }

    /**
     * Technische Fehlermeldung in einen Satz fuer den Nutzer uebersetzen.
     * Schluessel-Fragmente aus Provider-Meldungen werden entfernt.
     */
    public static function explain(string $raw): string
    {
        if (stripos($raw, 'Kein KI-API-Key') !== false) {
            return 'Es ist kein KI-Schluessel hinterlegt. Bitte in den KI-Einstellungen einen '
                . 'Schluessel eintragen (z. B. OpenAI oder Claude).';
        }
        if (preg_match('/timed out|timeout|Zeitlimit/i', $raw)) {
            return 'Die KI hat zu lange gebraucht und wurde abgebrochen. Bitte noch einmal '
                . 'versuchen — oft klappt es beim zweiten Mal.';
        }
        if (preg_match('/api key|apikey|unauthori[sz]ed|invalid.*key|401|403/i', $raw)) {
            return 'Der KI-Schluessel wurde abgelehnt. Bitte in den KI-Einstellungen pruefen.';
        }
        if (preg_match('/quota|rate limit|insufficient|billing|429|credit/i', $raw)) {
            return 'Beim KI-Anbieter ist das Kontingent erschoepft oder das Limit erreicht. '
                . 'Bitte Guthaben beim Anbieter pruefen oder spaeter erneut versuchen.';
        }
        $clean = preg_replace('/(sk|key|AIza)[-_A-Za-z0-9*]{6,}/', '***', $raw);
        return 'Die KI ist gerade nicht erreichbar (' . mb_substr(trim((string)$clean), 0, 160) . ').';
    }
}
