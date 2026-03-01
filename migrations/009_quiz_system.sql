-- Migration 009: Quiz-System für Videokurse
-- Erstellt: 01.03.2026

-- 1. Quiz-Definitionen pro Kurs/Kapitel
CREATE TABLE IF NOT EXISTS quizzes (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id BIGINT NOT NULL,
    course_id BIGINT NOT NULL,
    video_id VARCHAR(100) NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    pass_percentage INT DEFAULT 70,
    max_attempts INT DEFAULT 0,
    time_limit_minutes INT DEFAULT 0,
    shuffle_questions BOOLEAN DEFAULT FALSE,
    shuffle_answers BOOLEAN DEFAULT FALSE,
    show_correct_answers BOOLEAN DEFAULT TRUE,
    is_gate BOOLEAN DEFAULT FALSE,
    status ENUM('draft','published') DEFAULT 'draft',
    generated_by ENUM('manual','ai','mixed') DEFAULT 'manual',
    question_count INT DEFAULT 0,
    created_by BIGINT NOT NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    INDEX idx_course (course_id),
    INDEX idx_webapp (webapp_id),
    INDEX idx_video (course_id, video_id)
);

-- 2. Fragen pro Quiz
CREATE TABLE IF NOT EXISTS quiz_questions (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    quiz_id BIGINT NOT NULL,
    type ENUM('multiple_choice','single_choice','true_false','freetext') DEFAULT 'single_choice',
    question_text TEXT NOT NULL,
    explanation TEXT NULL,
    image_url VARCHAR(500) NULL,
    video_timestamp INT NULL,
    sort_order INT DEFAULT 0,
    points INT DEFAULT 1,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_quiz (quiz_id),
    INDEX idx_sort (quiz_id, sort_order)
);

-- 3. Antwortoptionen pro Frage
CREATE TABLE IF NOT EXISTS quiz_answers (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    question_id BIGINT NOT NULL,
    answer_text TEXT NOT NULL,
    is_correct BOOLEAN DEFAULT FALSE,
    sort_order INT DEFAULT 0,
    INDEX idx_question (question_id)
);

-- 4. Quiz-Versuche (Member-Ergebnisse)
CREATE TABLE IF NOT EXISTS quiz_attempts (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    quiz_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    webapp_id BIGINT NOT NULL,
    score INT DEFAULT 0,
    max_score INT DEFAULT 0,
    percentage DECIMAL(5,2) DEFAULT 0,
    passed BOOLEAN DEFAULT FALSE,
    started_at TIMESTAMP DEFAULT NOW(),
    completed_at TIMESTAMP NULL,
    time_spent_seconds INT DEFAULT 0,
    answers_json JSON NULL,
    attempt_number INT DEFAULT 1,
    INDEX idx_quiz_user (quiz_id, user_id),
    INDEX idx_user (user_id),
    INDEX idx_webapp (webapp_id)
);

-- 5. Credit-Kosten für KI-Quiz-Generierung
INSERT IGNORE INTO credit_costs (feature_key, category, credits_required, description, api_providers, active)
VALUES ('course_quiz_generate', 'course', 1, 'Quiz-Fragen per KI generieren (pro Kapitel)', 'gemini,claude', 1);

-- 6. course_progress erweitern
ALTER TABLE course_progress ADD COLUMN IF NOT EXISTS quiz_passed BOOLEAN DEFAULT NULL;
