<?php
/**
 * glulando.de — Launch Counter Controller v1.0
 * GET /api/v1/launch/slots — public count for live counter widget
 * PATCH /api/v1/admin/launch/slots — admin update sold/total
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class LaunchCounterController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function getSetting(string $key): string
    {
        $row = $this->db->queryOne(
            "SELECT `value` FROM platform_settings WHERE `key` = ? LIMIT 1", [$key]
        );
        return $row ? ($row->value ?? '') : '';
    }

    private function setSetting(string $key, string $value): void
    {
        $this->db->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [$key, $value]
        );
    }

    /** GET /api/v1/launch/slots — member auth */
    public function getSlots(array $params = []): void
    {
        $total = max(1, (int) $this->getSetting('launch_slots_total'));
        $sold  = max(0, (int) $this->getSetting('launch_slots_sold'));
        $remaining = max(0, $total - $sold);
        $pct = min(100, round(($sold / $total) * 100));

        echo json_encode([
            'total'     => $total,
            'sold'      => $sold,
            'remaining' => $remaining,
            'pct'       => $pct,
        ]);
    }

    /** PATCH /api/v1/admin/launch/slots — admin only */
    public function updateSlots(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        if (isset($data['total'])) {
            $this->setSetting('launch_slots_total', (string) max(1, (int) $data['total']));
        }
        if (isset($data['sold'])) {
            $this->setSetting('launch_slots_sold', (string) max(0, (int) $data['sold']));
        }
        if (isset($data['increment'])) {
            $current = (int) $this->getSetting('launch_slots_sold');
            $this->setSetting('launch_slots_sold', (string) ($current + (int) $data['increment']));
        }

        Response::success(null, 'Aktualisiert');
    }
}
