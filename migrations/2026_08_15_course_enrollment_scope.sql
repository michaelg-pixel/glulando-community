-- glulando — Anfuettern: Preview-Scope fuer Kurs-Enrollments
-- Bereits am 15.08.2026 auf der Live-DB ausgefuehrt.
--
-- 'full'    = kompletter Kurs (Standard, unveraendertes Verhalten fuer ALLE
--             bestehenden Enrollments dank DB-Default)
-- 'preview' = nur die als "Kostenlose Vorschau" markierten Lektionen
--             (course_videos.is_free_preview = 1) sind abspielbar. Das
--             restliche Curriculum bleibt SICHTBAR, aber gesperrt.
--
-- Entsteht ausschliesslich ueber das Referral-Willkommensgeschenk vom Typ
-- preview_{courseId}. Durchgesetzt in MemberCourseController::getPlayer()
-- (v2.9) inkl. Leak-Schutz: gesperrte Lektionen liefern keine video_url.

ALTER TABLE course_enrollments
  ADD COLUMN scope ENUM('full','preview') NOT NULL DEFAULT 'full' AFTER source;
