<?php
/**
 * glulando.de — CORS Middleware
 *
 * v1.2 26.08.2026: Public-Embed-Ausnahme auch fuer /api/v1/ar/optin/*.
 *   Das Anmeldeformular des Autoresponders liegt auf der Seite des Kunden,
 *   also auf einer Fremd-Domain. Ohne diese Ausnahme haette der Browser den
 *   POST geblockt (Preflight ohne Allow-Origin) — der Besucher saehe nur
 *   "Verbindung fehlgeschlagen". Keine Credentials, der Endpunkt legt
 *   ausschliesslich unbestaetigte Kontakte an.
 *
 * v1.1 25.06.2026: Public-Embed-Ausnahme. Endpoints unter
 *   /api/v1/webinar-embed/* sind bewusst fuer beliebige Fremd-Domains
 *   gedacht (einbettbares Anmeldeformular). Dort wird Allow-Origin: *
 *   gesetzt (ohne Credentials) und der OPTIONS-Preflight korrekt MIT
 *   CORS-Headern beantwortet. Vorher: fremde Origins waren nicht in
 *   isAllowedOrigin() -> Preflight kam ohne Allow-Origin zurueck ->
 *   Browser blockte den POST ("Verbindung fehlgeschlagen").
 */

namespace Glulando\Middleware;

class CorsMiddleware
{
    public function handle(array &$params): bool
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $path   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

        if ($this->isPublicEmbedPath($path)) {
            // Public Embed: beliebige Fremd-Domain erlaubt (keine Credentials).
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type');
            header('Access-Control-Max-Age: 86400');
            if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
                http_response_code(204);
                exit;
            }
            return true;
        }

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

    /** Public-Embed-Endpoints, die auf Fremd-Domains laufen duerfen. */
    private function isPublicEmbedPath(string $path): bool
    {
        return str_starts_with($path, '/api/v1/webinar-embed/')
            || str_starts_with($path, '/api/v1/ar/optin/');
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
