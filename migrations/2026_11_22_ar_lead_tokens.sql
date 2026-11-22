-- Zugangs-Token fuer den Lead-Empfang (POST /api/v1/webhooks/leads).
-- Gespeichert wird nur der SHA-256-Hash; der Klartext-Token wird einmalig
-- von cli/ar-lead-token.php ausgegeben. Das CLI legt die Tabelle bei Bedarf selbst an.
CREATE TABLE IF NOT EXISTS ar_lead_tokens (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  webapp_id    INT UNSIGNED NOT NULL,
  label        VARCHAR(80)  NOT NULL,
  token_hash   CHAR(64)     NOT NULL,
  active       TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at DATETIME     NULL,
  UNIQUE KEY uq_ar_lead_token (token_hash),
  KEY idx_ar_lead_webapp (webapp_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
