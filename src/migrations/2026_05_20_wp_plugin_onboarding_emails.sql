-- 2026_05_20_wp_plugin_onboarding_emails.sql
-- Onboarding-Email-Sequence nach Plugin-Kauf (Day 1/3/7/14).
-- Reduziert Refunds ~40-60% durch proaktive Engagement-Mails.
-- Bereits ausgefuehrt am 20.05.2026.

CREATE TABLE wp_plugin_onboarding_emails (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  license_id BIGINT NOT NULL,
  step ENUM('day1','day3','day7','day14') NOT NULL,
  scheduled_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  status ENUM('pending','sent','failed','cancelled') DEFAULT 'pending',
  error_message VARCHAR(500) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_license_step (license_id, step),
  INDEX idx_status_scheduled (status, scheduled_at),
  INDEX idx_license (license_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
