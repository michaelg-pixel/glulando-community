<?php
/**
 * glulando.de — Mailjet Suppression Sync CLI v1.0 (12.08.2026)
 *
 * Holt Mailjets Ausschlussliste (IsExcludedFromCampaigns) ueber die API und
 * schreibt sie in die lokale Sperrliste `mail_suppression`. Danach werden
 * betroffene Empfaenger laufender Lead-Kampagnen auf 'stopped' gesetzt.
 *
 * WARUM DAS NOETIG IST: `mail_suppression` wird normalerweise vom
 * Event-Webhook (MailjetEventController) gefuellt. Lief der Webhook nie,
 * ist die Liste leer — der Import-Filter in WlcImportService hat dann nichts
 * zum Filtern und alte Bounces/Abmeldungen landen wieder in der Kampagne.
 * Mailjet lehnt den Versand zwar selbst ab (HTTP 400), aber WlcRunnerService
 * erkennt das nicht als Sperre, sondern als Fehler und probiert JEDE tote
 * Adresse dreimal ueber neun Stunden. Das kostet Kontingent und verzerrt die
 * Statistik.
 *
 * SCOPE-ENTSCHEIDUNG: Alle Eintraege werden als 'unsub' gesetzt, also
 * scope = 'marketing'. Mailjets Exclusion-Flag mischt Abmeldungen, Spam-
 * Beschwerden und Hard Bounces in EINEM Kennzeichen, ohne den Grund zu
 * verraten. Waehlte man pauschal 'all', wuerde eine blosse Abmeldung auch
 * Passwort-Reset und Kurszugang blockieren — jemand saesse aus seinem
 * eigenen Konto ausgesperrt. Der umgekehrte Fehler (tote Adresse bekommt
 * weiter transaktionale Mails) ist harmlos, weil kalte Leads ohnehin kein
 * Konto haben. Bestehende 'all'-Eintraege werden NICHT abgeschwaecht, das
 * verhindert MailSuppressionService::suppress() selbst.
 *
 * SICHER: ohne --confirm wird ausschliesslich gelesen und gezaehlt.
 *
 * Aufruf auf dem Server:
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/mailjet-suppression-sync.php              -> Vorschau (read-only)
 *   php cli/mailjet-suppression-sync.php --confirm    -> schreiben
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\MailjetConfigHelper;
use Glulando\Services\MailSuppressionService;

// ── .env parsen (Fallback fuer Keys, gleiche Logik wie mailjet-unblock.php)
$envFile = __DIR__ . '/../.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (!str_contains($line, '=')) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        $v = trim($v, '"\'');
        if (!getenv($k)) putenv("{$k}={$v}");
    }
}

$confirm = in_array('--confirm', array_slice($argv, 1), true);

const PAGE_SIZE  = 1000;
const MAX_PAGES  = 200;   // Sicherheitsnetz: max. 200.000 Kontakte

// ── Keys
try {
    $cfg = MailjetConfigHelper::resolve(1);
} catch (\Throwable $e) {
    echo "\n\033[31m[FEHLER] Helper: " . $e->getMessage() . "\033[0m\n\n";
    exit(1);
}
if (empty($cfg['key']) || empty($cfg['secret'])) {
    echo "\n\033[31m[FEHLER] Keine Mailjet-Keys gefunden (weder DB noch .env).\033[0m\n\n";
    exit(1);
}

function mj_get(string $path, string $user, string $pass): array
{
    $ch = curl_init("https://api.mailjet.com/v3/REST{$path}");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_USERPWD        => "{$user}:{$pass}",
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    return ['code' => $code, 'data' => json_decode((string)$raw, true), 'error' => $err];
}

echo "\n\033[1;35m=== Mailjet Suppression Sync ===\033[0m\n";
printf("  Modus:  %s\n", $confirm ? "\033[33mSCHREIBEN (--confirm)\033[0m" : "Vorschau (read-only)");
printf("  Key:    %s...%s (%s)\n\n", substr($cfg['key'], 0, 6), substr($cfg['key'], -4), $cfg['source']);

// ── 1) Ausschlussliste seitenweise holen
echo "\033[1m1) Ausschlussliste von Mailjet laden\033[0m\n";

$emails = [];
$page   = 0;

while ($page < MAX_PAGES) {
    $offset = $page * PAGE_SIZE;
    $res = mj_get(
        "/contact?IsExcludedFromCampaigns=true&Limit=" . PAGE_SIZE . "&Offset={$offset}",
        $cfg['key'],
        $cfg['secret']
    );

    if ($res['error']) {
        echo "   \033[31m\xE2\x9C\x97 cURL: {$res['error']}\033[0m\n\n";
        exit(1);
    }
    if ($res['code'] >= 400) {
        $msg = $res['data']['ErrorMessage'] ?? "HTTP {$res['code']}";
        echo "   \033[31m\xE2\x9C\x97 API-Fehler: {$msg}\033[0m\n\n";
        exit(1);
    }

    $rows = $res['data']['Data'] ?? [];
    $n = count($rows);

    foreach ($rows as $row) {
        $addr = strtolower(trim((string)($row['Email'] ?? '')));
        if ($addr !== '' && filter_var($addr, FILTER_VALIDATE_EMAIL)) $emails[$addr] = true;
    }

    printf("   Seite %-3d  %5d Kontakte  (gesamt: %d)\n", $page + 1, $n, count($emails));

    if ($n < PAGE_SIZE) break;
    $page++;
    usleep(200000); // 0,2s — Mailjet-Rate-Limit schonen
}

$total = count($emails);
if ($total === 0) {
    echo "\n   \033[32mKeine ausgeschlossenen Kontakte gefunden.\033[0m\n";
    echo "   Entweder ist die Liste wirklich leer, oder die Keys gehoeren zu\n";
    echo "   einem anderen Mailjet-Konto als dem mit den Bounces.\n\n";
    exit(0);
}
printf("   \033[32m\xE2\x9C\x94 %d ausgeschlossene Adressen geladen.\033[0m\n", $total);

// ── 2) Abgleich mit der Kampagne (vor dem Schreiben, damit die Vorschau zaehlt)
echo "\n\033[1m2) Abgleich mit offenen Kampagnen-Empfaengern\033[0m\n";

$db = Database::getInstance();
$affected = [];

foreach (array_chunk(array_keys($emails), 500) as $chunk) {
    $ph = implode(',', array_fill(0, count($chunk), '?'));
    try {
        $rows = $db->query(
            "SELECT id, email, campaign_id FROM wlc_recipients
             WHERE status = 'pending' AND email IN ({$ph})",
            $chunk
        );
    } catch (\Throwable $e) {
        echo "   \033[31m\xE2\x9C\x97 DB: " . $e->getMessage() . "\033[0m\n\n";
        exit(1);
    }
    foreach (($rows ?: []) as $r) $affected[] = (int)$r->id;
}

$hit = count($affected);
printf("   Betroffene offene Empfaenger: \033[1m%d\033[0m\n", $hit);
if ($hit > 0) {
    printf("   Eingesparte Sendeversuche (3 pro Adresse): ~%d\n", $hit * 3);
}

// ── 3) Schreiben
if (!$confirm) {
    echo "\n\033[33mNur Vorschau. Zum Schreiben erneut aufrufen:\033[0m\n";
    echo "  php cli/mailjet-suppression-sync.php --confirm\n\n";
    exit(0);
}

echo "\n\033[1m3) In lokale Sperrliste schreiben\033[0m\n";

$written = 0;
$failed  = 0;
$i = 0;
foreach (array_keys($emails) as $email) {
    $ok = MailSuppressionService::suppress($email, 'unsub', 'Mailjet exclusion list', null, 'mj-sync');
    $ok ? $written++ : $failed++;
    if ((++$i % 500) === 0) printf("   ... %d / %d\n", $i, $total);
}
printf("   \033[32m\xE2\x9C\x94 %d gesperrt\033[0m", $written);
if ($failed > 0) printf(", \033[33m%d fehlgeschlagen\033[0m", $failed);
echo "\n";

// ── 4) Kampagnen-Empfaenger stoppen
if ($hit > 0) {
    echo "\n\033[1m4) Kampagnen-Empfaenger stoppen\033[0m\n";
    $stopped = 0;
    foreach (array_chunk($affected, 500) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        try {
            $stopped += (int)$db->execute(
                "UPDATE wlc_recipients
                 SET status = 'stopped', next_send_at = NULL,
                     error = 'Mailjet-Ausschlussliste'
                 WHERE status = 'pending' AND id IN ({$ph})",
                $chunk
            );
        } catch (\Throwable $e) {
            echo "   \033[31m\xE2\x9C\x97 DB: " . $e->getMessage() . "\033[0m\n";
            break;
        }
    }
    printf("   \033[32m\xE2\x9C\x94 %d Empfaenger auf 'stopped' gesetzt.\033[0m\n", $stopped);
}

// ── 5) Ergebnis
echo "\n\033[1m5) Stand danach\033[0m\n";
try {
    $r = $db->queryOne("SELECT COUNT(*) AS n FROM mail_suppression");
    printf("   mail_suppression:  %d Eintraege\n", (int)($r->n ?? 0));
    $rows = $db->query(
        "SELECT status, COUNT(*) AS n FROM wlc_recipients GROUP BY status ORDER BY n DESC"
    );
    foreach (($rows ?: []) as $row) {
        printf("   wlc %-10s     %d\n", (string)$row->status, (int)$row->n);
    }
} catch (\Throwable $e) {
    echo "   (Auswertung nicht moeglich: " . $e->getMessage() . ")\n";
}

echo "\n\033[32mFertig.\033[0m Damit das dauerhaft sauber bleibt, sollte zusaetzlich\n";
echo "der Event-Webhook aktiv sein (MAILJET_WEBHOOK_SECRET in .env).\n\n";
