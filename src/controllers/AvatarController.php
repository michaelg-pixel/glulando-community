<?php
/**
 * glulando.de — Avatar Controller v1.1
 * v1.1 (2026-07-22): Member-Profilbild-Upload vergibt jetzt einmalig die
 *      'profile_picture'-Punkte (Onboarding-Checkliste). Idempotenz stellt
 *      GamificationService::award() ueber die is_once-Regel sicher — mehrfaches
 *      Hochladen gibt keine weiteren Punkte. Fail-silent: schlaegt die Vergabe
 *      fehl, bleibt der Upload trotzdem erfolgreich.
 * v1.0: Admin: Agent-Avatar hochladen/speichern (webapps.agent_avatar_url)
 *       Member: Profilbild hochladen (users.avatar_url)
 *       Public: Agent-Avatar fuer Chat-Rendering abrufen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\GamificationService;

class AvatarController
{
    private Database $db;
    private const MAX_SIZE = 2 * 1024 * 1024; // 2 MB
    private const ALLOWED = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ─── Admin: Agent-Avatar abrufen ────────────────────────

    public function getAgentAvatar(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $row = $this->db->queryOne(
            "SELECT agent_avatar_url FROM webapps WHERE id = ?",
            [$webappId]
        );

        Response::success([
            'agent_avatar_url' => $row->agent_avatar_url ?? null,
        ]);
    }

    // ─── Admin: Agent-Avatar URL speichern ──────────────────

    public function saveAgentAvatar(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $url = trim($data['agent_avatar_url'] ?? '');

        $this->db->execute(
            "UPDATE webapps SET agent_avatar_url = ? WHERE id = ?",
            [$url ?: null, $webappId]
        );

        Response::success([
            'agent_avatar_url' => $url ?: null,
        ], 'Agent-Avatar aktualisiert.');
    }

    // ─── Admin: Agent-Avatar Bild hochladen ─────────────────

    public function uploadAgentAvatar(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        if (empty($_FILES['file'])) {
            Response::error('Keine Datei hochgeladen.', 422);
            return;
        }

        $file = $_FILES['file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::error('Upload-Fehler.', 422);
            return;
        }
        if ($file['size'] > self::MAX_SIZE) {
            Response::error('Max 2 MB fuer Avatar.', 422);
            return;
        }
        if (!in_array($file['type'], self::ALLOWED)) {
            Response::error('Nur JPG, PNG, GIF, WebP.', 422);
            return;
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = 'agent_avatar_' . $webappId . '_' . time() . '.' . $ext;
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/avatars';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $targetPath = "{$uploadDir}/{$filename}";
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            Response::error('Speichern fehlgeschlagen.', 500);
            return;
        }

        $url = "/uploads/avatars/{$filename}";

        $this->db->execute(
            "UPDATE webapps SET agent_avatar_url = ? WHERE id = ?",
            [$url, $webappId]
        );

        Response::success([
            'agent_avatar_url' => $url,
            'filename' => $filename,
        ], 'Agent-Avatar hochgeladen.');
    }

    // ─── Member: Profilbild hochladen ───────────────────────

    public function uploadMemberAvatar(): void
    {
        $userId = $GLOBALS['auth_user']->sub ?? null;
        if (!$userId) {
            Response::error('Nicht autorisiert.', 401);
            return;
        }

        if (empty($_FILES['file'])) {
            Response::error('Keine Datei hochgeladen.', 422);
            return;
        }

        $file = $_FILES['file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::error('Upload-Fehler.', 422);
            return;
        }
        if ($file['size'] > self::MAX_SIZE) {
            Response::error('Max 2 MB fuer Avatar.', 422);
            return;
        }
        if (!in_array($file['type'], self::ALLOWED)) {
            Response::error('Nur JPG, PNG, GIF, WebP.', 422);
            return;
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = 'user_avatar_' . $userId . '_' . time() . '.' . $ext;
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/avatars';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $targetPath = "{$uploadDir}/{$filename}";
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            Response::error('Speichern fehlgeschlagen.', 500);
            return;
        }

        $url = "/uploads/avatars/{$filename}";

        $this->db->execute(
            "UPDATE users SET avatar_url = ? WHERE id = ?",
            [$url, $userId]
        );

        // v1.1: Einmalige Profilbild-Punkte vergeben (Onboarding-Checkliste).
        // is_once-Regel in gamification_earn_rules verhindert Mehrfach-Vergabe.
        // Fail-silent: Upload gilt auch als Erfolg wenn die Vergabe scheitert.
        $awarded = null;
        try {
            $webappId = $this->resolveWebappId((int)$userId);
            if ($webappId > 0) {
                $awarded = (new GamificationService())->award($webappId, (int)$userId, 'profile_picture');
            }
        } catch (\Throwable $e) {
            error_log('[AvatarController::uploadMemberAvatar] award Error: ' . $e->getMessage());
        }

        Response::success([
            'avatar_url' => $url,
            'filename' => $filename,
            'points_awarded' => $awarded['points'] ?? null,
        ], 'Profilbild hochgeladen.');
    }

    // ─── Public: Agent-Avatar fuer Chat ─────────────────────

    public function getPublicAgentAvatar(): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) {
            Response::success(['agent_avatar_url' => null]);
            return;
        }

        $row = $this->db->queryOne(
            "SELECT agent_avatar_url FROM webapps WHERE id = ?",
            [$webappId]
        );

        Response::success([
            'agent_avatar_url' => $row->agent_avatar_url ?? null,
        ]);
    }

    // ─── Helpers ────────────────────────────────────────────

    /**
     * WebApp-ID des Users ermitteln. Bevorzugt $GLOBALS['webapp_id']
     * (vom TenantMiddleware gesetzt), sonst ueber tenant_id-Join.
     */
    private function resolveWebappId(int $userId): int
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid > 0) return $wid;

        $row = $this->db->queryOne(
            "SELECT w.id FROM webapps w
             JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$userId]
        );
        return (int)($row->id ?? 0);
    }
}
