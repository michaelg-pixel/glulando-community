<?php
/**
 * glulando.de — CLI: Trigger fuer Space AI-Config Defaults installieren
 *
 * Einmaliger Aufruf:
 *   php cli/install-space-ai-config-trigger.php
 *
 * Was wird installiert:
 *  1) AFTER INSERT ON community_spaces
 *     -> legt automatisch eine Default-Zeile in community_space_ai_config an
 *        (autopost_enabled=0, frequency=3, autopost_as=mix)
 *     -> Modal "KI Auto-Posts" funktioniert sofort fuer jeden neu erstellten Space.
 *     -> Deckt ALLE Insert-Pfade ab: SpacesController, ProvisioningService,
 *        AutonomousSpaceCreator, SpaceSeedingService, etc.
 *
 *  2) AFTER DELETE ON community_spaces
 *     -> raeumt community_space_ai_config beim Space-Loeschen mit auf
 *     -> verhindert Orphan-Zeilen (bisher wurde die Config nicht mitgeloescht).
 *
 * Hinweis: Bestehende Spaces ohne Config-Zeile wurden separat per Backfill versorgt
 * (siehe Mai 2026, alle Spaces mit autopost_enabled=0 als Default).
 */

require_once __DIR__ . '/../vendor/autoload.php';

// .env laden (gleiche Logik wie src/cron/run.php) — sonst greift Database.php den
// Fallback auf root/leer und PDO::__construct() schmeisst Access denied.
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

use Glulando\Core\Database;

$db = Database::getInstance()->getPdo();

echo "==> Installing Space AI-Config triggers...\n\n";

$triggers = [
    'tr_space_default_ai_config' => "
        CREATE TRIGGER tr_space_default_ai_config
        AFTER INSERT ON community_spaces
        FOR EACH ROW
            INSERT IGNORE INTO community_space_ai_config
              (space_id, webapp_id, enabled, autopost_enabled, autopost_frequency, autopost_as)
            VALUES
              (NEW.id, NEW.webapp_id, 1, 0, 3, 'mix')",

    'tr_space_delete_ai_config' => "
        CREATE TRIGGER tr_space_delete_ai_config
        AFTER DELETE ON community_spaces
        FOR EACH ROW
            DELETE FROM community_space_ai_config WHERE space_id = OLD.id",
];

foreach ($triggers as $name => $sql) {
    try {
        $db->exec("DROP TRIGGER IF EXISTS {$name}");
        $db->exec($sql);
        echo "  [OK] {$name}\n";
    } catch (\PDOException $e) {
        echo "  [FAIL] {$name}: " . $e->getMessage() . "\n";
        exit(1);
    }
}

echo "\n==> Verification:\n";
$rows = $db->query(
    "SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, EVENT_MANIPULATION, ACTION_TIMING
     FROM information_schema.TRIGGERS
     WHERE TRIGGER_SCHEMA = DATABASE()
       AND TRIGGER_NAME IN ('tr_space_default_ai_config','tr_space_delete_ai_config')"
)->fetchAll(\PDO::FETCH_ASSOC);

foreach ($rows as $r) {
    echo "  - {$r['TRIGGER_NAME']} ({$r['ACTION_TIMING']} {$r['EVENT_MANIPULATION']} ON {$r['EVENT_OBJECT_TABLE']})\n";
}

echo "\n==> Done. Jeder neue Space bekommt automatisch eine Default-Config.\n";
