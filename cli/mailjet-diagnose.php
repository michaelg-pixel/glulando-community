<?php
/**
 * glulando.de — Mailjet Diagnostic CLI v2.0
 *
 * v2.0 18.08.2026: FIX — das Skript pruefte den FALSCHEN Schluessel.
 *   Es las MAILJET_API_KEY/SECRET direkt aus der .env. Der Versand nutzt
 *   diese Werte aber nicht: MailjetConfigHelper fragt ZUERST
 *   webapp_api_configs ab und faellt erst danach auf die .env zurueck.
 *   Auf glulando.de liegt in der DB ein Key des Master-Accounts (APIKey-ID
 *   3355714), in der .env dagegen ein alter Sub-Account (3425812) mit nur
 *   EINEM verifizierten Absender. Ergebnis: Die Diagnose meldete
 *   "kontakt@michael-gluska.de ist NICHT verifiziert" und "nur glulando.de
 *   validiert", obwohl im sendenden Account alle drei Domains und sieben
 *   Absender aktiv sind. Diese Fehlspur hat am 18.08. Stunden gekostet.
 *   Jetzt kommen die Keys aus MailjetConfigHelper::resolve(1) — exakt wie
 *   im Versand. Die Herkunft wird ausgewiesen, und weicht der .env-Key ab,
 *   wird das ausdruecklich benannt statt stillschweigend zu verwirren.
 *   Zusaetzlich wird MAIL_FROM_EMAIL_MARKETING mitgeprueft (v3.3 des
 *   MailService kann Werbung ueber einen eigenen Absender schicken).
 *   Fuer die Identitaet des sendenden Accounts siehe cli/mailjet-whoami.php.
 *
 * Prueft:
 *   1. Welche Keys nutzt der Versand wirklich (DB vor .env)?
 *   2. Welche Sender-Adressen sind fuer DIESEN Key verifiziert?
 *   3. Stimmen MAIL_FROM_EMAIL und MAIL_FROM_EMAIL_MARKETING damit ueberein?
 *   4. Sind die Domains verifiziert (SPF/DKIM)?
 *   5. Test-Versand an eine Empfaenger-Adresse moeglich?
 *
 * Aufruf auf dem Server:
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/mailjet-diagnose.php                 -> zeigt nur Status
 *   php cli/mailjet-diagnose.php test@example.de -> versucht Test-Mail
 *
 * Sicher: KEIN Schreibzugriff, keine DB-Writes. Nur API-Reads + 1 optionaler Test-Send.
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (is_readable($autoload)) {
    require_once $autoload;
}

// .env parsen — wird fuer DB-Zugang, ENCRYPTION_KEY und die MAIL_FROM_*-Werte
// gebraucht. Die Mailjet-Keys kommen NICHT von hier (siehe v2.0).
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

$fromEmail      = getenv('MAIL_FROM_EMAIL')           ?: 'kontakt@glulando.de';
$fromName       = getenv('MAIL_FROM_NAME')            ?: 'glulando';
$marketingEmail = getenv('MAIL_FROM_EMAIL_MARKETING') ?: '';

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

// ── 1) Keys wie im Versand aufloesen (DB vor .env) ──
mj_section('1) Zugangsdaten (wie im Versand)');

$apiKey = ''; $apiSecret = ''; $source = 'none';
try {
    $cfg       = \Glulando\Services\MailjetConfigHelper::resolve(1);
    $apiKey    = (string)($cfg['key'] ?? '');
    $apiSecret = (string)($cfg['secret'] ?? '');
    $source    = (string)($cfg['source'] ?? 'none');
} catch (\Throwable $e) {
    mj_line('Helper', 'Fehler: ' . $e->getMessage(), 'fail');
}

$srcText = match ($source) {
    'db:tenant'   => 'webapp_api_configs (webapp_id=1)',
    'db:platform' => 'webapp_api_configs (Plattform-Default)',
    'env'         => '.env',
    default       => $source,
};
mj_line('Quelle', $srcText, $source === 'none' ? 'fail' : 'ok');
mj_line('MAILJET_API_KEY', $apiKey !== '' ? substr($apiKey, 0, 8) . '...' . substr($apiKey, -4) . ' (' . strlen($apiKey) . ' chars)' : 'FEHLT', $apiKey !== '' ? 'ok' : 'fail');
mj_line('MAILJET_API_SECRET', $apiSecret !== '' ? substr($apiSecret, 0, 4) . '...' . substr($apiSecret, -4) . ' (' . strlen($apiSecret) . ' chars)' : 'FEHLT', $apiSecret !== '' ? 'ok' : 'fail');

// Abweichung zur .env sichtbar machen — sonst fuehrt die alte Annahme
// ("was in der .env steht, sendet auch") wieder in die Irre.
$envKey = (string)(getenv('MAILJET_API_KEY') ?: '');
if ($envKey !== '' && $apiKey !== '' && !hash_equals($envKey, $apiKey)) {
    mj_line('.env-Key', substr($envKey, 0, 8) . '...' . substr($envKey, -4) . ' (ABWEICHEND, ungenutzt)', 'warn');
}

mj_line('MAIL_FROM_EMAIL', $fromEmail, 'info');
mj_line('MAIL_FROM_NAME', $fromName, 'info');
mj_line('Werbe-Absender', $marketingEmail !== '' ? $marketingEmail : '(nicht gesetzt — Werbung nutzt MAIL_FROM_EMAIL)', 'info');

if (!$apiKey || !$apiSecret) {
    echo "\n\033[31mAbbruch: Keine Mailjet-Keys aufloesbar (weder DB noch .env)\033[0m\n\n";
    exit(1);
}

// ── 2) Wer bin ich bei Mailjet? ──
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

// ── 3) Alle Sender-Adressen fuer diesen API-Key ──
mj_section('3) Verifizierte Sender');
$senders = mj_get('/sender', $apiKey, $apiSecret);
if ($senders['code'] !== 200) {
    mj_line('Status', "HTTP {$senders['code']}", 'fail');
    echo "    Raw: " . substr((string)$senders['body'], 0, 400) . "\n";
    exit(1);
}

$rows = $senders['data']['Data'] ?? [];
mj_line('Total Sender', (string)count($rows), 'info');

// Wildcard-Sender (*@domain.de) decken jede Adresse der Domain ab —
// ohne diese Pruefung meldet das Skript faelschlich "nicht verifiziert".
$activeExact  = [];
$activeDomain = [];
foreach ($rows as $s) {
    $email  = strtolower((string)($s['Email'] ?? ''));
    $status = (string)($s['Status'] ?? '?');
    $active = $status === 'Active';
    if ($active) {
        if (str_starts_with($email, '*@')) $activeDomain[substr($email, 2)] = true;
        else                               $activeExact[$email] = true;
    }
    printf("      %s  %-42s Status=%s\n",
        $active ? "\033[32m\xE2\x9C\x94\033[0m" : "\033[33m!\033[0m", $email, $status);
}

$checkSender = function (string $addr, string $label) use ($activeExact, $activeDomain): void {
    if ($addr === '') return;
    $a      = strtolower($addr);
    $domain = substr(strrchr($a, '@') ?: '', 1);
    $ok     = isset($activeExact[$a]) || ($domain !== '' && isset($activeDomain[$domain]));
    if ($ok) {
        mj_line($label, $addr . ' — verifiziert', 'ok');
    } else {
        mj_line($label, $addr . ' — NICHT verifiziert', 'fail');
        echo "      Mailjet lehnt Mails mit diesem Absender ab.\n";
        echo "      Loesung: Adresse (oder *@domain) fuer DIESEN Key verifizieren.\n";
    }
};

echo "\n";
$checkSender($fromEmail, 'Transaktional');
$checkSender($marketingEmail, 'Werbung');

// ── 4) Domain-Validierung ──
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

// ── 5) Optional: Test-Send ──
$recipient = $argv[1] ?? null;
if ($recipient) {
    mj_section('5) Test-Versand');
    mj_line('Empfaenger', $recipient, 'info');
    mj_line('Absender',   $fromEmail, 'info');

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
        $mid = (string)($msg['To'][0]['MessageID'] ?? '');
        mj_line('Status',    $msg['Status'] ?? '?', 'ok');
        mj_line('MessageID', $mid !== '' ? $mid : '?', 'info');
        echo "\n    \033[32mMail wurde an Mailjet uebergeben.\033[0m\n";
        if ($mid !== '') {
            echo "    Zustellstatus pruefen mit:\n";
            echo "      php cli/mailjet-whoami.php {$mid}\n";
        }
    }
}

echo "\n";
