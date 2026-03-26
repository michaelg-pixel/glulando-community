<?php
/**
 * MemberCreditController v1.0
 * Handles member-facing credit operations (deduct for uploads etc.)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberCreditController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /credits/deduct
     * Body: { amount: int, reason: string, description?: string }
     * Zieht Credits vom Member ab (z.B. fuer Medien-Upload).
     */
    public function deduct(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) {
            Response::error('Nicht autorisiert.', 401);
            return;
        }

        $userId = (int) ($user->sub ?? $user->id ?? 0);
        if (!$userId) {
            Response::error('Nicht autorisiert.', 401);
            return;
        }

        $webappId = (int) ($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) {
            $webapp = $this->db->queryOne(
                "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
                [$userId]
            );
            if (!$webapp) {
                Response::error('Keine aktive WebApp.', 404);
                return;
            }
            $webappId = (int) $webapp->id;
        }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $amount = (int) ($input['amount'] ?? 0);
        $reason = trim($input['reason'] ?? '');
        $description = trim($input['description'] ?? $reason);

        if ($amount < 1) {
            Response::error('Ungueltige Anzahl.', 422);
            return;
        }

        if ($amount > 100) {
            Response::error('Maximal 100 Credits pro Aktion.', 422);
            return;
        }

        // Balance pruefen
        $row = $this->db->queryOne(
            "SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        $balance = (int) ($row->balance ?? 0);

        if ($balance < $amount) {
            Response::error('Nicht genuegend Credits. Verfuegbar: ' . $balance . ', Benoetigt: ' . $amount, 402);
            return;
        }

        // Credits abziehen
        $this->db->execute(
            "UPDATE user_credits SET balance = balance - ?, total_used = total_used + ? WHERE user_id = ? AND webapp_id = ? AND balance >= ?",
            [$amount, $amount, $userId, $webappId, $amount]
        );

        $newBalance = $balance - $amount;

        // Feature-Key aus reason ableiten
        $featureKey = match (true) {
            str_contains($reason, 'image') => 'post_image_upload',
            str_contains($reason, 'video') => 'post_video_upload',
            str_contains($reason, 'voice') => 'post_voice_upload',
            str_contains($reason, 'document') => 'post_document_upload',
            default => $reason,
        };

        // Transaction loggen
        $this->db->insert(
            "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, feature_key, description, balance_after, created_at) VALUES (?, ?, ?, 'usage', ?, ?, ?, NOW())",
            [$userId, $webappId, -$amount, $featureKey, $description, $newBalance]
        );

        Response::success([
            'deducted'    => $amount,
            'balance'     => $newBalance,
            'feature_key' => $featureKey,
        ], $amount . ' Credits abgezogen.');
    }

    /**
     * GET /credits/upload-costs
     * Gibt die Credit-Kosten fuer Medien-Uploads zurueck.
     */
    public function uploadCosts(array $params = []): void
    {
        $costs = $this->db->query(
            "SELECT feature_key, credits_required, description FROM credit_costs WHERE feature_key IN ('post_image_upload','post_video_upload','post_voice_upload','post_document_upload') AND active = 1"
        );

        $map = [];
        foreach ($costs ?: [] as $c) {
            $key = str_replace(['post_', '_upload'], '', $c->feature_key);
            $map[$key] = [
                'credits' => (int) $c->credits_required,
                'label'   => $c->description,
            ];
        }

        // Fallbacks
        $defaults = ['image' => 2, 'video' => 5, 'voice' => 1, 'document' => 1];
        foreach ($defaults as $k => $v) {
            if (!isset($map[$k])) {
                $map[$k] = ['credits' => $v, 'label' => ucfirst($k) . '-Upload'];
            }
        }

        Response::success(['costs' => $map]);
    }
}
