<?php
/**
 * glulando.de — Autoresponder x Mailjet ueber SMTP: Pruefen und Aktivieren v1.0 (22.11.2026)
 *
 * Gegenstueck zu ar-mailjet-setup.php fuer den Fall, dass api.mailjet.com vom
 * Server aus nicht erreichbar ist (TLS-Abbruch), SMTP (Port 587) aber geht.
 * Es braucht KEINE Mailjet-API, nur dieselben Zugangsdaten.
 *
 * Aufruf (auf dem Server):
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/ar-mailjet-smtp.php                       # SMTP-Login + DNS pruefen (Webapp 140)
 *   php cli/ar-mailjet-smtp.php --test=du@example.de  # + eine Testmail senden
 *   php cli/ar-mailjet-smtp.php --test=du@example.de --apply
 *
 * --apply schreibt NUR, wenn ALLES bestanden ist:
 *   1. SMTP-Anmeldung klappt,
 *   2. SPF enthaelt spf.mailjet.com und DKIM (mailjet._domainkey) ist gesetzt,
 *   3. die Testmail wurde von Mailjet ANGENOMMEN. Das beweist zugleich, dass die
 *      Absenderadresse bei Mailjet bestaetigt ist (Mailjet lehnt unbestaetigte
 *      Absender per SMTP ab).
 * Dann wird gesetzt:
 *   autoresponder_accounts.provider = 'mailjet-smtp', domain_status = 'verified'
 *   ar_domains.status = 'verified' fuer die Absenderdomain dieses Kontos
 *   (der Pruefknopf in der Oberflaeche prueft SES und wuerde fuer Mailjet nie
 *    'verified' liefern; die Absenderpruefung des Versands liest aber genau dieses Feld).
 * Ohne --apply: keine DB-Writes. Ohne --test: kein Versand.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\MailjetMailClient;
use Glulando\Services\MailjetSmtpClient;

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

function sm_line(string $label, string $value, string $state = 'info'): void
{
    $icon = match ($state) {
        'ok'    => "\033[32m\xE2\x9C\x94\033[0m",
        'fail'  => "\033[31m\xE2\x9C\x97\033[0m",
        'warn'  => "\033[33m!\033[0m",
        default => "\xE2\x80\xA2",
    };
    printf("  %s  %-22s %s\n", $icon, $label . ':', $value);
}
function sm_section(string $t): void { echo "\n\033[1m{$t}\033[0m\n"; }

/** @return string[] alle TXT-Eintraege eines Namens */
function sm_txt(string $name): array
{
    $out = [];
    foreach ((@dns_get_record($name, DNS_TXT) ?: []) as $r) {
        $out[] = (string)($r['txt'] ?? implode('', $r['entries'] ?? []));
    }
    return $out;
}

$webappId = 140;
$apply    = false;
$testTo   = '';
foreach (array_slice($argv, 1) as $a) {
    if ($a === '--apply') $apply = true;
    elseif (str_starts_with($a, '--webapp=')) $webappId = (int)substr($a, 9);
    elseif (str_starts_with($a, '--test=')) $testTo = trim(substr($a, 7));
}
if ($webappId <= 0) { echo "Ungueltige --webapp.\n"; exit(1); }

echo "\n\033[1;35m=== Autoresponder x Mailjet per SMTP (Webapp {$webappId}) ===\033[0m\n";

$db  = Database::getInstance();
$acc = $db->queryOne('SELECT * FROM autoresponder_accounts WHERE webapp_id = ? LIMIT 1', [$webappId]);
if (!$acc) { echo "\n\033[31mKein autoresponder_accounts-Eintrag fuer Webapp {$webappId}.\033[0m\n\n"; exit(1); }

$domain = strtolower(trim((string)($acc->sending_domain ?? '')));
$local  = strtolower(trim((string)($acc->from_local ?? ''))) ?: 'kontakt';
$wanted = $domain !== '' ? "{$local}@{$domain}" : '';

sm_section('1) Konto');
sm_line('Provider (aktuell)', (string)($acc->provider ?? '') !== '' ? (string)$acc->provider : '(leer -> SES)');
sm_line('Absenderdomain', $domain !== '' ? $domain : 'FEHLT', $domain !== '' ? 'ok' : 'fail');
sm_line('Absenderadresse', $wanted !== '' ? $wanted : '-', $wanted !== '' ? 'info' : 'fail');
sm_line('domain_status (Konto)', (string)($acc->domain_status ?? 'none'));
$rows = $db->query('SELECT id, domain, status FROM ar_domains WHERE webapp_id = ?', [$webappId]);
foreach ($rows as $r) sm_line('ar_domains #' . $r->id, "{$r->domain} = {$r->status}");
if ($domain === '') { echo "\n\033[31mAbbruch: sending_domain im Konto setzen.\033[0m\n\n"; exit(1); }

// ── Zugang + Anmeldung ──
sm_section('2) SMTP-Anmeldung (in-v3.mailjet.com:587)');
$cred = MailjetMailClient::credentials();
if ($cred['source'] === 'none') {
    sm_line('Zugangsdaten', 'KEINE (MAILJET_API_KEY_AR / _MARKETING in der .env)', 'fail');
    exit(1);
}
sm_line('Quelle', $cred['source'] === 'env:ar' ? '.env MAILJET_API_KEY_AR' : '.env MAILJET_API_KEY_MARKETING', 'ok');
sm_line('Benutzer (API-Key)', substr($cred['key'], 0, 8) . '...' . substr($cred['key'], -4));
$smtp  = new MailjetSmtpClient();
$login = $smtp->login();
sm_line('Anmeldung', $login['ok'] ? 'OK' : $login['error'], $login['ok'] ? 'ok' : 'fail');

// ── DNS ──
sm_section('3) DNS der Absenderdomain');
$spfAll = array_values(array_filter(sm_txt($domain), fn($t) => stripos($t, 'v=spf1') === 0));
$spfOk  = false;
foreach ($spfAll as $t) if (stripos($t, 'include:spf.mailjet.com') !== false) $spfOk = true;
sm_line('SPF', $spfAll ? ($spfOk ? 'enthaelt spf.mailjet.com' : 'OHNE spf.mailjet.com') : 'FEHLT', $spfOk ? 'ok' : 'fail');
if (count($spfAll) > 1) sm_line('SPF', 'mehr als ein SPF-Eintrag (ungueltig, nur einer erlaubt)', 'warn');

$dkim   = sm_txt("mailjet._domainkey.{$domain}");
$dkimOk = false;
foreach ($dkim as $t) if (stripos($t, 'p=') !== false) $dkimOk = true;
sm_line('DKIM', $dkimOk ? 'mailjet._domainkey vorhanden' : 'mailjet._domainkey FEHLT', $dkimOk ? 'ok' : 'fail');

$dmarc = array_values(array_filter(sm_txt("_dmarc.{$domain}"), fn($t) => stripos($t, 'v=DMARC1') === 0));
sm_line('DMARC', count($dmarc) . ' Eintrag/Eintraege', count($dmarc) === 1 ? 'ok' : 'warn');
if (count($dmarc) > 1) echo "      Zwei DMARC-Eintraege sind ungueltig, Empfaenger ignorieren sie. Einen loeschen.\n";

// ── Testmail ──
$testOk = false;
if ($testTo !== '') {
    sm_section('4) Testmail');
    if (!filter_var($testTo, FILTER_VALIDATE_EMAIL)) {
        sm_line('Empfaenger', 'ungueltig', 'fail');
    } elseif (!$login['ok']) {
        sm_line('Versand', 'uebersprungen - Anmeldung fehlgeschlagen', 'fail');
    } else {
        $base = rtrim((string)(getenv('APP_URL') ?: 'https://glulando.de'), '/');
        $r = $smtp->send([
            'from'      => $wanted,
            'from_name' => (string)($acc->from_name ?? '') !== '' ? (string)$acc->from_name : $domain,
            'to'        => $testTo,
            'subject'   => 'Autoresponder-Test ueber Mailjet (SMTP)',
            'html'      => '<p>Testmail des Autoresponders. Wenn du das liest, funktioniert der Mailjet-Weg per SMTP.</p>'
                         . '<p>Link zur Pruefung (soll NICHT ueber mailjet umgeschrieben sein): <a href="' . $base . '/unsubscribe">' . $base . '/unsubscribe</a></p>',
            'text'      => "Testmail des Autoresponders. Wenn du das liest, funktioniert der Mailjet-Weg per SMTP.\n{$base}/unsubscribe",
            'unsub_url' => $base . '/unsubscribe',
        ]);
        $testOk = $r['ok'];
        sm_line('Versand', $r['ok'] ? 'ANGENOMMEN, ' . $r['message_id'] : $r['error'], $r['ok'] ? 'ok' : 'fail');
        if ($r['ok']) {
            echo "      Im Posteingang pruefen: Ordner (Spam?), Abmelden-Hinweis im Kopf, und dass der Link\n";
            echo "      oben auf {$base}/unsubscribe zeigt (nicht auf eine mailjet-Adresse).\n";
        } elseif (stripos($r['error'], 'sender') !== false || (int)$r['status'] === 550 || (int)$r['status'] === 553) {
            echo "      Mailjet kennt die Absenderadresse nicht: bei Mailjet unter Account Settings ->\n";
            echo "      Sender domains & addresses '{$wanted}' bzw. die Domain bestaetigen.\n";
        }
    }
}

// ── Aktivieren ──
sm_section('5) Aktivierung');
if (!$apply) {
    echo "  Nur Pruefung. Mit --test=<adresse> --apply wird das Konto auf Mailjet (SMTP) gestellt.\n\n";
    exit(0);
}
$missing = [];
if (!$login['ok']) $missing[] = 'SMTP-Anmeldung';
if (!$spfOk)       $missing[] = 'SPF';
if (!$dkimOk)      $missing[] = 'DKIM';
if (!$testOk)      $missing[] = 'erfolgreiche Testmail (--test=<adresse> angeben)';
if ($missing) {
    echo "  \033[31mNicht aktiviert\033[0m — es fehlt: " . implode(', ', $missing) . ".\n\n";
    exit(1);
}

$db->execute(
    "UPDATE autoresponder_accounts
        SET provider = 'mailjet-smtp', domain_status = 'verified',
            domain_verified_at = COALESCE(domain_verified_at, NOW()), domain_checked_at = NOW()
      WHERE webapp_id = ?",
    [$webappId]
);
$n = $db->execute(
    "UPDATE ar_domains
        SET status = 'verified', verified_at = COALESCE(verified_at, NOW()), checked_at = NOW(), updated_at = NOW()
      WHERE webapp_id = ? AND domain = ?",
    [$webappId, $domain]
);
sm_line('provider', 'mailjet-smtp', 'ok');
sm_line('domain_status', 'verified', 'ok');
sm_line('ar_domains', "{$n} Zeile(n) auf verified", $n > 0 ? 'ok' : 'warn');
echo "\n  Das Konto sendet jetzt ueber Mailjet (SMTP), mit Aufwaermung (kleine Tagesmenge am Anfang).\n\n";
