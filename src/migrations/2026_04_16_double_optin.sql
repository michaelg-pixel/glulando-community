-- glulando.de — Double Opt-in Migration
-- 2026-04-16
--
-- Fuegt die Spalten fuer den Member-Registrierungs-Verify-Flow hinzu.
-- - email_verification_token: 64-hex zufaelliger Token, wird nach Verify auf NULL gesetzt
-- - email_verification_sent_at: Timestamp des letzten Versands (TTL-Basis, 48h)
-- - signup_webapp_id: auf welcher Subdomain hat sich der User registriert
--                     -> bestimmt die Ziel-Subdomain des Confirm-Links
--
-- Bestehende User bleiben gueltig: email_verified_at wurde frueher bereits gesetzt.
-- Nur neue Registrierungen durchlaufen den Verify-Flow.
--
-- Bereits in Produktion ausgefuehrt am 2026-04-16 (via MCP gl_db_execute).
-- Diese Datei dient nur der Dokumentation.

ALTER TABLE users
  ADD COLUMN email_verification_token VARCHAR(64) NULL AFTER email_verified_at,
  ADD COLUMN email_verification_sent_at TIMESTAMP NULL AFTER email_verification_token,
  ADD COLUMN signup_webapp_id BIGINT NULL AFTER active_webapp_id,
  ADD INDEX idx_email_verif_token (email_verification_token),
  ADD INDEX idx_signup_webapp (signup_webapp_id);
