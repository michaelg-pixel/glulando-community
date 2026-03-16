-- ═══════════════════════════════════════════════════
-- Migration: Member Chat Rooms (DMs + Gruppen)
-- Datum: 16.03.2026
-- ═══════════════════════════════════════════════════

-- 1) Chat-Räume (DM oder Gruppe)
CREATE TABLE IF NOT EXISTS chat_rooms (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    type ENUM('dm','group') NOT NULL DEFAULT 'dm',
    name VARCHAR(100) NULL COMMENT 'Nur bei Gruppen',
    description VARCHAR(500) NULL,
    avatar_emoji VARCHAR(10) NULL DEFAULT '💬',
    created_by BIGINT NOT NULL,
    max_members INT NOT NULL DEFAULT 2 COMMENT '2=DM, bis 50 für Gruppen',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_message_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_cr_webapp (webapp_id),
    INDEX idx_cr_type (webapp_id, type),
    INDEX idx_cr_created_by (created_by),
    INDEX idx_cr_last_msg (webapp_id, last_message_at DESC),
    FOREIGN KEY (webapp_id) REFERENCES webapps(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2) Raum-Mitglieder
CREATE TABLE IF NOT EXISTS chat_room_members (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    room_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    role ENUM('owner','admin','member') NOT NULL DEFAULT 'member',
    nickname VARCHAR(50) NULL,
    is_muted TINYINT(1) NOT NULL DEFAULT 0,
    last_read_at TIMESTAMP NULL,
    joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_room_user (room_id, user_id),
    INDEX idx_crm_user (user_id),
    INDEX idx_crm_room (room_id),
    FOREIGN KEY (room_id) REFERENCES chat_rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3) Nachrichten
CREATE TABLE IF NOT EXISTS chat_room_messages (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    room_id BIGINT NOT NULL,
    sender_id BIGINT NOT NULL,
    content TEXT NULL,
    message_type ENUM('text','image','voice','file','system') NOT NULL DEFAULT 'text',
    media_url VARCHAR(500) NULL,
    reply_to_id BIGINT NULL COMMENT 'Antwort auf Nachricht',
    is_edited TINYINT(1) NOT NULL DEFAULT 0,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_crmsg_room (room_id, created_at DESC),
    INDEX idx_crmsg_sender (sender_id),
    INDEX idx_crmsg_reply (reply_to_id),
    FOREIGN KEY (room_id) REFERENCES chat_rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4) Credit-Transaktion für Gruppenraum-Erstellung wird über
--    bestehendes credit_transactions System abgewickelt
--    action_type = 'chat_room_create'
