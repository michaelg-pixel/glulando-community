<?php
/**
 * glulando.de — Application Entry Point v3.17
 * v3.17 10.05.2026: + /ref/{code} host-agnostischer Affiliate-Klick-Redirect.
 *         Vorher fiel /ref/... in den SPA-Fallback (Router dispatched nur
 *         /api/-Pfade), SPA leitete unbekannte Pfade zur /login. Der
 *         Member-Werbe-Link aus dem "Mein Werbelink"-Widget war damit
 *         funktionslos auf community.glulando.de und allen Tenant-Subdomains.
 *         Jetzt: AffiliateController::trackClick() wird direkt aufgerufen —
 *         analog zum bestehenden /r/{dsid} Block, aber host-agnostisch.
 * v3.16 09.05.2026: + Public Dispatch fuer /danke/space/{slug} (DS24 Thank-You-URL).
 *         Vorher fiel der Pfad in den SPA-Fallback und wurde zur Login-Seite
 *         umgeleitet. Jetzt wird der Router auch fuer diesen Public-Pfad
 *         aufgerufen — analog zu /api/-Pfaden, aber ohne Auth-Erfordernis,
 *         da der DS24-Kaeufer nach dem Kauf nicht zwingend eingeloggt ist.
 * v3.15 05.05.2026: + /unsubscribe Standalone-Endpoint (vor /api/-Router).
 *         Wird sowohl per GET (User-Klick im Mail-Footer) als auch per POST
 *         (RFC 8058 One-Click via List-Unsubscribe-Header von Gmail/Yahoo)
 *         aufgerufen. UnsubscribeController::show() entscheidet anhand der
 *         HTTP-Methode. Der Router darf das nicht uebernehmen, weil
 *         dispatch() unten nur fuer /api/ aufgerufen wird.
 * v3.14: FIX Legal-Pages Tenant-Routing — $legalMap (statische Plattform-HTMLs)
 *         greift jetzt NUR noch auf Plattform-Hosts (glulando.de, www, app,
 *         community). Auf Tenant-Subdomains wie meinecommunity.glulando.de
 *         faellt /legal/impressum durch ins SPA → /api/v1/legal/{type} laedt
 *         Tenant-eigene Texte aus legal_pages (Wizard /admin/legal).
 * v3.13: Lite Cleanup — /signup ist nur auf app.glulando.de gültig.
 * v3.12: /founders Pre-Launch-Waitlist-Page entfernt.
 * v3.11.1: Alter JSON-Maintenance-Block entfernt.
 * v3.11.0: + HTML-Wartungsmodus für Marketing-Domain.
 * v3.10.0: + LazyCron Hook (register_shutdown_function)
 * v3.9.0: + /features/{slug} Detail-Pages
 * v3.8.0: + Marketing-Pages auf glulando.de
 * v3.7.0: + /legal/impressum, /legal/datenschutz, /legal/agb Standalone-Pages
 * v3.6.1: Magnodesign DS24-Empfehlungslink eingetragen.
 * v3.6: + /magnodesign Sub-Affiliate Gate-Route.
 * v3.5: + /r/{digistore_id} Partner-Referral-Redirect.
 * v3.4: + /partner Affiliate-Preregistration Standalone-Page.
 * v3.3: /signup und /admin/signup auf app.glulando.de Standalone-View.
 * v3.2: + Standalone /verify-email Seite.
 * v3.1: FIX Redirects.
 * v3.0: Host-Routing + 301-Redirects.
 */

// GLOBALER ERROR HANDLER
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    $msg = date('Y-m-d H:i:s') . " ERROR [{$errno}]: {$errstr} in {$errfile}:{$errline}\n";
    file_put_contents(__DIR__ . '/../storage/logs/php-error.log', $msg, FILE_APPEND);
});

set_exception_handler(function($e) {
    $msg = date('Y-m-d H:i:s') . " EXCEPTION: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n" . $e->getTraceAsString() . "\n";
    file_put_contents(__DIR__ . '/../storage/logs/php-error.log', $msg, FILE_APPEND);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json');
    }
    echo json_encode(['success' => false, 'message' => 'Serverfehler: ' . $e->getMessage()]);
});

require_once __DIR__ . '/../vendor/autoload.php';

// ══════════════════════════════════════════════════════════════════
// LAZY-CRON HOOK
// ══════════════════════════════════════════════════════════════════
register_shutdown_function(function() {
    try {
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        \Glulando\Services\LazyCronService::tickIfDue();
    } catch (\Throwable $e) {
        error_log('[LazyCron Hook] ' . $e->getMessage());
    }
});

if (file_exists(__DIR__ . '/../.env')) {
    $envLines = file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($envLines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) putenv(trim($line));
    }
}

date_default_timezone_set('Europe/Berlin');

if (getenv('APP_DEBUG') === 'true') {
    error_reporting(E_ALL); ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL); ini_set('display_errors', '0'); ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . '/../storage/logs/php-error.log');
}

$params = [];
$cors = new \Glulando\Middleware\CorsMiddleware();
$cors->handle($params);

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$requestPath = parse_url($uri, PHP_URL_PATH);

// ── /uploads/ Passthrough ─────────────────────────────────────────
if (str_starts_with($requestPath, '/uploads/')) {
    $filePath = __DIR__ . $requestPath;
    $realBase = realpath(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    $realFile = realpath($filePath);
    if ($realFile && str_starts_with($realFile, $realBase) && is_file($realFile)) {
        $ext = strtolower(pathinfo($realFile, PATHINFO_EXTENSION));
        $mimes = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','mp3'=>'audio/mpeg','ogg'=>'audio/ogg','wav'=>'audio/wav','mp4'=>'video/mp4','pdf'=>'application/pdf'];
        $mime = $mimes[$ext] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($realFile));
        header('Cache-Control: public, max-age=2592000');
        header('X-Content-Type-Options: nosniff');
        readfile($realFile);
        exit;
    }
    http_response_code(404); exit;
}

// ══════════════════════════════════════════════════════════════════
// v3.15 — UNSUBSCRIBE Standalone (vor jeglichem Subdomain-/Tenant-Routing).
// Funktioniert auf allen Hosts. GET = User-Klick → HTML-Bestaetigung.
// POST = RFC 8058 One-Click via List-Unsubscribe-Header (Gmail/Yahoo).
// ══════════════════════════════════════════════════════════════════
if ($requestPath === '/unsubscribe') {
    (new \Glulando\Controllers\UnsubscribeController())->show([]);
    exit;
}

// LEGAL PAGES — Plattform-Default-HTMLs NUR auf Plattform-Hosts.
$_legalHost = strtolower($_SERVER['HTTP_HOST'] ?? '');
if (str_contains($_legalHost, ':')) { $_legalHost = explode(':', $_legalHost)[0]; }
$_platformHosts = ['glulando.de', 'www.glulando.de', 'app.glulando.de', 'community.glulando.de'];
$legalMap = ['/legal/impressum'=>'legal-impressum.php','/legal/datenschutz'=>'legal-datenschutz.php','/legal/agb'=>'legal-agb.php'];
if (in_array($_legalHost, $_platformHosts, true) && isset($legalMap[$requestPath])) {
    require __DIR__ . '/views/' . $legalMap[$requestPath]; exit;
}

// SUBDOMAIN-ROUTING
$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
$path = $requestPath;
if (str_contains($host, ':')) { $host = explode(':', $host)[0]; }

// ══════════════════════════════════════════════════════════════════
// v3.17 — REFERRAL CLICK (host-agnostisch, vor allen Host-Weichen).
// /ref/{code} -> AffiliateController::trackClick() loggt Klick + redirected
// zur Tenant-Registrierung ({subdomain}.glulando.de/register?ref=...).
// Wuerde sonst in den SPA-Fallback fallen und faelschlich zur /login leiten.
// Bewusst VOR der Plattform-Host-Logik & Tenant-Resolution platziert, damit
// der Klick auf JEDER Subdomain wirkt (community, meinecommunity, etc.).
// ══════════════════════════════════════════════════════════════════
if (preg_match('#^/ref/([a-zA-Z0-9_\-]{3,100})$#', $path, $refMatch)) {
    try {
        (new \Glulando\Controllers\AffiliateController())->trackClick($refMatch[1]);
    } catch (\Throwable $e) {
        error_log('[Referral] trackClick failed for "' . $refMatch[1] . '": ' . $e->getMessage());
        header('Location: https://' . $host . '/register?ref=' . urlencode($refMatch[1]), true, 302);
    }
    exit;
}

// ══════════════════════════════════════════════════════════════════
// HTML-WARTUNGSMODUS — NUR für Marketing-Domain (glulando.de)
// ══════════════════════════════════════════════════════════════════
if (($host === 'glulando.de' || $host === 'www.glulando.de')
    && !str_starts_with($path, '/api/')
    && !str_starts_with($path, '/uploads/')) {
    try {
        $db = \Glulando\Core\Database::getInstance();
        $m = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'maintenance_mode'");
        if ($m && $m->value === 'true') {
            require __DIR__ . '/views/maintenance.php';
            exit;
        }
    } catch (\Throwable $e) {
        error_log('[Maintenance Check] ' . $e->getMessage());
    }
}

if (($host === 'glulando.de' || $host === 'www.glulando.de') && str_starts_with($path, '/admin')) {
    header('Location: https://app.glulando.de' . $uri, true, 301); exit;
}
if (($host === 'glulando.de' || $host === 'www.glulando.de') && str_starts_with($path, '/superadmin')) {
    header('Location: https://app.glulando.de' . $uri, true, 301); exit;
}
if (($host === 'glulando.de' || $host === 'www.glulando.de') && str_starts_with($path, '/dashboard')) {
    header('Location: https://community.glulando.de' . $uri, true, 301); exit;
}
if (($host === 'glulando.de' || $host === 'www.glulando.de') && $path === '/login') {
    header('Location: https://app.glulando.de/login', true, 301); exit;
}
if ($host === 'app.glulando.de' && ($path === '/' || $path === '')) {
    header('Location: /login', true, 302); exit;
}
if ($host === 'app.glulando.de' && $path === '/admin/login') {
    header('Location: /login', true, 301); exit;
}
if ($host === 'app.glulando.de' && in_array($path, ['/admin/signup', '/signup'])) {
    require __DIR__ . '/views/admin-signup.php'; exit;
}

// ══════════════════════════════════════════════════════════════════
// LITE: /signup ist nur auf app.glulando.de gültig.
// ══════════════════════════════════════════════════════════════════
if ($host !== 'app.glulando.de' && in_array($path, ['/signup', '/admin/signup'])) {
    header('Location: https://app.glulando.de/signup', true, 301); exit;
}

// PARTNER PAGE
if (($host === 'glulando.de' || $host === 'www.glulando.de') && $path === '/partner') {
    require __DIR__ . '/views/affiliate-partner.php'; exit;
}
if (($host === 'glulando.de' || $host === 'www.glulando.de') && $path === '/magnodesign') {
    $magnodesignMode = true;
    $magnodesignDs24Link = 'https://www.digistore24.com/signup/685858,ERWYJyW2dM/Magnodesign';
    $magnodesignPartnerName = 'Magnodesign';
    require __DIR__ . '/views/affiliate-partner.php'; exit;
}

// PARTNER REFERRAL
if (($host === 'glulando.de' || $host === 'www.glulando.de')
    && preg_match('#^/r/([a-zA-Z0-9_\-]{3,100})$#', $path, $rMatch)) {
    $dsid = (new \Glulando\Services\PartnerReferralService())->validateAndTrackClick($rMatch[1]);
    if (!$dsid) { header('Location: https://glulando.de/', true, 302); exit; }
    $isAdminFlow = !empty($_GET['a']) || !empty($_GET['admin']);
    $target = $isAdminFlow
        ? 'https://app.glulando.de/signup?ref=' . urlencode($dsid)
        : 'https://community.glulando.de/register?ref=' . urlencode($dsid);
    foreach (['utm_source','utm_medium','utm_campaign'] as $utm) {
        if (!empty($_GET[$utm])) $target .= '&' . $utm . '=' . urlencode((string)$_GET[$utm]);
    }
    header('Location: ' . $target, true, 302); exit;
}

// MARKETING-PAGES auf glulando.de
if ($host === 'glulando.de' || $host === 'www.glulando.de') {
    $marketingMap = [
        '/'         => 'home.php',
        '/features' => 'features.php',
        '/preise'   => 'pricing.php',
        '/ki-coach' => 'ki-coach.php',
        '/demo'     => 'demo.php',
    ];
    if (isset($marketingMap[$path])) {
        header('Cache-Control: public, max-age=300, s-maxage=600');
        header('Vary: Accept-Encoding');
        require __DIR__ . '/views/marketing/' . $marketingMap[$path];
        exit;
    }
    if ($path === '/founders') {
        header('Location: https://glulando.de/', true, 301); exit;
    }
    if (preg_match('#^/features/([a-z0-9][a-z0-9\-]{1,80})$#i', $path, $fMatch)) {
        header('Cache-Control: public, max-age=300, s-maxage=600');
        header('Vary: Accept-Encoding');
        $GLOBALS['feature_slug'] = strtolower($fMatch[1]);
        require __DIR__ . '/views/marketing/feature.php';
        exit;
    }
}

// Tenant Resolution
$tenant = new \Glulando\Middleware\TenantMiddleware();
$tenant->handle($params);

if ($requestPath === '/verify-email') {
    require __DIR__ . '/views/verify-email.php'; exit;
}

// SEO Public Landing Pages
if (preg_match('#^/p/([a-z0-9][a-z0-9\-]*)$#i', $requestPath, $slugMatch)) {
    try {
        $db = \Glulando\Core\Database::getInstance();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $page = $db->queryOne("SELECT * FROM landing_pages WHERE slug = ? AND webapp_id = ? AND status = 'published'", [$slugMatch[1], $wid]);
        if ($page && !empty($page->body_html)) {
            $db->execute("UPDATE landing_pages SET view_count = view_count + 1 WHERE id = ?", [$page->id]);
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $baseUrl = $protocol . '://' . ($_SERVER['HTTP_HOST'] ?? 'glulando.de');
            $seoMeta = \Glulando\Services\SeoService::landingPageMeta($page, $baseUrl);
            header('Content-Type: text/html; charset=UTF-8');
            header('Cache-Control: public, max-age=300, s-maxage=600');
            header('Vary: Accept-Encoding');
            require __DIR__ . '/views/seo-page.php'; exit;
        }
    } catch (\Throwable $e) { error_log("SEO page error: " . $e->getMessage()); }
}

// SSR Webinar
if (preg_match('#^/w/([a-z0-9][a-z0-9\-]*)(/.*)?$#i', $requestPath, $wMatch)) {
    try {
        $slug = $wMatch[1]; $sub = trim($wMatch[2] ?? '', '/');
        $db = \Glulando\Core\Database::getInstance();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $webinar = $db->queryOne("SELECT w.*, wa.subdomain FROM webinars w JOIN webapps wa ON wa.id = w.webapp_id WHERE w.slug = ? AND w.webapp_id = ? AND w.status != 'ended' LIMIT 1", [$slug, $wid]);
        if ($webinar) {
            $ctrl = new \Glulando\Controllers\WebinarLandingController();
            if ($sub === 'live') (new \Glulando\Controllers\WebinarFunnelController())->live($slug);
            elseif ($sub === 'replay') (new \Glulando\Controllers\WebinarFunnelController())->replay($slug);
            elseif ($sub === 'danke') (new \Glulando\Controllers\WebinarFunnelController())->danke($slug);
            else $ctrl->page($slug);
            exit;
        }
    } catch (\Throwable $e) { error_log("Webinar SSR error: " . $e->getMessage()); }
}

if ($requestPath === '/join') {
    try { (new \Glulando\Controllers\JoinController())->show([]); exit; }
    catch (\Throwable $e) { error_log("Join page error: " . $e->getMessage()); }
}

// Router (API only)
$router = new \Glulando\Core\Router();
$registerRoutes = require __DIR__ . '/../src/routes/api.php';
$registerRoutes($router);

$method = $_SERVER['REQUEST_METHOD'];

// ══════════════════════════════════════════════════════════════════
// v3.16 — Public Danke-Seite nach DS24-Space-Kauf.
// DS24 leitet den Käufer auf https://{subdomain}.glulando.de/danke/space/{slug}.
// Der Käufer ist nicht zwingend eingeloggt → Pfad muss public dispatchen,
// nicht in den SPA-Fallback fallen (welcher zur Login-Seite umleitet).
// ══════════════════════════════════════════════════════════════════
if (preg_match('#^/danke/space/[a-z0-9][a-z0-9\-_]*$#i', $requestPath)) {
    $router->dispatch($method, $uri); exit;
}

if (str_starts_with($uri, '/api/')) {
    $router->dispatch($method, $uri); exit;
}

// Static Assets
$ext = pathinfo($requestPath, PATHINFO_EXTENSION);
if (in_array($ext, ['css','js','png','jpg','jpeg','svg','ico','woff2','woff','ttf','map'])) {
    return false;
}

// SPA Fallback
require __DIR__ . '/views/app.php';
