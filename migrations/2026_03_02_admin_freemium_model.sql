-- ═══════════════════════════════════════════════════════════════
-- Migration: Admin Freemium Model
-- Datum: 02.03.2026
-- Beschreibung: Free-Plan fuer Admins, kaskadierende Konfiguration
--               SuperAdmin → Admin → Member
-- ═══════════════════════════════════════════════════════════════

-- 1. billing_plan um 'free' erweitern
ALTER TABLE webapps
    MODIFY COLUMN billing_plan
    ENUM('free','starter','pro','business','enterprise')
    DEFAULT 'free';

-- 2. Neue Felder in webapps
ALTER TABLE webapps
    ADD COLUMN member_limit INT DEFAULT 50
    COMMENT 'NULL = unbegrenzt, Free-Plan = 50',
    ADD COLUMN signup_source VARCHAR(100) DEFAULT 'organic'
    COMMENT 'organic, referral, affiliate, ad_campaign';

-- Bestehende (bezahlte) WebApps: unbegrenzte Members
UPDATE webapps SET member_limit = NULL WHERE billing_plan != 'free';

-- 3. limit-Spalte in feature_flags
ALTER TABLE feature_flags
    ADD COLUMN `limit` INT DEFAULT NULL
    COMMENT 'NULL = unbegrenzt, Zahl = Max-Anzahl';

-- 4. Plan-Feature-Defaults (SuperAdmin konfigurierbar)
CREATE TABLE plan_feature_defaults (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    plan ENUM('free','starter','pro','business','enterprise') NOT NULL,
    feature VARCHAR(50) NOT NULL,
    enabled BOOLEAN NOT NULL DEFAULT FALSE,
    `limit` INT DEFAULT NULL COMMENT 'NULL = unbegrenzt',
    UNIQUE KEY unique_plan_feature (plan, feature)
);

-- Free-Plan: Basis-Features mit Limits
INSERT INTO plan_feature_defaults (plan, feature, enabled, `limit`) VALUES
    ('free', 'community_feed', TRUE, NULL),
    ('free', 'video_courses', TRUE, 1),
    ('free', 'webinars', TRUE, 1),
    ('free', 'vsl', TRUE, 1),
    ('free', 'landing_pages', TRUE, 1),
    ('free', 'ki_coach', TRUE, 20),
    ('free', 'ai_agent', TRUE, 20),
    ('free', 'onboarding_flow', TRUE, NULL),
    ('free', 'gamification', TRUE, NULL),
    ('free', 'smart_booking', FALSE, NULL),
    ('free', 'contentflow', FALSE, NULL),
    ('free', 'smart_crm', FALSE, NULL),
    ('free', 'auto_pilot', FALSE, NULL),
    ('free', 'support_system', FALSE, NULL),
    ('free', 'buddy_system', FALSE, NULL),
    ('free', 'voice_clone', FALSE, NULL),
    ('free', 'custom_domain', FALSE, NULL),
    ('free', 'rag_knowledge', FALSE, NULL),
    ('free', 'email_automation', FALSE, NULL),
    ('free', 'advanced_analytics', FALSE, NULL),
    ('free', 'affiliate_system', FALSE, NULL),
    ('free', 'white_label', FALSE, NULL);

-- Starter: Alles aus Free ohne Limits + Email
INSERT INTO plan_feature_defaults (plan, feature, enabled, `limit`) VALUES
    ('starter', 'community_feed', TRUE, NULL),
    ('starter', 'video_courses', TRUE, NULL),
    ('starter', 'webinars', TRUE, NULL),
    ('starter', 'vsl', TRUE, NULL),
    ('starter', 'landing_pages', TRUE, NULL),
    ('starter', 'ki_coach', TRUE, NULL),
    ('starter', 'ai_agent', TRUE, NULL),
    ('starter', 'onboarding_flow', TRUE, NULL),
    ('starter', 'gamification', TRUE, NULL),
    ('starter', 'smart_booking', FALSE, NULL),
    ('starter', 'contentflow', FALSE, NULL),
    ('starter', 'smart_crm', FALSE, NULL),
    ('starter', 'auto_pilot', FALSE, NULL),
    ('starter', 'support_system', FALSE, NULL),
    ('starter', 'buddy_system', FALSE, NULL),
    ('starter', 'voice_clone', FALSE, NULL),
    ('starter', 'custom_domain', FALSE, NULL),
    ('starter', 'rag_knowledge', FALSE, NULL),
    ('starter', 'email_automation', TRUE, NULL),
    ('starter', 'advanced_analytics', FALSE, NULL),
    ('starter', 'affiliate_system', FALSE, NULL),
    ('starter', 'white_label', FALSE, NULL);

-- Pro: Starter + Premium-Features
INSERT INTO plan_feature_defaults (plan, feature, enabled, `limit`) VALUES
    ('pro', 'community_feed', TRUE, NULL),
    ('pro', 'video_courses', TRUE, NULL),
    ('pro', 'webinars', TRUE, NULL),
    ('pro', 'vsl', TRUE, NULL),
    ('pro', 'landing_pages', TRUE, NULL),
    ('pro', 'ki_coach', TRUE, NULL),
    ('pro', 'ai_agent', TRUE, NULL),
    ('pro', 'onboarding_flow', TRUE, NULL),
    ('pro', 'gamification', TRUE, NULL),
    ('pro', 'smart_booking', TRUE, NULL),
    ('pro', 'contentflow', TRUE, NULL),
    ('pro', 'smart_crm', TRUE, NULL),
    ('pro', 'auto_pilot', FALSE, NULL),
    ('pro', 'support_system', TRUE, NULL),
    ('pro', 'buddy_system', TRUE, NULL),
    ('pro', 'voice_clone', TRUE, NULL),
    ('pro', 'custom_domain', TRUE, 2),
    ('pro', 'rag_knowledge', TRUE, NULL),
    ('pro', 'email_automation', TRUE, NULL),
    ('pro', 'advanced_analytics', TRUE, NULL),
    ('pro', 'affiliate_system', TRUE, NULL),
    ('pro', 'white_label', FALSE, NULL);

-- Business: Pro + Auto-Pilot + White-Label
INSERT INTO plan_feature_defaults (plan, feature, enabled, `limit`) VALUES
    ('business', 'community_feed', TRUE, NULL),
    ('business', 'video_courses', TRUE, NULL),
    ('business', 'webinars', TRUE, NULL),
    ('business', 'vsl', TRUE, NULL),
    ('business', 'landing_pages', TRUE, NULL),
    ('business', 'ki_coach', TRUE, NULL),
    ('business', 'ai_agent', TRUE, NULL),
    ('business', 'onboarding_flow', TRUE, NULL),
    ('business', 'gamification', TRUE, NULL),
    ('business', 'smart_booking', TRUE, NULL),
    ('business', 'contentflow', TRUE, NULL),
    ('business', 'smart_crm', TRUE, NULL),
    ('business', 'auto_pilot', TRUE, NULL),
    ('business', 'support_system', TRUE, NULL),
    ('business', 'buddy_system', TRUE, NULL),
    ('business', 'voice_clone', TRUE, NULL),
    ('business', 'custom_domain', TRUE, 2),
    ('business', 'rag_knowledge', TRUE, NULL),
    ('business', 'email_automation', TRUE, NULL),
    ('business', 'advanced_analytics', TRUE, NULL),
    ('business', 'affiliate_system', TRUE, NULL),
    ('business', 'white_label', TRUE, NULL);

-- Enterprise: Alles
INSERT INTO plan_feature_defaults (plan, feature, enabled, `limit`) VALUES
    ('enterprise', 'community_feed', TRUE, NULL),
    ('enterprise', 'video_courses', TRUE, NULL),
    ('enterprise', 'webinars', TRUE, NULL),
    ('enterprise', 'vsl', TRUE, NULL),
    ('enterprise', 'landing_pages', TRUE, NULL),
    ('enterprise', 'ki_coach', TRUE, NULL),
    ('enterprise', 'ai_agent', TRUE, NULL),
    ('enterprise', 'onboarding_flow', TRUE, NULL),
    ('enterprise', 'gamification', TRUE, NULL),
    ('enterprise', 'smart_booking', TRUE, NULL),
    ('enterprise', 'contentflow', TRUE, NULL),
    ('enterprise', 'smart_crm', TRUE, NULL),
    ('enterprise', 'auto_pilot', TRUE, NULL),
    ('enterprise', 'support_system', TRUE, NULL),
    ('enterprise', 'buddy_system', TRUE, NULL),
    ('enterprise', 'voice_clone', TRUE, NULL),
    ('enterprise', 'custom_domain', TRUE, 2),
    ('enterprise', 'rag_knowledge', TRUE, NULL),
    ('enterprise', 'email_automation', TRUE, NULL),
    ('enterprise', 'advanced_analytics', TRUE, NULL),
    ('enterprise', 'affiliate_system', TRUE, NULL),
    ('enterprise', 'white_label', TRUE, NULL);

-- 5. Admin-Zugangs-Einstellungen (pro WebApp konfigurierbar)
CREATE TABLE webapp_access_settings (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id BIGINT NOT NULL UNIQUE,
    registration_mode ENUM('open','invite_only','funnel_only','closed') DEFAULT 'open',
    free_member_enabled BOOLEAN DEFAULT TRUE,
    free_member_chat_limit INT DEFAULT 5,
    free_member_credits INT DEFAULT 10,
    public_webinar_pages BOOLEAN DEFAULT TRUE,
    public_vsl_pages BOOLEAN DEFAULT TRUE,
    public_landing_pages BOOLEAN DEFAULT TRUE,
    public_register_page BOOLEAN DEFAULT TRUE,
    member_paid_enabled BOOLEAN DEFAULT FALSE,
    member_price_monthly DECIMAL(10,2) DEFAULT NULL,
    member_premium_price_monthly DECIMAL(10,2) DEFAULT NULL,
    member_payment_provider ENUM('stripe','digistore24') DEFAULT NULL,
    member_digistore_product_id VARCHAR(100) DEFAULT NULL,
    member_stripe_price_id VARCHAR(100) DEFAULT NULL,
    double_opt_in_required BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT NOW(),
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    INDEX idx_webapp (webapp_id)
);

-- Default Access-Settings fuer bestehende WebApps
INSERT INTO webapp_access_settings (webapp_id, registration_mode, free_member_enabled)
SELECT id, 'open', TRUE FROM webapps;

-- 6. User Signup-Tracking
ALTER TABLE users
    ADD COLUMN signup_source_type ENUM('direct','webinar','vsl','landing_page','invite','api') DEFAULT 'direct',
    ADD COLUMN signup_source_id BIGINT NULL,
    ADD COLUMN signup_utm_source VARCHAR(100) NULL,
    ADD COLUMN signup_utm_medium VARCHAR(100) NULL,
    ADD COLUMN signup_utm_campaign VARCHAR(100) NULL;

-- 7. Landing Pages fuer Registrierung erweitern
ALTER TABLE landing_pages
    ADD COLUMN registration_enabled BOOLEAN DEFAULT FALSE,
    ADD COLUMN linked_webinar_id BIGINT NULL,
    ADD COLUMN linked_vsl_id BIGINT NULL,
    ADD COLUMN redirect_after_signup VARCHAR(500) NULL,
    ADD COLUMN signup_count INT DEFAULT 0,
    ADD COLUMN is_public BOOLEAN DEFAULT FALSE;

-- 8. Plan-Config in platform_settings
INSERT INTO platform_settings (`key`, `value`) VALUES
    ('free_plan_enabled', 'true'),
    ('free_plan_member_limit', '50'),
    ('free_plan_webinar_limit', '1'),
    ('free_plan_vsl_limit', '1'),
    ('free_plan_course_limit', '1'),
    ('free_plan_landing_page_limit', '1'),
    ('free_plan_ai_daily_limit', '20'),
    ('free_plan_starter_credits', '10'),
    ('public_pages_allowed', 'true'),
    ('admin_member_free_access_allowed', 'true'),
    ('admin_registration_mode', 'open'),
    ('starter_monthly_price', '49'),
    ('starter_lifetime_price', '499'),
    ('pro_monthly_price', '99'),
    ('pro_lifetime_price', '999'),
    ('business_monthly_price', '149'),
    ('business_lifetime_price', '1499'),
    ('enterprise_monthly_price', '199'),
    ('enterprise_lifetime_price', '1999');
