<?php
/**
 * glulando — Admin Services Routes v1.5
 * v1.5: + Launch Content routes (generate-drafts, drafts CRUD, image gen)
 * v1.4: + /rag/reindex-all (alle Quellen neu embedden)
 * v1.3: + RAG document import (PDF/PPTX/DOCX/TXT) via RagDocumentController
 */

use Glulando\Controllers\CreditSettingsController;
use Glulando\Controllers\CreditCalcController;
use Glulando\Controllers\BillingController;
use Glulando\Controllers\StripeProductController;
use Glulando\Controllers\ApiIntegrationController;
use Glulando\Controllers\AgentToolController;
use Glulando\Controllers\SkillController;
use Glulando\Controllers\RagController;
use Glulando\Controllers\RagDocumentController;
use Glulando\Controllers\LegalGeneratorController;
use Glulando\Controllers\ComplianceController;
use Glulando\Controllers\HelpCenterController;
use Glulando\Controllers\LaunchContentController;

return function ($r) {
    // Credits
    $r->get('/credits/packages', [CreditSettingsController::class, 'packages']);
    $r->post('/credits/packages', [CreditSettingsController::class, 'createPackage']);
    $r->patch('/credits/packages/{id}', [CreditSettingsController::class, 'updatePackage']);
    $r->delete('/credits/packages/{id}', [CreditSettingsController::class, 'deletePackage']);
    $r->get('/credits/stats', [CreditSettingsController::class, 'stats']);
    $r->get('/credits/costs', [CreditCalcController::class, 'listCosts']);
    $r->get('/credits/costs/{key}', [CreditCalcController::class, 'getCost']);
    $r->post('/credits/costs/{key}', [CreditCalcController::class, 'setCost']);
    $r->delete('/credits/costs/{key}', [CreditCalcController::class, 'removeCost']);
    $r->get('/credits/calculator', [CreditCalcController::class, 'calculator']);
    $r->get('/credits/overview', [CreditCalcController::class, 'overview']);
    $r->get('/credits/providers', [CreditCalcController::class, 'providers']);

    // Billing & Stripe
    $r->get('/billing/plan', [BillingController::class, 'currentPlan']);
    $r->get('/billing/plans', [BillingController::class, 'availablePlans']);
    $r->post('/billing/checkout', [BillingController::class, 'createCheckout']);
    $r->post('/billing/portal', [BillingController::class, 'customerPortal']);
    $r->get('/stripe/products', [StripeProductController::class, 'index']);
    $r->post('/stripe/products', [StripeProductController::class, 'create']);
    $r->patch('/stripe/products/{id}', [StripeProductController::class, 'update']);
    $r->delete('/stripe/products/{id}', [StripeProductController::class, 'delete']);
    $r->post('/stripe/products/{id}/checkout-link', [StripeProductController::class, 'checkoutLink']);

    // Integrations & Agent Tools
    $r->get('/integrations', [ApiIntegrationController::class, 'index']);
    $r->get('/integrations/catalog', [ApiIntegrationController::class, 'catalog']);
    $r->post('/integrations', [ApiIntegrationController::class, 'create']);
    $r->patch('/integrations/{id}', [ApiIntegrationController::class, 'update']);
    $r->delete('/integrations/{id}', [ApiIntegrationController::class, 'delete']);
    $r->post('/integrations/{id}/test', [ApiIntegrationController::class, 'test']);
    $r->get('/integrations/{id}/functions', [ApiIntegrationController::class, 'functions']);
    $r->post('/integrations/{id}/analyze', [AgentToolController::class, 'analyze']);
    $r->get('/integrations/{id}/tools', [AgentToolController::class, 'tools']);
    $r->patch('/tools/{id}', [AgentToolController::class, 'updateTool']);
    $r->delete('/tools/{id}', [AgentToolController::class, 'deleteTool']);
    $r->get('/tools/overview', [AgentToolController::class, 'overview']);
    $r->get('/agent-prompt-preview/{agentType}', [AgentToolController::class, 'promptPreview']);

    // Skills
    $r->get('/skills', [SkillController::class, 'index']);
    $r->post('/skills', [SkillController::class, 'create']);
    $r->patch('/skills/{id}', [SkillController::class, 'update']);
    $r->delete('/skills/{id}', [SkillController::class, 'delete']);
    $r->patch('/skills/{id}/toggle', [SkillController::class, 'toggle']);
    $r->get('/skills/templates', [SkillController::class, 'templates']);
    $r->post('/skills/import', [SkillController::class, 'importTemplate']);
    $r->post('/skills/interview', [SkillController::class, 'processInterview']);
    $r->get('/skills/analytics', [SkillController::class, 'analytics']);
    $r->get('/skills/gaps', [SkillController::class, 'gaps']);

    // RAG (v1.4: + reindex-all)
    $r->get('/rag/stats', [RagController::class, 'stats']);
    $r->get('/rag/sources', [RagController::class, 'listSources']);
    $r->post('/rag/reindex-all', [RagController::class, 'reindexAll']);
    $r->post('/rag/sources/text', [RagController::class, 'importText']);
    $r->post('/rag/sources/pdf', [RagController::class, 'importPdf']);
    $r->post('/rag/sources/document', [RagDocumentController::class, 'importDocument']);
    $r->post('/rag/sources/youtube', [RagController::class, 'importYouTube']);
    $r->post('/rag/sources/url', [RagController::class, 'importUrl']);
    $r->post('/rag/sources/image', [RagController::class, 'importImage']);
    $r->post('/rag/sources/image-url', [RagController::class, 'importImageUrl']);
    $r->delete('/rag/sources/{id}', [RagController::class, 'deleteSource']);
    $r->post('/rag/sources/{id}/reindex', [RagController::class, 'reindexSource']);
    $r->get('/rag/settings', [RagController::class, 'getSettings']);
    $r->patch('/rag/settings', [RagController::class, 'updateSettings']);

    // Launch Content (static routes before wildcard!)
    $r->post('/launch/generate-drafts', [LaunchContentController::class, 'generateDrafts']);
    $r->get('/launch/drafts', [LaunchContentController::class, 'getDrafts']);
    $r->patch('/launch/drafts/{index}', [LaunchContentController::class, 'updateDraft']);
    $r->post('/launch/drafts/{index}/image', [LaunchContentController::class, 'generateImage']);

    // Legal & Compliance
    $r->post('/legal/generate', [LegalGeneratorController::class, 'generate']);
    $r->post('/legal/disclaimer', [LegalGeneratorController::class, 'logDisclaimer']);
    $r->get('/legal', [ComplianceController::class, 'adminLegalPages']);
    $r->post('/legal', [ComplianceController::class, 'adminSaveLegalPage']);
    $r->patch('/legal/{id}/publish', [ComplianceController::class, 'adminPublishLegalPage']);
    $r->get('/compliance/consents', [ComplianceController::class, 'adminConsentOverview']);
    $r->get('/compliance/opt-ins', [ComplianceController::class, 'adminOptInStatus']);

    // Help Center (static routes before wildcard!)
    $r->get('/help/articles', [HelpCenterController::class, 'index']);
    $r->get('/help/search', [HelpCenterController::class, 'search']);
    $r->get('/help/popular', [HelpCenterController::class, 'popular']);
    $r->get('/help/articles/{slug}', [HelpCenterController::class, 'show']);
};
