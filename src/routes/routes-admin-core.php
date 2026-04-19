<?php
/**
 * glulando — Admin Core Routes v2.8
 * v2.8: + /legal/status + /legal/avv-pdf (AdminLegalController) — AVV-Signatur-Nachweis + PDF-Download
 * v2.7: + /ai-models (AdminAiModelController) — listet verfuegbare KI-Models basierend auf Keys
 * v2.6: + digistore/products-list (Produkte von DS24 API abrufen)
 * v2.5: addMember + addMemberInfo via MemberAddController (Community-Auswahl + Membership)
 * v2.4: + member gamification PATCH (badges/points from admin detail)
 */

use Glulando\Controllers\AdminController;
use Glulando\Controllers\CustomerAdminController;
use Glulando\Controllers\AdminSettingsExtraController;
use Glulando\Controllers\AdminMemberExtController;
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
use Glulando\Controllers\AdminAiModelController;
use Glulando\Controllers\KiAutoTaskController;
use Glulando\Controllers\CoachProfileController;
use Glulando\Controllers\CoachAvatarGenController;
use Glulando\Controllers\DigistoreProductsController;
use Glulando\Controllers\AdminLegalController;

return function ($r) {
    $r->get('/intelligence', [AdminIntelligenceController::class, 'analyze']);

    $r->get('/home-insights', [AdminHomeInsightsController::class, 'index']);
    $r->get('/home-insights/sparklines', [AdminHomeInsightsController::class, 'sparklines']);
    $r->get('/home-insights/online', [AdminHomeInsightsController::class, 'online']);

    // v2.8: Legal (AVV + Signierungs-Nachweis)
    $r->get('/legal/status', [AdminLegalController::class, 'status']);
    $r->get('/legal/avv-pdf', [AdminLegalController::class, 'avvPdf']);

    // v2.7: KI-Model Discovery (verfuegbare Models basierend auf eingetragenen API-Keys)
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

    // v2.6: Static route BEFORE /settings/digistore (wildcard-Schutz)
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

    $r->get('/coach-profile/avatar-styles', [CoachAvatarGenController::class, 'styles']);
    $r->post('/coach-profile/generate-avatar', [CoachAvatarGenController::class, 'generate']);
    $r->get('/coach-profile', [CoachProfileController::class, 'get']);
    $r->patch('/coach-profile', [CoachProfileController::class, 'update']);

    $r->get('/bubble/settings', [BubbleConfigController::class, 'getSettings']);
    $r->patch('/bubble/settings', [BubbleConfigController::class, 'updateSettings']);
    $r->post('/bubble/avatar', [BubbleConfigController::class, 'uploadAvatar']);
    $r->delete('/bubble/avatar', [BubbleConfigController::class, 'removeAvatar']);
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
