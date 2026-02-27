<?php
/**
 * glulando.de — Application Entry Point
 * Alle Requests werden hierhin geleitet
 */

// Autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Environment laden
if (file_exists(__DIR__ . '/../.env')) {
    $envLines = file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($envLines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) {
            putenv(trim($line));
        }
    }
}

// Timezone
date_default_timezone_set('Europe/Berlin');

// Error Reporting
if (getenv('APP_DEBUG') === 'true') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . '/../storage/logs/php-error.log');
}

// ─── CORS (global, vor allem anderen) ───────────────────
$cors = new \Glulando\Middleware\CorsMiddleware();
$cors->handle($params = []);

// ─── Tenant Resolution (global) ─────────────────────────
$tenant = new \Glulando\Middleware\TenantMiddleware();
$tenant->handle($params);

// ─── Maintenance Mode Check ─────────────────────────────
try {
    $db = \Glulando\Core\Database::getInstance();
    $maintenance = $db->queryOne(
        "SELECT setting_value FROM platform_settings WHERE setting_key = 'maintenance_mode'"
    );
    
    if ($maintenance && $maintenance->setting_value === 'true') {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        // Health-Check und Admin-Login immer erlauben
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
    // DB nicht erreichbar → trotzdem weiter (Health-Check soll antworten)
}

// ─── Router ─────────────────────────────────────────────
$router = new \Glulando\Core\Router();

// Routes laden
$registerRoutes = require __DIR__ . '/../src/routes/api.php';
$registerRoutes($router);

// Request dispatchen
$method = $_SERVER['REQUEST_METHOD'];
$uri = $_SERVER['REQUEST_URI'];

// API Request → Router
if (str_starts_with($uri, '/api/')) {
    $router->dispatch($method, $uri);
    exit;
}

// ─── Frontend: SPA ──────────────────────────────────────
$requestPath = parse_url($uri, PHP_URL_PATH);

// Statische Assets direkt ausliefern
$staticExtensions = ['css', 'js', 'png', 'jpg', 'jpeg', 'svg', 'ico', 'woff2', 'woff', 'ttf', 'map'];
$ext = pathinfo($requestPath, PATHINFO_EXTENSION);
if (in_array($ext, $staticExtensions)) {
    return false;
}

// SPA HTML ausliefern
require __DIR__ . '/views/app.php';
