<?php
/**
 * ArYearPlanService v1.0 (27.08.2026)
 *
 * Schritt 1 der Jahres-Kampagne: aus einer Menge Angebotslinks wird ein
 * Kalender ueber zwoelf Monate.
 *
 * WARUM PLAN UND TEXTE GETRENNT SIND: zwoelf Monate mit je zwei Mails sind
 * rund 24 Mails. In einem Aufruf geschrieben waeren das mehrere tausend
 * Woerter — das Fenster reicht nicht, und der Nutzer wartet Minuten auf
 * etwas, das er noch gar nicht beurteilen kann. Der Plan dagegen ist in
 * etwa zwanzig Sekunden da, passt auf einen Bildschirm und ist genau die
 * Entscheidung, die der Nutzer treffen will: welches Angebot in welchen
 * Monat. Die Texte schreibt ArYearMailService danach, Monat fuer Monat.
 *
 * WARUM SAISON UEBERHAUPT: ein Abnehm-Angebot im Januar und ein
 * Geschenk-Angebot im November treffen einen Kaufzeitpunkt, der ohnehin
 * da ist. Dasselbe Angebot im Juli muss den Bedarf erst erzeugen. Die
 * Zuordnung ist damit der groesste Hebel der ganzen Kampagne — deshalb
 * trifft sie die KI mit dem Seitentext vor Augen und nicht der Zufall.
 *
 * WARUM NICHT JEDER MONAT EIN ANGEBOT BEKOMMT: bei acht Links auf zwoelf
 * Monate bleiben vier Monate ohne Verkauf. Das ist kein Mangel, sondern
 * der Grund, warum die Liste ein Jahr durchhaelt.
 */

namespace Glulando\Services;

class ArYearPlanService
{
    /** Monatsnamen fuer Prompt und Vorschau. */
    public const MONTHS = ['', 'Januar', 'Februar', "M\u{00E4}rz", 'April', 'Mai', 'Juni',
        'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    /**
     * @param string $rawLinks Rohtext, eine Adresse je Zeile
     * @param string $extra    Wunsch des Nutzers (Zielgruppe, Tonfall)
     * @return array{ok:bool,msg:string,plan?:array}
     */
    public static function build(int $wid, string $rawLinks, string $extra = ''): array
    {
        $urls = ArLinkReader::parse($rawLinks);
        if (count($urls) < 2) {
            return ['ok' => false, 'msg' => 'Bitte mindestens zwei Links eingeben.'];
        }

        $pages = ArLinkReader::readMany($urls);
        $read  = array_values(array_filter($pages, static fn($p) => $p['ok'] && $p['text'] !== ''));
        if (count($read) < 2) {
            return ['ok' => false,
                'msg' => 'Es konnten zu wenige Seiten gelesen werden. Bitte die Links pruefen.'];
        }

        $data = self::ask($wid, $read, $extra);
        if (!$data) {
            return ['ok' => false, 'msg' => 'Die KI hat keinen verwertbaren Plan geliefert.'];
        }

        $plan = self::clean($data, $read);
        if (count($plan['months']) !== 12) {
            return ['ok' => false, 'msg' => 'Der Plan ist unvollstaendig.'];
        }
        $skipped = count($pages) - count($read);
        return ['ok' => true, 'plan' => $plan,
            'msg' => $skipped > 0
                ? $skipped . ' Link(s) waren nicht lesbar und wurden weggelassen.'
                : 'Jahresplan erstellt.'];
    }

    // ────────────────────────────────────────────── Reinigung

    /**
     * Der Plan kommt spaeter aus dem Browser zurueck und wird dann erneut
     * hier durchgeschickt. Alles andere waere Vertrauen in Daten, die
     * zwischendurch veraendert worden sein koennen.
     */
    public static function clean(array $in, array $links): array
    {
        $offers = [];
        $months = [];
        $raw = is_array($in['months'] ?? null) ? $in['months'] : [];

        // Nach Monatsnummer einsortieren, damit eine unvollstaendige oder
        // vertauschte Antwort nicht die Reihenfolge des Jahres zerstoert.
        $byMonth = [];
        foreach ($raw as $r) {
            if (!is_array($r)) continue;
            $m = (int)($r['m'] ?? 0);
            if ($m >= 1 && $m <= 12 && !isset($byMonth[$m])) $byMonth[$m] = $r;
        }

        for ($m = 1; $m <= 12; $m++) {
            $r = $byMonth[$m] ?? [];
            $i = (int)($r['offer'] ?? -1);
            // Jeder Link hoechstens einmal — sonst steht dasselbe Angebot
            // in drei Monaten und die Kampagne wirkt wie eine Dauerschleife.
            if ($i < 0 || $i >= count($links) || isset($offers[$i])) {
                $i = -1;
            } else {
                $offers[$i] = true;
            }
            $months[] = [
                'm'     => $m,
                'theme' => mb_substr(trim((string)($r['theme'] ?? '')), 0, 90)
                            ?: self::MONTHS[$m],
                'value' => mb_substr(trim((string)($r['value'] ?? '')), 0, 160),
                'why'   => mb_substr(trim((string)($r['why'] ?? '')), 0, 160),
                'offer' => $i,
            ];
        }

        $p = is_array($in['persona'] ?? null) ? $in['persona'] : [];
        $slug = TagService::normalizeKey((string)($in['tag'] ?? '')) ?: 'jahr';

        return [
            'name'    => mb_substr(trim((string)($in['name'] ?? '')), 0, 120) ?: 'Jahres-Kampagne',
            'tag'     => mb_substr($slug, 0, 24),
            'persona' => [
                'rolle' => mb_substr(trim((string)($p['rolle'] ?? '')), 0, 120),
                'ton'   => mb_substr(trim((string)($p['ton'] ?? '')), 0, 120),
                'story' => mb_substr(trim((string)($p['story'] ?? '')), 0, 400),
            ],
            'links'   => self::cleanLinks($links),
            'months'  => $months,
        ];
    }

    private static function cleanLinks(array $links): array
    {
        $out = [];
        foreach ($links as $l) {
            if (!is_array($l)) continue;
            $u = trim((string)($l['url'] ?? ''));
            if (!preg_match('~^https?://~i', $u)) continue;
            $pr = is_array($l['product'] ?? null) ? $l['product'] : [];
            $out[] = [
                'url'     => mb_substr($u, 0, 500),
                'title'   => mb_substr(trim((string)($l['title'] ?? '')), 0, 140),
                'text'    => mb_substr(trim((string)($l['text'] ?? '')), 0, 1200),
                'product' => [
                    'id'     => mb_substr(preg_replace('/[^a-zA-Z0-9_-]/', '',
                                    (string)($pr['id'] ?? '')) ?? '', 0, 40),
                    'source' => in_array(($pr['source'] ?? ''), ['ds24', 'amazon', 'custom'], true)
                                    ? (string)$pr['source'] : '',
                ],
            ];
            if (count($out) >= ArLinkReader::MAX_LINKS) break;
        }
        return $out;
    }

    // ────────────────────────────────────────────── KI

    private static function ask(int $wid, array $links, string $extra): ?array
    {
        $system = "Du planst eine E-Mail-Kampagne ueber ein ganzes Jahr fuer den "
            . "deutschsprachigen Markt (DACH). Du bekommst mehrere Angebotsseiten und "
            . "verteilst sie auf die zwoelf Kalendermonate.\n\n"
            . "SAISON IM DACH-RAUM (Anhaltspunkte, nicht bindend):\n"
            . "Januar Vorsaetze, Neuanfang, Abnehmen, Finanzen ordnen. "
            . "Februar Durchhalten, Valentinstag. "
            . "Maerz Fruehjahr, Aufraeumen, Steuererklaerung. "
            . "April Ostern, Garten, Neustart nach dem Winter. "
            . "Mai Sommervorbereitung, Fitness. "
            . "Juni Urlaubsplanung, Halbjahresbilanz. "
            . "Juli und August Sommerloch, wenig Kaufbereitschaft, kurze Mails. "
            . "September zurueck in den Alltag, zweiter Neuanfang des Jahres, "
            . "stark fuer Weiterbildung und Business. "
            . "Oktober Vorbereitung aufs Jahresende. "
            . "November Black Friday, hoechste Kaufbereitschaft des Jahres. "
            . "Dezember Weihnachten, Geschenke, Jahresrueckblick, Plaene fuers neue Jahr.\n\n"
            . "REGELN:\n"
            . "- Ordne jedes Angebot dem Monat zu, in dem der Bedarf von selbst da ist. "
            . "Ein Angebot NUR EINMAL im Jahr. `offer` ist die Nummer des Angebots aus "
            . "der Liste, oder -1 wenn dieser Monat ohne Verkauf bleibt.\n"
            . "- Das staerkste Angebot gehoert in den November, das zweitstaerkste in "
            . "den Januar oder September.\n"
            . "- Bleiben Monate uebrig, ist das richtig so: sie tragen nur Mehrwert. "
            . "Juli und August sind dafuer die ersten Kandidaten.\n"
            . "- `theme` ist das Monatsthema in wenigen Worten. "
            . "`value` ist das Thema der reinen Mehrwert-Mail dieses Monats — echter "
            . "Nutzen, der auch ohne Kauf funktioniert. "
            . "`why` ist die Saison-Begruendung in einem kurzen Satz.\n"
            . "- persona: die Absenderfigur. `rolle` wer schreibt, `ton` wie, "
            . "`story` zwei bis drei Saetze eigener Hintergrund, auf den sich die Mails "
            . "das Jahr ueber beziehen koennen. Erfinde KEINE Zahlen, Erfolge oder "
            . "Einkommensangaben.\n"
            . "- Keine Heils-, Gesundheits- oder Einkommensversprechen (UWG).\n\n"
            . "Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown:\n"
            . '{"name":"Name der Kampagne","tag":"kurz-slug",'
            . '"persona":{"rolle":"","ton":"","story":""},'
            . '"months":[{"m":1,"theme":"","value":"","why":"","offer":0}]}'
            . "\nGenau zwoelf Eintraege in months, m von 1 bis 12.";

        $user = "Angebote:\n";
        foreach ($links as $i => $l) {
            $user .= "\n[" . $i . "] " . ($l['title'] !== '' ? $l['title'] : $l['url']) . "\n"
                . mb_substr((string)$l['text'], 0, 900) . "\n";
        }
        if ($extra !== '') {
            $user .= "\nZusaetzliche Vorgabe des Nutzers:\n" . mb_substr($extra, 0, 600);
        }

        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.6, 4000);
        } catch (\Throwable $e) {
            error_log('[ArYearPlan] ai: ' . $e->getMessage());
            return null;
        }

        $d = self::parseJson((string)($res['content'] ?? ''));
        return is_array($d) ? $d : null;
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
