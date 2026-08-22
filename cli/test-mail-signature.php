<?php
/**
 * glulando.de — Mail-Signatur Test CLI v1.0 (22.08.2026)
 *
 * Prueft MailSignature v1.0 + MailService v3.5 in drei Stufen:
 *   1. Ist die Klasse ueberhaupt geladen? (Autoloader nach composer dump-autoload)
 *   2. Ist das Foto oeffentlich erreichbar? DAS ist der haeufigste Fehler:
 *      Die Signatur sieht im Code perfekt aus, das Bild liegt aber hinter
 *      Login/404 — dann steht beim Empfaenger ein leerer Kasten.
 *   3. Optional: echte Testmail ueber den Payload-Pfad (WSF/WLC).
 *
 * Aufruf:
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/test-mail-signature.php
 *   php cli/test-mail-signature.php kontakt@michael-gluska.de
 *
 * Ohne Adresse wird NICHT gesendet, nur geprueft.
 */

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

function tms_line(string $label, string $value, string $state = 'info'): void
{
    $icon = match ($state) {
        'ok'    => "\033[32m\xE2\x9C\x94\033[0m",
        'fail'  => "\033[31m\xE2\x9C\x97\033[0m",
        'warn'  => "\033[33m!\033[0m",
        default => "\xE2\x80\xA2",
    };
    printf("  %s  %-26s %s\n", $icon, $label . ':', $value);
}
function tms_section(string $t): void { echo "\n\033[1m{$t}\033[0m\n"; }

echo "\n\033[1;35m=== Mail-Signatur Test (MailSignature v1.0) ===\033[0m\n";

// ── 1) Klasse geladen? ──
tms_section('1) Autoloader');
if (!class_exists('\Glulando\Services\MailSignature')) {
    tms_line('MailSignature', 'NICHT gefunden', 'fail');
    echo "\n      \033[31mcomposer dump-autoload wurde nicht ausgefuehrt.\033[0m\n";
    echo "      Ohne den Schritt wirft JEDER Mailversand einen Fatal Error.\n\n";
    exit(1);
}
tms_line('MailSignature', 'geladen', 'ok');

$sig = \Glulando\Services\MailSignature::html();
tms_line('HTML-Laenge', strlen($sig) . ' Zeichen', 'ok');
tms_line('Marker erkannt', \Glulando\Services\MailSignature::isPresent($sig) ? 'ja' : 'NEIN',
    \Glulando\Services\MailSignature::isPresent($sig) ? 'ok' : 'fail');
tms_line('alt-Attribut', str_contains($sig, 'alt="Michael Gluska') ? 'gesetzt' : 'FEHLT',
    str_contains($sig, 'alt="Michael Gluska') ? 'ok' : 'fail');

// ── 2) Ist das Foto oeffentlich erreichbar? ──
tms_section('2) Foto-URL');
if (!preg_match('#src="(https://[^"]+)"#', $sig, $m)) {
    tms_line('URL', 'nicht auslesbar', 'fail');
    exit(1);
}
$photoUrl = $m[1];
echo "      {$photoUrl}\n\n";

$ch = curl_init($photoUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT        => 10,
    CURLOPT_USERAGENT      => 'glulando-mailtest/1.0',
]);
$raw  = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$err  = curl_error($ch);

if ($err !== '') {
    tms_line('Abruf', 'cURL: ' . $err, 'fail');
} elseif ($code !== 200) {
    tms_line('HTTP-Status', (string)$code, 'fail');
    echo "\n      \033[31mDas Bild ist nicht oeffentlich erreichbar.\033[0m\n";
    echo "      Empfaenger sehen einen leeren Kasten mit dem alt-Text.\n";
} else {
    $bytes = strlen((string)$raw);
    tms_line('HTTP-Status', '200', 'ok');
    tms_line('Content-Type', $type !== '' ? $type : '?', str_starts_with($type, 'image/') ? 'ok' : 'warn');
    tms_line('Dateigroesse', round($bytes / 1024, 1) . ' KB', $bytes < 60000 ? 'ok' : 'warn');
    if ($bytes >= 60000) {
        echo "      \033[33mUeber 60 KB. Grosse Bilder erhoehen die Spam-Bewertung.\033[0m\n";
    }
    $info = @getimagesizefromstring((string)$raw);
    if ($info) tms_line('Abmessungen', $info[0] . 'x' . $info[1] . ' px', 'ok');
}

// ── 3) Optionaler Testversand ──
$to = $argv[1] ?? null;
if ($to === null) {
    echo "\n\033[33mKein Empfaenger uebergeben — es wurde nichts gesendet.\033[0m\n";
    echo "Testmail:  php cli/test-mail-signature.php DEINE@ADRESSE.de\n\n";
    exit(0);
}
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    echo "\n\033[31mKeine gueltige Adresse: {$to}\033[0m\n\n";
    exit(1);
}

tms_section('3) Testversand (Payload-Pfad wie WSF/WLC)');

$body = '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;'
      . 'font-size:15px;line-height:1.65;color:#334155;">'
      . '<p>Hallo Michael,</p>'
      . '<p>das ist eine Testmail fuer die neue Signatur. Sie durchlaeuft exakt '
      . 'denselben Weg wie die Workshop- und Kampagnen-Mails: roher HTML-Payload '
      . 'ohne eigene Huelle.</p>'
      . '<p>Darunter muessen jetzt in dieser Reihenfolge stehen: '
      . 'Gruss mit Foto, danach der Rechtstext-Footer.</p></div>';

$mail = new \Glulando\Services\MailService();
if (!$mail->isConfigured()) {
    tms_line('Mailjet', 'nicht konfiguriert', 'fail');
    exit(1);
}

$ok = $mail->send($to, 'Michael Gluska', '[Test] Signatur mit Foto', $body);

if ($ok) {
    tms_line('Versand', 'angenommen', 'ok');
    $uuid = $mail->getLastMessageUuid();
    if ($uuid !== '') tms_line('MessageUUID', $uuid, 'info');
    echo "\n      Pruefe im Postfach:\n";
    echo "        - Foto rund und scharf (nicht verzerrt/gross)\n";
    echo "        - Reihenfolge Inhalt -> Gruss+Foto -> Rechtstext\n";
    echo "        - auf dem Handy nicht abgeschnitten\n";
    echo "\n      Der zweite Pfad (Karte) laeuft ueber buildEmailHtml() —\n";
    echo "      testbar mit einem Passwort-Reset auf dich selbst.\n";
} else {
    tms_line('Versand', 'FEHLGESCHLAGEN', 'fail');
    tms_line('Grund', $mail->getLastError() ?: 'unbekannt', 'fail');
}

echo "\n";
