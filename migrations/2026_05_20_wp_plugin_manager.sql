-- =====================================================================
-- WP-Plugin-Manager — Phase 1: Plugin-Katalog + Lizenz-Basis
-- Doku: docs/WP_PLUGIN_MANAGER.md
-- =====================================================================

-- 1. Plugin-Katalog
CREATE TABLE IF NOT EXISTS wp_plugins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(100) NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    current_version VARCHAR(20) NULL,
    ds24_product_id VARCHAR(100) NULL COMMENT 'DS24 Produkt-ID fuer Plugin-Verkauf',
    linked_course_id BIGINT NULL COMMENT 'FK zu courses.id (Schulungs-/Bonus-Kurs)',
    plans JSON NULL COMMENT '{"starter":{"price":47},"pro":{"price":97,"billing":"yearly"}}',
    status ENUM('active','disabled','beta') NOT NULL DEFAULT 'beta',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_slug (slug),
    KEY idx_ds24_product (ds24_product_id),
    KEY idx_linked_course (linked_course_id),
    KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Lizenzen (status='pending' bis Setup-Token aufgeloest)
CREATE TABLE IF NOT EXISTS wp_plugin_licenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plugin_id INT NOT NULL,
    license_key VARCHAR(64) NOT NULL,
    user_id BIGINT NULL COMMENT 'FK zu users (NULL solange pending)',
    pending_purchase_id BIGINT NULL COMMENT 'FK zu pending_purchases waehrend Setup',
    customer_email VARCHAR(255) NULL,
    plan VARCHAR(50) NULL,
    max_domains INT NOT NULL DEFAULT 1,
    domains JSON NULL,
    ds24_order_id VARCHAR(100) NULL,
    status ENUM('pending','active','suspended','expired','refunded') NOT NULL DEFAULT 'pending',
    purchased_at DATETIME NULL,
    activated_at DATETIME NULL,
    expires_at DATETIME NULL COMMENT 'NULL = Lifetime',
    last_check_at DATETIME NULL,
    UNIQUE KEY uniq_license_key (license_key),
    KEY idx_plugin (plugin_id),
    KEY idx_user (user_id),
    KEY idx_pending_purchase (pending_purchase_id),
    KEY idx_status (status),
    KEY idx_customer_email (customer_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Lizenz-Validierungs-Log
CREATE TABLE IF NOT EXISTS wp_plugin_license_checks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    license_key VARCHAR(64) NOT NULL,
    domain VARCHAR(255) NULL,
    ip VARCHAR(45) NULL,
    plugin_version VARCHAR(20) NULL,
    result ENUM('valid','invalid','expired','revoked','pending') NOT NULL,
    checked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_license_key (license_key),
    KEY idx_checked_at (checked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Versionen (Auto-Updates)
CREATE TABLE IF NOT EXISTS wp_plugin_versions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plugin_id INT NOT NULL,
    version VARCHAR(20) NOT NULL,
    changelog TEXT NULL,
    file_path VARCHAR(500) NULL COMMENT 'Server-Pfad zur .zip',
    is_stable TINYINT(1) NOT NULL DEFAULT 1,
    min_wp_version VARCHAR(20) NULL,
    min_php_version VARCHAR(20) NULL,
    released_at DATETIME NULL,
    UNIQUE KEY uniq_plugin_version (plugin_id, version),
    KEY idx_plugin (plugin_id),
    KEY idx_released_at (released_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Download-Tracking
CREATE TABLE IF NOT EXISTS wp_plugin_downloads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    license_key VARCHAR(64) NOT NULL,
    plugin_id INT NOT NULL,
    version VARCHAR(20) NULL,
    ip VARCHAR(45) NULL,
    downloaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_license_key (license_key),
    KEY idx_plugin (plugin_id),
    KEY idx_downloaded_at (downloaded_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
