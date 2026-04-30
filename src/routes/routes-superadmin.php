<?php
/**
 * glulando - SuperAdmin Routes v17.0
 * v17.0: + Affiliate-Pool CRUD (LITE Phase 3)
 *        Endpoints unter /api/v1/superadmin/affiliate-pool
 * v16.5: + POST /features/test-mail (temporaer — Testmail Bestaetigungsmail)
 * v16.4: + DELETE /billing/transactions/{id}
 * v16.3: + GET /contracts/{id}/pdf
 * v16.2: + /partners/{id}/clicks
 * v16.1: + /partners/export.csv
 * v16: + Partner Management Endpoints
 */

use Glulando\Controllers\SuperAdminController;
use Glulando\Controllers\SuperAdminContractPdfController;
use Glulando\Controllers\SuperAdminCreditCostController;
use Glulando\Controllers\SuperAdminMailjetController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\BillingController;
use Glulando\Controllers\AffiliateController;
use Glulando\Controllers\ComplianceController;
use Glulando\Controllers\SupportController;
use Glulando\Controllers\TutorialVideoController;
use Glulando\Controllers\PayoutController;
use Glulando\Controllers\ProviderRoutingController;
use Glulando\Controllers\SuperadminApiIntelligenceController;
use Glulando\Controllers\PlatformFeatureController;
use Glulando\Controllers\FeatureLaunchController;
use Glulando\Controllers\PartnerReferralMapController;
use Glulando\Controllers\SuperAdminTenantPanelController;
use Glulando\Controllers\SuperAdminPartnerController;
use Glulando\Controllers\SuperadminAffiliatePoolController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    $router->group('/api/v1/superadmin', function ($r) {
        // Dashboard
        $r->get('/dashboard', [SuperAdminController::class, 'dashboard']);
        $r->get('/search', [SuperAdminController::class, 'globalSearch']);

        // Tenants
        $r->get('/tenants', [SuperAdminController::class, 'tenants']);
        $r->post('/tenants', [SuperAdminController::class, 'createTenant']);
        $r->patch('/tenants/{id}', [SuperAdminController::class, 'updateTenantStatus']);
        $r->delete('/tenants/{id}', [SuperAdminController::class, 'deleteTenant']);
        $r->get('/tenants/{id}/detail', [SuperAdminController::class, 'tenantDetail']);
        $r->post('/tenants/{id}/suspend', [SuperAdminController::class, 'suspendTenant']);
        $r->post('/tenants/{id}/reactivate', [SuperAdminController::class, 'reactivateTenant']);
        $r->post('/tenants/{id}/impersonate', [SuperAdminController::class, 'impersonate']);
        $r->post('/tenants/recalculate-tiers', [SuperAdminController::class, 'recalculateTiers']);

        // v14: Tenant-Panel
        $r->get('/tenants/{id}/panel', [SuperAdminTenantPanelController::class, 'panel']);
        $r->post('/tenants/{id}/send-message', [SuperAdminTenantPanelController::class, 'sendMessage']);
        $r->post('/tenants/{id}/send-push', [SuperAdminTenantPanelController::class, 'sendPush']);
        $r->post('/tenants/{id}/data-export', [SuperAdminTenantPanelController::class, 'dataExport']);

        // v13: Partner-Referral-Map
        $r->get('/partner-referrals', [PartnerReferralMapController::class, 'map']);

        // v16+: Partner Management — static routes VOR {id} Wildcard
        $r->get('/partners/stats', [SuperAdminPartnerController::class, 'stats']);
        $r->get('/partners/export.csv', [SuperAdminPartnerController::class, 'exportCsv']);
        $r->get('/partners', [SuperAdminPartnerController::class, 'index']);
        $r->get('/partners/{id}', [SuperAdminPartnerController::class, 'show']);
        $r->get('/partners/{id}/clicks', [SuperAdminPartnerController::class, 'clicks']);
        $r->patch('/partners/{id}', [SuperAdminPartnerController::class, 'update']);
        $r->delete('/partners/{id}', [SuperAdminPartnerController::class, 'destroy']);

        // v17.0: Affiliate-Pool (LITE Phase 3) — static routes VOR {id} Wildcard
        $r->get('/affiliate-pool/stats', [SuperadminAffiliatePoolController::class, 'stats']);
        $r->get('/affiliate-pool/niches', [SuperadminAffiliatePoolController::class, 'niches']);
        $r->post('/affiliate-pool/seed-tenant/{wid}', [SuperadminAffiliatePoolController::class, 'seedTenant']);
        $r->get('/affiliate-pool', [SuperadminAffiliatePoolController::class, 'list']);
        $r->post('/affiliate-pool', [SuperadminAffiliatePoolController::class, 'create']);
        $r->get('/affiliate-pool/{id}', [SuperadminAffiliatePoolController::class, 'get']);
        $r->patch('/affiliate-pool/{id}', [SuperadminAffiliatePoolController::class, 'update']);
        $r->delete('/affiliate-pool/{id}', [SuperadminAffiliatePoolController::class, 'delete']);
        $r->post('/affiliate-pool/{id}/toggle', [SuperadminAffiliatePoolController::class, 'toggleActive']);

        // WebApps (Legacy)
        $r->get('/webapps', [SuperAdminController::class, 'webapps']);
        $r->get('/webapps/{id}/features', [SuperAdminController::class, 'webappFeatures']);
        $r->patch('/webapps/{id}/features', [SuperAdminController::class, 'toggleFeature']);

        // Platform Features — static routes VOR {id} Wildcards
        $r->post('/features/test-mail', [PlatformFeatureController::class, 'testMail']);
        $r->get('/features/catalog', [PlatformFeatureController::class, 'catalog']);
        $r->patch('/features/catalog', [PlatformFeatureController::class, 'updateCatalog']);
        $r->get('/features/matrix', [PlatformFeatureController::class, 'matrix']);
        $r->patch('/features/toggle', [PlatformFeatureController::class, 'toggle']);
        $r->get('/features/launches', [FeatureLaunchController::class, 'index']);
        $r->post('/features/launch', [FeatureLaunchController::class, 'launch']);
        $r->post('/features/webapp/{id}/backfill', [FeatureLaunchController::class, 'backfill']);
        $r->get('/features/launch/{cohort}', [FeatureLaunchController::class, 'preview']);

        // Contracts & Credits — static routes VOR {id} Wildcards
        $r->get('/contracts', [SuperAdminController::class, 'contracts']);
        $r->post('/contracts/remind', [SuperAdminController::class, 'remindContracts']);
        $r->get('/contracts/{id}/pdf', [SuperAdminContractPdfController::class, 'export']);
        $r->get('/credits', [SuperAdminController::class, 'creditsOverview']);
        $r->post('/credits/adjust', [SuperAdminController::class, 'adjustCredits']);

        $r->get('/credit-costs', [SuperAdminCreditCostController::class, 'index']);
        $r->patch('/credit-costs', [SuperAdminCreditCostController::class, 'bulkUpdate']);
        $r->post('/credit-costs', [SuperAdminCreditCostController::class, 'create']);

        // Provider Routing
        $r->get('/provider-routing', [ProviderRoutingController::class, 'index']);
        $r->patch('/provider-routing', [ProviderRoutingController::class, 'update']);
        $r->post('/provider-routing', [ProviderRoutingController::class, 'create']);
        $r->delete('/provider-routing/{id}', [ProviderRoutingController::class, 'delete']);

        // API Intelligence
        $r->get('/api-intelligence/overview', [SuperadminApiIntelligenceController::class, 'overview']);
        $r->get('/api-intelligence/providers', [SuperadminApiIntelligenceController::class, 'providers']);
        $r->get('/api-intelligence/tenants', [SuperadminApiIntelligenceController::class, 'tenants']);
        $r->get('/api-intelligence/trends', [SuperadminApiIntelligenceController::class, 'trends']);

        // Settings
        $r->get('/settings', [SuperAdminController::class, 'settings']);
        $r->patch('/settings', [SuperAdminController::class, 'updateSettings']);
        $r->post('/maintenance', [SuperAdminController::class, 'toggleMaintenance']);
        $r->get('/audit-log', [SuperAdminController::class, 'auditLog']);

        // v15: Mailjet
        $r->get('/mailjet',       [SuperAdminMailjetController::class, 'get']);
        $r->patch('/mailjet',     [SuperAdminMailjetController::class, 'update']);
        $r->post('/mailjet/test', [SuperAdminMailjetController::class, 'test']);

        // Domains
        $r->get('/domains', [CustomDomainController::class, 'superadminIndex']);
        $r->post('/domains/{id}/retry-ssl', [CustomDomainController::class, 'retrySsl']);

        // Billing
        $r->get('/billing/revenue', [BillingController::class, 'revenue']);
        $r->post('/billing/activate', [BillingController::class, 'manualActivate']);
        $r->get('/billing/plans', [BillingController::class, 'availablePlans']);
        $r->delete('/billing/transactions/{id}', [BillingController::class, 'deleteTransaction']);

        // Payouts
        $r->get('/payouts', [PayoutController::class, 'index']);
        $r->get('/payouts/stats', [PayoutController::class, 'stats']);
        $r->post('/payouts/{id}/retry-lexoffice', [PayoutController::class, 'retryLexoffice']);

        // Affiliates
        $r->get('/affiliates', [AffiliateController::class, 'superadminIndex']);
        $r->post('/affiliates/create', [AffiliateController::class, 'superadminCreate']);
        $r->get('/affiliates/reward-settings', [AffiliateController::class, 'superadminRewardSettings']);
        $r->patch('/affiliates/reward-settings', [AffiliateController::class, 'superadminUpdateRewardSettings']);
        $r->get('/affiliates/fraud-stats', [AffiliateController::class, 'superadminFraudStats']);
        $r->post('/affiliates/assets', [AffiliateController::class, 'superadminCreateAsset']);
        $r->get('/affiliates/top', [AffiliateController::class, 'superadminTopAffiliates']);
        $r->patch('/affiliates/{id}', [AffiliateController::class, 'superadminUpdate']);

        // Compliance
        $r->get('/compliance/deletions', [ComplianceController::class, 'superadminDeletions']);
        $r->patch('/compliance/deletions/{id}', [ComplianceController::class, 'superadminProcessDeletion']);
        $r->post('/compliance/data-export/{uid}', [ComplianceController::class, 'superadminDataExport']);
        $r->get('/compliance/consent-stats', [ComplianceController::class, 'superadminConsentStats']);
        $r->get('/launch/checklist', [ComplianceController::class, 'launchChecklist']);
        $r->get('/launch/readiness', [ComplianceController::class, 'launchReadiness']);

        // Support
        $r->get('/support/tickets', [SupportController::class, 'saTickets']);
        $r->post('/support/tickets', [SupportController::class, 'saCreateTicket']);
        $r->get('/support/tickets/{id}', [SupportController::class, 'saShowTicket']);
        $r->patch('/support/tickets/{id}', [SupportController::class, 'saUpdateTicket']);
        $r->post('/support/tickets/{id}/messages', [SupportController::class, 'saSendMessage']);
        $r->get('/support/stats', [SupportController::class, 'saStats']);

        // Tutorial Videos — static routes VOR {id} Wildcard
        $r->get('/tutorial-videos', [TutorialVideoController::class, 'index']);
        $r->post('/tutorial-videos/upload', [TutorialVideoController::class, 'uploadToBunny']);
        $r->post('/tutorial-videos', [TutorialVideoController::class, 'upsert']);
        $r->delete('/tutorial-videos/{page_key}', [TutorialVideoController::class, 'delete']);
        $r->patch('/tutorial-videos/{id}/toggle', [TutorialVideoController::class, 'toggle']);

    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
