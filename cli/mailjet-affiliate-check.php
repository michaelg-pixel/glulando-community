<?php
/**
 * glulando.de — Mailjet Affiliate Liste Check
 *
 * Prueft warum die Affiliate-Preregistration-Emails nicht in Mailjet landen.
 *   - Existiert Liste 10583489?
 *   - Listet alle Kontaktlisten des Accounts
 *   - Optional: Test-Kontakt zur Liste hinzufuegen
 *
 * Aufruf:
 *   php cli/mailjet-affiliate-check.php
 *   php cli/mailjet-affiliate-check.php test@example.de    (Test-Kontakt hinzufuegen)
 */

// .env laden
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

$apiKey    = getenv('MAILJET_API_KEY')    ?: '';
$apiSecret = getenv('MAILJET_API_SECRET') ?: '';
$targetList = 10583489; // Hardcoded in routes-public.php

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
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'body' => $raw, 'data' => json_decode($raw, true), 'error' => $err];
}

echo "\n\033[1;35m=== Mailjet Affiliate-Liste Check ===\033[0m\n\n";

if (!$apiKey || !$apiSecret) {
    echo "\033[31m[FEHLER] MAILJET_API_KEY / MAILJET_API_SECRET fehlen in .env!\033[0m\n\n";
    exit(1);
}

printf("  API-Key:       %s...%s\n", substr($apiKey, 0, 6), substr($apiKey, -4));
printf("  Ziel-Liste:    %d (hardcoded in routes-public.php)\n\n", $targetList);

// 1) Alle Listen des Accounts
echo "\033[1m1) Alle Kontaktlisten im Account:\033[0m\n";
$lists = mj_req('GET', '/contactslist?Limit=100', $apiKey, $apiSecret);

if ($lists['code'] !== 200) {
    printf("  \033[31mHTTP %d — %s\033[0m\n", $lists['code'], substr($lists['body'] ?? '', 0, 200));
    exit(1);
}

$rows  = $lists['data']['Data']  ?? [];
$total = $lists['data']['Total'] ?? count($rows);
printf("  Gefunden: %d Listen\n\n", $total);

$targetFound = false;
foreach ($rows as $l) {
    $id    = (int)($l['ID']           ?? 0);
    $name  = (string)($l['Name']      ?? '');
    $count = (int)($l['SubscriberCount'] ?? 0);
    $isDel = !empty($l['IsDeleted']);
    $marker = '';
    if ($id === $targetList) { $marker = " \033[32m<- ZIEL\033[0m"; $targetFound = true; }
    printf("  %s [%d] %-35s Kontakte=%d%s\n",
        $isDel ? "\033[31m✗\033[0m" : "\033[32m✓\033[0m",
        $id, $name, $count, $marker);
}

echo "\n";

if (!$targetFound) {
    echo "\033[31m[PROBLEM] Liste 10583489 existiert NICHT in diesem Mailjet-Account!\033[0m\n";
    echo "  → Liste in Mailjet-UI anlegen ODER Liste-ID in routes-public.php anpassen.\n";
    echo "  → Empfehlung: passende ID aus der Tabelle oben in routes-public.php eintragen.\n\n";
    exit(1);
}

// 2) Ziel-Liste im Detail
echo "\033[1m2) Detail Liste {$targetList}:\033[0m\n";
$detail = mj_req('GET', "/contactslist/{$targetList}", $apiKey, $apiSecret);
if ($detail['code'] === 200 && !empty($detail['data']['Data'][0])) {
    $d = $detail['data']['Data'][0];
    printf("  Name:           %s\n", $d['Name']              ?? '?');
    printf("  Kontakte:       %d\n", $d['SubscriberCount']   ?? 0);
    printf("  Geloescht:      %s\n", !empty($d['IsDeleted']) ? "\033[31mJA\033[0m" : 'Nein');
    printf("  Erstellt:       %s\n", $d['CreatedAt']         ?? '?');
} else {
    printf("  \033[31mHTTP %d\033[0m\n", $detail['code']);
}

// 3) Optional: Test-Kontakt hinzufuegen
$testEmail = $argv[1] ?? null;
if ($testEmail) {
    echo "\n\033[1m3) Test-Kontakt hinzufuegen:\033[0m\n";
    printf("  Email:  %s\n", $testEmail);

    $res = mj_req('POST', "/contactslist/{$targetList}/managecontact", $apiKey, $apiSecret, [
        'Email'  => $testEmail,
        'Name'   => 'Diagnose Test',
        'Action' => 'addnoforce',
    ]);

    printf("  HTTP:   %d\n", $res['code']);
    if ($res['code'] >= 400) {
        $err = $res['data']['ErrorMessage']
            ?? $res['data']['Messages'][0]['Errors'][0]['ErrorMessage']
            ?? substr($res['body'] ?? '', 0, 200);
        printf("  \033[31mFEHLER: %s\033[0m\n", $err);
    } else {
        echo "  \033[32m✓ Erfolgreich — Kontakt ist in Mailjet-Liste!\033[0m\n";
        echo "  → Im Mailjet-Dashboard unter 'Contacts > Liste ' . $targetList . '' pruefen.\n";
    }
}

echo "\n";
