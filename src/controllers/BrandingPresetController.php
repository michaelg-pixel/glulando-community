<?php
/**
 * glulando.de — Branding Preset Controller v1.0
 * Design-Presets speichern, laden, wechseln, loeschen
 * Max 10 Presets pro Community
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BrandingPresetController
{
    private Database $db;

    private array $designFields = [
        'logo_url','favicon_url','primary_color','secondary_color','accent_color',
        'font_family','dark_mode','login_bg_url','welcome_message','onboarding_text',
        'sender_name','reply_to_email','powered_by_visible','custom_css',
        'footer_links','social_links',
        'push_banner_enabled','push_banner_title','push_banner_text',
        'push_banner_btn_text','push_banner_btn_emoji','push_banner_bg_color',
        'push_banner_text_color','push_banner_btn_color','push_banner_btn_text_color',
        'push_banner_image_url','push_banner_icon'
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/branding/presets */
    public function list(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $rows = $this->db->query(
            "SELECT id, name, is_active, created_at FROM branding_presets WHERE webapp_id = ? ORDER BY is_active DESC, created_at DESC",
            [$wid]
        );
        Response::success(['presets' => $rows]);
    }

    /** POST /admin/branding/presets — aktuelles Design als Preset speichern */
    public function save(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $name = mb_substr(trim($data['name'] ?? ''), 0, 100);
        if ($name === '') {
            Response::error('Name ist erforderlich.', 422);
            return;
        }

        // Max 10 Presets
        $count = $this->db->query(
            "SELECT COUNT(*) as cnt FROM branding_presets WHERE webapp_id = ?", [$wid]
        );
        if (($count[0]->cnt ?? 0) >= 10) {
            Response::error('Maximum 10 Design-Presets erreicht.', 422);
            return;
        }

        // Aktuelles Design aus webapps lesen
        $cols = implode(',', $this->designFields);
        $row = $this->db->query("SELECT {$cols} FROM webapps WHERE id = ?", [$wid]);
        if (empty($row)) {
            Response::error('WebApp nicht gefunden.', 404);
            return;
        }

        $snapshot = (array) $row[0];
        // JSON-Felder als echte Objekte speichern
        foreach (['footer_links', 'social_links'] as $jf) {
            if (is_string($snapshot[$jf])) {
                $snapshot[$jf] = json_decode($snapshot[$jf], true);
            }
        }

        $id = $this->db->insert(
            "INSERT INTO branding_presets (webapp_id, name, preset_data, is_active) VALUES (?, ?, ?, 0)",
            [$wid, $name, json_encode($snapshot, JSON_UNESCAPED_UNICODE)]
        );

        Response::success(['id' => $id, 'name' => $name, 'message' => 'Design-Preset gespeichert.']);
    }

    /** POST /admin/branding/presets/{id}/activate — Preset laden und anwenden */
    public function activate(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $presetId = (int) ($params['id'] ?? 0);
        if (!$presetId) {
            Response::error('Preset-ID fehlt.', 422);
            return;
        }

        $row = $this->db->query(
            "SELECT id, preset_data FROM branding_presets WHERE id = ? AND webapp_id = ?",
            [$presetId, $wid]
        );
        if (empty($row)) {
            Response::error('Preset nicht gefunden.', 404);
            return;
        }

        $snapshot = json_decode($row[0]->preset_data, true);
        if (empty($snapshot)) {
            Response::error('Preset-Daten ungueltig.', 422);
            return;
        }

        // Design-Felder auf webapps anwenden
        $sets = [];
        $vals = [];
        foreach ($this->designFields as $field) {
            if (!array_key_exists($field, $snapshot)) continue;
            $val = $snapshot[$field];
            // JSON-Felder wieder als String speichern
            if (in_array($field, ['footer_links', 'social_links']) && is_array($val)) {
                $val = json_encode($val, JSON_UNESCAPED_UNICODE);
            }
            $sets[] = "{$field} = ?";
            $vals[] = $val;
        }

        if (empty($sets)) {
            Response::error('Keine Design-Daten im Preset.', 422);
            return;
        }

        $vals[] = $wid;
        $this->db->execute(
            "UPDATE webapps SET " . implode(', ', $sets) . " WHERE id = ?",
            $vals
        );

        // is_active Flags aktualisieren
        $this->db->execute("UPDATE branding_presets SET is_active = 0 WHERE webapp_id = ?", [$wid]);
        $this->db->execute("UPDATE branding_presets SET is_active = 1 WHERE id = ? AND webapp_id = ?", [$presetId, $wid]);

        Response::success(['message' => 'Design-Preset aktiviert.']);
    }

    /** DELETE /admin/branding/presets/{id} */
    public function delete(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $presetId = (int) ($params['id'] ?? 0);
        if (!$presetId) {
            Response::error('Preset-ID fehlt.', 422);
            return;
        }

        $this->db->execute(
            "DELETE FROM branding_presets WHERE id = ? AND webapp_id = ?",
            [$presetId, $wid]
        );

        Response::success(['message' => 'Preset geloescht.']);
    }

    /** PUT /admin/branding/presets/{id} — Preset ueberschreiben mit aktuellem Design */
    public function overwrite(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $presetId = (int) ($params['id'] ?? 0);
        if (!$presetId) {
            Response::error('Preset-ID fehlt.', 422);
            return;
        }

        $exists = $this->db->query(
            "SELECT id FROM branding_presets WHERE id = ? AND webapp_id = ?",
            [$presetId, $wid]
        );
        if (empty($exists)) {
            Response::error('Preset nicht gefunden.', 404);
            return;
        }

        $cols = implode(',', $this->designFields);
        $row = $this->db->query("SELECT {$cols} FROM webapps WHERE id = ?", [$wid]);
        $snapshot = (array) $row[0];
        foreach (['footer_links', 'social_links'] as $jf) {
            if (is_string($snapshot[$jf])) {
                $snapshot[$jf] = json_decode($snapshot[$jf], true);
            }
        }

        $this->db->execute(
            "UPDATE branding_presets SET preset_data = ? WHERE id = ? AND webapp_id = ?",
            [json_encode($snapshot, JSON_UNESCAPED_UNICODE), $presetId, $wid]
        );

        Response::success(['message' => 'Preset aktualisiert.']);
    }
}
