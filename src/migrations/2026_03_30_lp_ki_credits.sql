-- Migration: Page Builder KI Credit-Kosten
-- Datum: 2026-03-30
-- Feature Keys für LandingPageKiController

INSERT INTO credit_costs (feature_key, category, description, credits_required, api_cost_eur, min_credits, api_providers, active, created_at)
VALUES
  ('lp_ki_generate', 'page_builder', 'KI Landing Page Blueprint generieren (komplette Seite)',     3, 0.015, 2, 'gemini,openai', 1, NOW()),
  ('lp_ki_fill',     'page_builder', 'KI Section befüllen (RAG-Kontext)',                           1, 0.004, 1, 'gemini,openai', 1, NOW()),
  ('lp_ki_improve',  'page_builder', 'KI Text verbessern oder 3 Varianten generieren',              1, 0.003, 1, 'gemini,openai', 1, NOW()),
  ('lp_ki_analyze',  'page_builder', 'KI Conversion-Analyse der Landing Page',                     2, 0.008, 1, 'gemini,openai', 1, NOW()),
  ('lp_ki_copilot',  'page_builder', 'KI Copilot Chat Nachricht im Page Builder',                  1, 0.004, 1, 'gemini,openai', 1, NOW())
ON DUPLICATE KEY UPDATE
  description      = VALUES(description),
  credits_required = VALUES(credits_required),
  api_cost_eur     = VALUES(api_cost_eur),
  min_credits      = VALUES(min_credits),
  api_providers    = VALUES(api_providers),
  active           = VALUES(active);
