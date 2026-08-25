<?php
/**
 * glulando.de — AutoresponderAccountService v1.1 (25.08.2026)
 * v1.1: setHermes() ersetzt durch hermesActivate()/hermesStop() mit Laufzeit.
 *       Ein reiner An/Aus-Schalter reicht bei einem Monatsabo nicht — ohne
 *       Ablaufdatum liefe Hermes nach dem letzten Rebill unbegrenzt weiter.
 *
 * Legt fuer jeden Autoresponder-Nutzer einen EIGENEN Mandanten an
 * (Tenant + Webapp) und loest ihn spaeter wieder auf.
 *
 * WARUM EIGENER MANDANT: `webapp_id` ist ueberall im System die
 * Mandantengrenze, und `contacts` hat `UNIQUE(webapp_id, email)`. Wuerden
 * Kundenkontakte auf der Community-Webapp landen, laegen sie in derselben
 * Liste wie die eigenen — und zwei Kunden mit derselben Adresse wuerden
 * kollidieren. Ein eigener Mandant je Nutzer loest beides strukturell.
 *
 * ABGRENZUNG zu ProvisioningService: der legt eine vollstaendige Community
 * mit Subdomain, KI-Config, Experten und Branding an (Glulando Lite, 599 EUR).
 * Hier entsteht nur ein Datencontainer ohne Community-Funktionen. Die
 * Oberflaeche liegt im Mitgliederbereich der Community, in der gekauft wurde.
 *
 * Der Nutzer bleibt Mitglied seiner Ursprungs-Community. Sein `users`-Datensatz
 * wird NICHT veraendert — kein Tenant-Wechsel, keine Rollenaenderung.
 *
 * Fail-silent nach aussen: Fehler werden geloggt und als null gemeldet, nie
 * als Ausnahme durchgereicht.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AutoresponderAccountService
{
    /** Free-Tier: Grenzen aus AUTORESPONDER_PREISSTAFFEL.md §2. */
    public const FREE_CONTACTS = 500;
    public const FREE_MAILS    = 2500;

    /**
     * Karenz nach dem rechnerischen Ablauf. Ein verspaeteter Rebill darf
     * den Zugang nicht am selben Tag abschalten — das trifft sonst
     * zahlende Kunden wegen einer Bankverzoegerung.
     */
    private const HERMES_GRACE_DAYS = 3;

    /** Praefix des internen Subdomain-Namensraums. Nie oeffentlich erreichbar. */
    private const SUB_PREFIX = 'ar-';

    /**
     * Konto des Nutzers holen. Gibt null zurueck, wenn keins existiert —
     * das ist der Normalfall vor der Aktivierung und kein Fehler.
     */
    public static function forUser(int $userId): ?object
    {
        if ($userId <= 0) return null;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT * FROM autoresponder_accounts
                 WHERE user_id = ? AND status = 'active' LIMIT 1",
                [$userId]
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            error_log('[ARAccount] forUser: ' . $e->getMessage());
            return null;
        }
    }

    /** Konto ueber die Kaeufer-E-Mail finden — Einstieg fuer DS24-Webhooks. */
    public static function forEmail(string $email): ?object
    {
        $email = mb_strtolower(trim($email));
        if ($email === '') return null;
        try {
            $u = Database::getInstance()->queryOne(
                "SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1",
                [$email]
            );
            return $u ? self::forUser((int)$u->id) : null;
        } catch (\Throwable $e) {
            error_log('[ARAccount] forEmail: ' . $e->getMessage());
            return null;
        }
    }

    /** Die webapp_id, unter der die Kontakte dieses Nutzers liegen. 0 = keins. */
    public static function webappIdFor(int $userId): int
    {
        $a = self::forUser($userId);
        return $a ? (int)$a->webapp_id : 0;
    }

    /**
     * Konto anlegen oder zurueckgeben. Idempotent — ein zweiter Kauf oder ein
     * wiederholter Webhook erzeugt keinen zweiten Mandanten.
     *
     * @param int $sourceWebappId Community, in der gekauft wurde (nur Herkunft)
     */
    public static function ensureFor(int $userId, int $sourceWebappId = 0): ?object
    {
        if ($userId <= 0) return null;

        $existing = self::forUser($userId);
        if ($existing) return $existing;

        $db = Database::getInstance();

        try {
            $user = $db->queryOne(
                "SELECT id, email, name, first_name FROM users WHERE id = ? LIMIT 1",
                [$userId]
            );
            if (!$user) return null;

            $label = trim((string)($user->first_name ?: $user->name ?: 'Autoresponder'));
            $label = mb_substr($label, 0, 60) . ' — Autoresponder';

            $db->beginTransaction();

            // Erst den Namen reservieren, dann schreiben. webapps.subdomain
            // ist UNIQUE — ein ungeprueft erzeugter Wert bricht die Transaktion.
            $sub = self::freeSubdomain($db, $userId);

            $tenantId = (int)$db->insert(
                "INSERT INTO tenants (name, subdomain, plan, subscription_status, status,
                                      owner_user_id, tos_accepted_at)
                 VALUES (?, ?, 'starter', 'active', 'active', ?, NOW())",
                [$label, mb_substr('t-' . $sub, 0, 100), $userId]
            );

            $webappId = (int)$db->insert(
                "INSERT INTO webapps (tenant_id, name, subdomain, niche, language, status,
                                      join_type, visibility, signup_source)
                 VALUES (?, ?, ?, 'Autoresponder', 'de', 'active',
                         'invite', 'secret', 'autoresponder')",
                [$tenantId, $label, $sub]
            );

            $db->insert(
                "INSERT INTO autoresponder_accounts
                    (user_id, webapp_id, source_webapp_id, tier,
                     contacts_limit, mails_limit_month, status, created_at, updated_at)
                 VALUES (?, ?, ?, 'free', ?, ?, 'active', NOW(), NOW())",
                [
                    $userId,
                    $webappId,
                    $sourceWebappId > 0 ? $sourceWebappId : null,
                    self::FREE_CONTACTS,
                    self::FREE_MAILS,
                ]
            );

            $db->commit();
            return self::forUser($userId);

        } catch (\Throwable $e) {
            try { $db->rollBack(); } catch (\Throwable $e2) { /* egal */ }
            error_log('[ARAccount] ensureFor: ' . $e->getMessage());
            return null;
        }
    }

    // ────────────────────────────────────────────── Hermes

    /**
     * Hermes freischalten oder verlaengern.
     *
     * Legt bei Bedarf zuerst das Konto an — wer Hermes kauft, ohne den
     * Autoresponder vorher aktiviert zu haben, soll nicht ins Leere laufen.
     *
     * @param string|null $paidUntil Naechstes Zahldatum aus dem IPN.
     *                               Ohne Angabe: ein Monat ab jetzt.
     */
    public static function hermesActivate(int $userId, ?string $paidUntil = null, ?string $orderId = null): bool
    {
        if ($userId <= 0) return false;
        if (!self::ensureFor($userId)) return false;

        $ts = $paidUntil ? strtotime($paidUntil) : false;
        if ($ts === false) $ts = strtotime('+1 month');
        $until = date('Y-m-d H:i:s', $ts + (self::HERMES_GRACE_DAYS * 86400));

        try {
            Database::getInstance()->execute(
                "UPDATE autoresponder_accounts
                 SET hermes_active = 1,
                     hermes_until = ?,
                     hermes_order_id = COALESCE(?, hermes_order_id),
                     updated_at = NOW()
                 WHERE user_id = ?",
                [$until, $orderId !== null ? mb_substr($orderId, 0, 60) : null, $userId]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ARAccount] hermesActivate: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Hermes beenden (Erstattung, Rueckbuchung, Kuendigungsende).
     *
     * Der Autoresponder selbst laeuft weiter — er ist ein eigenes Produkt.
     * Nur der Agent wird abgeschaltet.
     */
    public static function hermesStop(int $userId): bool
    {
        if ($userId <= 0) return false;
        try {
            Database::getInstance()->execute(
                "UPDATE autoresponder_accounts
                 SET hermes_active = 0, hermes_until = NULL, updated_at = NOW()
                 WHERE user_id = ?",
                [$userId]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ARAccount] hermesStop: ' . $e->getMessage());
            return false;
        }
    }

    /** Laeuft Hermes fuer dieses Konto gerade? Prueft auch das Ablaufdatum. */
    public static function hermesRuns(object $account): bool
    {
        if (empty($account->hermes_active)) return false;
        if (empty($account->hermes_until)) return true;
        return strtotime((string)$account->hermes_until) > time();
    }

    // ────────────────────────────────────────────── Stufen & Kontingent

    /** Stufe und Grenzen setzen (nach Kauf oder automatischem Stufenwechsel). */
    public static function setTier(int $userId, string $tier, int $contactsLimit, int $mailsLimit): bool
    {
        if ($userId <= 0 || $contactsLimit <= 0 || $mailsLimit <= 0) return false;
        try {
            Database::getInstance()->execute(
                "UPDATE autoresponder_accounts
                 SET tier = ?, contacts_limit = ?, mails_limit_month = ?, updated_at = NOW()
                 WHERE user_id = ?",
                [mb_substr($tier, 0, 20), $contactsLimit, $mailsLimit, $userId]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ARAccount] setTier: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Kontaktkontingent pruefen.
     *
     * Gibt Zahlen zurueck statt eines Ja/Nein, damit die Oberflaeche vor dem
     * Erreichen der Grenze warnen kann. Ein Nutzer, der erst beim Blockieren
     * erfaehrt, dass er voll ist, empfindet das als Ausfall.
     *
     * @return array{used:int,limit:int,left:int,exceeded:bool}
     */
    public static function contactUsage(object $account): array
    {
        $limit = (int)$account->contacts_limit;
        $used  = 0;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT COUNT(*) AS c FROM contacts
                 WHERE webapp_id = ? AND status NOT IN ('unsubscribed','bounced','complained')",
                [(int)$account->webapp_id]
            );
            $used = $row ? (int)$row->c : 0;
        } catch (\Throwable $e) {
            error_log('[ARAccount] contactUsage: ' . $e->getMessage());
        }
        return [
            'used'     => $used,
            'limit'    => $limit,
            'left'     => max(0, $limit - $used),
            'exceeded' => $used >= $limit,
        ];
    }

    /**
     * Freie interne Subdomain finden. Zufaellig statt fortlaufend, damit aus
     * dem Namen nicht die Kundenanzahl ablesbar ist.
     */
    private static function freeSubdomain(Database $db, int $userId): string
    {
        for ($i = 0; $i < 6; $i++) {
            $sub = self::SUB_PREFIX . $userId . '-' . bin2hex(random_bytes(3));
            if (!$db->queryOne("SELECT id FROM webapps WHERE subdomain = ? LIMIT 1", [$sub])) {
                return $sub;
            }
        }
        throw new \RuntimeException('Keine freie Subdomain gefunden.');
    }
}
