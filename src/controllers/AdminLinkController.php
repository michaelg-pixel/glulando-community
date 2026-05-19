<?php
/**
 * glulando.de - AdminLinkController v1.0
 * Endpoint fuer Admin-Frontend zum Pruefen von URLs (z.B. KI-Experten-Links).
 *
 * Routes (siehe routes-admin-link-validator.php):
 *   POST /api/v1/admin/links/validate   { url:"..." }            -> einzelnes Ergebnis
 *   POST /api/v1/admin/links/validate   { urls:["...","..."] }   -> bulk (max 20)
 *
 * Response: { results: [ { url, status:ok|broken|unknown, http_code, error } ] }
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\LinkValidatorService;

class AdminLinkController
{
    private const MAX_BULK = 20;

    public function validate(array $params = []): void
    {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            Response::error('Ungueltige Daten.', 422);
            return;
        }

        // Single oder Bulk?
        $urls = [];
        if (isset($data['url'])) {
            $urls[] = (string)$data['url'];
        } elseif (isset($data['urls']) && is_array($data['urls'])) {
            foreach ($data['urls'] as $u) {
                if (count($urls) >= self::MAX_BULK) break;
                if (is_string($u) && $u !== '') $urls[] = $u;
            }
        }

        if (empty($urls)) {
            Response::error('Keine URL angegeben.', 422);
            return;
        }

        $results = [];
        foreach ($urls as $u) {
            $r = LinkValidatorService::check($u, 4);
            $results[] = [
                'url' => $u,
                'status' => $r['status'],
                'http_code' => $r['http_code'],
                'error' => $r['error'],
            ];
        }

        Response::success(['results' => $results]);
    }
}
