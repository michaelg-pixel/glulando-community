<?php
/**
 * glulando.de — WP-Plugin Trial Controller v1.0 (20.05.2026)
 *
 * Endpunkte fuer 7-Tage Try-Before-Buy:
 *   POST /api/v1/superadmin/wp-plugins/licenses/trial  (SuperAdmin only)
 *     Body: { plugin_id: int, email: string }
 *
 *   POST /api/v1/wp-plugin/trial                       (PUBLIC, rate-limited)
 *     Body: { plugin_slug: string, email: string }
 *
 * Rate-Limit: max. 3 Trial-Requests pro IP pro Stunde
 *             max. 1 Trial pro Email+Plugin (Anti-Stacking im Service)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WpPluginLicenseService;

class WpPluginTrialController
{
    private Database $db;
    private WpPluginLicenseService $svc;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->svc = new WpPluginLicenseService();
    }

    /**
     * SuperAdmin: Manuelle Trial-Vergabe (z.B. fuer Influencer/Tester)
     */
    public function adminCreate(): void
    {
        $data = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $pluginId = (int)($data['plugin_id'] ?? 0);
        $email    = (string)($data['email'] ?? '');

        $result = $this->svc->createTrial($pluginId, $email);
        if (!$result['success']) {
            $code = ($result['error'] ?? '') === 'Trial bereits vergeben' ? 409 : 400;
            Response::error($result['error'] ?? 'Trial konnte nicht erstellt werden', $code);
            return;
        }
        Response::success($result);
    }

    /**
     * Public: User fordert Trial selbst an (z.B. ueber Plugin-Landing-Page)
     */
    public function publicRequest(): void
    {
        $data  = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $slug  = strtolower(trim((string)($data['plugin_slug'] ?? '')));
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $ip    = $_SERVER['REMOTE_ADDR'] ?? '';

        if ($slug === '' || $email === '') {
            Response::error('plugin_slug und email erforderlich', 400);
            return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Ung\u00fcltige Email-Adresse', 400);
            return;
        }

        // Rate-Limit: max. 3 Trial-Requests pro IP pro Stunde
        if ($this->isRateLimited($ip)) {
            Response::error('Zu viele Trial-Anfragen. Bitte in 1 Stunde erneut versuchen.', 429);
            return;
        }

        $plugin = $this->db->queryOne(
            "SELECT id, name FROM wp_plugins WHERE slug = ? AND status != 'disabled' LIMIT 1",
            [$slug]
        );
        if (!$plugin) {
            Response::error('Plugin nicht gefunden', 404);
            return;
        }

        $result = $this->svc->createTrial((int)$plugin->id, $email);

        // Rate-Limit-Log immer schreiben (egal ob Erfolg oder Anti-Stacking-Block)
        $this->logTrialRequest($ip, $email);

        if (!$result['success']) {
            $code = ($result['error'] ?? '') === 'Trial bereits vergeben' ? 409 : 400;
            Response::error($result['error'] ?? 'Trial konnte nicht erstellt werden', $code);
            return;
        }

        // Public Response: kein Key direkt zurueck (User kriegt ihn per Mail)
        Response::success([
            'message'    => 'Trial-Lizenz wurde per E-Mail an ' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . ' gesendet.',
            'expires_at' => $result['expires_at'],
            'plugin'     => $plugin->name,
        ]);
    }

    private function isRateLimited(string $ip): bool
    {
        if ($ip === '') return false;
        $row = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM mail_rate_limits
              WHERE scope = 'ip' AND scope_value = ?
                AND action = 'wp_trial_request'
                AND occurred_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [mb_substr($ip, 0, 64)]
        );
        return $row && (int)$row->c >= 3;
    }

    private function logTrialRequest(string $ip, string $email): void
    {
        if ($ip === '') return;
        try {
            $this->db->insert(
                "INSERT INTO mail_rate_limits (scope, scope_value, action, email_hash, occurred_at)
                 VALUES ('ip', ?, 'wp_trial_request', ?, NOW())",
                [mb_substr($ip, 0, 64), hash('sha256', strtolower($email))]
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginTrial] Rate-Limit-Log Fehler: ' . $e->getMessage());
        }
    }
}
