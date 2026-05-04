<?php
/**
 * glulando.de — SuperAdmin Upsell Controller v1.0
 *
 * Zentralverwaltung von Upsell-Produkt-IDs (Digistore24).
 * Aktuell: Community-Slot-Pakete (3/5/10 Slots etc.)
 * Architektur: erweiterbar fuer weitere Upsell-Typen (Premium-Avatare,
 * Extra-Storage, Voice-Clone-Add-on usw.) ueber $upsellTypes-Map.
 *
 * Storage: platform_settings.value als JSON-Map { "<product_id>": <slots> }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminUpsellController
{
    private Database $db;

    /**
     * Registry der Upsell-Typen.
     * type_key  => [ setting_key, label, unit_label, value_type, description ]
     */
    private array $upsellTypes = [
        'addon_community' => [
            'setting_key' => 'lite_addon_community_slots_map',
            'label'       => 'Community-Slot-Pakete',
            'unit_label'  => 'Slots',
            'value_type'  => 'int',
            'description' => 'Zus\u{00e4}tzliche Communities die der K\u{00e4}ufer pro Paket-Kauf in seinem Account anlegen kann. Der DS24-IPN h\u{00f6}rt auf diese Produkt-IDs.',
            'icon'        => '\u{2795}',
        ],
        // Hier sp\u{00e4}ter weitere Upsell-Typen hinzuf\u{00fc}gen, z.B.:
        // 'premium_avatars' => [
        //     'setting_key' => 'lite_premium_avatars_product_ids',
        //     'label'       => 'Premium-Avatar-Packs',
        //     ...
        // ],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/superadmin/upsells
     * Liefert alle registrierten Upsell-Typen mit aktuellen Mappings.
     */
    public function index(array $params = []): void
    {
        $out = [];
        foreach ($this->upsellTypes as $typeKey => $cfg) {
            $row = $this->db->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = ? LIMIT 1",
                [$cfg['setting_key']]
            );
            $map = [];
            if ($row && !empty($row->value)) {
                $decoded = json_decode((string)$row->value, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $pid => $val) {
                        $map[] = [
                            'product_id' => (string)$pid,
                            'value'      => (int)$val,
                        ];
                    }
                }
            }
            $out[] = [
                'type_key'    => $typeKey,
                'setting_key' => $cfg['setting_key'],
                'label'       => $cfg['label'],
                'unit_label'  => $cfg['unit_label'],
                'description' => $cfg['description'],
                'icon'        => $cfg['icon'] ?? '\u{1F381}',
                'mappings'    => $map,
            ];
        }
        Response::success(['upsells' => $out]);
    }

    /**
     * PATCH /api/v1/superadmin/upsells
     * Body: { "type_key": "addon_community", "mappings": [{"product_id":"685860","value":3}, ...] }
     * Schreibt die JSON-Map in platform_settings.
     */
    public function update(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $typeKey  = (string)($data['type_key'] ?? '');
        $mappings = $data['mappings'] ?? [];

        if (!isset($this->upsellTypes[$typeKey])) {
            Response::error('Unbekannter Upsell-Typ.', 422); return;
        }
        if (!is_array($mappings)) {
            Response::error('mappings muss ein Array sein.', 422); return;
        }

        $cfg = $this->upsellTypes[$typeKey];
        $clean = [];
        $seen  = [];

        foreach ($mappings as $m) {
            $pid = trim((string)($m['product_id'] ?? ''));
            $val = (int)($m['value'] ?? 0);

            if ($pid === '' || $val <= 0) continue;
            if (!preg_match('/^[a-zA-Z0-9_-]{1,50}$/', $pid)) {
                Response::error("Ung\u{00fc}ltige Produkt-ID: {$pid}", 422); return;
            }
            if (isset($seen[$pid])) {
                Response::error("Doppelte Produkt-ID: {$pid}", 422); return;
            }
            $seen[$pid]    = true;
            $clean[$pid]   = $val;
        }

        $json = !empty($clean) ? json_encode($clean, JSON_UNESCAPED_UNICODE) : '';

        $this->db->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [$cfg['setting_key'], $json]
        );

        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
             VALUES (?, 'superadmin_upsell_updated', 'platform_settings', 0, ?, ?, NOW())",
            [$adminId, json_encode(['type_key' => $typeKey, 'count' => count($clean), 'map' => $clean]),
             $_SERVER['REMOTE_ADDR'] ?? '']
        );

        Response::success([
            'type_key'    => $typeKey,
            'setting_key' => $cfg['setting_key'],
            'count'       => count($clean),
            'mappings'    => array_map(fn($pid, $v) => ['product_id' => (string)$pid, 'value' => (int)$v], array_keys($clean), $clean),
        ]);
    }
}
