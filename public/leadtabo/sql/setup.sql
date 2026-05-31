-- ════════════════════════════════════════════════════════════════════
-- Leadtabo — Datenbank-Schema (eigenständig, leadtabo_ Prefix)
-- Läuft in der bestehenden Glulando-DB (glulandodb), aber komplett
-- entkoppelt: keine Foreign-Keys zu Glulando-Tabellen.
--
-- Setup:  mysql -u root glulandodb < public/leadtabo/sql/setup.sql
-- Reset:  alle Tables mit Prefix `leadtabo_` droppen (siehe unten).
--
-- Version: 1.0  (2026-05-31)
-- ════════════════════════════════════════════════════════════════════

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ────────────────────────────────────────────────────────────────────
-- 1) leadtabo_leads
-- Eintrag bei Submit auf Landingpage (vor Account-Anlage).
-- Wird zu Tenant promoted, sobald E-Mail bestätigt + Sandbox aktiv.
-- ────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `leadtabo_leads` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email`           VARCHAR(190) NOT NULL,
    `company_name`    VARCHAR(190) NOT NULL,
    `website_url`     VARCHAR(255) NOT NULL,
    `niche`           VARCHAR(64)  NOT NULL,
    `niche_other`     VARCHAR(190) DEFAULT NULL COMMENT 'Frei eingegeben wenn niche=__other',

    -- DOI / Aktivierung
    `verify_token`    CHAR(64)     DEFAULT NULL,
    `verified_at`     DATETIME     DEFAULT NULL,
    `status`          ENUM('new','verified','tenant_created','spam','unsubscribed') NOT NULL DEFAULT 'new',

    -- Tracking
    `utm_source`      VARCHAR(64)  DEFAULT NULL,
    `utm_medium`      VARCHAR(64)  DEFAULT NULL,
    `utm_campaign`    VARCHAR(128) DEFAULT NULL,
    `ad_variant`      VARCHAR(64)  DEFAULT NULL,
    `referrer`        VARCHAR(500) DEFAULT NULL,
    `ip_hash`         CHAR(64)     DEFAULT NULL COMMENT 'SHA-256 der IP (DSGVO)',
    `user_agent`      VARCHAR(500) DEFAULT NULL,

    -- Frühvogel
    `is_founder`      TINYINT(1)   NOT NULL DEFAULT 0,
    `founder_slot`    SMALLINT     DEFAULT NULL COMMENT 'Belegter Slot 1..50',

    `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_email` (`email`),
    KEY `idx_status` (`status`),
    KEY `idx_niche` (`niche`),
    KEY `idx_created` (`created_at`),
    KEY `idx_utm_campaign` (`utm_campaign`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ────────────────────────────────────────────────────────────────────
-- 2) leadtabo_tenants
-- Ein Kunde = ein Tenant. Eigene Sandbox, eigenes Branding, eigene Daten.
-- Keine Verbindung zu Glulando-`tenants`!
-- ────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `leadtabo_tenants` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `lead_id`         BIGINT UNSIGNED DEFAULT NULL COMMENT 'Herkunft (FK lose)',

    `slug`            VARCHAR(64)  NOT NULL COMMENT 'subdomain-tauglich',
    `company_name`    VARCHAR(190) NOT NULL,
    `niche`           VARCHAR(64)  NOT NULL,
    `website_url`     VARCHAR(255) NOT NULL,

    -- Owner-Login
    `owner_email`         VARCHAR(190) NOT NULL,
    `owner_password_hash` VARCHAR(255) DEFAULT NULL COMMENT 'NULL = Passwort noch nicht gesetzt',
    `owner_name`          VARCHAR(120) DEFAULT NULL,

    -- Branding (von KI aus Website extrahiert)
    `brand_primary`   CHAR(7)      DEFAULT NULL COMMENT '#RRGGBB',
    `brand_secondary` CHAR(7)      DEFAULT NULL,
    `brand_logo_url`  VARCHAR(500) DEFAULT NULL,
    `brand_font`      VARCHAR(64)  DEFAULT NULL,

    -- Plan / Pricing
    `plan`            ENUM('sandbox','founder','monthly','yearly') NOT NULL DEFAULT 'sandbox',
    `price_eur_cents` INT UNSIGNED DEFAULT NULL COMMENT 'Bezahlter Preis in Cent',
    `billing_cycle`   ENUM('once','monthly','yearly') DEFAULT NULL,
    `trial_ends_at`   DATETIME     DEFAULT NULL,
    `active_until`    DATETIME     DEFAULT NULL,
    `status`          ENUM('sandbox','active','past_due','cancelled') NOT NULL DEFAULT 'sandbox',

    -- Payment-Referenzen
    `stripe_customer_id`     VARCHAR(64) DEFAULT NULL,
    `stripe_subscription_id` VARCHAR(64) DEFAULT NULL,
    `ds24_order_id`          VARCHAR(64) DEFAULT NULL,

    `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_slug` (`slug`),
    UNIQUE KEY `uniq_owner_email` (`owner_email`),
    KEY `idx_plan_status` (`plan`, `status`),
    KEY `idx_lead` (`lead_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ────────────────────────────────────────────────────────────────────
-- 3) leadtabo_founder_slots
-- Frühvogel-Cohort: 50 nummerierte Plätze. Atomares Belegen via UPDATE.
-- Wird vom Setup initial mit 50 Zeilen befüllt (siehe Seed unten).
-- ────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `leadtabo_founder_slots` (
    `slot_no`     SMALLINT UNSIGNED NOT NULL,
    `tenant_id`   BIGINT UNSIGNED   DEFAULT NULL,
    `lead_id`     BIGINT UNSIGNED   DEFAULT NULL,
    `claimed_at`  DATETIME          DEFAULT NULL,
    PRIMARY KEY (`slot_no`),
    KEY `idx_claimed` (`claimed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ────────────────────────────────────────────────────────────────────
-- 4) leadtabo_audit_log
-- Generisches Audit für sensible Aktionen (DSGVO, Forensik, Debug).
-- ────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `leadtabo_audit_log` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`  BIGINT UNSIGNED DEFAULT NULL,
    `lead_id`    BIGINT UNSIGNED DEFAULT NULL,
    `event`      VARCHAR(64)     NOT NULL COMMENT 'lead.created, tenant.activated, ...',
    `severity`   ENUM('info','warn','error') NOT NULL DEFAULT 'info',
    `payload`    JSON            DEFAULT NULL,
    `ip_hash`    CHAR(64)        DEFAULT NULL,
    `created_at` DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_tenant_event` (`tenant_id`, `event`),
    KEY `idx_event` (`event`),
    KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ────────────────────────────────────────────────────────────────────
-- 5) leadtabo_consents
-- DSGVO: jede Einwilligung (DOI, Newsletter, Push, Cookies) protokolliert.
-- ────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `leadtabo_consents` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `lead_id`      BIGINT UNSIGNED DEFAULT NULL,
    `tenant_id`    BIGINT UNSIGNED DEFAULT NULL,
    `consent_type` VARCHAR(48)     NOT NULL COMMENT 'doi_email, marketing_email, push, cookies_marketing',
    `granted`      TINYINT(1)      NOT NULL,
    `ip_hash`      CHAR(64)        DEFAULT NULL,
    `evidence`     JSON            DEFAULT NULL COMMENT 'Form-Snapshot, User-Agent, Text-Version',
    `created_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_lead_type` (`lead_id`, `consent_type`),
    KEY `idx_tenant_type` (`tenant_id`, `consent_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ════════════════════════════════════════════════════════════════════
-- SEED: 50 Frühvogel-Slots befüllen (idempotent via INSERT IGNORE)
-- ════════════════════════════════════════════════════════════════════
INSERT IGNORE INTO `leadtabo_founder_slots` (`slot_no`) VALUES
(1),(2),(3),(4),(5),(6),(7),(8),(9),(10),
(11),(12),(13),(14),(15),(16),(17),(18),(19),(20),
(21),(22),(23),(24),(25),(26),(27),(28),(29),(30),
(31),(32),(33),(34),(35),(36),(37),(38),(39),(40),
(41),(42),(43),(44),(45),(46),(47),(48),(49),(50);

SET FOREIGN_KEY_CHECKS = 1;

-- ════════════════════════════════════════════════════════════════════
-- TEARDOWN (manuell bei Bedarf):
--   DROP TABLE IF EXISTS leadtabo_consents, leadtabo_audit_log,
--                        leadtabo_founder_slots, leadtabo_tenants,
--                        leadtabo_leads;
-- ════════════════════════════════════════════════════════════════════
