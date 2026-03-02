-- Migration: 2026_03_02_tutorial_videos.sql
-- SuperAdmin Tutorial Videos für Admin-Seiten
-- Erstellt: 02.03.2026

CREATE TABLE IF NOT EXISTS superadmin_tutorial_videos (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    page_key    VARCHAR(100)                    NOT NULL UNIQUE  COMMENT 'Route der Admin-Seite, z.B. /admin/members',
    page_label  VARCHAR(150)                    NOT NULL         COMMENT 'Lesbarer Name, z.B. Mitglieder',
    video_type  ENUM('vimeo','bunny')           NOT NULL DEFAULT 'vimeo',
    video_url   TEXT                            NOT NULL         COMMENT 'Original-URL wie vom SuperAdmin eingegeben',
    video_id    VARCHAR(200)                    NOT NULL         COMMENT 'Extrahierte Video-ID (Vimeo: Zahl; Bunny: LibID/GUID)',
    title       VARCHAR(200)                    DEFAULT NULL     COMMENT 'Optionaler Titel für den Banner',
    description TEXT                            DEFAULT NULL     COMMENT 'Optionale Kurzbeschreibung',
    is_active   TINYINT(1)                      NOT NULL DEFAULT 1,
    created_at  TIMESTAMP                       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP                       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Tutorial-Videos pro Admin-Seite — nur für Admins sichtbar, nicht für Members';
