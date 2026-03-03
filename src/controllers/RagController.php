<?php
/**
 * glulando.de — RAG Controller
 * Admin-Endpoints für Wissensdatenbank-Verwaltung.
 * 
 * UPDATE 03.03.2026: Plan-basierte RAG-Limits (max_sources pro Plan)
 * FIX 03.03.2026: getRagLimits nutzt webapps.billing_plan statt tenant_subscriptions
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
            $webappId = $this->getWebappId();
            $rag = new RagService();
            $stats = $rag->getStats($webappId);
            $limits = $this->getRagLimits($webappId);
            $stats['limits'] = $limits;
            $this->json(['success' => true, 'data' => $stats]);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
    }

    public function listSources(mixed $params = []): void
    {
        try {
            $webappId = $this->getWebappId();
            $rag = new RagService();
            $this->json(['success' => true, 'data' => $rag->getSources($webappId, $_GET['status'] ?? '')]);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
    }

    public function importText(mixed $params = []): void
    {
        try {
            $webappId = $this->getWebappId();
            $this->checkRagLimits($webappId);
            $input = $this->getJsonInput();
            if (empty($input['title'])) { $this->error('Titel ist erforderlich', 422); return; }
            if (empty($input['text'])) { $this->error('Text ist erforderlich', 422); return; }
            if (mb_strlen($input['text']) < 50) { $this->error('Text muss mindestens 50 Zeichen lang sein', 422); return; }

            $rag = new RagService();
            $sourceId = $rag->ingestText($webappId, $input['title'], $input['text']);
            $this->json(['success' => true, 'message' => 'Text importiert und indexiert', 'data' => $rag->getSource($webappId, $sourceId)], 201);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage(), 400);
        } catch (\Exception $e) {
            error_log("RagController importText Error: " . $e->getMessage());
            $this->error('Import fehlgeschlagen: ' . $e->getMessage());
        }
    }

    public function importPdf(mixed $params = []): void
    {
        try {
            $webappId = $this->getWebappId();
            $this->checkRagLimits($webappId);
            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) { $this->error('Keine PDF-Datei hochgeladen', 422); return; }

            $file = $_FILES['file'];
            if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'pdf') { $this->error('Nur PDF-Dateien erlaubt', 422); return; }
            if ($file['size'] > 50 * 1024 * 1024) { $this->error('PDF darf max. 50 MB groß sein', 422); return; }

            $title = $_POST['title'] ?? pathinfo($file['name'], PATHINFO_FILENAME);
            $uploadDir = __DIR__ . '/../../storage/rag/pdf/' . $webappId;
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $fileName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $file['name']);
            $filePath = $uploadDir . '/' . $fileName;
            if (!move_uploaded_file($file['tmp_name'], $filePath)) { $this->error('Datei konnte nicht gespeichert werden'); return; }

            $rag = new RagService();
            $sourceId = $rag->ingestPdf($webappId, $title, $filePath);
            $this->json(['success' => true, 'message' => 'PDF importiert und indexiert', 'data' => $rag->getSource($webappId, $sourceId)], 201);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage(), 400);
        } catch (\Exception $e) {
            error_log("RagController importPdf Error: " . $e->getMessage());
            $this->error('PDF-Import fehlgeschlagen: ' . $e->getMessage());
        }
    }

    public function importYouTube(mixed $params = []): void
    {
        try {
            $webappId = $this->getWebappId();
            $this->checkRagLimits($webappId);
            $input = $this->getJsonInput();
            if (empty($input['url'])) { $this->error('YouTube-URL ist erforderlich', 422); return; }
            if (!preg_match('/^https?:\/\/(www\.)?(youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/shorts\/)/', $input['url'])) {
                $this->error('Ungültige YouTube-URL', 422); return;
            }

            $rag = new RagService();
            $sourceId = $rag->ingestYouTube($webappId, $input['url'], $input['title'] ?? '');
            $this->json(['success' => true, 'message' => 'YouTube-Video wird verarbeitet', 'data' => $rag->getSource($webappId, $sourceId)], 201);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage(), 400);
        } catch (\Exception $e) {
            error_log("RagController importYouTube Error: " . $e->getMessage());
            $this->error('YouTube-Import fehlgeschlagen: ' . $e->getMessage());
        }
    }

    public function importUrl(mixed $params = []): void
    {
        try {
            $webappId = $this->getWebappId();
            $this->checkRagLimits($webappId);
            $input = $this->getJsonInput();
            if (empty($input['url'])) { $this->error('URL ist erforderlich', 422); return; }
            if (!filter_var($input['url'], FILTER_VALIDATE_URL)) { $this->error('Ungültige URL', 422); return; }

            $rag = new RagService();
            $sourceId = $rag->ingestUrl($webappId, $input['url'], $input['title'] ?? '');
            $this->json(['success' => true, 'message' => 'URL importiert und indexiert', 'data' => $rag->getSource($webappId, $sourceId)], 201);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage(), 400);
        } catch (\Exception $e) {
            error_log("RagController importUrl Error: " . $e->getMessage());
            $this->error('URL-Import fehlgeschlagen: ' . $e->getMessage());
        }
    }

    public function deleteSource(mixed $params = []): void
    {
        try {
            $webappId = $this->getWebappId();
            $sourceId = $this->extractId($params);
            if (!$sourceId) { $this->error('Source-ID fehlt', 422); return; }

            $rag = new RagService();
            $source = $rag->getSource($webappId, $sourceId);
            if (!$source) { $this->error('Quelle nicht gefunden', 404); return; }

            $rag->deleteSource($webappId, $sourceId);
            $this->json(['success' => true, 'message' => "Quelle '{$source->title}' gelöscht"]);
        } catch (\Exception $e) {
            $this->error('Löschen fehlgeschlagen: ' . $e->getMessage());
        }
    }

    public function reindexSource(mixed $params = []): void
    {
        try {
            $webappId = $this->getWebappId();
            $sourceId = $this->extractId($params);
            if (!$sourceId) { $this->error('Source-ID fehlt', 422); return; }

            $rag = new RagService();
            if (!$rag->reindexSource($webappId, $sourceId)) { $this->error('Quelle nicht gefunden oder kein Rohtext vorhanden', 404); return; }
            $this->json(['success' => true, 'message' => 'Quelle neu indexiert', 'data' => $rag->getSource($webappId, $sourceId)]);
        } catch (\Exception $e) {
            $this->error('Neu-Indexierung fehlgeschlagen: ' . $e->getMessage());
        }
    }

    public function getSettings(mixed $params = []): void
    {
        try {
            $webappId = $this->getWebappId();
            $rag = new RagService();
            $settings = $rag->getRagSettings($webappId);
            if (!$settings) {
                $settings = (object)['rag_enabled' => true, 'top_k' => 5, 'similarity_threshold' => 0.70, 'chunk_size' => 500, 'chunk_overlap' => 50, 'max_sources' => 100];
            }
            $this->json(['success' => true, 'data' => $settings]);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
    }

    public function updateSettings(mixed $params = []): void
    {
        try {
            $webappId = $this->getWebappId();
            $rag = new RagService();
            $rag->updateRagSettings($webappId, $this->getJsonInput());
            $this->json(['success' => true, 'message' => 'Einstellungen gespeichert', 'data' => $rag->getRagSettings($webappId)]);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // PLAN-BASIERTE RAG-LIMITS
    // ═══════════════════════════════════════════════════════════

    private function checkRagLimits(int $webappId): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user && ($user->role ?? '') === 'superadmin') return;

        $limits = $this->getRagLimits($webappId);

        if (!$limits['rag_enabled']) {
            throw new \RuntimeException('Wissensdatenbank ist in deinem Plan nicht enthalten. Upgrade auf Pro oder höher.');
        }

        if ($limits['current_sources'] >= $limits['max_sources']) {
            throw new \RuntimeException("Quellen-Limit erreicht ({$limits['current_sources']}/{$limits['max_sources']}). Lösche bestehende Quellen oder upgrade deinen Plan.");
        }
    }

    private function getRagLimits(int $webappId): array
    {
        // Plan-Mapping: webapps.billing_plan → subscription_plans.plan_key
        $planMap = [
            'starter' => 'b2b_starter',
            'pro' => 'b2b_pro',
            'business' => 'b2b_business',
            'enterprise' => 'b2b_enterprise',
        ];

        $webapp = $this->db->queryOne("SELECT billing_plan FROM webapps WHERE id = ?", [$webappId]);
        $billingPlan = $webapp->billing_plan ?? 'starter';
        $planKey = $planMap[$billingPlan] ?? 'b2b_starter';

        $plan = $this->db->queryOne(
            "SELECT features, plan_key FROM subscription_plans WHERE plan_key = ? LIMIT 1",
            [$planKey]
        );

        $features = $plan ? json_decode($plan->features, true) : [];
        $ragEnabled = $features['rag_knowledge'] ?? true;
        $maxSources = $features['rag_max_sources'] ?? 100;

        $usage = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM knowledge_sources WHERE webapp_id = ? AND status IN ('active','processing','pending')",
            [$webappId]
        );

        return [
            'rag_enabled' => (bool)$ragEnabled,
            'max_sources' => (int)$maxSources,
            'current_sources' => (int)($usage->cnt ?? 0),
            'plan' => $plan->plan_key ?? $billingPlan,
        ];
    }

    // ═══════════════════════════════════════════════════════════
    // HELPER
    // ═══════════════════════════════════════════════════════════

    private function extractId(mixed $params): int
    {
        if (is_array($params)) return (int)($params['id'] ?? 0);
        return (int)$params;
    }

    private function getWebappId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) throw new \RuntimeException('Nicht autorisiert');

        // SuperAdmin: webapp_id aus GLOBALS (gesetzt von TenantMiddleware) oder Fallback
        if (isset($GLOBALS['webapp_id'])) {
            return (int)$GLOBALS['webapp_id'];
        }

        $webapp = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) throw new \RuntimeException('Keine aktive WebApp gefunden');
        return (int) $webapp->id;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }

    private function json(array $data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    private function error(string $message, int $code = 500): void
    {
        $this->json(['success' => false, 'message' => $message], $code);
    }
}
