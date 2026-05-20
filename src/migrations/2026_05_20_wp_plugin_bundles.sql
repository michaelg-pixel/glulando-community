-- 2026_05_20_wp_plugin_bundles.sql
-- Erweitert wp_plugins um Bundle-Logik:
--   is_bundle           = 1 wenn dieses Plugin ein "virtuelles" Bundle-Produkt ist
--   bundled_plugin_ids  = JSON-Array der enthaltenen Plugin-IDs (z.B. [3,4,5])
--
-- Bei DS24-Kauf eines Bundles erstellt der WpPluginLicenseService
-- automatisch fuer jede enthaltene Plugin-ID eine eigene Lizenz mit
-- derselben ds24_order_id (suffix '-b{n}' pro Bundle-Item).
--
-- Bereits ausgefuehrt am 20.05.2026 via gl_db_execute.

ALTER TABLE wp_plugins
  ADD COLUMN bundled_plugin_ids JSON NULL DEFAULT NULL AFTER plans,
  ADD COLUMN is_bundle TINYINT(1) NOT NULL DEFAULT 0 AFTER bundled_plugin_ids;
