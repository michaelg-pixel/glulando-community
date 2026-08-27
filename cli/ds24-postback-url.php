<?php
/**
 * glulando.de — Digistore24-Postback-Adresse ausgeben v1.0 (27.08.2026)
 *
 * WOFUER: die Adresse, die du bei Digistore24 unter
 * Konto -> S2S-Postback eintraegst. Sie enthaelt einen Schluessel, der
 * aus JWT_SECRET abgeleitet wird — deshalb steht sie nirgends fest
 * geschrieben und muss hier erzeugt werden.
 *
 * Aufruf:
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/ds24-postback-url.php        # webapp_id 1
 *   php cli/ds24-postback-url.php 138    # anderer Mandant
 *
 * Nur Lesezugriff, keine Aenderung an der Datenbank.
 */

require_once __DIR__ . '/../vendor/autoload.php';

// .env laden — JWT_SECRET und APP_HOST stehen dort.
$envFile = __DIR__ . '/../.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (!str_contains($line, '=')) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        $v = trim($v, '"\'');
        if (!getenv($k)) putenv("{$k}={$v}");
        if (!isset($_ENV[$k])) $_ENV[$k] = $v;
    }
}

$wid = (int)($argv[1] ?? 1);
if ($wid <= 0) {
    echo "\nUngueltige webapp_id.\n\n";
    exit(1);
}

if ((string)(getenv('JWT_SECRET') ?: '') === '') {
    echo "\n\033[31mJWT_SECRET fehlt in der .env — ohne sie waere der Schluessel wertlos.\033[0m\n\n";
    exit(1);
}

if (!isset($_ENV['APP_HOST']) && ($h = (string)(getenv('APP_HOST') ?: '')) !== '') {
    $_ENV['APP_HOST'] = $h;
}

$url = \Glulando\Services\ArSalesService::postbackUrl($wid);

echo "\n\033[1;35m=== Digistore24 S2S-Postback (Affiliate) — webapp_id {$wid} ===\033[0m\n\n";
echo "\033[1mSo traegst du sie ein:\033[0m\n";
echo "  1. Bei Digistore24 oben links auf die Ansicht \"Affiliate\" wechseln.\n";
echo "  2. Konto -> S2S-Postback -> neue Anbindung hinzufuegen.\n";
echo "  3. Adresse unten einfuegen.\n";
echo "  4. Alle Partnerschaften, alle Sprachen, alle Bestell-Ereignisse waehlen.\n";
echo "  5. Waehrung EUR, Anbindung aktiv, speichern.\n";
echo "  6. \"Verbindung testen\" — es muss OK zurueckkommen. Der Testkauf\n";
echo "     wird bewusst nicht als Umsatz verbucht.\n\n";

echo "\033[1mAdresse:\033[0m\n\n{$url}\n\n";

echo "\033[33mHinweis:\033[0m Die Klick-Kennung setzt der Autoresponder selbst.\n";
echo "Digistore24-Links in deinen Mails musst du nicht anfassen.\n\n";
