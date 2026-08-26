<?php
/**
 * glulando.de — ArSenderService v1.0 (26.08.2026)
 *
 * Mehrere Absenderadressen je Autoresponder-Konto (Tabelle `ar_senders`),
 * jede haengt an einer Domain aus `ar_domains`.
 *
 * RUECKWAERTSKOMPATIBEL: solange ein Konto keine Zeile in `ar_senders`
 * hat, liefert resolve() die alten Felder aus autoresponder_accounts.
 * Bestehende Kampagnen laufen dadurch unveraendert weiter — der Umstieg
 * passiert erst, wenn der Kunde hier etwas anlegt.
 *
 * DER STANDARD IST PFLICHT: genau eine Adresse je Konto traegt
 * `is_default`. Ohne sie wuesste keine Sequenz ohne eigene Wahl, unter
 * welchem Namen sie senden soll. Wird der Standard geloescht, rueckt die
 * aelteste verbliebene Adresse nach.
 *
 * KOPFZEILEN-SICHERHEIT: Name und Antwort-an landen unveraendert im
 * Mailkopf. Zeilenumbrueche und Steuerzeichen werden deshalb beim
 * SPEICHERN entfernt, nicht erst beim Senden.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArSenderService
{
    /** Obergrenze je Konto. */
    public const MAX_SENDERS = 25;

    /** Postfach, solange keins gewaehlt wurde (wie im ArMailSender). */
    private const DEFAULT_LOCAL = 'kontakt';

    // ────────────────────────────────────────────── lesen

    /** Alle Absender mit Domaininformation. @return array<int,object> */
    public static function all(int $userId): array
    {
        if ($userId <= 0) return [];
        try {
            return Database::getInstance()->query(
                "SELECT s.*, d.domain, d.status AS domain_status, d.imprint AS domain_imprint
                   FROM ar_senders s
                   JOIN ar_domains d ON d.id = s.domain_id
                  WHERE s.user_id = ?
                  ORDER BY s.is_default DESC, s.id ASC",
                [$userId]
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[ArSender] all: ' . $e->getMessage());
            return [];
        }
    }

    public static function one(int $userId, int $id): ?object
    {
        if ($userId <= 0 || $id <= 0) return null;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT s.*, d.domain, d.status AS domain_status, d.imprint AS domain_imprint
                   FROM ar_senders s
                   JOIN ar_domains d ON d.id = s.domain_id
                  WHERE s.id = ? AND s.user_id = ? LIMIT 1",
                [$id, $userId]
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            error_log('[ArSender] one: ' . $e->getMessage());
            return null;
        }
    }

    public static function present(object $s): array
    {
        $verified = (string)($s->domain_status ?? '') === 'verified';
        return [
            'id'         => (int)$s->id,
            'domain_id'  => (int)$s->domain_id,
            'domain'     => (string)($s->domain ?? ''),
            'email'      => (string)$s->from_local . '@' . (string)($s->domain ?? ''),
            'from_local' => (string)$s->from_local,
            'from_name'  => (string)$s->from_name,
            'reply_to'   => (string)($s->reply_to ?? ''),
            'is_default' => (int)$s->is_default === 1,
            'verified'   => $verified,
            'sendable'   => $verified,
        ];
    }

    // ────────────────────────────────────────────── schreiben

    /**
     * Absender anlegen oder aendern.
     *
     * @param int $id 0 = neu
     * @return array{ok:bool,error?:string,id?:int}
     */
    public static function save(int $userId, int $webappId, int $id, array $in): array
    {
        $domainId = (int)($in['domain_id'] ?? 0);
        $domain   = ArDomainService::one($userId, $domainId);
        if (!$domain) return ['ok' => false, 'error' => 'Bitte eine eingetragene Domain wählen.'];

        $local = self::localPart((string)($in['from_local'] ?? ''));
        if ($local === '') {
            return ['ok' => false, 'error' => 'Bitte einen Postfachnamen angeben. Erlaubt sind '
                . 'Buchstaben, Ziffern, Punkt, Minus und Unterstrich.'];
        }

        $name = self::oneLine((string)($in['from_name'] ?? ''), 78);
        if ($name === '') {
            return ['ok' => false, 'error' => 'Bitte einen Absendernamen angeben. Er steht im '
                . 'Posteingang deiner Empfänger.'];
        }

        $reply = self::oneLine((string)($in['reply_to'] ?? ''), 190);
        if ($reply !== '' && !filter_var($reply, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Die Antwort-Adresse ist keine gültige E-Mail-Adresse.'];
        }

        try {
            $db = Database::getInstance();

            $dup = $db->queryOne(
                "SELECT id FROM ar_senders
                  WHERE user_id = ? AND domain_id = ? AND from_local = ? AND id <> ? LIMIT 1",
                [$userId, $domainId, $local, $id]
            );
            if ($dup) return ['ok' => false, 'error' => 'Diese Adresse gibt es bereits.'];

            if ($id > 0) {
                if (!self::one($userId, $id)) return ['ok' => false, 'error' => 'Absender nicht gefunden.'];
                $db->execute(
                    "UPDATE ar_senders
                        SET domain_id = ?, from_local = ?, from_name = ?, reply_to = ?, updated_at = NOW()
                      WHERE id = ? AND user_id = ?",
                    [$domainId, $local, $name, ($reply !== '' ? $reply : null), $id, $userId]
                );
                return ['ok' => true, 'id' => $id];
            }

            $cnt   = $db->queryOne("SELECT COUNT(*) AS c FROM ar_senders WHERE user_id = ?", [$userId]);
            $count = $cnt ? (int)$cnt->c : 0;
            if ($count >= self::MAX_SENDERS) {
                return ['ok' => false, 'error' => 'Mehr als ' . self::MAX_SENDERS . ' Absender sind nicht vorgesehen.'];
            }

            $newId = (int)$db->insert(
                "INSERT INTO ar_senders (user_id, webapp_id, domain_id, from_local, from_name, reply_to, is_default)
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$userId, max(0, $webappId), $domainId, $local, $name,
                 ($reply !== '' ? $reply : null), $count === 0 ? 1 : 0]
            );
            return ['ok' => true, 'id' => $newId];
        } catch (\Throwable $e) {
            error_log('[ArSender] save: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Absender konnte nicht gespeichert werden.'];
        }
    }

    /** Standard setzen. Genau eine Adresse je Konto traegt die Markierung. */
    public static function setDefault(int $userId, int $id): bool
    {
        if (!self::one($userId, $id)) return false;
        try {
            $db = Database::getInstance();
            $db->execute("UPDATE ar_senders SET is_default = 0 WHERE user_id = ?", [$userId]);
            $db->execute("UPDATE ar_senders SET is_default = 1, updated_at = NOW() WHERE id = ? AND user_id = ?", [$id, $userId]);
            return true;
        } catch (\Throwable $e) {
            error_log('[ArSender] setDefault: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Absender loeschen. War es der Standard, rueckt die aelteste
     * verbliebene Adresse nach — ein Konto ohne Standard koennte sonst
     * nichts mehr senden.
     */
    public static function remove(int $userId, int $id): bool
    {
        $s = self::one($userId, $id);
        if (!$s) return false;
        try {
            $db = Database::getInstance();
            $db->execute("DELETE FROM ar_senders WHERE id = ? AND user_id = ?", [$id, $userId]);

            if ((int)$s->is_default === 1) {
                $next = $db->queryOne(
                    "SELECT id FROM ar_senders WHERE user_id = ? ORDER BY id ASC LIMIT 1",
                    [$userId]
                );
                if ($next) {
                    $db->execute("UPDATE ar_senders SET is_default = 1 WHERE id = ?", [(int)$next->id]);
                }
            }
            return true;
        } catch (\Throwable $e) {
            error_log('[ArSender] remove: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── Versand

    /**
     * Absenderangaben fuer eine Sendung ermitteln.
     *
     * Reihenfolge: gewaehlte Adresse → Standard des Kontos → Altbestand aus
     * autoresponder_accounts. `imprint` ist NULL, wenn das des Kontos gilt;
     * der Aufrufer setzt es dann selbst ein.
     *
     * @return array{ok:bool,reason:string,from?:string,from_name?:string,
     *               reply_to?:string,imprint?:?string}
     */
    public static function resolve(object $acc, ?int $senderId = null): array
    {
        $userId = (int)($acc->user_id ?? 0);
        $row = null;

        if ($senderId !== null && $senderId > 0) {
            $row = self::one($userId, $senderId);
            if (!$row) {
                return ['ok' => false, 'reason' => 'Der gewählte Absender existiert nicht mehr.'];
            }
        } else {
            try {
                $row = Database::getInstance()->queryOne(
                    "SELECT s.*, d.domain, d.status AS domain_status, d.imprint AS domain_imprint
                       FROM ar_senders s
                       JOIN ar_domains d ON d.id = s.domain_id
                      WHERE s.user_id = ?
                      ORDER BY s.is_default DESC, s.id ASC LIMIT 1",
                    [$userId]
                ) ?: null;
            } catch (\Throwable $e) {
                error_log('[ArSender] resolve: ' . $e->getMessage());
            }
        }

        // Altbestand: Konto ohne eigene Absenderzeilen.
        if (!$row) {
            $domain = trim((string)($acc->sending_domain ?? ''));
            if ($domain === '' || (string)($acc->domain_status ?? 'none') !== 'verified') {
                return ['ok' => false, 'reason' => 'Absenderdomain ist noch nicht bestätigt.'];
            }
            $local = self::localPart((string)($acc->from_local ?? '')) ?: self::DEFAULT_LOCAL;
            return [
                'ok'        => true,
                'reason'    => '',
                'from'      => $local . '@' . $domain,
                'from_name' => trim((string)($acc->from_name ?? '')) ?: $domain,
                'reply_to'  => (string)($acc->reply_to ?? ''),
                'imprint'   => null,
            ];
        }

        if ((string)($row->domain_status ?? '') !== 'verified') {
            return ['ok' => false, 'reason' => 'Die Domain dieses Absenders ist noch nicht bestätigt.'];
        }

        $imprint = $row->domain_imprint !== null && trim((string)$row->domain_imprint) !== ''
            ? (string)$row->domain_imprint
            : null;

        return [
            'ok'        => true,
            'reason'    => '',
            'from'      => (string)$row->from_local . '@' . (string)$row->domain,
            'from_name' => (string)$row->from_name,
            'reply_to'  => (string)($row->reply_to ?? ''),
            'imprint'   => $imprint,
        ];
    }

    // ────────────────────────────────────────────── Hilfen

    private static function localPart(string $raw): string
    {
        $l = strtolower(trim($raw));
        $l = preg_replace('/[^a-z0-9._\-]/', '', $l) ?? '';
        $l = trim($l, '.-_');
        return $l !== '' ? mb_substr($l, 0, 64) : '';
    }

    private static function oneLine(string $raw, int $max): string
    {
        $v = preg_replace('/[\r\n\t\x00-\x1F\x7F]+/u', ' ', trim($raw)) ?? '';
        $v = trim(preg_replace('/\s{2,}/u', ' ', $v) ?? '');
        return $v !== '' ? mb_substr($v, 0, $max) : '';
    }
}
