<?php
/**
 * glulando - SuperAdmin Routes v19.2
 * v19.2 27.07.2026: + Produkt-Mapping CRUD (SuperAdminProductMappingController):
 *      GET/POST /billing/mappings, PATCH/DELETE /billing/mappings/{id}.
 *      Eigener Pfad, damit der read-only Endpoint /billing/product-mappings
 *      (SuperAdminBillingExtController) unveraendert als Fallback bestehen bleibt.
 *      Static-Pfad steht vor den {id}-Wildcards -> kein Capture-Konflikt.
 * v19.1 30.06.2026: + Mailjet-Kampagnen (Stufe 2): GET /mailjet-campaigns/lists
 *      + GET /mailjet-campaigns/contacts. Liest Mailjet-Listen/Kontakte fuer
 *      den SuperAdmin-Kampagnen-Bereich. Static-Routen, kein Wildcard-Konflikt.
 * v19.0 14.06.2026: + GET /tutorial-videos/communities (Community-Liste fuers
 *      welcome_member Tenant-Dropdown). Static-Route VOR der {page_key}- und
 *      {id}-Wildcards registriert.
 * v18.9 12.06.2026: + DELETE /wp-plugins/licenses/{id} (Lizenz komplett
 *      loeschen, WpPluginLicenseAdminController::destroy). Static-Domain-
 *      Route bleibt davor.
 * v18.8 08.06.2026: + POST /billing/transactions/bulk-delete (mehrere
 *      Finance-Eintraege auf einmal loeschen, SuperAdminBillingBulkController).
 * v18.7 30.05.2026: + GET /member-logins/{userId} (Detail-Nachweis: alle Logins
 *      eines Users + DS24-Order-Daten, MemberLoginLogController::detail).
 * v18.6 30.05.2026: + GET /member-logins (Login-Nachweis Mitgliederbereich,
 *      MemberLoginLogController). Quelle: member_login_log.
 * v18.5 30.05.2026: + GET /wp-plugins/promotable-webapps (eigene Communities
 *      zur Promote-Auswahl). Promote-Felder werden via bestehendem PATCH
 *      /wp-plugins/{id} gespeichert (WpPluginController v1.6).
 * v18.4 27.05.2026: + GET /sale-stats (Pageview-Zahlen der /sale-Seite fuers Dashboard-Widget)
 * v18.3 21.05.2026: + POST /wp-plugins/{id}/upload-zip + GET /wp-plugins/{id}/download-zip
 * v18.2 20.05.2026: + POST /wp-plugins/{id}/release (Plugin-Update mit Push + Feed-Post)
 * v18.1: + GET /wp-plugins/spaces-available
 * v18.0: + WP-Plugin Trial-Endpoint
 * v17.9: + WP-Plugin Phase 3
 * v17.8: + POST /wp-plugins/{id}/generate-cover
 * v17.7: + WP-Plugin-Manager Routes
 * v17.6: + POST /tenants/{id}/grant-slots
 * v17.5: + Upsell-Verwaltung
 * v17.4: + GET /mail-stats
 * v17.3: + POST /tenants/{id}/additional
 * v17.2: + Billing-Ext Routes
 * v17.1: Affiliate-Pool-Routes ENTFERNT
 * v17.0: + Affiliate-Pool CRUD (verworfen).
 * v16.5: + POST /features/test-mail.
 */

use Glulando\Controllers\SuperAdminController;
use Glulando\Controllers\SuperAdminContractPdfController;
use Glulando\Controllers\SuperAdminCreditCostController;
use Glulando\Controllers\SuperAdminMailjetController;
use Glulando\Controllers\SuperAdminMailjetCampaignController;
use Glulando\Controllers\SuperAdminMailStatsController;
use Glulando\Controllers\SuperAdminBillingExtController;
use Glulando\Controllers\SuperAdminBillingBulkController;
use Glulando\Controllers\SuperAdminProductMappingController;
use Glulando\Controllers\SuperAdminUpsellController;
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
use Glulando\Controllers\MemberLoginLogController;
use Glulando\Controllers\WpPluginController;
use Glulando\Controllers\WpPluginLicenseAdminController;
use Glulando\Controllers\WpPluginTrialController;
use Glulando\Controllers\WpPluginReleaseController;
use Glulando\Controllers\WpPluginZipController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    $router->group('/api/v1/superadmin', function ($r) {
        $r->get('/dashboard', [SuperAdminController::class, 'dashboard']);
        $r->get('/search', [SuperAdminController::class, 'globalSearch']);

        // Pageview-Zahlen der /sale-Marketing-Seite (Quelle: marketing_page_views)
        $r->get('/sale-stats', function () {
            $db = \Glulando\Core\Database::getInstance();
            $tot = $db->queryOne("SELECT COALESCE(SUM(views),0) AS v FROM marketing_page_views WHERE page='sale'");
            $tod = $db->queryOne("SELECT COALESCE(views,0) AS v FROM marketing_page_views WHERE page='sale' AND day=CURDATE()");
            $w   = $db->queryOne("SELECT COALESCE(SUM(views),0) AS v FROM marketing_page_views WHERE page='sale' AND day >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)");
            $rows = $db->query("SELECT day, views FROM marketing_page_views WHERE page='sale' AND day >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) ORDER BY day ASC");
            $last7 = [];
            foreach (($rows ?: []) as $row) {
                $last7[] = ['day' => (string)$row->day, 'views' => (int)$row->views];
            }
            \Glulando\Core\Response::success([
                'total'  => $tot ? (int)$tot->v : 0,
                'today'  => $tod ? (int)$tod->v : 0,
                'week'   => $w ? (int)$w->v : 0,
                'last7'  => $last7,
            ]);
        });

        // v18.6/18.7: Login-Nachweis Mitgliederbereich (glulando.de/mitglied)
        // Static-Liste VOR der {userId}-Detail-Route registrieren.
        $r->get('/member-logins', [MemberLoginLogController::class, 'index']);
        $r->get('/member-logins/{userId}', [MemberLoginLogController::class, 'detail']);

        $r->get('/tenants', [SuperAdminController::class, 'tenants']);
        $r->post('/tenants', [SuperAdminController::class, 'createTenant']);
        $r->post('/tenants/recalculate-tiers', [SuperAdminController::class, 'recalculateTiers']);
        $r->patch('/tenants/{id}', [SuperAdminController::class, 'updateTenantStatus']);
        $r->delete('/tenants/{id}', [SuperAdminController::class, 'deleteTenant']);
        $r->get('/tenants/{id}/detail', [SuperAdminController::class, 'tenantDetail']);
        $r->post('/tenants/{id}/suspend', [SuperAdminController::class, 'suspendTenant']);
        $r->post('/tenants/{id}/reactivate', [SuperAdminController::class, 'reactivateTenant']);
        $r->post('/tenants/{id}/impersonate', [SuperAdminController::class, 'impersonate']);
        $r->post('/tenants/{id}/additional', [SuperAdminController::class, 'addAdditional']);

        $r->get('/tenants/{id}/panel', [SuperAdminTenantPanelController::class, 'panel']);
        $r->post('/tenants/{id}/send-message', [SuperAdminTenantPanelController::class, 'sendMessage']);
        $r->post('/tenants/{id}/send-push', [SuperAdminTenantPanelController::class, 'sendPush']);
        $r->post('/tenants/{id}/data-export', [SuperAdminTenantPanelController::class, 'dataExport']);
        $r->post('/tenants/{id}/grant-slots', [SuperAdminTenantPanelController::class, 'grantSlots']);

        $r->get('/partner-referrals', [PartnerReferralMapController::class, 'map']);

        $r->get('/partners/stats', [SuperAdminPartnerController::class, 'stats']);
        $r->get('/partners/export.csv', [SuperAdminPartnerController::class, 'exportCsv']);
        $r->get('/partners', [SuperAdminPartnerController::class, 'index']);
        $r->get('/partners/{id}', [SuperAdminPartnerController::class, 'show']);
        $r->get('/partners/{id}/clicks', [SuperAdminPartnerController::class, 'clicks']);
        $r->patch('/partners/{id}', [SuperAdminPartnerController::class, 'update']);
        $r->delete('/partners/{id}', [SuperAdminPartnerController::class, 'destroy']);

        $r->get('/webapps', [SuperAdminController::class, 'webapps']);
        $r->get('/webapps/{id}/features', [SuperAdminController::class, 'webappFeatures']);
        $r->patch('/webapps/{id}/features', [SuperAdminController::class, 'toggleFeature']);

        $r->post('/features/test-mail', [PlatformFeatureController::class, 'testMail']);
        $r->get('/features/catalog', [PlatformFeatureController::class, 'catalog']);
        $r->patch('/features/catalog', [PlatformFeatureController::class, 'updateCatalog']);
        $r->get('/features/matrix', [PlatformFeatureController::class, 'matrix']);
        $r->patch('/features/toggle', [PlatformFeatureController::class, 'toggle']);
        $r->get('/features/launches', [FeatureLaunchController::class, 'index']);
        $r->post('/features/launch', [FeatureLaunchController::class, 'launch']);
        $r->post('/features/webapp/{id}/backfill', [FeatureLaunchController::class, 'backfill']);
        $r->get('/features/launch/{cohort}', [FeatureLaunchController::class, 'preview']);

        $r->get('/contracts', [SuperAdminController::class, 'contracts']);
        $r->post('/contracts/remind', [SuperAdminController::class, 'remindContracts']);
        $r->get('/contracts/{id}/pdf', [SuperAdminContractPdfController::class, 'export']);
        $r->get('/credits', [SuperAdminController::class, 'creditsOverview']);
        $r->post('/credits/adjust', [SuperAdminController::class, 'adjustCredits']);

        $r->get('/credit-costs', [SuperAdminCreditCostController::class, 'index']);
        $r->patch('/credit-costs', [SuperAdminCreditCostController::class, 'bulkUpdate']);
        $r->post('/credit-costs', [SuperAdminCreditCostController::class, 'create']);

        $r->get('/provider-routing', [ProviderRoutingController::class, 'index']);
        $r->patch('/provider-routing', [ProviderRoutingController::class, 'update']);
        $r->post('/provider-routing', [ProviderRoutingController::class, 'create']);
        $r->delete('/provider-routing/{id}', [ProviderRoutingController::class, 'delete']);

        $r->get('/api-intelligence/overview', [SuperadminApiIntelligenceController::class, 'overview']);
        $r->get('/api-intelligence/providers', [SuperadminApiIntelligenceController::class, 'providers']);
        $r->get('/api-intelligence/tenants', [SuperadminApiIntelligenceController::class, 'tenants']);
        $r->get('/api-intelligence/trends', [SuperadminApiIntelligenceController::class, 'trends']);

        $r->get('/settings', [SuperAdminController::class, 'settings']);
        $r->patch('/settings', [SuperAdminController::class, 'updateSettings']);
        $r->post('/maintenance', [SuperAdminController::class, 'toggleMaintenance']);
        $r->get('/audit-log', [SuperAdminController::class, 'auditLog']);

        $r->get('/mailjet',       [SuperAdminMailjetController::class, 'get']);
        $r->patch('/mailjet',     [SuperAdminMailjetController::class, 'update']);
        $r->post('/mailjet/test', [SuperAdminMailjetController::class, 'test']);

        $r->get('/mail-stats', [SuperAdminMailStatsController::class, 'stats']);

        // v19.1: Mailjet-Kampagnen (Stufe 2) - Listen + Kontakte lesen.
        // Static-Routen, kein Wildcard-Konflikt.
        $r->get('/mailjet-campaigns/lists',    [SuperAdminMailjetCampaignController::class, 'lists']);
        $r->get('/mailjet-campaigns/contacts', [SuperAdminMailjetCampaignController::class, 'contacts']);

        $r->get('/domains', [CustomDomainController::class, 'superadminIndex']);
        $r->post('/domains/{id}/retry-ssl', [CustomDomainController::class, 'retrySsl']);

        $r->get('/billing/revenue', [BillingController::class, 'revenue']);
        $r->post('/billing/activate', [BillingController::class, 'manualActivate']);
        $r->get('/billing/plans', [BillingController::class, 'availablePlans']);
        // v18.8: Bulk-Delete VOR der {id}-Wildcard-Route registrieren.
        $r->post('/billing/transactions/bulk-delete', [SuperAdminBillingBulkController::class, 'bulkDelete']);
        $r->delete('/billing/transactions/{id}', [BillingController::class, 'deleteTransaction']);

        $r->get('/billing/product-mappings', [SuperAdminBillingExtController::class, 'productMappings']);
        $r->get('/billing/ipn-logs',         [SuperAdminBillingExtController::class, 'ipnLogs']);
        $r->get('/billing/refund-disputes',  [SuperAdminBillingExtController::class, 'refundDisputes']);

        // v19.2: Produkt-Mapping CRUD (inkl. access_weeks).
        // Static-Pfad zuerst, danach die {id}-Wildcards.
        $r->get('/billing/mappings',         [SuperAdminProductMappingController::class, 'index']);
        $r->post('/billing/mappings',        [SuperAdminProductMappingController::class, 'create']);
        $r->patch('/billing/mappings/{id}',  [SuperAdminProductMappingController::class, 'update']);
        $r->delete('/billing/mappings/{id}', [SuperAdminProductMappingController::class, 'destroy']);

        $r->get('/upsells',   [SuperAdminUpsellController::class, 'index']);
        $r->patch('/upsells', [SuperAdminUpsellController::class, 'update']);

        $r->get('/payouts', [PayoutController::class, 'index']);
        $r->get('/payouts/stats', [PayoutController::class, 'stats']);
        $r->post('/payouts/{id}/retry-lexoffice', [PayoutController::class, 'retryLexoffice']);

        $r->get('/affiliates', [AffiliateController::class, 'superadminIndex']);
        $r->post('/affiliates/create', [AffiliateController::class, 'superadminCreate']);
        $r->get('/affiliates/reward-settings', [AffiliateController::class, 'superadminRewardSettings']);
        $r->patch('/affiliates/reward-settings', [AffiliateController::class, 'superadminUpdateRewardSettings']);
        $r->get('/affiliates/fraud-stats', [AffiliateController::class, 'superadminFraudStats']);
        $r->post('/affiliates/assets', [AffiliateController::class, 'superadminCreateAsset']);
        $r->get('/affiliates/top', [AffiliateController::class, 'superadminTopAffiliates']);
        $r->patch('/affiliates/{id}', [AffiliateController::class, 'superadminUpdate']);

        $r->get('/compliance/deletions', [ComplianceController::class, 'superadminDeletions']);
        $r->patch('/compliance/deletions/{id}', [ComplianceController::class, 'superadminProcessDeletion']);
        $r->post('/compliance/data-export/{uid}', [ComplianceController::class, 'superadminDataExport']);
        $r->get('/compliance/consent-stats', [ComplianceController::class, 'superadminConsentStats']);
        $r->get('/launch/checklist', [ComplianceController::class, 'launchChecklist']);
        $r->get('/launch/readiness', [ComplianceController::class, 'launchReadiness']);

        $r->get('/support/tickets', [SupportController::class, 'saTickets']);
        $r->post('/support/tickets', [SupportController::class, 'saCreateTicket']);
        $r->get('/support/tickets/{id}', [SupportController::class, 'saShowTicket']);
        $r->patch('/support/tickets/{id}', [SupportController::class, 'saUpdateTicket']);
        $r->post('/support/tickets/{id}/messages', [SupportController::class, 'saSendMessage']);
        $r->get('/support/stats', [SupportController::class, 'saStats']);

        // v19.0: Community-Liste fuers welcome_member Tenant-Dropdown.
        // Static-Route VOR /tutorial-videos/{page_key} (DELETE-Wildcard).
        $r->get('/tutorial-videos/communities', [TutorialVideoController::class, 'communities']);
        $r->get('/tutorial-videos', [TutorialVideoController::class, 'index']);
        $r->post('/tutorial-videos/upload', [TutorialVideoController::class, 'uploadToBunny']);
        $r->post('/tutorial-videos', [TutorialVideoController::class, 'upsert']);
        $r->delete('/tutorial-videos/{page_key}', [TutorialVideoController::class, 'delete']);
        $r->patch('/tutorial-videos/{id}/toggle', [TutorialVideoController::class, 'toggle']);

        // ── WP-Plugin-Manager ───────────────────────────────────────
        // KRITISCH: ALLE Static-Pfade VOR /wp-plugins/{id} sonst Wildcard frisst sie.

        // Phase 3: Lizenz-Uebersicht + Analytics + Verify-Checks
        $r->get('/wp-plugins/licenses',                  [WpPluginLicenseAdminController::class, 'index']);
        $r->get('/wp-plugins/analytics',                 [WpPluginLicenseAdminController::class, 'analytics']);
        $r->get('/wp-plugins/checks',                    [WpPluginLicenseAdminController::class, 'checks']);

        // v18.0: Trial-Lizenz manuell vergeben
        $r->post('/wp-plugins/licenses/trial',           [WpPluginTrialController::class, 'adminCreate']);

        $r->get('/wp-plugins/licenses/{id}',             [WpPluginLicenseAdminController::class, 'show']);
        $r->patch('/wp-plugins/licenses/{id}',           [WpPluginLicenseAdminController::class, 'update']);
        // v18.9: Spezifischere /domain-Route VOR der allgemeinen {id}-Delete-Route.
        $r->delete('/wp-plugins/licenses/{id}/domain',   [WpPluginLicenseAdminController::class, 'removeDomain']);
        $r->delete('/wp-plugins/licenses/{id}',          [WpPluginLicenseAdminController::class, 'destroy']);

        // Phase 1: Plugin-Katalog
        $r->get('/wp-plugins',                           [WpPluginController::class, 'index']);
        $r->post('/wp-plugins',                          [WpPluginController::class, 'create']);
        $r->get('/wp-plugins/courses-available',         [WpPluginController::class, 'availableCourses']);

        // v18.1: Support-Spaces fuer Plugin-Verknuepfung
        $r->get('/wp-plugins/spaces-available',          [WpPluginController::class, 'availableSpaces']);

        // v18.5: Eigene Communities zur Promote-Auswahl
        $r->get('/wp-plugins/promotable-webapps',        [WpPluginController::class, 'promotableWebapps']);

        $r->get('/wp-plugins/{id}',                      [WpPluginController::class, 'show']);
        $r->patch('/wp-plugins/{id}',                    [WpPluginController::class, 'update']);
        $r->delete('/wp-plugins/{id}',                   [WpPluginController::class, 'destroy']);
        $r->post('/wp-plugins/{id}/generate-cover',      [WpPluginController::class, 'generateCover']);

        // v18.2: Plugin-Release mit Push + Feed-Post
        $r->post('/wp-plugins/{id}/release',             [WpPluginReleaseController::class, 'release']);

        // v18.3: Plugin-.zip-Datei Upload + SuperAdmin-Test-Download
        $r->post('/wp-plugins/{id}/upload-zip',          [WpPluginZipController::class, 'upload']);
        $r->get('/wp-plugins/{id}/download-zip',         [WpPluginZipController::class, 'adminDownload']);

    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
