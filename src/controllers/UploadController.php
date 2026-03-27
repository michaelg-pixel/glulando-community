<?php
/**
 * glulando.de — File Upload Controller v2.5
 * v2.5: + deleteAllMedia (alle Medien eines Users loeschen)
 * v2.4: + document types (PDF, DOC), + my-media endpoint, + delete media
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class UploadController
{
    private Database $db;

    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
    private const MEDIA_TYPES = ['video/mp4', 'video/webm', 'audio/mpeg', 'audio/mp3', 'audio/webm', 'audio/ogg', 'audio/mp4', 'audio/wav', 'audio/x-m4a'];
    private const DOC_TYPES = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'text/plain'];
    private const MAX_IMAGE_SIZE = 5 * 1024 * 1024;
    private const MAX_MEDIA_SIZE = 500 * 1024 * 1024;
    private const MAX_VOICE_SIZE = 10 * 1024 * 1024;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function getUserId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) return 0;
        if (is_object($u)) return (int)($u->id ?? $u->sub ?? 0);
        if (is_array($u)) return (int)($u['id'] ?? $u['sub'] ?? 0);
        return 0;
    }

    public function uploadVoice(): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht autorisiert.', 401); return; }

        $data = json_decode(file_get_contents('php://input'), true);
        $audioBase64 = $data['audio_base64'] ?? '';

        if (empty($audioBase64)) { Response::error('Keine Audio-Daten.', 422); return; }

        $parts = explode(',', $audioBase64, 2);
        if (count($parts) !== 2) { Response::error('Ungueltiges Format.', 422); return; }

        $rawData = base64_decode($parts[1], true);
        if ($rawData === false || strlen($rawData) < 100) { Response::error('Ungueltige Daten.', 422); return; }
        if (strlen($rawData) > self::MAX_VOICE_SIZE) { Response::error('Max 10 MB.', 422); return; }

        preg_match('/data:(audio\/[a-z0-9]+);/', $parts[0], $mimeMatch);
        $ext = match($mimeMatch[1] ?? '') { 'audio/ogg' => 'ogg', 'audio/wav' => 'wav', 'audio/mpeg' => 'mp3', 'audio/mp3' => 'mp3', default => 'webm' };

        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/voice';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        $filename = 'voice_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        file_put_contents("{$uploadDir}/{$filename}", $rawData);

        Response::success(['url' => "/uploads/voice/{$filename}", 'filename' => $filename, 'size' => strlen($rawData), 'type' => $mimeMatch[1] ?? 'audio/webm']);
    }

    public function uploadImage(array $params = []): void
    {
        $this->handleUpload(self::IMAGE_TYPES, self::MAX_IMAGE_SIZE, 'image');
    }

    public function uploadMedia(array $params = []): void
    {
        $allTypes = array_merge(self::IMAGE_TYPES, self::MEDIA_TYPES, self::DOC_TYPES);
        $this->handleUpload($allTypes, self::MAX_MEDIA_SIZE, 'media');
    }

    private function handleUpload(array $allowedTypes, int $maxSize, string $purpose): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht autorisiert.', 401); return; }

        $webappId = $this->getWebAppId();
        if (empty($_FILES['file'])) { Response::error('Keine Datei.', 422); return; }

        $file = $_FILES['file'];
        $type = $_POST['type'] ?? $purpose;

        if ($file['error'] !== UPLOAD_ERR_OK) { Response::error('Upload-Fehler.', 422); return; }
        if ($file['size'] > $maxSize) { Response::error('Datei zu gross.', 422); return; }

        if (!in_array($file['type'], $allowedTypes)) {
            Response::error('Format nicht erlaubt: ' . $file['type'], 422);
            return;
        }

        $result = $this->storeFile($file, $webappId, $type);

        // Save to DB for media gallery
        $mediaType = 'document';
        if (in_array($file['type'], self::IMAGE_TYPES)) $mediaType = 'image';
        elseif (str_starts_with($file['type'], 'video/')) $mediaType = 'video';
        elseif (str_starts_with($file['type'], 'audio/')) $mediaType = 'voice';

        $this->db->insert(
            "INSERT INTO user_media (user_id, webapp_id, url, type, filename, file_size, mime_type, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$userId, $webappId, $result['url'], $mediaType, $file['name'], $file['size'], $file['type']]
        );
        $result['id'] = $this->db->lastInsertId ?? 0;
        $result['media_type'] = $mediaType;

        Response::success($result, 'Hochgeladen.');
    }

    public function myMedia(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht autorisiert.', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $media = $this->db->query(
            "SELECT id, url, type, filename as name, file_size, created_at FROM user_media WHERE user_id = ? AND webapp_id = ? ORDER BY created_at DESC LIMIT 100",
            [$userId, $wid]
        );

        Response::success(['media' => $media ?: []]);
    }

    public function deleteMedia(array $params = []): void
    {
        $userId = $this->getUserId();
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt.', 422); return; }

        $m = $this->db->queryOne("SELECT id, url FROM user_media WHERE id = ? AND user_id = ?", [$id, $userId]);
        if (!$m) { Response::error('Nicht gefunden.', 404); return; }

        // Delete file if local
        if (str_starts_with($m->url, '/uploads/')) {
            $path = $_SERVER['DOCUMENT_ROOT'] . $m->url;
            if (file_exists($path)) unlink($path);
        }

        $this->db->execute("DELETE FROM user_media WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht.');
    }

    /**
     * DELETE /upload/media/all
     * Loescht alle Medien des eingeloggten Users (optional gefiltert nach type)
     */
    public function deleteAllMedia(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht autorisiert.', 401); return; }
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $type = trim($data['type'] ?? ''); // optional: 'image', 'video', 'document' — leer = alle

        // Alle betroffenen Eintraege laden (nur eigene, nur diese WebApp)
        $where = 'user_id = ? AND webapp_id = ?';
        $binds = [$userId, $wid];
        if ($type && in_array($type, ['image', 'video', 'voice', 'document'])) {
            $where .= ' AND type = ?';
            $binds[] = $type;
        }

        $rows = $this->db->query("SELECT id, url FROM user_media WHERE {$where}", $binds);

        $deleted = 0;
        foreach ($rows as $m) {
            $url = is_object($m) ? $m->url : ($m['url'] ?? '');
            $id  = is_object($m) ? $m->id  : ($m['id']  ?? 0);
            // Datei loeschen wenn lokal gespeichert
            if (str_starts_with($url, '/uploads/')) {
                $path = $_SERVER['DOCUMENT_ROOT'] . $url;
                if (file_exists($path)) unlink($path);
            }
            $this->db->execute("DELETE FROM user_media WHERE id = ?", [$id]);
            $deleted++;
        }

        Response::success(['deleted' => $deleted], $deleted . ' Medium/Medien geloescht.');
    }

    private function storeFile(array $file, int $webappId, string $purpose): array
    {
        return $this->uploadLocal($file, $webappId, $purpose);
    }

    private function uploadLocal(array $file, int $webappId, string $purpose): array
    {
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$webappId}";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        $ext = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', pathinfo($file['name'], PATHINFO_EXTENSION)));
        $filename = $purpose . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $targetPath = "{$uploadDir}/{$filename}";

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            Response::error('Speichern fehlgeschlagen.', 500);
            exit;
        }

        return ['url' => "/uploads/{$webappId}/{$filename}", 'filename' => $filename, 'size' => $file['size'], 'type' => $file['type']];
    }

    private function getWebAppId(): int
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if ($webappId) return (int) $webappId;

        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht autorisiert', 401); exit; }

        $webapp = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$userId]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp.', 404); exit; }
        return (int) $webapp->id;
    }
}
