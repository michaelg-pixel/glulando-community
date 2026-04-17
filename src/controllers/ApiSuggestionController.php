<?php
/**
 * glulando.de — ApiSuggestionController v2.0
 * v2.0: + rollback() endpoint (undo applied changes)
 *       + applied() endpoint (list applied changes from last 14 days)
 *       + feedback() endpoint (thumbs up/down for ai_quality_feedback)
 *       BUGFIX B3: apply() requires model from provider_routing, otherwise error
 *       Apply speichert previous_provider + previous_model in payload_json
 * v1.1: Write to webapp_ai_settings.provider_* columns directly
 * v1.0: Initial
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ApiSuggestionController
{
    private Database $db;

    private const FN_COLUMN_MAP = [
        'chat'     => ['provider' => 'provider_coaching', 'model' => 'model_coaching'],
        'coaching' => ['provider' => 'provider_coaching', 'model' => 'model_coaching'],
        'content'  => ['provider' => 'provider_content',  'model' => 'model_content'],
        'analysis' => ['provider' => 'provider_content',  'model' => 'model_content'],
        'support'  => ['provider' => 'provider_support',  'model' => null],
        'image'    => ['provider' => 'provider_image',    'model' => null],
        'voice'    => ['provider' => 'provider_voice',    'model' => null],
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

    /** GET /api/admin/api-suggestions/applied — last 14 days applied changes */
    public function applied(): void
    {
        $wid = $this->wid();
        $rows = $this->db->query(
            "SELECT id, suggestion_type, current_provider, suggested_provider, function_key,
                    title, estimated_savings_eur, payload_json, acted_at
             FROM api_suggestions
             WHERE webapp_id = ? AND status = 'applied'
               AND acted_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
             ORDER BY acted_at DESC LIMIT 10",
            [$wid]
        );
        foreach ($rows as &$r) {
            $r->payload = $r->payload_json ? json_decode($r->payload_json, true) : null;
            unset($r->payload_json);
            $r->current_provider_name = $this->providerName($r->current_provider);
            $r->suggested_provider_name = $this->providerName($r->suggested_provider);
            $r->can_rollback = isset(self::FN_COLUMN_MAP[$r->function_key ?? '']) && !empty($r->payload['previous_provider']);
        }
        Response::success(['applied' => $rows ?: []]);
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
        $cols = self::FN_COLUMN_MAP[$s->function_key] ?? null;
        if (!$cols) {
            Response::error('Funktion ' . $s->function_key . ' kann nicht automatisch umgestellt werden.', 422);
            return;
        }
        $providerCol = $cols['provider'];
        $modelCol = $cols['model'];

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

        // v2.0 BUGFIX B3: Wenn Model-Column erwartet wird, aber kein Model aus provider_routing kommt → abbrechen
        $newModel = null;
        if ($modelCol) {
            $model = $this->db->queryOne(
                "SELECT model FROM provider_routing
                 WHERE function_key = ? AND provider_slug = ? AND active = 1
                 ORDER BY priority ASC LIMIT 1",
                [$s->function_key, $s->suggested_provider]
            );
            $newModel = $model->model ?? null;
            if (!$newModel) {
                Response::error('Kein Standard-Modell fuer ' . $this->providerName($s->suggested_provider) . ' gefunden. Bitte manuell konfigurieren.', 422);
                return;
            }
        }

        // Snapshot current values for rollback
        $existing = $this->db->queryOne("SELECT * FROM webapp_ai_settings WHERE webapp_id = ?", [$wid]);
        $previousProvider = $existing ? ($existing->{$providerCol} ?? null) : null;
        $previousModel = ($existing && $modelCol) ? ($existing->{$modelCol} ?? null) : null;

        // Apply
        if ($existing) {
            if ($modelCol && $newModel) {
                $this->db->execute("UPDATE webapp_ai_settings SET {$providerCol} = ?, {$modelCol} = ? WHERE webapp_id = ?",
                    [$s->suggested_provider, $newModel, $wid]);
            } else {
                $this->db->execute("UPDATE webapp_ai_settings SET {$providerCol} = ? WHERE webapp_id = ?",
                    [$s->suggested_provider, $wid]);
            }
        } else {
            if ($modelCol && $newModel) {
                $this->db->execute("INSERT INTO webapp_ai_settings (webapp_id, {$providerCol}, {$modelCol}) VALUES (?, ?, ?)",
                    [$wid, $s->suggested_provider, $newModel]);
            } else {
                $this->db->execute("INSERT INTO webapp_ai_settings (webapp_id, {$providerCol}) VALUES (?, ?)",
                    [$wid, $s->suggested_provider]);
            }
        }

        // v2.0: Store previous values in payload for rollback
        $payload = $s->payload_json ? json_decode($s->payload_json, true) : [];
        if (!is_array($payload)) $payload = [];
        $payload['previous_provider'] = $previousProvider;
        $payload['previous_model'] = $previousModel;
        $payload['applied_at'] = date('c');

        $this->db->execute(
            "UPDATE api_suggestions SET status='applied', acted_at=NOW(), payload_json=? WHERE id=?",
            [json_encode($payload, JSON_UNESCAPED_UNICODE), $id]
        );

        Response::success([
            'function_key' => $s->function_key,
            'column_updated' => $providerCol,
            'new_provider' => $s->suggested_provider,
            'new_provider_name' => $this->providerName($s->suggested_provider),
            'new_model' => $newModel,
            'previous_provider' => $previousProvider,
        ], '✓ ' . $this->providerName($s->suggested_provider) . ' ist jetzt aktiv.');
    }

    /** POST /api/admin/api-suggestions/{id}/rollback — undo an applied change */
    public function rollback(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        $s = $this->load($id, $wid);
        if (!$s) { Response::error('Vorschlag nicht gefunden.', 404); return; }
        if ($s->status !== 'applied') { Response::error('Nur angewendete Vorschlaege koennen rueckgaengig gemacht werden.', 422); return; }

        $cols = self::FN_COLUMN_MAP[$s->function_key ?? ''] ?? null;
        if (!$cols) { Response::error('Funktion kann nicht rueckgaengig gemacht werden.', 422); return; }

        $payload = $s->payload_json ? json_decode($s->payload_json, true) : [];
        $prevProvider = $payload['previous_provider'] ?? null;
        $prevModel = $payload['previous_model'] ?? null;
        if (!$prevProvider) { Response::error('Kein vorheriger Zustand gespeichert.', 422); return; }

        $providerCol = $cols['provider'];
        $modelCol = $cols['model'];
        if ($modelCol && $prevModel) {
            $this->db->execute("UPDATE webapp_ai_settings SET {$providerCol} = ?, {$modelCol} = ? WHERE webapp_id = ?",
                [$prevProvider, $prevModel, $wid]);
        } else {
            $this->db->execute("UPDATE webapp_ai_settings SET {$providerCol} = ? WHERE webapp_id = ?",
                [$prevProvider, $wid]);
        }

        // Mark suggestion as dismissed so engine blocks the same pair for 14d
        $this->db->execute(
            "UPDATE api_suggestions SET status='dismissed', acted_at=NOW() WHERE id=?", [$id]
        );

        Response::success([
            'restored_provider' => $prevProvider,
            'restored_provider_name' => $this->providerName($prevProvider),
        ], '✓ Zurueck zu ' . $this->providerName($prevProvider) . '.');
    }

    /** POST /api/admin/ai-feedback — user thumbs up/down auf KI-Antwort */
    public function feedback(): void
    {
        $wid = $this->wid();
        $u = $this->auth();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $rating = (int)($input['rating'] ?? 0);
        if ($rating !== 1 && $rating !== -1) { Response::error('rating muss +1 oder -1 sein.', 422); return; }

        $provider = trim((string)($input['provider'] ?? ''));
        $fn = trim((string)($input['function_key'] ?? ''));
        if (!$provider || !$fn) { Response::error('provider + function_key erforderlich.', 422); return; }

        $this->db->execute(
            "INSERT INTO ai_quality_feedback
             (webapp_id, user_id, provider_slug, function_key, model, rating, context_type, context_id, comment)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $wid, (int)$u->sub, $provider, $fn,
                trim(mb_substr((string)($input['model'] ?? ''), 0, 100)) ?: null,
                $rating,
                trim(mb_substr((string)($input['context_type'] ?? ''), 0, 50)) ?: null,
                trim(mb_substr((string)($input['context_id'] ?? ''), 0, 100)) ?: null,
                trim(mb_substr((string)($input['comment'] ?? ''), 0, 500)) ?: null,
            ]
        );
        Response::success(null, 'Feedback gespeichert.');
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
