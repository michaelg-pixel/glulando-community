<?php
/**
 * glulando.de — WlcTemplates v1.2 (24.08.2026)
 *
 * v1.2: Das grosse "WERBUNG"-Badge direkt unter dem Logo ist raus. Es stand als
 *       erstes Element ueber der Headline und hat die Mail optisch wie eine
 *       Anzeige wirken lassen. Die Kennzeichnung nach UWG §5a Abs. 4 bleibt
 *       erhalten, jetzt aber dezent als Zeile am Ende des Mailtextes — gleiche
 *       Loesung wie in den WSF-Mails ("Werbung in eigener Sache").
 *       Top-Padding des Inhaltsblocks von 14px auf 24px, damit die Headline
 *       ohne das Badge nicht am Header klebt.
 *
 * v1.1: 7 statt 5 Mails. Zwei davon sind BEDINGT (`only_if`):
 *         no_open  — nur an Empfaenger ohne registrierte Oeffnung
 *         no_click — nur an Empfaenger, die den Link nie angeklickt haben
 *       Trifft die Bedingung nicht zu, wird der Schritt still uebersprungen
 *       (Status 'skipped' im Log, kein Versand). So bekommt niemand die
 *       Nachfass-Mail, der die erste laengst gelesen hat.
 *
 * OFFSETS SIND RELATIV ZUM IMPORT, nicht zu einem Termin. Das Webinar laeuft
 * evergreen mit JIT-Slots — es gibt keinen fixen Termin, auf den man
 * herunterzaehlen koennte. Jeder Empfaenger hat damit seine eigene Zeitachse.
 *
 * Die Offsets sind KUMULATIV ab Import gedacht. Der Runner rechnet die
 * Differenz zum vorherigen Schritt, damit ein verspaeteter Versand die
 * Folgemails nicht staucht.
 *
 * Platzhalter, die WlcRunnerService ersetzt:
 *   {{name}}     Vorname (Fallback "Du")
 *   {{titel}}    Titel des Webinars
 *   {{cta_url}}  Klick-Weiterleitung /wlc/go?t=... -> Anmeldeseite
 *
 * WERBEKENNZEICHNUNG steht bewusst IM Body (UWG §5a). Impressum,
 * Datenschutz und der 1-Klick-Abmeldelink kommen automatisch aus
 * MailService::ensureLegalFooter() — hier NICHT wiederholen.
 *
 * ACHTUNG: defaults() liefert nur die VORLAGE. Laufende Kampagnen haben ihre
 * eigene Kopie in wlc_campaigns.steps (JSON) — Aenderungen hier wirken nur auf
 * neu angelegte Kampagnen. Bestehende Kampagnen per UPDATE nachziehen.
 */

namespace Glulando\Services;

class WlcTemplates
{
    /** Erlaubte Bedingungen je Schritt. */
    public const CONDITIONS = ['always', 'no_open', 'no_click'];

    /** @return array<int,array{offset_hours:int,only_if:string,subject:string,html:string}> */
    public static function defaults(): array
    {
        $s = [];

        $s[] = [0, 'always', 'Dein Platz im Workshop: {{titel}}',
            self::wrap('Dein Platz ist frei', [
                'Hallo {{name}},',
                'ich habe einen kostenlosen Online-Workshop aufgezeichnet: <strong>{{titel}}</strong>.',
                'Das Besondere: Du musst auf keinen Termin warten. Der n&auml;chste Start ist in wenigen '
                . 'Minuten — du suchst dir einfach die Uhrzeit aus, die dir passt.',
                'Rund 60 Minuten, kein Vorwissen n&ouml;tig, keine Kosten.',
            ], 'Termin aussuchen')];

        // Nachfass an alle, bei denen keine Oeffnung registriert wurde.
        // Anderer Betreff, gleiches Angebot — der haeufigste Grund fuer eine
        // ungelesene Mail ist ein Betreff, der im Posteingang untergeht.
        $s[] = [72, 'no_open', 'Kurz nachgehakt, {{name}}',
            self::wrap('Ist meine Mail untergegangen?', [
                'Hallo {{name}},',
                'ich hatte dir vor ein paar Tagen einen kostenlosen Workshop geschickt — vermutlich ist die '
                . 'Mail im Posteingang untergegangen.',
                'Deshalb noch einmal in Kurzform: <strong>{{titel}}</strong>, rund 60 Minuten, '
                . 'kostenlos, Start wann immer es dir passt.',
            ], 'Termin aussuchen')];

        $s[] = [96, 'always', '{{name}}, das ist der Punkt, an dem die meisten haengen bleiben',
            self::wrap('Woran es meistens scheitert', [
                'Hallo {{name}},',
                'die meisten scheitern nicht an fehlendem Wissen. Sie scheitern daran, dass sie zehn Sachen '
                . 'gleichzeitig anfangen und keine davon zu Ende bringen.',
                'Im Workshop zeige ich dir die Reihenfolge: was zuerst kommt, was danach — und was du '
                . 'getrost weglassen kannst.',
            ], 'Jetzt teilnehmen')];

        $s[] = [168, 'always', 'So sieht das in der Praxis aus',
            self::wrap('Vom Plan zum Ergebnis', [
                'Hallo {{name}},',
                'Theorie gibt es genug. Im Workshop gehe ich deshalb einen konkreten Aufbau Schritt f&uuml;r '
                . 'Schritt durch — mit den Zahlen, die dahinter stehen.',
                'Du siehst, was realistisch ist und was nicht. Auch das geh&ouml;rt dazu.',
            ], 'Platz sichern')];

        // Wer bis hier nie geklickt hat, braucht keinen weiteren Anlauf mit
        // demselben Ton, sondern die direkte Frage.
        $s[] = [240, 'no_click', 'Passt das Thema gerade nicht?',
            self::wrap('Ehrliche Frage', [
                'Hallo {{name}},',
                'ich habe dir jetzt mehrfach zum Workshop geschrieben und du hast nie draufgeklickt. '
                . 'Das ist v&ouml;llig in Ordnung — vielleicht passt das Thema gerade einfach nicht.',
                'Falls doch Interesse besteht, hier der direkte Weg. Wenn nicht, ignoriere die Mail '
                . 'einfach; unten findest du auch den Abmeldelink.',
            ], 'Doch reinschauen')];

        $s[] = [288, 'always', 'Das bekommst du im Anschluss dazu',
            self::wrap('Nur f&uuml;r Teilnehmer', [
                'Hallo {{name}},',
                'wer am Workshop teilnimmt, bekommt im Anschluss das komplette Material zum Nachlesen — '
                . 'plus Zugang zur Community, in der du deine Fragen loswirst.',
                'Beides gibt es nicht separat, sondern nur &uuml;ber die Teilnahme.',
            ], 'Zugang holen')];

        $s[] = [360, 'always', 'Letzte Mail zu diesem Workshop',
            self::wrap('Letzte Erinnerung', [
                'Hallo {{name}},',
                'das ist meine letzte Mail zu diesem Thema — danach lasse ich dich damit in Ruhe.',
                'Falls du noch reinschauen willst: der Workshop l&auml;uft weiterhin, der n&auml;chste Start '
                . 'ist in wenigen Minuten. 60 Minuten, kostenlos.',
                'Wenn es nichts f&uuml;r dich ist, ist das v&ouml;llig in Ordnung.',
            ], 'Doch noch teilnehmen')];

        $out = [];
        foreach ($s as $row) {
            $out[] = [
                'offset_hours' => $row[0],
                'only_if'      => $row[1],
                'subject'      => $row[2],
                'html'         => $row[3],
            ];
        }
        return $out;
    }

    /**
     * Mail-Grundgeruest. Bewusst schlank und tabellenbasiert (Outlook).
     * Die Werbekennzeichnung steht als dezente Zeile unter dem CTA — sichtbar,
     * aber nicht als erstes Element ueber der Headline.
     *
     * @param array<int,string> $paragraphs
     */
    private static function wrap(string $headline, array $paragraphs, string $ctaText): string
    {
        $body = '';
        foreach ($paragraphs as $p) {
            $body .= "<p style='margin:0 0 16px;font-size:15px;line-height:1.6;color:#475569;'>{$p}</p>";
        }

        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head>"
            . "<body style='margin:0;padding:0;background-color:#f4f4f5;"
            . "font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>"
            . "<table role='presentation' width='100%' cellspacing='0' cellpadding='0' "
            . "style='background-color:#f4f4f5;padding:32px 16px;'><tr><td align='center'>"
            . "<table role='presentation' width='560' cellspacing='0' cellpadding='0' "
            . "style='background-color:#fff;border-radius:8px;overflow:hidden;'>"
            . "<tr><td style='background-color:#0f0f0f;padding:20px 24px;'>"
            . "<span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span></td></tr>"
            . "<tr><td style='padding:24px 24px 32px;'>"
            . "<h1 style='margin:0 0 16px;font-size:22px;color:#1e293b;'>{$headline}</h1>"
            . $body
            . "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px auto;'>"
            . "<tr><td style='background-color:#4f46e5;border-radius:8px;padding:14px 28px;'>"
            . "<a href='{{cta_url}}' style='color:#fff;text-decoration:none;font-weight:600;"
            . "font-size:16px;'>{$ctaText}</a></td></tr></table>"
            . "<p style='margin:26px 0 0;padding-top:14px;border-top:1px solid #e2e8f0;"
            . "font-size:12px;line-height:1.6;color:#94a3b8;'>Werbung in eigener Sache.</p>"
            . "</td></tr></table></td></tr></table></body></html>";
    }
}
