<?php
/**
 * ArImportService v1.0 (27.08.2026)
 *
 * Listenimport fuer den Autoresponder. Der Import laeuft IMMER ueber eine
 * Zwischenstufe (ar_import_rows) — nichts wird ungeprueft nach `contacts`
 * geschrieben. Grund: eine einzige schlechte Liste kann die Zustellbarkeit
 * einer Domain fuer Monate beschaedigen. Die Pruefung soll deshalb VOR dem
 * Schreiben sichtbar sein, nicht danach als Bounce-Statistik.
 *
 * ARBEITSWEISE IN HAEPPCHEN: pruefen und uebernehmen laufen in Bloecken von
 * 500 Zeilen. Die Oberflaeche ruft so lange auf, bis nichts mehr offen ist.
 * Bei 25.000 Adressen waere ein einzelner Durchlauf sonst laengst in einen
 * Zeitablauf gelaufen.
 *
 * MX-PRUEFUNG JE DOMAIN, NICHT JE ADRESSE: 25.000 Adressen haben typisch
 * unter 2.000 verschiedene Domains. Das Ergebnis liegt 30 Tage in
 * ar_domain_mx. Ohne diesen Zwischenspeicher waeren es 25.000 DNS-Abfragen.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class ArImportService
{
    public const BATCH = 500;

    /** Wie lange ein MX-Ergebnis gilt (Tage). */
    private const MX_TTL = 30;

    /** Sammeladressen — echte Postfaecher, aber selten Einzelpersonen. */
    private const ROLE = ['info', 'kontakt', 'office', 'admin', 'webmaster', 'support',
                          'noreply', 'no-reply', 'postmaster', 'abuse', 'sales', 'mail'];

    /** Wegwerfadressen — bouncen frueher oder spaeter zuverlaessig. */
    private const DISPOSABLE = ['mailinator.com', 'trashmail.com', 'wegwerfmail.de',
                                'guerrillamail.com', '10minutemail.com', 'yopmail.com',
                                'tempmail.com', 'sharklasers.com', 'byom.de'];

    /** Haeufige Vertipper. Wert = wahrscheinlich gemeinte Domain. */
    private const TYPO = [
        'gmail.de' => 'gmail.com', 'gmail.con' => 'gmail.com', 'gmial.com' => 'gmail.com',
        'gmai.com' => 'gmail.com', 'gmx.d' => 'gmx.de', 'web.d' => 'web.de',
        'hotmial.com' => 'hotmail.com', 'yahoo.de.com' => 'yahoo.de', 't-onlie.de' => 't-online.de',
    ];

    // ─────────────────────────────────────────── Zeilen aufnehmen

    /**
     * Haengt einen Block Rohzeilen an den Auftrag an.
     * Erwartet je Eintrag ['email' => ..., 'name' => ...].
     * Gibt die Zahl der tatsaechlich gespeicherten Zeilen zurueck.
     */
    public static function addRows(int $importId, array $rows): int
    {
        $vals = [];
        $args = [];
        foreach ($rows as $r) {
            $mail = self::normalize((string)($r['email'] ?? ''));
            if ($mail === '') continue;
            $name = trim((string)($r['name'] ?? ''));
            $vals[] = '(?,?,?)';
            $args[] = $importId;
            $args[] = mb_substr($mail, 0, 190);
            $args[] = $name !== '' ? mb_substr($name, 0, 150) : null;
        }
        if (!$vals) return 0;

        $db = Database::getInstance();
        $db->execute(
            'INSERT INTO ar_import_rows (import_id, email, name) VALUES ' . implode(',', $vals),
            $args
        );
        $n = count($vals);
        $db->execute('UPDATE ar_imports SET rows_total = rows_total + ? WHERE id = ?', [$n, $importId]);
        return $n;
    }

    // ─────────────────────────────────────────── Pruefen

    /**
     * Prueft den naechsten Block. Rueckgabe: ['done' => bool, 'checked' => int].
     * `done` ist true, sobald keine ungeprueften Zeilen mehr offen sind.
     */
    public static function check(int $importId, int $webappId): array
    {
        $db = Database::getInstance();
        $limit = self::BATCH;

        $rows = $db->query(
            "SELECT id, email FROM ar_import_rows
              WHERE import_id = ? AND verdict = 'new' ORDER BY id LIMIT {$limit}",
            [$importId]
        );
        if (!$rows) {
            $db->execute("UPDATE ar_imports SET status = 'checked' WHERE id = ? AND status <> 'done'", [$importId]);
            return ['done' => true, 'checked' => 0];
        }

        $mails = [];
        foreach ($rows as $r) $mails[] = (string)$r->email;

        $known    = self::lookupExisting($webappId, $mails);
        $blocked  = self::lookupSuppression($mails);
        $seen     = self::lookupSeen($importId, $mails);
        $mx       = self::mxMap($mails);

        // Nach Urteil und Grund buendeln — ein UPDATE je Gruppe statt je Zeile.
        $groups = [];
        $seenNow = [];
        foreach ($rows as $r) {
            $mail = (string)$r->email;
            [$v, $reason] = self::judge($mail, $known, $blocked, $seen, $seenNow, $mx);
            $seenNow[$mail] = true;
            $groups[$v . '|' . $reason][] = (int)$r->id;
        }

        $count = ['valid' => 0, 'risky' => 0, 'invalid' => 0, 'duplicate' => 0, 'suppressed' => 0];
        foreach ($groups as $key => $ids) {
            [$v, $reason] = explode('|', $key, 2);
            $in = implode(',', array_map('intval', $ids));
            $db->execute(
                "UPDATE ar_import_rows SET verdict = ?, reason = ? WHERE id IN ({$in})",
                [$v, $reason !== '' ? $reason : null]
            );
            if (isset($count[$v])) $count[$v] += count($ids);
        }

        $db->execute(
            "UPDATE ar_imports
                SET status = 'checking',
                    rows_checked    = rows_checked + ?,
                    rows_valid      = rows_valid + ?,
                    rows_risky      = rows_risky + ?,
                    rows_invalid    = rows_invalid + ?,
                    rows_duplicate  = rows_duplicate + ?,
                    rows_suppressed = rows_suppressed + ?
              WHERE id = ?",
            [count($rows), $count['valid'], $count['risky'], $count['invalid'],
             $count['duplicate'], $count['suppressed'], $importId]
        );

        return ['done' => count($rows) < $limit, 'checked' => count($rows)];
    }

    /** Reihenfolge ist bewusst: Syntax vor Sperre vor Dublette vor Auffaelligkeit. */
    private static function judge(string $mail, array $known, array $blocked,
                                  array $seen, array $seenNow, array $mx): array
    {
        if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) return ['invalid', 'syntax'];

        $at = strrpos($mail, '@');
        $domain = substr($mail, $at + 1);
        $local  = substr($mail, 0, $at);

        if (isset(self::TYPO[$domain]))            return ['invalid', 'tippfehler'];
        if (empty($mx[$domain]))                   return ['invalid', 'kein_mx'];
        if (isset($blocked[$mail]))                return ['suppressed', (string)$blocked[$mail]];
        if (isset($known[$mail]))                  return ['duplicate', 'vorhanden'];
        if (isset($seen[$mail]) || isset($seenNow[$mail])) return ['duplicate', 'doppelt_in_datei'];
        if (in_array($domain, self::DISPOSABLE, true)) return ['risky', 'wegwerfadresse'];
        if (in_array(strtolower($local), self::ROLE, true)) return ['risky', 'sammeladresse'];

        return ['valid', ''];
    }

    // ─────────────────────────────────────────── Nachschlagen

    private static function lookupExisting(int $webappId, array $mails): array
    {
        return self::mapOf(
            'SELECT email FROM contacts WHERE webapp_id = ? AND email IN (%s)',
            array_merge([$webappId], $mails), count($mails), 'email'
        );
    }

    private static function lookupSuppression(array $mails): array
    {
        $db = Database::getInstance();
        $ph = implode(',', array_fill(0, count($mails), '?'));
        $out = [];
        try {
            $rows = $db->query("SELECT email, reason FROM mail_suppression WHERE email IN ({$ph})", $mails);
            foreach ($rows as $r) $out[strtolower((string)$r->email)] = (string)$r->reason;
        } catch (\Throwable $e) {
            error_log('[ArImport] suppression: ' . $e->getMessage());
        }
        return $out;
    }

    /** Adressen, die in einem frueheren Block derselben Datei schon vorkamen. */
    private static function lookupSeen(int $importId, array $mails): array
    {
        return self::mapOf(
            "SELECT email FROM ar_import_rows WHERE import_id = ? AND verdict <> 'new' AND email IN (%s)",
            array_merge([$importId], $mails), count($mails), 'email'
        );
    }

    private static function mapOf(string $sql, array $args, int $n, string $col): array
    {
        $ph = implode(',', array_fill(0, $n, '?'));
        $out = [];
        try {
            $rows = Database::getInstance()->query(sprintf($sql, $ph), $args);
            foreach ($rows as $r) $out[strtolower((string)$r->$col)] = true;
        } catch (\Throwable $e) {
            error_log('[ArImport] lookup: ' . $e->getMessage());
        }
        return $out;
    }

    // ─────────────────────────────────────────── MX

    /** domain => bool. Frische Treffer aus der Tabelle, Rest per DNS. */
    private static function mxMap(array $mails): array
    {
        $domains = [];
        foreach ($mails as $m) {
            $at = strrpos($m, '@');
            if ($at !== false) $domains[substr($m, $at + 1)] = true;
        }
        $domains = array_keys($domains);
        if (!$domains) return [];

        $db  = Database::getInstance();
        $ph  = implode(',', array_fill(0, count($domains), '?'));
        $out = [];
        try {
            $rows = $db->query(
                "SELECT domain, has_mx FROM ar_domain_mx
                  WHERE domain IN ({$ph}) AND checked_at > (UTC_TIMESTAMP() - INTERVAL " . self::MX_TTL . " DAY)",
                $domains
            );
            foreach ($rows as $r) $out[(string)$r->domain] = ((int)$r->has_mx === 1);
        } catch (\Throwable $e) {
            error_log('[ArImport] mx cache: ' . $e->getMessage());
        }

        foreach ($domains as $d) {
            if (array_key_exists($d, $out)) continue;
            $ok = false;
            try {
                $ok = checkdnsrr($d, 'MX') || checkdnsrr($d, 'A');
            } catch (\Throwable $e) {
                $ok = true; // DNS-Stoerung darf keine gueltige Adresse verwerfen.
            }
            $out[$d] = $ok;
            try {
                $db->execute(
                    'INSERT INTO ar_domain_mx (domain, has_mx, checked_at) VALUES (?,?,UTC_TIMESTAMP())
                     ON DUPLICATE KEY UPDATE has_mx = VALUES(has_mx), checked_at = UTC_TIMESTAMP()',
                    [mb_substr($d, 0, 190), $ok ? 1 : 0]
                );
            } catch (\Throwable $e) {
                error_log('[ArImport] mx save: ' . $e->getMessage());
            }
        }
        return $out;
    }

    // ─────────────────────────────────────────── Uebernehmen

    /**
     * Schreibt den naechsten Block nach `contacts`.
     * `doi`    → status pending, ohne Einwilligungsnachweis. Der Kontakt bekommt
     *            spaeter eine Bestaetigungsmail und zaehlt bis dahin nicht als
     *            versandfaehig.
     * `direct` → status confirmed mit consent_proof 'legacy'. Der Nachweis der
     *            Einwilligung liegt beim Kunden; Herkunft und IP werden im
     *            Auftrag protokolliert.
     */
    public static function commit(int $importId, int $webappId, object $job): array
    {
        $db    = Database::getInstance();
        $limit = self::BATCH;
        $risky = ((int)$job->include_risky === 1) ? "'valid','risky'" : "'valid'";

        $rows = $db->query(
            "SELECT id, email, name FROM ar_import_rows
              WHERE import_id = ? AND imported = 0 AND verdict IN ({$risky})
              ORDER BY id LIMIT {$limit}",
            [$importId]
        );
        if (!$rows) {
            $db->execute("UPDATE ar_imports SET status = 'done' WHERE id = ?", [$importId]);
            return ['done' => true, 'written' => 0];
        }

        $direct = ((string)$job->mode === 'direct');
        $status = $direct ? 'confirmed' : 'pending';
        $proof  = $direct ? 'legacy' : null;
        $detail = 'import:' . $importId;
        $ip     = $job->consent_ip !== null ? (string)$job->consent_ip : null;

        $vals = [];
        $args = [];
        $ids  = [];
        foreach ($rows as $r) {
            $ids[]  = (int)$r->id;
            $vals[] = '(?,?,?,?,?,' . ($direct ? 'UTC_TIMESTAMP()' : 'NULL') . ',?,?,?)';
            $args[] = $webappId;
            $args[] = (string)$r->email;
            $args[] = $r->name !== null ? (string)$r->name : null;
            $args[] = $status;
            $args[] = $proof;
            $args[] = $ip;
            $args[] = 'import';
            $args[] = $detail;
        }

        $written = 0;
        try {
            $written = $db->execute(
                'INSERT INTO contacts (webapp_id, email, name, status, consent_proof, consent_at,
                                       consent_ip, source, source_detail)
                 VALUES ' . implode(',', $vals) . '
                 ON DUPLICATE KEY UPDATE contacts.id = contacts.id',
                $args
            );
        } catch (\Throwable $e) {
            error_log('[ArImport] commit: ' . $e->getMessage());
            $db->execute("UPDATE ar_imports SET status = 'failed' WHERE id = ?", [$importId]);
            return ['done' => true, 'written' => 0, 'error' => true];
        }

        $in = implode(',', $ids);
        $db->execute("UPDATE ar_import_rows SET imported = 1 WHERE id IN ({$in})");
        $db->execute(
            "UPDATE ar_imports SET status = 'importing', imported = imported + ? WHERE id = ?",
            [count($ids), $importId]
        );

        return ['done' => count($rows) < $limit, 'written' => count($ids)];
    }

    private static function normalize(string $email): string
    {
        $e = trim(strtolower($email));
        $e = trim($e, "\"'<>,; \t\r\n");
        return $e;
    }
}
