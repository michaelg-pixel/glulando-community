<?php
/**
 * ArYearImportService v1.0 (27.08.2026)
 *
 * Baut die Angebotsbibliothek einer Dauer-Kampagne auf: Links lesen,
 * einordnen, nach ar_year_offers schreiben.
 *
 * WARUM IM HINTERGRUND: hundert Seiten zu lesen dauert eine gute Minute,
 * die Einordnung noch einmal so lange. Kein Webserver haelt das durch, und
 * niemand starrt zwei Minuten auf einen Ladebalken. Der Auftrag steht in
 * ar_year_jobs, der Cron arbeitet ihn stueckweise ab — zwanzig Links je
 * Lauf. Faellt ein Lauf aus, geht es beim naechsten am Zeiger weiter statt
 * von vorn.
 *
 * WAS DIE KI JE ANGEBOT LIEFERT:
 *   topics    Schlagworte. Sie sind das Bindeglied zum Klickverhalten —
 *             wer auf "altersvorsorge" klickt, bekommt kuenftig alles mit
 *             diesem Schlagwort bevorzugt. Deshalb bewusst grob und
 *             wiederverwendbar statt fein und einmalig.
 *   months    Monate, in denen der Bedarf von selbst da ist.
 *   strength  Ertragserwartung 1..10. Startwert; Hermes schreibt ihn
 *             spaeter anhand der echten Klickzahlen fort.
 *   hook      Der Aufhaenger in einem Satz, Vorlage fuer die Texte.
 *
 * WARUM BUENDELWEISE EINGEORDNET WIRD: einzeln waeren es hundert Aufrufe.
 * Zwanzig Seitenauszuege passen zusammen ins Fenster, und die KI sieht
 * dabei verwandte Angebote nebeneinander — die Schlagworte werden dadurch
 * einheitlicher, was fuer die Interessenmessung entscheidend ist.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArYearImportService
{
    /** So viele Links je Cron-Lauf. Passt zu ArLinkReader::CHUNK. */
    private const STEP = 20;

    /**
     * Auftrag anlegen. Die Kampagne existiert zu diesem Zeitpunkt bereits
     * als Entwurf — ohne flow_id haetten die Angebote kein Zuhause.
     */
    public static function queue(int $flowId, int $wid, int $userId,
                                 array $urls, string $extra = ''): int
    {
        $urls = array_slice(array_values($urls), 0, ArLinkReader::MAX_LINKS);
        if ($flowId <= 0 || count($urls) < 2) return 0;
        try {
            return (int)Database::getInstance()->insert(
                "INSERT INTO ar_year_jobs (flow_id, webapp_id, user_id, kind, payload, total, status)
                 VALUES (?, ?, ?, 'import', ?, ?, 'queued')",
                [$flowId, $wid, $userId,
                 json_encode(['urls' => $urls, 'extra' => mb_substr($extra, 0, 600)],
                     JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                 count($urls)]
            );
        } catch (\Throwable $e) {
            error_log('[ArYearImport] queue: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Ein Stueck abarbeiten. Rueckgabe: wie viele Angebote entstanden sind.
     * Wird vom Cron je Lauf einmal aufgerufen.
     */
    public static function tick(): int
    {
        $db = Database::getInstance();
        $job = $db->queryOne(
            "SELECT * FROM ar_year_jobs
              WHERE kind = 'import' AND status IN ('queued','running')
              ORDER BY id ASC LIMIT 1"
        );
        if (!$job) return 0;

        // Belegen, damit zwei Laeufe nicht dasselbe Stueck lesen.
        $claim = $db->execute(
            "UPDATE ar_year_jobs SET status = 'running'
              WHERE id = ? AND status IN ('queued','running')
                AND updated_at <= DATE_SUB(NOW(), INTERVAL 2 MINUTE)",
            [(int)$job->id]
        );
        if ($claim !== 1 && (string)$job->status === 'running') return 0;
        if ($claim !== 1) {
            $db->execute("UPDATE ar_year_jobs SET status = 'running' WHERE id = ?", [(int)$job->id]);
        }

        $p    = json_decode((string)$job->payload, true) ?: [];
        $urls = is_array($p['urls'] ?? null) ? $p['urls'] : [];
        $pos  = (int)$job->cursor_pos;
        $slice = array_slice($urls, $pos, self::STEP);

        if (!$slice) {
            self::finish($job, 'done', 'Angebote stehen bereit.');
            return 0;
        }

        $n = 0;
        try {
            $pages = ArLinkReader::readMany($slice);
            $read  = array_values(array_filter($pages, static fn($x) => $x['ok'] && $x['text'] !== ''));
            if ($read) {
                $cls = self::classify((int)$job->webapp_id, $read, (string)($p['extra'] ?? ''));
                $n = self::store((int)$job->flow_id, (int)$job->webapp_id, $read, $cls);
                // Die Absenderfigur entsteht einmal, beim ersten Buendel.
                if ($pos === 0) self::savePersona((int)$job->flow_id, $cls);
            }
        } catch (\Throwable $e) {
            error_log('[ArYearImport] tick: ' . $e->getMessage());
        }

        $pos += count($slice);
        $done = $pos >= count($urls);
        $db->execute(
            "UPDATE ar_year_jobs SET cursor_pos = ?, status = ?, message = ? WHERE id = ?",
            [$pos, $done ? 'done' : 'queued',
             $pos . ' von ' . count($urls) . ' eingelesen', (int)$job->id]
        );

        // Sobald Angebote da sind, koennen die Texte entstehen.
        if ($done) ArYearMailService::queue((int)$job->flow_id, (int)$job->webapp_id, (int)$job->user_id);
        return $n;
    }

    // ────────────────────────────────────────────── Speichern

    private static function store(int $flowId, int $wid, array $pages, array $cls): int
    {
        $db = Database::getInstance();
        $items = is_array($cls['offers'] ?? null) ? $cls['offers'] : [];
        $byIdx = [];
        foreach ($items as $it) {
            if (is_array($it) && isset($it['i'])) $byIdx[(int)$it['i']] = $it;
        }

        $n = 0;
        foreach ($pages as $i => $pg) {
            $it = $byIdx[$i] ?? [];
            $topics = [];
            foreach ((is_array($it['topics'] ?? null) ? $it['topics'] : []) as $t) {
                $s = mb_strtolower(trim((string)$t));
                if ($s !== '') $topics[] = mb_substr($s, 0, 40);
                if (count($topics) >= 6) break;
            }
            $months = [];
            foreach ((is_array($it['months'] ?? null) ? $it['months'] : []) as $m) {
                $v = (int)$m;
                if ($v >= 1 && $v <= 12) $months[] = $v;
            }
            try {
                $db->execute(
                    "INSERT INTO ar_year_offers
                       (flow_id, webapp_id, url, title, topics, months, strength, hook,
                        product_id, source, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
                    [
                        $flowId, $wid,
                        mb_substr((string)$pg['url'], 0, 500),
                        mb_substr(trim((string)($it['title'] ?? $pg['title'])), 0, 140),
                        json_encode(array_values(array_unique($topics)), JSON_UNESCAPED_UNICODE),
                        json_encode(array_values(array_unique($months))),
                        max(1, min(10, (int)($it['strength'] ?? 5))),
                        mb_substr(trim((string)($it['hook'] ?? '')), 0, 200),
                        mb_substr((string)($pg['product']['id'] ?? ''), 0, 40),
                        mb_substr((string)($pg['product']['source'] ?? ''), 0, 10),
                    ]
                );
                $n++;
            } catch (\Throwable $e) {
                error_log('[ArYearImport] store: ' . $e->getMessage());
            }
        }
        return $n;
    }

    private static function savePersona(int $flowId, array $cls): void
    {
        $p = is_array($cls['persona'] ?? null) ? $cls['persona'] : [];
        if (!$p) return;
        try {
            Database::getInstance()->execute(
                "UPDATE ar_flows SET persona = ? WHERE id = ?",
                [json_encode([
                    'rolle' => mb_substr(trim((string)($p['rolle'] ?? '')), 0, 120),
                    'ton'   => mb_substr(trim((string)($p['ton'] ?? '')), 0, 120),
                    'story' => mb_substr(trim((string)($p['story'] ?? '')), 0, 400),
                ], JSON_UNESCAPED_UNICODE), $flowId]
            );
        } catch (\Throwable $e) {
            error_log('[ArYearImport] persona: ' . $e->getMessage());
        }
    }

    private static function finish(object $job, string $status, string $msg): void
    {
        try {
            Database::getInstance()->execute(
                "UPDATE ar_year_jobs SET status = ?, message = ? WHERE id = ?",
                [$status, mb_substr($msg, 0, 255), (int)$job->id]
            );
        } catch (\Throwable $e) {
            error_log('[ArYearImport] finish: ' . $e->getMessage());
        }
    }

    // ────────────────────────────────────────────── KI

    private static function classify(int $wid, array $pages, string $extra): array
    {
        $system = "Du ordnest Affiliate-Angebote fuer eine deutschsprachige "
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
            . "ZUSAETZLICH EINMAL persona: die Absenderfigur, die das ganze Jahr "
            . "schreibt. rolle wer, ton wie, story zwei bis drei Saetze Hintergrund.\n\n"
            . "VERBOTEN: erfundene Zahlen, Preise, Renditen, Erfolge oder Testimonials. "
            . "Keine Heils-, Gesundheits- oder Einkommensversprechen (UWG).\n\n"
            . "Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown:\n"
            . '{"persona":{"rolle":"","ton":"","story":""},'
            . '"offers":[{"i":0,"title":"","topics":[""],"months":[],"strength":5,"hook":""}]}'
            . "\nDas Feld i ist die Nummer aus der Liste. Gib zu JEDEM Angebot einen Eintrag.";

        $user = '';
        foreach ($pages as $i => $pg) {
            $user .= "[" . $i . "] " . ($pg['title'] !== '' ? $pg['title'] : $pg['url']) . "\n"
                . mb_substr((string)$pg['text'], 0, 700) . "\n\n";
        }
        if ($extra !== '') {
            $user .= "Zusaetzliche Vorgabe des Nutzers:\n" . mb_substr($extra, 0, 600);
        }

        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.4, 4000);
        } catch (\Throwable $e) {
            error_log('[ArYearImport] ai: ' . $e->getMessage());
            return [];
        }
        $d = self::parseJson((string)($res['content'] ?? ''));
        return is_array($d) ? $d : [];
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
