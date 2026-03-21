<?php
/**
 * glulando.de — Bubble Config Controller v2
 * v2: + Admin settings (get/update/upload avatar)
 * v1: Member-facing config endpoint
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BubbleConfigController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /bubble/config — Member-facing */
    public function getConfig(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $w = $this->db->queryOne(
            "SELECT name, agent_avatar_url, bubble_coach_name, primary_color FROM webapps WHERE id = ?",
            [$wid]
        );

        if (!$w) { Response::error('WebApp nicht gefunden.', 404); return; }

        Response::success([
            'coach_name'    => $w->bubble_coach_name ?: $w->name ?: 'KI-Coach',
            'avatar_url'    => $w->agent_avatar_url,
            'primary_color' => $w->primary_color ?: '#6366f1',
        ]);
    }

    /** GET /admin/bubble/settings — Admin settings page data */
    public function getSettings(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $w = $this->db->queryOne(
            "SELECT name, agent_avatar_url, bubble_coach_name, primary_color, accent_color FROM webapps WHERE id = ?",
            [$wid]
        );

        if (!$w) { Response::error('WebApp nicht gefunden.', 404); return; }

        Response::success([
            'coach_name'    => $w->bubble_coach_name ?: '',
            'avatar_url'    => $w->agent_avatar_url ?: '',
            'bubble_color'  => $w->primary_color ?: '#6366f1',
            'webapp_name'   => $w->name ?: '',
        ]);
    }

    /** PATCH /admin/bubble/settings — Update bubble settings */
    public function updateSettings(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $updates = [];
        $vals = [];

        if (isset($body['coach_name'])) {
            $name = trim(substr($body['coach_name'], 0, 100));
            $updates[] = 'bubble_coach_name = ?';
            $vals[] = $name ?: null;
        }

        if (isset($body['bubble_color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $body['bubble_color'])) {
            $updates[] = 'primary_color = ?';
            $vals[] = $body['bubble_color'];
        }

        if (empty($updates)) {
            Response::error('Keine Aenderungen.', 400);
            return;
        }

        $vals[] = $wid;
        $this->db->execute(
            "UPDATE webapps SET " . implode(', ', $updates) . " WHERE id = ?",
            $vals
        );

        Response::success(['message' => 'Bubble-Einstellungen gespeichert.']);
    }

    /** POST /admin/bubble/avatar — Upload bubble avatar */
    public function uploadAvatar(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        if (empty($_FILES['file'])) {
            Response::error('Keine Datei.', 400);
            return;
        }

        $file = $_FILES['file'];
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file['type'], $allowed)) {
            Response::error('Nur JPG, PNG, GIF, WebP erlaubt.', 400);
            return;
        }

        if ($file['size'] > 2 * 1024 * 1024) {
            Response::error('Max 2 MB.', 400);
            return;
        }

        $ext = match($file['type']) {
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
            default      => 'jpg',
        };

        $dir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/avatars';
        if (!is_dir($dir)) mkdir($dir, 0755, true);

        $fname = 'bubble-' . $wid . '-' . time() . '.' . $ext;
        $path = $dir . '/' . $fname;

        if (!move_uploaded_file($file['tmp_name'], $path)) {
            Response::error('Upload fehlgeschlagen.', 500);
            return;
        }

        $url = '/uploads/avatars/' . $fname;
        $this->db->execute(
            "UPDATE webapps SET agent_avatar_url = ? WHERE id = ?",
            [$url, $wid]
        );

        Response::success(['avatar_url' => $url]);
    }

    /** DELETE /admin/bubble/avatar — Remove avatar */
    public function removeAvatar(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $w = $this->db->queryOne("SELECT agent_avatar_url FROM webapps WHERE id = ?", [$wid]);
        if ($w && $w->agent_avatar_url) {
            $file = $_SERVER['DOCUMENT_ROOT'] . $w->agent_avatar_url;
            if (file_exists($file)) @unlink($file);
        }

        $this->db->execute("UPDATE webapps SET agent_avatar_url = NULL WHERE id = ?", [$wid]);
        Response::success(['message' => 'Avatar entfernt.']);
    }
}
