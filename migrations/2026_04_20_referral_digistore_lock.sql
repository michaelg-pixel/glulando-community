-- =============================================================================
-- glulando.de — Referral Digistore Lock
-- Datum: 2026-04-20
-- Zweck: Dauerhaft unveränderliche Zuordnung der Digistore-Affiliate-ID zum User
--
-- WARUM: Wenn ein Affiliate-Partner auf /partner seine Digistore-ID einträgt
--        und jemand sich über seinen Link in der Community registriert,
--        wird diese ID FEST am User-Konto verankert. Sie kann danach weder
--        überschrieben noch geleert werden — für 8 Launches / Lebenszeit.
--        Keine Cookie-Abhängigkeit: Zuordnung passiert beim INSERT über URL-Param.
--
-- HINWEIS: Spalten wurden bereits per ALTER TABLE automatisch angelegt.
--          Dieses Skript enthält nur den BEFORE-UPDATE-Trigger, der per
--          Prepared-Statement nicht ausführbar war. Einspielen per MySQL-CLI:
--
--   mysql -u glulando -p glulandodb < migrations/2026_04_20_referral_digistore_lock.sql
-- =============================================================================

-- Fallback: Spalten anlegen, falls noch nicht vorhanden
-- (idempotent dank IF NOT EXISTS über Information Schema)

SET @col1_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'referral_digistore_id');
SET @sql1 = IF(@col1_exists = 0,
    'ALTER TABLE users ADD COLUMN referral_digistore_id VARCHAR(100) NULL AFTER referred_by_affiliate_id',
    'SELECT 1');
PREPARE s1 FROM @sql1; EXECUTE s1; DEALLOCATE PREPARE s1;

SET @col2_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'referral_locked_at');
SET @sql2 = IF(@col2_exists = 0,
    'ALTER TABLE users ADD COLUMN referral_locked_at TIMESTAMP NULL DEFAULT NULL AFTER referral_digistore_id',
    'SELECT 1');
PREPARE s2 FROM @sql2; EXECUTE s2; DEALLOCATE PREPARE s2;

SET @idx_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
      AND INDEX_NAME = 'idx_users_ref_ds');
SET @sql3 = IF(@idx_exists = 0,
    'ALTER TABLE users ADD INDEX idx_users_ref_ds (referral_digistore_id)',
    'SELECT 1');
PREPARE s3 FROM @sql3; EXECUTE s3; DEALLOCATE PREPARE s3;

-- =============================================================================
-- SCHUTZ-TRIGGER: Einmal gesetzte referral_digistore_id kann nie mehr
-- überschrieben oder geleert werden. Silent-Protection: UPDATE-Statement
-- schlägt NICHT fehl, aber die Spalte wird auf den alten Wert zurückgesetzt.
-- =============================================================================

DROP TRIGGER IF EXISTS trg_users_lock_referral;

DELIMITER $$

CREATE TRIGGER trg_users_lock_referral
BEFORE UPDATE ON users
FOR EACH ROW
BEGIN
    -- Sobald eine referral_digistore_id einmal gesetzt ist (nicht NULL und nicht leer),
    -- können BEIDE Felder (ID + Lock-Zeitstempel) nie wieder verändert werden.
    IF OLD.referral_digistore_id IS NOT NULL AND OLD.referral_digistore_id <> '' THEN
        SET NEW.referral_digistore_id = OLD.referral_digistore_id;
        SET NEW.referral_locked_at   = OLD.referral_locked_at;
    END IF;
END$$

DELIMITER ;

-- Verifikation
SELECT 'Migration abgeschlossen — referral_digistore_id ist jetzt unveränderlich.' AS status;
