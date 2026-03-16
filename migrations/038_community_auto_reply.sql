-- Migration 038: Community Auto-Reply
-- auto_reply_mode: off | questions | tagged | all

ALTER TABLE community_ai_config
    ADD COLUMN auto_reply_mode ENUM('off','questions','tagged','all') NOT NULL DEFAULT 'off' AFTER use_rag,
    ADD COLUMN auto_reply_cooldown_minutes INT NOT NULL DEFAULT 60 AFTER auto_reply_mode;

CREATE TABLE IF NOT EXISTS comment_auto_reply_queue (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    webapp_id INT UNSIGNED NOT NULL,
    comment_id INT UNSIGNED NOT NULL,
    post_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    trigger_reason ENUM('question','tagged','all') NOT NULL DEFAULT 'all',
    status ENUM('pending','processing','done','skipped','failed') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME NULL,
    INDEX idx_status_created (status, created_at),
    INDEX idx_webapp (webapp_id),
    UNIQUE KEY uq_comment (comment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
