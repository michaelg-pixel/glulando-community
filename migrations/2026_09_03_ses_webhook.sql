-- glulando.de — SES/SNS Webhook
-- Sperrliste, Ereignisprotokoll und Idempotenz-Sperre.
-- Provider-neutral: SES schreibt jetzt, Mailjet spaeter ueber denselben Service.

CREATE TABLE IF NOT EXISTS email_suppressions (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email       VARCHAR(190) NOT NULL,
  reason      ENUM('bounce','complaint','unsubscribe') NOT NULL,
  source      VARCHAR(20)  NOT NULL DEFAULT 'ses',
  detail      VARCHAR(500) NULL,
  -- 'all' sperrt jede Mail, 'marketing' laesst transaktionale Mails
  -- (Passwort-Reset, Zugangsdaten) weiterhin zu.
  scope       ENUM('all','marketing') NOT NULL DEFAULT 'all',
  created_at  DATETIME NOT NULL,
  updated_at  DATETIME NULL,
  UNIQUE KEY uq_email (email),
  KEY idx_reason (reason, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS email_soft_bounces (
  email          VARCHAR(190) NOT NULL PRIMARY KEY,
  bounce_count   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_bounce_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS email_events (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  source       VARCHAR(20)  NOT NULL DEFAULT 'ses',
  event_type   VARCHAR(40)  NOT NULL,
  email        VARCHAR(190) NULL,
  message_id   VARCHAR(190) NULL,
  payload_json JSON NULL,
  created_at   DATETIME NOT NULL,
  KEY idx_type_date (source, event_type, created_at),
  KEY idx_email (email, created_at),
  KEY idx_msgid (message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- SNS liefert at-least-once, doppelte Zustellungen muessen erkannt werden.
CREATE TABLE IF NOT EXISTS sns_processed_messages (
  message_id  VARCHAR(100) NOT NULL PRIMARY KEY,
  received_at DATETIME NOT NULL,
  KEY idx_received (received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
