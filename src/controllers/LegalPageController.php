<?php
/**
 * glulando.de — Legal Page SSR Controller v1.0 (LITE)
 *
 * Rendert tenant-eigene Rechtstexte (Impressum / Datenschutz / AGB /
 * Widerrufsbelehrung) als HTML auf Tenant-Subdomains.
 *
 * Bugfix-Kontext: Die Footer-Links der Join-/Public-Pages zeigen auf
 * /legal/{type}. index.php liefert Legal-HTML jedoch NUR fuer Plattform-Hosts
 * (glulando.de, app., community.). Auf Tenant-Subdomains fiel /legal/{type}
 * deshalb in den SPA-Fallback (app.php) und wurde ohne Auth auf /login
 * umgeleitet. Dieser Controller schliesst die Luecke per Server-Side-Render.
 *
 * Lookup (vereinfacht ggue. ComplianceController::legalPage):
 *   1. legal_pages der eigenen webapp_id (published)
 *   2. globaler Plattform-Fallback (webapp_id IS NULL, published)
 * Owner-uebergreifender Fallback bewusst weggelassen (Lite = 1 Community
 * pro Tenant). Die JSON-API /api/v1/legal/{type} bleibt unveraendert.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class LegalPageController
{
    private const VALID = ['impressum', 'datenschutz', 'agb', 'widerrufsbelehrung'];

    public function show(array $params): void
    {
        $type = (string)($params['type'] ?? '');
        $color = '#1E40AF';

        if (!in_array($type, self::VALID, true)) {
            http_response_code(404);
            $this->render('Nicht gefunden', '<p>Diese Seite existiert nicht.</p>', $color);
            return;
        }

        $db = Database::getInstance();
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $page = null;

        if ($webappId > 0) {
            $b = $db->queryOne("SELECT primary_color FROM webapps WHERE id = ?", [$webappId]);
            if ($b && !empty($b->primary_color)) $color = $b->primary_color;

            $page = $db->queryOne(
                "SELECT title, content FROM legal_pages
                 WHERE webapp_id = ? AND page_type = ? AND published = TRUE LIMIT 1",
                [$webappId, $type]
            );
        }

        if (!$page) {
            $page = $db->queryOne(
                "SELECT title, content FROM legal_pages
                 WHERE webapp_id IS NULL AND page_type = ? AND published = TRUE LIMIT 1",
                [$type]
            );
        }

        if (!$page) {
            http_response_code(404);
            $this->render('Nicht gefunden', '<p>Diese Rechtstext-Seite wurde noch nicht hinterlegt.</p>', $color);
            return;
        }

        $this->render($page->title ?: ucfirst($type), (string)($page->content ?? ''), $color);
    }

    private function render(string $title, string $contentHtml, string $color): void
    {
        $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<title>' . $e($title) . '</title>'
            . '<link rel="preconnect" href="https://fonts.googleapis.com">'
            . '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">'
            . '<style>'
            . '*{box-sizing:border-box;margin:0;padding:0}'
            . 'body{font-family:Inter,sans-serif;background:#0F172A;color:#E2E8F0;line-height:1.7;padding:24px;min-height:100vh;min-height:100dvh}'
            . '.wrap{max-width:760px;margin:0 auto;background:#1E293B;border-radius:20px;padding:32px 28px;box-shadow:0 25px 60px rgba(0,0,0,.4)}'
            . 'h1{font-size:24px;font-weight:700;margin-bottom:20px;color:#fff}'
            . 'h2{font-size:18px;font-weight:600;margin:22px 0 8px;color:#fff}'
            . 'h3{font-size:15px;font-weight:600;margin:16px 0 6px;color:#cbd5e1}'
            . 'p,li,td{font-size:14px;color:#94A3B8;margin-bottom:10px}'
            . 'ul,ol{padding-left:22px;margin-bottom:10px}'
            . 'a{color:' . $e($color) . ';text-decoration:none}a:hover{text-decoration:underline}'
            . 'strong{color:#cbd5e1}table{width:100%;border-collapse:collapse}'
            . '.back{display:inline-block;margin-top:24px;font-size:13px;color:#64748B}'
            . '@media(max-width:480px){.wrap{padding:24px 18px;border-radius:16px}h1{font-size:20px}}'
            . '</style></head><body><div class="wrap">'
            . '<h1>' . $e($title) . '</h1>'
            . '<div class="content">' . $contentHtml . '</div>'
            . '<a class="back" href="javascript:history.back()">&larr; Zur&uuml;ck</a>'
            . '</div></body></html>';
    }
}
