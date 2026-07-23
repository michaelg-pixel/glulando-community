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
--     push_subscriptions existiert — nicht, ob der User bewusst zugestimmt
--     hat. Notification.permission haengt an der ORIGIN, nicht am User:
--     hatte der Browser community.glulando.de frueher schon auf 'granted'
--     (z.B. durch den Klick auf den Ref-Link), feuerte der Auto-Award
--     sofort -> Punkte ohne Opt-in, Soft-Ask-Banner wurde unterdrueckt.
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

-- --- Backfill: NUR echtes Formular-Consent ----------------------------
-- WICHTIG: consent_log enthaelt 'push'-Eintraege aus ZWEI Quellen:
--   a) AuthController::register() — synchron im selben Request wie das
--      users-INSERT. Delta zu created_at ist praktisch 0s. Das ist die
--      bewusste Checkbox-Zustimmung.
--   b) PushController::subscribe() — jederzeit spaeter, ausgeloest durch
--      das blosse Vorhandensein einer Browser-Permission. Das ist KEINE
--      Registrierungs-Zustimmung.
-- Ein naiver Backfill ueber alle 'push'-Consents wuerde (b) faelschlich
-- als Opt-in werten und den Bug zementieren. Daher: nur Eintraege, die
-- innerhalb von 2 Sekunden nach der Registrierung entstanden sind.
UPDATE users u
JOIN (
    SELECT user_id, MIN(created_at) AS first_at
    FROM consent_log
    WHERE consent_type = 'push' AND action = 'accepted'
    GROUP BY user_id
) c ON c.user_id = u.id
SET u.push_optin    = 1,
    u.push_optin_at = c.first_at
WHERE u.push_optin = 0
  AND TIMESTAMPDIFF(SECOND, u.created_at, c.first_at) BETWEEN 0 AND 2;

-- --- Korrektur, falls ein frueherer Backfill zu breit gelaufen ist -----
UPDATE users
SET push_optin = 0, push_optin_at = NULL
WHERE push_optin = 1
  AND (push_optin_at IS NULL
       OR TIMESTAMPDIFF(SECOND, created_at, push_optin_at) > 2);
