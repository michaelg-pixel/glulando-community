<?php
/**
 * ArMailAiService v1.2 (27.08.2026)
 *
 * v1.2: + subjects() — DREI Betreffvarianten zu einem fertigen Text. Der
 *       Betreff entscheidet, ob die Mail geoeffnet wird; ihn zusammen mit
 *       dem Text in einem Zug schreiben zu lassen heisst, ihn nebenbei zu
 *       behandeln. Getrennt und zur Auswahl gestellt bekommt er das
 *       Gewicht, das er verdient.
 * v1.1: Schreibmodus — leerer Textteil laesst die Mail neu entstehen.
 * v1.0: Schreibt EINE Mail neu.
 *
 * WARUM NICHT IN ArFunnelAiService: der baut ganze Strecken, laeuft eine
 * Minute und liest Verkaufsseiten. Hier geht es um kurze Aufrufe auf
 * vorhandenem Text.
 *
 * LINKS BLEIBEN: das Modell bekommt die Anweisung, vorhandene <a>-Links
 * unveraendert zu uebernehmen. Verschwindet der Link trotzdem, wird der
 * bekannte Button-Link wieder angehaengt.
 */

namespace Glulando\Services;

class ArMailAiService
{
    /** Gemeinsame Formregeln fuer beide Betriebsarten. */
    private const FORM = "- body_html: einfaches HTML, nur <p>, <strong>, <ul>, <li>, <br>, <a>. "
        . "{name} wird durch den Vornamen ersetzt und darf stehen bleiben.\n"
        . "- Keine Heils-, Gesundheits- oder Einkommensversprechen (UWG).\n"
        . "- Betreff hoechstens 70 Zeichen, kein CLICKBAIT in Grossbuchstaben.\n"
        . "- KEIN Abmeldelink und KEIN Impressum — beides haengt der Versand selbst an.\n\n"
        . 'Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown: '
        . '{"subject":"","body_html":""}';

    /**
     * @return array{ok:bool,msg:string,subject?:string,body_html?:string}
     */
    public static function rewrite(int $wid, string $subject, string $body,
                                   string $instruction = '', string $ctaUrl = ''): array
    {
        $subject     = trim(mb_substr($subject, 0, 200));
        $body        = trim(mb_substr($body, 0, 12000));
        $instruction = trim(mb_substr($instruction, 0, 400));

        // Ohne Betreff, ohne Text und ohne Wunsch fehlt jeder Anhaltspunkt.
        if ($subject === '' && $body === '' && $instruction === '') {
            return ['ok' => false, 'msg' => "Bitte ein Thema, einen Betreff oder Text angeben."];
        }

        // Leerer Textteil bedeutet: es gibt nichts zu ueberarbeiten, die
        // Mail entsteht neu. Das Thema ist der Betreff, ersatzweise der
        // Wunsch — mehr braucht ein erster Entwurf nicht.
        $compose = ($body === '');

        $system = $compose ? self::systemWrite() : self::systemRewrite();
        $user   = $compose
            ? self::userWrite($subject !== '' ? $subject : $instruction, $instruction, $ctaUrl)
            : self::userRewrite($subject, $body, $instruction);

        $d = self::ask($wid, $system, $user, 2500);
        if (!is_array($d)) {
            return ['ok' => false, 'msg' => 'Die KI ist gerade nicht erreichbar.'];
        }

        $newSub  = trim(mb_substr((string)($d['subject'] ?? ''), 0, 200));
        $newBody = trim(mb_substr((string)($d['body_html'] ?? ''), 0, 18000));
        if ($newBody === '') {
            return ['ok' => false, 'msg' => 'Die KI hat keinen Text geliefert.'];
        }

        // Link gerettet, falls das Modell ihn unterschlagen hat.
        $cta = trim($ctaUrl);
        if ($cta !== '' && preg_match('~^https?://~i', $cta) && stripos($newBody, '<a ') === false) {
            $newBody .= '<p><a href="' . htmlspecialchars($cta, ENT_QUOTES, 'UTF-8') . '">'
                . 'Hier geht es zum Angebot</a></p>';
        }

        return [
            'ok'        => true,
            'msg'       => $compose ? 'Mail geschrieben.' : 'Neu geschrieben.',
            'subject'   => $newSub !== '' ? $newSub : $subject,
            'body_html' => $newBody,
        ];
    }

    /**
     * Drei Betreffvarianten mit unterschiedlicher Ansprache.
     *
     * BEWUSST DREI: bei zwei faellt die Wahl auf die laengere, bei fuenf
     * faellt sie gar nicht. Drei unterschiedliche Winkel sind vergleichbar,
     * ohne zu laehmen.
     *
     * @return array{ok:bool,msg:string,subjects?:array<int,string>}
     */
    public static function subjects(int $wid, string $subject, string $body): array
    {
        $subject = trim(mb_substr($subject, 0, 200));
        $body    = trim(mb_substr(self::plain($body), 0, 6000));

        if ($body === '' && $subject === '') {
            return ['ok' => false, 'msg' => 'Bitte zuerst den Text der Mail schreiben.'];
        }

        $system = "Du bist E-Mail-Marketer fuer den deutschen Markt (DACH). "
            . "Du lieferst GENAU DREI Betreffzeilen zu einer fertigen Mail.\n\n"
            . "REGELN:\n"
            . "- Jeder Betreff hoechstens 60 Zeichen, damit er auf dem Telefon ganz zu sehen ist.\n"
            . "- Drei verschiedene Winkel: (1) klarer Nutzen, (2) Neugier/Frage, (3) konkret "
            . "und persoenlich.\n"
            . "- ERFINDE KEINE Zahlen, Preise, Fristen oder Ergebnisse, die nicht im Text stehen.\n"
            . "- Keine Grossbuchstaben-Woerter, hoechstens ein Ausrufezeichen, hoechstens ein Emoji.\n"
            . "- Keine typischen Spam-Woerter (gratis, garantiert, jetzt kaufen, letzte Chance).\n"
            . "- {name} ist erlaubt und wird durch den Vornamen ersetzt.\n\n"
            . 'Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown: {"subjects":["","",""]}';

        $user = ($subject !== '' ? "Bisheriger Betreff: " . $subject . "\n\n" : '')
            . "Text der Mail:\n" . $body;

        $d = self::ask($wid, $system, $user, 500);
        if (!is_array($d)) {
            return ['ok' => false, 'msg' => 'Die KI ist gerade nicht erreichbar.'];
        }

        $out = [];
        foreach ((array)($d['subjects'] ?? []) as $s) {
            $s = trim(preg_replace('/\s+/u', ' ', (string)$s) ?? '');
            if ($s !== '') $out[] = mb_substr($s, 0, 120);
            if (count($out) >= 3) break;
        }
        if (!$out) return ['ok' => false, 'msg' => 'Die KI hat keine Vorschlaege geliefert.'];

        return ['ok' => true, 'msg' => 'Vorschlaege erstellt.', 'subjects' => $out];
    }

    // ────────────────────────────────────────────── Anweisungen

    private static function systemRewrite(): string
    {
        return "Du bist Verkaufstexter fuer den deutschen Markt (DACH). "
            . "Du ueberarbeitest EINE E-Mail. Sprache Deutsch, Du-Form, warm und konkret.\n\n"
            . "REGELN:\n"
            . "- Inhalt und Angebot bleiben dieselben. ERFINDE KEINE Preise, Zahlen, "
            . "Studien, Testimonials oder URLs, die nicht schon im Text stehen.\n"
            . "- Vorhandene <a href=\"...\">-Links unveraendert uebernehmen.\n"
            . self::FORM;
    }

    /**
     * Beim Schreiben von Grund auf ist die groesste Gefahr nicht ein
     * schwacher Text, sondern ein erfundener: Preise, Termine und
     * Ergebnisse, die es nicht gibt, stehen sonst ungeprueft in einer
     * Werbemail. Deshalb steht das Erfindungsverbot hier an erster Stelle.
     */
    private static function systemWrite(): string
    {
        return "Du bist Verkaufstexter fuer den deutschen Markt (DACH). "
            . "Du schreibst EINE E-Mail neu, von Grund auf. "
            . "Sprache Deutsch, Du-Form, warm und konkret.\n\n"
            . "REGELN:\n"
            . "- ERFINDE KEINE Preise, Rabatte, Termine, Zahlen, Studien, Testimonials "
            . "oder URLs. Was nicht im Auftrag steht, kommt nicht in die Mail.\n"
            . "- 120 bis 250 Woerter. Ein Gedanke je Absatz, kurze Saetze.\n"
            . "- Aufbau: Einstieg, der den Leser abholt / Nutzen / ein einziger "
            . "klarer naechster Schritt am Ende.\n"
            . "- Genau EIN Link, und nur wenn im Auftrag eine Adresse genannt ist.\n"
            . self::FORM;
    }

    private static function userRewrite(string $subject, string $body, string $instruction): string
    {
        $u = "Betreff: " . $subject . "\n\nText:\n" . $body;
        $u .= "\n\nWas anders sein soll:\n";
        $u .= $instruction !== ''
            ? $instruction
            : "Klarer, konkreter, ein sauberer Spannungsbogen und ein eindeutiger "
              . "naechster Schritt am Ende.";
        return $u;
    }

    private static function userWrite(string $topic, string $instruction, string $ctaUrl): string
    {
        $u = "Thema der Mail:\n" . ($topic !== '' ? $topic : 'Kurze Nachricht an meine Leser');
        if ($instruction !== '' && $instruction !== $topic) {
            $u .= "\n\nZusaetzliche Vorgaben:\n" . $instruction;
        }
        $cta = trim($ctaUrl);
        if ($cta !== '' && preg_match('~^https?://~i', $cta)) {
            $u .= "\n\nZieladresse fuer den Link am Ende:\n" . $cta;
        } else {
            $u .= "\n\nEs gibt keine Zieladresse. Schreibe den naechsten Schritt "
                . "OHNE Link (zum Beispiel als Antwort auf die Mail).";
        }
        return $u;
    }

    // ────────────────────────────────────────────── intern

    /** Ein Aufruf, ein geparstes Ergebnis. Null bedeutet: nichts Brauchbares. */
    private static function ask(int $wid, string $system, string $user, int $maxTokens)
    {
        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.75, $maxTokens);
        } catch (\Throwable $e) {
            error_log('[ArMailAi] ai: ' . $e->getMessage());
            return null;
        }
        return self::parseJson((string)($res['content'] ?? ''));
    }

    /** HTML zu lesbarem Text — der Betreff soll zum Inhalt passen, nicht zum Markup. */
    private static function plain(string $html): string
    {
        $t = preg_replace('#<(br|/p|/div|/li)[^>]*>#i', "\n", $html);
        $t = strip_tags((string)$t);
        $t = html_entity_decode((string)$t, ENT_QUOTES, 'UTF-8');
        return trim(preg_replace('/[ \t]+/u', ' ', (string)$t) ?? '');
    }

    private static function parseJson(string $t)
    {
        $t = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($t));
        $d = json_decode($t, true);
        if (is_array($d)) return $d;
        $s = strcspn($t, '{');
        $e = strrpos($t, '}');
        if ($e !== false && $e > $s) return json_decode(substr($t, $s, $e - $s + 1), true);
        return null;
    }
}
