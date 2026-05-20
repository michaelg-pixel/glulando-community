-- 2026_05_20_wp_plugins_release.sql
-- Plugin-Release-Felder: changelog + Zeitstempel.
-- Wird beim Release-Endpoint zusammen mit current_version gesetzt.
-- Bereits ausgefuehrt am 20.05.2026.

ALTER TABLE wp_plugins
  ADD COLUMN changelog TEXT NULL AFTER current_version,
  ADD COLUMN version_released_at DATETIME NULL AFTER changelog;
