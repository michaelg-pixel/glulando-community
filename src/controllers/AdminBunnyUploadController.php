<?php
/**
 * glulando.de — Admin Bunny Video Upload Controller v1.2
 *
 * Ermoeglicht Admins, Kurs-Videos direkt aus dem Lektion-Formular zu ihrem
 * Bunny-Stream hochzuladen — ohne Umweg ueber das Bunny-Dashboard.
 *
 * Architektur (TUS Direct Upload, Browser -> Bunny):
 *  1) Admin waehlt Datei -> Frontend ruft POST /admin/bunny/create-video
 *  2) Hier: Wir legen via Bunny Stream API ein leeres Video an und signieren
 *     die TUS-Auth-Signatur. API-Key bleibt serverseitig (sicher).
 *  3) Frontend laedt die Datei per TUS DIREKT zu Bunny (kein Server-Proxy,
 *     keine PHP-Limits, GB-Dateien moeglich) und bekommt Fortschritt.
 *  4) Frontend traegt die fertige Embed-URL in die Lektion ein.
 *
 * Bunny TUS-Signatur:
 *   SHA256( library_id + api_key + expiration_time + video_guid )
 *
 * Der Bunny-Key + library_id kommen aus webapp_api_integrations (Provider
 * 'bunny') via IntegrationKeyHelper — inkl. Owner-/Platform-Fallback.
 *
 * v1.2: Faire Quota — Upload-Gate via VideoQuotaService (HART, 100 Videos/
 *       Tenant). Schuetzt geteilte Platform-Bunny-Library vor Missbrauch.
 *       webapp_id=1 ausgenommen.
 * v1.1: Tenant-Aufloesung primaer ueber owner_user_id (Admins sind Tenant-
 *       Owner), Membership nur als Fallback.
 *
 * Route (Admin, Auth): POST /api/v1/admin/bunny/create-video
 *   Body: { "title": "Lektion 1" }
 *   -> { library_id, video_guid, signature, expiration_time, embed_url, tus_endpoint }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\IntegrationKeyHelper;
use Glulando\Services\VideoQuotaService;

class AdminBunnyUploadController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /api/v1/admin/bunny/create-video */
    public function createVideo(): void
    {
        $user = $this->auth();
        $webappId = $this->resolveWebappId($user);
        if ($webappId <= 0) { Response::error('Kein Tenant-Kontext.', 422); return; }

        // Faire Quota: hartes Video-Limit pro Tenant (webapp_id=1 ausgenommen).
        if (!VideoQuotaService::canUpload($webappId)) {
            Response::error(VideoQuotaService::uploadDeniedMessage($webappId), 403);
            return;
        }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $title = trim((string)($input['title'] ?? ''));
        if ($title === '') { $title = 'Video ' . gmdate('Y-m-d H:i'); }
        if (mb_strlen($title) > 255) { $title = mb_substr($title, 0, 255); }

        // Bunny-Zugang holen (entschluesselt, inkl. Fallback-Logik).
        $apiKey = IntegrationKeyHelper::getKeySafe('bunny', $webappId);
        $config = IntegrationKeyHelper::getConfig('bunny', $webappId);
        $libraryId = trim((string)($config['library_id'] ?? ''));

        if ($apiKey === '' || $libraryId === '') {
            Response::error('Bunny ist nicht konfiguriert. Bitte unter Integrationen einrichten.', 422);
            return;
        }

        // 1) Leeres Video bei Bunny anlegen -> liefert video GUID.
        $createUrl = "https://video.bunnycdn.com/library/{$libraryId}/videos";
        $ch = curl_init($createUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_POSTFIELDS => json_encode(['title' => $title]),
            CURLOPT_HTTPHEADER => [
                'AccessKey: ' . $apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($code < 200 || $code >= 300) {
            error_log("[AdminBunnyUpload] create video failed HTTP {$code}: " . substr((string)$resp, 0, 300) . ' ' . $curlErr);
            Response::error('Bunny-Video konnte nicht angelegt werden (HTTP ' . $code . ').', 502);
            return;
        }

        $data = json_decode((string)$resp, true);
        $videoGuid = $data['guid'] ?? null;
        if (!$videoGuid) {
            error_log('[AdminBunnyUpload] no guid in response: ' . substr((string)$resp, 0, 300));
            Response::error('Bunny lieferte keine Video-ID.', 502);
            return;
        }

        // 2) TUS-Signatur erzeugen. Gueltig fuer 24h (genug fuer grosse Uploads).
        $expiration = time() + 86400;
        $signature = hash('sha256', $libraryId . $apiKey . $expiration . $videoGuid);

        // 3) Fertige Embed-URL fuer den Player (member-course-player.js versteht beide Formen).
        $embedUrl = "https://iframe.mediadelivery.net/embed/{$libraryId}/{$videoGuid}";

        Response::success([
            'library_id'      => $libraryId,
            'video_guid'      => $videoGuid,
            'signature'       => $signature,
            'expiration_time' => $expiration,
            'tus_endpoint'    => 'https://video.bunnycdn.com/tusupload',
            'embed_url'       => $embedUrl,
        ]);
    }

    /**
     * Tenant des eingeloggten Admins ermitteln.
     * Primaer: Admin ist Owner eines Tenants -> dessen aktive Webapp.
     * Fallback: Token-Webapp oder juengste Community-Mitgliedschaft.
     */
    private function resolveWebappId(object $user): int
    {
        if (!empty($user->webapp_id)) { return (int)$user->webapp_id; }

        // Owner-Weg (Admins sind Tenant-Owner).
        $row = $this->db->queryOne(
            "SELECT w.id AS webapp_id
             FROM tenants t
             JOIN webapps w ON w.tenant_id = t.id
             WHERE t.owner_user_id = ? AND w.status = 'active'
             ORDER BY w.id ASC LIMIT 1",
            [(int)$user->sub]
        );
        if ($row && (int)$row->webapp_id > 0) { return (int)$row->webapp_id; }

        // Fallback: Mitgliedschaft.
        $row = $this->db->queryOne(
            "SELECT webapp_id FROM user_community_memberships
             WHERE user_id = ? ORDER BY joined_at DESC LIMIT 1",
            [(int)$user->sub]
        );
        return $row ? (int)$row->webapp_id : 0;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
