-- Community Intelligence — 8 KI-Features
-- 1. Digest, 2. Challenges, 3. Smart FAQ, 4. Health Score, 
-- 5. Icebreaker, 6. Peer Review, 7. Spotlights, 8. Adaptive Lernpfade

-- KI-Challenges
CREATE TABLE IF NOT EXISTS community_challenges (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    duration_days INT DEFAULT 7,
    daily_tasks JSON COMMENT 'Array [{day:1,task:"...",description:"..."}]',
    status ENUM('draft','pending_approval','active','completed','cancelled') DEFAULT 'draft',
    admin_approved_at TIMESTAMP NULL,
    starts_at TIMESTAMP NULL,
    ends_at TIMESTAMP NULL,
    created_by ENUM('admin','ki') DEFAULT 'admin',
    credits_used INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_webapp_status (webapp_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS community_challenge_participants (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    challenge_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    current_day INT DEFAULT 0,
    completed_days JSON COMMENT '[1,2,3]',
    score INT DEFAULT 0,
    joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_challenge_user (challenge_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Smart Community FAQ
CREATE TABLE IF NOT EXISTS community_faq (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    question TEXT NOT NULL,
    answer TEXT NOT NULL,
    source_post_id BIGINT NULL,
    source_comment_id BIGINT NULL,
    category VARCHAR(100) DEFAULT 'general',
    helpful_count INT DEFAULT 0,
    auto_generated TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_webapp (webapp_id),
    FULLTEXT idx_faq_search (question, answer)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Peer Reviews
CREATE TABLE IF NOT EXISTS community_peer_reviews (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL COMMENT 'Einreicher',
    title VARCHAR(255) NOT NULL,
    review_type ENUM('landing_page','ad','email','funnel','other') DEFAULT 'other',
    content_url TEXT NULL,
    content_text TEXT NULL,
    status ENUM('open','in_review','summarized','closed') DEFAULT 'open',
    ki_summary TEXT NULL COMMENT 'KI-Zusammenfassung aller Feedbacks',
    review_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_webapp_status (webapp_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS community_peer_feedbacks (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    review_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL COMMENT 'Reviewer',
    rating TINYINT DEFAULT 3 COMMENT '1-5 Sterne',
    feedback TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_review_user (review_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- KI-Spotlights
CREATE TABLE IF NOT EXISTS community_spotlights (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL COMMENT 'Member des Monats',
    period VARCHAR(7) NOT NULL COMMENT 'YYYY-MM',
    reason TEXT NOT NULL,
    achievements JSON COMMENT '["Ergebnis 1","Ergebnis 2"]',
    post_id BIGINT NULL COMMENT 'Generierter Community-Post',
    admin_approved TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_webapp_period (webapp_id, period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- KI-Icebreaker Posts
CREATE TABLE IF NOT EXISTS community_icebreakers (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    content TEXT NOT NULL,
    context_source VARCHAR(50) COMMENT 'course_topic,trend,unanswered_question',
    status ENUM('pending','approved','posted','rejected') DEFAULT 'pending',
    post_id BIGINT NULL COMMENT 'Resultierender Community-Post',
    scheduled_for TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_webapp_status (webapp_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Community Health Score Log
CREATE TABLE IF NOT EXISTS community_health_scores (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    score INT NOT NULL COMMENT '0-100',
    engagement_trend DECIMAL(5,2) COMMENT 'Prozent-Aenderung',
    active_ratio DECIMAL(5,2) COMMENT 'aktiv/gesamt',
    churn_risk_count INT DEFAULT 0,
    toxicity_score DECIMAL(3,2) DEFAULT 0,
    recommendations JSON COMMENT 'KI-Empfehlungen',
    calculated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_webapp_date (webapp_id, calculated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Adaptive Lernpfade Cache
CREATE TABLE IF NOT EXISTS community_learning_paths (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    source_course_id BIGINT NOT NULL,
    recommended_next_id BIGINT NOT NULL,
    confidence DECIMAL(3,2) DEFAULT 0.5,
    sample_size INT DEFAULT 0,
    reason TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_path (webapp_id, source_course_id, recommended_next_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Digest-Tracking (wer hat wann bekommen)
CREATE TABLE IF NOT EXISTS community_digest_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    digest_type ENUM('weekly','challenge_update','spotlight') DEFAULT 'weekly',
    content_hash VARCHAR(64),
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_type (user_id, digest_type, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Admin KI-Notification Log (Admin wird IMMER informiert)
CREATE TABLE IF NOT EXISTS community_ki_notifications (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    action_type VARCHAR(50) NOT NULL COMMENT 'icebreaker,spotlight,digest,faq,challenge,health',
    title VARCHAR(255) NOT NULL,
    description TEXT,
    requires_approval TINYINT(1) DEFAULT 1,
    approved TINYINT(1) DEFAULT 0,
    approved_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_webapp_pending (webapp_id, requires_approval, approved)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
