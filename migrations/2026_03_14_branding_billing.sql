-- Branding Billing: Feature-Key für White-Label Footer
-- 3 Credits/Monat pro Landing Page ohne "Powered by glulando"
-- Keine echten API-Kosten (reiner Plattform-Aufschlag)

INSERT INTO credit_costs (feature_key, category, description, credits_required, api_cost_eur, min_credits, api_providers, active)
VALUES ('branding_removal', 'landing_page', 'White-Label Footer (kein Powered by glulando)', 3, 0.00, 3, NULL, 1)
ON DUPLICATE KEY UPDATE credits_required = 3, description = 'White-Label Footer (kein Powered by glulando)';
