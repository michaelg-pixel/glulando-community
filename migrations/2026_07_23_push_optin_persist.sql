-- =====================================================================
-- 2026_07_23_push_optin_persist.sql
--
-- Bugfix: Push-Punkte wurden vergeben, obwohl der Member die Push-Checkbox
-- bei der Registrierung NICHT gesetzt hatte.
--
-- Ursache:
--  1) `push_optin` aus dem Register-Formular wurde nur ins consent_log
--     geschrieben und war danach nirgends abfragbar (keine Spalte auf users).
--  2) PushController::rewardOptin() prueft nur, OB eine Zeile in
--     push_subscriptions existiert — nicht, ob sie NEU ist. Alte/verwaiste
--     Subscriptions (gleicher Browser, gleiche Test-Mail, frueherer Account)
--     liessen den Anti-Farming-Check ins Leere laufen.
--
-- Dieses Script ist idempotent (Spalten-Check via information_schema).
-- =====================================================================

-- --- users.push_optin -------------------------------------------------
SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'users'
      AND COLUMN_NAME  = 'push_optin'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE users ADD COLUMN push_optin TINYINT(1) NOT NULL DEFAULT 0 AFTER notification_preferences',
    'SELECT "users.push_optin exists" AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- --- users.push_optin_at ----------------------------------------------
SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'users'
      AND COLUMN_NAME  = 'push_optin_at'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE users ADD COLUMN push_optin_at TIMESTAMP NULL DEFAULT NULL AFTER push_optin',
    'SELECT "users.push_optin_at exists" AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- --- Backfill: bestehende Push-Consents aus consent_log uebernehmen ----
-- Nur User, die nachweislich 'push' akzeptiert haben, bekommen das Flag.
UPDATE users u
JOIN (
    SELECT user_id, MIN(created_at) AS first_at
    FROM consent_log
    WHERE consent_type = 'push' AND action = 'accepted'
    GROUP BY user_id
) c ON c.user_id = u.id
SET u.push_optin    = 1,
    u.push_optin_at = c.first_at
WHERE u.push_optin = 0;
