<?php
/**
 * glulando.de — Application Entry Point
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
// Nginx CloudPanel leitet alle Requests durch PHP.
// Chat-Bilder, Voice-Memos etc. werden direkt ausgeliefert.
if (str_starts_with($requestPath, '/uploads/')) {
    $filePath = __DIR__ . $requestPath;
    // Verzeichnis-Traversal verhindern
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

// Hauptdomain → Coming Soon NUR auf Root-Pfad "/"
$host = $_SERVER['HTTP_HOST'] ?? '';
$path = $requestPath;
if (($host === 'glulando.de' || $host === 'www.glulando.de') && $path === '/') {
    require __DIR__ . '/views/coming-soon.php';
    exit;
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

// Router
$router = new \Glulando\Core\Router();
$registerRoutes = require __DIR__ . '/../src/routes/api.php';
$registerRoutes($router);

$method = $_SERVER['REQUEST_METHOD'];

if (str_starts_with($uri, '/api/')) {
    $router->dispatch($method, $uri);
    exit;
}

// SPA
$ext = pathinfo($requestPath, PATHINFO_EXTENSION);
if (in_array($ext, ['css','js','png','jpg','jpeg','svg','ico','woff2','woff','ttf','map'])) {
    return false;
}

require __DIR__ . '/views/app.php';
