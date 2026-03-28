-- Migration: Funnel Checkout + DS24 Login Tracking
-- Datum: 28.03.2026

-- 1. DS24 First-Login Tracking Feld
ALTER TABLE users ADD COLUMN ds24_first_login_at TIMESTAMP NULL DEFAULT NULL AFTER signup_source_id;

-- 2. Index fuer DS24 Login-Tracking Cron
CREATE INDEX idx_users_ds24_login ON users (signup_source_id, ds24_first_login_at, last_login_at);
