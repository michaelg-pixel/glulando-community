-- ═══════════════════════════════════════════════════
-- Migration 007: Chat-Bilder + 1:1 Coaching-Room
-- Datum: 01.03.2026
-- ═══════════════════════════════════════════════════

-- 1) Chat-Nachrichten: Bild-Support
ALTER TABLE chat_messages
    ADD COLUMN image_url VARCHAR(500) NULL AFTER voice_url;

-- 2) Posts: Pinning-Support
ALTER TABLE posts
    ADD COLUMN is_pinned TINYINT(1) NOT NULL DEFAULT 0 AFTER comments_count;

-- 3) Coaching-Sessions (1:1 zwischen Admin/Coach und Member)
CREATE TABLE IF NOT EXISTS coaching_sessions (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    coach_id BIGINT NOT NULL COMMENT 'Admin/Coach user_id',
    member_id BIGINT NOT NULL COMMENT 'Member user_id',
    booking_id BIGINT NULL COMMENT 'Verknuepfung mit Booking-Termin',
    title VARCHAR(255) NULL,
    status ENUM('scheduled','active','completed','cancelled') DEFAULT 'scheduled',
    notes TEXT NULL COMMENT 'Coach-Notizen zur Session',
    started_at TIMESTAMP NULL,
    ended_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_cs_webapp (webapp_id),
    INDEX idx_cs_coach (coach_id),
    INDEX idx_cs_member (member_id),
    INDEX idx_cs_booking (booking_id),
    INDEX idx_cs_status (status),
    FOREIGN KEY (webapp_id) REFERENCES webapps(id) ON DELETE CASCADE,
    FOREIGN KEY (coach_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (member_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4) Coaching-Nachrichten (Echtzeit-Chat innerhalb einer Session)
CREATE TABLE IF NOT EXISTS coaching_messages (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    session_id BIGINT NOT NULL,
    sender_id BIGINT NOT NULL,
    content TEXT NULL,
    message_type ENUM('text','image','voice','file','system') DEFAULT 'text',
    media_url VARCHAR(500) NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cm_session (session_id),
    INDEX idx_cm_sender (sender_id),
    INDEX idx_cm_read (is_read),
    FOREIGN KEY (session_id) REFERENCES coaching_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
