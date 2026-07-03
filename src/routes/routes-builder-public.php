<?php
/**
 * glulando.de — Builder Public Routes v1.2 (03.07.2026)
 *
 * Public Rendering der Builder-Pages auf Tenant-Subdomains:
 *   GET  /p/{slug}                    — gerenderte Seite (nur published)
 *   POST /api/v1/builder/track/{id}   — CTA-Klick-Zaehler (sendBeacon)
 *   POST /api/v1/builder/optin/{id}   — Optin-Submit (Lead + Webhook, v1.1)
 *
 * v1.2: optin_raw_html an Renderer durchgereicht (externer Autoresponder-Code).
 * View-Zaehlung beim Rendern (best effort). Branding: primary_color
 * aus webapps. Kein Auth — Seiten sind oeffentliche Landingpages.
 */

return function ($router) {

    $router->get('/p/{slug}', function (array $params) {
        $slug     = (string)($params['slug'] ?? '');
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);

        $notFound = function () {
            http_response_code(404);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>404</title><body style="font-family:system-ui;text-align:center;padding:60px">Seite nicht gefunden.</body>';
        };

        if ($webappId <= 0 || $slug === '') { $notFound(); return; }

        $db   = \Glulando\Core\Database::getInstance();
        $page = $db->queryOne(
            "SELECT p.id, p.title, p.blocks_json, p.meta_title, p.meta_description,
                    p.tracking_code, p.optin_raw_html, w.primary_color
               FROM builder_pages p
               JOIN webapps w ON w.id = p.webapp_id
              WHERE p.slug = ? AND p.webapp_id = ? AND p.status = 'published'
              LIMIT 1",
            [$slug, $webappId]
        );

        if (!$page) { $notFound(); return; }

        // View-Zaehlung (best effort, blockiert das Rendering nicht)
        try {
            $db->execute("UPDATE builder_pages SET views = views + 1 WHERE id = ?", [(int)$page->id]);
        } catch (\Throwable $e) { /* ignore */ }

        $blocks = json_decode((string)($page->blocks_json ?: '[]'), true);
        if (!is_array($blocks)) $blocks = [];

        $svc  = new \Glulando\Services\BuilderRenderService(
            (string)($page->primary_color ?: '#10B981'),
            (int)$page->id
        );
        $html = $svc->render([
            'title'            => (string)$page->title,
            'meta_title'       => (string)($page->meta_title ?? ''),
            'meta_description' => (string)($page->meta_description ?? ''),
            'tracking_code'    => (string)($page->tracking_code ?? ''),
            'optin_raw_html'   => (string)($page->optin_raw_html ?? ''),
        ], $blocks);

        header('Content-Type: text/html; charset=utf-8');
        echo $html;
    });

    // CTA-Klick-Tracking (public, sendBeacon-kompatibel)
    $router->post('/api/v1/builder/track/{id}', function (array $params) {
        $id = (int)($params['id'] ?? 0);
        if ($id > 0) {
            try {
                \Glulando\Core\Database::getInstance()->execute(
                    "UPDATE builder_pages SET cta_clicks = cta_clicks + 1 WHERE id = ?",
                    [$id]
                );
            } catch (\Throwable $e) { /* ignore */ }
        }
        header('Content-Type: application/json; charset=utf-8');
        echo '{"success":true}';
    });

    // Optin-Submit (public, Form-POST vom Optin-Block) — v1.1
    $router->post('/api/v1/builder/optin/{id}', function (array $params) {
        (new \Glulando\Controllers\BuilderLeadController())->submit($params);
    });
};
