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

// Error Reporting (production: nur Logging)
if (getenv('APP_DEBUG') === 'true') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

// CORS Middleware global
$cors = new \Glulando\Middleware\CorsMiddleware();
$cors->handle($params = []);

// Router initialisieren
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

// Frontend: SPA Entry Point
// Für alle nicht-API Requests wird die SPA geladen
$requestPath = parse_url($uri, PHP_URL_PATH);

// Statische Assets direkt ausliefern
$staticExtensions = ['css', 'js', 'png', 'jpg', 'svg', 'ico', 'woff2', 'woff'];
$ext = pathinfo($requestPath, PATHINFO_EXTENSION);
if (in_array($ext, $staticExtensions)) {
    return false; // Apache/Nginx handled die Datei direkt
}

// SPA HTML ausliefern
require __DIR__ . '/views/app.php';
