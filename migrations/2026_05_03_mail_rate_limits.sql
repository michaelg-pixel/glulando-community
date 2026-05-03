-- glulando.de Lite — Mail Rate Limits
-- 2026-05-03 — Schutz vor Mailjet-Missbrauch durch Bot-Signups
-- Trackt Registrierungs- und Mail-Versand-Events pro IP und Tenant.
-- Cleanup via Cron: Eintraege > 7 Tage werden geloescht.

CREATE TABLE IF NOT EXISTS mail_rate_limits (
  id INT AUTO_INCREMENT PRIMARY KEY,
  scope ENUM('ip','tenant','platform') NOT NULL,
  scope_value VARCHAR(64) NOT NULL,
  action VARCHAR(32) NOT NULL DEFAULT 'register',
  webapp_id INT DEFAULT NULL,
  email_hash CHAR(64) DEFAULT NULL,
  occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_scope_window (scope, scope_value, occurred_at),
  INDEX idx_action_window (action, occurred_at),
  INDEX idx_tenant_window (webapp_id, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
