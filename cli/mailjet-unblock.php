<?php
/**
 * glulando.de — Mailjet Unblock / Block-Status CLI v1.0
 *
 * Hebt die Mailjet-Sperre (Hard-Bounce / Blocklist / Campaign-Exclusion)
 * fuer eine Empfaenger-Adresse auf, damit beim Testen wieder Mails ankommen.
 *
 * Hintergrund: Wird eine Adresse einmal hart geblockt (Bounce, Spam-Report
 * oder mehrfach getestet ohne echtes Postfach), blockiert Mailjet ALLE
 * weiteren Sends an sie - lautlos, ohne Code-Fehler. Der Code laeuft durch,
 * Mailjet nimmt den Request an, stellt aber nichts zu.
 *
 * Aufruf auf dem Server:
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/mailjet-unblock.php 39@abnehmen-fitness.com            -> nur Status zeigen
 *   php cli/mailjet-unblock.php 39@abnehmen-fitness.com --confirm  -> Sperre aufheben
 *
 * Reset-Weg: Exclusion-Flag zuruecksetzen (PUT /contact) + Kontakt loeschen
 * (DELETE /contact/{id}). Nach dem Loeschen ist die Adresse wieder "frisch".
 * Sicher: ohne --confirm passiert NICHTS ausser Lesen.
 */

require_once __DIR__ . '/../vendor/autoload.php';

// .env parsen (Fallback fuer Keys)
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

// --- Argumente ---
$email   = null;
$confirm = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--confirm') { $confirm = true; continue; }
    if (str_starts_with($arg, '-')) continue;
    if ($email === null) $email = trim($arg);
}

if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo "\n\033[31mAufruf: php cli/mailjet-unblock.php <email> [--confirm]\033[0m\n\n";
    exit(1);
}

// --- Keys via MailjetConfigHelper (DB -> .env) ---
try {
    $cfg = \Glulando\Services\MailjetConfigHelper::resolve(1);
} catch (\Throwable $e) {
    echo "\n\033[31m[FEHLER] Helper-Fehler: " . $e->getMessage() . "\033[0m\n\n";
    exit(1);
}
$apiKey    = $cfg['key'];
$apiSecret = $cfg['secret'];

if (!$apiKey || !$apiSecret) {
    echo "\n\033[31m[FEHLER] Keine Mailjet-Keys gefunden (weder DB noch .env)!\033[0m\n\n";
    exit(1);
}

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
    $err  = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'body' => $raw, 'data' => json_decode($raw, true), 'error' => $err];
}

echo "\n\033[1;35m=== Mailjet Unblock ===\033[0m\n";
printf("  Email:    %s\n", $email);
printf("  Modus:    %s\n", $confirm ? "\033[33mAUFHEBEN (--confirm)\033[0m" : "nur Status (read-only)");
printf("  Key:      %s...%s (%s)\n\n", substr($apiKey, 0, 6), substr($apiKey, -4), $cfg['source']);

// --- 1) Kontakt suchen ---
$enc = rawurlencode($email);
$c = mj_req('GET', "/contact/{$enc}", $apiKey, $apiSecret);

if ($c['code'] === 404 || empty($c['data']['Data'][0])) {
    echo "  \033[32m\xE2\x9C\x94 Kontakt existiert nicht in Mailjet -> keine Sperre vorhanden.\033[0m\n";
    echo "    Falls trotzdem nichts ankommt: Adresse ist evtl. ungueltig/Catch-All\n";
    echo "    ohne echtes Postfach, oder Mail liegt im Spam beim Empfaenger.\n\n";
    exit(0);
}

$contact   = $c['data']['Data'][0];
$contactId = (int)($contact['ID'] ?? 0);
$excluded  = !empty($contact['IsExcludedFromCampaigns']);

echo "\033[1m1) Kontakt-Status:\033[0m\n";
printf("   Contact-ID:        %d\n", $contactId);
printf("   Excluded:          %s\n", $excluded ? "\033[31mJA (geblockt)\033[0m" : "\033[32mnein\033[0m");
printf("   LastActivity:      %s\n", $contact['LastActivityAt'] ?? '-');
printf("   DeliveredCount:    %s\n", (string)($contact['DeliveredCount'] ?? '0'));

// --- 2) Block-Statistik (Hard-Bounce / Blocked) ---
echo "\n\033[1m2) Block-/Bounce-Statistik:\033[0m\n";
$stat = mj_req('GET', "/contactstatistics/{$contactId}", $apiKey, $apiSecret);
if ($stat['code'] === 200 && !empty($stat['data']['Data'][0])) {
    $s = $stat['data']['Data'][0];
    printf("   Blocked:           %s\n", (string)($s['BlockedCount']  ?? '0'));
    printf("   Bounced:           %s\n", (string)($s['BouncedCount']  ?? '0'));
    printf("   Spam:              %s\n", (string)($s['SpamcomplaintCount'] ?? '0'));
    printf("   Unsubscribed:      %s\n", (string)($s['UnsubscribedCount'] ?? '0'));
} else {
    printf("   (keine Statistik abrufbar, HTTP %d)\n", $stat['code']);
}

// --- 3) Aufheben ---
if (!$confirm) {
    echo "\n\033[33mNur Status angezeigt. Zum Aufheben erneut mit --confirm aufrufen:\033[0m\n";
    echo "  php cli/mailjet-unblock.php {$email} --confirm\n\n";
    exit(0);
}

echo "\n\033[1m3) Sperre aufheben:\033[0m\n";

// 3a) Exclusion-Flag zuruecksetzen (falls gesetzt)
if ($excluded) {
    $put = mj_req('PUT', "/contact/{$contactId}", $apiKey, $apiSecret, ['IsExcludedFromCampaigns' => false]);
    if ($put['code'] < 400) {
        echo "   \033[32m\xE2\x9C\x94 Exclusion-Flag zurueckgesetzt.\033[0m\n";
    } else {
        $msg = $put['data']['ErrorMessage'] ?? substr((string)$put['body'], 0, 200);
        printf("   \033[33m! Flag-Reset HTTP %d: %s\033[0m\n", $put['code'], $msg);
    }
}

// 3b) Kontakt loeschen -> entfernt Hard-Bounce/Block-Historie (frischer Start)
$del = mj_req('DELETE', "/contact/{$contactId}", $apiKey, $apiSecret);
if ($del['code'] < 400 || $del['code'] === 404) {
    echo "   \033[32m\xE2\x9C\x94 Kontakt geloescht (Block-Historie entfernt).\033[0m\n";
    echo "\n   \033[32mFertig. Adresse ist wieder zustellbar.\033[0m";
    echo " Teste mit:\n";
    echo "   php cli/mailjet-diagnose.php {$email}\n\n";
} else {
    $msg = $del['data']['ErrorMessage'] ?? substr((string)$del['body'], 0, 200);
    printf("   \033[31m\xE2\x9C\x97 Loeschen fehlgeschlagen HTTP %d: %s\033[0m\n\n", $del['code'], $msg);
    echo "   Fallback: im Dashboard unter Contacts -> Adresse suchen ->\n";
    echo "   'Remove from exclusion list' / 'Delete contact'.\n\n";
    exit(1);
}
