<?php
/**
 * MailSpamScoreService v1.3 (28.08.2026)
 *
 * v1.3: DAS NACKTE WORT "GELD" UND WIEDERHOLUNGEN. Drei Mal "Geld" in
 *       einem Newsletter blieb unauffaellig — aus zwei Gruenden:
 *       In der Liste standen nur zusammengesetzte Begriffe
 *       ("geld verdienen", "verdienen"), das einzelne Wort fehlte. Und
 *       find() liefert jeden Treffer genau einmal, Haeufung war also
 *       gratis. Genau darauf achten Filter aber: nicht welches Wort
 *       vorkommt, sondern wie dicht es steht.
 *       Neu:
 *       - "geld", "einnahmen", "provision", "honorar" in MONEY
 *       - Haeufigkeitszaehler ueber den ganzen Text: ab 3 Fundstellen
 *         +12, ab 6 zusaetzlich +12 (also +24)
 *       Der Zaehler laeuft ueber Wortstaemme, damit "Geld", "Gelder"
 *       und "Geldanlage" zusammen zaehlen.
 * v1.2: STRENGER. Die Gewichte waren zu milde: ein einzelnes Reizwort
 *       kostete gar nichts, zwei zusammen neun Punkte, und ein reines
 *       Geld-Thema blieb gruen. In der Praxis reicht Filtern schon EIN
 *       eindeutiges Wort. Neu:
 *       - ein Reizwort: +10, zwei bis vier: +22, fuenf und mehr: +32
 *       - Geld-Thema allein: +18 (gelb, nicht mehr gruen)
 *       - Geld-Thema mit Versprechen: +38
 *       - Betrag je Zeitraum: +20
 *       Die Zonengrenzen 20 / 45 bleiben, damit der Tacho im Frontend
 *       nicht angefasst werden muss.
 * v1.1: GELD-THEMA ZWEISTUFIG. "Geld verdienen" schlug bisher gar nicht
 *       an — nur die Wendung "geld verdienen ohne" stand in der Liste.
 *       Aus TRIGGER entfernt, weil ueber MONEY + PROMISE praeziser
 *       abgedeckt: "geld verdienen ohne", "passives einkommen garantiert".
 * v1.0: Regelwerk, 0..100.
 *
 * Bewertet eine E-Mail VOR dem Versand auf typische Spam-Merkmale und gibt
 * einen Wert von 0 (unauffaellig) bis 100 (wird sehr wahrscheinlich
 * aussortiert) sowie Klartext-Hinweise zurueck.
 *
 * REGELN STATT KI ALS GRUNDLAGE: die Pruefung muss bei jedem Tastendruck
 * bezahlbar und sofort sein. Ein KI-Aufruf je Zeichen waere weder das eine
 * noch das andere. Die Regeln bilden nach, worauf Spamassassin und die
 * Filter von Gmail und Outlook tatsaechlich achten.
 *
 * KEIN URTEIL UEBER DEN INHALT: geprueft wird die Form — Grossschreibung,
 * Ausrufezeichen, Reizwoerter, Verhaeltnis von Text zu Links und Bildern.
 * Was jemand verkauft, geht die Pruefung nichts an.
 *
 * ABMELDELINK UND IMPRESSUM werden NICHT bemaengelt: ArMailSender haengt
 * beides selbst an jede Mail. Wer hier warnen wuerde, wuerde zum Einbau
 * eines zweiten Abmeldelinks verleiten.
 */

namespace Glulando\Services;

class MailSpamScoreService
{
    /** Reizwoerter. Deutsch zuerst — der Markt ist DACH. */
    private const TRIGGER = [
        'gratis', 'kostenlos', '100% kostenlos', 'garantiert', 'risikofrei',
        'jetzt kaufen', 'sofort kaufen', 'nur heute', 'letzte chance',
        'schnell reich', 'reich werden',
        'wundermittel', 'abnehmen ohne', 'klicken sie hier', 'klick hier',
        'sonderangebot', 'rabatt', 'gewinn', 'gewinnspiel', 'bargeld',
        'viagra', 'casino', 'kredit ohne schufa', 'schuldenfrei',
        'free', 'buy now', 'click here', 'act now', 'limited time',
        'make money', 'no risk', 'winner', 'congratulations', 'urgent',
    ];

    /**
     * Geld-Thema. Erlaubt, aber nie unbeobachtet: schon der blosse Bezug
     * hebt die Mail in die gelbe Zone, weil Filter genau hier genauer
     * hinsehen. Mit einem Versprechen daneben wird daraus ein harter
     * Treffer.
     */
    private const MONEY = [
        'geld verdienen', 'geld zu verdienen', 'passives einkommen',
        'nebenverdienst', 'nebeneinkommen', 'zusatzeinkommen',
        'finanzielle freiheit', 'schnelles geld', 'online einkommen',
        'geld', 'verdienen', 'einkommen', 'einnahmen', 'provision',
        'honorar', 'umsatz machen',
    ];

    /**
     * Wortstaemme fuer die Haeufigkeitszaehlung. Bewusst ohne Wortgrenze:
     * "Geld", "Gelder" und "Geldanlage" sind derselbe Signalgeber, und
     * genau die Dichte solcher Woerter ist es, worauf Filter reagieren.
     */
    private const MONEY_STEM = '(?:geld|verdien|einkommen|einnahme|umsatz|honorar|provision)';

    /** Verstaerker. Erst die Verbindung mit einem Geld-Wort zaehlt. */
    private const PROMISE = [
        'garantiert', 'ohne aufwand', 'ohne arbeit', 'ohne vorkenntnisse',
        'ohne erfahrung', 'ohne startkapital', 'ohne risiko', 'automatisch',
        'ueber nacht', 'über nacht', 'in wenigen tagen', 'in nur',
        'jeder kann', 'ganz einfach', 'kinderleicht', 'nebenbei',
        'im schlaf', 'auf autopilot', 'sofort', 'schnell',
    ];

    /**
     * @return array{score:int,level:string,label:string,issues:array,stats:array}
     */
    public static function check(string $subject, string $html): array
    {
        $subject = trim($subject);
        $text    = self::plain($html);
        $words   = self::wordCount($text);
        $all     = mb_strtolower($subject . ' ' . $text);

        $issues = [];
        $score  = 0;

        // ── Betreff ────────────────────────────────────────────────
        if ($subject === '') {
            $score += 25;
            $issues[] = ['Betreff fehlt', 'Ohne Betreff sortieren die meisten Filter sofort aus.'];
        } else {
            $len = mb_strlen($subject);
            if ($len > 70) {
                $score += 8;
                $issues[] = ['Betreff sehr lang', 'Auf dem Telefon werden etwa 40 Zeichen angezeigt. Kuerze auf unter 60.'];
            }
            if (self::capsRatio($subject) > 0.5 && $len > 8) {
                $score += 15;
                $issues[] = ['Betreff in Grossbuchstaben', 'GROSSSCHREIBUNG gilt als Schreien und ist ein starkes Spam-Merkmal.'];
            }
            if (substr_count($subject, '!') > 1) {
                $score += 10;
                $issues[] = ['Mehrere Ausrufezeichen im Betreff', 'Eines reicht. Mehr wirkt reisserisch.'];
            }
            if (preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $subject)) {
                $score += 4;
                $issues[] = ['Emoji im Betreff', 'Ein Emoji ist unkritisch, mehrere wirken werblich.'];
            }
        }

        // ── Textmenge ──────────────────────────────────────────────
        if ($words === 0) {
            $score += 30;
            $issues[] = ['Kein Text', 'Eine Mail ohne lesbaren Text wird fast immer aussortiert.'];
        } elseif ($words < 25) {
            $score += 12;
            $issues[] = ['Sehr wenig Text', 'Unter 25 Woertern wirkt die Mail wie eine reine Werbeeinblendung.'];
        }

        // ── Reizwoerter ────────────────────────────────────────────
        // EIN Wort reicht. Filter arbeiten nicht mit Mehrheiten — ein
        // eindeutiges Reizwort im Betreff kann allein den Ausschlag geben.
        $hits = self::find(self::TRIGGER, $all);
        if (count($hits) >= 5) {
            $score += 32;
            $issues[] = ['Viele Reizwoerter', 'Gefunden: ' . implode(', ', array_slice($hits, 0, 6)) . '. Bitte umformulieren.'];
        } elseif (count($hits) >= 2) {
            $score += 22;
            $issues[] = ['Reizwoerter', 'Gefunden: ' . implode(', ', $hits) . '.'];
        } elseif (count($hits) === 1) {
            $score += 10;
            $issues[] = ['Reizwort', 'Gefunden: ' . $hits[0] . '. Schon ein einzelnes solches Wort faellt Filtern auf.'];
        }

        // ── Geld-Thema ─────────────────────────────────────────────
        // Geld-Bezug allein reicht schon fuer die gelbe Zone. Kommt ein
        // Versprechen dazu, ist die Mail praktisch verloren.
        $money = self::find(self::MONEY, $all);
        $mc    = (int)preg_match_all('/' . self::MONEY_STEM . '/u', $all);
        if ($money) {
            $prom = self::find(self::PROMISE, $all);
            if ($prom) {
                $score += 38;
                $issues[] = ['Geld-Versprechen',
                    'Die Verbindung von "' . $money[0] . '" mit "' . $prom[0] . '" ist eines der '
                    . 'am haertesten gefilterten Muster. Nenne lieber, was konkret drinsteckt.'];
            } else {
                $score += 18;
                $issues[] = ['Geld-Thema',
                    'Filter pruefen Mails mit Geld-Bezug deutlich schaerfer. Erlaubt ist '
                    . 'das, aber jedes weitere Merkmal faellt jetzt doppelt ins Gewicht.'];
            }

            // Nicht das Wort zaehlt, sondern seine Dichte. Wer dreimal
            // "Geld" schreibt, schreibt ueber Geld — das erkennt jeder
            // Filter, und jede Wiederholung verstaerkt das Signal.
            if ($mc >= 3) {
                $score += ($mc >= 6) ? 24 : 12;
                $issues[] = ['Geld-Woerter gehaeuft',
                    $mc . ' Fundstellen (Geld, verdienen, Einkommen und aehnliche). '
                    . 'Ein Hinweis reicht — nenne beim zweiten Mal lieber das Ergebnis '
                    . 'statt das Geld.'];
            }
        }

        if (self::amount($all)) {
            $score += 20;
            $issues[] = ['Betrag je Zeitraum',
                'Angaben wie "500 EUR am Tag" sind ein klassisches Spam-Muster '
                . 'und in der Werbung ausserdem heikel (UWG).'];
        }

        // ── Grossschreibung und Ausrufezeichen im Text ────────────
        if ($words > 10 && self::capsRatio($text) > 0.35) {
            $score += 12;
            $issues[] = ['Viel Grossschreibung im Text', 'Ganze Saetze in Grossbuchstaben senken die Zustellrate deutlich.'];
        }
        $bangs = substr_count($text, '!');
        if ($bangs > 5) {
            $score += 8;
            $issues[] = ['Viele Ausrufezeichen', $bangs . ' Stueck im Text. Weniger wirkt seriöser.'];
        }

        // ── Links ──────────────────────────────────────────────────
        $links = self::links($html);
        if (count($links) > 8) {
            $score += 12;
            $issues[] = ['Sehr viele Links', count($links) . ' Verweise. Filter werten das als Werbeschleuder.'];
        }
        if ($words > 0 && count($links) > 0 && ($words / count($links)) < 20) {
            $score += 8;
            $issues[] = ['Wenig Text je Link', 'Auf jeden Link sollten mindestens 20 Woerter kommen.'];
        }
        if (self::shorteners($links)) {
            $score += 14;
            $issues[] = ['Kurzlink erkannt', 'bit.ly und aehnliche Dienste sind ein starkes Spam-Merkmal. Nutze die volle Adresse.'];
        }

        // ── Bilder ─────────────────────────────────────────────────
        $imgs = preg_match_all('/<img\b/i', $html);
        if ($imgs > 0 && $words < 40) {
            $score += 15;
            $issues[] = ['Fast nur Bild', 'Bildlastige Mails ohne Text werden regelmaessig aussortiert.'];
        }

        $score = max(0, min(100, $score));

        return [
            'score'  => $score,
            'level'  => self::level($score),
            'label'  => self::label($score),
            'issues' => array_map(static fn($i) => ['title' => $i[0], 'hint' => $i[1]], $issues),
            'stats'  => ['words' => $words, 'links' => count($links), 'images' => $imgs],
        ];
    }

    // ────────────────────────────────────────────── intern

    private static function level(int $s): string
    {
        if ($s <= 20) return 'good';
        if ($s <= 45) return 'warn';
        return 'bad';
    }

    private static function label(int $s): string
    {
        if ($s <= 20) return 'Unauffällig';
        if ($s <= 45) return 'Verbesserungswürdig';
        return 'Landet wahrscheinlich im Spam';
    }

    /** Betrag mit Zeitraum, in beiden Reihenfolgen. */
    private static function amount(string $low): bool
    {
        $zeit = '(?:am tag|pro tag|t[äa]glich|pro woche|w[öo]chentlich|im monat|pro monat|monatlich)';
        $geld = '(?:\d{2,6}\s?(?:€|eur|euro))';
        if (preg_match('/' . $geld . '.{0,25}' . $zeit . '/u', $low)) return true;
        return (bool)preg_match('/' . $zeit . '.{0,25}' . $geld . '/u', $low);
    }

    private static function plain(string $html): string
    {
        $t = preg_replace('#<(br|/p|/div|/tr|/li)[^>]*>#i', "\n", $html);
        $t = preg_replace('#<(script|style)\b.*?</\1>#is', ' ', (string)$t);
        $t = strip_tags((string)$t);
        $t = html_entity_decode((string)$t, ENT_QUOTES, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', (string)$t) ?? '');
    }

    private static function wordCount(string $text): int
    {
        if ($text === '') return 0;
        return count(array_filter(preg_split('/\s+/u', $text) ?: []));
    }

    /**
     * Anteil der Grossbuchstaben an allen Buchstaben. Ziffern und
     * Satzzeichen bleiben aussen vor, sonst wuerde eine Preisliste
     * faelschlich als Geschrei gelten.
     */
    private static function capsRatio(string $s): float
    {
        $letters = preg_replace('/[^\p{L}]/u', '', $s) ?? '';
        if ($letters === '') return 0.0;
        $upper = preg_replace('/[^\p{Lu}]/u', '', $letters) ?? '';
        return mb_strlen($upper) / max(1, mb_strlen($letters));
    }

    /** Treffer aus einer Wortliste. Erwartet bereits kleingeschriebenen Text. */
    private static function find(array $list, string $low): array
    {
        $out = [];
        foreach ($list as $w) {
            if (str_contains($low, $w)) $out[] = $w;
        }
        return array_slice(array_values(array_unique($out)), 0, 10);
    }

    private static function links(string $html): array
    {
        preg_match_all('/href\s*=\s*["\']([^"\']+)["\']/i', $html, $m);
        $out = [];
        foreach (($m[1] ?? []) as $u) {
            $u = trim($u);
            if ($u === '' || str_starts_with($u, '#') || str_starts_with($u, 'mailto:')) continue;
            // Platzhalter der Vorlagen sind noch keine echten Links.
            if (str_contains($u, '{')) continue;
            $out[] = $u;
        }
        return $out;
    }

    private static function shorteners(array $links): bool
    {
        $bad = ['bit.ly', 'tinyurl.com', 't.co', 'goo.gl', 'ow.ly', 'is.gd', 'cutt.ly', 'rebrand.ly'];
        foreach ($links as $u) {
            $host = mb_strtolower((string)parse_url($u, PHP_URL_HOST));
            foreach ($bad as $b) {
                if ($host === $b || str_ends_with($host, '.' . $b)) return true;
            }
        }
        return false;
    }
}
