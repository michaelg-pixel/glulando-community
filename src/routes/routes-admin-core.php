<?php
/**
 * glulando — Admin Core Routes v1.5
 * v1.5: + GET /intelligence (AdminIntelligenceController)
 * v1.4: + Bubble Settings (GET/PATCH /bubble/settings, avatar upload/remove)
 * v1.3: + Sidebar Labels (GET/POST /settings/sidebar-labels)
 * v1.2: Member Actions (credits, password, notes, mail)
 */

use Glulando\Controllers\AdminController;
use Glulando\Controllers\CustomerAdminController;
use Glulando\Controllers\AdminSettingsExtraController;
use Glulando\Controllers\AdminMemberExtController;
use Glulando\Controllers\MemberDetailController;
use Glulando\Controllers\MemberActionsController;
use Glulando\Controllers\PlanController;
use Glulando\Controllers\UploadController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\NotificationController;
use Glulando\Controllers\BrandingController;
use Glulando\Controllers\SidebarLabelController;
use Glulando\Controllers\BubbleConfigController;
use Glulando\Controllers\AdminIntelligenceController;

return function ($r) {
    // Intelligence — datengetriebene KI-Analyse beim Login
    $r->get('/intelligence', [AdminIntelligenceController::class, 'analyze']);

    // Tenants
    $r->get('/tenants', [AdminController::class, 'tenants']);
    $r->get('/tenants/{id}', [AdminController::class, 'tenant']);
    $r->patch('/tenants/{id}', [AdminController::class, 'updateTenant']);
    $r->get('/stats', [AdminController::class, 'platformStats']);

    // Dashboard & Analytics
    $r->get('/dashboard', [CustomerAdminController::class, 'dashboard']);
    $r->get('/analytics', [CustomerAdminController::class, 'analytics']);

    // Members — static routes first
    $r->get('/members/extended', [AdminMemberExtController::class, 'extendedList']);
    $r->get('/members/add-info', [CustomerAdminController::class, 'addMemberInfo']);
    $r->get('/members/export', [CustomerAdminController::class, 'exportMembers']);
    $r->get('/members', [CustomerAdminController::class, 'members']);
    $r->post('/members', [CustomerAdminController::class, 'addMember']);

    // Members — parameterized routes
    $r->get('/members/{id}/detail', [MemberDetailController::class, 'detail']);
    $r->get('/members/{id}/avv-download', [AdminMemberExtController::class, 'avvDownload']);
    $r->post('/members/{id}/login-as', [AdminMemberExtController::class, 'loginAsMember']);
    $r->post('/members/{id}/credits', [MemberActionsController::class, 'adjustCredits']);
    $r->post('/members/{id}/reset-password', [MemberActionsController::class, 'resetPassword']);
    $r->get('/members/{id}/notes', [MemberActionsController::class, 'getNotes']);
    $r->post('/members/{id}/notes', [MemberActionsController::class, 'addNote']);
    $r->delete('/members/{id}/notes/{noteId}', [MemberActionsController::class, 'deleteNote']);
    $r->post('/members/{id}/mail', [MemberActionsController::class, 'sendMail']);
    $r->patch('/members/{id}', [CustomerAdminController::class, 'updateMember']);
    $r->delete('/members/{id}', [CustomerAdminController::class, 'deleteMember']);

    // Settings
    $r->get('/settings/sidebar-labels', [SidebarLabelController::class, 'get']);
    $r->post('/settings/sidebar-labels', [SidebarLabelController::class, 'save']);
    $r->get('/settings/general', [CustomerAdminController::class, 'getGeneralSettings']);
    $r->patch('/settings/general', [CustomerAdminController::class, 'updateGeneralSettings']);
    $r->get('/settings/api-keys', [CustomerAdminController::class, 'getApiKeys']);
    $r->patch('/settings/api-keys', [CustomerAdminController::class, 'updateApiKeys']);
    $r->post('/settings/api-keys/test', [CustomerAdminController::class, 'testApiKey']);
    $r->get('/settings/ai', [CustomerAdminController::class, 'getAiSettings']);
    $r->patch('/settings/ai', [CustomerAdminController::class, 'updateAiSettings']);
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

    // Bubble Settings (KI-Coach Konfiguration)
    $r->get('/bubble/settings', [BubbleConfigController::class, 'getSettings']);
    $r->patch('/bubble/settings', [BubbleConfigController::class, 'updateSettings']);
    $r->post('/bubble/avatar', [BubbleConfigController::class, 'uploadAvatar']);
    $r->delete('/bubble/avatar', [BubbleConfigController::class, 'removeAvatar']);

    // Branding
    $r->get('/branding', [BrandingController::class, 'get']);
    $r->patch('/branding', [BrandingController::class, 'update']);

    // Plan
    $r->get('/plan/current', [PlanController::class, 'current']);
    $r->get('/plan/features', [PlanController::class, 'features']);
    $r->post('/plan/check', [PlanController::class, 'check']);
    $r->get('/plan/usage', [PlanController::class, 'usage']);
    $r->get('/plan/access', [PlanController::class, 'getAccess']);
    $r->patch('/plan/access', [PlanController::class, 'updateAccess']);
    $r->patch('/plan/features/{feature}', [PlanController::class, 'toggleFeature']);

    // Upload
    $r->post('/upload/image', [UploadController::class, 'uploadImage']);
    $r->post('/upload/media', [UploadController::class, 'uploadMedia']);

    // Domains
    $r->post('/domains', [CustomDomainController::class, 'create']);
    $r->patch('/domains/{id}', [CustomDomainController::class, 'update']);
    $r->delete('/domains/{id}', [CustomDomainController::class, 'delete']);
    $r->post('/domains/{id}/verify', [CustomDomainController::class, 'verify']);
    $r->get('/domains/{id}/status', [CustomDomainController::class, 'status']);

    // Mail & Notifications
    $r->post('/mail/welcome', [NotificationController::class, 'sendWelcome']);
    $r->post('/mail/nurture', [NotificationController::class, 'triggerNurture']);
    $r->post('/mail/credit-warning', [NotificationController::class, 'triggerCreditWarning']);
    $r->post('/mail/re-engage', [NotificationController::class, 'triggerReEngage']);
    $r->post('/mail/ki-notification', [CustomerAdminController::class, 'sendKiNotification']);
};
