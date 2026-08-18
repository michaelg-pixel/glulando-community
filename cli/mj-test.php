<?php
/**
 * glulando.de — cli/mj-test.php (Einmal-Diagnose, 18.08.2026) v1.1
 *
 * v1.1: + Nachrichtenverlauf je Adresse und Flag --no-send.
 *   Die entscheidende Frage ist nicht mehr "nimmt Mailjet an?" (das tut es,
 *   Status success), sondern "erreichen die Test-Mails aus dem Funnel Mailjet
 *   ueberhaupt?". Kennt Mailjet zu einer Adresse KEINE Nachricht, obwohl die
 *   Oberflaeche Versand meldet, liegt der Fehler im Web-Pfad — dann ist jede
 *   weitere Suche bei Zustellbarkeit, SPF oder Spamfiltern verschwendet.
 *
 * NUR CLI. Nach der Diagnose wieder loeschen.
 *   php cli/mj-test.php empfaenger@example.de            (fragt ab + sendet)
 *   php cli/mj-test.php empfaenger@example.de --no-send  (nur abfragen)
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';

if (file_exists($root . '/.env')) {
    foreach (file($root . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) putenv(trim($line));
    }
}

$args   = array_slice($argv, 1);
$noSend = in_array('--no-send', $args, true);
$to     = '';
foreach ($args as $a) { if (!str_starts_with($a, '--')) { $to = trim($a); break; } }

if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Aufruf: php cli/mj-test.php empfaenger@example.de [--no-send]\n");
    exit(1);
}

$cfg = \Glulando\Services\MailjetConfigHelper::resolve(1);
echo "== Konfiguration ==\n";
echo "Quelle:   " . $cfg['source'] . "\n";
echo "Key:      " . ($cfg['key'] !== '' ? substr($cfg['key'], 0, 6) . '...' : 'LEER') . "\n";
echo "Secret:   " . ($cfg['secret'] !== '' ? 'gesetzt' : 'LEER') . "\n";
if ($cfg['key'] === '' || $cfg['secret'] === '') {
    echo "\nABBRUCH: keine Mailjet-Zugangsdaten.\n";
    exit(1);
}

$auth = $cfg['key'] . ':' . $cfg['secret'];

function mj(string $url, string $auth, ?array $payload = null): array
{
    $ch = curl_init($url);
    $opt = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_USERPWD        => $auth,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ];
    if ($payload !== null) {
        $opt[CURLOPT_POST]       = true;
        $opt[CURLOPT_POSTFIELDS] = json_encode($payload);
    }
    curl_setopt_array($ch, $opt);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    return ['code' => $code, 'body' => (string)$body, 'err' => $err];
}

echo "\n== Kontaktstatus ==\n";
$c = mj('https://api.mailjet.com/v3/REST/contact/' . rawurlencode($to), $auth);
echo "HTTP " . $c['code'] . ($c['err'] !== '' ? ' / cURL: ' . $c['err'] : '') . "\n";
echo $c['body'] . "\n";

// Nachrichtenverlauf: was kennt Mailjet zu dieser Adresse?
echo "\n== Nachrichten an diese Adresse (letzte 20) ==\n";
$m = mj(
    'https://api.mailjet.com/v3/REST/message?ContactAlt=' . rawurlencode($to)
    . '&ShowSubject=true&Limit=20&Sort=ArrivedAt+DESC',
    $auth
);
echo "HTTP " . $m['code'] . ($m['err'] !== '' ? ' / cURL: ' . $m['err'] : '') . "\n";
$md = json_decode($m['body'], true);
if (is_array($md) && isset($md['Data']) && is_array($md['Data'])) {
    echo "Anzahl: " . count($md['Data']) . "\n";
    foreach ($md['Data'] as $row) {
        echo '  - ' . ($row['ArrivedAt'] ?? '?')
           . ' | Status: ' . ($row['Status'] ?? '?')
           . ' | ' . mb_substr((string)($row['Subject'] ?? '(kein Betreff)'), 0, 60) . "\n";
    }
    if (count($md['Data']) === 0) {
        echo "  (Mailjet kennt zu dieser Adresse KEINE Nachricht.)\n";
    }
} else {
    echo $m['body'] . "\n";
}

if ($noSend) {
    echo "\n--no-send gesetzt, kein Versand.\n";
    exit(0);
}

$from = getenv('MAIL_FROM_EMAIL') ?: 'kontakt@glulando.de';
echo "\n== Versand ==\n";
echo "Absender: " . $from . "\n";

$payload = ['Messages' => [[
    'From'     => ['Email' => $from, 'Name' => 'glulando'],
    'To'       => [['Email' => $to]],
    'Subject'  => 'Mailjet-Diagnose ' . date('H:i:s'),
    'HTMLPart' => '<p>Diagnose-Versand. Wenn diese Mail ankommt, funktioniert der Kanal.</p>',
    'TextPart' => 'Diagnose-Versand.',
]]];

$s = mj('https://api.mailjet.com/v3.1/send', $auth, $payload);
echo "HTTP " . $s['code'] . ($s['err'] !== '' ? ' / cURL: ' . $s['err'] : '') . "\n";
echo $s['body'] . "\n";

echo "\nFertig.\n";
