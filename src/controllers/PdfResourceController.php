<?php
/**
 * glulando.de — PDF Resource Controller v2.5
 * v2.5 (2026-08-18): view() protokolliert jeden Abruf ueber
 *      ResourceDownloadLogger. Bisher war nicht messbar, ob ein Freebie
 *      ueberhaupt abgeholt wird — link_count zaehlt nur Verlinkungen.
 *      Der Aufruf steht NACH der 404-Pruefung und VOR der Auslieferung,
 *      wirft nie und laeuft auch fuer die HTML-Variante.
 * v2.4 (2026-06-16): auth() respektiert aktiven Community-Switcher-Kontext.
 *      Vorher nahm auth() immer die *erste* aktive WebApp des Tenants -> beim
 *      Community-Wechsel (TenantMiddleware setzt $GLOBALS['webapp_id'] aus
 *      users.active_webapp_id) folgten die Ressourcen nicht und zeigten die
 *      Stamm-Community. Jetzt wie AdminCourseController::wid(): aktiver Kontext
 *      zuerst, alter Tenant-JOIN nur als Fallback.
 * v2.3 (2026-05-22): adminGenerate() — Default-count 5 -> 3 (= UI-Default;
 *      verhindert dass bei fehlendem count-Body 5 statt 3 erstellt werden).
 *      + ignore_user_abort(true) + set_time_limit(300): Langlaeufer (1 KI-Call
 *      je Resource) laeuft auch bei Client-Timeout (Cloudflare 100s) sauber
 *      durch -> alle angeforderten Resources werden fertig.
 * v2.2 (2026-05-21): + deleteResource() — Admin loescht Resource (Datei + Zeile,
 *      Path-Traversal-geschuetzt, verwaiste Perks aufgeraeumt, Cache geleert).
 * v2.1 (2026-05-21): + upload() — manueller PDF-Upload durch Admin. Speichert
 *      unter public/uploads/resources/{wid}/ (von view()/download() erlaubt),
 *      legt pdf_resources-Zeile an (is_public=1, ai_generated=0). Danach
 *      AntiHallucinationGuard-Cache leeren, damit KI die Resource kennt.
 * v2.0 (2026-05-19): + publicList() / view() / adminGenerate() — Community-weite
 *      Resources (is_public=1) zugaenglich fuer alle Member. KI-Generierung
 *      via ResourceLibraryService (kein Halluzinations-Risiko mehr).
 * v1.0: Erste Version (perk-gated Downloads via user_perks).
 *
 * Endpoints:
 *  GET    /api/v1/pdf-resources/my       — meine perk-freigeschalteten PDFs
 *  GET    /api/v1/pdf-resources/{id}/download — Download (Perk-Gated)
 *  GET    /api/v1/resources              — public list (is_public=1) fuer Member
 *  GET    /resources/{id}                — printbare HTML/PDF-Seite (auth optional)
 *  POST   /api/v1/admin/resources/generate — Admin: KI generiert N Resources
 *  POST   /api/v1/admin/resources/upload   — Admin: PDF manuell hochladen
 *  DELETE /api/v1/admin/resources/{id}     — Admin: Resource loeschen
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ResourceLibraryService;
use Glulando\Services\AntiHallucinationGuard;
use Glulando\Services\ResourceDownloadLogger;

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
     *
     * v2.5: Jeder Abruf wird gezaehlt (ResourceDownloadLogger). Bewusst nach der
     * 404-Pruefung — sonst zaehlten tote IDs mit — und vor der Auslieferung, weil
     * readfile() den Puffer beendet.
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

        ResourceDownloadLogger::log((int)$r->id, (int)$r->webapp_id);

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
                header('Cache-Control: private, no-store');
                readfile($abs);
                return;
            }
        }

        // Sonst: HTML-Seite servieren (mit Auto-Print-Option)
        if (!$r->content_html) { http_response_code(410); echo 'Inhalt nicht verfuegbar.'; return; }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store');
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

        ResourceDownloadLogger::log((int)$pdf->id, (int)$webapp->id);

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

        // v2.3: Langlaeufer absichern — 1 KI-Call je Resource kann zusammen mehr
        // als das Cloudflare-100s-Limit dauern. Bei Client-Disconnect soll die
        // Generierung trotzdem sauber durchlaufen (Frontend pollt das Ergebnis).
        @ignore_user_abort(true);
        @set_time_limit(300);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $count = max(1, min(10, (int)($input['count'] ?? 3)));   // v2.3: Default 3 = UI-Default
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

    /**
     * POST /api/v1/admin/resources/upload — Admin laedt eine PDF manuell hoch.
     * Multipart: file (PDF, max 20 MB), title?, description?
     * Speicherort public/uploads/resources/{wid}/ — wird von view()/download()
     * akzeptiert. file_path wird projekt-root-relativ gespeichert.
     */
    public function upload(array $params = []): void
    {
        [$user, $webapp] = $this->auth();
        $role = strtolower((string)($user->role ?? ''));
        if (!in_array($role, ['admin','superadmin'], true)) Response::error('Forbidden', 403);

        if (empty($_FILES['file']) || (int)($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::error('Keine Datei.', 422);
        }
        $file = $_FILES['file'];

        // Validierung: max 20 MB, Endung .pdf UND PDF-Magic-Bytes (%PDF)
        if ((int)$file['size'] > 20 * 1024 * 1024) Response::error('Datei zu gross (max. 20 MB).', 422);
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        $head = '';
        $fh = @fopen((string)$file['tmp_name'], 'rb');
        if ($fh) { $head = (string)fread($fh, 5); fclose($fh); }
        if ($ext !== 'pdf' || strpos($head, '%PDF') !== 0) Response::error('Nur PDF-Dateien erlaubt.', 422);

        $title = trim((string)($_POST['title'] ?? ''));
        if ($title === '') $title = preg_replace('/\.[a-z0-9]+$/i', '', (string)$file['name']);
        $title = mb_substr($title !== '' ? $title : 'Ressource', 0, 255);
        $descRaw = trim((string)($_POST['description'] ?? ''));
        $desc = $descRaw !== '' ? mb_substr($descRaw, 0, 1000) : null;

        // Zielverzeichnis: public/uploads/resources/{wid}
        $docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
        if ($docRoot === '') $docRoot = (string)(realpath(__DIR__ . '/../../public') ?: '');
        $wid = (int)$webapp->id;
        $dir = $docRoot . '/uploads/resources/' . $wid;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) Response::error('Speicher nicht verfuegbar.', 500);

        $filename = 'res_' . time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
        $target = $dir . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $target)) Response::error('Speichern fehlgeschlagen.', 500);

        // file_path projekt-root-relativ ableiten (robust ggue. DocRoot-Layout)
        $projectRoot = realpath(__DIR__ . '/../../');
        $absTarget   = realpath($target);
        $filePath = ($projectRoot && $absTarget && strpos($absTarget, $projectRoot) === 0)
            ? ltrim(substr($absTarget, strlen($projectRoot)), '/\\')
            : ('public/uploads/resources/' . $wid . '/' . $filename);

        $id = $this->db->insert(
            "INSERT INTO pdf_resources (webapp_id, title, description, file_path, file_size, status, is_public, ai_generated, icon, created_at)
             VALUES (?,?,?,?,?,'active',1,0,?,NOW())",
            [$wid, $title, $desc, $filePath, (int)$file['size'], "\u{1F4C4}"]
        );
        AntiHallucinationGuard::clearCache($wid);
        Response::success(['id' => (int)$id, 'title' => $title], 'Hochgeladen.');
    }

    /** DELETE /api/v1/admin/resources/{id} — Admin loescht eine Resource. */
    public function deleteResource(array $params = []): void
    {
        [$user, $webapp] = $this->auth();
        $role = strtolower((string)($user->role ?? ''));
        if (!in_array($role, ['admin','superadmin'], true)) Response::error('Forbidden', 403);

        $id = (int)($params['id'] ?? 0);
        if (!$id) Response::error('ID fehlt.', 422);

        $r = $this->db->queryOne(
            "SELECT id, file_path FROM pdf_resources WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$id, $webapp->id]
        );
        if (!$r) Response::error('Resource nicht gefunden.', 404);

        // Physische Datei loeschen — nur innerhalb erlaubter Verzeichnisse (Path-Traversal-Schutz)
        if (!empty($r->file_path)) {
            $projectRoot = realpath(__DIR__ . '/../../');
            $abs = $projectRoot ? realpath($projectRoot . '/' . ltrim((string)$r->file_path, '/')) : false;
            if ($abs && $projectRoot) {
                $allowed = array_values(array_filter([
                    realpath($projectRoot . '/storage/pdfs'),
                    realpath($projectRoot . '/public/uploads/pdfs'),
                    realpath($projectRoot . '/public/uploads/resources'),
                ]));
                foreach ($allowed as $base) {
                    if (strpos($abs, $base . DIRECTORY_SEPARATOR) === 0) { @unlink($abs); break; }
                }
            }
        }

        $this->db->execute("DELETE FROM pdf_resources WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        // Verwaiste Perks der alten perk-gated Logik aufraeumen (best effort)
        try {
            $this->db->execute(
                "DELETE FROM user_perks WHERE webapp_id = ? AND perk_type = 'pdf_unlock' AND perk_value = ?",
                [$webapp->id, (string)$id]
            );
        } catch (\Throwable $e) { /* ignore */ }
        AntiHallucinationGuard::clearCache($webapp->id);
        Response::success(['deleted' => $id], 'Geloescht.');
    }

    /**
     * v2.4: Aktiven Community-Switcher-Kontext respektieren (wie AdminCourseController).
     * Beim Wechsel zwischen Communities setzt die TenantMiddleware $GLOBALS['webapp_id']
     * aus users.active_webapp_id (Admin-Override). Vorher nahm auth() immer die *erste*
     * aktive WebApp des Tenants -> Ressourcen folgten dem Switch nicht.
     */
    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }

        $activeWid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($activeWid > 0) {
            $webapp = $this->db->queryOne(
                "SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active' LIMIT 1",
                [$activeWid]
            );
            if ($webapp) return [$user, $webapp];
        }

        // Fallback: alte Logik (erste aktive WebApp des Tenants).
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }
}
