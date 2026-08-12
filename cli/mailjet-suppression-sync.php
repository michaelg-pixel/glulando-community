<?php
/**
 * glulando.de — Mailjet Suppression Sync CLI v1.1 (12.08.2026)
 *
 * Holt Mailjets Ausschlussliste (IsExcludedFromCampaigns) ueber die API und
 * schreibt sie in die lokale Sperrliste `mail_suppression`. Danach werden
 * betroffene Empfaenger laufender Lead-Kampagnen auf 'stopped' gesetzt.
 *
 * WARUM DAS NOETIG IST: `mail_suppression` wird normalerweise vom
 * Event-Webhook (MailjetEventController) gefuellt. Lief der Webhook nie,
 * ist die Liste leer — der Import-Filter in WlcImportService hat dann nichts
 * zum Filtern und alte Bounces/Abmeldungen landen wieder in der Kampagne.
 *
 * SCOPE-ENTSCHEIDUNG: Alle Eintraege werden als 'unsub' gesetzt, also
 * scope = 'marketing'. Mailjets Exclusion-Flag mischt Abmeldungen, Spam-
 * Beschwerden und Hard Bounces in EINEM Kennzeichen, ohne den Grund zu
 * verraten. Waehlte man pauschal 'all', wuerde eine blosse Abmeldung auch
 * Passwort-Reset und Kurszugang blockieren. Bestehende 'all'-Eintraege
 * werden NICHT abgeschwaecht, das verhindert suppress() selbst.
 *
 * v1.1: + --diag. Liefert die Ausschlussliste 0 Treffer, ist unklar ob das
 *       Konto sauber ist oder die Keys auf ein anderes (Sub-)Konto zeigen.
 *       --diag beantwortet das: Gesamtzahl Kontakte, Kontaktlisten und die
 *       echte Historie von 5 Stichproben aus der eigenen Kampagne.
 *
 * SICHER: ohne --confirm wird ausschliesslich gelesen.
 *
 *   php cli/mailjet-suppression-sync.php --diag       -> Konto pruefen
 *   php cli/mailjet-suppression-sync.php              -> Vorschau
 *   php cli/mailjet-suppression-sync.php --confirm    -> schreiben
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\MailjetConfigHelper;
use Glulando\Services\MailSuppressionService;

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

$args    = array_slice($argv, 1);
$confirm = in_array('--confirm', $args, true);
$diag    = in_array('--diag', $args, true);

const PAGE_SIZE = 1000;
const MAX_PAGES = 200;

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
printf("  Modus:  %s\n", $diag ? "DIAGNOSE" : ($confirm ? "\033[33mSCHREIBEN\033[0m" : "Vorschau (read-only)"));
printf("  Key:    %s...%s (%s)\n\n", substr($cfg['key'], 0, 6), substr($cfg['key'], -4), $cfg['source']);

$db = Database::getInstance();

// ── DIAGNOSE ─────────────────────────────────────────────────────────────
if ($diag) {
    echo "\033[1mA) Kontoumfang\033[0m\n";
    $all = mj_get('/contact?Limit=1', $cfg['key'], $cfg['secret']);
    if ($all['code'] >= 400) {
        $m = $all['data']['ErrorMessage'] ?? "HTTP {$all['code']}";
        echo "   \033[31m\xE2\x9C\x97 {$m}\033[0m\n\n";
        exit(1);
    }
    printf("   Kontakte gesamt:      %s\n", (string)($all['data']['Total'] ?? '?'));
    $exc = mj_get('/contact?IsExcludedFromCampaigns=true&Limit=1', $cfg['key'], $cfg['secret']);
    printf("   davon ausgeschlossen: %s\n", (string)($exc['data']['Total'] ?? '?'));

    echo "\n\033[1mB) Kontaktlisten\033[0m\n";
    $ls = mj_get('/contactslist?Limit=50', $cfg['key'], $cfg['secret']);
    $lists = $ls['data']['Data'] ?? [];
    if (empty($lists)) {
        echo "   \033[33m(keine Listen im Konto)\033[0m\n";
    }
    foreach ($lists as $l) {
        printf("   #%-9s %-32s %s Abonnenten\n",
            (string)($l['ID'] ?? '?'),
            mb_substr((string)($l['Name'] ?? '-'), 0, 32),
            (string)($l['SubscriberCount'] ?? '?'));
    }

    echo "\n\033[1mC) Stichprobe aus der eigenen Kampagne\033[0m\n";
    try {
        $sample = $db->query(
            "SELECT email FROM wlc_recipients ORDER BY RAND() LIMIT 5"
        );
    } catch (\Throwable $e) {
        echo "   DB: " . $e->getMessage() . "\n\n";
        exit(1);
    }
    foreach (($sample ?: []) as $s) {
        $mail = (string)$s->email;
        $c = mj_get('/contact/' . rawurlencode($mail), $cfg['key'], $cfg['secret']);
        $row = $c['data']['Data'][0] ?? null;
        if (!$row) {
            printf("   %-38s \033[33mnicht im Konto\033[0m\n", mb_substr($mail, 0, 38));
            continue;
        }
        $cid = (int)($row['ID'] ?? 0);
        $st  = mj_get("/contactstatistics/{$cid}", $cfg['key'], $cfg['secret']);
        $s2  = $st['data']['Data'][0] ?? [];
        printf("   %-38s exkl:%s  zugestellt:%s bounce:%s block:%s spam:%s unsub:%s\n",
            mb_substr($mail, 0, 38),
            !empty($row['IsExcludedFromCampaigns']) ? 'JA' : 'nein',
            (string)($s2['DeliveredCount'] ?? '0'),
            (string)($s2['BouncedCount'] ?? '0'),
            (string)($s2['BlockedCount'] ?? '0'),
            (string)($s2['SpamcomplaintCount'] ?? '0'),
            (string)($s2['UnsubscribedCount'] ?? '0'));
        usleep(300000);
    }

    echo "\n\033[1mDeutung:\033[0m\n";
    echo "  'nicht im Konto' bei allen 5  -> Keys zeigen auf ein anderes Konto.\n";
    echo "  vorhanden, alle Zaehler 0     -> Adressen wurden nie beschickt,\n";
    echo "                                   es gibt schlicht keine Historie.\n";
    echo "  vorhanden mit Bounces         -> Filter greift nicht, bitte melden.\n\n";
    exit(0);
}

// ── 1) Ausschlussliste laden ─────────────────────────────────────────────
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
    usleep(200000);
}

$total = count($emails);
if ($total === 0) {
    echo "\n   \033[32mKeine ausgeschlossenen Kontakte gefunden.\033[0m\n";
    echo "   Zur Klaerung bitte:  php cli/mailjet-suppression-sync.php --diag\n\n";
    exit(0);
}
printf("   \033[32m\xE2\x9C\x94 %d ausgeschlossene Adressen geladen.\033[0m\n", $total);

// ── 2) Abgleich ──────────────────────────────────────────────────────────
echo "\n\033[1m2) Abgleich mit offenen Kampagnen-Empfaengern\033[0m\n";

$affected = [];
foreach (array_chunk(array_keys($emails), 500) as $chunk) {
    $ph = implode(',', array_fill(0, count($chunk), '?'));
    try {
        $rows = $db->query(
            "SELECT id FROM wlc_recipients WHERE status = 'pending' AND email IN ({$ph})",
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
if ($hit > 0) printf("   Eingesparte Sendeversuche (3 pro Adresse): ~%d\n", $hit * 3);

if (!$confirm) {
    echo "\n\033[33mNur Vorschau. Zum Schreiben:\033[0m\n";
    echo "  php cli/mailjet-suppression-sync.php --confirm\n\n";
    exit(0);
}

// ── 3) Schreiben ─────────────────────────────────────────────────────────
echo "\n\033[1m3) In lokale Sperrliste schreiben\033[0m\n";

$written = 0; $failed = 0; $i = 0;
foreach (array_keys($emails) as $email) {
    $ok = MailSuppressionService::suppress($email, 'unsub', 'Mailjet exclusion list', null, 'mj-sync');
    $ok ? $written++ : $failed++;
    if ((++$i % 500) === 0) printf("   ... %d / %d\n", $i, $total);
}
printf("   \033[32m\xE2\x9C\x94 %d gesperrt\033[0m", $written);
if ($failed > 0) printf(", \033[33m%d fehlgeschlagen\033[0m", $failed);
echo "\n";

// ── 4) Empfaenger stoppen ────────────────────────────────────────────────
if ($hit > 0) {
    echo "\n\033[1m4) Kampagnen-Empfaenger stoppen\033[0m\n";
    $stopped = 0;
    foreach (array_chunk($affected, 500) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        try {
            $stopped += (int)$db->execute(
                "UPDATE wlc_recipients
                 SET status = 'stopped', next_send_at = NULL, error = 'Mailjet-Ausschlussliste'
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

// ── 5) Ergebnis ──────────────────────────────────────────────────────────
echo "\n\033[1m5) Stand danach\033[0m\n";
try {
    $r = $db->queryOne("SELECT COUNT(*) AS n FROM mail_suppression");
    printf("   mail_suppression:  %d Eintraege\n", (int)($r->n ?? 0));
    $rows = $db->query("SELECT status, COUNT(*) AS n FROM wlc_recipients GROUP BY status ORDER BY n DESC");
    foreach (($rows ?: []) as $row) {
        printf("   wlc %-10s     %d\n", (string)$row->status, (int)$row->n);
    }
} catch (\Throwable $e) {
    echo "   (Auswertung nicht moeglich: " . $e->getMessage() . ")\n";
}

echo "\n\033[32mFertig.\033[0m Dauerhaft sauber bleibt es nur mit aktivem\n";
echo "Event-Webhook (MAILJET_WEBHOOK_SECRET in .env).\n\n";
