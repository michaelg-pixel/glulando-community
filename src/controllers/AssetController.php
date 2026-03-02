<?php
/**
 * AssetController — Asset-Delivery-Center
 * Mediathek für KI-generierte Asset-Pakete
 * 
 * Member: Pakete ansehen, downloaden, löschen
 * Admin:  Alle Pakete verwalten
 * Agent:  Pakete erstellen, Assets hinzufügen, finalisieren
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AssetController
{
    // =========================================
    // MEMBER ENDPOINTS
    // =========================================

    /**
     * GET /api/v1/assets
     * Liste aller Asset-Pakete des eingeloggten Users
     * Query: ?platform=pinterest&type=social_media_pack&status=completed&page=1&limit=20
     */
    public function index(): void
    {
        $user = $GLOBALS['auth_user'];
        $db = Database::getInstance();

        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $where = ['ap.webapp_id = ? AND ap.user_id = ?'];
        $params = [$user->webapp_id, $user->id];

        if (!empty($_GET['platform'])) {
            $where[] = 'ap.platform = ?';
            $params[] = $_GET['platform'];
        }
        if (!empty($_GET['type'])) {
            $where[] = 'ap.package_type = ?';
            $params[] = $_GET['type'];
        }
        if (!empty($_GET['status'])) {
            $where[] = 'ap.status = ?';
            $params[] = $_GET['status'];
        }

        $whereStr = implode(' AND ', $where);

        $total = $db->query(
            "SELECT COUNT(*) as cnt FROM asset_packages ap WHERE {$whereStr}",
            $params
        )[0]->cnt;

        $params[] = $limit;
        $params[] = $offset;

        $packages = $db->query(
            "SELECT ap.*, 
                    (SELECT COUNT(*) FROM asset_items ai WHERE ai.package_id = ap.id) as asset_count,
                    (SELECT COUNT(*) FROM asset_instructions ins WHERE ins.package_id = ap.id) as instruction_count
             FROM asset_packages ap 
             WHERE {$whereStr}
             ORDER BY ap.created_at DESC
             LIMIT ? OFFSET ?",
            $params
        );

        Response::success([
            'packages' => $packages,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => (int)$total,
                'pages' => ceil($total / $limit)
            ]
        ]);
    }

    /**
     * GET /api/v1/assets/{id}
     * Paket-Detail mit allen Items und Anleitungen
     */
    public function show(int $id): void
    {
        $user = $GLOBALS['auth_user'];
        $db = Database::getInstance();

        $package = $db->query(
            "SELECT * FROM asset_packages WHERE id = ? AND webapp_id = ? AND user_id = ?",
            [$id, $user->webapp_id, $user->id]
        );

        if (empty($package)) {
            Response::error('Paket nicht gefunden', 404);
            return;
        }

        $package = $package[0];

        $items = $db->query(
            "SELECT * FROM asset_items WHERE package_id = ? ORDER BY sort_order ASC, id ASC",
            [$id]
        );

        $instructions = $db->query(
            "SELECT * FROM asset_instructions WHERE package_id = ? ORDER BY sort_order ASC",
            [$id]
        );

        $package->items = $items;
        $package->instructions = $instructions;

        // Metadaten parsen
        if ($package->metadata) {
            $package->metadata = json_decode($package->metadata);
        }
        foreach ($items as &$item) {
            if ($item->tags) $item->tags = json_decode($item->tags);
            if ($item->metadata) $item->metadata = json_decode($item->metadata);
        }

        Response::success(['package' => $package]);
    }

    /**
     * GET /api/v1/assets/{id}/download
     * Redirect zum ZIP-Download
     */
    public function download(int $id): void
    {
        $user = $GLOBALS['auth_user'];
        $db = Database::getInstance();

        $package = $db->query(
            "SELECT zip_url, status FROM asset_packages 
             WHERE id = ? AND webapp_id = ? AND user_id = ?",
            [$id, $user->webapp_id, $user->id]
        );

        if (empty($package)) {
            Response::error('Paket nicht gefunden', 404);
            return;
        }

        if ($package[0]->status !== 'completed') {
            Response::error('Paket wird noch erstellt', 409);
            return;
        }

        if (empty($package[0]->zip_url)) {
            Response::error('ZIP noch nicht verfügbar', 404);
            return;
        }

        Response::success(['download_url' => $package[0]->zip_url]);
    }

    /**
     * GET /api/v1/assets/{id}/items/{itemId}
     * Einzelnes Asset — Download-URL
     */
    public function downloadItem(int $id, int $itemId): void
    {
        $user = $GLOBALS['auth_user'];
        $db = Database::getInstance();

        $item = $db->query(
            "SELECT ai.file_url, ai.file_name FROM asset_items ai
             JOIN asset_packages ap ON ap.id = ai.package_id
             WHERE ai.id = ? AND ai.package_id = ? AND ap.user_id = ?",
            [$itemId, $id, $user->id]
        );

        if (empty($item)) {
            Response::error('Asset nicht gefunden', 404);
            return;
        }

        Response::success([
            'download_url' => $item[0]->file_url,
            'file_name' => $item[0]->file_name
        ]);
    }

    /**
     * GET /api/v1/assets/stats
     * Statistiken: Anzahl Pakete, Speicherverbrauch, Credits
     */
    public function stats(): void
    {
        $user = $GLOBALS['auth_user'];
        $db = Database::getInstance();

        $stats = $db->query(
            "SELECT 
                COUNT(*) as total_packages,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_packages,
                SUM(CASE WHEN status = 'generating' THEN 1 ELSE 0 END) as generating_packages,
                SUM(credits_used) as total_credits_used,
                SUM(zip_size_bytes) as total_storage_bytes
             FROM asset_packages 
             WHERE webapp_id = ? AND user_id = ?",
            [$user->webapp_id, $user->id]
        )[0];

        $itemStats = $db->query(
            "SELECT 
                COUNT(*) as total_items,
                SUM(file_size_bytes) as total_file_size,
                SUM(CASE WHEN file_type = 'image' THEN 1 ELSE 0 END) as images,
                SUM(CASE WHEN file_type = 'video' THEN 1 ELSE 0 END) as videos,
                SUM(CASE WHEN file_type = 'document' THEN 1 ELSE 0 END) as documents,
                SUM(CASE WHEN file_type = 'audio' THEN 1 ELSE 0 END) as audio_files
             FROM asset_items 
             WHERE webapp_id = ? AND user_id = ?",
            [$user->webapp_id, $user->id]
        )[0];

        $byPlatform = $db->query(
            "SELECT platform, COUNT(*) as count, SUM(total_assets) as assets
             FROM asset_packages 
             WHERE webapp_id = ? AND user_id = ? AND platform IS NOT NULL
             GROUP BY platform ORDER BY count DESC",
            [$user->webapp_id, $user->id]
        );

        Response::success([
            'packages' => $stats,
            'items' => $itemStats,
            'by_platform' => $byPlatform,
            'storage_limit_bytes' => 5368709120 // 5 GB default
        ]);
    }

    /**
     * DELETE /api/v1/assets/{id}
     * Paket löschen (cascade löscht Items + Instructions)
     */
    public function delete(int $id): void
    {
        $user = $GLOBALS['auth_user'];
        $db = Database::getInstance();

        $package = $db->query(
            "SELECT id FROM asset_packages WHERE id = ? AND webapp_id = ? AND user_id = ?",
            [$id, $user->webapp_id, $user->id]
        );

        if (empty($package)) {
            Response::error('Paket nicht gefunden', 404);
            return;
        }

        // TODO: Dateien auf Bunny.net löschen (async Job)

        $db->query("DELETE FROM asset_packages WHERE id = ?", [$id]);

        Response::success(['message' => 'Paket gelöscht']);
    }

    // =========================================
    // ADMIN ENDPOINTS
    // =========================================

    /**
     * GET /api/v1/admin/assets
     * Alle Pakete der WebApp (Admin-Übersicht)
     */
    public function adminIndex(): void
    {
        $user = $GLOBALS['auth_user'];
        $db = Database::getInstance();

        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $where = ['ap.webapp_id = ?'];
        $params = [$user->webapp_id];

        if (!empty($_GET['user_id'])) {
            $where[] = 'ap.user_id = ?';
            $params[] = (int)$_GET['user_id'];
        }
        if (!empty($_GET['platform'])) {
            $where[] = 'ap.platform = ?';
            $params[] = $_GET['platform'];
        }
        if (!empty($_GET['status'])) {
            $where[] = 'ap.status = ?';
            $params[] = $_GET['status'];
        }

        $whereStr = implode(' AND ', $where);

        $total = $db->query(
            "SELECT COUNT(*) as cnt FROM asset_packages ap WHERE {$whereStr}",
            $params
        )[0]->cnt;

        $params[] = $limit;
        $params[] = $offset;

        $packages = $db->query(
            "SELECT ap.*, u.name as user_name, u.email as user_email,
                    (SELECT COUNT(*) FROM asset_items ai WHERE ai.package_id = ap.id) as asset_count
             FROM asset_packages ap 
             LEFT JOIN users u ON u.id = ap.user_id
             WHERE {$whereStr}
             ORDER BY ap.created_at DESC
             LIMIT ? OFFSET ?",
            $params
        );

        Response::success([
            'packages' => $packages,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => (int)$total,
                'pages' => ceil($total / $limit)
            ]
        ]);
    }

    /**
     * GET /api/v1/admin/assets/stats
     * Plattform-weite Statistiken
     */
    public function adminStats(): void
    {
        $user = $GLOBALS['auth_user'];
        $db = Database::getInstance();

        $stats = $db->query(
            "SELECT 
                COUNT(*) as total_packages,
                COUNT(DISTINCT user_id) as unique_users,
                SUM(total_assets) as total_assets,
                SUM(credits_used) as total_credits,
                SUM(zip_size_bytes) as total_storage
             FROM asset_packages WHERE webapp_id = ?",
            [$user->webapp_id]
        )[0];

        $byType = $db->query(
            "SELECT package_type, COUNT(*) as count 
             FROM asset_packages WHERE webapp_id = ?
             GROUP BY package_type ORDER BY count DESC",
            [$user->webapp_id]
        );

        $topUsers = $db->query(
            "SELECT ap.user_id, u.name, COUNT(*) as packages, SUM(ap.credits_used) as credits
             FROM asset_packages ap
             LEFT JOIN users u ON u.id = ap.user_id
             WHERE ap.webapp_id = ?
             GROUP BY ap.user_id, u.name
             ORDER BY packages DESC LIMIT 10",
            [$user->webapp_id]
        );

        Response::success([
            'overview' => $stats,
            'by_type' => $byType,
            'top_users' => $topUsers
        ]);
    }

    /**
     * DELETE /api/v1/admin/assets/{id}
     * Admin löscht Paket eines Members
     */
    public function adminDelete(int $id): void
    {
        $user = $GLOBALS['auth_user'];
        $db = Database::getInstance();

        $package = $db->query(
            "SELECT id FROM asset_packages WHERE id = ? AND webapp_id = ?",
            [$id, $user->webapp_id]
        );

        if (empty($package)) {
            Response::error('Paket nicht gefunden', 404);
            return;
        }

        $db->query("DELETE FROM asset_packages WHERE id = ?", [$id]);

        Response::success(['message' => 'Paket gelöscht']);
    }

    // =========================================
    // KI-AGENT TOOL ENDPOINTS (intern)
    // =========================================

    /**
     * POST /api/v1/agent/assets/create-package
     * KI-Agent erstellt neues Asset-Paket
     */
    public function agentCreatePackage(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $db = Database::getInstance();

        $required = ['webapp_id', 'user_id', 'title', 'package_type'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                Response::error("Feld '{$field}' fehlt", 422);
                return;
            }
        }

        $db->query(
            "INSERT INTO asset_packages 
             (webapp_id, user_id, title, description, package_type, platform, status, total_assets, metadata)
             VALUES (?, ?, ?, ?, ?, ?, 'generating', ?, ?)",
            [
                $data['webapp_id'],
                $data['user_id'],
                $data['title'],
                $data['description'] ?? null,
                $data['package_type'],
                $data['platform'] ?? null,
                $data['total_assets'] ?? 0,
                isset($data['metadata']) ? json_encode($data['metadata']) : null
            ]
        );

        $packageId = $db->query("SELECT LAST_INSERT_ID() as id")[0]->id;

        Response::success(['package_id' => (int)$packageId], 201);
    }

    /**
     * POST /api/v1/agent/assets/{id}/add-item
     * KI-Agent fügt Asset zum Paket hinzu
     */
    public function agentAddItem(int $packageId): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $db = Database::getInstance();

        $package = $db->query("SELECT * FROM asset_packages WHERE id = ?", [$packageId]);
        if (empty($package)) {
            Response::error('Paket nicht gefunden', 404);
            return;
        }
        $pkg = $package[0];

        $required = ['file_name', 'file_type', 'file_url'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                Response::error("Feld '{$field}' fehlt", 422);
                return;
            }
        }

        $sortOrder = $db->query(
            "SELECT COALESCE(MAX(sort_order), 0) + 1 as next_sort FROM asset_items WHERE package_id = ?",
            [$packageId]
        )[0]->next_sort;

        $db->query(
            "INSERT INTO asset_items 
             (package_id, webapp_id, user_id, file_name, file_type, mime_type, 
              file_url, thumbnail_url, file_size_bytes, width_px, height_px, 
              duration_seconds, platform_format, sort_order, title, description, tags, metadata)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $packageId,
                $pkg->webapp_id,
                $pkg->user_id,
                $data['file_name'],
                $data['file_type'],
                $data['mime_type'] ?? null,
                $data['file_url'],
                $data['thumbnail_url'] ?? null,
                $data['file_size_bytes'] ?? null,
                $data['width_px'] ?? null,
                $data['height_px'] ?? null,
                $data['duration_seconds'] ?? null,
                $data['platform_format'] ?? null,
                (int)$sortOrder,
                $data['title'] ?? null,
                $data['description'] ?? null,
                isset($data['tags']) ? json_encode($data['tags']) : null,
                isset($data['metadata']) ? json_encode($data['metadata']) : null
            ]
        );

        $itemId = $db->query("SELECT LAST_INSERT_ID() as id")[0]->id;

        // Update completed_assets counter
        $db->query(
            "UPDATE asset_packages SET completed_assets = completed_assets + 1 WHERE id = ?",
            [$packageId]
        );

        Response::success(['item_id' => (int)$itemId], 201);
    }

    /**
     * POST /api/v1/agent/assets/{id}/add-instruction
     * KI-Agent fügt Anleitung zum Paket hinzu
     */
    public function agentAddInstruction(int $packageId): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $db = Database::getInstance();

        $package = $db->query("SELECT id FROM asset_packages WHERE id = ?", [$packageId]);
        if (empty($package)) {
            Response::error('Paket nicht gefunden', 404);
            return;
        }

        $required = ['instruction_type', 'title', 'content_html'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                Response::error("Feld '{$field}' fehlt", 422);
                return;
            }
        }

        $sortOrder = $db->query(
            "SELECT COALESCE(MAX(sort_order), 0) + 1 as next_sort FROM asset_instructions WHERE package_id = ?",
            [$packageId]
        )[0]->next_sort;

        $db->query(
            "INSERT INTO asset_instructions 
             (package_id, instruction_type, title, content_html, sort_order, estimated_minutes)
             VALUES (?, ?, ?, ?, ?, ?)",
            [
                $packageId,
                $data['instruction_type'],
                $data['title'],
                $data['content_html'],
                (int)$sortOrder,
                $data['estimated_minutes'] ?? null
            ]
        );

        $insId = $db->query("SELECT LAST_INSERT_ID() as id")[0]->id;

        Response::success(['instruction_id' => (int)$insId], 201);
    }

    /**
     * POST /api/v1/agent/assets/{id}/finalize
     * KI-Agent finalisiert Paket (Status → completed, ZIP-URL setzen)
     */
    public function agentFinalize(int $packageId): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $db = Database::getInstance();

        $package = $db->query("SELECT * FROM asset_packages WHERE id = ?", [$packageId]);
        if (empty($package)) {
            Response::error('Paket nicht gefunden', 404);
            return;
        }

        $itemCount = $db->query(
            "SELECT COUNT(*) as cnt FROM asset_items WHERE package_id = ?",
            [$packageId]
        )[0]->cnt;

        $totalSize = $db->query(
            "SELECT COALESCE(SUM(file_size_bytes), 0) as total FROM asset_items WHERE package_id = ?",
            [$packageId]
        )[0]->total;

        $db->query(
            "UPDATE asset_packages SET 
                status = 'completed',
                total_assets = ?,
                completed_assets = ?,
                zip_url = ?,
                zip_size_bytes = ?,
                credits_used = ?,
                updated_at = NOW()
             WHERE id = ?",
            [
                (int)$itemCount,
                (int)$itemCount,
                $data['zip_url'] ?? null,
                $data['zip_size_bytes'] ?? (int)$totalSize,
                $data['credits_used'] ?? 0,
                $packageId
            ]
        );

        // Notification an User senden
        $pkg = $package[0];
        $db->query(
            "INSERT INTO notifications (webapp_id, user_id, type, title, message, link, created_at)
             VALUES (?, ?, 'asset_ready', ?, ?, ?, NOW())",
            [
                $pkg->webapp_id,
                $pkg->user_id,
                'Asset-Paket fertig',
                "Dein Paket \"{$pkg->title}\" ist bereit zum Download!",
                "/assets/{$packageId}"
            ]
        );

        Response::success([
            'message' => 'Paket finalisiert',
            'total_assets' => (int)$itemCount,
            'total_size_bytes' => (int)$totalSize
        ]);
    }

    /**
     * GET /api/v1/agent/assets/user/{userId}
     * KI-Agent fragt Pakete eines Users ab (für Kontext)
     */
    public function agentUserPackages(int $userId): void
    {
        $data = $_GET;
        $db = Database::getInstance();

        $where = ['user_id = ?'];
        $params = [$userId];

        if (!empty($data['webapp_id'])) {
            $where[] = 'webapp_id = ?';
            $params[] = (int)$data['webapp_id'];
        }
        if (!empty($data['platform'])) {
            $where[] = 'platform = ?';
            $params[] = $data['platform'];
        }
        if (!empty($data['type'])) {
            $where[] = 'package_type = ?';
            $params[] = $data['type'];
        }

        $whereStr = implode(' AND ', $where);

        $packages = $db->query(
            "SELECT id, title, package_type, platform, status, total_assets, credits_used, created_at
             FROM asset_packages 
             WHERE {$whereStr}
             ORDER BY created_at DESC LIMIT 20",
            $params
        );

        Response::success(['packages' => $packages]);
    }
}
