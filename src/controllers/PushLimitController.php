<?php
/**
 * glulando.de — Push Limit Status Controller v1.2 (Lite)
 * Liefert dem /admin/push-Frontend den aktuellen Broadcast-Limit-Status,
 * damit Nicht-Kaeufer einen Hinweis + Upgrade-CTA sehen:
 *  - purchased : Tenant hat 'unlimited_push_notifications' (DS24 676607) frei
 *  - limit/used/remaining : Tages-Broadcast-Kontingent fuer Nicht-Kaeufer
 *  - upgrade_url : DS24-Checkout aus platform_features (gleiche Quelle wie der
 *    Broadcast-Gate in PushController::broadcastLimitBlock -> konsistent, der
 *    DS24-IPN auf dieselbe Produkt-ID schaltet das Feature automatisch frei)
 *  - email : v1.1 — E-Mail des eingeloggten Admins. Das Frontend zeigt damit
 *    den Hinweis "beim Kauf DIESE E-Mail verwenden", denn der DS24-IPN matcht
 *    den Kauf ueber die E-Mail auf den Admin-Account (sonst pending_signup).
 * v1.2: Default-Tageslimit-Fallback von 1 auf 3 angehoben (FREE_PUSH_PER_DAY=3),
 *    konsistent mit PushController. Override via platform_settings
 *    'lite_free_push_per_day' (aktuell auf 3 gesetzt).
 * Eigener schlanker Controller statt Aenderung am grossen PushController.
 */

namespace Glulando\Controllers;

use Glulando\Services\FeatureService;
use Glulando\Core\Database;

class PushLimitController
{
    private const UNLIMITED_FEATURE = 'unlimited_push_notifications';
    private const FREE_PUSH_PER_DAY = 3;

    private function resolveTenantId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $tid = (int)($u->tid ?? 0);
        if ($tid > 0) return $tid;
        $uid = (int)($u->sub ?? $u->id ?? 0);
        if ($uid > 0) {
            $row = Database::getInstance()->queryOne("SELECT tenant_id FROM users WHERE id = ?", [$uid]);
            if ($row) return (int)$row->tenant_id;
        }
        return 0;
    }

    private function resolveAdminEmail(Database $db): ?string
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!empty($u->email)) return (string)$u->email;
        $uid = (int)($u->sub ?? $u->id ?? 0);
        if ($uid > 0) {
            $row = $db->queryOne("SELECT email FROM users WHERE id = ?", [$uid]);
            if ($row && !empty($row->email)) return (string)$row->email;
        }
        return null;
    }

    private function upgradeUrl(Database $db): ?string
    {
        $feat = $db->queryOne(
            "SELECT digistore_product_id FROM platform_features WHERE feature_key = ? LIMIT 1",
            [self::UNLIMITED_FEATURE]
        );
        if ($feat && !empty($feat->digistore_product_id)) {
            return "https://www.digistore24.com/product/{$feat->digistore_product_id}";
        }
        return null;
    }

    public function status(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $tenantId = $this->resolveTenantId();
        $db = Database::getInstance();

        $purchased = $tenantId > 0
            && (new FeatureService())->hasPurchased($tenantId, self::UNLIMITED_FEATURE);

        $upgradeUrl = $this->upgradeUrl($db);
        $email = $this->resolveAdminEmail($db);

        if ($purchased) {
            echo json_encode([
                'purchased'   => true,
                'unlimited'   => true,
                'upgrade_url' => $upgradeUrl,
                'email'       => $email,
            ]);
            return;
        }

        $limRow = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'lite_free_push_per_day' LIMIT 1");
        $limit = ($limRow && $limRow->value !== '' && $limRow->value !== null)
            ? max(0, (int)$limRow->value)
            : self::FREE_PUSH_PER_DAY;

        $used = (int)($db->queryOne(
            "SELECT COUNT(*) AS c FROM push_send_log
             WHERE webapp_id = ? AND target_type = 'broadcast' AND created_at >= CURDATE()",
            [$webappId]
        )->c ?? 0);

        echo json_encode([
            'purchased'   => false,
            'unlimited'   => false,
            'limit'       => $limit,
            'used'        => $used,
            'remaining'   => max(0, $limit - $used),
            'upgrade_url' => $upgradeUrl,
            'email'       => $email,
        ]);
    }
}
