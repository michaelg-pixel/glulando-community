<?php
/**
 * glulando.de — BuilderLeadController v1.0 (02.07.2026)
 *
 * Optin-Backend fuer Builder-Pages (Autoresponder/Leads).
 *   POST /api/v1/builder/optin/{id}          (public, Form-POST vom Optin-Block)
 *        -> speichert Lead in builder_leads, feuert optional Webhook
 *           (webhook_url der Page, JSON), 303-Redirect:
 *           optin_redirect_url > naechste Funnel-Seite > ?optin=ok
 *   GET  /api/v1/admin/builder/leads          (?page_id= optional, max 200)
 *   GET  /api/v1/admin/builder/leads/export   (CSV-Download)
 *
 * Additiv — bestehende Builder-Controller unveraendert.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BuilderLeadController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ------------------------------------------------ PUBLIC OPTIN
    public function submit(array $params): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $id  = (int)($params['id'] ?? 0);

        // Eingaben: Form-POST (Optin-Block) oder JSON
        $in = $_POST;
        if (!$in) {
            $j = json_decode(file_get_contents('php://input') ?: '[]', true);
            if (is_array($j)) $in = $j;
        }

        $name  = mb_substr(trim((string)($in['name'] ?? '')), 0, 120);
        $email = mb_strtolower(trim((string)($in['email'] ?? '')));
        $honey = trim((string)($in['website'] ?? '')); // Honeypot

        $page = ($wid > 0 && $id > 0) ? $this->db->queryOne(
            "SELECT id, webapp_id, funnel_id, funnel_step, slug,
                    webhook_url, optin_redirect_url
               FROM builder_pages
              WHERE id = ? AND webapp_id = ? AND status = 'published' LIMIT 1",
            [$id, $wid]
        ) : null;

        if (!$page) { $this->redirect('/'); return; }

        $back = '/p/' . $page->slug;

        // Bot / ungueltige E-Mail -> still zurueck (kein Fehler-Leak)
        if ($honey !== '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->redirect($back . '?optin=err'); return;
        }

        try {
            $this->db->execute(
                "INSERT INTO builder_leads (webapp_id, funnel_id, page_id, name, email)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE name = VALUES(name)",
                [$wid, $page->funnel_id !== null ? (int)$page->funnel_id : null,
                 (int)$page->id, $name !== '' ? $name : null, mb_substr($email, 0, 255)]
            );
        } catch (\Throwable $e) { /* Duplikat o.ae. — trotzdem weiterleiten */ }

        // Autoresponder-Webhook (best effort, 4s Timeout)
        if (!empty($page->webhook_url) && preg_match('#^https?://#i', (string)$page->webhook_url)) {
            $this->fireWebhook((string)$page->webhook_url, [
                'name'      => $name,
                'email'     => $email,
                'page_id'   => (int)$page->id,
                'page_slug' => (string)$page->slug,
                'funnel_id' => $page->funnel_id !== null ? (int)$page->funnel_id : null,
                'source'    => 'glulando-builder',
            ]);
        }

        // Redirect-Ziel bestimmen
        $target = trim((string)($page->optin_redirect_url ?? ''));
        if ($target === '' && $page->funnel_id !== null && $page->funnel_step !== null) {
            $next = $this->db->queryOne(
                "SELECT slug FROM builder_pages
                  WHERE webapp_id = ? AND funnel_id = ? AND funnel_step = ? LIMIT 1",
                [$wid, (int)$page->funnel_id, (int)$page->funnel_step + 1]
            );
            if ($next) $target = '/p/' . $next->slug;
        }
        if ($target === '' || !preg_match('#^(https?://|/)#i', $target)) {
            $target = $back . '?optin=ok';
        }

        $this->redirect($target);
    }

    private function redirect(string $to): void
    {
        header('Location: ' . $to, true, 303);
        echo '';
    }

    private function fireWebhook(string $url, array $payload): void
    {
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 4,
                CURLOPT_CONNECTTIMEOUT => 3,
            ]);
            curl_exec($ch);
            curl_close($ch);
        } catch (\Throwable $e) { /* ignore */ }
    }

    // ------------------------------------------------ ADMIN: LIST
    public function list(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Keine Community', 400); return; }

        $pageId = (int)($_GET['page_id'] ?? 0);
        $where  = 'l.webapp_id = ?';
        $args   = [$wid];
        if ($pageId > 0) { $where .= ' AND l.page_id = ?'; $args[] = $pageId; }

        $rows = $this->db->query(
            "SELECT l.id, l.name, l.email, l.page_id, l.created_at, p.title AS page_title
               FROM builder_leads l
          LEFT JOIN builder_pages p ON p.id = l.page_id
              WHERE {$where}
           ORDER BY l.created_at DESC
              LIMIT 200",
            $args
        );
        $cnt = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM builder_leads l WHERE {$where}", $args
        );

        Response::success([
            'total' => (int)($cnt->c ?? 0),
            'leads' => array_map(fn($r) => [
                'id'         => (int)$r->id,
                'name'       => $r->name,
                'email'      => $r->email,
                'page_id'    => (int)$r->page_id,
                'page_title' => $r->page_title,
                'created_at' => $r->created_at,
            ], $rows),
        ]);
    }

    // ------------------------------------------------ ADMIN: CSV EXPORT
    public function export(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Keine Community', 400); return; }

        $pageId = (int)($_GET['page_id'] ?? 0);
        $where  = 'l.webapp_id = ?';
        $args   = [$wid];
        if ($pageId > 0) { $where .= ' AND l.page_id = ?'; $args[] = $pageId; }

        $rows = $this->db->query(
            "SELECT l.name, l.email, l.created_at, p.title AS page_title
               FROM builder_leads l
          LEFT JOIN builder_pages p ON p.id = l.page_id
              WHERE {$where}
           ORDER BY l.created_at DESC
              LIMIT 10000",
            $args
        );

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="leads.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM fuer Excel
        fputcsv($out, ['Name', 'E-Mail', 'Seite', 'Datum'], ';');
        foreach ($rows as $r) {
            fputcsv($out, [(string)$r->name, (string)$r->email,
                (string)$r->page_title, (string)$r->created_at], ';');
        }
        fclose($out);
    }
}
