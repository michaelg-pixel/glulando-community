-- Migration: Onboarding V3 — Admin-Greeting + konfigurierbare Chips
-- Datum: 2026-03-15

-- Neue Spalten in webapp_settings für Admin-konfigurierbares Onboarding
ALTER TABLE webapp_settings
    ADD COLUMN onboarding_greeting TEXT NULL COMMENT 'Persönliche Begrüßung des Admins für neue Members',
    ADD COLUMN onboarding_video_url VARCHAR(500) NULL COMMENT 'Video-URL für Willkommensvideo',
    ADD COLUMN onboarding_chips JSON NULL COMMENT 'Admin-konfigurierbare Quick-Select Chips für Step 1 [{icon, label, value}]';
