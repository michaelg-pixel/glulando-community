<?php
/**
 * ArMailAiService v1.6 (03.09.2026)
 *
 * v1.6: + SCHREIBSTIL DES KONTOS. Der in ArStyleService gespeicherte Stil
 *       (Framework AIDA/PAS/BAB/HSO/4U + eigene Tonalitaet) wird an das
 *       System-Prompt angehaengt — beim Schreiben, Ueberarbeiten und bei
 *       den Betreffvarianten. Der zweite Anlauf (retry) erbt das Prompt
 *       und damit den Stil automatisch. Kein gesetzter Stil = exakt das
 *       bisherige Verhalten; ein DB-Fehler beim Lookup ebenfalls
 *       (promptBlock ist fail-silent und liefert dann '').
 * v1.5: ZWEI GETRENNTE SCHWELLEN. Seit MailSpamScoreService v1.2 strenger
 *       bewertet (ein Geld-Wort allein bringt schon 18 Punkte), wurde die
 *       Grenze von 45 so oft ueberschritten, dass fast jede "Mail
 *       schreiben"-Anfrage zwei KI-Aufrufe kostete — bei gleichem Ergebnis
 *       doppelte Wartezeit und doppelter Preis.
 *       Jetzt:
 *       - RETRY_LIMIT (55): ab hier lohnt der zweite Anlauf. Darunter ist
 *         der Text meist nur wegen des Themas gelb, und ein zweiter
 *         Versuch aendert daran nichts.
 *       - WARN_LIMIT (45): ab hier sagt der Hinweistext offen, dass die
 *         Pruefung anschlaegt. Dieselbe Grenze wie im Tacho, damit Anzeige
 *         und Meldung nicht auseinanderlaufen.
 *       Der Kunde sieht also weiterhin ab 45 eine Warnung, aber bezahlt
 *       den zweiten Aufruf erst ab 55.
 * v1.4: DIE KI KENNT JETZT DIE SPAM-AMPEL. Die Formregeln nennen die
 *       Spam-Merkmale, die MailSpamScoreService bewertet, und der fertige
 *       Text laeuft durch genau diese Pruefung. Faellt er durch, gibt es
 *       EINEN zweiten Anlauf, in dem die gefundenen Maengel woertlich als
 *       Vorgabe mitgehen.
 *       NUR EIN ZWEITER ANLAUF: ein dritter kostet Zeit und Geld, ohne
 *       dass die Regeln neue Hinweise haetten. Und der zweite Text wird
 *       nur genommen, wenn er wirklich besser ist — sonst bliebe eine
 *       schlechtere Mail stehen, weil sie neuer ist.
 * v1.3: "NEU SCHREIBEN" LIEFERTE OFT NICHTS. Das Modell soll den ganzen
 *       Mailtext in ein JSON-Feld pressen. Wurde die Antwort knapp
 *       (2500 Tokens reichen fuer eine lange Mail mit Vorlagenrahmen
 *       nicht), brach das JSON mitten im Text ab — json_decode scheiterte,
 *       und der Kunde sah nur "Die KI ist gerade nicht erreichbar",
 *       obwohl ein fast fertiger Text vorlag.
 *       Jetzt: 4000 Tokens, Eingabe auf 8000 Zeichen begrenzt, und wenn
 *       das JSON nicht aufgeht, wird der Text aus der Rohantwort
 *       herausgezogen (salvage) statt alles wegzuwerfen. Antwortet das
 *       Modell in reinem Klartext, wird daraus HTML gemacht.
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
    /** Ab hier wird gewarnt — dieselbe Grenze wie die rote Zone im Tacho. */
    private const WARN_LIMIT = 45;

    /**
     * Ab hier lohnt ein zweiter KI-Aufruf. Bewusst hoeher als die Warnung:
     * zwischen 45 und 55 liegt meist nur das Thema selbst, und dagegen
     * hilft kein Umschreiben — nur ein anderes Angebot.
     */
    private const RETRY_LIMIT = 55;

    /** Gemeinsame Formregeln fuer beide Betriebsarten. */
    private const FORM = "- body_html: einfaches HTML, nur <p>, <strong>, <ul>, <li>, <br>, <a>. "
        . "{name} wird durch den Vornamen ersetzt und darf stehen bleiben.\n"
        . "- Keine Heils-, Gesundheits- oder Einkommensversprechen (UWG).\n"
        . "- Betreff hoechstens 70 Zeichen, kein CLICKBAIT in Grossbuchstaben.\n"
        . "- SPAMFILTER: keine Reizwoerter wie gratis, kostenlos, garantiert, risikofrei, "
        . "jetzt kaufen, letzte Chance, schnell reich, Sonderangebot, Rabatt, Gewinn. "
        . "Verbinde ein Geld-Thema NIE mit einem Versprechen (garantiert, ohne "
        . "Vorkenntnisse, automatisch, im Schlaf) und nenne keine Betraege je Zeitraum "
        . "(\"500 EUR am Tag\"). Keine Woerter in GROSSBUCHSTABEN, hoechstens ein "
        . "Ausrufezeichen, hoechstens ein Emoji, keine Kurzlinks (bit.ly und aehnliche), "
        . "mindestens 40 Woerter Text.\n"
        . "- KEIN Abmeldelink und KEIN Impressum — beides haengt der Versand selbst an.\n\n"
        . 'Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown: '
        . '{"subject":"","body_html":""}'

    ;

    /**
     * @return array{ok:bool,msg:string,subject?:string,body_html?:string,spam?:int}
     */
    public static function rewrite(int $wid, string $subject, string $body,
                                   string $instruction = '', string $ctaUrl = ''): array
    {
        $subject     = trim(mb_substr($subject, 0, 200));
        $body        = trim(mb_substr($body, 0, 8000));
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

        // v1.6: Konto-Schreibstil anhaengen — retry() erbt ihn automatisch.
        $style = ArStyleService::promptBlock($wid);
        if ($style !== '') $system .= "\n\n" . $style;

        $user   = $compose
            ? self::userWrite($subject !== '' ? $subject : $instruction, $instruction, $ctaUrl)
            : self::userRewrite($subject, $body, $instruction);

        $raw = self::ask($wid, $system, $user, 4000);
        if ($raw === null || trim($raw) === '') {
            return ['ok' => false, 'msg' => 'Die KI ist gerade nicht erreichbar.'];
        }

        // Erst sauber lesen, sonst retten was da ist. Eine abgeschnittene
        // Antwort ist immer noch besser als gar keine.
        $d = self::parseJson($raw);
        if (!is_array($d)) $d = self::salvage($raw);

        $newSub  = trim(mb_substr((string)($d['subject'] ?? ''), 0, 200));
        $newBody = trim(mb_substr((string)($d['body_html'] ?? ''), 0, 18000));
        if ($newBody === '') {
            error_log('[ArMailAi] unlesbar: ' . mb_substr($raw, 0, 300));
            return ['ok' => false, 'msg' => 'Die KI hat keinen brauchbaren Text geliefert. '
                . 'Bitte noch einmal versuchen.'];
        }
        if ($newSub === '') $newSub = $subject;

        // ── Gegenprobe mit derselben Pruefung, die der Tacho anzeigt ──
        // Der zweite Anlauf kostet einen weiteren KI-Aufruf und wird
        // deshalb erst ab RETRY_LIMIT ausgeloest, nicht schon ab der
        // Warnschwelle.
        $chk = MailSpamScoreService::check($newSub, $newBody);
        if ($chk['score'] > self::RETRY_LIMIT) {
            $fix = self::retry($wid, $system, $user, $chk, $newSub);
            if ($fix !== null) {
                $newSub  = $fix['subject'] !== '' ? $fix['subject'] : $newSub;
                $newBody = $fix['body_html'];
                $chk     = $fix['check'];
            }
        }

        // Link gerettet, falls das Modell ihn unterschlagen hat.
        $cta = trim($ctaUrl);
        if ($cta !== '' && preg_match('~^https?://~i', $cta) && stripos($newBody, '<a ') === false) {
            $newBody .= '<p><a href="' . htmlspecialchars($cta, ENT_QUOTES, 'UTF-8') . '">'
                . 'Hier geht es zum Angebot</a></p>';
        }

        $msg = $compose ? 'Mail geschrieben.' : 'Neu geschrieben.';
        if ($chk['score'] > self::WARN_LIMIT) {
            $msg .= ' Bitte den Spam-Tacho beachten.';
        }

        return [
            'ok'        => true,
            'msg'       => $msg,
            'subject'   => $newSub !== '' ? $newSub : $subject,
            'body_html' => $newBody,
            'spam'      => (int)$chk['score'],
        ];
    }

    /**
     * Zweiter Anlauf mit den gefundenen Maengeln als Vorgabe.
     *
     * Der neue Text wird nur genommen, wenn seine Bewertung besser ist.
     * Sonst bliebe eine schlechtere Mail stehen, nur weil sie spaeter
     * entstanden ist.
     *
     * @return array{subject:string,body_html:string,check:array}|null
     */
    private static function retry(int $wid, string $system, string $user,
                                  array $chk, string $fallbackSub): ?array
    {
        $names = [];
        foreach (($chk['issues'] ?? []) as $i) {
            $t = trim((string)($i['title'] ?? ''));
            if ($t !== '') $names[] = $t;
        }
        if (!$names) return null;

        $u = $user . "\n\nDein erster Entwurf wuerde von Spamfiltern aussortiert.\n"
            . "Beanstandet wurde: " . implode('; ', array_slice($names, 0, 5)) . ".\n"
            . "Schreibe die Mail erneut und vermeide genau diese Merkmale. "
            . "Inhalt, Angebot und vorhandene Links bleiben unveraendert.";

        $raw = self::ask($wid, $system, $u, 4000);
        if ($raw === null || trim($raw) === '') return null;

        $d = self::parseJson($raw);
        if (!is_array($d)) $d = self::salvage($raw);

        $b = trim(mb_substr((string)($d['body_html'] ?? ''), 0, 18000));
        if ($b === '') return null;
        $s = trim(mb_substr((string)($d['subject'] ?? ''), 0, 200));
        if ($s === '') $s = $fallbackSub;

        $n = MailSpamScoreService::check($s, $b);
        if ($n['score'] >= $chk['score']) return null;

        return ['subject' => $s, 'body_html' => $b, 'check' => $n];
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

        // v1.6: Der Konto-Stil praegt auch den Betreff (z.B. 4U-Methode).
        $style = ArStyleService::promptBlock($wid);
        if ($style !== '') $system .= "\n\n" . $style;

        $user = ($subject !== '' ? "Bisheriger Betreff: " . $subject . "\n\n" : '')
            . "Text der Mail:\n" . $body;

        $raw = self::ask($wid, $system, $user, 600);
        if ($raw === null || trim($raw) === '') {
            return ['ok' => false, 'msg' => 'Die KI ist gerade nicht erreichbar.'];
        }

        $d    = self::parseJson($raw);
        $list = is_array($d) ? (array)($d['subjects'] ?? []) : [];
        // Antwortet das Modell in Zeilen statt in JSON, sind die Zeilen die
        // Vorschlaege. Wegwerfen waere hier reine Formstrenge.
        if (!$list) $list = self::lines($raw);

        $out = [];
        foreach ($list as $s) {
            $s = trim(preg_replace('/\s+/u', ' ', (string)$s) ?? '');
            $s = trim($s, "-*\"' \t");
            $s = preg_replace('/^\d+[\.\)]\s*/', '', $s) ?? $s;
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
            . "- Hoechstens 300 Woerter, damit die Antwort vollstaendig bleibt.\n"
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

    /** Ein Aufruf, die Rohantwort. Null bedeutet: die KI war nicht erreichbar. */
    private static function ask(int $wid, string $system, string $user, int $maxTokens): ?string
    {
        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.75, $maxTokens);
        } catch (\Throwable $e) {
            error_log('[ArMailAi] ai: ' . $e->getMessage());
            return null;
        }
        return (string)($res['content'] ?? '');
    }

    /**
     * Rettung fuer Antworten, die kein gueltiges JSON sind — meist, weil
     * das Modell mitten im Text an die Token-Grenze gestossen ist. Betreff
     * und Rumpf werden einzeln herausgezogen; ein angefangenes Escape am
     * Ende faellt weg, sonst scheitert das Entschluesseln daran.
     *
     * @return array{subject:string,body_html:string}
     */
    private static function salvage(string $t): array
    {
        $out = ['subject' => '', 'body_html' => ''];

        if (preg_match('/"subject"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $t, $m)) {
            $v = json_decode('"' . $m[1] . '"');
            if (is_string($v)) $out['subject'] = $v;
        }
        if (preg_match('/"body_html"\s*:\s*"((?:[^"\\\\]|\\\\.)*)/s', $t, $m)) {
            $frag = preg_replace('/\\\\u[0-9a-fA-F]{0,3}$|\\\\$/', '', $m[1]);
            $v = json_decode('"' . (string)$frag . '"');
            if (is_string($v)) $out['body_html'] = $v;
        }
        if ($out['body_html'] === '') $out['body_html'] = self::toHtml($t);

        return $out;
    }

    /** Klartext-Antwort in einfaches HTML. Leer, wenn es nach JSON aussieht. */
    private static function toHtml(string $t): string
    {
        $t = trim(preg_replace('/```[a-z]*/i', '', $t) ?? '');
        if ($t === '' || strpos($t, '{') === 0) return '';
        if (stripos($t, '<p') !== false || stripos($t, '<br') !== false) return $t;

        $out = '';
        foreach (preg_split('/\n{2,}/', $t) ?: [] as $p) {
            $p = trim($p);
            if ($p === '') continue;
            $out .= '<p>' . nl2br(htmlspecialchars($p, ENT_NOQUOTES, 'UTF-8')) . '</p>';
        }
        return $out;
    }

    /** Zeilen einer Klartext-Antwort, leere und Codezaeune entfernt. */
    private static function lines(string $t): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', $t) ?: [] as $l) {
            $l = trim($l);
            if ($l === '' || strpos($l, '```') === 0 || strpos($l, '{') === 0) continue;
            $out[] = $l;
        }
        return $out;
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
