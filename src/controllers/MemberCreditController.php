<?php
/**
 * MemberCreditController v1.1
 * v1.1: deduct() is now a no-op — Members are no longer charged credits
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
     * No-op: Members werden nicht mehr belastet.
     * Gibt Erfolg zurueck ohne Credits abzuziehen.
     */
    public function deduct(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) {
            Response::error('Nicht autorisiert.', 401);
            return;
        }

        $userId = (int) ($user->sub ?? $user->id ?? 0);
        $webappId = (int) ($GLOBALS['webapp_id'] ?? 0);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $amount = (int) ($input['amount'] ?? 0);

        // Balance lesen (nur zur Info, kein Abzug)
        $row = $this->db->queryOne(
            "SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        $balance = (int) ($row->balance ?? 0);

        Response::success([
            'deducted'    => 0,
            'balance'     => $balance,
            'feature_key' => 'free',
        ], 'Keine Credits berechnet.');
    }

    /**
     * GET /credits/upload-costs
     * Gibt 0 Credits fuer alle Uploads zurueck.
     */
    public function uploadCosts(array $params = []): void
    {
        $map = [
            'image'    => ['credits' => 0, 'label' => 'Foto-Upload'],
            'video'    => ['credits' => 0, 'label' => 'Video-Upload'],
            'voice'    => ['credits' => 0, 'label' => 'Voice-Upload'],
            'document' => ['credits' => 0, 'label' => 'Dokument-Upload'],
        ];

        Response::success(['costs' => $map]);
    }
}
