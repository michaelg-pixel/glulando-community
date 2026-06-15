-- Bunny Traffic-Tracking pro Tenant (geschaetzt via Watch-Sekunden)
-- video_watch_log existiert bereits (webapp_id, user_id, video_id, course_id, watch_date)
-- Wir ergaenzen die kumulierten Sekunden + UNIQUE-Key fuer tagesweise Aggregation.
--
-- MySQL 8.4: ADD COLUMN IF NOT EXISTS wird unterstuetzt.
-- ABER: ADD INDEX/UNIQUE IF NOT EXISTS gibt es in MySQL 8 NICHT (nur MariaDB).
-- Daher Indizes idempotent ueber information_schema + dynamisches SQL.

-- 1) Spalte (idempotent, MySQL 8.4 kann IF NOT EXISTS bei Spalten)
ALTER TABLE video_watch_log
  ADD COLUMN IF NOT EXISTS seconds_watched INT NOT NULL DEFAULT 0 AFTER course_id;

-- 2) UNIQUE-Key (webapp,user,video,tag) – nur anlegen wenn noch nicht vorhanden
SET @has_uq := (
  SELECT COUNT(*) FROM information_schema.statistics
  WHERE table_schema = DATABASE()
    AND table_name = 'video_watch_log'
    AND index_name = 'uq_watch_day'
);
SET @sql_uq := IF(@has_uq = 0,
  'ALTER TABLE video_watch_log ADD UNIQUE KEY uq_watch_day (webapp_id, user_id, video_id, watch_date)',
  'DO 0');
PREPARE st1 FROM @sql_uq; EXECUTE st1; DEALLOCATE PREPARE st1;

-- 3) Index fuer Monats-Aggregation pro Tenant – nur wenn noch nicht vorhanden
SET @has_idx := (
  SELECT COUNT(*) FROM information_schema.statistics
  WHERE table_schema = DATABASE()
    AND table_name = 'video_watch_log'
    AND index_name = 'idx_watch_tenant_date'
);
SET @sql_idx := IF(@has_idx = 0,
  'ALTER TABLE video_watch_log ADD INDEX idx_watch_tenant_date (webapp_id, watch_date)',
  'DO 0');
PREPARE st2 FROM @sql_idx; EXECUTE st2; DEALLOCATE PREPARE st2;
