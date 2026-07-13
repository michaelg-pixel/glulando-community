-- glulando — ESP Bridge (Autoresponder-Connector) v1.0
-- 13.07.2026
--
-- Verbindet eingehende Lead-Events (DMChamp o.a.) mit dem
-- Autoresponder des jeweiligen Tenants (Brevo, Quentn, KlickTipp, ...).
--
-- Multi-Tenant: webapp_id ist autoritativ (TenantMiddleware).

CREATE TABLE IF NOT EXISTS esp_connections (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  webapp_id       INT NOT NULL,
  provider        VARCHAR(32) NOT NULL COMMENT 'brevo|quentn|klicktipp|getresponse|activecampaign|webhook',
  api_key_enc     TEXT NULL COMMENT 'EncryptionService',
  api_secret_enc  TEXT NULL COMMENT 'z.B. KlickTipp-Passwort, Quentn-Subdomain',
  webhook_token   VARCHAR(64) NOT NULL COMMENT 'Inbound-Token fuer /api/esp/in/{token}',
  list_id         VARCHAR(64) NULL,
  tag_map         JSON NULL COMMENT '{"Contact Created":"12345"}',
  fallback_url    VARCHAR(255) NULL COMMENT 'nur provider=webhook',
  status          ENUM('pending','active','error','paused') NOT NULL DEFAULT 'pending',
  last_error      TEXT NULL,
  last_sync_at    DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_esp_token (webhook_token),
  UNIQUE KEY uq_esp_webapp (webapp_id),
  KEY idx_esp_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS esp_queue (
  id            BIGINT AUTO_INCREMENT PRIMARY KEY,
  connection_id INT NOT NULL,
  webapp_id     INT NOT NULL,
  event_name    VARCHAR(64) NULL,
  email         VARCHAR(190) NULL,
  payload       JSON NOT NULL,
  attempts      TINYINT NOT NULL DEFAULT 0,
  status        ENUM('pending','done','failed') NOT NULL DEFAULT 'pending',
  last_error    TEXT NULL,
  next_try_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_espq_due (status, next_try_at),
  KEY idx_espq_conn (connection_id),
  CONSTRAINT fk_espq_conn FOREIGN KEY (connection_id)
    REFERENCES esp_connections(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
