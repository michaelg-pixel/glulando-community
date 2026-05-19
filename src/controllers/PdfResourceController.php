<?php
/**
 * glulando.de — PDF Resource Controller v2.0
 * v2.0 (2026-05-19): + publicList() / view() / adminGenerate() — Community-weite
 *      Resources (is_public=1) zugaenglich fuer alle Member. KI-Generierung
 *      via ResourceLibraryService (kein Halluzinations-Risiko mehr).
 * v1.0: Erste Version (perk-gated Downloads via user_perks).
 *
 * Endpoints:
 *  GET   /api/v1/pdf-resources/my       — meine perk-freigeschalteten PDFs
 *  GET   /api/v1/pdf-resources/{id}/download — Download (Perk-Gated)
 *  GET   /api/v1/resources              — public list (is_public=1) fuer Member
 *  GET   /resources/{id}                — printbare HTML/PDF-Seite (auth optional)
 *  POST  /api/v1/admin/resources/generate — Admin: KI generiert N Resources
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ResourceLibraryService;
use Glulando\Services\AntiHallucinationGuard;

class PdfResourceController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /api/v1/pdf-resources/my — Perk-gated User-PDFs (alte Logik). */
    public function myList(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $rows = $this->db->query(
            "SELECT pr.id, pr.title, pr.description, pr.file_size, pr.thumbnail_url, up.created_at AS unlocked_at
             FROM user_perks up
             JOIN pdf_resources pr ON pr.id = CAST(up.perk_value AS UNSIGNED)
             WHERE up.user_id = ? AND up.webapp_id = ?
               AND up.perk_type = 'pdf_unlock'
               AND up.consumed_at IS NULL
               AND pr.status = 'active'
               AND pr.webapp_id = ?
             ORDER BY up.created_at DESC",
            [$user->sub, $webapp->id, $webapp->id]
        );
        Response::success(['pdfs' => $rows]);
    }

    /** GET /api/v1/resources — Public Community-Resources fuer alle Member. */
    public function publicList(array $params = []): void
    {
        [$user, $webapp] = $this->auth();
        $rows = $this->db->query(
            "SELECT id, title, description, icon, file_size, ai_generated, created_at
             FROM pdf_resources
             WHERE webapp_id = ? AND is_public = 1 AND status = 'active'
             ORDER BY id DESC",
            [$webapp->id]
        );
        Response::success(['resources' => $rows ?: []]);
    }

    /**
     * GET /resources/{id}
     * Liefert die HTML-Print-Seite direkt aus content_html (kein Filesystem-Zugriff,
     * kein Path-Traversal-Risiko). Bei PDF (file_path endet auf .pdf): Redirect dorthin.
     */
    public function view(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $r = $this->db->queryOne(
            "SELECT id, webapp_id, title, file_path, content_html FROM pdf_resources
             WHERE id = ? AND is_public = 1 AND status = 'active' LIMIT 1",
            [$id]
        );
        if (!$r) { http_response_code(404); echo 'Resource nicht gefunden.'; return; }

        // Wenn echte PDF existiert: direkt redirecten (Browser downloaded PDF)
        if ($r->file_path && str_ends_with(strtolower((string)$r->file_path), '.pdf')) {
            $root = realpath(__DIR__ . '/../../');
            $abs = $root ? realpath($root . '/' . ltrim((string)$r->file_path, '/')) : null;
            if ($abs && is_readable($abs)) {
                $clean = preg_replace('/[^a-zA-Z0-9._-]+/', '_', (string)$r->title) . '.pdf';
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="' . $clean . '"');
                header('Content-Length: ' . filesize($abs));
                header('X-Content-Type-Options: nosniff');
                header('Cache-Control: private, max-age=3600');
                readfile($abs);
                return;
            }
        }

        // Sonst: HTML-Seite servieren (mit Auto-Print-Option)
        if (!$r->content_html) { http_response_code(410); echo 'Inhalt nicht verfuegbar.'; return; }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, max-age=3600');
        echo $r->content_html;
    }

    /** GET /api/v1/pdf-resources/{id}/download — Perk-gated Download (alte Logik). */
    public function download(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $pdfId = (int)($params['id'] ?? 0);

        $perk = $this->db->queryOne(
            "SELECT id FROM user_perks
             WHERE user_id = ? AND webapp_id = ?
               AND perk_type = 'pdf_unlock' AND perk_value = ?
               AND consumed_at IS NULL",
            [$user->sub, $webapp->id, (string)$pdfId]
        );
        if (!$perk) Response::error('Du hast diese PDF nicht freigeschaltet.', 403);

        $pdf = $this->db->queryOne(
            "SELECT id, title, file_path FROM pdf_resources WHERE id = ? AND webapp_id = ? AND status = 'active'",
            [$pdfId, $webapp->id]
        );
        if (!$pdf) Response::error('PDF nicht gefunden.', 404);
        if (!$pdf->file_path) Response::error('Datei nicht verfuegbar.', 410);

        $projectRoot = realpath(__DIR__ . '/../../');
        if (!$projectRoot) Response::error('Server-Konfiguration fehlerhaft.', 500);
        $allowedBases = array_values(array_filter([
            realpath($projectRoot . '/storage/pdfs'),
            realpath($projectRoot . '/public/uploads/pdfs'),
            realpath($projectRoot . '/public/uploads/resources'),
        ]));
        if (empty($allowedBases)) Response::error('PDF-Storage nicht konfiguriert.', 500);

        $candidate = $projectRoot . '/' . ltrim($pdf->file_path, '/');
        $abs = realpath($candidate);
        if ($abs === false || !is_readable($abs)) Response::error('Datei nicht verfuegbar.', 410);

        $insideAllowed = false;
        foreach ($allowedBases as $base) {
            if (strpos($abs, $base . DIRECTORY_SEPARATOR) === 0 || $abs === $base) { $insideAllowed = true; break; }
        }
        if (!$insideAllowed) Response::error('Ungueltiger Pfad.', 403);

        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'html'], true)) Response::error('Ungueltiger Dateityp.', 415);
        $cleanName = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $pdf->title) . '.' . $ext;

        header('Content-Type: ' . ($ext === 'pdf' ? 'application/pdf' : 'text/html; charset=utf-8'));
        header('Content-Disposition: attachment; filename="' . $cleanName . '"');
        header('Content-Length: ' . filesize($abs));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($abs);
        exit;
    }

    /** POST /api/v1/admin/resources/generate — Admin laesst KI Resources erstellen. */
    public function adminGenerate(array $params = []): void
    {
        [$user, $webapp] = $this->auth();
        $role = strtolower((string)($user->role ?? ''));
        if (!in_array($role, ['admin','superadmin'], true)) Response::error('Forbidden', 403);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $count = max(1, min(10, (int)($input['count'] ?? 5)));
        $niche = trim((string)($input['niche'] ?? ''));
        if ($niche === '') {
            $w = $this->db->queryOne("SELECT niche FROM webapps WHERE id = ?", [$webapp->id]);
            $niche = trim((string)($w->niche ?? '')) ?: 'allgemein';
        }

        $svc = new ResourceLibraryService();
        $ids = $svc->generateForNiche($webapp->id, $niche, $count);
        AntiHallucinationGuard::clearCache($webapp->id);
        Response::success(['created' => $ids, 'count' => count($ids)], count($ids) . ' Resources erstellt.');
    }

    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }
}
