<?php
/**
 * glulando.de — File Upload Controller v2.1
 * Lokaler Upload für Logos, Thumbnails, Medien, Sprachnachrichten.
 * 
 * Endpunkte:
 * - POST /admin/upload/image   → Bild hochladen (Logo, Thumbnail)
 * - POST /admin/upload/media   → Video/Audio (größere Dateien)
 * - POST /upload/voice          → Sprachnachricht (Base64 → Datei)
 * - GET  /uploads/{webapp_id}/{filename} → Datei ausliefern
 *
 * Max Upload: Images 5MB, Media 500MB, Voice 10MB
 * Erlaubte Formate: jpg, png, gif, webp, svg | mp4, webm, mp3 | webm, ogg, wav
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class UploadController
{
    private Database $db;

    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
    private const MEDIA_TYPES = ['video/mp4', 'video/webm', 'audio/mpeg', 'audio/mp3'];
    private const MAX_IMAGE_SIZE = 5 * 1024 * 1024;    // 5 MB
    private const MAX_MEDIA_SIZE = 500 * 1024 * 1024;  // 500 MB
    private const MAX_VOICE_SIZE = 10 * 1024 * 1024;   // 10 MB

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /api/v1/upload/voice
     * JSON Body: { audio_base64: "data:audio/webm;base64,...", ticket_id?: 123 }
     * Speichert Sprachnachricht auf dem Server-Dateisystem.
     * Gibt die URL zurück die in media_url gespeichert werden kann.
     */
    public function uploadVoice(): void
    {
        $userId = $GLOBALS['user_id'] ?? null;
        if (!$userId) {
            Response::error('Nicht autorisiert.', 401);
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true);
        $audioBase64 = $data['audio_base64'] ?? '';
        $ticketId    = (int) ($data['ticket_id'] ?? 0);
        $purpose     = $data['purpose'] ?? 'support';

        if (empty($audioBase64)) {
            Response::error('Keine Audio-Daten gesendet.', 422);
            return;
        }

        // Base64 Data-URL parsen: "data:audio/webm;base64,GkXfo59..."
        $parts = explode(',', $audioBase64, 2);
        if (count($parts) !== 2) {
            Response::error('Ungültiges Audio-Format. Erwartet: data:audio/...;base64,...', 422);
            return;
        }

        $rawData = base64_decode($parts[1], true);
        if ($rawData === false) {
            Response::error('Base64-Dekodierung fehlgeschlagen.', 422);
            return;
        }

        // Größe prüfen
        $size = strlen($rawData);
        if ($size > self::MAX_VOICE_SIZE) {
            Response::error('Sprachnachricht zu groß. Max 10 MB.', 422);
            return;
        }
        if ($size < 100) {
            Response::error('Sprachnachricht zu kurz.', 422);
            return;
        }

        // MIME-Type aus Header extrahieren
        $mimeMatch = [];
        preg_match('/data:(audio\/[a-z0-9]+);/', $parts[0], $mimeMatch);
        $mimeType = $mimeMatch[1] ?? 'audio/webm';

        // Extension bestimmen
        $extMap = [
            'audio/webm' => 'webm',
            'audio/ogg'  => 'ogg',
            'audio/wav'  => 'wav',
            'audio/mpeg' => 'mp3',
            'audio/mp3'  => 'mp3',
            'audio/mp4'  => 'm4a',
        ];
        $ext = $extMap[$mimeType] ?? 'webm';

        // Upload-Verzeichnis erstellen
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/voice';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // Sicherer Dateiname
        $filename = sprintf(
            'voice_%s_%d_%s.%s',
            $purpose,
            $ticketId ?: $userId,
            time() . '_' . bin2hex(random_bytes(4)),
            $ext
        );

        $targetPath = "{$uploadDir}/{$filename}";

        // Datei schreiben
        $written = file_put_contents($targetPath, $rawData);
        if ($written === false) {
            Response::error('Datei konnte nicht gespeichert werden.', 500);
            return;
        }

        $url = "/uploads/voice/{$filename}";

        Response::success([
            'url'      => $url,
            'filename' => $filename,
            'size'     => $size,
            'type'     => $mimeType,
            'duration_estimate' => max(1, (int) round($size / 16000)),
        ]);
    }

    /**
     * POST /api/v1/admin/upload/image
     * Multipart: file (required), purpose (optional: logo|thumbnail|avatar)
     */
    public function uploadImage(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        if (empty($_FILES['file'])) {
            Response::error('Keine Datei hochgeladen.', 422);
        }

        $file = $_FILES['file'];
        $purpose = $_POST['purpose'] ?? 'general';

        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::error('Upload-Fehler: ' . $this->uploadErrorMsg($file['error']), 422);
        }
        if ($file['size'] > self::MAX_IMAGE_SIZE) {
            Response::error('Datei zu groß. Max 5 MB für Bilder.', 422);
        }
        if (!in_array($file['type'], self::IMAGE_TYPES)) {
            Response::error('Nur JPG, PNG, GIF, WebP, SVG erlaubt.', 422);
        }

        $result = $this->storeFile($file, $webapp->id, $purpose);
        Response::success($result, 'Bild hochgeladen.');
    }

    /**
     * POST /api/v1/admin/upload/media
     * Multipart: file (required), purpose (optional: course_video|webinar|vsl)
     */
    public function uploadMedia(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        if (empty($_FILES['file'])) {
            Response::error('Keine Datei hochgeladen.', 422);
        }

        $file = $_FILES['file'];
        $purpose = $_POST['purpose'] ?? 'media';

        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::error('Upload-Fehler: ' . $this->uploadErrorMsg($file['error']), 422);
        }
        if ($file['size'] > self::MAX_MEDIA_SIZE) {
            Response::error('Datei zu groß. Max 500 MB.', 422);
        }

        $allTypes = array_merge(self::IMAGE_TYPES, self::MEDIA_TYPES);
        if (!in_array($file['type'], $allTypes)) {
            Response::error('Nur MP4, WebM, MP3, JPG, PNG erlaubt.', 422);
        }

        $result = $this->storeFile($file, $webapp->id, $purpose);
        Response::success($result, 'Datei hochgeladen.');
    }

    private function storeFile(array $file, int $webappId, string $purpose): array
    {
        $bunnyKey = $this->getBunnyKey($webappId);

        if ($bunnyKey) {
            return $this->uploadToBunny($file, $webappId, $purpose, $bunnyKey);
        }

        return $this->uploadLocal($file, $webappId, $purpose);
    }

    private function uploadLocal(array $file, int $webappId, string $purpose): array
    {
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$webappId}";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $ext = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $ext));
        $filename = $purpose . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;

        $targetPath = "{$uploadDir}/{$filename}";

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            Response::error('Datei konnte nicht gespeichert werden.', 500);
        }

        $url = "/uploads/{$webappId}/{$filename}";

        return [
            'url'      => $url,
            'filename' => $filename,
            'size'     => $file['size'],
            'type'     => $file['type'],
            'storage'  => 'local',
        ];
    }

    private function uploadToBunny(array $file, int $webappId, string $purpose, object $bunnyConfig): array
    {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = $purpose . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $remotePath = "webapp-{$webappId}/{$filename}";

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => "https://storage.bunnycdn.com/{$bunnyConfig->library_id}/{$remotePath}",
            CURLOPT_PUT            => true,
            CURLOPT_INFILE         => fopen($file['tmp_name'], 'r'),
            CURLOPT_INFILESIZE     => $file['size'],
            CURLOPT_HTTPHEADER     => [
                "AccessKey: {$bunnyConfig->api_key}",
                "Content-Type: application/octet-stream",
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 120,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode >= 400) {
            error_log("Bunny Upload failed (HTTP {$httpCode}), falling back to local");
            return $this->uploadLocal($file, $webappId, $purpose);
        }

        $cdnUrl = rtrim($bunnyConfig->cdn_url, '/') . "/{$remotePath}";

        return [
            'url'      => $cdnUrl,
            'filename' => $filename,
            'size'     => $file['size'],
            'type'     => $file['type'],
            'storage'  => 'bunny',
        ];
    }

    private function getBunnyKey(int $webappId): ?object
    {
        $config = $this->db->queryOne(
            "SELECT bunny_api_key, bunny_library_id, bunny_cdn_url
             FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );

        if ($config && !empty($config->bunny_api_key) && !empty($config->bunny_library_id)) {
            return (object) [
                'api_key'    => $config->bunny_api_key,
                'library_id' => $config->bunny_library_id,
                'cdn_url'    => $config->bunny_cdn_url ?: "https://{$config->bunny_library_id}.b-cdn.net",
            ];
        }
        return null;
    }

    private function uploadErrorMsg(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE   => 'Datei überschreitet server-seitige Maximalgröße.',
            UPLOAD_ERR_FORM_SIZE  => 'Datei überschreitet Formular-Maximalgröße.',
            UPLOAD_ERR_PARTIAL    => 'Datei nur teilweise hochgeladen.',
            UPLOAD_ERR_NO_FILE    => 'Keine Datei gesendet.',
            UPLOAD_ERR_NO_TMP_DIR => 'Kein temporäres Verzeichnis.',
            UPLOAD_ERR_CANT_WRITE => 'Datei konnte nicht geschrieben werden.',
            default               => "Unbekannter Fehler (Code {$code}).",
        };
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w
             JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }
}
