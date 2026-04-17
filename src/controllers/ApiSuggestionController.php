<?php
/**
 * glulando.de — ApiSuggestionController v1.0
 * API-Optimierungsvorschlaege: Liste holen + Aktionen (accept, dismiss, snooze).
 * "Accept" = Provider-Routing anpassen (setze neuen Provider als priority=1).
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ApiSuggestionController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /api/admin/api-suggestions — active suggestions for current webapp */
    public function index(): void
    {
        $wid = $this->wid();
        $rows = $this->db->query(
            "SELECT id, suggestion_type, category, current_provider, suggested_provider,
                    function_key, title, reason, estimated_savings_eur, confidence,
                    payload_json, status, created_at
             FROM api_suggestions
             WHERE webapp_id = ?
               AND status = 'pending'
               AND (snooze_until IS NULL OR snooze_until <= CURDATE())
             ORDER BY estimated_savings_eur DESC, id DESC LIMIT 10",
            [$wid]
        );
        foreach ($rows as &$r) {
            $r->payload = $r->payload_json ? json_decode($r->payload_json, true) : null;
            unset($r->payload_json);
            $r->current_provider_name = $this->providerName($r->current_provider);
            $r->suggested_provider_name = $this->providerName($r->suggested_provider);
        }
        Response::success(['suggestions' => $rows ?: []]);
    }

    /** POST /api/admin/api-suggestions/{id}/dismiss — user said "no thanks" */
    public function dismiss(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        $s = $this->load($id, $wid);
        if (!$s) { Response::error('Vorschlag nicht gefunden.', 404); return; }
        $this->db->execute(
            "UPDATE api_suggestions SET status='dismissed', acted_at=NOW() WHERE id=?",
            [$id]
        );
        Response::success(null, 'Vorschlag abgelehnt.');
    }

    /** POST /api/admin/api-suggestions/{id}/snooze — remind me in 14 days */
    public function snooze(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        $s = $this->load($id, $wid);
        if (!$s) { Response::error('Vorschlag nicht gefunden.', 404); return; }
        $this->db->execute(
            "UPDATE api_suggestions SET status='snoozed', snooze_until=DATE_ADD(CURDATE(), INTERVAL 14 DAY), acted_at=NOW() WHERE id=?",
            [$id]
        );
        Response::success(null, 'Erinnere in 14 Tagen.');
    }

    /** POST /api/admin/api-suggestions/{id}/apply — execute the swap */
    public function apply(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        $s = $this->load($id, $wid);
        if (!$s) { Response::error('Vorschlag nicht gefunden.', 404); return; }

        if ($s->suggestion_type !== 'provider_swap' || !$s->function_key || !$s->suggested_provider) {
            Response::error('Vorschlag kann nicht automatisch angewendet werden.', 422);
            return;
        }

        // Check that tenant has the suggested provider integrated & active
        $hasKey = $this->db->queryOne(
            "SELECT wi.id FROM webapp_api_integrations wi
             JOIN api_providers p ON p.id = wi.provider_id
             WHERE wi.webapp_id = ? AND wi.active = 1 AND p.slug = ? LIMIT 1",
            [$wid, $s->suggested_provider]
        );
        if (!$hasKey) {
            Response::error('API-Key fuer ' . $this->providerName($s->suggested_provider) . ' fehlt. Bitte erst einrichten unter Einstellungen → Integrationen.', 422);
            return;
        }

        // The swap: route this tenant's function to suggested provider.
        // We do NOT mutate the global provider_routing — instead store override in webapp_ai_settings.
        $existing = $this->db->queryOne(
            "SELECT settings_json FROM webapp_ai_settings WHERE webapp_id = ?",
            [$wid]
        );
        $settings = [];
        if ($existing && $existing->settings_json) {
            $decoded = json_decode($existing->settings_json, true);
            if (is_array($decoded)) $settings = $decoded;
        }
        if (!isset($settings['provider_overrides'])) $settings['provider_overrides'] = [];
        $settings['provider_overrides'][$s->function_key] = [
            'provider' => $s->suggested_provider,
            'set_by' => 'api_suggestion',
            'suggestion_id' => $id,
            'set_at' => date('c'),
        ];
        $json = json_encode($settings, JSON_UNESCAPED_UNICODE);

        if ($existing) {
            $this->db->execute("UPDATE webapp_ai_settings SET settings_json = ? WHERE webapp_id = ?", [$json, $wid]);
        } else {
            $this->db->execute("INSERT INTO webapp_ai_settings (webapp_id, settings_json) VALUES (?, ?)", [$wid, $json]);
        }

        $this->db->execute(
            "UPDATE api_suggestions SET status='applied', acted_at=NOW() WHERE id=?",
            [$id]
        );

        Response::success([
            'function_key' => $s->function_key,
            'new_provider' => $s->suggested_provider,
            'new_provider_name' => $this->providerName($s->suggested_provider),
        ], 'Provider umgestellt.');
    }

    private function load(int $id, int $wid): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM api_suggestions WHERE id = ? AND webapp_id = ?", [$id, $wid]
        );
    }

    private function providerName(string $slug): string
    {
        if (!$slug) return '';
        $r = $this->db->queryOne("SELECT name FROM api_providers WHERE slug = ?", [$slug]);
        return $r->name ?? ucfirst($slug);
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        return $u;
    }

    private function wid(): int
    {
        $u = $this->auth();
        $uid = (int)$u->sub;
        $sa = ($u->role ?? '') === 'superadmin';
        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : ((int)($GLOBALS['webapp_id'] ?? 0));
        if (!$override) {
            $r = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($r && $r->active_webapp_id) $override = (int)$r->active_webapp_id;
        }
        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status='active'", [$override])
                : $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id=w.tenant_id WHERE w.id=? AND t.owner_user_id=? AND w.status='active'", [$override, $uid]);
            if ($w) return (int)$w->id;
        }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
