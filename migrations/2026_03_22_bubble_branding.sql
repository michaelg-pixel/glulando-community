-- Bubble Branding: Branding-Bild + Chat-Farbe
-- 2026-03-22

ALTER TABLE webapps ADD COLUMN bubble_branding_image VARCHAR(500) DEFAULT NULL AFTER agent_avatar_url;
ALTER TABLE webapps ADD COLUMN bubble_chat_color VARCHAR(7) DEFAULT NULL AFTER bubble_branding_image;
