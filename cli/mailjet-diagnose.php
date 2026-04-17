<?php
/**
 * glulando.de — Mailjet Diagnostic CLI
 *
 * Prueft:
 *   1. Ist MAILJET_API_KEY/SECRET in der .env gesetzt?
 *   2. Welche Sender-Adressen sind fuer DIESEN API-Key verifiziert?
 *   3. Stimmt MAIL_FROM_EMAIL mit einer verifizierten Adresse ueberein?
 *   4. Ist glulando.de als Domain verifiziert (SPF/DKIM)?
 *   5. Test-Versand an eine Empfaenger-Adresse moeglich?
 *
 * Aufruf auf dem Server:
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/mailjet-diagnose.php                 -> zeigt nur Status
 *   php cli/mailjet-diagnose.php test@example.de -> versucht Test-Mail
 *
 * Sicher: KEIN Schreibzugriff, keine DB-Writes. Nur API-Reads + 1 optionaler Test-Send.
 */

// Autoload + .env laden (falls vorhanden; nicht zwingend benoetigt fuer reine curl-Calls)
$autoload = __DIR__ . '/../vendor/autoload.php';
if (is_readable($autoload)) {
    require_once $autoload;
}

// .env parsen (einfach, ohne Symfony/Dotenv Dependency)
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
$fromEmail = getenv('MAIL_FROM_EMAIL')    ?: 'noreply@glulando.de';
$fromName  = getenv('MAIL_FROM_NAME')     ?: 'glulando';

function mj_line(string $label, string $value, string $state = 'info'): void
{
    $icon = match($state) {
        'ok'    => "\033[32m\xE2\x9C\x94\033[0m",
        'fail'  => "\033[31m\xE2\x9C\x97\033[0m",
        'warn'  => "\033[33m!\033[0m",
        default => "\xE2\x80\xA2",
    };
    printf("  %s  %-28s %s\n", $icon, $label . ':', $value);
}

function mj_section(string $t): void { echo "\n\033[1m{$t}\033[0m\n"; }

function mj_get(string $path, string $user, string $pass): array
{
    $ch = curl_init("https://api.mailjet.com/v3/REST{$path}");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERPWD        => "{$user}:{$pass}",
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'body' => $body, 'data' => json_decode($body, true), 'error' => $err];
}

echo "\n\033[1;35m=== Mailjet Diagnose ===\033[0m\n";

mj_section('1) Environment');
mj_line('MAILJET_API_KEY',    $apiKey ? substr($apiKey, 0, 8) . '...' . substr($apiKey, -4) . ' (' . strlen($apiKey) . ' chars)' : 'FEHLT', $apiKey ? 'ok' : 'fail');
mj_line('MAILJET_API_SECRET', $apiSecret ? substr($apiSecret, 0, 4) . '...' . substr($apiSecret, -4) . ' (' . strlen($apiSecret) . ' chars)' : 'FEHLT', $apiSecret ? 'ok' : 'fail');
mj_line('MAIL_FROM_EMAIL',    $fromEmail, 'info');
mj_line('MAIL_FROM_NAME',     $fromName, 'info');

if (!$apiKey || !$apiSecret) {
    echo "\n\033[31mAbbruch: API Keys fehlen in der .env\033[0m\n\n";
    exit(1);
}

// 2) Wer bin ich bei Mailjet?
mj_section('2) API-Key Identitaet');
$me = mj_get('/apikey', $apiKey, $apiSecret);
if ($me['code'] === 200 && !empty($me['data']['Data'][0])) {
    $d = $me['data']['Data'][0];
    mj_line('APIKey ID',     (string)($d['ID']         ?? '?'), 'ok');
    mj_line('Account Name',  (string)($d['Name']       ?? '?'), 'info');
    mj_line('Sub-Account',   !empty($d['IsMaster']) ? 'Nein (Master)' : 'Ja (Sub-Account)', !empty($d['IsMaster']) ? 'ok' : 'warn');
    mj_line('APIKey aktiv',  !empty($d['IsActive']) ? 'Ja' : 'NEIN', !empty($d['IsActive']) ? 'ok' : 'fail');
} elseif ($me['code'] === 401) {
    mj_line('Status', 'HTTP 401 — API-Key/Secret sind falsch oder widerrufen!', 'fail');
    exit(1);
} else {
    mj_line('Status', "HTTP {$me['code']} — unerwartet", 'fail');
    echo "    Raw: " . substr((string)$me['body'], 0, 200) . "\n";
}

// 3) Alle Sender-Adressen fuer diesen API-Key
mj_section('3) Verifizierte Sender');
$senders = mj_get('/sender', $apiKey, $apiSecret);
if ($senders['code'] !== 200) {
    mj_line('Status', "HTTP {$senders['code']}", 'fail');
    echo "    Raw: " . substr((string)$senders['body'], 0, 400) . "\n";
    exit(1);
}

$fromFound = false;
$rows = $senders['data']['Data'] ?? [];
mj_line('Total Sender',   (string)count($rows), 'info');

foreach ($rows as $s) {
    $email  = $s['Email']       ?? '';
    $status = $s['Status']      ?? '?';
    $type   = $s['EmailType']   ?? '?';
    $match  = (strcasecmp($email, $fromEmail) === 0);

    $state = $status === 'Active' ? 'ok' : ($status === 'Unknown' ? 'warn' : 'fail');
    $marker = $match ? ' <- MAIL_FROM_EMAIL' : '';
    printf("      %s  %-40s Status=%s Type=%s%s\n",
        $state === 'ok' ? "\033[32m\xE2\x9C\x94\033[0m" : ($state === 'warn' ? "\033[33m!\033[0m" : "\033[31m\xE2\x9C\x97\033[0m"),
        $email, $status, $type, $marker);

    if ($match) $fromFound = $status === 'Active';
}

if (!$fromFound) {
    echo "\n    \033[31mPROBLEM: MAIL_FROM_EMAIL '{$fromEmail}' ist bei diesem API-Key NICHT als aktiv verifizierter Sender registriert!\033[0m\n";
    echo "    Loesung A: Adresse in Mailjet fuer DIESEN API-Key hinzufuegen und verifizieren\n";
    echo "    Loesung B: .env MAIL_FROM_EMAIL auf eine der oben mit Status=Active gelisteten aendern\n";
}

// 4) Domain-Validierung
mj_section('4) Domain-Validierung');
$domains = mj_get('/dns', $apiKey, $apiSecret);
if ($domains['code'] === 200) {
    $doms = $domains['data']['Data'] ?? [];
    if (empty($doms)) {
        mj_line('Domains', '(keine Domain verifiziert — nur Einzel-Sender moeglich)', 'warn');
    } else {
        foreach ($doms as $d) {
            $ok = ($d['SPFStatus'] ?? '') === 'OK' && ($d['DKIMStatus'] ?? '') === 'OK';
            printf("      %s  %-30s SPF=%s DKIM=%s\n",
                $ok ? "\033[32m\xE2\x9C\x94\033[0m" : "\033[33m!\033[0m",
                $d['Domain'] ?? '?',
                $d['SPFStatus'] ?? '?',
                $d['DKIMStatus'] ?? '?');
        }
    }
} else {
    mj_line('Domains', "HTTP {$domains['code']}", 'warn');
}

// 5) Optional: Test-Send
$recipient = $argv[1] ?? null;
if ($recipient) {
    mj_section('5) Test-Versand');
    mj_line('Empfaenger', $recipient, 'info');

    if (!$fromFound) {
        echo "\n    \033[33mWARNUNG: Sender '{$fromEmail}' ist nicht verifiziert. Versuch wird vermutlich scheitern.\033[0m\n";
    }

    $ch = curl_init('https://api.mailjet.com/v3.1/send');
    $payload = ['Messages' => [[
        'From'     => ['Email' => $fromEmail, 'Name' => $fromName],
        'To'       => [['Email' => $recipient]],
        'Subject'  => 'glulando Mailjet Diagnose-Test',
        'TextPart' => "Wenn diese Mail ankommt, ist dein Mailjet-Setup korrekt.\n\nGesendet: " . date('c'),
        'HTMLPart' => '<p>Wenn diese Mail ankommt, ist dein Mailjet-Setup korrekt.</p><p style="color:#64748b;font-size:12px;">Gesendet: ' . date('c') . '</p>',
    ]]];
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERPWD        => "{$apiKey}:{$apiSecret}",
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = json_decode($body, true);
    mj_line('HTTP-Code', (string)$code, $code < 400 ? 'ok' : 'fail');

    if ($code >= 400) {
        $err = $data['Messages'][0]['Errors'][0] ?? null;
        if ($err) {
            mj_line('ErrorCode',    $err['ErrorCode']       ?? '?', 'fail');
            mj_line('ErrorMessage', $err['ErrorMessage']    ?? '?', 'fail');
            if (!empty($err['ErrorRelatedTo'])) {
                mj_line('Feld',      implode(', ', (array)$err['ErrorRelatedTo']), 'info');
            }
        } else {
            echo "    Raw: " . substr((string)$body, 0, 400) . "\n";
        }
    } else {
        $msg = $data['Messages'][0] ?? [];
        mj_line('Status',   $msg['Status'] ?? '?', 'ok');
        mj_line('MessageID', (string)($msg['To'][0]['MessageID'] ?? '?'), 'info');
        echo "\n    \033[32mMail wurde an Mailjet uebergeben. Check Statistics -> Sent im Dashboard.\033[0m\n";
    }
}

echo "\n";
