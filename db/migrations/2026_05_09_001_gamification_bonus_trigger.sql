-- ──────────────────────────────────────────────────────────────
-- Migration: Multiplier + Referral-Boost als DB-Trigger
-- Erstellt: 2026-05-09 / Glulando Lite Gamification Phase 3
--
-- Manuell ausfuehren:
--   mysql -u glulando_user -p glulandodb < db/migrations/2026_05_09_001_gamification_bonus_trigger.sql
--
-- Effekt:
--   Bei jedem 'earn'-Eintrag wird geprueft ob der User aktive Boost-Perks hat.
--   - multiplier        → +100% Bonus auf JEDEN earn-Punkt (alle Aktionen)
--   - referral_boost    → +100% Bonus NUR auf reference_type='referral'-Punkte
--   Bonus-Eintraege erkennt man am reason-Prefix → keine Endlos-Rekursion.
-- ──────────────────────────────────────────────────────────────

DROP TRIGGER IF EXISTS tg_gamification_bonus_apply;

DELIMITER $$

CREATE TRIGGER tg_gamification_bonus_apply
AFTER INSERT ON gamification_points
FOR EACH ROW
BEGIN
    DECLARE has_multiplier INT DEFAULT 0;
    DECLARE has_ref_boost  INT DEFAULT 0;

    -- Nur bei 'earn'-Typen, und niemals fuer Bonus-Eintraege selbst (Anti-Loop)
    IF NEW.type = 'earn'
       AND NEW.points > 0
       AND (NEW.reason IS NULL OR (NEW.reason NOT LIKE 'multiplier_bonus:%' AND NEW.reason NOT LIKE 'referral_boost:%'))
    THEN
        -- Multiplier (gilt fuer alle earn-Punkte)
        SELECT COUNT(*) INTO has_multiplier
        FROM user_perks
        WHERE user_id = NEW.user_id
          AND webapp_id = NEW.webapp_id
          AND perk_type = 'multiplier'
          AND consumed_at IS NULL
          AND (expires_at IS NULL OR expires_at > NOW());

        IF has_multiplier > 0 THEN
            INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id)
            VALUES (NEW.webapp_id, NEW.user_id, NEW.points, 'earn',
                    CONCAT('multiplier_bonus: ', COALESCE(NEW.reason, 'earn')),
                    NEW.reference_type, NEW.reference_id);
        END IF;

        -- Referral-Boost (nur fuer reference_type = 'referral')
        IF NEW.reference_type = 'referral' THEN
            SELECT COUNT(*) INTO has_ref_boost
            FROM user_perks
            WHERE user_id = NEW.user_id
              AND webapp_id = NEW.webapp_id
              AND perk_type = 'referral_boost'
              AND consumed_at IS NULL
              AND (expires_at IS NULL OR expires_at > NOW());

            IF has_ref_boost > 0 THEN
                INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id)
                VALUES (NEW.webapp_id, NEW.user_id, NEW.points, 'earn',
                        CONCAT('referral_boost: ', COALESCE(NEW.reason, 'referral')),
                        NEW.reference_type, NEW.reference_id);
            END IF;
        END IF;
    END IF;
END$$

DELIMITER ;
