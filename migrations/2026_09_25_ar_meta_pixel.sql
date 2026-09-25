-- 2026_09_25_ar_meta_pixel.sql
-- Meta-Pixel + CAPI-Token je Formular, Lead-Attribution je Anmeldung.
-- Bereits auf Produktion eingespielt am 25.09.2026.
-- Zeiten in Datenbankzeit (UTC).

ALTER TABLE ar_forms
  ADD COLUMN meta_pixel_id VARCHAR(20) NULL AFTER settings,
  ADD COLUMN meta_capi_token_enc TEXT NULL AFTER meta_pixel_id,
  ADD COLUMN meta_test_code VARCHAR(40) NULL AFTER meta_capi_token_enc;

CREATE TABLE IF NOT EXISTS ar_lead_attribution (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  webapp_id BIGINT NOT NULL,
  contact_id BIGINT UNSIGNED NOT NULL,
  form_id BIGINT UNSIGNED NULL,
  event_id CHAR(36) NOT NULL,
  fbclid VARCHAR(500) NULL,
  fbc VARCHAR(600) NULL,
  fbp VARCHAR(100) NULL,
  utm_source VARCHAR(100) NULL,
  utm_medium VARCHAR(100) NULL,
  utm_campaign VARCHAR(150) NULL,
  utm_content VARCHAR(150) NULL,
  utm_term VARCHAR(150) NULL,
  page_url VARCHAR(500) NULL,
  client_ip VARCHAR(45) NULL,          -- wird nach der CAPI-Meldung geloescht
  user_agent VARCHAR(400) NULL,        -- dito
  marketing_consent TINYINT(1) NOT NULL DEFAULT 0,
  capi_status ENUM('none','sent','error','skipped') NOT NULL DEFAULT 'none',
  capi_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  capi_sent_at DATETIME NULL,
  capi_error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_attr_event (event_id),
  KEY idx_attr_contact (contact_id, created_at),
  KEY idx_attr_wid (webapp_id, created_at),
  KEY idx_attr_capi (capi_status, capi_attempts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
