<?php
/**
 * ArRaffleService v1.0 (25.09.2026)
 *
 * Gewinnspiele des Autoresponders: anlegen, Teilnehmer zaehlen, auslosen.
 *
 * TEILNEHMER = bestaetigte Kontakte (status = 'confirmed') mit dem Tag des
 * Gewinnspiels, vergeben bis zum Teilnahmeschluss. Unbestaetigte zaehlen
 * nicht — die Teilnahmebedingungen machen den DOI zur Voraussetzung, und
 * genau das muss die Ziehung spiegeln.
 *
 * NACHWEISBARE ZIEHUNG. Gespeichert werden:
 *   - pool_ids  die Kontakt-Ids aller Teilnehmer, aufsteigend sortiert
 *   - pool_hash SHA-256 ueber diese Liste
 *   - seed      32 Zufallsbytes (random_bytes, kryptografisch)
 * Gewinner = die Ids mit dem kleinsten HMAC-SHA256(id, seed). Aus Liste und
 * Seed laesst sich die Ziehung jederzeit nachrechnen (verifyDraw) — ohne
 * dass jemand vorher wissen konnte, wer gewinnt. Kein ORDER BY RAND():
 * das waere weder nachvollziehbar noch beweisbar.
 *
 * ZIEHUNG GENAU EINMAL. Der Status springt atomar von 'open' auf 'drawing';
 * ein zweiter paralleler Klick bekommt 0 Zeilen und bricht ab.
 *
 * GEWINNER-TAG. Gewinner bekommen den Tag "gewinner-<tag des Gewinnspiels>".
 * Eine Kampagne mit Start "Tag wird vergeben" kann damit die
 * Gewinnbenachrichtigung automatisch schicken.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArRaffleService
{
    public const MAX_WINNERS = 20;

    /** Obergrenze fuer den gespeicherten Pool — MEDIUMTEXT reicht fuer ein Vielfaches. */
    private const MAX_POOL = 200000;

    /** @return array Liste der Gewinnspiele mit aktueller Teilnehmerzahl */
    public static function listFor(int $wid): array
    {
        $rows = Database::getInstance()->query(
            "SELECT id, title, prize, tag_key, ends_at, winners, status, pool_size, drawn_at, created_at
               FROM ar_raffles WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 200",
            [$wid]
        );
        $out = [];
        foreach ($rows as $r) {
            $open = (string)$r->status === 'open';
            $out[] = [
                'id'           => (int)$r->id,
                'title'        => (string)$r->title,
                'prize'        => (string)$r->prize,
                'tag'          => (string)$r->tag_key,
                'ends_at'      => self::toLocal($r->ends_at),
                'winners'      => (int)$r->winners,
                'status'       => (string)$r->status,
                // Offene zaehlen live, gezogene zeigen den eingefrorenen Stand.
                'participants' => $open
                    ? self::countPool($wid, (string)$r->tag_key, $r->ends_at)
                    : (int)$r->pool_size,
                'drawn_at'     => $r->drawn_at,
                'created_at'   => $r->created_at,
            ];
        }
        return $out;
    }

    /**
     * @return array ['ok'=>bool, 'id'=>int, 'msg'=>string]
     */
    public static function create(int $wid, array $d): array
    {
        $title = self::clean((string)($d['title'] ?? ''), 160);
        $prize = self::clean((string)($d['prize'] ?? ''), 200);
        $tag   = TagService::normalizeKey((string)($d['tag'] ?? ''));
        $win   = max(1, min(self::MAX_WINNERS, (int)($d['winners'] ?? 1)));
        $ends  = self::parseDate((string)($d['ends_at'] ?? ''));

        if ($title === '') return ['ok' => false, 'id' => 0, 'msg' => 'Bitte einen Titel angeben.'];
        if ($tag === '')   return ['ok' => false, 'id' => 0, 'msg' => 'Bitte den Teilnahme-Tag angeben.'];
        if (($d['ends_at'] ?? '') !== '' && $ends === null) {
            return ['ok' => false, 'id' => 0, 'msg' => 'Teilnahmeschluss ungültig (Format JJJJ-MM-TT HH:MM).'];
        }

        $id = Database::getInstance()->insert(
            "INSERT INTO ar_raffles (webapp_id, title, prize, tag_key, ends_at, winners, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 'open', NOW(), NOW())",
            [$wid, $title, $prize, $tag, $ends, $win]
        );
        return ['ok' => $id > 0, 'id' => $id, 'msg' => $id > 0 ? 'Gewinnspiel angelegt.' : 'Anlegen fehlgeschlagen.'];
    }

    /** Einzelnes Gewinnspiel samt Gewinnern und Nachweis. Null = gehoert nicht zum Konto. */
    public static function detail(int $wid, int $id): ?array
    {
        $db = Database::getInstance();
        $r = $db->queryOne(
            "SELECT id, title, prize, tag_key, ends_at, winners, status, pool_size, pool_hash, seed,
                    drawn_at, created_at
               FROM ar_raffles WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$id, $wid]
        );
        if (!$r) return null;

        $win = $db->query(
            "SELECT w.rank_no, w.contact_id, w.email, c.name
               FROM ar_raffle_winners w
               LEFT JOIN contacts c ON c.id = w.contact_id AND c.webapp_id = w.webapp_id
              WHERE w.raffle_id = ? AND w.webapp_id = ? ORDER BY w.rank_no ASC",
            [$id, $wid]
        );

        return [
            'id'           => (int)$r->id,
            'title'        => (string)$r->title,
            'prize'        => (string)$r->prize,
            'tag'          => (string)$r->tag_key,
            'ends_at'      => self::toLocal($r->ends_at),
            'winners'      => (int)$r->winners,
            'status'       => (string)$r->status,
            'participants' => (string)$r->status === 'open'
                ? self::countPool($wid, (string)$r->tag_key, $r->ends_at) : (int)$r->pool_size,
            'drawn_at'     => $r->drawn_at,
            'proof'        => (string)$r->status === 'drawn'
                ? ['pool_size' => (int)$r->pool_size, 'pool_hash' => (string)$r->pool_hash,
                   'seed' => (string)$r->seed, 'method' => 'HMAC-SHA256(contact_id, seed), kleinste Werte gewinnen']
                : null,
            'winner_list'  => array_map(static fn($w) => [
                'rank'       => (int)$w->rank_no,
                'contact_id' => (int)$w->contact_id,
                'email'      => (string)$w->email,
                'name'       => (string)($w->name ?? ''),
            ], $win),
        ];
    }

    /**
     * Auslosen.
     *
     * @return array ['ok'=>bool, 'msg'=>string]
     */
    public static function draw(int $wid, int $id): array
    {
        $db = Database::getInstance();
        $r = $db->queryOne(
            "SELECT id, tag_key, ends_at, winners, status FROM ar_raffles WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$id, $wid]
        );
        if (!$r) return ['ok' => false, 'msg' => 'Gewinnspiel nicht gefunden.'];
        if ((string)$r->status !== 'open') return ['ok' => false, 'msg' => 'Dieses Gewinnspiel ist bereits ausgelost.'];
        // Vergleich in SQL: ends_at liegt in Datenbankzeit (UTC), siehe parseDate().
        $early = $db->queryOne(
            "SELECT 1 AS x FROM ar_raffles WHERE id = ? AND ends_at IS NOT NULL AND ends_at > NOW() LIMIT 1", [$id]
        );
        if ($early) {
            return ['ok' => false, 'msg' => 'Der Teilnahmeschluss ist noch nicht erreicht.'];
        }

        // Atomar sperren — ein zweiter Klick bekommt 0 Zeilen.
        $claim = $db->execute(
            "UPDATE ar_raffles SET status = 'drawing', updated_at = NOW()
              WHERE id = ? AND webapp_id = ? AND status = 'open'",
            [$id, $wid]
        );
        if ($claim !== 1) return ['ok' => false, 'msg' => 'Die Ziehung läuft bereits.'];

        try {
            $pool = self::poolIds($wid, (string)$r->tag_key, $r->ends_at);
            if (!$pool) {
                self::release($id, $wid);
                return ['ok' => false, 'msg' => 'Keine bestätigten Teilnehmer vorhanden.'];
            }
            if (count($pool) > self::MAX_POOL) {
                self::release($id, $wid);
                return ['ok' => false, 'msg' => 'Zu viele Teilnehmer für eine Ziehung (max. ' . self::MAX_POOL . ').'];
            }

            $seed    = bin2hex(random_bytes(32));
            $list    = implode(',', $pool);
            $winners = self::pick($pool, $seed, (int)$r->winners);

            $db->beginTransaction();
            $rank = 0;
            foreach ($winners as $cid) {
                $c = $db->queryOne("SELECT email FROM contacts WHERE id = ? AND webapp_id = ? LIMIT 1", [$cid, $wid]);
                $db->execute(
                    "INSERT INTO ar_raffle_winners (raffle_id, webapp_id, contact_id, email, rank_no, created_at)
                     VALUES (?, ?, ?, ?, ?, NOW())",
                    [$id, $wid, $cid, (string)($c->email ?? ''), ++$rank]
                );
            }
            $db->execute(
                "UPDATE ar_raffles SET status = 'drawn', pool_size = ?, pool_hash = ?, pool_ids = ?, seed = ?,
                        drawn_at = NOW(), updated_at = NOW()
                  WHERE id = ? AND webapp_id = ?",
                [count($pool), hash('sha256', $list), $list, $seed, $id, $wid]
            );
            $db->commit();
        } catch (\Throwable $e) {
            try { Database::getInstance()->rollBack(); } catch (\Throwable $x) { /* keine Transaktion offen */ }
            self::release($id, $wid);
            error_log('[ArRaffle] draw #' . $id . ': ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Ziehung fehlgeschlagen — es wurde nichts gespeichert.'];
        }

        // Gewinner-Tag erst nach dem Commit: ein Fehler hier darf die
        // gueltige Ziehung nicht zuruecknehmen.
        self::tagWinners($wid, (string)$r->tag_key, $winners);

        return ['ok' => true, 'msg' => count($winners) . ' Gewinner gezogen aus ' . count($pool) . ' Teilnehmern.'];
    }

    /** Nur offene Gewinnspiele loeschen — ein gezogenes ist Nachweis und bleibt. */
    public static function delete(int $wid, int $id): array
    {
        $n = Database::getInstance()->execute(
            "DELETE FROM ar_raffles WHERE id = ? AND webapp_id = ? AND status = 'open'", [$id, $wid]
        );
        return $n === 1
            ? ['ok' => true, 'msg' => 'Gewinnspiel gelöscht.']
            : ['ok' => false, 'msg' => 'Nur offene Gewinnspiele lassen sich löschen.'];
    }

    /**
     * Ziehung nachrechnen. Gibt true zurueck, wenn gespeicherter Pool, Hash,
     * Seed und Gewinner zusammenpassen.
     */
    public static function verifyDraw(int $wid, int $id): bool
    {
        $db = Database::getInstance();
        $r = $db->queryOne(
            "SELECT winners, pool_ids, pool_hash, seed FROM ar_raffles
              WHERE id = ? AND webapp_id = ? AND status = 'drawn' LIMIT 1", [$id, $wid]
        );
        if (!$r || (string)$r->pool_ids === '') return false;
        if (!hash_equals((string)$r->pool_hash, hash('sha256', (string)$r->pool_ids))) return false;

        $pool = array_map('intval', explode(',', (string)$r->pool_ids));
        $want = self::pick($pool, (string)$r->seed, (int)$r->winners);
        $have = array_map(static fn($w) => (int)$w->contact_id, $db->query(
            "SELECT contact_id FROM ar_raffle_winners WHERE raffle_id = ? AND webapp_id = ? ORDER BY rank_no ASC",
            [$id, $wid]
        ));
        return $want === $have;
    }

    // ────────────────────────────────────────────── intern

    /** Gewinner = kleinste HMAC-Werte. Deterministisch aus Pool + Seed. */
    private static function pick(array $pool, string $seed, int $n): array
    {
        $scored = [];
        foreach ($pool as $cid) $scored[(int)$cid] = hash_hmac('sha256', (string)(int)$cid, $seed);
        asort($scored, SORT_STRING);
        return array_slice(array_keys($scored), 0, max(1, $n));
    }

    private static function poolSql(?string $endsAt): string
    {
        return "FROM contacts c
                  JOIN contact_tag_assignments a ON a.contact_id = c.id
                  JOIN contact_tags t ON t.id = a.tag_id AND t.webapp_id = c.webapp_id AND t.tag_key = ?
                 WHERE c.webapp_id = ? AND c.status = 'confirmed'"
            . ($endsAt !== null ? " AND a.created_at <= ?" : '');
    }

    private static function poolIds(int $wid, string $tag, ?string $endsAt): array
    {
        $par = [$tag, $wid];
        if ($endsAt !== null) $par[] = $endsAt;
        $rows = Database::getInstance()->query(
            "SELECT DISTINCT c.id " . self::poolSql($endsAt) . " ORDER BY c.id ASC", $par
        );
        return array_map(static fn($x) => (int)$x->id, $rows);
    }

    private static function countPool(int $wid, string $tag, ?string $endsAt): int
    {
        $par = [$tag, $wid];
        if ($endsAt !== null) $par[] = $endsAt;
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT COUNT(DISTINCT c.id) AS n " . self::poolSql($endsAt), $par
            );
            return $r ? (int)$r->n : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private static function tagWinners(int $wid, string $tag, array $winners): void
    {
        $key = TagService::normalizeKey(mb_substr('gewinner-' . $tag, 0, 60));
        if ($key === '') return;
        try {
            $tid = TagService::ensureTag($wid, $key);
            if (!$tid) return;
            $db = Database::getInstance();
            foreach ($winners as $cid) {
                $db->execute(
                    "INSERT IGNORE INTO contact_tag_assignments (tag_id, contact_id, webapp_id, source, created_at)
                     VALUES (?, ?, ?, 'raffle', NOW())",
                    [$tid, (int)$cid, $wid]
                );
                ArFlowRunnerService::onTagAdded((int)$cid, $wid, $key);
            }
        } catch (\Throwable $e) {
            error_log('[ArRaffle] tagWinners: ' . $e->getMessage());
        }
    }

    private static function release(int $id, int $wid): void
    {
        try {
            Database::getInstance()->execute(
                "UPDATE ar_raffles SET status = 'open', updated_at = NOW()
                  WHERE id = ? AND webapp_id = ? AND status = 'drawing'", [$id, $wid]
            );
        } catch (\Throwable $e) {
            error_log('[ArRaffle] release: ' . $e->getMessage());
        }
    }

    private static function clean(string $s, int $max): string
    {
        $s = trim(strip_tags($s));
        $s = preg_replace('/\s+/u', ' ', $s) ?? '';
        return mb_substr($s, 0, $max);
    }

    /**
     * Eingabe in Berliner Zeit ("JJJJ-MM-TT HH:MM" oder datetime-local),
     * gespeichert in UTC — die Datenbank laeuft auf UTC, und created_at der
     * Tag-Zuordnung wird mit NOW() geschrieben. Ohne Umrechnung laege der
     * Teilnahmeschluss zwei Stunden daneben.
     */
    private static function parseDate(string $s): ?string
    {
        $s = trim(str_replace('T', ' ', $s));
        if ($s === '') return null;
        $d = \DateTime::createFromFormat('!Y-m-d H:i', substr($s, 0, 16), new \DateTimeZone('Europe/Berlin'));
        if (!$d) return null;
        $d->setTimezone(new \DateTimeZone('UTC'));
        return $d->format('Y-m-d H:i:s');
    }

    /** UTC aus der Datenbank -> Berliner Zeit fuer die Anzeige. */
    private static function toLocal($utc): ?string
    {
        if ($utc === null || $utc === '') return null;
        try {
            $d = new \DateTime((string)$utc, new \DateTimeZone('UTC'));
            $d->setTimezone(new \DateTimeZone('Europe/Berlin'));
            return $d->format('Y-m-d H:i');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
