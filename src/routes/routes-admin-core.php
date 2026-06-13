<?php
/**
 * glulando — Admin Core Routes v4.0 (LITE Phase 3.5)
 * v4.0 13.06.2026: + POST /bulk-mail/ai-draft (BulkMailAiController::draft)
 *       — KI-Texter (generate + improve) fuer Rundmails.
 * v3.9 13.06.2026: + POST /bulk-mail/test (CustomerAdminController::bulkMailTest)
 *       — Test-/Vorschau-Mail an EINE Adresse (Default = Admin-E-Mail).
 * v3.8 13.06.2026: + Bulk-Mail Routes (CustomerAdminController) — Rundmail an
 *       Members (Reaktivierung an alle / Werbung nur an Newsletter-Opt-in),
 *       optional Inaktivitaets-Filter + Zeitplan. Static /bulk-mail/* Routes.
 * v3.7 02.06.2026: + Quentn-Export Routes (QuentnExportController) — status/tags/export.
 *       Static routes /members/quentn/* VOR /members/{id} Wildcard.
 * v3.6 06.05.2026: + GET /setup-status (AdminSetupStatusController) — Admin-Home Setup-Check
 *       (AI-Key, DS24-ID, Affiliate-Produkte, Branding, Rechtstexte, AVV).
 * v3.5 04.05.2026: + Welcome-Popup Routes (WelcomePopupController) — einmaliges,
 *       nicht-schliessbares Tutorial-Video beim ersten Admin-Login.
 * v3.4 03.05.2026: + POST /branding/auto-generate (BrandingController::autoGenerate)
 *       AI-Branding-Pipeline: Logo (fal.ai) + Slogan + Farben (AiService).
 * v3.3 02.05.2026: + GET /onboarding/seeding-status (LiteOnboardingController)
 *       fuer UI-Polling waehrend Background-Seeding der KI-Experten.
 * v3.2: + /community/additional Owner-Self-Service (Quota + Create)
 * v3.1: + /affiliate-products CRUD + /preview (Promolink-Auto-Fetch)
 * v3.0: + POST /legal/accept (Admin akzeptiert AVV explizit)
 * v2.9: + /legal/avv-view (dynamisches AVV-HTML, print-optimiert, Browser-PDF)
 * v2.8: + /legal/status + /legal/avv-pdf (AdminLegalController)
 * v2.7: + /ai-models (AdminAiModelController)
 * v2.6: + digistore/products-list
 */

use Glulando\Controllers\AdminController;
use Glulando\Controllers\CustomerAdminController;
use Glulando\Controllers\BulkMailAiController;
use Glulando\Controllers\AdminSettingsExtraController;
use Glulando\Controllers\AdminMemberExtController;
use Glulando\Controllers\QuentnExportController;
use Glulando\Controllers\MemberDetailController;
use Glulando\Controllers\MemberActionsController;
use Glulando\Controllers\MemberInsightController;
use Glulando\Controllers\MemberAddController;
use Glulando\Controllers\PlanController;
use Glulando\Controllers\UploadController;
use Glulando\Controllers\AdminBunnyUploadController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\NotificationController;
use Glulando\Controllers\BrandingController;
use Glulando\Controllers\BrandingPresetController;
use Glulando\Controllers\SidebarLabelController;
use Glulando\Controllers\BubbleConfigController;
use Glulando\Controllers\AdminIntelligenceController;
use Glulando\Controllers\AdminHomeInsightsController;
use Glulando\Controllers\AdminSetupStatusController;
use Glulando\Controllers\AdminAiModelController;
use Glulando\Controllers\KiAutoTaskController;
use Glulando\Controllers\CoachProfileController;
use Glulando\Controllers\CoachAvatarGenController;
use Glulando\Controllers\DigistoreProductsController;
use Glulando\Controllers\AdminLegalController;
use Glulando\Controllers\AdminAffiliateProductsController;
use Glulando\Controllers\CommunityAdditionalController;
use Glulando\Controllers\LiteOnboardingController;
use Glulando\Controllers\WelcomePopupController;

return function ($r) {
    $r->get('/intelligence', [AdminIntelligenceController::class, 'analyze']);

    $r->get('/home-insights', [AdminHomeInsightsController::class, 'index']);
    $r->get('/home-insights/sparklines', [AdminHomeInsightsController::class, 'sparklines']);
    $r->get('/home-insights/online', [AdminHomeInsightsController::class, 'online']);

    // v3.6: Setup-Status fuer Admin-Home (Onboarding-Check fuer neue Admins)
    $r->get('/setup-status', [AdminSetupStatusController::class, 'index']);

    // v3.5: Welcome-Popup (erstes Admin-Login, einmalig, nicht schliessbar)
    $r->get('/welcome-popup', [WelcomePopupController::class, 'get']);
    $r->post('/welcome-popup/seen', [WelcomePopupController::class, 'markSeen']);

    // v3.3: LITE Onboarding-Status (Polling waehrend Background-Seeding)
    $r->get('/onboarding/seeding-status', [LiteOnboardingController::class, 'seedingStatus']);

    // v3.0: Legal (AVV-Nachweis + dynamisches HTML + PDF-Fallback + Accept)
    $r->get('/legal/status', [AdminLegalController::class, 'status']);
    $r->post('/legal/accept', [AdminLegalController::class, 'accept']);
    $r->get('/legal/avv-view', [AdminLegalController::class, 'avvView']);
    $r->get('/legal/avv-pdf', [AdminLegalController::class, 'avvPdf']);

    // v3.1: Affiliate-Products (LITE Phase 3.1) — static routes VOR {id} Wildcard
    $r->post('/affiliate-products/preview', [AdminAffiliateProductsController::class, 'preview']);
    $r->get('/affiliate-products', [AdminAffiliateProductsController::class, 'list']);
    $r->post('/affiliate-products', [AdminAffiliateProductsController::class, 'create']);
    $r->patch('/affiliate-products/{id}', [AdminAffiliateProductsController::class, 'update']);
    $r->delete('/affiliate-products/{id}', [AdminAffiliateProductsController::class, 'delete']);

    // v3.2: Owner-Self-Service Zusatz-Communities (DS24-Upsell-Quota)
    $r->get('/community/additional/quota', [CommunityAdditionalController::class, 'quota']);
    $r->post('/community/additional', [CommunityAdditionalController::class, 'create']);

    $r->get('/ai-models', [AdminAiModelController::class, 'list']);

    $r->get('/ki-tasks', [KiAutoTaskController::class, 'list']);
    $r->get('/ki-tasks/history', [KiAutoTaskController::class, 'history']);
    $r->post('/ki-tasks/approve-all', [KiAutoTaskController::class, 'approveAll']);
    $r->post('/ki-tasks/{id}/approve', [KiAutoTaskController::class, 'approve']);
    $r->post('/ki-tasks/{id}/reject', [KiAutoTaskController::class, 'reject']);

    $r->get('/tenants', [AdminController::class, 'tenants']);
    $r->get('/tenants/{id}', [AdminController::class, 'tenant']);
    $r->patch('/tenants/{id}', [AdminController::class, 'updateTenant']);
    $r->get('/stats', [AdminController::class, 'platformStats']);
    $r->get('/dashboard', [CustomerAdminController::class, 'dashboard']);
    $r->get('/analytics', [CustomerAdminController::class, 'analytics']);

    // v3.7: Quentn-Export — static routes VOR /members/{id} Wildcard
    $r->get('/members/quentn/status', [QuentnExportController::class, 'status']);
    $r->get('/members/quentn/tags', [QuentnExportController::class, 'tags']);
    $r->post('/members/quentn/export', [QuentnExportController::class, 'export']);

    $r->get('/members/extended', [AdminMemberExtController::class, 'extendedList']);
    $r->get('/members/add-info', [MemberAddController::class, 'addMemberInfo']);
    $r->get('/members/export', [CustomerAdminController::class, 'exportMembers']);
    $r->get('/members', [CustomerAdminController::class, 'members']);
    $r->post('/members', [MemberAddController::class, 'addMember']);
    $r->get('/members/{id}/detail', [MemberDetailController::class, 'detail']);
    $r->get('/members/{id}/insight', [MemberInsightController::class, 'insight']);
    $r->post('/members/{id}/ai-push', [MemberInsightController::class, 'aiPush']);
    $r->post('/members/{id}/login-as', [AdminMemberExtController::class, 'loginAsMember']);
    $r->post('/members/{id}/credits', [MemberActionsController::class, 'adjustCredits']);
    $r->post('/members/{id}/reset-password', [MemberActionsController::class, 'resetPassword']);
    $r->get('/members/{id}/notes', [MemberActionsController::class, 'getNotes']);
    $r->post('/members/{id}/notes', [MemberActionsController::class, 'addNote']);
    $r->delete('/members/{id}/notes/{noteId}', [MemberActionsController::class, 'deleteNote']);
    $r->post('/members/{id}/mail', [MemberActionsController::class, 'sendMail']);
    $r->patch('/members/{id}/gamification', [MemberActionsController::class, 'updateGamification']);
    $r->patch('/members/{id}', [CustomerAdminController::class, 'updateMember']);
    $r->delete('/members/{id}', [CustomerAdminController::class, 'deleteMember']);

    $r->get('/settings/sidebar-labels', [SidebarLabelController::class, 'get']);
    $r->post('/settings/sidebar-labels', [SidebarLabelController::class, 'save']);
    $r->get('/settings/general', [CustomerAdminController::class, 'getGeneralSettings']);
    $r->patch('/settings/general', [CustomerAdminController::class, 'updateGeneralSettings']);
    $r->get('/settings/api-keys', [CustomerAdminController::class, 'getApiKeys']);
    $r->patch('/settings/api-keys', [CustomerAdminController::class, 'updateApiKeys']);
    $r->post('/settings/api-keys/test', [CustomerAdminController::class, 'testApiKey']);
    $r->get('/settings/ai', [CustomerAdminController::class, 'getAiSettings']);
    $r->patch('/settings/ai', [CustomerAdminController::class, 'updateAiSettings']);

    $r->get('/settings/digistore/products-list', [DigistoreProductsController::class, 'list']);
    $r->get('/settings/digistore', [CustomerAdminController::class, 'getDigistoreSettings']);
    $r->patch('/settings/digistore', [CustomerAdminController::class, 'updateDigistoreSettings']);
    $r->post('/settings/digistore/products', [CustomerAdminController::class, 'addDigistoreProduct']);
    $r->delete('/settings/digistore/products/{id}', [CustomerAdminController::class, 'deleteDigistoreProduct']);
    $r->get('/settings/email', [CustomerAdminController::class, 'getEmailSettings']);
    $r->patch('/settings/email', [CustomerAdminController::class, 'updateEmailSettings']);
    $r->post('/settings/email/test', [CustomerAdminController::class, 'testEmailSettings']);
    $r->patch('/settings/email/templates/{type}', [CustomerAdminController::class, 'updateEmailTemplate']);
    $r->get('/settings/credits', [AdminSettingsExtraController::class, 'getCreditSettings']);
    $r->patch('/settings/credits', [AdminSettingsExtraController::class, 'updateCreditSettings']);
    $r->get('/settings/notifications', [AdminSettingsExtraController::class, 'getNotificationSettings']);
    $r->patch('/settings/notifications', [AdminSettingsExtraController::class, 'updateNotificationSettings']);
    $r->get('/settings/autoresponder', [CustomerAdminController::class, 'getAutoresponderSettings']);
    $r->patch('/settings/autoresponder', [CustomerAdminController::class, 'updateAutoresponderSettings']);
    $r->post('/settings/autoresponder/test', [CustomerAdminController::class, 'testAutoresponder']);

    // v3.8/v3.9/v4.0: Bulk-Mail (Rundmail) — Reaktivierung an alle / Werbung nur Opt-in.
    // Static routes; {id} Wildcard zuletzt.
    $r->post('/bulk-mail/preview', [CustomerAdminController::class, 'bulkMailPreview']);
    $r->post('/bulk-mail/test', [CustomerAdminController::class, 'bulkMailTest']);
    $r->post('/bulk-mail/ai-draft', [BulkMailAiController::class, 'draft']);
    $r->get('/bulk-mail', [CustomerAdminController::class, 'bulkMailList']);
    $r->post('/bulk-mail', [CustomerAdminController::class, 'bulkMailCreate']);
    $r->post('/bulk-mail/{id}/cancel', [CustomerAdminController::class, 'bulkMailCancel']);

    $r->get('/coach-profile/avatar-styles', [CoachAvatarGenController::class, 'styles']);
    $r->post('/coach-profile/generate-avatar', [CoachAvatarGenController::class, 'generate']);
    $r->get('/coach-profile', [CoachProfileController::class, 'get']);
    $r->patch('/coach-profile', [CoachProfileController::class, 'update']);

    $r->get('/bubble/settings', [BubbleConfigController::class, 'getSettings']);
    $r->patch('/bubble/settings', [BubbleConfigController::class, 'updateSettings']);
    $r->post('/bubble/avatar', [BubbleConfigController::class, 'uploadAvatar']);
    $r->delete('/bubble/avatar', [BubbleConfigController::class, 'removeAvatar']);

    // v3.4: Branding (static routes VOR /branding/presets/{id} Wildcard)
    $r->post('/branding/auto-generate', [BrandingController::class, 'autoGenerate']);
    $r->get('/branding', [BrandingController::class, 'get']);
    $r->patch('/branding', [BrandingController::class, 'update']);

    $r->get('/branding/presets', [BrandingPresetController::class, 'list']);
    $r->post('/branding/presets', [BrandingPresetController::class, 'save']);
    $r->post('/branding/presets/{id}/activate', [BrandingPresetController::class, 'activate']);
    $r->put('/branding/presets/{id}', [BrandingPresetController::class, 'overwrite']);
    $r->delete('/branding/presets/{id}', [BrandingPresetController::class, 'delete']);

    $r->get('/plan/current', [PlanController::class, 'current']);
    $r->get('/plan/features', [PlanController::class, 'features']);
    $r->post('/plan/check', [PlanController::class, 'check']);
    $r->get('/plan/usage', [PlanController::class, 'usage']);
    $r->get('/plan/access', [PlanController::class, 'getAccess']);
    $r->patch('/plan/access', [PlanController::class, 'updateAccess']);
    $r->patch('/plan/features/{feature}', [PlanController::class, 'toggleFeature']);

    $r->post('/upload/image',       [UploadController::class,           'uploadImage']);
    $r->post('/upload/media',       [UploadController::class,           'uploadMedia']);
    $r->post('/upload/bunny-video', [AdminBunnyUploadController::class, 'uploadVideo']);

    $r->post('/domains', [CustomDomainController::class, 'create']);
    $r->patch('/domains/{id}', [CustomDomainController::class, 'update']);
    $r->delete('/domains/{id}', [CustomDomainController::class, 'delete']);
    $r->post('/domains/{id}/verify', [CustomDomainController::class, 'verify']);
    $r->get('/domains/{id}/status', [CustomDomainController::class, 'status']);

    $r->post('/mail/welcome', [NotificationController::class, 'sendWelcome']);
    $r->post('/mail/nurture', [NotificationController::class, 'triggerNurture']);
    $r->post('/mail/credit-warning', [NotificationController::class, 'triggerCreditWarning']);
    $r->post('/mail/re-engage', [NotificationController::class, 'triggerReEngage']);
    $r->post('/mail/ki-notification', [CustomerAdminController::class, 'sendKiNotification']);
};
