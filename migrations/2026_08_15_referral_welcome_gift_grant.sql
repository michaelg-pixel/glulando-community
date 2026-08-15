-- glulando — Willkommensgeschenk Baustein 2 (Einloesung beim Double-Opt-in)
-- Bereits am 15.08.2026 auf der Live-DB ausgefuehrt.
--
-- affiliates.welcome_gift_ref
--   Standard-Wahl des Werbers (welches freigegebene Geschenk seine
--   Eingeladenen bekommen). Wird IMMER gegen den Admin-Pool geprueft
--   (ReferralGiftService::sanitizeChoice) — der Wert allein gewaehrt nichts.
--
-- users.welcome_gift_ref / welcome_gift_granted_at
--   Was der Geworbene tatsaechlich bekommen hat und wann.
--   granted_at macht die Vergabe idempotent (zweiter Verify tut nichts).

ALTER TABLE affiliates
  ADD COLUMN welcome_gift_ref VARCHAR(40) NULL AFTER promo_code;

ALTER TABLE users
  ADD COLUMN welcome_gift_ref VARCHAR(40) NULL,
  ADD COLUMN welcome_gift_granted_at DATETIME NULL;
