<?php
/**
 * glulando.de — ContactService v1.0 (25.08.2026)
 *
 * Kontaktzentrierte Datenschicht fuer den Autoresponder. Bis hierher war jeder
 * Empfaenger ein `users`-Datensatz — ein Lead ohne Konto konnte weder getaggt
 * noch in eine Sequenz eingebucht werden. `contacts` loest das.
 *
 * NICHT Aufgabe dieses Service:
 *   Versand      -> MailService / BulkMailService (unveraendert Mailjet)
 *   Sperrliste   -> MailSuppressionService (hier nur gespiegelt)
 *   Tag-Defs     -> TagService::ensureTag()/normalizeKey()
 *   Fremd-ESP    -> AutoresponderService (anderer Zweck, aehnlicher Name)
 *
 * TagService bleibt user-basiert, hier liegt die contact-basierte Entsprechung.
 * Gleiche Tabelle, getrennte UNIQUE-Keys (uniq_tag_user / uq_tag_contact).
 *
 * `status` = "darf angeschrieben werden". `consent_proof` = "womit belegt".
 * Getrennt, weil der WLC-Altbestand bespielbar ist, aber keinen Nachweis hat.
 *
 * Alle Schreib-Operationen sind idempotent und fail-silent.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContactService
{
    public const SENDABLE = 'confirmed';

    // ────────────────────────────────────────────── Normalisierung

    public static function normalizeEmail(string $email): string
    {
        return mb_substr(mb_strtolower(trim($email)), 0, 190);
    }

    public static function isValidEmail(string $email): bool
    {
        return (bool)filter_var($email, FILTER_VALIDATE_EMAIL)
            && !str_ends_with($email, '.invalid');
    }

    // ────────────────────────────────────────────── Anlegen / Finden

    /**
     * Anlegen oder ergaenzen. Ergaenzt nur, was fehlt — Name, Nachweis und
     * Abmeldung werden nie ueberschrieben, sonst setzt ein Import eine
     * Abmeldung zurueck.
     *
     * @param array $o name, user_id, status, consent_proof, consent_at,
     *                consent_ip, source, source_detail, meta
     */
    public static function upsert(int $webappId, string $email, array $o = []): int
    {
        $email = self::normalizeEmail($email);
        if ($webappId <= 0 || !self::isValidEmail($email)) return 0;

        $status = $o['status'] ?? 'pending';
        if (!in_array($status, ['pending','confirmed','unsubscribed','bounced','complained'], true)) {
            $status = 'pending';
        }
        $proof = $o['consent_proof'] ?? null;
        if ($proof !== null && !in_array($proof, ['doi','member','legacy'], true)) $proof = null;

        try {
            $db = Database::getInstance();
            $db->execute(
                "INSERT INTO contacts
                   (webapp_id, email, name, user_id, status, consent_proof,
                    consent_at, consent_ip, source, source_detail, meta, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE
                   name          = COALESCE(contacts.name, VALUES(name)),
                   user_id       = COALESCE(contacts.user_id, VALUES(user_id)),
                   status        = IF(contacts.status IN ('unsubscribed','bounced','complained'),
                                      contacts.status, VALUES(status)),
                   consent_proof = COALESCE(contacts.consent_proof, VALUES(consent_proof)),
                   consent_at    = COALESCE(contacts.consent_at, VALUES(consent_at)),
                   consent_ip    = COALESCE(contacts.consent_ip, VALUES(consent_ip)),
                   source        = COALESCE(contacts.source, VALUES(source)),
                   source_detail = COALESCE(contacts.source_detail, VALUES(source_detail)),
                   updated_at    = NOW()",
                [
                    $webappId,
                    $email,
                    isset($o['name']) && trim((string)$o['name']) !== '' ? mb_substr(trim((string)$o['name']), 0, 150) : null,
                    isset($o['user_id']) && (int)$o['user_id'] > 0 ? (int)$o['user_id'] : null,
                    $status,
                    $proof,
                    $o['consent_at']  ?? null,
                    isset($o['consent_ip'])  ? mb_substr((string)$o['consent_ip'], 0, 45) : null,
                    isset($o['source'])      ? mb_substr((string)$o['source'], 0, 60) : null,
                    isset($o['source_detail'])? mb_substr((string)$o['source_detail'], 0, 190) : null,
                    isset($o['meta']) && is_array($o['meta']) ? json_encode($o['meta'], JSON_UNESCAPED_UNICODE) : null,
                ]
            );
            return self::idOf($webappId, $email);
        } catch (\Throwable $e) {
            error_log('[ContactService] upsert: ' . $e->getMessage());
            return 0;
        }
    }

    public static function idOf(int $webappId, string $email): int
    {
        $email = self::normalizeEmail($email);
        if ($webappId <= 0 || $email === '') return 0;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT id FROM contacts WHERE webapp_id = ? AND email = ? LIMIT 1",
                [$webappId, $email]
            );
            return $row ? (int)$row->id : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function get(int $contactId): ?object
    {
        if ($contactId <= 0) return null;
        try {
            return Database::getInstance()->queryOne("SELECT * FROM contacts WHERE id = ? LIMIT 1", [$contactId]) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Mit einem spaeter angelegten Konto verbinden. */
    public static function linkUser(int $webappId, string $email, int $userId): bool
    {
        $email = self::normalizeEmail($email);
        if ($webappId <= 0 || $userId <= 0 || $email === '') return false;
        try {
            Database::getInstance()->execute(
                "UPDATE contacts SET user_id = ?, updated_at = NOW()
                 WHERE webapp_id = ? AND email = ? AND user_id IS NULL",
                [$userId, $webappId, $email]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ContactService] linkUser: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── Status

    /** DOI bestaetigen. Ein bestehender Nachweis bleibt erhalten. */
    public static function confirm(int $webappId, string $email, ?string $ip = null): bool
    {
        $email = self::normalizeEmail($email);
        if ($webappId <= 0 || $email === '') return false;
        try {
            Database::getInstance()->execute(
                "UPDATE contacts
                 SET status = 'confirmed',
                     consent_proof = 'doi',
                     consent_at = COALESCE(consent_at, NOW()),
                     consent_ip = COALESCE(consent_ip, ?),
                     updated_at = NOW()
                 WHERE webapp_id = ? AND email = ?
                   AND status NOT IN ('unsubscribed','bounced','complained')",
                [$ip !== null ? mb_substr($ip, 0, 45) : null, $webappId, $email]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ContactService] confirm: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Abmelden. Schreibt bewusst NICHT in mail_suppression — eine
     * Newsletter-Abmeldung darf Zugangs- und Kaufmails nicht blockieren.
     */
    public static function unsubscribe(int $webappId, string $email): bool
    {
        return self::setStatus($webappId, $email, 'unsubscribed');
    }

    /** Harte Sperre. Scope-Logik liegt im MailSuppressionService. */
    public static function suppress(int $webappId, string $email, string $reason, ?string $detail = null, string $source = 'ses'): bool
    {
        $email = self::normalizeEmail($email);
        if ($email === '') return false;

        $status = match ($reason) {
            'spam'                       => 'complained',
            'hard_bounce', 'invalid'     => 'bounced',
            default                      => 'unsubscribed',
        };
        self::setStatus($webappId, $email, $status);

        return MailSuppressionService::suppress($email, $reason, $detail, $webappId ?: null, $source);
    }

    public static function setStatus(int $webappId, string $email, string $status): bool
    {
        $email = self::normalizeEmail($email);
        if ($webappId <= 0 || $email === '') return false;
        if (!in_array($status, ['pending','confirmed','unsubscribed','bounced','complained'], true)) return false;
        try {
            Database::getInstance()->execute(
                "UPDATE contacts SET status = ?, updated_at = NOW() WHERE webapp_id = ? AND email = ?",
                [$status, $webappId, $email]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ContactService] setStatus: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── Tags

    /** Idempotent ueber uq_tag_contact. */
    public static function tag(int $contactId, int $webappId, string $key, string $source = 'system', ?string $label = null): bool
    {
        if ($contactId <= 0) return false;
        $tagId = TagService::ensureTag($webappId, $key, $label, $source === 'system');
        if (!$tagId) return false;
        try {
            Database::getInstance()->execute(
                "INSERT IGNORE INTO contact_tag_assignments (tag_id, contact_id, webapp_id, source, created_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$tagId, $contactId, $webappId, mb_substr($source, 0, 30)]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ContactService] tag: ' . $e->getMessage());
            return false;
        }
    }

    public static function untag(int $contactId, int $webappId, string $key): bool
    {
        $key = TagService::normalizeKey($key);
        if ($contactId <= 0 || $key === '') return false;
        try {
            Database::getInstance()->execute(
                "DELETE a FROM contact_tag_assignments a
                 JOIN contact_tags t ON t.id = a.tag_id
                 WHERE a.contact_id = ? AND t.webapp_id = ? AND t.tag_key = ?",
                [$contactId, $webappId, $key]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ContactService] untag: ' . $e->getMessage());
            return false;
        }
    }

    /** @return string[] Tag-Keys */
    public static function tagsOf(int $contactId, int $webappId): array
    {
        if ($contactId <= 0) return [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT t.tag_key FROM contact_tag_assignments a
                 JOIN contact_tags t ON t.id = a.tag_id
                 WHERE a.contact_id = ? AND t.webapp_id = ? ORDER BY t.tag_key",
                [$contactId, $webappId]
            );
            return array_map(fn($r) => (string)$r->tag_key, $rows ?: []);
        } catch (\Throwable $e) {
            return [];
        }
    }
}
