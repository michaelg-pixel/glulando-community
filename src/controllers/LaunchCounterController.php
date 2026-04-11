<?php
/**
 * glulando.de — Launch Counter Controller v1.1
 * v1.1: + cron endpoint for push scheduler + auto-slot-increment
 * GET  /api/v1/launch/slots — live counter
 * PATCH /api/v1/admin/launch/slots — admin update
 * GET  /api/v1/cron/launch?secret=X — daily cron
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\LaunchPushScheduler;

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

    public function getSlots(array $params = []): void
    {
        $total = max(1, (int) $this->getSetting('launch_slots_total'));
        $sold  = max(0, (int) $this->getSetting('launch_slots_sold'));
        $remaining = max(0, $total - $sold);
        $pct = min(100, round(($sold / $total) * 100));
        echo json_encode(['total' => $total, 'sold' => $sold, 'remaining' => $remaining, 'pct' => $pct]);
    }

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

    /** GET /api/v1/cron/launch?secret=X — protected by CRON_SECRET */
    public function cron(array $params = []): void
    {
        $secret = $_GET['secret'] ?? '';
        $expected = getenv('CRON_SECRET') ?: 'glulando-cron-2026';
        if (!hash_equals($expected, $secret)) {
            http_response_code(403);
            echo json_encode(['error' => 'Invalid secret']);
            return;
        }

        $scheduler = new LaunchPushScheduler();
        $results = $scheduler->run();
        echo json_encode(['ok' => true, 'results' => $results]);
    }
}
