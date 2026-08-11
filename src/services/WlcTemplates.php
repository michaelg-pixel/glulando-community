<?php
/**
 * glulando.de — WlcTemplates v1.0 (11.08.2026)
 *
 * Standardtexte der 5-Mail-Sequenz fuer kalte Listen (Workshop-Lead-Kampagne).
 *
 * OFFSETS SIND RELATIV ZUM IMPORT, nicht zu einem Termin. Das Webinar laeuft
 * evergreen mit JIT-Slots — es gibt keinen fixen Termin, auf den man
 * herunterzaehlen koennte. Jeder Empfaenger hat damit seine eigene Zeitachse,
 * wie beim Workshop-Funnel (wsf_*).
 *
 * Die Offsets sind KUMULATIV ab Import gedacht (0/48/96/144/216 h). Der Runner
 * rechnet die Differenz zum vorherigen Schritt, damit ein verspaeteter Versand
 * die Folgemails nicht staucht.
 *
 * Platzhalter, die WlcRunnerService ersetzt:
 *   {{name}}     Vorname (Fallback "Du")
 *   {{titel}}    Titel des Webinars
 *   {{cta_url}}  Klick-Weiterleitung /wlc/go?t=... -> Anmeldeseite
 *
 * WERBEKENNZEICHNUNG steht bewusst IM Body (UWG §5a). Impressum,
 * Datenschutz und der 1-Klick-Abmeldelink kommen automatisch aus
 * MailService::ensureLegalFooter() — hier NICHT wiederholen, sonst steht
 * beides doppelt in der Mail.
 */

namespace Glulando\Services;

class WlcTemplates
{
    /** Stunden ab Import. Reihenfolge = Reihenfolge der Mails. */
    public const OFFSETS = [0, 48, 96, 144, 216];

    /** @return array<int,array{offset_hours:int,subject:string,html:string}> */
    public static function defaults(): array
    {
        $steps = [];

        $steps[] = [
            'subject' => 'Dein Platz im Workshop: {{titel}}',
            'html'    => self::wrap('Dein Platz ist frei', [
                'Hallo {{name}},',
                'ich habe einen kostenlosen Online-Workshop aufgezeichnet: <strong>{{titel}}</strong>.',
                'Das Besondere: Du musst auf keinen Termin warten. Der n&auml;chste Start ist in wenigen Minuten — '
                . 'du suchst dir einfach die Uhrzeit aus, die dir passt.',
                'Rund 60 Minuten, kein Vorwissen n&ouml;tig, keine Kosten.',
            ], 'Termin aussuchen'),
        ];

        $steps[] = [
            'subject' => '{{name}}, das ist der Punkt, an dem die meisten haengen bleiben',
            'html'    => self::wrap('Woran es meistens scheitert', [
                'Hallo {{name}},',
                'die meisten scheitern nicht an fehlendem Wissen. Sie scheitern daran, dass sie zehn Sachen '
                . 'gleichzeitig anfangen und keine davon zu Ende bringen.',
                'Im Workshop zeige ich dir die Reihenfolge: was zuerst kommt, was danach — und was du '
                . 'getrost weglassen kannst.',
                'Der n&auml;chste Start ist gleich. Du brauchst nur eine Uhrzeit auszuw&auml;hlen.',
            ], 'Jetzt teilnehmen'),
        ];

        $steps[] = [
            'subject' => 'So sieht das in der Praxis aus',
            'html'    => self::wrap('Vom Plan zum Ergebnis', [
                'Hallo {{name}},',
                'Theorie gibt es genug. Im Workshop gehe ich deshalb einen konkreten Aufbau Schritt f&uuml;r '
                . 'Schritt durch — mit den Zahlen, die dahinter stehen.',
                'Du siehst, was realistisch ist und was nicht. Auch das geh&ouml;rt dazu.',
                'Dauer: rund 60 Minuten. Start: wann immer es dir passt.',
            ], 'Platz sichern'),
        ];

        $steps[] = [
            'subject' => 'Das bekommst du im Anschluss dazu',
            'html'    => self::wrap('Nur f&uuml;r Teilnehmer', [
                'Hallo {{name}},',
                'wer am Workshop teilnimmt, bekommt im Anschluss das komplette Material zum Nachlesen — '
                . 'plus Zugang zur Community, in der du deine Fragen loswirst.',
                'Beides gibt es nicht separat, sondern nur &uuml;ber die Teilnahme.',
                'Der n&auml;chste Start ist in wenigen Minuten.',
            ], 'Zugang holen'),
        ];

        $steps[] = [
            'subject' => 'Letzte Mail zu diesem Workshop',
            'html'    => self::wrap('Letzte Erinnerung', [
                'Hallo {{name}},',
                'das ist meine letzte Mail zu diesem Thema — danach lasse ich dich damit in Ruhe.',
                'Falls du noch reinschauen willst: der Workshop l&auml;uft weiterhin, der n&auml;chste Start '
                . 'ist in wenigen Minuten. 60 Minuten, kostenlos.',
                'Wenn es nichts f&uuml;r dich ist, ist das v&ouml;llig in Ordnung. Dann h&ouml;rst du von mir '
                . 'nichts mehr dazu.',
            ], 'Doch noch teilnehmen'),
        ];

        foreach ($steps as $i => $s) {
            $steps[$i]['offset_hours'] = self::OFFSETS[$i] ?? ($i * 48);
        }
        return $steps;
    }

    /**
     * Mail-Grundgeruest. Bewusst schlank und tabellenbasiert (Outlook), mit
     * der Werbekennzeichnung ganz oben — sie muss vor dem Inhalt stehen, nicht
     * im Kleingedruckten.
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
            . "<tr><td style='padding:10px 24px 0;'>"
            . "<span style='font-size:11px;color:#94a3b8;letter-spacing:.5px;'>WERBUNG</span></td></tr>"
            . "<tr><td style='padding:14px 24px 32px;'>"
            . "<h1 style='margin:0 0 16px;font-size:22px;color:#1e293b;'>{$headline}</h1>"
            . $body
            . "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px auto;'>"
            . "<tr><td style='background-color:#4f46e5;border-radius:8px;padding:14px 28px;'>"
            . "<a href='{{cta_url}}' style='color:#fff;text-decoration:none;font-weight:600;"
            . "font-size:16px;'>{$ctaText}</a></td></tr></table>"
            . "</td></tr></table></td></tr></table></body></html>";
    }
}
