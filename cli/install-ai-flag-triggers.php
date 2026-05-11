<?php
/**
 * glulando.de — CLI: DB-Trigger fuer KI-Flag Safety installieren
 *
 * Einmaliger Aufruf:
 *   php cli/install-ai-flag-triggers.php
 *
 * Was wird installiert:
 *  1) Trigger BEFORE INSERT ON comments
 *     -> setzt is_ai_reply=1 wenn fake_member_id ODER display_name_override gesetzt
 *  2) Trigger BEFORE UPDATE ON comments (gleiche Logik)
 *  3) Trigger BEFORE INSERT ON posts
 *     -> setzt is_ai_generated=1 wenn fake_member_id ODER display_name_override gesetzt
 *
 * Schutz: Falls ein Service vergisst is_ai_reply=1 zu setzen, fangen die
 * Trigger das ab. Defense-Layer fuer EU AI Act Art. 50.
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/Core/Database.php';

use Glulando\Core\Database;

$db = Database::getInstance()->getPdo();

echo "==> Installing AI-flag safety triggers...\n\n";

$triggers = [
    'comments_ai_flag_insert' => "
        CREATE TRIGGER comments_ai_flag_insert
        BEFORE INSERT ON comments
        FOR EACH ROW
        BEGIN
            IF NEW.fake_member_id IS NOT NULL OR NEW.display_name_override IS NOT NULL THEN
                SET NEW.is_ai_reply = 1;
            END IF;
        END",
    'comments_ai_flag_update' => "
        CREATE TRIGGER comments_ai_flag_update
        BEFORE UPDATE ON comments
        FOR EACH ROW
        BEGIN
            IF (NEW.fake_member_id IS NOT NULL OR NEW.display_name_override IS NOT NULL)
               AND NEW.is_ai_reply = 0 THEN
                SET NEW.is_ai_reply = 1;
            END IF;
        END",
    'posts_ai_flag_insert' => "
        CREATE TRIGGER posts_ai_flag_insert
        BEFORE INSERT ON posts
        FOR EACH ROW
        BEGIN
            IF NEW.fake_member_id IS NOT NULL OR NEW.display_name_override IS NOT NULL THEN
                SET NEW.is_ai_generated = 1;
            END IF;
        END",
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
       AND TRIGGER_NAME IN ('comments_ai_flag_insert','comments_ai_flag_update','posts_ai_flag_insert')"
)->fetchAll(\PDO::FETCH_ASSOC);

foreach ($rows as $r) {
    echo "  - {$r['TRIGGER_NAME']} ({$r['ACTION_TIMING']} {$r['EVENT_MANIPULATION']} ON {$r['EVENT_OBJECT_TABLE']})\n";
}

echo "\n==> Done. Triggers fangen jetzt fehlende KI-Flags ab.\n";
