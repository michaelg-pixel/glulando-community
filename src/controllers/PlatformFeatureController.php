<?php
/**
 * glulando.de — Platform Feature Controller v1.1
 * v1.1: + POST /features/test-mail — Testmail an michael.gluska@gmail.com
 * v1.0: Katalog, Matrix, Toggle A/B
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;

class PlatformFeatureController
{
    private Database $db;
    private FeatureService $svc;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->svc = new FeatureService();
    }

    public function catalog(array $params = []): void
    {
        $features = $this->svc->getCatalog(false);
        $grouped = [];
        foreach ($features as $f) { $grouped[$f->category][] = $f; }
        Response::success(['features' => $features, 'grouped' => $grouped, 'total' => count($features)]);
    }

    public function updateCatalog(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $key  = $data['feature_key'] ?? '';
        if (empty($key)) { Response::error('feature_key erforderlich', 422); return; }

        $f = $this->svc->getFeature($key);
        if (!$f) { Response::error('Feature nicht im Katalog', 404); return; }

        $fields = []; $vals = [];
        foreach (['digistore_product_id', 'price_eur', 'sort_order', 'label', 'description'] as $col) {
            if (array_key_exists($col, $data)) { $fields[] = "`{$col}` = ?"; $vals[] = $data[$col]; }
        }
        if (empty($fields)) { Response::error('Keine Aenderungen', 422); return; }

        $vals[] = $key;
        $this->db->execute("UPDATE platform_features SET " . implode(', ', $fields) . " WHERE feature_key = ?", $vals);
        $this->logAudit('feature_catalog_update', 'platform_feature', (int)$f->id, $data);
        Response::success(['message' => 'Katalog aktualisiert', 'feature' => $key]);
    }

    public function matrix(array $params = []): void
    {
        $tenantId = (int)($_GET['tenant_id'] ?? 0);
        if ($tenantId > 0) {
            $webapp = $this->db->queryOne("SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1", [$tenantId]);
            if (!$webapp) { Response::error('Kein aktive WebApp fuer Tenant', 404); return; }
            $matrix = $this->svc->getMatrixForWebapp((int)$webapp->id, $tenantId);
            Response::success(['tenant_id' => $tenantId, 'webapp_id' => (int)$webapp->id, 'matrix' => $matrix]);
            return;
        }
        $tenants = $this->db->query(
            "SELECT t.id, t.name, t.subdomain, t.lifetime_upgrades,
                    w.id AS webapp_id,
                    (SELECT COUNT(*) FROM feature_flags ff WHERE ff.webapp_id = w.id AND ff.enabled = 1) AS active_count
             FROM tenants t JOIN webapps w ON w.tenant_id = t.id AND w.status = 'active'
             WHERE t.status = 'active' ORDER BY t.name ASC"
        );
        Response::success(['tenants' => $tenants]);
    }

    public function toggle(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $webappId = (int)($data['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('webapp_id erforderlich', 422); return; }

        $webapp = $this->db->queryOne("SELECT id, tenant_id, name FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) { Response::error('WebApp nicht gefunden', 404); return; }

        if (!empty($data['bulk'])) {
            $this->handleBulk((int)$webapp->id, (int)$webapp->tenant_id, (string)$data['bulk']);
            return;
        }

        $key = $data['feature_key'] ?? '';
        if (empty($key)) { Response::error('feature_key erforderlich', 422); return; }

        $feature = $this->svc->getFeature($key);
        if (!$feature) { Response::error('Feature nicht im Katalog', 404); return; }

        $enabled = (bool)($data['enabled'] ?? false);
        $actorId = $GLOBALS['auth_user']->sub ?? 0;

        if ($enabled && !(int)$feature->is_core) {
            $purchased  = $this->svc->hasPurchased((int)$webapp->tenant_id, $key);
            $lifetime   = $this->db->queryOne("SELECT lifetime_upgrades FROM tenants WHERE id = ?", [$webapp->tenant_id]);
            $isLifetime = $lifetime && (int)$lifetime->lifetime_upgrades === 1;
            $confirm    = (bool)($data['confirm_ungekauft'] ?? false);
            if (!$purchased && !$isLifetime && !$confirm) {
                Response::error('Kunde hat nicht gekauft. Mit confirm_ungekauft=true erneut senden.', 409,
                    ['purchased' => false, 'lifetime' => $isLifetime, 'feature' => $key]);
                return;
            }
        }

        $source = ((int)$feature->is_core === 1) ? 'default' : 'manual';
        $this->svc->setFlag($webappId, $key, $enabled, $source, $actorId);
        $this->logAudit('feature_toggle', 'webapp', $webappId, ['feature' => $key, 'enabled' => $enabled, 'source' => $source]);
        Response::success(['message' => "'{$feature->label}' " . ($enabled ? 'aktiviert' : 'deaktiviert'), 'feature' => $key, 'enabled' => $enabled]);
    }

    private function handleBulk(int $webappId, int $tenantId, string $mode): void
    {
        if (!in_array($mode, ['on', 'off'], true)) { Response::error('bulk muss on|off sein', 422); return; }
        $enabled = ($mode === 'on') ? 1 : 0;
        $actorId = $GLOBALS['auth_user']->sub ?? 0;
        $features = $this->db->query("SELECT feature_key FROM platform_features WHERE is_core = 0 AND is_meta = 0 AND (available_from IS NULL OR available_from <= CURDATE())");
        $count = 0;
        foreach ($features as $f) { $this->svc->setFlag($webappId, $f->feature_key, (bool)$enabled, 'manual', $actorId); $count++; }
        $this->logAudit('feature_bulk_' . $mode, 'webapp', $webappId, ['affected' => $count]);
        Response::success(['message' => "Bulk {$mode}: {$count} Features geschaltet", 'affected' => $count]);
    }

    /**
     * v1.1: POST /superadmin/features/test-mail
     * Sendet eine Muster-Bestaetigungsmail an michael.gluska@gmail.com
     */
    public function testMail(array $params = []): void
    {
        $name        = 'Michael Gluska';
        $orderId     = 'TEST-' . strtoupper(bin2hex(random_bytes(4)));
        $activatedAt = date('d.m.Y') . ' &ndash; ' . date('H:i:s') . ' Uhr (UTC)';
        $amountFmt   = '7.777,00 &euro;';
        $subject     = "\u{2705} Zugang best\u{00E4}tigt: Funnel Builder 3.0 ist jetzt aktiv";

        $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>
<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'>
<tr><td align='center'>
<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;max-width:560px;'>
  <tr><td style='background:#0f0f0f;padding:20px 24px;'><span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span></td></tr>
  <tr><td style='padding:32px 24px;'>
    <h1 style='margin:0 0 8px;font-size:22px;color:#1e293b;'>\u{2705} Dein Zugang ist aktiv</h1>
    <p style='margin:0 0 24px;font-size:15px;color:#475569;'>Hallo {$name},<br>deine Zahlung wurde best&auml;tigt und das Feature ist sofort freigeschaltet.</p>
    <table width='100%' cellspacing='0' cellpadding='0' style='background:#f0fdf4;border:1px solid #86efac;border-radius:8px;margin:0 0 20px;'>
      <tr><td style='padding:20px 24px;'>
        <p style='margin:0 0 4px;font-size:12px;color:#16a34a;font-weight:700;text-transform:uppercase;letter-spacing:.5px;'>Freigeschaltetes Feature</p>
        <p style='margin:0;font-size:20px;font-weight:700;color:#1e293b;'>&#x1F680; Funnel Builder 3.0</p>
      </td></tr>
    </table>
    <table width='100%' cellspacing='0' cellpadding='0' style='border:1px solid #e2e8f0;border-radius:8px;margin:0 0 24px;'>
      <tr><td style='padding:13px 20px;border-bottom:1px solid #f1f5f9;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Bestellnummer</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;font-family:monospace;'>{$orderId}</span>
      </td></tr>
      <tr><td style='padding:13px 20px;border-bottom:1px solid #f1f5f9;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Betrag</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;'>{$amountFmt}</span>
      </td></tr>
      <tr><td style='padding:13px 20px;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Aktiviert am</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;'>{$activatedAt}</span>
      </td></tr>
    </table>
    <table cellspacing='0' cellpadding='0' style='margin:0 0 28px;'>
      <tr><td style='background:#4f46e5;border-radius:8px;padding:14px 28px;'>
        <a href='https://community.glulando.de/admin' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Jetzt ins Dashboard</a>
      </td></tr>
    </table>
    <table width='100%' cellspacing='0' cellpadding='0' style='background:#fef9ec;border:1px solid #fcd34d;border-radius:8px;'>
      <tr><td style='padding:16px 20px;'>
        <p style='margin:0 0 6px;font-size:13px;font-weight:700;color:#92400e;'>&#x26A0;&#xFE0F; Hinweis zum Widerrufsrecht</p>
        <p style='margin:0;font-size:12px;line-height:1.6;color:#78350f;'>
          Du hast der sofortigen Bereitstellung des digitalen Inhalts ausdr&uuml;cklich zugestimmt
          und zur Kenntnis genommen, dass du mit Beginn der Ausf&uuml;hrung dein Widerrufsrecht verlierst
          (&sect;356 Abs. 5 BGB). Der Zugang wurde zum oben genannten Zeitpunkt aktiviert
          und in unserem System protokolliert.
        </p>
      </td></tr>
    </table>
  </td></tr>
  <tr><td style='padding:16px 24px;background:#f8fafc;font-size:11px;color:#94a3b8;text-align:center;line-height:1.6;'>
    <a href='https://michael-gluska.de/Impressum' style='color:#64748b;text-decoration:underline;'>Impressum</a> &middot;
    <a href='https://michael-gluska.de/Datenschutz' style='color:#64748b;text-decoration:underline;'>Datenschutz</a><br>
    glulando.de &mdash; Michael Gluska &middot; &copy; " . date('Y') . "
  </td></tr>
</table>
</td></tr>
</table>
</body></html>";

        try {
            $ok = (new \Glulando\Services\MailService())->send('michael.gluska@gmail.com', $name, $subject, $html);
            Response::success(['sent' => $ok, 'to' => 'michael.gluska@gmail.com', 'order_id' => $orderId]);
        } catch (\Throwable $e) {
            Response::error('Mail-Fehler: ' . $e->getMessage(), 500);
        }
    }

    private function logAudit(string $action, string $type, int $id, array $data = []): void
    {
        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$adminId, $action, $type, $id, json_encode($data), $_SERVER['REMOTE_ADDR'] ?? '']
        );
    }
}
