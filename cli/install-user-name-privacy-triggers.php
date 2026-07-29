<?php
/**
 * glulando.de — CLI: Namens-Privacy-Trigger installieren
 *
 * Einmaliger Aufruf:
 *   php cli/install-user-name-privacy-triggers.php
 *
 * Problem: Wenn ein Mitglied bei der Registrierung seine E-Mail in das
 * Nachnamen-/Namensfeld eintraegt (oder ein Import/IPN das tut), erscheint die
 * private E-Mail oeffentlich im Community-Feed (users.name wird ueberall als
 * Anzeigename gejoint). DSGVO-Risiko + unerwuenscht.
 *
 * Loesung (Defense-Layer, greift auf ALLEN Schreibpfaden):
 *  - BEFORE INSERT ON users
 *  - BEFORE UPDATE ON users
 * Entfernt E-Mail-artige Tokens aus first_name / last_name / name.
 * users.email selbst bleibt unberuehrt (Login/Versand funktioniert weiter).
 *
 * Hinweis: users hat bereits trg_users_lock_referral (BEFORE UPDATE).
 * MySQL 8 erlaubt mehrere Trigger pro Timing/Event — kein Konflikt.
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/Core/Database.php';

use Glulando\Core\Database;

$db = Database::getInstance()->getPdo();

echo "==> Installing user name privacy triggers...\n\n";

$body = "
        BEGIN
            IF NEW.first_name LIKE '%@%' THEN
                SET NEW.first_name = SUBSTRING_INDEX(NEW.first_name, '@', 1);
            END IF;
            IF NEW.last_name LIKE '%@%' THEN
                SET NEW.last_name = '';
            END IF;
            IF NEW.name LIKE '%@%' THEN
                SET NEW.name = TRIM(REGEXP_REPLACE(NEW.name, '[^ ]*@[^ ]*', ''));
                IF NEW.name IS NULL OR NEW.name = '' THEN
                    SET NEW.name = 'Mitglied';
                END IF;
            END IF;
        END";

$triggers = [
    'trg_users_name_privacy_ins' =>
        "CREATE TRIGGER trg_users_name_privacy_ins BEFORE INSERT ON users FOR EACH ROW " . $body,
    'trg_users_name_privacy_upd' =>
        "CREATE TRIGGER trg_users_name_privacy_upd BEFORE UPDATE ON users FOR EACH ROW " . $body,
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

// Einmaliger Backfill bestehender Datensaetze
$affected = $db->exec(
    "UPDATE users
        SET last_name  = IF(last_name LIKE '%@%', '', last_name),
            first_name = IF(first_name LIKE '%@%', SUBSTRING_INDEX(first_name, '@', 1), first_name),
            name       = IF(name LIKE '%@%',
                            COALESCE(NULLIF(TRIM(REGEXP_REPLACE(name, '[^ ]*@[^ ]*', '')), ''), 'Mitglied'),
                            name)
      WHERE name LIKE '%@%' OR first_name LIKE '%@%' OR last_name LIKE '%@%'"
);
echo "\n==> Backfill: {$affected} Datensatz/Datensaetze bereinigt.\n";

echo "\n==> Verification:\n";
$rows = $db->query(
    "SELECT TRIGGER_NAME, ACTION_TIMING, EVENT_MANIPULATION
       FROM information_schema.TRIGGERS
      WHERE TRIGGER_SCHEMA = DATABASE()
        AND TRIGGER_NAME IN ('trg_users_name_privacy_ins','trg_users_name_privacy_upd')"
)->fetchAll(\PDO::FETCH_ASSOC);

foreach ($rows as $r) {
    echo "  - {$r['TRIGGER_NAME']} ({$r['ACTION_TIMING']} {$r['EVENT_MANIPULATION']} ON users)\n";
}

echo "\n==> Done. E-Mails koennen nicht mehr als Anzeigename in der Community landen.\n";
