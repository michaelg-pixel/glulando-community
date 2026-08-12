<?php
/**
 * glulando.de — WlcImportService v1.1 (12.08.2026)
 *
 * CSV-Leads in eine Workshop-Lead-Kampagne einlesen.
 *
 * DER EIGENTLICHE ZWECK ist nicht das Einlesen, sondern das AUSSORTIEREN.
 * Fuenf Gruppen duerfen die Sequenz nicht bekommen:
 *   1) wer sich fuer dieses Webinar bereits angemeldet hat  -> waere peinlich
 *      und wuerde den laufenden Workshop-Funnel (wsf_*) ueberlagern
 *   2) mail_suppression (Hard Bounce, blockiert, Spam-Beschwerde, ungueltig)
 *   3) email_unsubscribes (abgemeldet)
 *   4) Dubletten und syntaktisch kaputte Adressen
 *   5) Adressen auf reservierten Domains (v1.1, siehe unten)
 *
 * Ohne 2) und 3) wuerde jeder Import die Sperrliste umgehen — MailService
 * blockt zwar spaeter beim Versand, aber dann steht der Lead bereits als
 * Empfaenger in der Statistik und erzeugt bei jedem Lauf einen Fehlversuch.
 *
 * v1.1: + Filter gegen reservierte Domains (RFC 2606 / RFC 6761).
 *   ANLASS: Ein Import aus Mailjet brachte 1.406 von 3.368 Adressen auf
 *   `@domain.invalid` mit. Das ist Mailjets Platzhalter fuer anonymisierte
 *   bzw. auf DSGVO-Wunsch geloeschte Kontakte — die urspruengliche Adresse
 *   ist unwiederbringlich weg. `.invalid` ist per Norm nicht aufloesbar,
 *   jede dieser Adressen waere ein garantierter Hard Bounce gewesen.
 *
 *   WARUM filter_var() das nicht faengt: FILTER_VALIDATE_EMAIL prueft nur
 *   die Syntax, und `a1234_c5678@domain.invalid` ist syntaktisch
 *   einwandfrei. Zustellbarkeit prueft es nicht und kann es nicht.
 *
 *   WARUM DAS SO TEUER GEWESEN WAERE: 42% Bounce-Quote in kurzer Folge
 *   kostet nicht nur die Kampagne. Gmail, GMX und Web.de drosseln dann die
 *   ganze Absenderdomain — also auch Kurszugaenge, Passwort-Resets und
 *   DS24-Bestaetigungen. Der Schaden traefe zahlende Kunden.
 *
 *   Gezaehlt werden diese Adressen als 'invalid', nicht als 'suppressed':
 *   sie sind nicht gesperrt, sondern existieren gar nicht. Die Unterscheidung
 *   erhaelt die Aussagekraft der Import-Meldung.
 *
 * ZEITBASIS: MySQL laeuft UTC. Alle Zeitstempel per UTC_TIMESTAMP() bzw.
 * gmdate(), nie per date().
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WlcImportService
{
    /** Obergrenze je Upload — schuetzt Speicher und Versandreputation. */
    public const MAX_ROWS = 20000;

    private const CHUNK = 500;

    /**
     * TLDs, die laut RFC 2606 / RFC 6761 niemals im oeffentlichen DNS
     * existieren. Eine Mail dorthin kann per Definition nicht zugestellt
     * werden.
     */
    private const RESERVED_TLDS = ['invalid', 'test', 'example', 'localhost', 'local'];

    /** Ebenfalls reserviert, aber als vollstaendige Domain (RFC 2606 §3). */
    private const RESERVED_DOMAINS = ['example.com', 'example.net', 'example.org'];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ────────────────────────────────────────────────── Parsen

    /**
     * Rohe CSV-Datei in Zeilen [email, name] zerlegen.
     * Trennzeichen wird erraten (Komma, Semikolon, Tab) — deutsche Exporte
     * aus Excel liefern fast immer Semikolon.
     *
     * @return array{rows:array<int,array{email:string,name:string}>, error:?string}
     */
    public function parse(string $raw): array
    {
        $raw = str_replace(["\r\n", "\r"], "\n", trim($raw));
        if ($raw === '') return ['rows' => [], 'error' => 'Datei ist leer.'];
        // UTF-8 BOM entfernen, sonst heisst die erste Spalte "\xEF\xBB\xBFemail".
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;

        $lines = array_values(array_filter(explode("\n", $raw), fn($l) => trim($l) !== ''));
        if (empty($lines)) return ['rows' => [], 'error' => 'Keine Zeilen gefunden.'];

        $delim = $this->detectDelimiter($lines[0]);
        $first = str_getcsv($lines[0], $delim, '"', '\\');

        // Kopfzeile erkennen: enthaelt keine Mailadresse, aber ein Spaltenwort.
        $hasMail = false;
        foreach ($first as $c) { if (str_contains((string)$c, '@')) { $hasMail = true; break; } }

        $emailIdx = 0;
        $nameIdx  = -1;
        $start    = 0;

        if (!$hasMail) {
            $start = 1;
            foreach ($first as $i => $col) {
                $c = strtolower(trim((string)$col));
                if ($emailIdx === 0 && (str_contains($c, 'mail') || $c === 'e-mail')) $emailIdx = $i;
                if ($nameIdx < 0 && (str_contains($c, 'name') || str_contains($c, 'vorname')
                    || str_contains($c, 'first'))) $nameIdx = $i;
            }
        } else {
            foreach ($first as $i => $col) {
                if (str_contains((string)$col, '@')) { $emailIdx = $i; break; }
            }
            $nameIdx = ($emailIdx === 0 && count($first) > 1) ? 1 : 0;
            if ($nameIdx === $emailIdx) $nameIdx = -1;
        }

        $rows = [];
        $count = count($lines);
        for ($i = $start; $i < $count; $i++) {
            if (count($rows) >= self::MAX_ROWS) break;
            $f = str_getcsv($lines[$i], $delim, '"', '\\');
            $email = strtolower(trim((string)($f[$emailIdx] ?? '')));
            if ($email === '') continue;
            $name = $nameIdx >= 0 ? trim((string)($f[$nameIdx] ?? '')) : '';
            $rows[] = ['email' => $email, 'name' => mb_substr($name, 0, 150)];
        }

        if (empty($rows)) {
            return ['rows' => [], 'error' => 'Keine E-Mail-Adressen erkannt. Spalte "email" pruefen.'];
        }
        return ['rows' => $rows, 'error' => null];
    }

    private function detectDelimiter(string $line): string
    {
        $best = ','; $bestN = substr_count($line, ',');
        foreach ([';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")] as $d => $n) {
            if ($n > $bestN) { $best = $d; $bestN = $n; }
        }
        return $best;
    }

    /**
     * Adresse auf einer per Norm nicht existierenden Domain?
     *
     * Bewusst KEINE DNS-/MX-Pruefung: bei 20.000 Zeilen waeren das 20.000
     * Netzaufrufe, und ein temporaer nicht erreichbarer Resolver wuerde
     * gueltige Empfaenger verwerfen. Diese Liste ist dagegen statisch und
     * kann keine echte Adresse treffen.
     */
    private function isReservedDomain(string $email): bool
    {
        $at = strrpos($email, '@');
        if ($at === false) return true;

        $domain = substr($email, $at + 1);
        if ($domain === '') return true;

        if (in_array($domain, self::RESERVED_DOMAINS, true)) return true;

        $dot = strrpos($domain, '.');
        // Kein Punkt -> keine gueltige oeffentliche Domain (z.B. "localhost").
        $tld = $dot === false ? $domain : substr($domain, $dot + 1);

        return in_array($tld, self::RESERVED_TLDS, true);
    }

    // ─────────────────────────────────────────────────── Import

    /**
     * @param array<int,array{email:string,name:string}> $rows
     * @return array{imported:int,registered:int,suppressed:int,duplicate:int,invalid:int}
     */
    public function import(int $campaignId, int $webappId, int $webinarId, array $rows): array
    {
        $stats = ['imported' => 0, 'registered' => 0, 'suppressed' => 0,
                  'duplicate' => 0, 'invalid' => 0];

        // 1) Syntax + reservierte Domains + Dubletten innerhalb der Datei.
        $clean = [];
        foreach ($rows as $r) {
            $e = strtolower(trim((string)($r['email'] ?? '')));
            if ($e === '' || !filter_var($e, FILTER_VALIDATE_EMAIL)) { $stats['invalid']++; continue; }
            // v1.1: syntaktisch gueltig, aber per Norm nicht zustellbar.
            if ($this->isReservedDomain($e)) { $stats['invalid']++; continue; }
            if (isset($clean[$e])) { $stats['duplicate']++; continue; }
            $clean[$e] = mb_substr(trim((string)($r['name'] ?? '')), 0, 150);
        }
        if (empty($clean)) return $stats;

        $emails = array_keys($clean);
        $registered = $this->lookup($emails,
            "SELECT LOWER(TRIM(email)) AS e FROM webinar_registrations
             WHERE webinar_id = ? AND LOWER(TRIM(email)) IN (%s)", [$webinarId]);
        $blocked = $this->lookup($emails,
            "SELECT LOWER(TRIM(email)) AS e FROM mail_suppression WHERE LOWER(TRIM(email)) IN (%s)");
        $unsub = $this->lookup($emails,
            "SELECT LOWER(TRIM(email)) AS e FROM email_unsubscribes WHERE LOWER(TRIM(email)) IN (%s)");
        $existing = $this->lookup($emails,
            "SELECT email AS e FROM wlc_recipients WHERE campaign_id = ? AND email IN (%s)", [$campaignId]);

        // 2) Einfuegen. Die erste Mail ist sofort faellig; das Versandfenster
        //    der Kampagne verschiebt sie bei Bedarf auf den naechsten Morgen.
        $now = gmdate('Y-m-d H:i:s');
        foreach ($clean as $email => $name) {
            if (isset($registered[$email])) { $stats['registered']++;  continue; }
            if (isset($blocked[$email]) || isset($unsub[$email])) { $stats['suppressed']++; continue; }
            if (isset($existing[$email])) { $stats['duplicate']++; continue; }

            try {
                $this->db->insert(
                    "INSERT INTO wlc_recipients
                       (campaign_id, webapp_id, email, name, token, step, next_send_at, status)
                     VALUES (?,?,?,?,?,0,?, 'pending')",
                    [$campaignId, $webappId, $email, $name !== '' ? $name : null,
                     bin2hex(random_bytes(16)), $now]
                );
                $stats['imported']++;
            } catch (\Throwable $e) {
                // UNIQUE(campaign_id,email) — Parallel-Upload derselben Datei.
                $stats['duplicate']++;
            }
        }

        if ($stats['imported'] > 0) {
            $this->db->execute(
                "UPDATE wlc_campaigns SET total_recipients = total_recipients + ? WHERE id = ?",
                [$stats['imported'], $campaignId]
            );
        }
        return $stats;
    }

    /**
     * IN-Abfrage in Bloecken. MySQL nimmt zwar mehr, aber ein Platzhalter je
     * Adresse sprengt bei 20.000 Zeilen die Prepared-Statement-Grenze.
     *
     * @param array<int,string> $emails
     * @param array<int,mixed>  $prefix  Parameter VOR der IN-Liste
     * @return array<string,bool>
     */
    private function lookup(array $emails, string $sqlTemplate, array $prefix = []): array
    {
        $found = [];
        foreach (array_chunk($emails, self::CHUNK) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            $sql = sprintf($sqlTemplate, $ph);
            try {
                $rows = $this->db->query($sql, array_merge($prefix, $chunk));
            } catch (\Throwable $e) {
                error_log('[WlcImport] lookup: ' . $e->getMessage());
                continue;
            }
            foreach (($rows ?: []) as $r) {
                $e = (string)($r->e ?? '');
                if ($e !== '') $found[$e] = true;
            }
        }
        return $found;
    }
}
