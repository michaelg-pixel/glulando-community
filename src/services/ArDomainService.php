<?php
/**
 * glulando.de — ArDomainService v1.0 (26.08.2026)
 *
 * Mehrere Absenderdomains je Autoresponder-Konto (Tabelle `ar_domains`).
 *
 * ABGRENZUNG zu SendingDomainService: der verwaltet die EINE Domain im
 * autoresponder_accounts-Datensatz und bleibt unveraendert in Betrieb —
 * bestehende Konten senden weiter, auch wenn hier noch nichts steht. Die
 * Anzeige der DNS-Eintraege wird von dort wiederverwendet
 * (records/normalize), damit nur EINE Stelle festlegt, was der Kunde
 * eintragen muss. Die Pruefung selbst liegt in ArDnsCheck.
 *
 * PRUEFUNG PRO DOMAIN, nicht pro Adresse: DKIM haengt an der Domain. Zehn
 * Absender unter derselben Domain teilen sich eine Verifizierung — sonst
 * muesste der Kunde dieselben CNAMEs mehrfach setzen.
 *
 * IMPRESSUM: `imprint` bleibt NULL, solange die Domain das Impressum des
 * Kontos mitbenutzt. Nur wer unter zwei Marken sendet, hinterlegt ein
 * eigenes. Der Normalfall bleibt ohne Mehraufwand.
 *
 * Fail-silent: DNS- und AWS-Fehler werden zu Text, nie zu Ausnahmen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArDomainService
{
    /** Obergrenze je Konto. Schuetzt vor Missbrauch als Domain-Parkplatz. */
    public const MAX_DOMAINS = 10;

    /** Mindestabstand zwischen zwei Live-Pruefungen derselben Domain. */
    private const CHECK_COOLDOWN = 4;

    // ────────────────────────────────────────────── lesen

    /** @return array<int,object> */
    public static function all(int $userId): array
    {
        if ($userId <= 0) return [];
        try {
            return Database::getInstance()->query(
                "SELECT * FROM ar_domains WHERE user_id = ? ORDER BY id ASC",
                [$userId]
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[ArDomain] all: ' . $e->getMessage());
            return [];
        }
    }

    public static function one(int $userId, int $id): ?object
    {
        if ($userId <= 0 || $id <= 0) return null;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT * FROM ar_domains WHERE id = ? AND user_id = ? LIMIT 1",
                [$id, $userId]
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            error_log('[ArDomain] one: ' . $e->getMessage());
            return null;
        }
    }

    /** Darstellung fuer die Oberflaeche, inklusive der zu setzenden Eintraege. */
    public static function present(object $d, bool $withRecords = true): array
    {
        return [
            'id'          => (int)$d->id,
            'domain'      => (string)$d->domain,
            'status'      => (string)$d->status,
            'verified'    => (string)$d->status === 'verified',
            'imprint'     => $d->imprint !== null ? (string)$d->imprint : '',
            'own_imprint' => $d->imprint !== null && trim((string)$d->imprint) !== '',
            'checked_at'  => $d->checked_at ?? null,
            'mail_from'   => SendingDomainService::MAIL_FROM,
            'records'     => $withRecords ? SendingDomainService::records(
                (string)$d->domain,
                (string)($d->domain_token ?? ''),
                (string)($d->dkim_tokens ?? '')
            ) : [],
        ];
    }

    // ────────────────────────────────────────────── schreiben

    /**
     * Domain hinzufuegen.
     *
     * @return array{ok:bool,error?:string,id?:int}
     */
    public static function add(int $userId, int $webappId, string $raw): array
    {
        $domain = SendingDomainService::normalize($raw);

        if ($domain === '') {
            return ['ok' => false, 'error' => 'Bitte eine Domain eintragen, z. B. deine-firma.de'];
        }
        if (!preg_match('/^(?=.{4,190}$)([a-z0-9](-?[a-z0-9])*\.)+[a-z]{2,24}$/', $domain)) {
            return ['ok' => false, 'error' => 'Das sieht nicht wie eine Domain aus. Ohne https:// und ohne Pfad eintragen.'];
        }
        if (!self::allowed($domain)) {
            return ['ok' => false, 'error' => 'Unter einer Freemail-Adresse kann nicht versendet werden. Du brauchst eine eigene Domain.'];
        }

        try {
            $db = Database::getInstance();

            $dup = $db->queryOne(
                "SELECT id FROM ar_domains WHERE user_id = ? AND domain = ? LIMIT 1",
                [$userId, $domain]
            );
            if ($dup) return ['ok' => false, 'error' => 'Diese Domain ist bereits eingetragen.'];

            $cnt = $db->queryOne("SELECT COUNT(*) AS c FROM ar_domains WHERE user_id = ?", [$userId]);
            if ($cnt && (int)$cnt->c >= self::MAX_DOMAINS) {
                return ['ok' => false, 'error' => 'Mehr als ' . self::MAX_DOMAINS . ' Domains sind nicht vorgesehen.'];
            }

            $id = (int)$db->insert(
                "INSERT INTO ar_domains (user_id, webapp_id, domain, status, domain_token)
                 VALUES (?, ?, ?, 'pending', ?)",
                [$userId, max(0, $webappId), $domain, bin2hex(random_bytes(16))]
            );
            return ['ok' => true, 'id' => $id];
        } catch (\Throwable $e) {
            error_log('[ArDomain] add: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Domain konnte nicht gespeichert werden.'];
        }
    }

    /**
     * DNS jetzt abfragen und Stand fortschreiben. Sobald die Inhaberschaft
     * steht, wird die SES-Identitaet angelegt — erst dann, damit ein
     * Tippfehler keine verwaiste Identitaet bei AWS hinterlaesst.
     *
     * @return array{ok:bool,domain?:array,checks?:array,message?:string,error?:string}
     */
    public static function check(int $userId, int $id): array
    {
        $d = self::one($userId, $id);
        if (!$d) return ['ok' => false, 'error' => 'Domain nicht gefunden.'];

        $last = !empty($d->checked_at) ? strtotime((string)$d->checked_at) : 0;
        if ($last && (time() - $last) < self::CHECK_COOLDOWN) {
            return [
                'ok'      => true,
                'domain'  => self::present($d),
                'checks'  => [],
                'message' => 'Gerade geprüft. Bitte einen Moment warten.',
            ];
        }

        $records = SendingDomainService::records(
            (string)$d->domain,
            (string)($d->domain_token ?? ''),
            (string)($d->dkim_tokens ?? '')
        );
        $checks = ArDnsCheck::run($records);

        $prepared = false;
        if (empty($d->dkim_tokens) && ($checks['owner'] ?? false) === true) {
            $prepared = self::provision($d);
            if ($prepared) {
                $d = self::one($userId, $id) ?: $d;
                $records = SendingDomainService::records(
                    (string)$d->domain,
                    (string)($d->domain_token ?? ''),
                    (string)($d->dkim_tokens ?? '')
                );
                // Die eben erzeugten CNAMEs koennen noch nicht im DNS stehen.
                // Ein zweiter Lauf waere nur langsam und ergebnislos.
                $new = [];
                foreach ($records as $r) {
                    $k = (string)($r['key'] ?? '');
                    if ($k === '') continue;
                    $new[$k] = array_key_exists($k, $checks) ? $checks[$k] : false;
                }
                $checks = $new;
            }
        }

        $status = ArDnsCheck::status($checks);
        self::persist($id, $status);
        $d->status     = $status;
        $d->checked_at = date('Y-m-d H:i:s');

        return [
            'ok'      => true,
            'domain'  => self::present($d),
            'checks'  => $checks,
            'message' => self::message($status, $prepared),
        ];
    }

    /**
     * Domain entfernen. Die zugehoerigen Absender fallen mit — eine Adresse
     * ohne bestaetigte Domain ist wertlos und wuerde beim Versand ohnehin
     * abgewiesen. Der Kunde wird im UI darauf hingewiesen.
     */
    public static function remove(int $userId, int $id): bool
    {
        if (!self::one($userId, $id)) return false;
        try {
            $db = Database::getInstance();
            $db->execute("DELETE FROM ar_senders WHERE user_id = ? AND domain_id = ?", [$userId, $id]);
            $db->execute("DELETE FROM ar_domains WHERE user_id = ? AND id = ?", [$userId, $id]);
            return true;
        } catch (\Throwable $e) {
            error_log('[ArDomain] remove: ' . $e->getMessage());
            return false;
        }
    }

    /** Eigenes Impressum setzen. Leerer Text = wieder das des Kontos nutzen. */
    public static function setImprint(int $userId, int $id, string $imprint): bool
    {
        if (!self::one($userId, $id)) return false;

        $v = str_replace(["\r\n", "\r"], "\n", trim($imprint));
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $v) ?? '';
        $v = trim(preg_replace('/\n{3,}/', "\n\n", $v) ?? '');
        $v = mb_substr($v, 0, 1200);

        try {
            Database::getInstance()->execute(
                "UPDATE ar_domains SET imprint = ?, updated_at = NOW() WHERE user_id = ? AND id = ?",
                [$v !== '' ? $v : null, $userId, $id]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ArDomain] setImprint: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── intern

    private static function allowed(string $domain): bool
    {
        static $blocked = [
            'gmail.com', 'googlemail.com', 'web.de', 'gmx.de', 'gmx.net', 'gmx.at',
            't-online.de', 'yahoo.de', 'yahoo.com', 'outlook.de', 'outlook.com',
            'hotmail.de', 'hotmail.com', 'icloud.com', 'aol.com', 'freenet.de',
            'glulando.de',
        ];
        return !in_array($domain, $blocked, true);
    }

    /**
     * SES-Identitaet anlegen und die DKIM-Tokens an DIESER Domainzeile
     * speichern. Bewusst nicht ueber SesIdentityService — der schreibt in
     * autoresponder_accounts und kennt nur die eine Domain.
     */
    private static function provision(object $d): bool
    {
        $domain = SendingDomainService::normalize((string)$d->domain);
        if ($domain === '') return false;

        try {
            $ses = new AwsSesClient();
            if (!$ses->configured()) return false;

            $r = $ses->createIdentity($domain);
            if (empty($r['ok'])) {
                error_log('[ArDomain] createIdentity ' . $domain . ': ' . (string)($r['error'] ?? ''));
                return false;
            }

            $tokens = $r['tokens'] ?? [];
            if (!$tokens) {
                $g = $ses->getIdentity($domain);
                $tokens = $g['tokens'] ?? [];
            }
            if (!$tokens) return false;

            $value = implode(',', array_slice(array_map('strval', $tokens), 0, 3));
            if ($value === '') return false;

            Database::getInstance()->execute(
                "UPDATE ar_domains SET dkim_tokens = ?, updated_at = NOW() WHERE id = ?",
                [$value, (int)$d->id]
            );

            // Scheitert die Bounce-Subdomain, ist der Versand trotzdem
            // moeglich (SES nutzt dann amazonses.com). Nur protokollieren.
            $mf = $ses->setMailFrom($domain);
            if (empty($mf['ok'])) {
                error_log('[ArDomain] MAIL FROM ' . $domain . ': ' . (string)($mf['error'] ?? ''));
            }
            return true;
        } catch (\Throwable $e) {
            error_log('[ArDomain] provision: ' . $e->getMessage());
            return false;
        }
    }

    private static function persist(int $id, string $status): void
    {
        try {
            Database::getInstance()->execute(
                "UPDATE ar_domains
                    SET status = ?,
                        verified_at = CASE WHEN ? = 'verified'
                             THEN COALESCE(verified_at, NOW()) ELSE NULL END,
                        checked_at = NOW(), updated_at = NOW()
                  WHERE id = ?",
                [$status, $status, $id]
            );
        } catch (\Throwable $e) {
            error_log('[ArDomain] persist: ' . $e->getMessage());
        }
    }

    private static function message(string $status, bool $prepared): string
    {
        if ($status === 'verified') {
            return 'Domain bestätigt. Du kannst jetzt Absender unter dieser Domain anlegen.';
        }
        if ($prepared) {
            return 'Inhaberschaft bestätigt. Jetzt noch die drei DKIM-Einträge setzen.';
        }
        return 'Noch nicht alle Einträge gefunden. Das kann je nach Anbieter einige Stunden dauern.';
    }
}
