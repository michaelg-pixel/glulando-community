<?php
/**
 * glulando.de — ApiSuggestionController v1.1
 * v1.1: FIX apply() - writes directly to webapp_ai_settings.provider_* columns
 *        (no settings_json field exists; maps function_key to column)
 * v1.0: Initial
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ApiSuggestionController
{
    private Database $db;

    // function_key -> column name in webapp_ai_settings
    private const FN_COLUMN_MAP = [
        'chat'     => 'provider_coaching',
        'coaching' => 'provider_coaching',
        'content'  => 'provider_content',
        'analysis' => 'provider_content',
        'support'  => 'provider_support',
        'image'    => 'provider_image',
        'voice'    => 'provider_voice',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /api/admin/api-suggestions */
    public function index(): void
    {
        $wid = $this->wid();
        $rows = $this->db->query(
            "SELECT id, suggestion_type, category, current_provider, suggested_provider,
                    function_key, title, reason, estimated_savings_eur, confidence,
                    payload_json, status, created_at
             FROM api_suggestions
             WHERE webapp_id = ? AND status = 'pending'
               AND (snooze_until IS NULL OR snooze_until <= CURDATE())
             ORDER BY estimated_savings_eur DESC, id DESC LIMIT 10",
            [$wid]
        );
        foreach ($rows as &$r) {
            $r->payload = $r->payload_json ? json_decode($r->payload_json, true) : null;
            unset($r->payload_json);
            $r->current_provider_name = $this->providerName($r->current_provider);
            $r->suggested_provider_name = $this->providerName($r->suggested_provider);
            $r->can_auto_apply = isset(self::FN_COLUMN_MAP[$r->function_key ?? '']);
        }
        Response::success(['suggestions' => $rows ?: []]);
    }

    /** POST /api/admin/api-suggestions/{id}/dismiss */
    public function dismiss(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        if (!$this->load($id, $wid)) { Response::error('Vorschlag nicht gefunden.', 404); return; }
        $this->db->execute("UPDATE api_suggestions SET status='dismissed', acted_at=NOW() WHERE id=?", [$id]);
        Response::success(null, 'Vorschlag abgelehnt.');
    }

    /** POST /api/admin/api-suggestions/{id}/snooze */
    public function snooze(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        if (!$this->load($id, $wid)) { Response::error('Vorschlag nicht gefunden.', 404); return; }
        $this->db->execute(
            "UPDATE api_suggestions SET status='snoozed', snooze_until=DATE_ADD(CURDATE(), INTERVAL 14 DAY), acted_at=NOW() WHERE id=?",
            [$id]
        );
        Response::success(null, 'Erinnere in 14 Tagen.');
    }

    /** POST /api/admin/api-suggestions/{id}/apply */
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
        $column = self::FN_COLUMN_MAP[$s->function_key] ?? null;
        if (!$column) {
            Response::error('Funktion ' . $s->function_key . ' kann nicht automatisch umgestellt werden.', 422);
            return;
        }

        // Check integration exists + active for suggested provider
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

        // Find matching default model for the new provider from provider_routing
        $model = $this->db->queryOne(
            "SELECT model FROM provider_routing
             WHERE function_key = ? AND provider_slug = ? AND active = 1
             ORDER BY priority ASC LIMIT 1",
            [$s->function_key, $s->suggested_provider]
        );
        $newModel = $model->model ?? null;

        // Upsert webapp_ai_settings (unique key on webapp_id)
        $existing = $this->db->queryOne("SELECT id FROM webapp_ai_settings WHERE webapp_id = ?", [$wid]);
        if ($existing) {
            if ($newModel && $column === 'provider_content') {
                $this->db->execute("UPDATE webapp_ai_settings SET {$column} = ?, model_content = ? WHERE webapp_id = ?", [$s->suggested_provider, $newModel, $wid]);
            } elseif ($newModel && $column === 'provider_coaching') {
                $this->db->execute("UPDATE webapp_ai_settings SET {$column} = ?, model_coaching = ? WHERE webapp_id = ?", [$s->suggested_provider, $newModel, $wid]);
            } else {
                $this->db->execute("UPDATE webapp_ai_settings SET {$column} = ? WHERE webapp_id = ?", [$s->suggested_provider, $wid]);
            }
        } else {
            $this->db->execute(
                "INSERT INTO webapp_ai_settings (webapp_id, {$column}) VALUES (?, ?)",
                [$wid, $s->suggested_provider]
            );
        }

        $this->db->execute("UPDATE api_suggestions SET status='applied', acted_at=NOW() WHERE id=?", [$id]);

        Response::success([
            'function_key' => $s->function_key,
            'column_updated' => $column,
            'new_provider' => $s->suggested_provider,
            'new_provider_name' => $this->providerName($s->suggested_provider),
            'new_model' => $newModel,
        ], '✓ ' . $this->providerName($s->suggested_provider) . ' ist jetzt aktiv.');
    }

    private function load(int $id, int $wid): ?object
    {
        return $this->db->queryOne("SELECT * FROM api_suggestions WHERE id = ? AND webapp_id = ?", [$id, $wid]);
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
