<?php
/**
 * glulando.de — PDF Resource Controller
 * Member sehen ihre freigeschalteten PDFs und koennen sie herunterladen.
 *
 * PDFs werden in der pdf_resources-Tabelle vom Admin gepflegt
 * (Upload-UI fuer Admin folgt spaeter — vorerst direkt via DB-Insert).
 *
 * Endpoints:
 *  GET   /api/v1/pdf-resources/my       — meine freigeschalteten PDFs
 *  GET   /api/v1/pdf-resources/{id}/download — Download (mit ACL-Check)
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PdfResourceController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ─── Meine freigeschalteten PDFs ───────────────────────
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

    // ─── Download (ACL-Check via user_perks + Path-Traversal-Schutz) ───
    public function download(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $pdfId = (int)($params['id'] ?? 0);

        // ACL: hat User diesen PDF freigeschaltet?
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

        // Erlaubte Storage-Roots — alles ausserhalb wird abgewiesen (Path-Traversal-Schutz)
        $projectRoot = realpath(__DIR__ . '/../../');
        if (!$projectRoot) Response::error('Server-Konfiguration fehlerhaft.', 500);
        $allowedBases = [
            realpath($projectRoot . '/storage/pdfs'),
            realpath($projectRoot . '/public/uploads/pdfs'),
        ];
        $allowedBases = array_values(array_filter($allowedBases));
        if (empty($allowedBases)) Response::error('PDF-Storage nicht konfiguriert.', 500);

        // Pfad relativ zu projectRoot aufloesen
        $candidate = $projectRoot . '/' . ltrim($pdf->file_path, '/');
        $abs = realpath($candidate);
        if ($abs === false || !is_readable($abs)) {
            error_log('[PDF] Datei fehlt oder nicht lesbar: ' . $candidate);
            Response::error('Datei nicht verfuegbar.', 410);
        }

        // Path-Traversal-Schutz: aufgeloester Pfad MUSS unter einem allowedBase liegen
        $insideAllowed = false;
        foreach ($allowedBases as $base) {
            if (strpos($abs, $base . DIRECTORY_SEPARATOR) === 0 || $abs === $base) {
                $insideAllowed = true;
                break;
            }
        }
        if (!$insideAllowed) {
            error_log('[PDF] Path-Traversal-Versuch blockiert: ' . $abs);
            Response::error('Ungueltiger Pfad.', 403);
        }

        // MIME-Pruefung — nur PDF erlaubt
        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') Response::error('Ungueltiger Dateityp.', 415);

        // Sichere Filename-Bereinigung
        $cleanName = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $pdf->title) . '.pdf';

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $cleanName . '"');
        header('Content-Length: ' . filesize($abs));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($abs);
        exit;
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
