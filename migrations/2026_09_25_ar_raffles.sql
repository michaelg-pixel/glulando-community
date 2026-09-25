-- 2026_09_25_ar_raffles.sql
-- Gewinnspiele mit nachweisbarer Ziehung (ArRaffleService).
-- Bereits auf Produktion eingespielt am 25.09.2026. Idempotent (IF NOT EXISTS).
-- Zeiten (ends_at, drawn_at) in Datenbankzeit = UTC.

CREATE TABLE IF NOT EXISTS ar_raffles (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  webapp_id BIGINT NOT NULL,
  title VARCHAR(160) NOT NULL,
  prize VARCHAR(200) NOT NULL DEFAULT '',
  tag_key VARCHAR(60) NOT NULL,
  ends_at DATETIME NULL,
  winners TINYINT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('open','drawing','drawn') NOT NULL DEFAULT 'open',
  pool_size INT UNSIGNED NULL,
  pool_hash CHAR(64) NULL,
  pool_ids MEDIUMTEXT NULL,
  seed CHAR(64) NULL,
  drawn_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_raffle_wid (webapp_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ar_raffle_winners (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  raffle_id BIGINT UNSIGNED NOT NULL,
  webapp_id BIGINT NOT NULL,
  contact_id BIGINT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL,
  rank_no TINYINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_raffle_contact (raffle_id, contact_id),
  KEY idx_rw_wid (webapp_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
