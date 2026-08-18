<?php
/**
 * glulando.de — Mailjet Whoami / Message-Lookup CLI v1.0 (18.08.2026)
 *
 * WARUM ES DIESES SKRIPT GIBT: cli/mailjet-diagnose.php liest die Keys aus
 * der .env. Der Versand nutzt sie aber gar nicht — MailjetConfigHelper
 * fragt ZUERST webapp_api_configs ab und faellt erst danach auf die .env
 * zurueck. Liegt in der DB ein Key (bei webapp_id=1 ist das der Fall),
 * prueft die Diagnose also einen anderen Schluessel als den, der wirklich
 * sendet. Genau daran ist am 18.08. die Suche haengen geblieben: Mails
 * wurden von Mailjet mit Status success + UUID quittiert, tauchten im
 * Dashboard aber nicht auf.
 *
 * Dieses Skript nutzt EXAKT den Weg des Versands (MailjetConfigHelper) und
 * beantwortet zwei Fragen:
 *   1. Welcher Mailjet-Account sendet tatsaechlich? (APIKey-ID, Name,
 *      Master oder Sub-Account, verifizierte Absender)
 *   2. Was ist aus einer konkreten Nachricht geworden? (Status + Verlauf
 *      zur MessageID aus dem Log)
 *
 * Aufruf:
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/mailjet-whoami.php
 *   php cli/mailjet-whoami.php 1152921543830422995
 *
 * Die MessageID steht in storage/logs/php-error.log hinter "id=".
 * Nur Lesezugriffe, keine DB-Writes, kein Versand.
 */

require_once __DIR__ . '/../vendor/autoload.php';

// .env laden — wird fuer DB-Zugang und ENCRYPTION_KEY gebraucht.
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

function mjw_line(string $label, string $value, string $state = 'info'): void
{
    $icon = match ($state) {
        'ok'    => "\033[32m\xE2\x9C\x94\033[0m",
        'fail'  => "\033[31m\xE2\x9C\x97\033[0m",
        'warn'  => "\033[33m!\033[0m",
        default => "\xE2\x80\xA2",
    };
    printf("  %s  %-24s %s\n", $icon, $label . ':', $value);
}

function mjw_section(string $t): void { echo "\n\033[1m{$t}\033[0m\n"; }

function mjw_get(string $path, string $user, string $pass): array
{
    $ch = curl_init("https://api.mailjet.com/v3/REST{$path}");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERPWD        => "{$user}:{$pass}",
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => (string)$raw, 'data' => json_decode((string)$raw, true)];
}

echo "\n\033[1;35m=== Mailjet Whoami (Key wie im Versand) ===\033[0m\n";

// ── 1) Denselben Weg gehen wie MailService ──
try {
    $cfg = \Glulando\Services\MailjetConfigHelper::resolve(1);
} catch (\Throwable $e) {
    echo "\n\033[31mAbbruch: " . $e->getMessage() . "\033[0m\n\n";
    exit(1);
}

$apiKey    = (string)($cfg['key'] ?? '');
$apiSecret = (string)($cfg['secret'] ?? '');
$source    = (string)($cfg['source'] ?? '?');

mjw_section('1) Herkunft der Zugangsdaten');
$srcText = match ($source) {
    'db:tenant'   => 'webapp_api_configs (webapp_id=1)',
    'db:platform' => 'webapp_api_configs (Plattform-Default)',
    'env'         => '.env',
    default       => $source,
};
mjw_line('Quelle', $srcText, $source === 'none' ? 'fail' : 'ok');
mjw_line('API-Key', $apiKey !== '' ? substr($apiKey, 0, 8) . '...' . substr($apiKey, -4) : 'FEHLT', $apiKey !== '' ? 'ok' : 'fail');

// Zum Vergleich: was steht in der .env?
$envKey = (string)(getenv('MAILJET_API_KEY') ?: '');
if ($envKey !== '') {
    $same = hash_equals($envKey, $apiKey);
    mjw_line('.env-Key', substr($envKey, 0, 8) . '...' . substr($envKey, -4)
        . ($same ? ' (identisch)' : ' (ABWEICHEND)'), $same ? 'ok' : 'warn');
    if (!$same) {
        echo "      \033[33mDer Versand nutzt NICHT den .env-Key. cli/mailjet-diagnose.php\033[0m\n";
        echo "      \033[33mprueft daher einen anderen Account als den sendenden.\033[0m\n";
    }
}

if ($apiKey === '' || $apiSecret === '') {
    echo "\n\033[31mAbbruch: keine Zugangsdaten aufloesbar.\033[0m\n\n";
    exit(1);
}

// ── 2) Wer sendet? ──
mjw_section('2) Sendender Account');
$me = mjw_get('/apikey', $apiKey, $apiSecret);
if ($me['code'] === 401) {
    mjw_line('Status', 'HTTP 401 — Key ungueltig oder widerrufen', 'fail');
    exit(1);
}
if ($me['code'] === 200 && !empty($me['data']['Data'][0])) {
    $d = $me['data']['Data'][0];
    mjw_line('APIKey-ID', (string)($d['ID'] ?? '?'), 'ok');
    mjw_line('Account-Name', (string)($d['Name'] ?? '?'), 'info');
    mjw_line('Typ', !empty($d['IsMaster']) ? 'Master-Account' : 'Sub-Account', 'info');
    mjw_line('Aktiv', !empty($d['IsActive']) ? 'Ja' : 'NEIN', !empty($d['IsActive']) ? 'ok' : 'fail');
    echo "\n      Diese APIKey-ID mit der im Dashboard unter\n";
    echo "      Kundenkonto -> API-Keys vergleichen. Weichen sie ab,\n";
    echo "      schaust du im falschen Account nach den Mails.\n";
} else {
    mjw_line('Status', "HTTP {$me['code']}", 'fail');
}

// ── 3) Verifizierte Absender ──
mjw_section('3) Verifizierte Absender dieses Keys');
$senders = mjw_get('/sender', $apiKey, $apiSecret);
if ($senders['code'] === 200) {
    $rows = $senders['data']['Data'] ?? [];
    mjw_line('Anzahl', (string)count($rows), 'info');
    $wanted = array_filter([
        (string)(getenv('MAIL_FROM_EMAIL') ?: ''),
        (string)(getenv('MAIL_FROM_EMAIL_MARKETING') ?: ''),
    ]);
    $found = [];
    foreach ($rows as $s) {
        $email  = (string)($s['Email'] ?? '');
        $status = (string)($s['Status'] ?? '?');
        $active = $status === 'Active';
        $mark   = '';
        foreach ($wanted as $w) {
            if ($w !== '' && strcasecmp($w, $email) === 0) { $mark = '  <- aus .env'; $found[strtolower($w)] = $active; }
        }
        printf("      %s  %-42s Status=%s%s\n",
            $active ? "\033[32m\xE2\x9C\x94\033[0m" : "\033[33m!\033[0m", $email, $status, $mark);
    }
    foreach ($wanted as $w) {
        if (empty($found[strtolower($w)])) {
            echo "\n      \033[31mPROBLEM: '{$w}' ist hier NICHT als aktiver Absender registriert.\033[0m\n";
            echo "      Mails mit diesem Absender lehnt Mailjet ab.\n";
        }
    }
} else {
    mjw_line('Status', "HTTP {$senders['code']}", 'warn');
}

// ── 4) Optional: eine konkrete Nachricht nachschlagen ──
$messageId = $argv[1] ?? null;
if ($messageId !== null && ctype_digit((string)$messageId)) {
    mjw_section('4) Nachricht ' . $messageId);

    $msg = mjw_get('/message/' . $messageId, $apiKey, $apiSecret);
    if ($msg['code'] === 200 && !empty($msg['data']['Data'][0])) {
        $m = $msg['data']['Data'][0];
        $status = (string)($m['Status'] ?? '?');
        $state  = in_array($status, ['sent', 'opened', 'clicked'], true) ? 'ok'
                : (in_array($status, ['queued', 'deferred'], true) ? 'warn' : 'fail');
        mjw_line('Status', $status, $state);
        mjw_line('Empfaenger', (string)($m['ContactAlt'] ?? $m['ContactID'] ?? '?'), 'info');
        mjw_line('Absender-ID', (string)($m['SenderID'] ?? '?'), 'info');
        mjw_line('Zugestellt at', (string)($m['ArrivedAt'] ?? '-'), 'info');
        if (!empty($m['StateID'])) mjw_line('StateID', (string)$m['StateID'], 'warn');

        echo "\n      Bedeutung: sent = zugestellt, queued/deferred = noch unterwegs,\n";
        echo "      bounce/blocked/spam = nicht zugestellt.\n";
    } elseif ($msg['code'] === 404) {
        mjw_line('Status', 'HTTP 404 — nicht in DIESEM Account gefunden', 'fail');
        echo "      Die Nachricht gehoert zu einem anderen Mailjet-Account.\n";
    } else {
        mjw_line('Status', "HTTP {$msg['code']}", 'warn');
        echo "      Raw: " . substr($msg['body'], 0, 200) . "\n";
    }

    $hist = mjw_get('/messagehistory/' . $messageId, $apiKey, $apiSecret);
    if ($hist['code'] === 200 && !empty($hist['data']['Data'])) {
        echo "\n      Verlauf:\n";
        foreach ($hist['data']['Data'] as $h) {
            printf("        %-22s %s %s\n",
                (string)($h['EventAt'] ?? '?'),
                (string)($h['EventType'] ?? '?'),
                (string)($h['Comment'] ?? ''));
        }
    }
} elseif ($messageId !== null) {
    echo "\n\033[33mHinweis: MessageID muss rein numerisch sein (aus dem Log hinter \"id=\").\033[0m\n";
}

echo "\n";
