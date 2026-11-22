<?php
/**
 * glulando.de — Autoresponder x Mailjet: Pruefen und Aktivieren v1.0 (22.11.2026)
 *
 * Beantwortet VOR dem ersten Versand vier Fragen:
 *   1. Welche Zugangsdaten nutzt der Autoresponder und gehoeren sie zum
 *      richtigen Mailjet-Account? (NICHT der Haupt-Account der Zugangsmails)
 *   2. Ist die Absenderadresse (oder die ganze Domain) bei Mailjet aktiv?
 *   3. Stehen SPF und DKIM der Domain bei Mailjet auf OK?
 *   4. Kommt eine Testmail an — mit List-Unsubscribe-Kopf?
 *
 * Aufruf (auf dem Server):
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/ar-mailjet-setup.php                      # nur pruefen (Webapp 140)
 *   php cli/ar-mailjet-setup.php --webapp=140
 *   php cli/ar-mailjet-setup.php --test=du@example.de # + eine Testmail senden
 *   php cli/ar-mailjet-setup.php --apply              # + Konto auf Mailjet stellen
 *
 * --apply schreibt NUR, wenn Pruefung 1 und 2 bestanden sind:
 *   autoresponder_accounts.provider        = 'mailjet'
 *   autoresponder_accounts.domain_status   = 'verified'
 * Ohne --apply: keine DB-Writes. Ohne --test: kein Versand.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\MailjetMailClient;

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

function ars_line(string $label, string $value, string $state = 'info'): void
{
    $icon = match ($state) {
        'ok'    => "\033[32m\xE2\x9C\x94\033[0m",
        'fail'  => "\033[31m\xE2\x9C\x97\033[0m",
        'warn'  => "\033[33m!\033[0m",
        default => "\xE2\x80\xA2",
    };
    printf("  %s  %-22s %s\n", $icon, $label . ':', $value);
}

function ars_section(string $t): void { echo "\n\033[1m{$t}\033[0m\n"; }

// ── Argumente ──
$webappId = 140;
$apply    = false;
$testTo   = '';
foreach (array_slice($argv, 1) as $a) {
    if ($a === '--apply') $apply = true;
    elseif (str_starts_with($a, '--webapp=')) $webappId = (int)substr($a, 9);
    elseif (str_starts_with($a, '--test=')) $testTo = trim(substr($a, 7));
}
if ($webappId <= 0) { echo "Ungueltige --webapp.\n"; exit(1); }

echo "\n\033[1;35m=== Autoresponder x Mailjet (Webapp {$webappId}) ===\033[0m\n";

// ── Konto lesen ──
$db  = Database::getInstance();
$acc = $db->queryOne('SELECT * FROM autoresponder_accounts WHERE webapp_id = ? LIMIT 1', [$webappId]);
if (!$acc) { echo "\n\033[31mKein autoresponder_accounts-Eintrag fuer Webapp {$webappId}.\033[0m\n\n"; exit(1); }

$domain = strtolower(trim((string)($acc->sending_domain ?? '')));
$local  = strtolower(trim((string)($acc->from_local ?? ''))) ?: 'kontakt';
$wanted = $domain !== '' ? "{$local}@{$domain}" : '';

ars_section('1) Konto');
ars_line('Provider (aktuell)', (string)($acc->provider ?? '') !== '' ? (string)$acc->provider : '(leer -> SES)', 'info');
ars_line('Absenderdomain', $domain !== '' ? $domain : 'FEHLT', $domain !== '' ? 'ok' : 'fail');
ars_line('Absenderadresse', $wanted !== '' ? $wanted : '-', $wanted !== '' ? 'info' : 'fail');
ars_line('domain_status', (string)($acc->domain_status ?? 'none'), 'info');
if ($domain === '') { echo "\n\033[31mAbbruch: sending_domain im Konto setzen.\033[0m\n\n"; exit(1); }

// ── Zugang ──
ars_section('2) Zugangsdaten');
$cred = MailjetMailClient::credentials();
$srcText = match ($cred['source']) {
    'env:ar'        => '.env MAILJET_API_KEY_AR (eigener Zugang)',
    'env:marketing' => '.env MAILJET_API_KEY_MARKETING (Werbe-Sub-Account)',
    default         => 'KEINE',
};
ars_line('Quelle', $srcText, $cred['source'] === 'none' ? 'fail' : 'ok');
if ($cred['source'] === 'none') {
    echo "\n      In der .env eintragen und PHP-FPM neu laden:\n";
    echo "        MAILJET_API_KEY_AR=...\n        MAILJET_API_SECRET_AR=...\n";
    echo "      Es wird bewusst NICHT auf den Haupt-Account (Zugangsmails) ausgewichen.\n\n";
    exit(1);
}
ars_line('API-Key', substr($cred['key'], 0, 8) . '...' . substr($cred['key'], -4), 'info');

$mj = new MailjetMailClient();

$me = $mj->rest('/apikey');
if ($me['status'] === 401) { ars_line('Status', 'HTTP 401 — Key/Secret falsch', 'fail'); exit(1); }
$keyOk = $me['ok'] && !empty($me['body']['Data'][0]);
if ($keyOk) {
    $d = $me['body']['Data'][0];
    ars_line('APIKey-ID', (string)($d['ID'] ?? '?'), 'ok');
    ars_line('Typ', !empty($d['IsMaster']) ? 'Master-Account' : 'Sub-Account', 'info');
    ars_line('Aktiv', !empty($d['IsActive']) ? 'Ja' : 'NEIN', !empty($d['IsActive']) ? 'ok' : 'fail');
    if (empty($d['IsActive'])) $keyOk = false;
} else {
    ars_line('Status', 'HTTP ' . $me['status'], 'fail');
}

// Gleicher Account wie die Zugangsmails? Dann teilen sich beide das Tageslimit.
$mainKey = (string)(getenv('MAILJET_API_KEY') ?: '');
if ($mainKey !== '' && hash_equals($mainKey, $cred['key'])) {
    ars_line('WARNUNG', 'gleicher Key wie MAILJET_API_KEY (Zugangsmails)', 'warn');
    echo "      Ein grosser Autoresponder-Lauf kann dann Anmelde- und Passwortmails blockieren.\n";
}

// ── Absender ──
ars_section('3) Absender bei Mailjet');
$senderOk = false;
$s = $mj->rest('/sender?Limit=1000');
if ($s['ok']) {
    foreach (($s['body']['Data'] ?? []) as $row) {
        $email  = strtolower((string)($row['Email'] ?? ''));
        $status = (string)($row['Status'] ?? '?');
        if ($email === $wanted || $email === "*@{$domain}") {
            $active = ($status === 'Active');
            ars_line($email, "Status={$status}", $active ? 'ok' : 'warn');
            if ($active) $senderOk = true;
        }
    }
    if (!$senderOk) {
        ars_line('Ergebnis', "'{$wanted}' ist bei diesem Mailjet-Zugang NICHT aktiv", 'fail');
        echo "      Mailjet -> Account Settings -> Sender domains & addresses: Adresse oder Domain\n";
        echo "      hinzufuegen und bestaetigen. Sub-Accounts haben eigene Absenderlisten.\n";
    }
} else {
    ars_line('Status', 'HTTP ' . $s['status'], 'fail');
}

// ── DNS ──
ars_section('4) SPF / DKIM der Domain bei Mailjet');
$dns = $mj->rest('/dns?Limit=1000');
$dnsFound = false;
if ($dns['ok']) {
    foreach (($dns['body']['Data'] ?? []) as $row) {
        if (strtolower((string)($row['Domain'] ?? '')) !== $domain) continue;
        $dnsFound = true;
        $spf  = (string)($row['SPFStatus'] ?? '?');
        $dkim = (string)($row['DKIMStatus'] ?? '?');
        ars_line('SPF', $spf, $spf === 'OK' ? 'ok' : 'warn');
        ars_line('DKIM', $dkim, $dkim === 'OK' ? 'ok' : 'warn');
        if ($spf !== 'OK' || $dkim !== 'OK') {
            echo "      Ohne SPF+DKIM landen Werbemails bei Gmail/GMX deutlich haeufiger im Spam.\n";
        }
    }
    if (!$dnsFound) ars_line('Ergebnis', "Domain {$domain} bei diesem Zugang nicht angelegt", 'warn');
} else {
    ars_line('Status', 'HTTP ' . $dns['status'], 'warn');
}

// ── Testmail ──
if ($testTo !== '') {
    ars_section('5) Testmail');
    if (!filter_var($testTo, FILTER_VALIDATE_EMAIL)) {
        ars_line('Empfaenger', 'ungueltig', 'fail');
    } elseif (!$senderOk) {
        ars_line('Versand', 'uebersprungen — Absender nicht aktiv', 'fail');
    } else {
        $r = $mj->send([
            'from'      => $wanted,
            'from_name' => (string)($acc->from_name ?? '') !== '' ? (string)$acc->from_name : $domain,
            'to'        => $testTo,
            'subject'   => 'Autoresponder-Test ueber Mailjet',
            'html'      => '<p>Testmail des Autoresponders. Wenn du das liest, funktioniert der Mailjet-Weg.</p>',
            'text'      => 'Testmail des Autoresponders. Wenn du das liest, funktioniert der Mailjet-Weg.',
            'unsub_url' => rtrim((string)(getenv('APP_URL') ?: 'https://glulando.de'), '/') . '/unsubscribe',
        ]);
        ars_line('Versand', $r['ok'] ? 'OK, MessageID ' . $r['message_id'] : $r['error'], $r['ok'] ? 'ok' : 'fail');
        if ($r['ok']) echo "      Im Posteingang pruefen: Ordner (Spam?) und \"Abmelden\"-Hinweis im Kopf.\n";
    }
}

// ── Aktivieren ──
ars_section('6) Aktivierung');
if (!$apply) {
    echo "  Nur Pruefung. Mit --apply wird das Konto auf Mailjet gestellt.\n\n";
    exit(0);
}
if (!$keyOk || !$senderOk) {
    echo "  \033[31mNicht aktiviert\033[0m — Zugang oder Absender nicht in Ordnung (siehe oben).\n\n";
    exit(1);
}
$db->execute(
    "UPDATE autoresponder_accounts
        SET provider = 'mailjet', domain_status = 'verified',
            domain_verified_at = COALESCE(domain_verified_at, NOW()), domain_checked_at = NOW()
      WHERE webapp_id = ?",
    [$webappId]
);
ars_line('provider', 'mailjet', 'ok');
ars_line('domain_status', 'verified', 'ok');
echo "\n  Das Konto sendet jetzt ueber Mailjet (Aufwaermung: 200 Mails am 1. Tag).\n\n";
