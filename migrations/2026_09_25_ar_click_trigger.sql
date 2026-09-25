-- 2026_09_25_ar_click_trigger.sql
-- Bot-Flag fuer Klicks (Scanner wie Safe Links/Mimecast) + Index fuer die
-- Burst-Erkennung je Mail. Bereits auf Produktion eingespielt am 25.09.2026.
-- Idempotent erneut ausfuehrbar ist es NICHT (MariaDB: ADD COLUMN IF NOT EXISTS
-- waere moeglich, MySQL 8 kennt es nicht).

ALTER TABLE ar_mail_events
  ADD COLUMN bot TINYINT(1) NOT NULL DEFAULT 0 AFTER url,
  ADD KEY idx_ame_send_time (send_id, created_at);
