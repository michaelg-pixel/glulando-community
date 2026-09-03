<?php
/**
 * ArYearImportService v1.2 (03.09.2026)
 * v1.2: savePersona ueberschreibt die Kampagnen-Figur nicht mehr komplett.
 *       Stil und Stimme werden beim Anlegen in ar_flows.persona geschrieben,
 *       der Import lief kurz danach und hat sie mit seinen drei Feldern
 *       ueberbuegelt — die Wahl des Nutzers war weg, bevor die erste Mail
 *       entstand. Jetzt setzt JSON_SET nur rolle/ton/story und laesst alles
 *       andere im Objekt stehen.
 * v1.1: EHRLICHE ZAEHLUNG UND DUBLETTENSCHUTZ.
 *       • Die Meldung zaehlte bisher die VERSUCHTEN Links ("3 von 3
 *         eingelesen"), obwohl daraus ein einziges Angebot entstanden war.
 *         Jetzt steht dort, wie viele Angebote wirklich entstanden sind,
 *         wie viele Seiten nicht lesbar waren und wie viele doppelt.
 *       • Die nicht lesbaren Adressen landen samt Grund im Auftrag
 *         (payload.fails) — ohne die Liste weiss niemand, WELCHE Links
 *         nachzutragen waeren.
 *       • Dublettenschutz gegen Adresse UND Produktnummer.
 *       • Der Einordnungs-Prompt steht jetzt in ArYearClassifyPrompt.
 *
 * Baut die Angebotsbibliothek einer Dauer-Kampagne auf: Links lesen,
 * einordnen, nach ar_year_offers schreiben.
 *
 * WARUM IM HINTERGRUND: hundert Seiten zu lesen dauert eine gute Minute,
 * die Einordnung noch einmal so lange. Kein Webserver haelt das durch. Der
 * Auftrag steht in ar_year_jobs, der Cron arbeitet ihn stueckweise ab —
 * zwanzig Links je Lauf. Faellt ein Lauf aus, geht es beim naechsten am
 * Zeiger weiter statt von vorn.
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

    /** So viele Fehlschlaege werden im Auftrag festgehalten. */
    private const MAX_FAILS = 50;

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
        $dupes = 0;
        $fails = [];
        try {
            $pages = ArLinkReader::readMany($slice);
            $read  = [];
            foreach ($pages as $pg) {
                if (!empty($pg['ok']) && (string)$pg['text'] !== '') {
                    $read[] = $pg;
                } else {
                    $fails[] = [
                        'url'    => mb_substr((string)$pg['url'], 0, 300),
                        'reason' => mb_substr((string)($pg['reason'] ?? 'nicht lesbar'), 0, 80),
                    ];
                }
            }
            if ($read) {
                $cls = self::classify((int)$job->webapp_id, $read, (string)($p['extra'] ?? ''));
                $res = self::store((int)$job->flow_id, (int)$job->webapp_id, $read, $cls);
                $n     = $res['made'];
                $dupes = $res['dupes'];
                // Die Absenderfigur entsteht einmal, beim ersten Buendel.
                if ($pos === 0) self::savePersona((int)$job->flow_id, $cls);
            }
        } catch (\Throwable $e) {
            error_log('[ArYearImport] tick: ' . $e->getMessage());
        }

        $pos += count($slice);
        $done = $pos >= count($urls);

        $p['made']  = (int)($p['made'] ?? 0) + $n;
        $p['dupes'] = (int)($p['dupes'] ?? 0) + $dupes;
        $p['fails'] = array_slice(
            array_merge(is_array($p['fails'] ?? null) ? $p['fails'] : [], $fails),
            0, self::MAX_FAILS
        );

        $db->execute(
            "UPDATE ar_year_jobs SET cursor_pos = ?, status = ?, message = ?, payload = ?
              WHERE id = ?",
            [$pos, $done ? 'done' : 'queued', self::summary($p, $pos),
             json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int)$job->id]
        );

        // Sobald Angebote da sind, koennen die Texte entstehen.
        if ($done) ArYearMailService::queue((int)$job->flow_id, (int)$job->webapp_id, (int)$job->user_id);
        return $n;
    }

    // ────────────────────────────────────────────── Speichern

    /**
     * Angebote schreiben — ohne Dubletten.
     *
     * Der Bestand wird EINMAL vorab geholt und im Speicher fortgeschrieben,
     * statt je Zeile eine Abfrage zu stellen: bei zwanzig Seiten waeren das
     * vierzig zusaetzliche Abfragen fuer eine Pruefung, die eine genuegt.
     *
     * @return array{made:int,dupes:int}
     */
    private static function store(int $flowId, int $wid, array $pages, array $cls): array
    {
        $db = Database::getInstance();
        $items = is_array($cls['offers'] ?? null) ? $cls['offers'] : [];
        $byIdx = [];
        foreach ($items as $it) {
            if (is_array($it) && isset($it['i'])) $byIdx[(int)$it['i']] = $it;
        }

        $haveUrl = [];
        $havePid = [];
        foreach ($db->query(
            "SELECT url, product_id FROM ar_year_offers WHERE flow_id = ?", [$flowId]) ?: [] as $r) {
            $haveUrl[(string)$r->url] = true;
            $pid = trim((string)($r->product_id ?? ''));
            if ($pid !== '') $havePid[$pid] = true;
        }

        $made = 0;
        $dupes = 0;
        foreach ($pages as $i => $pg) {
            $url = mb_substr((string)$pg['url'], 0, 500);
            $pid = mb_substr((string)($pg['product']['id'] ?? ''), 0, 40);

            // Zwei Promolinks auf dasselbe Produkt sind EIN Angebot. Ohne
            // Produktnummer bleibt nur der Adressvergleich — ein stiller
            // Ausschluss waere dort schlimmer als ein Angebot zu viel.
            if (isset($haveUrl[$url]) || ($pid !== '' && isset($havePid[$pid]))) {
                $dupes++;
                continue;
            }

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
                        $flowId, $wid, $url,
                        mb_substr(trim((string)($it['title'] ?? $pg['title'])), 0, 140),
                        json_encode(array_values(array_unique($topics)), JSON_UNESCAPED_UNICODE),
                        json_encode(array_values(array_unique($months))),
                        max(1, min(10, (int)($it['strength'] ?? 5))),
                        mb_substr(trim((string)($it['hook'] ?? '')), 0, 200),
                        $pid,
                        mb_substr((string)($pg['product']['source'] ?? ''), 0, 10),
                    ]
                );
                $haveUrl[$url] = true;
                if ($pid !== '') $havePid[$pid] = true;
                $made++;
            } catch (\Throwable $e) {
                error_log('[ArYearImport] store: ' . $e->getMessage());
            }
        }
        return ['made' => $made, 'dupes' => $dupes];
    }

    /** Was im Fortschritt steht. Zaehlt Angebote, nicht Versuche. */
    private static function summary(array $p, int $pos): string
    {
        $made = (int)($p['made'] ?? 0);
        $out  = $made . ($made === 1 ? ' Angebot' : ' Angebote') . ' aus ' . $pos . ' Links';
        $nf = count(is_array($p['fails'] ?? null) ? $p['fails'] : []);
        if ($nf)  $out .= ', ' . $nf . ' Seite' . ($nf === 1 ? '' : 'n') . ' nicht lesbar';
        $nd = (int)($p['dupes'] ?? 0);
        if ($nd)  $out .= ', ' . $nd . ' doppelt';
        return mb_substr($out, 0, 255);
    }

    /**
     * Absenderfigur festhalten.
     *
     * JSON_SET statt Ueberschreiben: in persona stehen bereits Stil und
     * Stimme, die der Nutzer beim Anlegen gewaehlt hat. Ein vollstaendiges
     * UPDATE haette sie geloescht, und die Kampagne haette danach still im
     * Standardstil geschrieben — ohne dass jemand den Grund gesehen haette.
     */
    private static function savePersona(int $flowId, array $cls): void
    {
        $p = is_array($cls['persona'] ?? null) ? $cls['persona'] : [];
        if (!$p) return;
        try {
            Database::getInstance()->execute(
                "UPDATE ar_flows
                    SET persona = JSON_SET(
                          IF(persona IS NULL, JSON_OBJECT(), persona),
                          '$.rolle', ?, '$.ton', ?, '$.story', ?)
                  WHERE id = ?",
                [
                    mb_substr(trim((string)($p['rolle'] ?? '')), 0, 120),
                    mb_substr(trim((string)($p['ton'] ?? '')), 0, 120),
                    mb_substr(trim((string)($p['story'] ?? '')), 0, 400),
                    $flowId,
                ]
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
            $res = $ai->chat(ArYearClassifyPrompt::system(),
                [['role' => 'user', 'content' => $user]],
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
