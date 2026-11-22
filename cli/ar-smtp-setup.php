<?php
/**
 * glulando.de — Autoresponder ueber SMTP: Pruefen und Aktivieren v1.0 (22.11.2026)
 *
 * Fuer jeden SMTP-Anbieter (Mailgun, Brevo, eigener Server ...). Zugangsdaten stehen
 * in der .env:
 *   AR_SMTP_HOST=smtp.eu.mailgun.org
 *   AR_SMTP_PORT=587
 *   AR_SMTP_USER=postmaster@mg.deine-domain.de
 *   AR_SMTP_PASS=...
 *
 * Aufruf (auf dem Server):
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/ar-smtp-setup.php                          # Anmeldung + DNS pruefen (Webapp 140)
 *   php cli/ar-smtp-setup.php --test=du@example.de     # + eine Testmail senden
 *   php cli/ar-smtp-setup.php --test=du@example.de --apply
 *
 * --apply schreibt NUR, wenn die SMTP-Anmeldung klappt UND der Anbieter die Testmail
 * ANGENOMMEN hat (das beweist, dass Domain/Absender dort freigegeben sind). Dann:
 *   autoresponder_accounts.provider = 'smtp', domain_status = 'verified'
 *   ar_domains: Zeile der Absenderdomain des Kontos (wird angelegt, falls sie fehlt) = verified
 *   ar_senders: Absender <from_local>@<Domain> wird angelegt und zum Standard gemacht
 *   (die Absenderpruefung des Versands liest genau diese Tabellen, nicht das Konto-Feld;
 *    der Pruefknopf in der Oberflaeche prueft SES und wuerde hier nie 'verified' liefern).
 * Ohne --apply: keine DB-Writes. Ohne --test: kein Versand.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\SmtpMailClient;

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

function ss_line(string $label, string $value, string $state = 'info'): void
{
    $icon = match ($state) {
        'ok'    => "\033[32m\xE2\x9C\x94\033[0m",
        'fail'  => "\033[31m\xE2\x9C\x97\033[0m",
        'warn'  => "\033[33m!\033[0m",
        default => "\xE2\x80\xA2",
    };
    printf("  %s  %-24s %s\n", $icon, $label . ':', $value);
}
function ss_section(string $t): void { echo "\n\033[1m{$t}\033[0m\n"; }

/** @return string[] alle TXT-Eintraege eines Namens */
function ss_txt(string $name): array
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

echo "\n\033[1;35m=== Autoresponder ueber SMTP (Webapp {$webappId}) ===\033[0m\n";

$db  = Database::getInstance();
$acc = $db->queryOne('SELECT * FROM autoresponder_accounts WHERE webapp_id = ? LIMIT 1', [$webappId]);
if (!$acc) { echo "\n\033[31mKein autoresponder_accounts-Eintrag fuer Webapp {$webappId}.\033[0m\n\n"; exit(1); }

$domain = strtolower(trim((string)($acc->sending_domain ?? '')));
$local  = strtolower(trim((string)($acc->from_local ?? ''))) ?: 'kontakt';
$wanted = $domain !== '' ? "{$local}@{$domain}" : '';

ss_section('1) Konto');
ss_line('Provider (aktuell)', (string)($acc->provider ?? '') !== '' ? (string)$acc->provider : '(leer -> SES)');
ss_line('Absenderdomain', $domain !== '' ? $domain : 'FEHLT', $domain !== '' ? 'ok' : 'fail');
ss_line('Absenderadresse', $wanted !== '' ? $wanted : '-', $wanted !== '' ? 'info' : 'fail');
ss_line('domain_status (Konto)', (string)($acc->domain_status ?? 'none'));
foreach ($db->query('SELECT id, domain, status FROM ar_domains WHERE webapp_id = ? ORDER BY id', [$webappId]) as $r) {
    ss_line('ar_domains #' . $r->id, "{$r->domain} = {$r->status}");
}
foreach ($db->query(
    'SELECT s.id, s.from_local, s.is_default, d.domain, d.status FROM ar_senders s JOIN ar_domains d ON d.id = s.domain_id WHERE s.webapp_id = ? ORDER BY s.id',
    [$webappId]
) as $r) {
    ss_line('ar_senders #' . $r->id, "{$r->from_local}@{$r->domain} ({$r->status})" . ($r->is_default ? ' [Standard]' : ''));
}
if ($domain === '') { echo "\n\033[31mAbbruch: sending_domain im Konto setzen.\033[0m\n\n"; exit(1); }

// ── Zugang + Anmeldung ──
$smtp = new SmtpMailClient();
ss_section('2) SMTP-Anmeldung');
if (!$smtp->configured()) {
    ss_line('Zugangsdaten', 'FEHLEN (AR_SMTP_HOST, AR_SMTP_USER, AR_SMTP_PASS in der .env)', 'fail');
    echo "\n      Beispiel Mailgun (EU): AR_SMTP_HOST=smtp.eu.mailgun.org  AR_SMTP_PORT=587\n";
    echo "      AR_SMTP_USER=postmaster@mg.{$domain}  AR_SMTP_PASS=<SMTP-Passwort>\n      Danach PHP-FPM neu laden: systemctl restart php8.5-fpm\n\n";
    exit(1);
}
ss_line('Server', $smtp->host() . ':' . $smtp->port());
ss_line('Benutzer', $smtp->user());
$login = $smtp->login();
ss_line('Anmeldung', $login['ok'] ? 'OK' : $login['error'], $login['ok'] ? 'ok' : 'fail');

// ── DNS (Hinweise; die Testmail ist der eigentliche Beweis) ──
ss_section('3) DNS der Absenderdomain (Hinweise)');
$spfAll = array_values(array_filter(ss_txt($domain), fn($t) => stripos($t, 'v=spf1') === 0));
ss_line('SPF ' . $domain, $spfAll ? implode(' | ', array_map(fn($t) => mb_substr($t, 0, 90), $spfAll)) : 'FEHLT', $spfAll ? 'info' : 'warn');
if (count($spfAll) > 1) ss_line('SPF', 'mehr als ein Eintrag (ungueltig, nur einer erlaubt)', 'warn');
$dmarc = array_values(array_filter(ss_txt("_dmarc.{$domain}"), fn($t) => stripos($t, 'v=DMARC1') === 0));
ss_line('DMARC', count($dmarc) . ' Eintrag/Eintraege', count($dmarc) === 1 ? 'ok' : 'warn');
if (count($dmarc) > 1) echo "      Zwei DMARC-Eintraege sind ungueltig, Empfaenger ignorieren sie. Einen loeschen.\n";
// Sendedomain des Anbieters (z. B. mg.<domain>): DKIM-Selektoren stichprobenartig.
$sub = (str_contains($smtp->user(), '@') ? substr(strrchr($smtp->user(), '@'), 1) : $domain);
$dkimFound = [];
foreach (['krs', 'smtp', 'mailo', 'k1', 'mx', 'pic', 's1', 'email'] as $sel) {
    foreach (ss_txt("{$sel}._domainkey.{$sub}") as $t) if (stripos($t, 'p=') !== false) { $dkimFound[] = $sel; break; }
}
ss_line("DKIM bei {$sub}", $dkimFound ? 'gefunden: ' . implode(', ', $dkimFound) : 'kein Eintrag gefunden (Anbieter nennt die Namen im Dashboard)', $dkimFound ? 'ok' : 'warn');

// ── Testmail ──
$testOk = false;
if ($testTo !== '') {
    ss_section('4) Testmail');
    if (!filter_var($testTo, FILTER_VALIDATE_EMAIL)) {
        ss_line('Empfaenger', 'ungueltig', 'fail');
    } elseif (!$login['ok']) {
        ss_line('Versand', 'uebersprungen - Anmeldung fehlgeschlagen', 'fail');
    } else {
        $base = rtrim((string)(getenv('APP_URL') ?: 'https://glulando.de'), '/');
        $r = $smtp->send([
            'from'      => $wanted,
            'from_name' => (string)($acc->from_name ?? '') !== '' ? (string)$acc->from_name : $domain,
            'to'        => $testTo,
            'subject'   => 'Autoresponder-Test ueber SMTP',
            'html'      => '<p>Testmail des Autoresponders. Wenn du das liest, funktioniert der SMTP-Weg.</p>'
                         . '<p>Pruef-Link (soll direkt auf unsere Adresse zeigen, nicht ueber den Anbieter umgeschrieben): <a href="' . $base . '/unsubscribe">' . $base . '/unsubscribe</a></p>',
            'text'      => "Testmail des Autoresponders. Wenn du das liest, funktioniert der SMTP-Weg.\n{$base}/unsubscribe",
            'unsub_url' => $base . '/unsubscribe',
        ]);
        $testOk = $r['ok'];
        ss_line('Versand', $r['ok'] ? 'ANGENOMMEN, ' . $r['message_id'] : $r['error'], $r['ok'] ? 'ok' : 'fail');
        if ($r['ok']) {
            echo "      Im Posteingang pruefen: Ordner (Spam?), Abmelden-Hinweis im Kopf, und dass der Link\n";
            echo "      oben auf {$base}/unsubscribe zeigt (nicht auf eine Adresse des Anbieters).\n";
        } else {
            echo "      Haeufige Ursache: Domain '{$sub}' beim Anbieter noch nicht verifiziert, oder die\n";
            echo "      Absenderadresse '{$wanted}' liegt nicht auf einer dort verifizierten Domain.\n";
        }
    }
}

// ── Aktivieren ──
ss_section('5) Aktivierung');
if (!$apply) {
    echo "  Nur Pruefung. Mit --test=<adresse> --apply wird das Konto auf SMTP gestellt.\n\n";
    exit(0);
}
$missing = [];
if (!$login['ok']) $missing[] = 'SMTP-Anmeldung';
if (!$testOk)      $missing[] = 'erfolgreiche Testmail (--test=<adresse> angeben)';
if ($missing) {
    echo "  \033[31mNicht aktiviert\033[0m — es fehlt: " . implode(', ', $missing) . ".\n\n";
    exit(1);
}

$userId = (int)$acc->user_id;
$db->execute(
    "UPDATE autoresponder_accounts
        SET provider = 'smtp', domain_status = 'verified',
            domain_verified_at = COALESCE(domain_verified_at, NOW()), domain_checked_at = NOW()
      WHERE webapp_id = ?",
    [$webappId]
);

$d = $db->queryOne('SELECT id FROM ar_domains WHERE webapp_id = ? AND domain = ? LIMIT 1', [$webappId, $domain]);
if ($d) {
    $domainId = (int)$d->id;
    $db->execute("UPDATE ar_domains SET status = 'verified', verified_at = COALESCE(verified_at, NOW()), checked_at = NOW(), updated_at = NOW() WHERE id = ?", [$domainId]);
} else {
    $domainId = (int)$db->insert(
        "INSERT INTO ar_domains (user_id, webapp_id, domain, status, domain_token, verified_at, checked_at)
         VALUES (?, ?, ?, 'verified', ?, NOW(), NOW())",
        [$userId, $webappId, $domain, bin2hex(random_bytes(16))]
    );
}

$s = $db->queryOne('SELECT id FROM ar_senders WHERE webapp_id = ? AND domain_id = ? AND from_local = ? LIMIT 1', [$webappId, $domainId, $local]);
if ($s) {
    $senderId = (int)$s->id;
} else {
    $senderId = (int)$db->insert(
        'INSERT INTO ar_senders (user_id, webapp_id, domain_id, from_local, from_name, reply_to, is_default) VALUES (?, ?, ?, ?, ?, NULL, 0)',
        [$userId, $webappId, $domainId, $local, (string)($acc->from_name ?? '') !== '' ? (string)$acc->from_name : $domain]
    );
}
$db->execute('UPDATE ar_senders SET is_default = (id = ?) WHERE user_id = ?', [$senderId, $userId]);

ss_line('provider', 'smtp', 'ok');
ss_line('domain_status', 'verified', 'ok');
ss_line('ar_domains', "#{$domainId} {$domain} = verified", 'ok');
ss_line('ar_senders', "#{$senderId} {$local}@{$domain} ist Standard", 'ok');
echo "\n  Das Konto sendet jetzt ueber SMTP, mit Aufwaermung (kleine Tagesmenge am Anfang).\n\n";
