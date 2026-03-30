-- Migration: course_video_chapters + lesson_discussions
-- Datum: 2026-03-30

-- Cache für automatisch generierte Kapitelmarken
CREATE TABLE IF NOT EXISTS course_video_chapters (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    course_id BIGINT NOT NULL,
    video_id VARCHAR(100) NOT NULL,
    chapters_json JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_chapters (webapp_id, course_id, video_id),
    INDEX idx_course (course_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Diskussionen pro Lektion (Community-Feature)
CREATE TABLE IF NOT EXISTS lesson_discussions (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    course_id BIGINT NOT NULL,
    video_id VARCHAR(100) NOT NULL,
    user_id BIGINT NOT NULL,
    parent_id BIGINT DEFAULT NULL,
    content TEXT NOT NULL,
    video_timestamp INT DEFAULT NULL,
    likes_count INT DEFAULT 0,
    is_pinned TINYINT(1) DEFAULT 0,
    is_ai_answer TINYINT(1) DEFAULT 0,
    status ENUM('active', 'hidden', 'deleted') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_lesson (webapp_id, course_id, video_id),
    INDEX idx_user (user_id),
    INDEX idx_parent (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Likes für Lesson-Diskussionen
CREATE TABLE IF NOT EXISTS lesson_discussion_likes (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    discussion_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_like (discussion_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
