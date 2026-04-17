<?php
/**
 * glulando.de — DNS-Check fuer Mail-Deliverability
 *
 * Prueft per dig/DNS-Lookup:
 *   - SPF   (TXT an glulando.de, muss include:spf.mailjet.com enthalten)
 *   - DKIM  (TXT an mailjet._domainkey.glulando.de)
 *   - DMARC (TXT an _dmarc.glulando.de)
 *
 * Aufruf: php cli/dns-mailcheck.php
 *         php cli/dns-mailcheck.php meine-subdomain.glulando.de  (andere Domain pruefen)
 */

$domain = $argv[1] ?? 'glulando.de';

echo "\n\033[1;35m=== DNS-Check fuer {$domain} ===\033[0m\n\n";

function dns_lookup(string $fqdn, string $type = 'TXT'): array
{
    $records = @dns_get_record($fqdn, DNS_TXT);
    if (!$records) return [];
    return array_map(fn($r) => $r['txt'] ?? '', $records);
}

function line(string $label, string $value, string $state = 'info'): void
{
    $icon = match($state) {
        'ok'    => "\033[32m\xE2\x9C\x94\033[0m",
        'fail'  => "\033[31m\xE2\x9C\x97\033[0m",
        'warn'  => "\033[33m!\033[0m",
        default => "\xE2\x80\xA2",
    };
    printf("  %s  %s\n", $icon, $value);
}

// 1) SPF
echo "\033[1m1) SPF (glulando.de TXT)\033[0m\n";
$spf = dns_lookup($domain);
$spfFound = null;
foreach ($spf as $r) {
    if (str_starts_with(strtolower($r), 'v=spf1')) {
        $spfFound = $r;
        break;
    }
}
if ($spfFound) {
    line('', $spfFound, 'info');
    if (str_contains($spfFound, 'spf.mailjet.com')) {
        line('', 'include:spf.mailjet.com enthalten', 'ok');
    } else {
        line('', 'include:spf.mailjet.com FEHLT!', 'fail');
    }
} else {
    line('', 'Kein SPF-Record gefunden!', 'fail');
}

// 2) DKIM
echo "\n\033[1m2) DKIM (mailjet._domainkey.{$domain} TXT)\033[0m\n";
$dkim = dns_lookup("mailjet._domainkey.{$domain}");
if (!empty($dkim)) {
    $record = $dkim[0];
    line('', substr($record, 0, 80) . (strlen($record) > 80 ? '...' : ''), 'info');
    if (str_contains($record, 'k=rsa') && str_contains($record, 'p=')) {
        line('', 'DKIM-Public-Key vorhanden', 'ok');
    } else {
        line('', 'DKIM-Record hat unerwartetes Format', 'warn');
    }
} else {
    line('', 'Kein DKIM-Record gefunden (Selector: mailjet)!', 'fail');
    line('', 'Mailjet nutzt evtl. anderen Selector — im Dashboard nachschauen', 'warn');
}

// 3) DMARC
echo "\n\033[1m3) DMARC (_dmarc.{$domain} TXT)\033[0m\n";
$dmarc = dns_lookup("_dmarc.{$domain}");
$dmarcFound = null;
foreach ($dmarc as $r) {
    if (str_starts_with(strtolower($r), 'v=dmarc1')) {
        $dmarcFound = $r;
        break;
    }
}
if ($dmarcFound) {
    line('', $dmarcFound, 'ok');
    if (str_contains($dmarcFound, 'p=none')) {
        line('', 'Policy: none (Monitor-Modus, gut fuer Start)', 'ok');
    } elseif (str_contains($dmarcFound, 'p=quarantine')) {
        line('', 'Policy: quarantine (aktiv, aber nicht hart)', 'ok');
    } elseif (str_contains($dmarcFound, 'p=reject')) {
        line('', 'Policy: reject (streng)', 'ok');
    }
} else {
    line('', 'Kein DMARC-Record gefunden!', 'fail');
    line('', 'Loesung: in Cloudflare TXT _dmarc.' . $domain . ' hinzufuegen', 'info');
    line('', 'Wert: v=DMARC1; p=none', 'info');
}

// 4) MX (optional — pruefen ob kontakt@glulando.de Mails empfangen kann)
echo "\n\033[1m4) MX (empfaengt {$domain} ueberhaupt Mails?)\033[0m\n";
$mx = @dns_get_record($domain, DNS_MX);
if (!empty($mx)) {
    foreach ($mx as $m) {
        line('', "Prio {$m['pri']}: {$m['target']}", 'ok');
    }
} else {
    line('', "Kein MX-Record — {$domain} empfaengt KEINE Mails", 'warn');
    line('', "Kritisch wenn Mailjet Bestaetigungsmail an kontakt@{$domain} schickt!", 'fail');
    line('', "Fix: Cloudflare Email-Routing aktivieren oder MX setzen", 'info');
}

echo "\n";
