-- glulando — DS24-Partnerprogramm je Community
-- Bereits am 15.08.2026 auf der Live-DB ausgefuehrt.
--
-- ds24_product_ids
--   Eigene Digistore24-Produkt-IDs des Community-Admins (kommagetrennt).
--   Ds24VendorLinkTagger v1.1 prueft diese Liste ZUERST und faellt danach
--   auf platform_settings.ds24_own_product_ids zurueck. Nur bei Treffern
--   wird die Affiliate-ID des Werbers in den redir-Link gesetzt.
--
-- ds24_commission_percent
--   REINER ANZEIGEWERT (0-50). Die tatsaechliche Provision stellt der Admin
--   im Digistore24-Produkt ein — das kann unser System technisch nicht.
--   Der Wert steuert nur, was dem Mitglied im Werbelink-Widget angezeigt
--   wird. Weicht er vom DS24-Produkt ab, waere das ein falsches Versprechen.
--
-- ds24_signup_url
--   Affiliate-Anmeldeseite des Admins bei Digistore24. Wird dem Mitglied
--   als Button im Provisions-Modal gezeigt. Nur https.

ALTER TABLE referral_settings
  ADD COLUMN ds24_product_ids VARCHAR(500) NULL AFTER welcome_gift_default,
  ADD COLUMN ds24_commission_percent TINYINT UNSIGNED NOT NULL DEFAULT 10 AFTER ds24_product_ids,
  ADD COLUMN ds24_signup_url VARCHAR(500) NULL AFTER ds24_commission_percent;
