<?php
/**
 * SidebarLabelController — Admin kann Sidebar-Kategorien umbenennen
 * Speichert in webapp_settings key='sidebar_labels' als JSON
 * GET: Labels laden (auch fuer Members)
 * POST: Labels speichern (nur Admin)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SidebarLabelController
{
    private Database $db;
    private const KEY = 'sidebar_labels';

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function get(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $row = $this->db->queryOne(
            "SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = ? LIMIT 1",
            [$wid, self::KEY]
        );
        $labels = $row ? json_decode($row->setting_value, true) : [];
        Response::success(['labels' => $labels ?: new \stdClass()]);
    }

    public function save(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $labels = $data['labels'] ?? [];

        if (!is_array($labels)) {
            Response::error('Ungueltige Daten.', 422);
            return;
        }

        // Sanitize: max 20 Labels, max 30 Zeichen pro Label
        $clean = [];
        $i = 0;
        foreach ($labels as $k => $v) {
            if ($i++ >= 20) break;
            $k = preg_replace('/[^a-z0-9_]/', '', strtolower($k));
            $v = mb_substr(trim($v), 0, 30);
            if ($k && $v) $clean[$k] = $v;
        }

        $json = json_encode($clean, JSON_UNESCAPED_UNICODE);
        $exists = $this->db->queryOne(
            "SELECT id FROM webapp_settings WHERE webapp_id = ? AND setting_key = ? LIMIT 1",
            [$wid, self::KEY]
        );

        if ($exists) {
            $this->db->query(
                "UPDATE webapp_settings SET setting_value = ? WHERE id = ?",
                [$json, $exists->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO webapp_settings (webapp_id, setting_key, setting_value) VALUES (?, ?, ?)",
                [$wid, self::KEY, $json]
            );
        }

        Response::success(['labels' => $clean, 'message' => 'Labels gespeichert.']);
    }
}
