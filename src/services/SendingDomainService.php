<?php
/**
 * glulando.de — SendingDomainService v1.2 (04.09.2026)
 * v1.2: glulando.de stand in derselben Liste wie GMX und Gmail. Wer die
 *       eigene Plattform-Domain eintrug, las "Unter einer Freemail-Adresse
 *       kann nicht versendet werden" — eine Meldung, die auf die Eingabe
 *       nicht zutrifft und deshalb wie ein Defekt wirkt. Jetzt zwei
 *       getrennte Listen mit je eigener Begruendung. Zusaetzlich darf der
 *       Betreiber (role = superadmin) die Plattform-Domain verwenden; die
 *       Sperre schuetzt vor fremden Kunden, nicht vor dem Eigentuemer.
 * v1.1: Umlaute direkt als UTF-8. In einfachen Anfuehrungszeichen wird
 *       \u00e4 NICHT ausgewertet — der Kunde haette "bestaetigen" als
 *       "best\u00e4tigen" gelesen. Zusaetzlich Umlautdomains (IDN) ueber
 *       idn_to_ascii, sofern die intl-Erweiterung vorhanden ist.
 * v1.0: Erstfassung.
 *
 * Absenderdomain eines Autoresponder-Kontos: eintragen, DNS pruefen,
 * freischalten.
 *
 * WARUM EIGENE DOMAIN PFLICHT IST: Beschwerden und Bounces schlagen auf
 * der Domain des Absenders auf. Wuerden Kunden unter glulando.de senden,
 * traefe ein einziger schlechter Verteiler alle. Ausserdem ist die
 * Domainverifizierung die wirksamste Missbrauchsbremse — wer eine Domain
 * besitzt, legt keinen Wegwerf-Zugang an. Siehe AUTORESPONDER_PREISSTAFFEL §3.
 *
 * STUFEN DER PRUEFUNG:
 *   1. Inhaberschaft — TXT auf _glulando.<domain> mit unserem Token.
 *      Laeuft ohne AWS und ist deshalb heute schon nutzbar.
 *   2. DKIM — drei CNAMEs aus SES. Erscheinen erst, wenn `dkim_tokens`
 *      gefuellt ist (SES-Identitaet angelegt). Vorher wird der Schritt als
 *      "in Vorbereitung" gemeldet statt mit leeren Werten angezeigt.
 *   3. DMARC — TXT auf _dmarc.<domain>. Empfehlung, kein Zwang: ein zu
 *      frueh scharf gestellter DMARC-Satz kann bestehenden Versand des
 *      Kunden ueber andere Anbieter blockieren.
 *
 * `verified` wird NUR aus echten DNS-Antworten abgeleitet, nie aus einem
 * Klick. Ein Haken ohne Deckung waere schlimmer als kein Haken.
 *
 * Fail-silent nach aussen: DNS-Fehler melden "nicht gefunden", nie eine
 * Ausnahme — eine langsame Zone darf die Oberflaeche nicht zerlegen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SendingDomainService
{
    /** Praefix des Inhaberschafts-Records. Bewusst mit Unterstrich (kein Host). */
    private const TXT_HOST = '_glulando';

    /** Bounce-Subdomain liegt bei UNS — der Kunde braucht keinen SPF-Satz. */
    public const MAIL_FROM = 'bounce.glulando.de';

    /**
     * Freemail-Anbieter. Die Domain gehoert dem Kunden nicht, DKIM ist dort
     * nicht setzbar — frueh abfangen spart Support.
     */
    private const FREEMAIL = [
        'gmail.com', 'googlemail.com', 'web.de', 'gmx.de', 'gmx.net', 'gmx.at',
        't-online.de', 'yahoo.de', 'yahoo.com', 'outlook.de', 'outlook.com',
        'hotmail.de', 'hotmail.com', 'icloud.com', 'aol.com', 'freenet.de',
    ];

    /**
     * Eigene Plattform-Domains. Gesperrt aus Reputationsgruenden, NICHT weil
     * es Freemail waere — der Betreiber selbst darf sie nutzen.
     */
    private const PLATFORM = ['glulando.de'];

    // ────────────────────────────────────────────── Zustand

    /**
     * Vollstaendiger Zustand fuer die Oberflaeche.
     *
     * @param bool $live true = DNS jetzt abfragen (Knopf "Pruefen"),
     *                   false = nur gespeicherter Stand (Seitenaufruf).
     */
    public static function state(object $acc, bool $live = false): array
    {
        $domain = (string)($acc->sending_domain ?? '');
        $status = (string)($acc->domain_status ?? 'none');

        if ($domain === '') {
            return [
                'domain'     => null,
                'status'     => 'none',
                'records'    => [],
                'checks'     => [],
                'mail_from'  => self::MAIL_FROM,
                'checked_at' => null,
            ];
        }

        $records = self::records(
            $domain,
            (string)($acc->domain_token ?? ''),
            (string)($acc->dkim_tokens ?? '')
        );
        $checks = $live ? self::check($records) : [];

        if ($live) {
            $status = self::deriveStatus($checks);
            self::persist((int)$acc->user_id, $status);
        }

        return [
            'domain'     => $domain,
            'status'     => $status,
            'records'    => $records,
            'checks'     => $checks,
            'mail_from'  => self::MAIL_FROM,
            'checked_at' => $live ? date('c') : ($acc->domain_checked_at ?? null),
        ];
    }

    // ────────────────────────────────────────────── Eintragen

    /**
     * Domain setzen. Erzeugt einen neuen Token und setzt den Stand zurueck —
     * eine gewechselte Domain darf den Haken der alten nicht erben.
     *
     * @return array{ok:bool,error?:string}
     */
    public static function setDomain(int $userId, string $raw): array
    {
        $domain = self::normalize($raw);

        if ($domain === '') {
            return ['ok' => false, 'error' => 'Bitte eine Domain eintragen, z. B. deine-firma.de'];
        }
        if (!preg_match('/^(?=.{4,190}$)([a-z0-9](-?[a-z0-9])*\.)+[a-z]{2,24}$/', $domain)) {
            return ['ok' => false, 'error' => 'Das sieht nicht wie eine Domain aus. Ohne https:// und ohne Pfad eintragen.'];
        }
        if (in_array($domain, self::FREEMAIL, true)) {
            return ['ok' => false, 'error' => 'Unter einer Freemail-Adresse (GMX, Web.de, Gmail) kann nicht versendet werden. Du brauchst eine eigene Domain.'];
        }
        if (in_array($domain, self::PLATFORM, true) && !self::isOperator($userId)) {
            return ['ok' => false, 'error' => $domain . ' ist die Domain der Plattform und kann nicht als Absenderdomain genutzt werden. Bitte trage deine eigene Domain ein.'];
        }

        try {
            Database::getInstance()->execute(
                "UPDATE autoresponder_accounts
                    SET sending_domain = ?, domain_status = 'pending', domain_token = ?,
                        dkim_tokens = NULL, domain_verified_at = NULL,
                        domain_checked_at = NULL, updated_at = NOW()
                  WHERE user_id = ?",
                [$domain, self::newToken(), $userId]
            );
            return ['ok' => true];
        } catch (\Throwable $e) {
            error_log('[SendingDomain] setDomain: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Domain konnte nicht gespeichert werden.'];
        }
    }

    /**
     * Nur der Betreiber darf die Plattform-Domain als Absender setzen.
     * Bewusst eng auf `superadmin` — ein Tenant-Admin ist damit nicht gemeint.
     * Fehlschlag heisst "kein Betreiber": im Zweifel sperren, nicht oeffnen.
     */
    private static function isOperator(int $userId): bool
    {
        if ($userId <= 0) return false;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT role FROM users WHERE id = ? LIMIT 1",
                [$userId]
            );
            return $row !== null && (string)($row->role ?? '') === 'superadmin';
        } catch (\Throwable $e) {
            error_log('[SendingDomain] isOperator: ' . $e->getMessage());
            return false;
        }
    }

    /** Domain wieder entfernen (Wechsel oder Fehleingabe). */
    public static function clear(int $userId): bool
    {
        try {
            Database::getInstance()->execute(
                "UPDATE autoresponder_accounts
                    SET sending_domain = NULL, domain_status = 'none', domain_token = NULL,
                        dkim_tokens = NULL, domain_verified_at = NULL,
                        domain_checked_at = NULL, updated_at = NOW()
                  WHERE user_id = ?",
                [$userId]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[SendingDomain] clear: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── DNS

    /**
     * Die Eintraege, die der Kunde bei seinem Anbieter setzen muss.
     * `pending_setup` = wir koennen den Wert noch nicht nennen.
     */
    public static function records(string $domain, string $token, string $dkim = ''): array
    {
        $out = [[
            'key'      => 'owner',
            'type'     => 'TXT',
            'host'     => self::TXT_HOST . '.' . $domain,
            'short'    => self::TXT_HOST,
            'value'    => 'glulando-verify=' . $token,
            'title'    => 'Inhaberschaft bestätigen',
            'note'     => 'Beweist, dass die Domain dir gehört.',
            'required' => true,
        ]];

        $parts = array_values(array_filter(array_map('trim', explode(',', $dkim))));
        if ($parts) {
            foreach ($parts as $i => $t) {
                $out[] = [
                    'key'      => 'dkim' . ($i + 1),
                    'type'     => 'CNAME',
                    'host'     => $t . '._domainkey.' . $domain,
                    'short'    => $t . '._domainkey',
                    'value'    => $t . '.dkim.amazonses.com',
                    'title'    => 'DKIM ' . ($i + 1) . ' von ' . count($parts),
                    'note'     => 'Signiert deine Mails. Ohne DKIM landen sie im Spam.',
                    'required' => true,
                ];
            }
        } else {
            $out[] = [
                'key'           => 'dkim',
                'type'          => 'CNAME',
                'host'          => '',
                'short'         => '',
                'value'         => '',
                'title'         => 'DKIM-Signatur',
                'note'          => 'Wird vorbereitet, sobald die Inhaberschaft bestätigt ist.',
                'required'      => true,
                'pending_setup' => true,
            ];
        }

        $out[] = [
            'key'      => 'dmarc',
            'type'     => 'TXT',
            'host'     => '_dmarc.' . $domain,
            'short'    => '_dmarc',
            'value'    => 'v=DMARC1; p=none; rua=mailto:dmarc@' . $domain,
            'title'    => 'DMARC (empfohlen)',
            'note'     => 'Startet im Beobachtungsmodus und blockiert nichts. '
                        . 'Schärfer stellen erst nach einigen Wochen.',
            'required' => false,
        ];

        return $out;
    }

    /**
     * DNS abfragen. Ergebnis je Record-Key: true = gefunden, false = fehlt,
     * null = noch nicht pruefbar.
     *
     * Bewusst "enthaelt" statt "ist gleich": viele Anbieter haengen
     * Anfuehrungszeichen an oder splitten lange TXT-Werte.
     */
    private static function check(array $records): array
    {
        $out = [];
        foreach ($records as $r) {
            if (!empty($r['pending_setup'])) { $out[$r['key']] = null; continue; }
            $out[$r['key']] = $r['type'] === 'TXT'
                ? self::txtHas($r['host'], $r['key'] === 'dmarc' ? 'v=DMARC1' : $r['value'])
                : self::cnameHas($r['host'], $r['value']);
        }
        return $out;
    }

    private static function txtHas(string $host, string $needle): bool
    {
        foreach (self::lookup($host, DNS_TXT) as $row) {
            $v = (string)($row['txt'] ?? '');
            if ($v !== '' && stripos($v, $needle) !== false) return true;
        }
        return false;
    }

    private static function cnameHas(string $host, string $target): bool
    {
        $target = rtrim(mb_strtolower($target), '.');
        foreach (self::lookup($host, DNS_CNAME) as $row) {
            $t = rtrim(mb_strtolower((string)($row['target'] ?? '')), '.');
            if ($t !== '' && $t === $target) return true;
        }
        return false;
    }

    /** Gekapselt, damit ein DNS-Fehler nie nach oben durchschlaegt. */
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

    /**
     * Gesamtstand. `verified` erst, wenn ALLE Pflichteintraege stehen —
     * DKIM allein reicht nicht, Inhaberschaft allein auch nicht.
     * DMARC bleibt aussen vor, es ist freiwillig.
     */
    private static function deriveStatus(array $checks): string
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

    private static function persist(int $userId, string $status): void
    {
        try {
            Database::getInstance()->execute(
                "UPDATE autoresponder_accounts
                    SET domain_status = ?,
                        domain_verified_at = CASE WHEN ? = 'verified'
                             THEN COALESCE(domain_verified_at, NOW()) ELSE NULL END,
                        domain_checked_at = NOW(), updated_at = NOW()
                  WHERE user_id = ?",
                [$status, $status, $userId]
            );
        } catch (\Throwable $e) {
            error_log('[SendingDomain] persist: ' . $e->getMessage());
        }
    }

    // ────────────────────────────────────────────── Hilfen

    /**
     * https://, www., Pfade, Ports und Grossschreibung entfernen.
     * Umlautdomains werden nach Punycode uebersetzt — DNS kennt keine
     * Umlaute, eine Pruefung auf "müller.de" wuerde sonst immer scheitern.
     */
    public static function normalize(string $raw): string
    {
        $d = mb_strtolower(trim($raw));
        $d = preg_replace('#^[a-z]+://#', '', $d);
        $d = explode('/', $d)[0];
        $d = explode('?', $d)[0];
        $d = explode(':', $d)[0];
        $d = preg_replace('/^www\./', '', (string)$d);
        $d = trim((string)$d, ". \t\n\r\0\x0B");

        if ($d !== '' && !preg_match('/^[a-z0-9.\-]+$/', $d) && function_exists('idn_to_ascii')) {
            $ascii = @idn_to_ascii($d, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (is_string($ascii) && $ascii !== '') $d = mb_strtolower($ascii);
        }

        return $d;
    }

    private static function newToken(): string
    {
        return bin2hex(random_bytes(16));
    }
}
