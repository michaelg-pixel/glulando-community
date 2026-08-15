-- glulando — Willkommensgeschenk fuer das Empfehlungsprogramm
-- (Double-Sided Incentive, Baustein 1)
-- Bereits am 15.08.2026 auf der Live-DB ausgefuehrt.
--
-- welcome_gift_pool: JSON-Array von Refs, z.B. ["course_12","pdf_3"]
--   Ref-Format: (course|pdf)_{id} — Whitelist, wird bei jedem Zugriff
--   gegen webapp_id geprueft (ReferralGiftService::resolve).
-- welcome_gift_default: Ref, das gilt wenn der Werber nichts auswaehlt.

ALTER TABLE referral_settings
  ADD COLUMN welcome_gift_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER welcome_text,
  ADD COLUMN welcome_gift_pool JSON NULL AFTER welcome_gift_enabled,
  ADD COLUMN welcome_gift_default VARCHAR(40) NULL AFTER welcome_gift_pool;
