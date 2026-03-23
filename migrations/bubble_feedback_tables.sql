-- Migration: bubble_feedback_tables
-- Feature 2: Feedback-Loop (👍/👎)
-- Feature 10: Pin-to-Knowledge

CREATE TABLE IF NOT EXISTS bubble_message_feedback (
    id          BIGINT PRIMARY KEY AUTO_INCREMENT,
    message_id  BIGINT NOT NULL,
    webapp_id   BIGINT NOT NULL,
    user_id     BIGINT NOT NULL,
    rating      ENUM('up','down') NOT NULL,
    comment     VARCHAR(200) DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_feedback (message_id, user_id),
    INDEX idx_webapp (webapp_id),
    INDEX idx_rating (webapp_id, rating)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bubble_pinned_answers (
    id          BIGINT PRIMARY KEY AUTO_INCREMENT,
    message_id  BIGINT NOT NULL,
    webapp_id   BIGINT NOT NULL,
    user_id     BIGINT NOT NULL,
    content     TEXT NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_pin (message_id, webapp_id),
    INDEX idx_webapp (webapp_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
