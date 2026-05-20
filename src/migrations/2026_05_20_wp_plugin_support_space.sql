-- 2026_05_20_wp_plugin_support_space.sql
-- Verknuepft Plugin mit einem Q&A-Space in der Plattform-Community (webapp_id=1)
-- wo Kaeufer Fragen stellen koennen.
--
-- Use: Lizenz-Mail enthaelt Link zum Space, KI-Coach hat Plugin-Kontext.
-- Bereits ausgefuehrt am 20.05.2026.

ALTER TABLE wp_plugins
  ADD COLUMN support_space_id BIGINT NULL DEFAULT NULL AFTER linked_course_id,
  ADD INDEX idx_support_space (support_space_id);
