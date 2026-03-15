-- ============================================================
-- MIGRATION: Group Coaching — Pricing & Checkout
-- Admin kann Sessions kostenlos, via Stripe oder Digistore24 verkaufen
-- EXECUTED: 2026-03-15
-- ============================================================

-- Pricing-Felder auf Rooms
ALTER TABLE group_coaching_rooms
    ADD COLUMN pricing_type ENUM('free','stripe','digistore24') DEFAULT 'free' AFTER access_level,
    ADD COLUMN price_amount DECIMAL(8,2) NULL DEFAULT NULL AFTER pricing_type,
    ADD COLUMN price_currency VARCHAR(3) DEFAULT 'EUR' AFTER price_amount,
    ADD COLUMN digistore_product_id VARCHAR(100) NULL AFTER price_currency,
    ADD COLUMN stripe_price_id VARCHAR(100) NULL AFTER digistore_product_id,
    ADD COLUMN sales_page_text TEXT NULL AFTER stripe_price_id;

-- Buchungen / Käufe tracken (room_id = INT UNSIGNED to match group_coaching_rooms.id)
CREATE TABLE group_coaching_bookings (
    id              INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    room_id         INT UNSIGNED NOT NULL,
    user_id         BIGINT NOT NULL,
    webapp_id       BIGINT NOT NULL,
    payment_provider ENUM('free','stripe','digistore24') NOT NULL,
    payment_status  ENUM('pending','completed','refunded','failed') DEFAULT 'pending',
    amount          DECIMAL(8,2) DEFAULT 0.00,
    currency        VARCHAR(3) DEFAULT 'EUR',
    stripe_session_id    VARCHAR(200) NULL,
    stripe_payment_intent VARCHAR(200) NULL,
    digistore_order_id   VARCHAR(100) NULL,
    created_at      TIMESTAMP DEFAULT NOW(),
    completed_at    TIMESTAMP NULL,
    INDEX idx_room_user (room_id, user_id),
    INDEX idx_status (payment_status),
    INDEX idx_stripe (stripe_session_id),
    UNIQUE KEY uq_room_user (room_id, user_id),
    FOREIGN KEY (room_id) REFERENCES group_coaching_rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id)
);
