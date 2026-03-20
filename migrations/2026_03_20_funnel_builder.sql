-- ═══════════════════════════════════════════════════
-- FUNNEL BUILDER 3.0 — Migration
-- Stand: 2026-03-20
-- ═══════════════════════════════════════════════════

-- Haupt-Tabelle
CREATE TABLE IF NOT EXISTS funnels (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    template_type VARCHAR(50) DEFAULT 'custom',
    status ENUM('draft','active','paused','archived') DEFAULT 'draft',
    health_score INT DEFAULT 0,
    total_views INT DEFAULT 0,
    total_conversions INT DEFAULT 0,
    billed_views INT NOT NULL DEFAULT 0,
    settings JSON NULL,
    created_by BIGINT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_webapp (webapp_id),
    INDEX idx_status (webapp_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Funnel Steps (Nodes im Canvas)
CREATE TABLE IF NOT EXISTS funnel_steps (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    funnel_id BIGINT NOT NULL,
    title VARCHAR(255) NOT NULL,
    step_type VARCHAR(50) NOT NULL,
    step_order INT DEFAULT 0,
    config JSON NULL,
    linked_page_id BIGINT NULL,
    linked_webinar_id BIGINT NULL,
    linked_vsl_id BIGINT NULL,
    linked_course_id BIGINT NULL,
    call_script TEXT NULL,
    phone_provider VARCHAR(20) NULL,
    email_trigger VARCHAR(50) NULL,
    email_tag VARCHAR(100) NULL,
    push_title VARCHAR(255) NULL,
    push_body TEXT NULL,
    push_delay_hours INT DEFAULT 0,
    condition_rules JSON NULL,
    canvas_x INT DEFAULT 0,
    canvas_y INT DEFAULT 0,
    status ENUM('active','disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_funnel (funnel_id),
    INDEX idx_type (funnel_id, step_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verbindungen zwischen Steps (Pfeile)
CREATE TABLE IF NOT EXISTS funnel_connections (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    funnel_id BIGINT NOT NULL,
    from_step_id BIGINT NOT NULL,
    to_step_id BIGINT NOT NULL,
    label VARCHAR(100) NULL,
    condition_type VARCHAR(50) DEFAULT 'default',
    condition_value VARCHAR(255) NULL,
    variant VARCHAR(10) NULL,
    INDEX idx_funnel (funnel_id),
    INDEX idx_from (from_step_id),
    INDEX idx_to (to_step_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Email-Sequenzen pro Funnel
CREATE TABLE IF NOT EXISTS funnel_email_sequences (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    funnel_id BIGINT NOT NULL,
    step_id BIGINT NULL,
    trigger_event VARCHAR(50),
    delay_hours INT DEFAULT 0,
    subject VARCHAR(255),
    body_html TEXT NULL,
    body_text TEXT NULL,
    autoresponder_action VARCHAR(50) NULL,
    autoresponder_value VARCHAR(255) NULL,
    stats_sent INT DEFAULT 0,
    stats_opened INT DEFAULT 0,
    stats_clicked INT DEFAULT 0,
    status ENUM('active','disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_funnel (funnel_id),
    INDEX idx_step (step_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Push-Trigger pro Funnel-Step
CREATE TABLE IF NOT EXISTS push_funnel_triggers (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    funnel_id BIGINT NOT NULL,
    step_id BIGINT NOT NULL,
    trigger_type VARCHAR(50),
    trigger_value VARCHAR(100) NULL,
    push_title VARCHAR(255),
    push_body TEXT NULL,
    push_url VARCHAR(500) NULL,
    delay_minutes INT DEFAULT 0,
    stats_sent INT DEFAULT 0,
    stats_clicked INT DEFAULT 0,
    status ENUM('active','disabled') DEFAULT 'active',
    INDEX idx_funnel (funnel_id),
    INDEX idx_step (step_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- KI-Analyse-Ergebnisse
CREATE TABLE IF NOT EXISTS funnel_analysis_results (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    funnel_id BIGINT NOT NULL,
    analysis_date DATE,
    health_score INT DEFAULT 0,
    suggestions JSON NULL,
    metrics JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_funnel_date (funnel_id, analysis_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Telefon-Logs
CREATE TABLE IF NOT EXISTS funnel_phone_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    funnel_id BIGINT NOT NULL,
    step_id BIGINT NOT NULL,
    lead_email VARCHAR(255) NULL,
    lead_phone VARCHAR(50) NULL,
    provider VARCHAR(20) NULL,
    call_id VARCHAR(255) NULL,
    status ENUM('scheduled','calling','completed','failed','no_answer') DEFAULT 'scheduled',
    duration_seconds INT DEFAULT 0,
    qualified TINYINT(1) DEFAULT 0,
    transcript TEXT NULL,
    sentiment VARCHAR(20) NULL,
    next_action VARCHAR(50) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_funnel (funnel_id),
    INDEX idx_step (step_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Erweiterung bestehender Tabellen
ALTER TABLE landing_pages
    ADD COLUMN IF NOT EXISTS funnel_id BIGINT NULL,
    ADD COLUMN IF NOT EXISTS funnel_step_id BIGINT NULL;

ALTER TABLE webinars
    ADD COLUMN IF NOT EXISTS funnel_id BIGINT NULL;

ALTER TABLE vsls
    ADD COLUMN IF NOT EXISTS funnel_id BIGINT NULL;

ALTER TABLE courses
    ADD COLUMN IF NOT EXISTS funnel_id BIGINT NULL;
