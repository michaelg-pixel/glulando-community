-- =====================================================================
-- WP-Plugin Health-Tracking + Staged Rollout
-- 2026-05-31
--
-- Erweiterungen:
--  1. wp_plugin_license_checks: WP/PHP/MySQL-Version + Multisite/Locale erfassen,
--     damit wir Health-Statistiken pro Domain bekommen.
--  2. wp_plugin_versions: Staged-Rollout-Spalten (rollout_percent, rollout_phase,
--     rollout_started_at) + Mindest-Versionen waren schon da.
--  3. NEU: wp_plugin_notices - Push-Nachrichten an einzelne Plugins/Versionen.
--
-- Idempotent: alle ADD COLUMN sind tolerant gegen "schon vorhanden"
-- (MySQL 8 versteht IF NOT EXISTS nicht fuer ADD COLUMN, daher Pruefroutine
-- ueber information_schema im Application-Layer; die SQL selbst ist nur ein
-- einzelner Lauf - sicher fuer den ersten Aufruf).
-- =====================================================================

-- 1) Health-Tracking-Spalten in wp_plugin_license_checks
ALTER TABLE wp_plugin_license_checks
    ADD COLUMN wp_version    VARCHAR(20) NULL AFTER plugin_version,
    ADD COLUMN php_version   VARCHAR(20) NULL AFTER wp_version,
    ADD COLUMN mysql_version VARCHAR(40) NULL AFTER php_version,
    ADD COLUMN multisite     TINYINT(1)  NOT NULL DEFAULT 0 AFTER mysql_version,
    ADD COLUMN locale        VARCHAR(20) NULL AFTER multisite;

CREATE INDEX idx_wp_plugin_license_checks_versions
    ON wp_plugin_license_checks (wp_version, php_version);

-- 2) Staged Rollout in wp_plugin_versions
ALTER TABLE wp_plugin_versions
    ADD COLUMN rollout_percent     TINYINT UNSIGNED NOT NULL DEFAULT 100 AFTER is_stable,
    ADD COLUMN rollout_phase       ENUM('paused','staged','full') NOT NULL DEFAULT 'full' AFTER rollout_percent,
    ADD COLUMN rollout_started_at  DATETIME NULL AFTER rollout_phase,
    ADD COLUMN file_size           INT NULL AFTER file_path,
    ADD COLUMN sha256              VARCHAR(64) NULL AFTER file_size;

CREATE INDEX idx_wp_plugin_versions_rollout
    ON wp_plugin_versions (plugin_id, is_stable, rollout_phase);

-- 3) NEU: wp_plugin_installations - aktueller Stand pro Domain
--    Wird beim Verify aktualisiert (UPSERT). Damit haben wir EINE Zeile pro
--    Domain pro Plugin statt durch License-Checks zu aggregieren.
CREATE TABLE IF NOT EXISTS wp_plugin_installations (
    id              BIGINT       NOT NULL AUTO_INCREMENT,
    plugin_id       INT          NOT NULL,
    license_key     VARCHAR(64)  NOT NULL,
    domain          VARCHAR(255) NOT NULL,
    plugin_version  VARCHAR(20)  NULL,
    wp_version      VARCHAR(20)  NULL,
    php_version     VARCHAR(20)  NULL,
    mysql_version   VARCHAR(40)  NULL,
    multisite       TINYINT(1)   NOT NULL DEFAULT 0,
    locale          VARCHAR(20)  NULL,
    first_seen_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_install_plugin_domain (plugin_id, domain),
    KEY idx_install_license (license_key),
    KEY idx_install_versions (plugin_version, wp_version, php_version),
    KEY idx_install_last_seen (last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4) NEU: wp_plugin_notices - Push-Nachrichten ans Plugin-Dashboard
--    Wird vom Plugin beim Verify abgeholt und als WP-Admin-Notice angezeigt.
CREATE TABLE IF NOT EXISTS wp_plugin_notices (
    id              BIGINT       NOT NULL AUTO_INCREMENT,
    plugin_id       INT          NULL,    -- NULL = an alle Plugins
    target_versions JSON         NULL,    -- z.B. ["1.0.0","1.0.1"] - NULL = alle
    title           VARCHAR(255) NOT NULL,
    message         TEXT         NOT NULL,
    level           ENUM('info','warning','error','success') NOT NULL DEFAULT 'info',
    cta_label       VARCHAR(100) NULL,
    cta_url         VARCHAR(500) NULL,
    starts_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at      DATETIME     NULL,
    active          TINYINT(1)   NOT NULL DEFAULT 1,
    created_by      BIGINT       NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notice_active (active, starts_at, expires_at),
    KEY idx_notice_plugin (plugin_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5) Backfill: bestehende Versionen kriegen rollout_phase='full', 100%
UPDATE wp_plugin_versions
SET rollout_phase = 'full',
    rollout_percent = 100
WHERE rollout_phase IS NULL OR rollout_phase = '';
