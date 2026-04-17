<?php
/**
 * glulando.de — DNS-Check fuer Mail-Deliverability
 *
 * Prueft SPF, DKIM, DMARC, MX
 * Aufruf: php cli/dns-mailcheck.php
 *         php cli/dns-mailcheck.php meine-subdomain.glulando.de
 */

$domain = $argv[1] ?? 'glulando.de';

echo "\n\033[1;35m=== DNS-Check fuer {$domain} ===\033[0m\n\n";

/**
 * Robuster TXT-Lookup: dns_get_record() mit dig-Fallback
 * PHP dns_get_record() versagt oft bei _dmarc / _domainkey Prefixes
 */
function dns_lookup(string $fqdn, string $type = 'TXT'): array
{
    // 1) PHP-nativer Lookup
    $records = @dns_get_record($fqdn, DNS_TXT);
    if (!empty($records)) {
        return array_map(fn($r) => $r['txt'] ?? '', $records);
    }

    // 2) Fallback: dig ueber Shell (zuverlaessiger bei Underscore-Prefixes)
    $escaped = escapeshellarg($fqdn);
    $out = @shell_exec("dig +short TXT {$escaped} @1.1.1.1 2>/dev/null");
    if (!$out || trim($out) === '') return [];

    $results = [];
    foreach (explode("\n", trim($out)) as $line) {
        $clean = trim($line, " \t\n\r\"");
        if ($clean !== '') $results[] = $clean;
    }
    return $results;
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
echo "\033[1m1) SPF ({$domain} TXT)\033[0m\n";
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

// 4) MX
echo "\n\033[1m4) MX (empfaengt {$domain} ueberhaupt Mails?)\033[0m\n";
$mx = @dns_get_record($domain, DNS_MX);
if (!empty($mx)) {
    foreach ($mx as $m) {
        line('', "Prio {$m['pri']}: {$m['target']}", 'ok');
    }
} else {
    line('', "Kein MX-Record — {$domain} empfaengt KEINE Mails", 'warn');
    line('', "Fix: Cloudflare Email-Routing aktivieren oder MX setzen", 'info');
}

echo "\n";
