<?php
/**
 * glulando.de — ArDnsCheck v1.0 (26.08.2026)
 *
 * Prueft DNS-Eintraege einer Absenderdomain und leitet daraus den
 * Gesamtstand ab. Herausgeloest aus ArDomainService, damit dieser klein
 * und lesbar bleibt.
 *
 * "Enthaelt" statt "ist gleich" bei TXT: viele Anbieter haengen
 * Anfuehrungszeichen an oder splitten lange Werte.
 *
 * Fail-silent: eine nicht erreichbare Zone liefert "nicht gefunden",
 * niemals eine Ausnahme.
 */

namespace Glulando\Services;

class ArDnsCheck
{
    /**
     * @param array $records Ausgabe von SendingDomainService::records()
     * @return array<string,bool|null> true = gefunden, false = fehlt, null = offen
     */
    public static function run(array $records): array
    {
        $out = [];
        foreach ($records as $r) {
            $key = (string)($r['key'] ?? '');
            if ($key === '') continue;
            if (!empty($r['pending_setup'])) { $out[$key] = null; continue; }

            $host = (string)($r['host'] ?? '');
            $val  = (string)($r['value'] ?? '');

            $out[$key] = (($r['type'] ?? '') === 'TXT')
                ? self::txtHas($host, $key === 'dmarc' ? 'v=DMARC1' : $val)
                : self::cnameHas($host, $val);
        }
        return $out;
    }

    /**
     * Gesamtstand. `verified` erst, wenn ALLE Pflichteintraege stehen —
     * DKIM allein reicht nicht, Inhaberschaft allein auch nicht. DMARC
     * bleibt aussen vor, es ist freiwillig.
     */
    public static function status(array $checks): string
    {
        if ($checks === []) return 'pending';
        $hasNull = false;
        foreach ($checks as $k => $v) {
            if ($k === 'dmarc') continue;
            if ($v === null) { $hasNull = true; continue; }
            if ($v === false) return 'pending';
        }
        return $hasNull ? 'pending' : 'verified';
    }

    private static function txtHas(string $host, string $needle): bool
    {
        if ($needle === '') return false;
        foreach (self::lookup($host, DNS_TXT) as $row) {
            $v = (string)($row['txt'] ?? '');
            if ($v !== '' && stripos($v, $needle) !== false) return true;
        }
        return false;
    }

    private static function cnameHas(string $host, string $target): bool
    {
        $target = rtrim(mb_strtolower($target), '.');
        if ($target === '') return false;
        foreach (self::lookup($host, DNS_CNAME) as $row) {
            $t = rtrim(mb_strtolower((string)($row['target'] ?? '')), '.');
            if ($t !== '' && $t === $target) return true;
        }
        return false;
    }

    private static function lookup(string $host, int $type): array
    {
        if ($host === '') return [];
        try {
            $res = @dns_get_record($host, $type);
            return is_array($res) ? $res : [];
        } catch (\Throwable $e) {
            return [];
        }
    }
}
