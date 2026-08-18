<?php
/**
 * glulando.de — cli/mj-test.php (Einmal-Diagnose, 18.08.2026)
 *
 * Zeigt, was Mailjet auf einen Versand WIRKLICH antwortet. MailService::post()
 * prueft nur den HTTP-Code; Mailjet liefert bei geblockten Empfaengern aber
 * HTTP 200 mit Status "error" je Nachricht. Genau dieser Fall ist unsichtbar.
 *
 * Zusaetzlich wird der Kontakt abgefragt (IsExcludedFromCampaigns) — das ist
 * die haeufigste Ursache fuer "angenommen, nie zugestellt".
 *
 * NUR CLI. Nach der Diagnose wieder loeschen.
 *   php cli/mj-test.php empfaenger@example.de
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

$to = trim((string)($argv[1] ?? ''));
if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Aufruf: php cli/mj-test.php empfaenger@example.de\n");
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

echo "\nFertig. Entscheidend ist das Feld \"Status\" in der Versand-Antwort.\n";
