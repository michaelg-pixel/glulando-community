-- 2026_09_25_ar_quiz.sql
-- Quiz je Formular (eigene Spalte, damit der Formular-Editor es nicht
-- ueberschreibt) + Antworten je Kontakt fuer die Auswertung.
-- Bereits auf Produktion eingespielt am 25.09.2026.

ALTER TABLE ar_forms ADD COLUMN quiz JSON NULL AFTER settings;

CREATE TABLE IF NOT EXISTS ar_quiz_answers (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  webapp_id BIGINT NOT NULL,
  form_id BIGINT UNSIGNED NOT NULL,
  contact_id BIGINT UNSIGNED NOT NULL,
  question_id VARCHAR(12) NOT NULL,
  answer_id VARCHAR(12) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_quiz_answer (form_id, contact_id, question_id),
  KEY idx_quiz_stats (form_id, question_id, answer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
