<?php
/**
 * glulando.de — Legal Page SSR Controller v1.1 (LITE)
 *
 * Rendert tenant-eigene Rechtstexte (Impressum / Datenschutz / AGB /
 * Widerrufsbelehrung) als HTML auf Tenant-Subdomains.
 *
 * v1.1 03.06.2026: COMPLIANCE-FIX + Parent-Vererbung.
 *   (1) Parent-Vererbung: 'additional'-Communities (parent_tenant_id gesetzt)
 *       erben fehlende Rechtstexte vom Primary-Tenant desselben Kunden.
 *       Vorher: community1 ohne eigene Pages sprang direkt zum globalen
 *       Fallback.
 *   (2) Globaler Fallback (webapp_id IS NULL = Glulandos EIGENES Impressum)
 *       greift NUR noch fuer Plattform-Hosts (owner_user_id = 1). Auf einer
 *       Kunden-Subdomain (z.B. community1.glulando.de/join) erschien sonst
 *       Michael Gluskas Impressum im Footer einer fremden, ggf. bezahlten
 *       Community -> Haftungs-/Abmahnrisiko. Kunden-Tenant ohne Pages zeigt
 *       jetzt einen neutralen "noch nicht hinterlegt"-Hinweis.
 *
 * Die JSON-API /api/v1/legal/{type} (ComplianceController) wurde analog
 * abgesichert (v1.14).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class LegalPageController
{
    private const VALID = ['impressum', 'datenschutz', 'agb', 'widerrufsbelehrung'];
    private const PLATFORM_OWNER_ID = 1;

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

            // Kandidaten: eigene webapp_id, dann Parent (bei 'additional')
            foreach ($this->candidateWebappIds($db, $webappId) as $wid) {
                $page = $db->queryOne(
                    "SELECT title, content FROM legal_pages
                     WHERE webapp_id = ? AND page_type = ? AND published = TRUE LIMIT 1",
                    [$wid, $type]
                );
                if ($page) break;
            }
        }

        // Globaler Plattform-Fallback NUR fuer Plattform-Hosts (owner = 1).
        // Kunden-Tenants duerfen NIEMALS Glulandos Impressum erben.
        if (!$page && $this->isPlatformWebapp($db, $webappId)) {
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

    /** Eigene webapp_id + (bei 'additional') eine Primary-webapp_id desselben Tenants-Baums. */
    private function candidateWebappIds(Database $db, int $webappId): array
    {
        $ids = [$webappId];
        $row = $db->queryOne(
            "SELECT t.tenant_type, t.parent_tenant_id
             FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
        if ($row && ($row->tenant_type ?? null) === 'additional' && !empty($row->parent_tenant_id)) {
            $parent = $db->queryOne(
                "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active'
                 ORDER BY id ASC LIMIT 1",
                [(int)$row->parent_tenant_id]
            );
            if ($parent) $ids[] = (int)$parent->id;
        }
        return array_values(array_unique($ids));
    }

    /** True nur fuer die Glulando-Plattform selbst (Tenant-Owner = user 1). */
    private function isPlatformWebapp(Database $db, int $webappId): bool
    {
        if ($webappId <= 0) return true;
        $row = $db->queryOne(
            "SELECT t.owner_user_id FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
        return $row && (int)$row->owner_user_id === self::PLATFORM_OWNER_ID;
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
