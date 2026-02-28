<?php
/**
 * glulando.de — Route Definitions
 * REST API v1 — Block 1-17 (Auth, Onboarding, Chat, Community, Credits, Mail, Courses, Webinars, VSLs, Domains, Billing, Affiliates, SuperAdmin, KundenAdmin, Support, Compliance, Add-Ons)
 */

use Glulando\Core\Router;
use Glulando\Controllers\AuthController;
use Glulando\Controllers\UserController;
use Glulando\Controllers\WebAppController;
use Glulando\Controllers\FeatureController;
use Glulando\Controllers\AdminController;
use Glulando\Controllers\OnboardingController;
use Glulando\Controllers\ChatController;
use Glulando\Controllers\PostController;
use Glulando\Controllers\CommentController;
use Glulando\Controllers\LikeController;
use Glulando\Controllers\CreditController;
use Glulando\Controllers\NotificationController;
use Glulando\Controllers\CourseController;
use Glulando\Controllers\WebinarController;
use Glulando\Controllers\VslController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\BillingController;
use Glulando\Controllers\AffiliateController;
use Glulando\Controllers\SuperAdminController;
use Glulando\Controllers\CustomerAdminController;
use Glulando\Controllers\SupportController;
use Glulando\Controllers\ComplianceController;
use Glulando\Controllers\AddOnController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function (Router $router) {

    // ─── Auth (öffentlich) ──────────────────────────────────
    $router->post('/api/v1/auth/register', [AuthController::class, 'register']);
    $router->post('/api/v1/auth/login',    [AuthController::class, 'login']);
    $router->post('/api/v1/auth/logout',   [AuthController::class, 'logout']);
    $router->post('/api/v1/auth/refresh',  [AuthController::class, 'refresh']);

    // ─── Webhooks (öffentlich, Signatur-verifiziert) ────────
    $router->post('/api/webhooks/stripe',      [CreditController::class, 'stripeWebhook']);
    $router->post('/api/webhooks/digistore24', [BillingController::class, 'digistore24Webhook']);

    // ─── Affiliate Click-Tracking (öffentlich) ──────────────
    $router->get('/ref/{code}',                [AffiliateController::class, 'trackClick']);

    // ─── Interner Domain-Lookup (kein Auth, nur intern) ─────
    $router->get('/api/v1/internal/domain-lookup', [CustomDomainController::class, 'lookup']);

    // ─── DSGVO & Legal (öffentlich, Block 16) ───────────────
    $router->get('/api/v1/legal/{type}',       [ComplianceController::class, 'legalPage']);
    $router->post('/api/v1/cookie-consent',    [ComplianceController::class, 'cookieConsent']);
    $router->get('/api/v1/email/confirm/{token}', [ComplianceController::class, 'confirmOptIn']);
    $router->get('/api/v1/launch/health',      [ComplianceController::class, 'healthCheck']);

    // ─── SmartBooking öffentlich (Block 17) ─────────────────
    $router->get('/api/v1/booking/{slug}/available', [AddOnController::class, 'bookingAvailable']);
    $router->post('/api/v1/booking/{slug}/book',     [AddOnController::class, 'bookingBook']);
    $router->post('/api/v1/booking/{id}/cancel',     [AddOnController::class, 'bookingCancel']);

    // ─── Geschützte Routes ──────────────────────────────────
    $router->group('/api/v1', function ($r) {

        // User / Profile
        $r->get('/users/me',           [AuthController::class, 'me']);
        $r->patch('/users/me',         [AuthController::class, 'updateMe']);
        $r->get('/users',              [UserController::class, 'index']);
        $r->get('/users/{id}',         [UserController::class, 'show']);
        $r->patch('/users/{id}',       [UserController::class, 'update']);
        $r->delete('/users/{id}',      [UserController::class, 'delete']);
        $r->get('/users/{id}/credits', [UserController::class, 'credits']);

        // WebApp
        $r->get('/webapp',             [WebAppController::class, 'current']);
        $r->patch('/webapp',           [WebAppController::class, 'update']);
        $r->get('/webapp/stats',       [WebAppController::class, 'stats']);

        // Features
        $r->get('/features',           [FeatureController::class, 'index']);

        // ─── Custom Domains (Block 10) ─────────────────────
        $r->get('/domains',            [CustomDomainController::class, 'index']);

        // ─── Affiliate (Block 12) ──────────────────────────
        $r->get('/affiliate/dashboard',    [AffiliateController::class, 'dashboard']);
        $r->post('/affiliate/register',    [AffiliateController::class, 'register']);
        $r->patch('/affiliate/settings',   [AffiliateController::class, 'updateSettings']);
        $r->get('/affiliate/links',        [AffiliateController::class, 'generateLinks']);
        $r->get('/affiliate/assets',       [AffiliateController::class, 'assets']);

        // ─── Onboarding (Block 2) ──────────────────────────
        $r->get('/onboarding/status',     [OnboardingController::class, 'status']);
        $r->post('/onboarding/start',     [OnboardingController::class, 'start']);
        $r->post('/onboarding/message',   [OnboardingController::class, 'message']);
        $r->post('/onboarding/complete',  [OnboardingController::class, 'complete']);
        $r->post('/onboarding/quick-win', [OnboardingController::class, 'quickWin']);

        // ─── Chat / KI-Coach (Block 3) ─────────────────────
        $r->post('/chat/message',         [ChatController::class, 'message']);
        $r->get('/chat/history',          [ChatController::class, 'history']);
        $r->get('/chat/agents',           [ChatController::class, 'agents']);
        $r->delete('/chat/history',       [ChatController::class, 'clearHistory']);
        $r->get('/chat/memory',           [ChatController::class, 'getMemory']);
        $r->delete('/chat/memory',        [ChatController::class, 'clearMemory']);
        $r->delete('/chat/memory/{key}',  [ChatController::class, 'deleteMemoryKey']);

        // ─── Community Feed (Block 4) ──────────────────────
        $r->get('/feed',                      [PostController::class, 'feed']);
        $r->post('/posts',                    [PostController::class, 'create']);
        $r->get('/posts/{id}',                [PostController::class, 'show']);
        $r->patch('/posts/{id}',              [PostController::class, 'update']);
        $r->delete('/posts/{id}',             [PostController::class, 'delete']);
        $r->post('/posts/{id}/like',          [LikeController::class, 'toggle']);
        $r->post('/posts/{id}/comments',      [CommentController::class, 'create']);
        $r->patch('/comments/{id}',           [CommentController::class, 'update']);
        $r->delete('/comments/{id}',          [CommentController::class, 'delete']);

        // ─── Credits + Stripe (Block 5) ────────────────────
        $r->get('/credits/balance',           [CreditController::class, 'balance']);
        $r->get('/credits/history',           [CreditController::class, 'history']);
        $r->get('/credits/packages',          [CreditController::class, 'packages']);
        $r->post('/credits/purchase',         [CreditController::class, 'purchase']);
        $r->get('/credits/verify/{session}',  [CreditController::class, 'verify']);

        // ─── Notifications (Block 6) ───────────────────────
        $r->get('/notifications',             [NotificationController::class, 'index']);
        $r->patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
        $r->post('/notifications/read-all',   [NotificationController::class, 'markAllRead']);
        $r->get('/notifications/unread-count',[NotificationController::class, 'unreadCount']);

        // ─── Kurse (Block 7) ───────────────────────────────
        $r->get('/courses',                   [CourseController::class, 'index']);
        $r->get('/courses/my/progress',       [CourseController::class, 'myProgress']);
        $r->get('/courses/{id}',              [CourseController::class, 'show']);
        $r->post('/courses/{id}/progress',    [CourseController::class, 'saveProgress']);
        $r->post('/courses/{id}/complete',    [CourseController::class, 'completeVideo']);

        // ─── Webinare (Block 8) ────────────────────────────
        $r->get('/webinars',                  [WebinarController::class, 'index']);
        $r->get('/webinars/{id}',             [WebinarController::class, 'show']);
        $r->post('/webinars/{id}/register',   [WebinarController::class, 'register']);

        // ─── VSLs (Block 9) ────────────────────────────────
        $r->get('/vsls/{id}',                 [VslController::class, 'show']);

        // ─── Support-Tickets Member (Block 15) ─────────────
        $r->post('/support/tickets',               [SupportController::class, 'createTicket']);
        $r->get('/support/tickets',                [SupportController::class, 'myTickets']);
        $r->get('/support/tickets/{id}',           [SupportController::class, 'showTicket']);
        $r->post('/support/tickets/{id}/messages', [SupportController::class, 'sendMessage']);
        $r->post('/support/tickets/{id}/rate',     [SupportController::class, 'rateTicket']);
        $r->post('/support/tickets/{id}/close',    [SupportController::class, 'closeTicket']);

        // ─── DSGVO Privacy Member (Block 16) ───────────────
        $r->get('/privacy/my-data',            [ComplianceController::class, 'exportMyData']);
        $r->post('/privacy/delete-request',    [ComplianceController::class, 'requestDeletion']);
        $r->get('/privacy/delete-status',      [ComplianceController::class, 'deletionStatus']);
        $r->get('/privacy/consents',           [ComplianceController::class, 'myConsents']);
        $r->post('/privacy/consents',          [ComplianceController::class, 'updateConsent']);

        // ─── ContentFlow Member (Block 17) ─────────────────
        $r->get('/content-calendar',                   [AddOnController::class, 'contentIndex']);
        $r->post('/content-calendar',                  [AddOnController::class, 'contentCreate']);
        $r->patch('/content-calendar/{id}',            [AddOnController::class, 'contentUpdate']);
        $r->delete('/content-calendar/{id}',           [AddOnController::class, 'contentDelete']);
        $r->get('/content-calendar/stats',             [AddOnController::class, 'contentStats']);
        $r->post('/content-calendar/ai-ideas',         [AddOnController::class, 'contentAiIdeas']);
        $r->post('/content-calendar/ai-caption',       [AddOnController::class, 'contentAiCaption']);
        $r->patch('/content-calendar/{id}/schedule',   [AddOnController::class, 'contentSchedule']);
        $r->patch('/content-calendar/{id}/publish',    [AddOnController::class, 'contentPublish']);

        // ─── SmartCRM Member (Block 17) ────────────────────
        $r->get('/crm/leads',                          [AddOnController::class, 'crmLeads']);
        $r->post('/crm/leads',                         [AddOnController::class, 'crmCreateLead']);
        $r->patch('/crm/leads/{id}',                   [AddOnController::class, 'crmUpdateLead']);
        $r->delete('/crm/leads/{id}',                  [AddOnController::class, 'crmDeleteLead']);
        $r->get('/crm/leads/{id}/activities',          [AddOnController::class, 'crmActivities']);
        $r->post('/crm/leads/{id}/activities',         [AddOnController::class, 'crmAddActivity']);
        $r->post('/crm/leads/{id}/ai-score',           [AddOnController::class, 'crmAiScore']);
        $r->post('/crm/leads/{id}/ai-email',           [AddOnController::class, 'crmAiEmail']);
        $r->get('/crm/pipeline',                       [AddOnController::class, 'crmPipeline']);
        $r->get('/crm/stats',                          [AddOnController::class, 'crmStats']);
        $r->post('/crm/import',                        [AddOnController::class, 'crmImport']);

    }, [new AuthMiddleware()]);

    // ─── Admin Routes (Kunden-Admin) ────────────────────────
    $router->group('/api/v1/admin', function ($r) {
        // Legacy
        $r->get('/tenants',                    [AdminController::class, 'tenants']);
        $r->get('/tenants/{id}',               [AdminController::class, 'tenant']);
        $r->patch('/tenants/{id}',             [AdminController::class, 'updateTenant']);
        $r->get('/stats',                      [AdminController::class, 'platformStats']);

        // ─── KundenAdmin Dashboard (Block 14) ──────────────
        $r->get('/dashboard',                      [CustomerAdminController::class, 'dashboard']);
        $r->get('/analytics',                      [CustomerAdminController::class, 'analytics']);

        // ─── Mitglieder (Block 14) ─────────────────────────
        $r->get('/members',                        [CustomerAdminController::class, 'members']);
        $r->post('/members',                       [CustomerAdminController::class, 'addMember']);
        $r->patch('/members/{id}',                 [CustomerAdminController::class, 'updateMember']);
        $r->delete('/members/{id}',                [CustomerAdminController::class, 'deleteMember']);
        $r->get('/members/export',                 [CustomerAdminController::class, 'exportMembers']);

        // ─── Einstellungen (Block 14) ──────────────────────
        $r->get('/settings/general',               [CustomerAdminController::class, 'getGeneralSettings']);
        $r->patch('/settings/general',             [CustomerAdminController::class, 'updateGeneralSettings']);
        $r->get('/settings/api-keys',              [CustomerAdminController::class, 'getApiKeys']);
        $r->patch('/settings/api-keys',            [CustomerAdminController::class, 'updateApiKeys']);
        $r->post('/settings/api-keys/test',        [CustomerAdminController::class, 'testApiKey']);
        $r->get('/settings/ai',                    [CustomerAdminController::class, 'getAiSettings']);
        $r->patch('/settings/ai',                  [CustomerAdminController::class, 'updateAiSettings']);
        $r->get('/settings/digistore',             [CustomerAdminController::class, 'getDigistoreSettings']);
        $r->post('/settings/digistore/products',   [CustomerAdminController::class, 'addDigistoreProduct']);
        $r->get('/settings/email',                 [CustomerAdminController::class, 'getEmailSettings']);
        $r->patch('/settings/email/templates/{type}', [CustomerAdminController::class, 'updateEmailTemplate']);

        // Mail Trigger (Block 6)
        $r->post('/mail/welcome',              [NotificationController::class, 'sendWelcome']);
        $r->post('/mail/nurture',              [NotificationController::class, 'triggerNurture']);
        $r->post('/mail/credit-warning',       [NotificationController::class, 'triggerCreditWarning']);
        $r->post('/mail/re-engage',            [NotificationController::class, 'triggerReEngage']);

        // ─── Custom Domains (Block 10) ─────────────────────
        $r->post('/domains',                       [CustomDomainController::class, 'create']);
        $r->patch('/domains/{id}',                 [CustomDomainController::class, 'update']);
        $r->delete('/domains/{id}',                [CustomDomainController::class, 'delete']);
        $r->post('/domains/{id}/verify',           [CustomDomainController::class, 'verify']);
        $r->get('/domains/{id}/status',            [CustomDomainController::class, 'status']);

        // ─── Billing (Block 11) ────────────────────────────
        $r->get('/billing/plan',               [BillingController::class, 'currentPlan']);
        $r->get('/billing/plans',              [BillingController::class, 'availablePlans']);
        $r->post('/billing/checkout',          [BillingController::class, 'createCheckout']);

        // Kurse (Block 7)
        $r->post('/courses',                   [CourseController::class, 'create']);
        $r->patch('/courses/{id}',             [CourseController::class, 'update']);
        $r->delete('/courses/{id}',            [CourseController::class, 'delete']);
        $r->patch('/courses/{id}/publish',     [CourseController::class, 'togglePublish']);

        // Webinare (Block 8)
        $r->post('/webinars',                  [WebinarController::class, 'create']);
        $r->patch('/webinars/{id}',            [WebinarController::class, 'update']);
        $r->delete('/webinars/{id}',           [WebinarController::class, 'delete']);
        $r->patch('/webinars/{id}/status',     [WebinarController::class, 'setStatus']);

        // VSLs (Block 9)
        $r->get('/vsls',                       [VslController::class, 'index']);
        $r->post('/vsls',                      [VslController::class, 'create']);
        $r->patch('/vsls/{id}',                [VslController::class, 'update']);
        $r->delete('/vsls/{id}',               [VslController::class, 'delete']);
        $r->patch('/vsls/{id}/publish',        [VslController::class, 'togglePublish']);

        // ─── Support Admin (Block 15) ──────────────────────
        $r->get('/support/tickets',                         [SupportController::class, 'adminTickets']);
        $r->get('/support/tickets/{id}',                    [SupportController::class, 'adminShowTicket']);
        $r->patch('/support/tickets/{id}',                  [SupportController::class, 'adminUpdateTicket']);
        $r->post('/support/tickets/{id}/messages',          [SupportController::class, 'adminSendMessage']);
        $r->post('/support/tickets/{id}/escalate',          [SupportController::class, 'adminEscalate']);
        $r->post('/support/tickets/{id}/voice-url',         [SupportController::class, 'adminVoiceUrl']);
        $r->post('/support/tickets/{id}/tts',               [SupportController::class, 'adminTts']);
        $r->get('/support/stats',                           [SupportController::class, 'adminStats']);
        $r->get('/support/escalation-rules',                [SupportController::class, 'getEscalationRules']);
        $r->patch('/support/escalation-rules',              [SupportController::class, 'updateEscalationRules']);
        $r->get('/support/canned-responses',                [SupportController::class, 'getCannedResponses']);
        $r->post('/support/canned-responses',               [SupportController::class, 'createCannedResponse']);
        $r->delete('/support/canned-responses/{id}',        [SupportController::class, 'deleteCannedResponse']);

        // ─── Legal & Compliance Admin (Block 16) ───────────
        $r->get('/legal',                          [ComplianceController::class, 'adminLegalPages']);
        $r->post('/legal',                         [ComplianceController::class, 'adminSaveLegalPage']);
        $r->patch('/legal/{id}/publish',           [ComplianceController::class, 'adminPublishLegalPage']);
        $r->get('/compliance/consents',            [ComplianceController::class, 'adminConsentOverview']);
        $r->get('/compliance/opt-ins',             [ComplianceController::class, 'adminOptInStatus']);

        // ─── SmartBooking Admin (Block 17) ─────────────────
        $r->get('/booking/slots',                      [AddOnController::class, 'bookingSlots']);
        $r->post('/booking/slots',                     [AddOnController::class, 'bookingCreateSlot']);
        $r->patch('/booking/slots/{id}',               [AddOnController::class, 'bookingUpdateSlot']);
        $r->delete('/booking/slots/{id}',              [AddOnController::class, 'bookingDeleteSlot']);
        $r->get('/booking/appointments',               [AddOnController::class, 'bookingAppointments']);
        $r->patch('/booking/appointments/{id}',        [AddOnController::class, 'bookingUpdateAppointment']);
        $r->get('/booking/stats',                      [AddOnController::class, 'bookingStats']);

    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // ─── SuperAdmin Routes ──────────────────────────────────
    $router->group('/api/v1/superadmin', function ($r) {

        // ─── Dashboard (Block 13) ──────────────────────────
        $r->get('/dashboard',                      [SuperAdminController::class, 'dashboard']);
        $r->get('/search',                         [SuperAdminController::class, 'globalSearch']);

        // ─── Kunden-Verwaltung (Block 13) ──────────────────
        $r->get('/tenants/{id}/detail',            [SuperAdminController::class, 'tenantDetail']);
        $r->post('/tenants/{id}/suspend',          [SuperAdminController::class, 'suspendTenant']);
        $r->post('/tenants/{id}/reactivate',       [SuperAdminController::class, 'reactivateTenant']);
        $r->post('/tenants/{id}/impersonate',      [SuperAdminController::class, 'impersonate']);

        // ─── WebApp-Verwaltung (Block 13) ──────────────────
        $r->get('/webapps',                        [SuperAdminController::class, 'webapps']);
        $r->get('/webapps/{id}/features',          [SuperAdminController::class, 'webappFeatures']);
        $r->patch('/webapps/{id}/features',        [SuperAdminController::class, 'toggleFeature']);

        // ─── Verträge & Compliance (Block 13) ──────────────
        $r->get('/contracts',                      [SuperAdminController::class, 'contracts']);
        $r->post('/contracts/remind',              [SuperAdminController::class, 'remindContracts']);

        // ─── Credit-Übersicht (Block 13) ───────────────────
        $r->get('/credits',                        [SuperAdminController::class, 'creditsOverview']);
        $r->post('/credits/adjust',                [SuperAdminController::class, 'adjustCredits']);

        // ─── System-Einstellungen (Block 13) ───────────────
        $r->get('/settings',                       [SuperAdminController::class, 'settings']);
        $r->patch('/settings',                     [SuperAdminController::class, 'updateSettings']);
        $r->post('/maintenance',                   [SuperAdminController::class, 'toggleMaintenance']);

        // ─── Audit-Log (Block 13) ──────────────────────────
        $r->get('/audit-log',                      [SuperAdminController::class, 'auditLog']);

        // ─── Custom Domains (Block 10) ─────────────────────
        $r->get('/domains',                        [CustomDomainController::class, 'superadminIndex']);
        $r->post('/domains/{id}/retry-ssl',        [CustomDomainController::class, 'retrySsl']);

        // ─── Revenue Dashboard (Block 11) ──────────────────
        $r->get('/billing/revenue',                [BillingController::class, 'revenue']);
        $r->post('/billing/activate',              [BillingController::class, 'manualActivate']);

        // ─── Affiliates (Block 12) ─────────────────────────
        $r->get('/affiliates',                     [AffiliateController::class, 'superadminIndex']);
        $r->patch('/affiliates/{id}',              [AffiliateController::class, 'superadminUpdate']);
        $r->post('/affiliates/assets',             [AffiliateController::class, 'superadminCreateAsset']);
        $r->get('/affiliates/top',                 [AffiliateController::class, 'superadminTopAffiliates']);

        // ─── DSGVO & Launch SuperAdmin (Block 16) ──────────
        $r->get('/compliance/deletions',               [ComplianceController::class, 'superadminDeletions']);
        $r->patch('/compliance/deletions/{id}',        [ComplianceController::class, 'superadminProcessDeletion']);
        $r->post('/compliance/data-export/{uid}',      [ComplianceController::class, 'superadminDataExport']);
        $r->get('/compliance/consent-stats',           [ComplianceController::class, 'superadminConsentStats']);
        $r->get('/launch/checklist',                   [ComplianceController::class, 'launchChecklist']);
        $r->get('/launch/readiness',                   [ComplianceController::class, 'launchReadiness']);

    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);

    // ─── Health Check ───────────────────────────────────────
    $router->get('/api/health', function () {
        \Glulando\Core\Response::success([
            'status'  => 'ok',
            'version' => '1.0.0',
            'time'    => date('c'),
            'tenant'  => $GLOBALS['tenant_id'] ?? null,
        ]);
    });

    // ─── Platform Info (öffentlich) ─────────────────────────
    $router->get('/api/v1/platform/info', function () {
        $db = \Glulando\Core\Database::getInstance();
        $settings = $db->query(
            "SELECT `key`, `value` FROM platform_settings
             WHERE `key` IN ('platform_version', 'maintenance_mode', 'signup_credits')"
        );
        $info = [];
        foreach ($settings as $s) { $info[$s->key] = $s->value; }
        \Glulando\Core\Response::success([
            'platform'       => 'glulando',
            'version'        => $info['platform_version'] ?? '1.0.0',
            'maintenance'    => ($info['maintenance_mode'] ?? 'false') === 'true',
            'signup_credits' => (int) ($info['signup_credits'] ?? 10),
        ]);
    });
};
