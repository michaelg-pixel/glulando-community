<?php
/**
 * Leadtabo — DB-Wrapper
 * Path: public/leadtabo/lib/db.php
 *
 * Dünner Wrapper um die bestehende Glulando-DB-Singleton
 * (\Glulando\Core\Database). KEINE zweite PDO-Connection.
 *
 * - PHP-Autoload + .env werden bereits durch public/index.php geladen,
 *   wenn Leadtabo über glulando.de/leadtabo/* aufgerufen wird.
 * - Für CLI/Standalone-Aufrufe lädt das File die Bootstrap fallback-weise.
 *
 * Nutzung:
 *     require __DIR__ . '/lib/db.php';
 *     $db = Leadtabo\Db::pdo();                       // raw PDO
 *     $row = Leadtabo\Db::queryOne('SELECT ...', [$id]);
 *     Leadtabo\Db::audit('lead.created', ['lead_id' => 42]);
 *
 * Version: 1.0
 */

namespace Leadtabo;

if (!class_exists('Leadtabo\\Db')) {

// ── Bootstrap-Fallback für CLI / direkte Aufrufe ────────────────────
if (!class_exists('\\Glulando\\Core\\Database')) {
    $autoload = __DIR__ . '/../../../vendor/autoload.php';
    if (is_file($autoload)) {
        require_once $autoload;
    }
    $envFile = __DIR__ . '/../../../.env';
    if (is_file($envFile)) {
        foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
            putenv(trim($line));
        }
    }
}

final class Db
{
    /** Raw PDO (Glulando-Singleton) */
    public static function pdo(): \PDO
    {
        return \Glulando\Core\Database::getInstance()->getPdo();
    }

    /** SELECT → Liste von Objects */
    public static function query(string $sql, array $params = []): array
    {
        return \Glulando\Core\Database::getInstance()->query($sql, $params);
    }

    /** SELECT → einzelnes Object oder null */
    public static function queryOne(string $sql, array $params = []): ?object
    {
        return \Glulando\Core\Database::getInstance()->queryOne($sql, $params);
    }

    /** INSERT/UPDATE/DELETE → affected rows */
    public static function execute(string $sql, array $params = []): int
    {
        return \Glulando\Core\Database::getInstance()->execute($sql, $params);
    }

    /** INSERT → last insert id */
    public static function insert(string $sql, array $params = []): int
    {
        return \Glulando\Core\Database::getInstance()->insert($sql, $params);
    }

    public static function beginTransaction(): bool
    {
        return \Glulando\Core\Database::getInstance()->beginTransaction();
    }

    public static function commit(): bool
    {
        return \Glulando\Core\Database::getInstance()->commit();
    }

    public static function rollBack(): bool
    {
        return \Glulando\Core\Database::getInstance()->rollBack();
    }

    // ── Leadtabo-spezifische Helpers ────────────────────────────────

    /**
     * SHA-256-Hash der Client-IP für DSGVO-konformes Logging.
     */
    public static function ipHash(?string $ip = null): ?string
    {
        $ip = $ip ?: ($_SERVER['REMOTE_ADDR'] ?? null);
        return $ip ? hash('sha256', $ip) : null;
    }

    /**
     * Audit-Eintrag schreiben. Wirft niemals — Audit-Failures dürfen
     * den Request nicht killen.
     */
    public static function audit(
        string $event,
        array $payload = [],
        ?int $tenantId = null,
        ?int $leadId = null,
        string $severity = 'info'
    ): void {
        try {
            self::execute(
                'INSERT INTO leadtabo_audit_log
                    (tenant_id, lead_id, event, severity, payload, ip_hash)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $tenantId,
                    $leadId,
                    $event,
                    $severity,
                    $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null,
                    self::ipHash(),
                ]
            );
        } catch (\Throwable $e) {
            error_log('[Leadtabo audit] ' . $e->getMessage());
        }
    }

    /**
     * Frühvogel-Slot atomar belegen. Race-Condition-frei via UPDATE
     * mit ORDER BY + LIMIT 1 + WHERE claimed_at IS NULL.
     *
     * @return int|null  belegter Slot (1..50) oder null wenn ausverkauft
     */
    public static function claimFounderSlot(int $leadId, ?int $tenantId = null): ?int
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            // Nächsten freien Slot finden (mit Row-Lock)
            $stmt = $pdo->prepare(
                'SELECT slot_no FROM leadtabo_founder_slots
                 WHERE claimed_at IS NULL
                 ORDER BY slot_no ASC LIMIT 1 FOR UPDATE'
            );
            $stmt->execute();
            $row = $stmt->fetch(\PDO::FETCH_OBJ);

            if (!$row) {
                $pdo->commit();
                return null; // ausverkauft
            }

            $stmt = $pdo->prepare(
                'UPDATE leadtabo_founder_slots
                 SET tenant_id = ?, lead_id = ?, claimed_at = NOW()
                 WHERE slot_no = ? AND claimed_at IS NULL'
            );
            $stmt->execute([$tenantId, $leadId, $row->slot_no]);

            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                return null; // Race lost
            }

            $pdo->commit();
            return (int) $row->slot_no;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[Leadtabo claimFounderSlot] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Anzahl noch freier Frühvogel-Slots (für Counter-Anzeige).
     */
    public static function founderSlotsLeft(): int
    {
        $row = self::queryOne(
            'SELECT COUNT(*) AS c FROM leadtabo_founder_slots WHERE claimed_at IS NULL'
        );
        return (int) ($row->c ?? 0);
    }

    /**
     * Prüft ob die leadtabo_*-Tabellen existieren (Setup-Check).
     */
    public static function isInstalled(): bool
    {
        try {
            $row = self::queryOne(
                "SELECT COUNT(*) AS c
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME LIKE 'leadtabo\\_%'"
            );
            return (int) ($row->c ?? 0) >= 5;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

} // class_exists guard
