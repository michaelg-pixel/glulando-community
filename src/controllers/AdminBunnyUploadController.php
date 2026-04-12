<?php
/**
 * AdminBunnyUploadController.php v1.0
 * Admin-only: Video direkt zu Bunny.net hochladen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\BunnyService;

class AdminBunnyUploadController
{
    public function uploadVideo(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }

        $db = Database::getInstance();
        $u = $db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        if (!in_array($u->role ?? '', ['admin', 'superadmin'])) {
            Response::error('Nur Admins.', 403); return;
        }

        if (empty($_FILES['file'])) {
            Response::error('Keine Datei hochgeladen.', 400); return;
        }

        $file = $_FILES['file'];
        $maxSize = 512 * 1024 * 1024; // 512MB
        if ($file['size'] > $maxSize) {
            Response::error('Max 500 MB.', 413); return;
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['mp4', 'webm', 'mov', 'avi', 'mkv'])) {
            Response::error('Nur Video-Dateien erlaubt.', 400); return;
        }

        // WebApp ermitteln
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) {
            $w = $db->queryOne(
                "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
                [$user->sub]
            );
            $wid = $w ? (int)$w->id : 0;
        }
        if (!$wid) { Response::error('Keine aktive WebApp.', 404); return; }

        $bunny = BunnyService::fromWebApp($wid);
        if (!$bunny) {
            Response::error('Bunny.net nicht konfiguriert. Bitte unter Integrationen einrichten.', 400);
            return;
        }

        $title = pathinfo($file['name'], PATHINFO_FILENAME);
        $title = preg_replace('/[^a-zA-Z0-9\s\-_\x{00C0}-\x{024F}]/u', '', $title) ?: 'Community-Video';

        $result = $bunny->uploadFile($file['tmp_name'], $title);

        if (!$result['success']) {
            Response::error('Bunny-Upload fehlgeschlagen: ' . ($result['error'] ?? 'Unbekannt'), 500);
            return;
        }

        Response::success([
            'video_id'      => $result['video_id'],
            'embed_url'     => $result['embed_url'],
            'stream_url'    => $result['stream_url'],
            'thumbnail_url' => $result['thumbnail_url'],
            'status'        => $result['status'],
        ], 'Video wird verarbeitet...');
    }
}
