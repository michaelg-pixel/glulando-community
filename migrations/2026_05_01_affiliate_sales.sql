-- =====================================================================
-- Affiliate Sales Tracking (Lite)
-- Trackt DS24-Käufe der Member über Admin-Affiliate-Links
-- =====================================================================

CREATE TABLE IF NOT EXISTS affiliate_sales (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL COMMENT 'Tenant/Community',
    user_id BIGINT NULL COMMENT 'Member der gekauft hat (NULL bei anonymem Klick)',
    click_id BIGINT NULL COMMENT 'Optional Link zu partner_clicks',
    ds24_order_id VARCHAR(100) NOT NULL COMMENT 'DS24 Order ID',
    ds24_billing_type VARCHAR(50) NULL COMMENT 'single, subscription, refund, rebill',
    product_id VARCHAR(100) NULL COMMENT 'DS24 product ID',
    product_name VARCHAR(255) NULL,
    expert_id BIGINT NULL COMMENT 'KI-Experte der empfohlen hat (fake_community_members.id)',
    post_id BIGINT NULL COMMENT 'Post in dem der Affiliate-Link war',
    sale_amount DECIMAL(10,2) NULL,
    commission_amount DECIMAL(10,2) NULL,
    currency VARCHAR(3) DEFAULT 'EUR',
    buyer_email VARCHAR(255) NULL,
    buyer_first_name VARCHAR(100) NULL,
    buyer_last_name VARCHAR(100) NULL,
    status ENUM('pending','approved','paid','refunded','reversed','chargeback') NOT NULL DEFAULT 'pending',
    raw_payload JSON NULL COMMENT 'Original DS24 IPN Payload',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_ds24_order_billing (ds24_order_id, ds24_billing_type),
    KEY idx_webapp_user (webapp_id, user_id),
    KEY idx_webapp_created (webapp_id, created_at DESC),
    KEY idx_status (webapp_id, status),
    KEY idx_expert (expert_id),
    KEY idx_buyer_email (buyer_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
