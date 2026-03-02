-- =============================================
-- Migration: Asset-Delivery-Center
-- Datum: 2026-03-02
-- Beschreibung: Mediathek für KI-generierte Assets
-- Tabellen: asset_packages, asset_items, asset_instructions
-- =============================================

-- Asset-Pakete (Gruppierung zusammengehöriger Assets)
CREATE TABLE IF NOT EXISTS asset_packages (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    package_type ENUM(
        'social_media_pack','youtube_pack','course_pack',
        'ebook_pack','etsy_pack','email_pack',
        'branding_pack','custom_pack'
    ) NOT NULL DEFAULT 'custom_pack',
    platform VARCHAR(50) NULL COMMENT 'pinterest, youtube, instagram, etsy, tiktok, facebook, linkedin, kdp',
    status ENUM('generating','completed','failed','partial') DEFAULT 'generating',
    total_assets INT DEFAULT 0,
    completed_assets INT DEFAULT 0,
    credits_used INT DEFAULT 0,
    zip_url VARCHAR(500) NULL COMMENT 'Bunny.net URL zum ZIP-Download',
    zip_size_bytes BIGINT NULL,
    generation_job_id INT NULL COMMENT 'FK zu content_generation_jobs wenn via Generator erstellt',
    metadata JSON NULL COMMENT 'Plattform-spezifische Infos (Formate, Dimensionen etc.)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_webapp_user (webapp_id, user_id),
    INDEX idx_status (status),
    INDEX idx_platform (platform),
    INDEX idx_created (created_at DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Einzelne Asset-Dateien innerhalb eines Pakets
CREATE TABLE IF NOT EXISTS asset_items (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    package_id BIGINT NOT NULL,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_type ENUM('image','video','audio','document','text','archive') NOT NULL,
    mime_type VARCHAR(100) NULL,
    file_url VARCHAR(500) NOT NULL COMMENT 'Bunny.net CDN URL',
    thumbnail_url VARCHAR(500) NULL COMMENT 'Vorschau-Thumbnail (für Bilder/Videos)',
    file_size_bytes BIGINT NULL,
    width_px INT NULL COMMENT 'Breite in Pixeln (Bilder/Videos)',
    height_px INT NULL COMMENT 'Höhe in Pixeln (Bilder/Videos)',
    duration_seconds INT NULL COMMENT 'Dauer in Sekunden (Videos/Audio)',
    platform_format VARCHAR(100) NULL COMMENT 'z.B. pinterest_pin, instagram_feed, youtube_thumbnail',
    sort_order INT DEFAULT 0,
    title VARCHAR(255) NULL COMMENT 'Anzeigename des Assets',
    description TEXT NULL COMMENT 'Beschreibung / Caption / Alt-Text',
    tags JSON NULL COMMENT 'Keywords, Hashtags, SEO-Tags',
    metadata JSON NULL COMMENT 'Zusätzliche Infos (z.B. Posting-Datum, Link-Ziel)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_package (package_id),
    INDEX idx_webapp_user (webapp_id, user_id),
    INDEX idx_file_type (file_type),
    FOREIGN KEY (package_id) REFERENCES asset_packages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Anleitungen pro Paket (Upload-Guides, Posting-Pläne etc.)
CREATE TABLE IF NOT EXISTS asset_instructions (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    package_id BIGINT NOT NULL,
    instruction_type ENUM('upload_guide','posting_plan','seo_tips','manual_steps') NOT NULL,
    title VARCHAR(255) NOT NULL,
    content_html LONGTEXT NOT NULL COMMENT 'HTML-formatierte Anleitung',
    sort_order INT DEFAULT 0,
    estimated_minutes INT NULL COMMENT 'Geschätzter Zeitaufwand für manuelle Schritte',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (package_id) REFERENCES asset_packages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
