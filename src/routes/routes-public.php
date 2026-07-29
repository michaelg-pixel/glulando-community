<?php
/**
 * glulando — Public Routes v6.24
 * v6.24 29.07.2026: /api/v1/webapp/login-branding liefert jetzt zusaetzlich
 *        `description` aus der webapps-Tabelle. Grund: Der Untertitel auf
 *        /login, /forgot-password und /reset-password war im Frontend
 *        (auth-pages-redesign-patch.js) hart codiert ("Deine Community fuer
 *        Lernen, Austausch und Wachstum.") und passte damit nicht zur Nische
 *        des Tenants. Jetzt pflegbar ueber Admin -> Branding/Community-Text.
 *        Alle bestehenden Felder bleiben unveraendert.
 * v6.23 23.07.2026: Member-DS24-Webhook laeuft jetzt ueber
 *        MemberDigistoreFridgeBridge statt direkt ueber
 *        MemberDigistoreController. Grund: Kuehlschrank-Check-Kaeufe
 *        (Produkt 688674 / custom "fridge-...") kamen ueber
 *        /api/v1/webhooks/digistore24/member herein — der Member-Controller
 *        kennt "fridge-" nicht, lief bis "Unbekanntes Produkt" durch und
 *        schrieb nichts nach fridge_scan_purchases (DS24-Mail kam an,
 *        Zugang blieb zu; belegt am Live-Test 23.07.2026 mit 100%-Gutschein).
 *        Die Bridge faengt NUR Fridge-Kaeufe ab und reicht alles andere
 *        unveraendert an MemberDigistoreController weiter — Kurse, Bundles,
 *        Credits, Community-Access, Refunds, Dedup, Signatur-Pruefung und
 *        Mailjet-Sync bleiben voellig unangetastet.
 * v6.22 02.07.2026: + GET /api/v1/legal/cookie-banner (public) — liefert die
 *        aktive Cookie-Banner-Config des Tenants fuers Community-Frontend
 *        (CookieBannerController::publicConfig). Kein Auth (Banner erscheint
 *        vor Login). Bei mode='off' nur {mode:'off'}.
 * v6.21 16.05.2026: + GET /api/v1/privacy/delete-cancel/{token} —
 *        Token-basierter Cancel-Link aus DSGVO-Bestaetigungsmail.
 *        Public (kein Auth), weil User aus Email klickt.
 *        Liefert HTML-Bestaetigungsseite via ComplianceController::cancelDeletionByToken().
 * v6.20 15.05.2026: /api/v1/platform/info liefert jetzt zusaetzlich
 *        webapp_name, logo_url, primary_color, favicon_url aus der
 *        webapps-Tabelle (basierend auf $GLOBALS['webapp_id'] vom
 *        TenantMiddleware). Fix fuer /register auf Tenant-Subdomains:
 *        member-register-consent.js v1.6 erwartete diese Felder, der
 *        Endpoint hat sie aber nie geliefert — Folge: Header zeigte
 *        immer 'glulando' statt Community-Name + Logo. AGB/Datenschutz
 *        und alle anderen Felder bleiben kompatibel.
 * v6.19 15.05.2026: /api/v1/legal Plattform-Fallback (webapp_id IS NULL) gilt
 *        jetzt fuer ALLE Communities (nicht nur webapp_id=1). Neue Tenants ohne
 *        eigene legal_pages zeigen damit im Footer (Login/Register/Public-Pages)
 *        die globalen Pflichttexte. Admin kann sie nachtraeglich ueber den
 *        Legal-Wizard ueberschreiben. AVV bleibt ausgeschlossen.
 * v6.18 05.05.2026: VARIANTE A — webapps.footer_links Override entfernt.
 *        /api/v1/legal liefert ausschliesslich aus legal_pages (Wizard /admin/legal).
 *        Fuer webapp_id=1 (Plattform-Community) werden globale Plattform-Pages
 *        (webapp_id IS NULL) als Fallback fuer fehlende Page-Types ergaenzt.
 *        AVV wird NICHT im Footer angezeigt (interner Vertrag) — nur impressum,
 *        datenschutz, agb, widerrufsbelehrung.
 * v6.17 05.05.2026: login-branding endpoint erweitert um paid_community + buy_url.
 * v6.16: /api/v1/legal — Branding-Override-Logik (raus in v6.18)
 * v6.15: + GET /api/v1/legal — Liste verfuegbarer (published) Legal-Pages
 * v6.14: Lite-Setup-Routes entfernt — admin-signup.php ist Single-Source-of-Truth
 * v6.13: + Lite-Setup-Routes
 * v6.12: + GET /api/cron/tick
 * v6.11: Partner-Preregistration speichert user_agent + consent_at
 * v6.10: promoLink wird IMMER aus digistore_id generiert
 * v6.9: Partner-Preregistration generiert Community-Link
 * v6.8: Affiliate Preregistration idempotent
 * v6.7: + Mailjet Kontaktliste 10583489
 * v6.6: + Mailjet Bestaetigung nach Affiliate Preregistration
 * v6.5: + POST /api/v1/affiliate/preregister
 * v6.4: + Platform Digistore24 Webhook
 * v6.3: + Email-Verify Endpoints
 * v6.2: + GET /tool/{id}
 * v6.1: + GET /api/v1/vsl-public/slug/{slug}
 * v6.0: + Agent Document Download
 */

use Glulando\Controllers\AuthController;
use Glulando\Controllers\EmailVerifyController;
use Glulando\Controllers\GuestController;
use Glulando\Controllers\BillingController;
use Glulando\Controllers\MemberDigistoreFridgeBridge;
use Glulando\Controllers\PlatformDigistoreController;
use Glulando\Controllers\AffiliateController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\ComplianceController;
use Glulando\Controllers\CookieBannerController;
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

    // v6.17: + paid_community + buy_url fuer Pay-First-Flow Frontend-Redirect
    // v6.24: + description (Untertitel auf Auth-Seiten, pflegbar im Admin)
    $router->get('/api/v1/webapp/login-branding', function () {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { \Glulando\Core\Response::success(['name' => 'glulando', 'has_branding' => false]); return; }
        $db = \Glulando\Core\Database::getInstance();
        $b = $db->queryOne("SELECT name, description, logo_url, login_bg_url, primary_color, favicon_url FROM webapps WHERE id = ?", [$wid]);
        if (!$b) { \Glulando\Core\Response::success(['name' => 'glulando', 'has_branding' => false]); return; }
        $a = $db->queryOne("SELECT member_paid_enabled, member_digistore_product_id, member_price_monthly FROM webapp_access_settings WHERE webapp_id = ?", [$wid]);
        $isPaid = $a && (int)$a->member_paid_enabled === 1 && !empty($a->member_digistore_product_id);
        \Glulando\Core\Response::success([
            'has_branding'   => true,
            'name'           => $b->name ?: 'Community',
            'description'    => $b->description ?: null,
            'logo_url'       => $b->logo_url,
            'login_bg_url'   => $b->login_bg_url,
            'primary_color'  => $b->primary_color ?: '#1E40AF',
            'favicon_url'    => $b->favicon_url,
            'paid_community' => $isPaid,
            'price_monthly'  => ($isPaid && $a->member_price_monthly) ? (float)$a->member_price_monthly : null,
            'buy_url'        => $isPaid ? ('https://www.digistore24.com/product/' . urlencode((string)$a->member_digistore_product_id)) : null,
        ]);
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
    // v6.23: Bridge faengt Fridge-Kaeufe ab, reicht alles andere unveraendert
    // an MemberDigistoreController weiter.
    $router->post('/api/v1/webhooks/digistore24/member', [MemberDigistoreFridgeBridge::class, 'memberWebhook']);
    $router->post('/webhooks/digistore24', [MemberDigistoreFridgeBridge::class, 'memberWebhook']);

    $router->post('/api/webhooks/digistore24/features', [PlatformDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/features', [PlatformDigistoreController::class, 'webhook']);

    $router->post('/api/v1/webhooks/retell', [TelephonyController::class, 'webhook']);
    $router->post('/api/v1/webhooks/vapi', [TelephonyController::class, 'webhook']);
    $router->post('/api/v1/webhooks/bland', [TelephonyController::class, 'webhook']);

    $router->get('/ref/{code}', [AffiliateController::class, 'trackClick']);
    $router->get('/api/v1/internal/domain-lookup', [CustomDomainController::class, 'lookup']);

    /**
     * v6.19 — Single Source of Truth: legal_pages (Wizard /admin/legal)
     */
    $router->get('/api/v1/legal', function () {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $out = [];
        if (!$webappId) { \Glulando\Core\Response::success(['pages' => $out]); return; }

        $db = \Glulando\Core\Database::getInstance();
        $rows = $db->query(
            "SELECT page_type, title FROM legal_pages WHERE webapp_id = ? AND published = 1",
            [$webappId]
        );
        $byType = [];
        foreach ($rows as $r) $byType[$r->page_type] = $r;

        $globals = $db->query(
            "SELECT page_type, title FROM legal_pages WHERE webapp_id IS NULL AND published = 1"
        );
        foreach ($globals as $g) {
            if (!isset($byType[$g->page_type])) $byType[$g->page_type] = $g;
        }

        foreach (['impressum','datenschutz','agb','widerrufsbelehrung'] as $t) {
            if (isset($byType[$t])) {
                $out[] = [
                    'type'  => $t,
                    'title' => $byType[$t]->title,
                    'url'   => '/legal/' . $t,
                ];
            }
        }
        \Glulando\Core\Response::success(['pages' => $out]);
    });

    $router->get('/api/v1/legal/cookie-banner', [CookieBannerController::class, 'publicConfig']);
    $router->get('/api/v1/legal/{type}', [ComplianceController::class, 'legalPage']);
    $router->post('/api/v1/cookie-consent', [ComplianceController::class, 'cookieConsent']);
    $router->get('/api/v1/email/confirm/{token}', [ComplianceController::class, 'confirmOptIn']);
    // v6.21: DSGVO Auto-Delete Cancel-Link (Token-basiert, kein Auth)
    $router->get('/api/v1/privacy/delete-cancel/{token}', [ComplianceController::class, 'cancelDeletionByToken']);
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

    // v6.20: + webapp_name, logo_url, primary_color, favicon_url
    $router->get('/api/v1/platform/info', function () {
        $db=\Glulando\Core\Database::getInstance();
        $s=$db->query("SELECT `key`,`value` FROM platform_settings WHERE `key` IN ('platform_version','maintenance_mode','signup_credits')");
        $i=[];foreach($s as $r){$i[$r->key]=$r->value;}

        $webappName = null; $logoUrl = null; $primaryColor = null; $faviconUrl = null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if ($wid) {
            $b = $db->queryOne("SELECT name, logo_url, primary_color, favicon_url FROM webapps WHERE id = ?", [$wid]);
            if ($b) {
                $webappName   = $b->name ?: null;
                $logoUrl      = $b->logo_url ?: null;
                $primaryColor = $b->primary_color ?: null;
                $faviconUrl   = $b->favicon_url ?: null;
            }
        }

        \Glulando\Core\Response::success([
            'platform'        => 'glulando',
            'version'         => $i['platform_version'] ?? '4.2.0',
            'maintenance'     => ($i['maintenance_mode'] ?? 'false') === 'true',
            'signup_credits'  => (int)($i['signup_credits'] ?? 10),
            'webapp_name'     => $webappName,
            'logo_url'        => $logoUrl,
            'primary_color'   => $primaryColor,
            'favicon_url'     => $faviconUrl,
        ]);
    });
};
