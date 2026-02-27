<?php
/**
 * glulando.de — CORS Middleware
 */

namespace Glulando\Middleware;

class CorsMiddleware
{
    public function handle(array &$params): bool
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

        // Erlaube alle *.glulando.de Subdomains + Custom Domains
        if ($this->isAllowedOrigin($origin)) {
            header("Access-Control-Allow-Origin: $origin");
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');
            header('Access-Control-Max-Age: 86400');
        }

        // OPTIONS Preflight sofort beantworten
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        return true;
    }

    private function isAllowedOrigin(string $origin): bool
    {
        if (empty($origin)) return false;

        $host = parse_url($origin, PHP_URL_HOST);

        // *.glulando.de erlauben
        if ($host === 'glulando.de' || str_ends_with($host, '.glulando.de')) {
            return true;
        }

        // Custom Domains aus DB prüfen (könnte gecacht werden)
        // Für jetzt: in Produktion via Nginx gelöst
        return false;
    }
}
