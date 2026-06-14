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
 *  4) Trigger BEFORE INSERT ON comments (Coach-Name-Backfill)
 *     -> ist is_ai_reply=1, fake_member_id NULL und display_name_override NULL,
 *        wird "KI-Assistent von {Admin-Vorname}" automatisch gesetzt. Verhindert,
 *        dass ein KI-Coach-Kommentar je unter dem Klarnamen des Admins erscheint.
 *  5) Trigger BEFORE UPDATE ON comments (gleicher Backfill bei nachtraeglichem
 *        Setzen von is_ai_reply=1 ohne Override).
 *
 * Schutz: Falls ein Service vergisst is_ai_reply=1 ODER den Coach-Namen zu
 * setzen, fangen die Trigger das ab. Defense-Layer fuer EU AI Act Art. 50 +
 * konsistente KI-Coach-Kennzeichnung.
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
    // Coach-Name-Backfill: KI-Coach-Kommentar (is_ai_reply=1, kein Fake-Member)
    // ohne Override -> Klarname-Schutz. Vorname wird ueber post -> webapp ->
    // tenant.owner_user -> users.first_name aufgeloest. Greift NUR wenn Override
    // fehlt; bestehende Werte werden nie ueberschrieben (Experten unberuehrt).
    'comments_coach_name_insert' => "
        CREATE TRIGGER comments_coach_name_insert
        BEFORE INSERT ON comments
        FOR EACH ROW
        BEGIN
            DECLARE v_first VARCHAR(190);
            DECLARE v_name  VARCHAR(190);
            IF NEW.is_ai_reply = 1
               AND NEW.fake_member_id IS NULL
               AND NEW.display_name_override IS NULL THEN
                SELECT u.first_name, u.name INTO v_first, v_name
                FROM posts p
                JOIN webapps w ON w.id = p.webapp_id
                JOIN tenants t ON t.id = w.tenant_id
                JOIN users u ON u.id = t.owner_user_id
                WHERE p.id = NEW.post_id
                LIMIT 1;
                IF v_first IS NOT NULL AND TRIM(v_first) <> '' THEN
                    SET NEW.display_name_override = CONCAT('KI-Assistent von ', TRIM(v_first));
                ELSEIF v_name IS NOT NULL AND TRIM(v_name) <> '' THEN
                    SET NEW.display_name_override = CONCAT('KI-Assistent von ', SUBSTRING_INDEX(TRIM(v_name), ' ', 1));
                ELSE
                    SET NEW.display_name_override = 'KI-Assistent';
                END IF;
            END IF;
        END",
    'comments_coach_name_update' => "
        CREATE TRIGGER comments_coach_name_update
        BEFORE UPDATE ON comments
        FOR EACH ROW
        BEGIN
            DECLARE v_first VARCHAR(190);
            DECLARE v_name  VARCHAR(190);
            IF NEW.is_ai_reply = 1
               AND NEW.fake_member_id IS NULL
               AND NEW.display_name_override IS NULL THEN
                SELECT u.first_name, u.name INTO v_first, v_name
                FROM posts p
                JOIN webapps w ON w.id = p.webapp_id
                JOIN tenants t ON t.id = w.tenant_id
                JOIN users u ON u.id = t.owner_user_id
                WHERE p.id = NEW.post_id
                LIMIT 1;
                IF v_first IS NOT NULL AND TRIM(v_first) <> '' THEN
                    SET NEW.display_name_override = CONCAT('KI-Assistent von ', TRIM(v_first));
                ELSEIF v_name IS NOT NULL AND TRIM(v_name) <> '' THEN
                    SET NEW.display_name_override = CONCAT('KI-Assistent von ', SUBSTRING_INDEX(TRIM(v_name), ' ', 1));
                ELSE
                    SET NEW.display_name_override = 'KI-Assistent';
                END IF;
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
       AND TRIGGER_NAME IN ('comments_ai_flag_insert','comments_ai_flag_update','posts_ai_flag_insert','comments_coach_name_insert','comments_coach_name_update')"
)->fetchAll(\PDO::FETCH_ASSOC);

foreach ($rows as $r) {
    echo "  - {$r['TRIGGER_NAME']} ({$r['ACTION_TIMING']} {$r['EVENT_MANIPULATION']} ON {$r['EVENT_OBJECT_TABLE']})\n";
}

echo "\n==> Done. Triggers fangen jetzt fehlende KI-Flags + Coach-Namen ab.\n";
