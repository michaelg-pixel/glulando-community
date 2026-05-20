-- 2026_05_20_wp_plugin_affiliates.sql
-- Affiliate-Profile fuer Plugin-Kaeufer (One-Click Affiliate-Signup).
-- Jeder Kaeufer bekommt automatisch ein Profil + share_token,
-- traegt seine DS24-ID per Public-Page ein -> sofort Affiliate-Links.
-- Bereits ausgefuehrt am 20.05.2026.

CREATE TABLE wp_plugin_affiliates (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  license_id BIGINT NOT NULL,
  customer_email VARCHAR(190) NOT NULL,
  ds24_affiliate_id VARCHAR(50) NULL,
  share_token VARCHAR(48) NOT NULL,
  total_clicks INT DEFAULT 0,
  total_sales INT DEFAULT 0,
  activated_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_share_token (share_token),
  UNIQUE KEY uniq_license (license_id),
  INDEX idx_email (customer_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
