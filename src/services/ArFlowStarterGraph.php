<?php
/**
 * ArFlowStarterGraph v1.0 (03.09.2026)
 *
 * Startgeruest fuer eine neu angelegte Kampagne.
 *
 * WARUM: bisher entstand beim Anlegen genau EIN Knoten — das Startelement.
 * Die Buehne war damit leer, und der Nutzer musste Mails, Wartezeit,
 * Bedingung und Tags einzeln zusammenbauen, bevor die Kampagne ueberhaupt
 * etwas tun konnte. Wer den Aufbau einer Strecke noch nicht kennt, kommt
 * dort nicht weiter. Jetzt steht ein vollstaendiger, sendefaehiger Ablauf
 * sofort da und wird nur noch umgeschrieben.
 *
 * DER ABLAUF:
 *   Start -> Tag setzen -> Mail 1 -> 2 Tage warten -> Mail 2
 *         -> Bedingung "geklickt?" -> ja: Tag "interessiert"
 *                                     nein: Mail 3 (Nachfassen)
 *         -> Ende
 *
 * WARUM ECHTE TEXTE UND KEINE PLATZHALTER: die Pruefung laesst eine
 * Kampagne nur aktiv werden, wenn jede Mail Betreff UND Text hat. Leere
 * Entwuerfe waeren also nicht startbar — und ein Nutzer, der auf "Starten"
 * tippt und eine Fehlermeldung bekommt, haelt das Modul fuer kaputt.
 *
 * Die Texte sind bewusst neutral gehalten und als Entwurf gekennzeichnet.
 * Ueberarbeitet werden sie im Mail-Editor auf der Buehne (auch per KI).
 *
 * Zustandslos bis auf ensureTags(): die beiden Tags werden sofort in
 * contact_tags angelegt, damit sie in der Merkmalsverwaltung und in den
 * Filtern auftauchen — nicht erst, wenn der erste Kontakt durchlaeuft.
 */

namespace Glulando\Services;

class ArFlowStarterGraph
{
    /** Spaltenmitte und die beiden Aeste. Abstaende wie beim KI-Funnel. */
    private const X_MID = 300;
    private const X_YES = 80;
    private const X_NO  = 520;

    /**
     * @return array{nodes:array,edges:array,tags:array}
     */
    public static function build(string $start, string $name, int $webappId = 0): array
    {
        $slug = TagService::normalizeKey($name) ?: 'kampagne';
        $tagRun  = mb_substr('kampagne-' . $slug, 0, 40);
        $tagWarm = mb_substr($slug . '-interessiert', 0, 40);

        if ($webappId > 0) self::ensureTags($webappId, [$tagRun, $tagWarm]);

        $nodes = [
            ['key' => 'n1', 'type' => $start, 'config' => [],
             'x' => self::X_MID, 'y' => 40],

            ['key' => 'n2', 'type' => 'tag_add', 'config' => ['tag' => $tagRun],
             'x' => self::X_MID, 'y' => 200],

            ['key' => 'n3', 'type' => 'mail', 'config' => self::mail1(),
             'x' => self::X_MID, 'y' => 360],

            ['key' => 'n4', 'type' => 'wait', 'config' => ['amount' => 2, 'unit' => 'days'],
             'x' => self::X_MID, 'y' => 520],

            ['key' => 'n5', 'type' => 'mail', 'config' => self::mail2(),
             'x' => self::X_MID, 'y' => 680],

            ['key' => 'n6', 'type' => 'condition',
             'config' => ['check' => 'clicked', 'within_hours' => 48],
             'x' => self::X_MID, 'y' => 840],

            ['key' => 'n7', 'type' => 'tag_add', 'config' => ['tag' => $tagWarm],
             'x' => self::X_YES, 'y' => 1000],

            ['key' => 'n8', 'type' => 'mail', 'config' => self::mail3(),
             'x' => self::X_NO, 'y' => 1000],

            ['key' => 'n9', 'type' => 'end', 'config' => ['restart' => 0],
             'x' => self::X_MID, 'y' => 1180],
        ];

        $edges = [
            ['from' => 'n1', 'port' => 'out', 'to' => 'n2'],
            ['from' => 'n2', 'port' => 'out', 'to' => 'n3'],
            ['from' => 'n3', 'port' => 'out', 'to' => 'n4'],
            ['from' => 'n4', 'port' => 'out', 'to' => 'n5'],
            ['from' => 'n5', 'port' => 'out', 'to' => 'n6'],
            ['from' => 'n6', 'port' => 'yes', 'to' => 'n7'],
            ['from' => 'n6', 'port' => 'no',  'to' => 'n8'],
            ['from' => 'n7', 'port' => 'out', 'to' => 'n9'],
            ['from' => 'n8', 'port' => 'out', 'to' => 'n9'],
        ];

        return ['nodes' => $nodes, 'edges' => $edges, 'tags' => [$tagRun, $tagWarm]];
    }

    // ────────────────────────────────────────────── Texte

    private static function mail1(): array
    {
        return [
            'subject'   => "Willkommen, {name} \u{2014} hier ist dein Einstieg",
            'body_html' =>
                "<p>Hallo {name},</p>" .
                "<p>sch\u{00F6}n, dass du dabei bist. In den n\u{00E4}chsten Tagen " .
                "bekommst du von mir ein paar Nachrichten, die dir weiterhelfen.</p>" .
                "<p>Den Anfang macht das Wichtigste: <em>hier den Nutzen in " .
                "einem Satz beschreiben</em>.</p>" .
                "<p>Viele Gr\u{00FC}\u{00DF}e</p>" .
                "<p><small>Entwurf \u{2014} bitte anpassen.</small></p>",
            'cta_url'   => '',
            'cta_text'  => '',
        ];
    }

    private static function mail2(): array
    {
        return [
            'subject'   => "Das habe ich noch f\u{00FC}r dich",
            'body_html' =>
                "<p>Hallo {name},</p>" .
                "<p>heute wird es konkret: <em>hier das Angebot oder den " .
                "n\u{00E4}chsten Schritt beschreiben</em>.</p>" .
                "<p>Wenn das zu dir passt, schau es dir in Ruhe an.</p>" .
                "<p>Viele Gr\u{00FC}\u{00DF}e</p>" .
                "<p><small>Entwurf \u{2014} bitte anpassen.</small></p>",
            'cta_url'   => '',
            'cta_text'  => 'Jetzt ansehen',
        ];
    }

    private static function mail3(): array
    {
        return [
            'subject'   => 'Kurz nachgefragt, {name}',
            'body_html' =>
                "<p>Hallo {name},</p>" .
                "<p>vielleicht ist meine letzte Nachricht untergegangen. " .
                "Deshalb hier noch einmal das Wichtigste in zwei S\u{00E4}tzen: " .
                "<em>hier zusammenfassen</em>.</p>" .
                "<p>Antworte einfach auf diese Mail, wenn du eine Frage hast.</p>" .
                "<p>Viele Gr\u{00FC}\u{00DF}e</p>" .
                "<p><small>Entwurf \u{2014} bitte anpassen.</small></p>",
            'cta_url'   => '',
            'cta_text'  => '',
        ];
    }

    // ────────────────────────────────────────────── intern

    /**
     * Fail-silent: schlaegt das Anlegen fehl, funktioniert die Kampagne
     * trotzdem — der Tag entsteht dann beim ersten Durchlauf.
     */
    private static function ensureTags(int $webappId, array $keys): void
    {
        foreach ($keys as $k) {
            try {
                TagService::ensureTag($webappId, $k, null, false);
            } catch (\Throwable $e) {
                error_log('[ArFlowStarter] ensureTags: ' . $e->getMessage());
            }
        }
    }
}
