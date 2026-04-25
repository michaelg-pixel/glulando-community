<?php
/**
 * glulando.de — Application Entry Point v3.8.0
 * v3.8.0: + Marketing-Pages auf glulando.de (/, /features, /preise, /ki-coach, /demo)
 *         coming-soon.php als Fallback verfügbar.
 * v3.7.0: + /legal/impressum, /legal/datenschutz, /legal/agb Standalone-Pages
 * v3.6.1: Magnodesign DS24-Empfehlungslink eingetragen.
 * v3.6: + /magnodesign Sub-Affiliate Gate-Route. Reused affiliate-partner.php
 *       via $magnodesignMode flag. Sub-Affiliate klickt DS24-Empfehlungslink,
 *       dann wird kompletter Partner-Content freigeschaltet (localStorage).
 * v3.5: + /r/{digistore_id} Partner-Referral-Redirect (cookie-free).
 *       Direkte Behandlung vor TenantMiddleware/SPA, damit keine /login-Landung.
 * v3.4: + /partner Affiliate-Preregistration Standalone-Page auf glulando.de
 * v3.3: /signup und /admin/signup auf app.glulando.de laden die neue Standalone-
 *       Admin-Signup-View (public/views/admin-signup.php). Design identisch zur
 *       Member-Registrierung, mit Subdomain-Wahl + Live-Check.
 *       Vorher: 301-Redirect auf /register (Member-Signup, falsche Zielgruppe).
 * v3.2: + Standalone /verify-email Seite (kein SPA-Overhead, laedt in Millisekunden)
 * v3.1: FIX — Redirects zeigen auf echte SPA-Routen (/login, /register, /admin, /superadmin, /dashboard)
 *       Vorher: /admin/home, /admin/signup, /admin/login (existieren nicht als SPA-Routen)
 * v3.0: Host-Routing + 301-Redirects für Subdomain-Migration
 * v2.1: FIX cross-tenant webinar SSR — webapp_id filter added
 * v2.0: + SEO-optimierte Standalone-Seiten fuer /p/{slug} (kein SPA-Overhead)
 *       + SSR-Dispatch fuer /w/{slug} und /join
 *       + Performance: Cache-Header fuer statische Assets
 */

// GLOBALER ERROR HANDLER — fängt ALLES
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

// .env laden
if (file_exists(__DIR__ . '/../.env')) {
    $envLines = file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($envLines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) putenv(trim($line));
    }
}

date_default_timezone_set('Europe/Berlin');

if (getenv('APP_DEBUG') === 'true') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . '/../storage/logs/php-error.log');
}

// CORS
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
        $mimes = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',  'gif'  => 'image/gif',
            'webp'=> 'image/webp', 'mp3'  => 'audio/mpeg',
            'ogg' => 'audio/ogg',  'wav'  => 'audio/wav',
            'mp4' => 'video/mp4',  'pdf'  => 'application/pdf',
        ];
        $mime = $mimes[$ext] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($realFile));
        header('Cache-Control: public, max-age=2592000');
        header('X-Content-Type-Options: nosniff');
        readfile($realFile);
        exit;
    }
    http_response_code(404);
    exit;
}

// ══════════════════════════════════════════════════════════════════
// v3.7: LEGAL PAGES — erreichbar auf allen Hosts
// ══════════════════════════════════════════════════════════════════
$legalMap = [
    '/legal/impressum'   => 'legal-impressum.php',
    '/legal/datenschutz' => 'legal-datenschutz.php',
    '/legal/agb'         => 'legal-agb.php',
];
if (isset($legalMap[$requestPath])) {
    require __DIR__ . '/views/' . $legalMap[$requestPath];
    exit;
}

// ══════════════════════════════════════════════════════════════════
// v3.3: SUBDOMAIN-ROUTING + 301-REDIRECTS + STANDALONE ADMIN-SIGNUP
// ══════════════════════════════════════════════════════════════════
$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
$path = $requestPath;

if (str_contains($host, ':')) {
    $host = explode(':', $host)[0];
}

if (($host === 'glulando.de' || $host === 'www.glulando.de') && str_starts_with($path, '/admin')) {
    header('Location: https://app.glulando.de' . $uri, true, 301);
    exit;
}

if (($host === 'glulando.de' || $host === 'www.glulando.de') && str_starts_with($path, '/superadmin')) {
    header('Location: https://app.glulando.de' . $uri, true, 301);
    exit;
}

if (($host === 'glulando.de' || $host === 'www.glulando.de') && str_starts_with($path, '/dashboard')) {
    header('Location: https://community.glulando.de' . $uri, true, 301);
    exit;
}

if (($host === 'glulando.de' || $host === 'www.glulando.de') && $path === '/login') {
    header('Location: https://app.glulando.de/login', true, 301);
    exit;
}

if ($host === 'app.glulando.de' && ($path === '/' || $path === '')) {
    header('Location: /login', true, 302);
    exit;
}

if ($host === 'app.glulando.de' && $path === '/admin/login') {
    header('Location: /login', true, 301);
    exit;
}

// v3.3: Admin-Signup Standalone-View auf app.glulando.de
if ($host === 'app.glulando.de' && in_array($path, ['/admin/signup', '/signup'])) {
    require __DIR__ . '/views/admin-signup.php';
    exit;
}

// v3.4: Affiliate-Partner Preregistration auf glulando.de/partner
if (($host === 'glulando.de' || $host === 'www.glulando.de') && $path === '/partner') {
    require __DIR__ . '/views/affiliate-partner.php';
    exit;
}

// v3.6: /magnodesign — Sub-Affiliate Gate (Magnodesign wirbt weitere Affiliates)
if (($host === 'glulando.de' || $host === 'www.glulando.de') && $path === '/magnodesign') {
    $magnodesignMode = true;
    $magnodesignDs24Link = 'https://www.digistore24.com/signup/685858,ERWYJyW2dM/Magnodesign';
    $magnodesignPartnerName = 'Magnodesign';
    require __DIR__ . '/views/affiliate-partner.php';
    exit;
}

// v3.5: Partner-Referral Redirect — /r/{digistore_id} → community.glulando.de/register?ref=...
if (($host === 'glulando.de' || $host === 'www.glulando.de')
    && preg_match('#^/r/([a-zA-Z0-9_\-]{3,100})$#', $path, $rMatch)) {
    $dsid = (new \Glulando\Services\PartnerReferralService())->validateAndTrackClick($rMatch[1]);
    if (!$dsid) {
        header('Location: https://glulando.de/', true, 302);
        exit;
    }
    $isAdminFlow = !empty($_GET['a']) || !empty($_GET['admin']);
    $target = $isAdminFlow
        ? 'https://app.glulando.de/signup?ref=' . urlencode($dsid)
        : 'https://community.glulando.de/register?ref=' . urlencode($dsid);
    foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $utm) {
        if (!empty($_GET[$utm])) {
            $target .= '&' . $utm . '=' . urlencode((string)$_GET[$utm]);
        }
    }
    header('Location: ' . $target, true, 302);
    exit;
}

// ══════════════════════════════════════════════════════════════════
// v3.8: MARKETING-PAGES auf glulando.de
// ══════════════════════════════════════════════════════════════════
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
}

// Tenant Resolution
$tenant = new \Glulando\Middleware\TenantMiddleware();
$tenant->handle($params);

// Maintenance Mode
try {
    $db = \Glulando\Core\Database::getInstance();
    $maintenance = $db->queryOne(
        "SELECT `value` FROM platform_settings WHERE `key` = 'maintenance_mode'"
    );
    if ($maintenance && $maintenance->value === 'true') {
        if (!str_starts_with($uri, '/api/health') && !str_starts_with($uri, '/api/v1/auth/login')) {
            http_response_code(503);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'glulando wird gerade gewartet. Bitte versuche es in wenigen Minuten erneut.',
                'retry_after' => 300,
            ]);
            exit;
        }
    }
} catch (\Exception $e) {
    // DB nicht erreichbar → weiter
}

// ══════════════════════════════════════════════════════════════════
// v3.2: Standalone /verify-email Seite (kein SPA-Overhead)
// ══════════════════════════════════════════════════════════════════
if ($requestPath === '/verify-email') {
    require __DIR__ . '/views/verify-email.php';
    exit;
}

// ══════════════════════════════════════════════════════════════════
// SEO + PERFORMANCE: Standalone Public Landing Pages
// ══════════════════════════════════════════════════════════════════
if (preg_match('#^/p/([a-z0-9][a-z0-9\-]*)$#i', $requestPath, $slugMatch)) {
    try {
        $db = \Glulando\Core\Database::getInstance();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $page = $db->queryOne(
            "SELECT * FROM landing_pages WHERE slug = ? AND webapp_id = ? AND status = 'published'",
            [$slugMatch[1], $wid]
        );
        if ($page && !empty($page->body_html)) {
            $db->execute("UPDATE landing_pages SET view_count = view_count + 1 WHERE id = ?", [$page->id]);
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $baseUrl = $protocol . '://' . ($_SERVER['HTTP_HOST'] ?? 'glulando.de');
            $seoMeta = \Glulando\Services\SeoService::landingPageMeta($page, $baseUrl);
            header('Content-Type: text/html; charset=UTF-8');
            header('Cache-Control: public, max-age=300, s-maxage=600');
            header('Vary: Accept-Encoding');
            require __DIR__ . '/views/seo-page.php';
            exit;
        }
    } catch (\Throwable $e) {
        error_log("SEO page error: " . $e->getMessage());
    }
}

// ══════════════════════════════════════════════════════════════════
// SSR: Webinar Landing Pages + Join Page
// ══════════════════════════════════════════════════════════════════
if (preg_match('#^/w/([a-z0-9][a-z0-9\-]*)(/.*)?$#i', $requestPath, $wMatch)) {
    try {
        $slug = $wMatch[1];
        $sub = trim($wMatch[2] ?? '', '/');
        $db = \Glulando\Core\Database::getInstance();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $webinar = $db->queryOne(
            "SELECT w.*, wa.subdomain FROM webinars w JOIN webapps wa ON wa.id = w.webapp_id WHERE w.slug = ? AND w.webapp_id = ? AND w.status != 'ended' LIMIT 1",
            [$slug, $wid]
        );
        if ($webinar) {
            $ctrl = new \Glulando\Controllers\WebinarLandingController();
            if ($sub === 'live') {
                (new \Glulando\Controllers\WebinarFunnelController())->live($slug);
            } elseif ($sub === 'replay') {
                (new \Glulando\Controllers\WebinarFunnelController())->replay($slug);
            } elseif ($sub === 'danke') {
                (new \Glulando\Controllers\WebinarFunnelController())->danke($slug);
            } else {
                $ctrl->page($slug);
            }
            exit;
        }
    } catch (\Throwable $e) {
        error_log("Webinar SSR error: " . $e->getMessage());
    }
}

if ($requestPath === '/join') {
    try {
        (new \Glulando\Controllers\JoinController())->show([]);
        exit;
    } catch (\Throwable $e) {
        error_log("Join page error: " . $e->getMessage());
    }
}

// Router (API only)
$router = new \Glulando\Core\Router();
$registerRoutes = require __DIR__ . '/../src/routes/api.php';
$registerRoutes($router);

$method = $_SERVER['REQUEST_METHOD'];

if (str_starts_with($uri, '/api/')) {
    $router->dispatch($method, $uri);
    exit;
}

// ── Static Assets ─────────────────────────────────────────────────
$ext = pathinfo($requestPath, PATHINFO_EXTENSION);
if (in_array($ext, ['css','js','png','jpg','jpeg','svg','ico','woff2','woff','ttf','map'])) {
    return false;
}

// SPA Fallback
require __DIR__ . '/views/app.php';
