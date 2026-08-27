<?php
/**
 * MailSpamScoreService v1.0 (27.08.2026)
 *
 * Bewertet eine E-Mail VOR dem Versand auf typische Spam-Merkmale und gibt
 * einen Wert von 0 (unauffaellig) bis 100 (wird sehr wahrscheinlich
 * aussortiert) sowie Klartext-Hinweise zurueck.
 *
 * REGELN STATT KI ALS GRUNDLAGE: die Pruefung muss bei jedem Tastendruck
 * bezahlbar und sofort sein. Ein KI-Aufruf je Zeichen waere weder das eine
 * noch das andere. Die Regeln bilden nach, worauf Spamassassin und die
 * Filter von Gmail und Outlook tatsaechlich achten. Eine KI-Zweitmeinung
 * kann derselbe Controller spaeter zusaetzlich anbieten.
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
        'schnell reich', 'reich werden', 'geld verdienen ohne', 'passives einkommen garantiert',
        'wundermittel', 'abnehmen ohne', 'klicken sie hier', 'klick hier',
        'sonderangebot', 'rabatt', 'gewinn', 'gewinnspiel', 'bargeld',
        'viagra', 'casino', 'kredit ohne schufa', 'schuldenfrei',
        'free', 'buy now', 'click here', 'act now', 'limited time',
        'make money', 'no risk', 'winner', 'congratulations', 'urgent',
    ];

    /**
     * @return array{score:int,level:string,label:string,issues:array,stats:array}
     */
    public static function check(string $subject, string $html): array
    {
        $subject = trim($subject);
        $text    = self::plain($html);
        $words   = self::wordCount($text);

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
        $hits = self::triggers($subject . ' ' . $text);
        if (count($hits) >= 5) {
            $score += 20;
            $issues[] = ['Viele Reizwoerter', 'Gefunden: ' . implode(', ', array_slice($hits, 0, 6)) . '. Bitte umformulieren.'];
        } elseif (count($hits) >= 2) {
            $score += 9;
            $issues[] = ['Reizwoerter', 'Gefunden: ' . implode(', ', $hits) . '.'];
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

    private static function triggers(string $s): array
    {
        $low = mb_strtolower($s);
        $out = [];
        foreach (self::TRIGGER as $w) {
            if (str_contains($low, $w)) $out[] = $w;
        }
        return array_slice(array_unique($out), 0, 10);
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
