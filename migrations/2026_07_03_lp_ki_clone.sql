-- glulando.de — 1:1 Screenshot-Klon (Page Builder)
-- Feature-Key: lp_ki_clone
-- API-Kosten: bis 6 Vision-Calls (Gemini Flash, GPT-4o Fallback) ≈ 0,03–0,20 €
-- 15 Credits = 1,35 € Umsatz → Marge > 85% im Normalfall

INSERT INTO credit_costs (feature_key, category, description, credits_required, api_cost_eur, min_credits, api_providers, active)
VALUES ('lp_ki_clone', 'landing_pages', '1:1 Klon aus Webseiten-Screenshot (Page Builder)', 15, 0.12, 3, 'gemini,openai', 1)
ON DUPLICATE KEY UPDATE
  description = VALUES(description),
  api_cost_eur = VALUES(api_cost_eur),
  api_providers = VALUES(api_providers);
