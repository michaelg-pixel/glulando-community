<?php
/**
 * glulando.de — Mailjet Affiliate Liste Check v1.1
 *
 * v1.1: Nutzt jetzt den MailjetConfigHelper (liest Keys aus webapp_api_configs
 *       mit .env Fallback) - statt nur .env wie vorher.
 *
 * Aufruf:
 *   php cli/mailjet-affiliate-check.php
 *   php cli/mailjet-affiliate-check.php test@example.de    (Test-Kontakt)
 */

// Bootstrap: Autoload + .env
require_once __DIR__ . '/../vendor/autoload.php';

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

// Keys via MailjetConfigHelper (DB -> .env Fallback)
try {
    $cfg = \Glulando\Services\MailjetConfigHelper::resolve(1);
} catch (\Throwable $e) {
    echo "\n\033[31m[FEHLER] Helper-Fehler: " . $e->getMessage() . "\033[0m\n";
    exit(1);
}

$apiKey    = $cfg['key'];
$apiSecret = $cfg['secret'];
$source    = $cfg['source'];
$targetList = 10583489;

function mj_req(string $method, string $path, string $user, string $pass, ?array $body = null): array
{
    $ch = curl_init("https://api.mailjet.com/v3/REST{$path}");
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERPWD        => "{$user}:{$pass}",
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $raw, 'data' => json_decode($raw, true)];
}

echo "\n\033[1;35m=== Mailjet Affiliate-Liste Check ===\033[0m\n\n";

if (!$apiKey || !$apiSecret) {
    echo "\033[31m[FEHLER] Keine Mailjet-Keys gefunden (weder DB noch .env)!\033[0m\n";
    echo "  Trage sie im Admin-Bereich unter Integrationen ein.\n\n";
    exit(1);
}

printf("  API-Key:       %s...%s\n", substr($apiKey, 0, 6), substr($apiKey, -4));
printf("  Quelle:        \033[36m%s\033[0m\n", $source);
printf("  Ziel-Liste:    %d (hardcoded)\n\n", $targetList);

// 1) API-Key Identitaet
echo "\033[1m1) Account-Identitaet:\033[0m\n";
$me = mj_req('GET', '/apikey', $apiKey, $apiSecret);
if ($me['code'] === 200 && !empty($me['data']['Data'][0])) {
    $d = $me['data']['Data'][0];
    printf("  Account:       %s\n", $d['Name']    ?? '?');
    printf("  APIKey-ID:     %s\n", $d['ID']      ?? '?');
    printf("  Master/Sub:    %s\n", !empty($d['IsMaster']) ? 'Master-Account' : 'Sub-Account');
    printf("  Aktiv:         %s\n", !empty($d['IsActive']) ? "\033[32mJa\033[0m" : "\033[31mNEIN\033[0m");
} elseif ($me['code'] === 401) {
    echo "  \033[31m[FEHLER] HTTP 401 - API-Key ungueltig oder widerrufen!\033[0m\n";
    exit(1);
} else {
    printf("  HTTP %d\n", $me['code']);
}

// 2) Alle Kontaktlisten
echo "\n\033[1m2) Alle Kontaktlisten:\033[0m\n";
$lists = mj_req('GET', '/contactslist?Limit=100', $apiKey, $apiSecret);

if ($lists['code'] !== 200) {
    printf("  \033[31mHTTP %d: %s\033[0m\n", $lists['code'], substr($lists['body'], 0, 200));
    exit(1);
}

$rows  = $lists['data']['Data']  ?? [];
$total = $lists['data']['Total'] ?? count($rows);
$count = $lists['data']['Count'] ?? count($rows);
printf("  Total=%d  Count=%d\n\n", $total, $count);

if (empty($rows)) {
    echo "  \033[33m[WARNUNG] Keine Kontaktlisten in diesem Account!\033[0m\n";
    echo "  Mögliche Ursachen:\n";
    echo "    - Dieser API-Key gehoert zu einem anderen Mailjet-Account\n";
    echo "    - Im Mailjet-Dashboard > Contacts > Listen anlegen\n";
    echo "    - Sub-Account-Key ohne Listen-Berechtigung\n\n";
    echo "  Loesung: Log in auf https://app.mailjet.com/contacts\n";
    echo "  Oder neue Liste 'Affiliate Partner' anlegen und ID hier eintragen.\n\n";
    exit(1);
}

$targetFound = false;
foreach ($rows as $l) {
    $id    = (int)($l['ID']           ?? 0);
    $name  = (string)($l['Name']      ?? '');
    $subs  = (int)($l['SubscriberCount'] ?? 0);
    $isDel = !empty($l['IsDeleted']);
    $marker = '';
    if ($id === $targetList) { $marker = " \033[32m<- ZIEL\033[0m"; $targetFound = true; }
    printf("  %s [%d] %-35s Kontakte=%d%s\n",
        $isDel ? "\033[31m✗\033[0m" : "\033[32m✓\033[0m",
        $id, $name, $subs, $marker);
}

echo "\n";

if (!$targetFound) {
    echo "\033[31m[PROBLEM] Liste {$targetList} existiert nicht!\033[0m\n";
    echo "  Loesung: Korrekte ID aus der Tabelle oben nehmen und in\n";
    echo "  src/routes/routes-public.php anpassen (suche nach '10583489').\n\n";
    exit(1);
}

// 3) Optional: Test-Kontakt
$testEmail = $argv[1] ?? null;
if ($testEmail) {
    echo "\033[1m3) Test-Kontakt hinzufuegen:\033[0m\n";
    printf("  Email: %s\n", $testEmail);

    $res = mj_req('POST', "/contactslist/{$targetList}/managecontact", $apiKey, $apiSecret, [
        'Email' => $testEmail, 'Name' => 'Diagnose Test', 'Action' => 'addnoforce',
    ]);

    printf("  HTTP:  %d\n", $res['code']);
    if ($res['code'] >= 400) {
        $err = $res['data']['ErrorMessage']
            ?? $res['data']['Messages'][0]['Errors'][0]['ErrorMessage']
            ?? substr($res['body'], 0, 200);
        printf("  \033[31m%s\033[0m\n", $err);
    } else {
        echo "  \033[32m✓ Erfolgreich - Kontakt ist in Mailjet!\033[0m\n\n";
    }
}

echo "\n";
