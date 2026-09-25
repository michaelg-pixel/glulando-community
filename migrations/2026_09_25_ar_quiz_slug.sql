-- 2026_09_25_ar_quiz_slug.sql
-- Kurz-URL der Quiz-Landingpage (/q/{slug}), eindeutig ueber alle Konten.
-- Bereits auf Produktion eingespielt am 25.09.2026.

ALTER TABLE ar_forms
  ADD COLUMN quiz_slug VARCHAR(64) NULL AFTER quiz,
  ADD UNIQUE KEY uq_ar_forms_quiz_slug (quiz_slug);
