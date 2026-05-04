<?php
/**
 * glulando — Public Routes v6.16
 * v6.16: /api/v1/legal — Branding-Override-Logik
 *        Wenn webapps.footer_links (JSON) gesetzt ist → diese Links komplett
 *        zurueckgeben (Admin-manuelle Wahl, z.B. externe Wix/Notion-URLs).
 *        Sonst → wie bisher legal_pages aus DB.
 *        Format: [{type, title, url}]. Frontend nutzt p.url wenn vorhanden,
 *        sonst Fallback /legal/{p.type} (Backward-Compat).
 * v6.15: + GET /api/v1/legal — Liste verfuegbarer (published) Legal-Pages
 * v6.14: Lite-Setup-Routes entfernt — admin-signup.php (app.glulando.de/signup)
 *        ist jetzt Single-Source-of-Truth für Admin-Registrierung.
 * v6.13: + Lite-Setup-Routes (GET /setup, POST /api/v1/setup/start, GET /api/v1/setup/status)
 * v6.12: + GET /api/cron/tick — Self-running Cron HTTP Trigger (token-based)
 * v6.11: Partner-Preregistration speichert user_agent + consent_at (DSGVO-Doku)
 * v6.10: promoLink wird jetzt IMMER aus digistore_id generiert
 * v6.9: Partner-Preregistration generiert jetzt Community-Link
 * v6.8: Affiliate Preregistration idempotent — Mailjet-Sync auch bei erneuter Registrierung
 * v6.7: + Mailjet Kontaktliste 10583489 (Affiliate Partner)
 * v6.6: + Mailjet Bestaetigung nach Affiliate Preregistration
 * v6.5: + POST /api/v1/affiliate/preregister
 * v6.4: + Platform Digistore24 Webhook fuer Feature-Kaeufe (Phase 6)
 * v6.3: + Email-Verify Endpoints (Double Opt-in) fuer Member-Registrierung
 * v6.2: + GET /tool/{id} (oeffentliche Tool-Anzeige fuer Embed/iFrame)
 * v6.1: + GET /api/v1/vsl-public/slug/{slug} (VSL via Share-Link)
 * v6.0: + Agent Document Download (token-based, no auth required)
 */

use Glulando\Controllers\AuthController;
use Glulando\Controllers\EmailVerifyController;
use Glulando\Controllers\GuestController;
use Glulando\Controllers\BillingController;
use Glulando\Controllers\MemberDigistoreController;
use Glulando\Controllers\PlatformDigistoreController;
use Glulando\Controllers\AffiliateController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\ComplianceController;
use Glulando\Controllers\LandingPageController;
use Glulando\Controllers\BookingController;
use Glulando\Controllers\BookingCheckoutController;
use Glulando\Controllers\BookingPaymentController;
use Glulando\Controllers\WebinarLandingController;
use Glulando\Controllers\WebinarFunnelController;
use Glulando\Controllers\WebinarChatController;
use Glulando\Controllers\TelephonyController;
use Glulando\Controllers\FunnelStepStatsController;
use Glulando\Controllers\FunnelSplitTestController;
use Glulando\Controllers\FunnelAutomationController;
use Glulando\Controllers\FunnelCheckoutController;
use Glulando\Controllers\VslController;
use Glulando\Controllers\CoachProfileController;
use Glulando\Controllers\JoinController;
use Glulando\Controllers\AgentDocumentController;
use Glulando\Controllers\ToolGeneratorController;

return function ($router) {

    $router->get('/join', [JoinController::class, 'show']);

    $router->get('/tool/{id}', [ToolGeneratorController::class, 'renderPublic']);

    $router->get('/api/agent-documents/comment/{commentId}', [AgentDocumentController::class, 'byComment']);
    $router->get('/api/agent-documents/{token}', [AgentDocumentController::class, 'download']);

    $router->post('/api/v1/auth/register', [AuthController::class, 'register']);
    $router->post('/api/v1/auth/login', [AuthController::class, 'login']);
    $router->post('/api/v1/auth/logout', [AuthController::class, 'logout']);
    $router->post('/api/v1/auth/refresh', [AuthController::class, 'refresh']);
    $router->post('/api/v1/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    $router->post('/api/v1/auth/reset-password', [AuthController::class, 'resetPassword']);
    $router->post('/api/v1/auth/signup-admin', [AuthController::class, 'signupAdmin']);
    $router->get('/api/v1/auth/check-subdomain', [AuthController::class, 'checkSubdomain']);

    $router->post('/api/v1/auth/verify-email', [EmailVerifyController::class, 'verify']);
    $router->post('/api/v1/auth/resend-verification', [EmailVerifyController::class, 'resend']);
    $router->get('/api/v1/auth/verify-status', [EmailVerifyController::class, 'status']);

    $router->get('/api/v1/webapp/login-branding', function () {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { \Glulando\Core\Response::success(['name' => 'glulando', 'has_branding' => false]); return; }
        $db = \Glulando\Core\Database::getInstance();
        $b = $db->queryOne("SELECT name, logo_url, login_bg_url, primary_color, favicon_url FROM webapps WHERE id = ?", [$wid]);
        if (!$b) { \Glulando\Core\Response::success(['name' => 'glulando', 'has_branding' => false]); return; }
        \Glulando\Core\Response::success(['has_branding'=>true,'name'=>$b->name?:'Community','logo_url'=>$b->logo_url,'login_bg_url'=>$b->login_bg_url,'primary_color'=>$b->primary_color?:'#1E40AF','favicon_url'=>$b->favicon_url]);
    });

    $router->post('/api/v1/auth/guest', [GuestController::class, 'enter']);

    $router->get('/api/v1/vsl-public/slug/{slug}', [VslController::class, 'showBySlug']);
    $router->get('/api/v1/vsl-public/{id}', [VslController::class, 'showPublic']);
    $router->get('/api/v1/coach-profile', [CoachProfileController::class, 'showPublic']);

    $router->post('/api/v1/funnel-step-track', [FunnelStepStatsController::class, 'trackPublic']);
    $router->post('/api/v1/funnel-split-hit', [FunnelSplitTestController::class, 'recordHit']);
    $router->post('/api/v1/funnel-split-convert', [FunnelSplitTestController::class, 'recordConversion']);
    $router->post('/api/v1/funnel/{funnelId}/step/{stepId}/checkout', [FunnelCheckoutController::class, 'createCheckout']);
    $router->post('/api/v1/cron/funnel-automation', [FunnelAutomationController::class, 'cronProcess']);
    $router->post('/api/v1/cron/funnel-emails', [FunnelAutomationController::class, 'cronEmails']);
    $router->post('/api/v1/webhooks/funnel-optin', [FunnelAutomationController::class, 'webhookOptin']);

    $router->post('/api/v1/webhooks/stripe', [BillingController::class, 'stripeWebhook']);
    $router->post('/api/webhooks/stripe', [BillingController::class, 'stripeWebhook']);
    $router->post('/api/v1/webhooks/digistore24', [BillingController::class, 'digistore24Webhook']);
    $router->post('/api/webhooks/digistore24', [BillingController::class, 'digistore24Webhook']);
    $router->post('/api/v1/webhooks/digistore24/member', [MemberDigistoreController::class, 'memberWebhook']);
    $router->post('/webhooks/digistore24', [MemberDigistoreController::class, 'memberWebhook']);

    $router->post('/api/webhooks/digistore24/features', [PlatformDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/features', [PlatformDigistoreController::class, 'webhook']);

    $router->post('/api/v1/webhooks/retell', [TelephonyController::class, 'webhook']);
    $router->post('/api/v1/webhooks/vapi', [TelephonyController::class, 'webhook']);
    $router->post('/api/v1/webhooks/bland', [TelephonyController::class, 'webhook']);

    $router->get('/ref/{code}', [AffiliateController::class, 'trackClick']);
    $router->get('/api/v1/internal/domain-lookup', [CustomDomainController::class, 'lookup']);

    // v6.16: Footer-Links mit Branding-Override.
    // 1. Wenn webapps.footer_links JSON gesetzt → komplett uebernehmen (externe URLs).
    // 2. Sonst legal_pages aus DB (Wizard /admin/legal).
    // STATISCHE Route MUSS vor /api/v1/legal/{type} (Wildcard) stehen.
    $router->get('/api/v1/legal', function () {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $db = \Glulando\Core\Database::getInstance();
        $out = [];

        // 1) Branding-Override pruefen
        if ($webappId) {
            $w = $db->queryOne("SELECT footer_links FROM webapps WHERE id = ?", [$webappId]);
            if ($w && !empty($w->footer_links)) {
                $custom = json_decode($w->footer_links, true);
                if (is_array($custom)) {
                    foreach ($custom as $link) {
                        if (!empty($link['label']) && !empty($link['url'])) {
                            $out[] = [
                                'type'  => 'custom',
                                'title' => (string)$link['label'],
                                'url'   => (string)$link['url'],
                            ];
                        }
                    }
                }
                if (!empty($out)) { \Glulando\Core\Response::success(['pages' => $out]); return; }
            }
        }

        // 2) Fallback: legal_pages aus DB
        $rows = [];
        if ($webappId) {
            $rows = $db->query(
                "SELECT page_type, title FROM legal_pages WHERE webapp_id = ? AND published = 1 ORDER BY FIELD(page_type,'impressum','datenschutz','agb','widerrufsbelehrung','avv')",
                [$webappId]
            );
        }
        if (empty($rows) && (int)$webappId === 1) {
            $rows = $db->query(
                "SELECT page_type, title FROM legal_pages WHERE webapp_id IS NULL AND published = 1 ORDER BY FIELD(page_type,'impressum','datenschutz','agb','widerrufsbelehrung','avv')"
            );
        }
        foreach ($rows as $r) {
            $out[] = [
                'type'  => $r->page_type,
                'title' => $r->title,
                'url'   => '/legal/' . $r->page_type,
            ];
        }
        \Glulando\Core\Response::success(['pages' => $out]);
    });

    $router->get('/api/v1/legal/{type}', [ComplianceController::class, 'legalPage']);
    $router->post('/api/v1/cookie-consent', [ComplianceController::class, 'cookieConsent']);
    $router->get('/api/v1/email/confirm/{token}', [ComplianceController::class, 'confirmOptIn']);
    $router->get('/api/v1/launch/health', [ComplianceController::class, 'healthCheck']);

    $router->get('/api/v1/p/{slug}', [LandingPageController::class, 'showPublic']);
    $router->post('/api/v1/p/{slug}/optin', [LandingPageController::class, 'optinSubmit']);

    $router->get('/w/{slug}/live', [WebinarFunnelController::class, 'live']);
    $router->get('/w/{slug}/replay', [WebinarFunnelController::class, 'replay']);
    $router->get('/w/{slug}/danke', [WebinarFunnelController::class, 'danke']);
    $router->get('/w/{slug}', [WebinarLandingController::class, 'page']);
    $router->post('/api/v1/webinar-reg/{id}/submit', [WebinarLandingController::class, 'submit']);
    $router->get('/api/v1/webinar-reg/confirm/{token}', [WebinarLandingController::class, 'confirm']);
    $router->post('/api/v1/webinar-chat/{id}', [WebinarChatController::class, 'chat']);

    $router->get('/api/v1/booking/{slug}/available', [BookingController::class, 'bookingAvailable']);
    $router->post('/api/v1/booking/{slug}/book', [BookingController::class, 'bookingBook']);
    $router->post('/api/v1/booking/{slug}/checkout', [BookingCheckoutController::class, 'createCheckout']);
    $router->get('/api/v1/booking/verify-payment', [BookingPaymentController::class, 'verifyPayment']);
    $router->post('/api/v1/booking/{id}/cancel', [BookingController::class, 'bookingCancel']);

    // v6.5-6.11: Affiliate Partner Preregistration + Mailjet + Community-Link + DSGVO-Doku
    $router->post('/api/v1/affiliate/preregister', function() {
        $body  = json_decode(file_get_contents('php://input'), true) ?? [];
        $name  = trim($body['name'] ?? '');
        $email = trim(strtolower($body['email'] ?? ''));
        $dsid  = trim(strtolower(preg_replace('/\s+/', '', $body['digistore_id'] ?? '')));

        if (!$name || !$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            \Glulando\Core\Response::error('Name und g\u{00fc}ltige E-Mail sind Pflicht.', 422); return;
        }
        if (strlen($dsid) < 3 || !preg_match('/^[a-z0-9_\-]+$/', $dsid)) {
            \Glulando\Core\Response::error('Ung\u{00fc}ltige Digistore24-ID.', 422); return;
        }

        $db = \Glulando\Core\Database::getInstance();
        $promoLink = 'https://glulando.de/r/' . $dsid;

        $existing = $db->queryOne("SELECT id, promo_link FROM affiliate_preregistrations WHERE digistore_id = ?", [$dsid]);
        $isNew = !$existing;

        if ($isNew) {
            $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? null;
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
            $db->execute(
                "INSERT INTO affiliate_preregistrations (name, email, digistore_id, promo_link, ip_address, user_agent, consent_at) VALUES (?,?,?,?,?,?, NOW())",
                [$name, $email, $dsid, $promoLink, $ip, $ua]
            );
        } elseif ($existing->promo_link !== $promoLink) {
            $db->execute("UPDATE affiliate_preregistrations SET promo_link = ? WHERE id = ?", [$promoLink, $existing->id]);
        }

        try {
            $contact = new \Glulando\Services\MailjetContactService();
            $ok = $contact->addToList($email, $name, '', 10583489, 'addnoforce');
            error_log('[Affiliate] Mailjet addToList: ' . ($ok ? 'OK' : 'FAIL') . ' email=' . $email . ' list=10583489');
        } catch (\Throwable $e) {
            error_log('[Affiliate] Kontaktliste Exception: ' . $e->getMessage());
        }

        if ($isNew) {
            try {
                $mail = new \Glulando\Services\MailService();
                $mail->sendAffiliateConfirmation($email, $name, $dsid, $promoLink);
                error_log('[Affiliate] Confirmation-Mail gesendet an ' . $email);
            } catch (\Throwable $e) {
                error_log('[Affiliate] Mail Exception: ' . $e->getMessage());
            }
        }

        \Glulando\Core\Response::success(['promo_link' => $promoLink, 'already_registered' => !$isNew]);
    });

    // v6.12: Self-running Cron HTTP Trigger
    $router->get('/api/cron/tick', function() {
        $token = $_GET['token'] ?? '';
        $result = \Glulando\Services\LazyCronService::httpTrigger($token);
        if (!($result['success'] ?? false)) {
            \Glulando\Core\Response::error('Invalid token', 401); return;
        }
        \Glulando\Core\Response::success($result);
    });

    $router->get('/api/health', function () { \Glulando\Core\Response::success(['status'=>'ok','version'=>'4.2.0','time'=>date('c')]); });
    $router->get('/api/v1/health', function () { \Glulando\Core\Response::success(['status'=>'ok','version'=>'4.2.0','time'=>date('c')]); });
    $router->get('/api/v1/platform/info', function () {
        $db=\Glulando\Core\Database::getInstance();
        $s=$db->query("SELECT `key`,`value` FROM platform_settings WHERE `key` IN ('platform_version','maintenance_mode','signup_credits')");
        $i=[];foreach($s as $r){$i[$r->key]=$r->value;}
        \Glulando\Core\Response::success(['platform'=>'glulando','version'=>$i['platform_version']??'4.2.0','maintenance'=>($i['maintenance_mode']??'false')==='true','signup_credits'=>(int)($i['signup_credits']??10)]);
    });
};
