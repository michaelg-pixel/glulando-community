<?php
/**
 * glulando.de — RAG Controller v2.0
 * v2.0: + importImage (Screenshots/Bilder via Vision-Analyse ins RAG)
 * Admin-Endpoints für Wissensdatenbank-Verwaltung.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\RagService;

class RagController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function stats(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId(); $rag = new RagService();
            $stats = $rag->getStats($wid); $stats['limits'] = $this->getRagLimits($wid);
            $this->json(['success' => true, 'data' => $stats]);
        } catch (\Exception $e) { $this->error($e->getMessage()); }
    }

    public function listSources(mixed $params = []): void
    {
        try { $this->json(['success' => true, 'data' => (new RagService())->getSources($this->getWebappId(), $_GET['status'] ?? '')]); }
        catch (\Exception $e) { $this->error($e->getMessage()); }
    }

    public function importText(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId(); $this->checkRagLimits($wid);
            $input = $this->getJsonInput();
            if (empty($input['title'])) { $this->error('Titel ist erforderlich', 422); return; }
            if (empty($input['text']) || mb_strlen($input['text']) < 50) { $this->error('Text muss mind. 50 Zeichen lang sein', 422); return; }
            $rag = new RagService(); $sourceId = $rag->ingestText($wid, $input['title'], $input['text']);
            $this->json(['success' => true, 'message' => 'Text importiert', 'data' => $rag->getSource($wid, $sourceId)], 201);
        } catch (\RuntimeException $e) { $this->error($e->getMessage(), 400); }
        catch (\Exception $e) { $this->error('Import fehlgeschlagen: ' . $e->getMessage()); }
    }

    public function importPdf(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId(); $this->checkRagLimits($wid);
            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) { $this->error('Keine PDF-Datei', 422); return; }
            $file = $_FILES['file'];
            if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'pdf') { $this->error('Nur PDF erlaubt', 422); return; }
            if ($file['size'] > 50 * 1024 * 1024) { $this->error('Max. 50 MB', 422); return; }
            $title = $_POST['title'] ?? pathinfo($file['name'], PATHINFO_FILENAME);
            $dir = __DIR__ . '/../../storage/rag/pdf/' . $wid; if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fp = $dir . '/' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $file['name']);
            if (!move_uploaded_file($file['tmp_name'], $fp)) { $this->error('Datei konnte nicht gespeichert werden'); return; }
            $rag = new RagService(); $sourceId = $rag->ingestPdf($wid, $title, $fp);
            $this->json(['success' => true, 'message' => 'PDF importiert', 'data' => $rag->getSource($wid, $sourceId)], 201);
        } catch (\RuntimeException $e) { $this->error($e->getMessage(), 400); }
        catch (\Exception $e) { $this->error('PDF-Import fehlgeschlagen: ' . $e->getMessage()); }
    }

    public function importYouTube(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId(); $this->checkRagLimits($wid); $input = $this->getJsonInput();
            if (empty($input['url']) || !preg_match('/^https?:\/\/(www\.)?(youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/shorts\/)/', $input['url'])) { $this->error('Ung\u{00fc}ltige YouTube-URL', 422); return; }
            $rag = new RagService(); $sourceId = $rag->ingestYouTube($wid, $input['url'], $input['title'] ?? '');
            $this->json(['success' => true, 'message' => 'YouTube-Video wird verarbeitet', 'data' => $rag->getSource($wid, $sourceId)], 201);
        } catch (\RuntimeException $e) { $this->error($e->getMessage(), 400); }
        catch (\Exception $e) { $this->error('YouTube-Import fehlgeschlagen: ' . $e->getMessage()); }
    }

    public function importUrl(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId(); $this->checkRagLimits($wid); $input = $this->getJsonInput();
            if (empty($input['url']) || !filter_var($input['url'], FILTER_VALIDATE_URL)) { $this->error('Ung\u{00fc}ltige URL', 422); return; }
            $rag = new RagService(); $sourceId = $rag->ingestUrl($wid, $input['url'], $input['title'] ?? '');
            $this->json(['success' => true, 'message' => 'URL importiert', 'data' => $rag->getSource($wid, $sourceId)], 201);
        } catch (\RuntimeException $e) { $this->error($e->getMessage(), 400); }
        catch (\Exception $e) { $this->error('URL-Import fehlgeschlagen: ' . $e->getMessage()); }
    }

    /**
     * v2.0: Screenshot/Bild ins RAG importieren
     * POST /admin/rag/import-image
     * Body: {base64: "...", media_type: "image/png", title: "...", purpose: "salespage_example|course_slide|..."}
     * Oder: multipart/form-data mit file + title + purpose
     */
    public function importImage(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId();
            $this->checkRagLimits($wid);

            $bridge = new \Glulando\Services\RagVisionBridge();

            // Variante 1: File-Upload
            if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['file'];
                $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
                $mime = mime_content_type($file['tmp_name']) ?: $file['type'];
                if (!in_array($mime, $allowed)) { $this->error('Nur Bilder erlaubt (JPG, PNG, WebP)', 422); return; }
                if ($file['size'] > 20 * 1024 * 1024) { $this->error('Max. 20 MB', 422); return; }

                $base64 = base64_encode(file_get_contents($file['tmp_name']));
                $title = $_POST['title'] ?? pathinfo($file['name'], PATHINFO_FILENAME);
                $purpose = $_POST['purpose'] ?? 'general';

                $sourceId = $bridge->ingestImage($wid, $base64, $mime, $title, $purpose);
                $rag = new RagService();
                $this->json(['success' => true, 'message' => 'Bild analysiert und importiert', 'data' => $rag->getSource($wid, $sourceId)], 201);
                return;
            }

            // Variante 2: JSON mit Base64
            $input = $this->getJsonInput();
            if (empty($input['base64'])) { $this->error('base64 oder Datei-Upload erforderlich', 422); return; }

            $mediaType = $input['media_type'] ?? 'image/png';
            $title = $input['title'] ?? '';
            $purpose = $input['purpose'] ?? 'general';

            $sourceId = $bridge->ingestImage($wid, $input['base64'], $mediaType, $title, $purpose);
            $rag = new RagService();
            $this->json(['success' => true, 'message' => 'Bild analysiert und importiert', 'data' => $rag->getSource($wid, $sourceId)], 201);

        } catch (\RuntimeException $e) { $this->error($e->getMessage(), 400); }
        catch (\Exception $e) { $this->error('Bild-Import fehlgeschlagen: ' . $e->getMessage()); }
    }

    /**
     * v2.0: Bild von URL ins RAG importieren
     * POST /admin/rag/import-image-url
     * Body: {url: "https://...", title: "...", purpose: "salespage_example"}
     */
    public function importImageUrl(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId(); $this->checkRagLimits($wid); $input = $this->getJsonInput();
            if (empty($input['url'])) { $this->error('URL erforderlich', 422); return; }

            $bridge = new \Glulando\Services\RagVisionBridge();
            $sourceId = $bridge->ingestImageUrl($wid, $input['url'], $input['title'] ?? '', $input['purpose'] ?? 'general');
            $rag = new RagService();
            $this->json(['success' => true, 'message' => 'Bild-URL analysiert und importiert', 'data' => $rag->getSource($wid, $sourceId)], 201);
        } catch (\RuntimeException $e) { $this->error($e->getMessage(), 400); }
        catch (\Exception $e) { $this->error('Bild-URL-Import fehlgeschlagen: ' . $e->getMessage()); }
    }

    public function deleteSource(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId(); $sid = $this->extractId($params); if (!$sid) { $this->error('ID fehlt', 422); return; }
            $rag = new RagService(); $src = $rag->getSource($wid, $sid); if (!$src) { $this->error('Nicht gefunden', 404); return; }
            $rag->deleteSource($wid, $sid); $this->json(['success' => true, 'message' => "'{$src->title}' gel\u{00f6}scht"]);
        } catch (\Exception $e) { $this->error('L\u{00f6}schen fehlgeschlagen: ' . $e->getMessage()); }
    }

    public function reindexSource(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId(); $sid = $this->extractId($params); if (!$sid) { $this->error('ID fehlt', 422); return; }
            $rag = new RagService();
            if (!$rag->reindexSource($wid, $sid)) { $this->error('Nicht gefunden', 404); return; }
            $this->json(['success' => true, 'message' => 'Neu indexiert', 'data' => $rag->getSource($wid, $sid)]);
        } catch (\Exception $e) { $this->error('Fehler: ' . $e->getMessage()); }
    }

    public function getSettings(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId(); $rag = new RagService(); $s = $rag->getRagSettings($wid);
            if (!$s) $s = (object)['rag_enabled'=>true,'top_k'=>5,'similarity_threshold'=>0.70,'chunk_size'=>500,'chunk_overlap'=>50,'max_sources'=>100];
            $this->json(['success' => true, 'data' => $s]);
        } catch (\Exception $e) { $this->error($e->getMessage()); }
    }

    public function updateSettings(mixed $params = []): void
    {
        try {
            $wid = $this->getWebappId(); $rag = new RagService(); $rag->updateRagSettings($wid, $this->getJsonInput());
            $this->json(['success' => true, 'message' => 'Gespeichert', 'data' => $rag->getRagSettings($wid)]);
        } catch (\Exception $e) { $this->error($e->getMessage()); }
    }

    private function checkRagLimits(int $wid): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user && ($user->role ?? '') === 'superadmin') return;
        $l = $this->getRagLimits($wid);
        if (!$l['rag_enabled']) throw new \RuntimeException('RAG nicht in deinem Plan.');
        if ($l['current_sources'] >= $l['max_sources']) throw new \RuntimeException("Limit erreicht ({$l['current_sources']}/{$l['max_sources']}).");
    }

    private function getRagLimits(int $wid): array
    {
        $planMap = ['starter'=>'b2b_starter','pro'=>'b2b_pro','business'=>'b2b_business','enterprise'=>'b2b_enterprise'];
        $wa = $this->db->queryOne("SELECT billing_plan FROM webapps WHERE id = ?", [$wid]);
        $pk = $planMap[$wa->billing_plan ?? 'starter'] ?? 'b2b_starter';
        $plan = $this->db->queryOne("SELECT features, plan_key FROM subscription_plans WHERE plan_key = ? LIMIT 1", [$pk]);
        $f = $plan ? json_decode($plan->features, true) : [];
        $usage = $this->db->queryOne("SELECT COUNT(*) as cnt FROM knowledge_sources WHERE webapp_id = ? AND status IN ('active','processing','pending')", [$wid]);
        return ['rag_enabled'=>(bool)($f['rag_knowledge']??true), 'max_sources'=>(int)($f['rag_max_sources']??100), 'current_sources'=>(int)($usage->cnt??0), 'plan'=>$plan->plan_key??($wa->billing_plan??'starter')];
    }

    private function extractId(mixed $p): int { return is_array($p) ? (int)($p['id']??0) : (int)$p; }

    private function getWebappId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null; if (!$user) throw new \RuntimeException('Nicht autorisiert');
        if (isset($GLOBALS['webapp_id'])) return (int)$GLOBALS['webapp_id'];
        $wa = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$user->sub]);
        if (!$wa) throw new \RuntimeException('Keine WebApp'); return (int)$wa->id;
    }

    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
    private function json(array $d, int $c = 200): void { http_response_code($c); header('Content-Type: application/json'); echo json_encode($d, JSON_UNESCAPED_UNICODE); }
    private function error(string $m, int $c = 500): void { $this->json(['success' => false, 'message' => $m], $c); }
}
