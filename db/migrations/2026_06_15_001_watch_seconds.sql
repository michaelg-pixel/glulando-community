-- Bunny Traffic-Tracking pro Tenant (geschaetzt via Watch-Sekunden)
-- video_watch_log existiert bereits (webapp_id, user_id, video_id, course_id, watch_date)
-- Wir ergaenzen nur die kumulierten Sekunden + UNIQUE-Key fuer tagesweise Aggregation.

ALTER TABLE video_watch_log
  ADD COLUMN IF NOT EXISTS seconds_watched INT NOT NULL DEFAULT 0 AFTER course_id;

-- Tagesweise ein Eintrag pro (webapp, user, video): Heartbeats addieren via ON DUPLICATE KEY.
-- Falls bereits ein anderer UNIQUE-Key existiert, schlaegt dies fehl -> dann manuell pruefen.
ALTER TABLE video_watch_log
  ADD UNIQUE KEY IF NOT EXISTS uq_watch_day (webapp_id, user_id, video_id, watch_date);

-- Index fuer schnelle Monats-Aggregation pro Tenant
ALTER TABLE video_watch_log
  ADD INDEX IF NOT EXISTS idx_watch_tenant_date (webapp_id, watch_date);
