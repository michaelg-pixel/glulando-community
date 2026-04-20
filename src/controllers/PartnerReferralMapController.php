<?php
/**
 * glulando.de — Partner Referral Map Controller v1.0
 *
 * GET /superadmin/partner-referrals
 * Liefert Map { tenant_id: { digistore_id, locked_at, referred_count } }
 * fuer UI-Anzeige im Tenants-Grid.
 *
 * Dedizierter Endpoint, damit Partner-Chip unabhaengig vom
 * SuperAdminController::tenants() funktioniert (Cache-Resilienz).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PartnerReferralMapController
{
    public function map(array $params = []): void
    {
        $db = Database::getInstance();
        $rows = $db->query(
            "SELECT t.id AS tenant_id,
                    u.referral_digistore_id,
                    u.referral_locked_at,
                    (SELECT COUNT(*) FROM users u2
                     WHERE u2.tenant_id = t.id
                       AND u2.referral_digistore_id IS NOT NULL) AS referred_count
             FROM tenants t
             LEFT JOIN users u ON u.id = t.owner_user_id
             WHERE u.referral_digistore_id IS NOT NULL
                OR EXISTS (SELECT 1 FROM users u3
                           WHERE u3.tenant_id = t.id
                             AND u3.referral_digistore_id IS NOT NULL)"
        );

        $map = [];
        foreach ($rows as $r) {
            $map[(string)$r->tenant_id] = [
                'digistore_id'   => $r->referral_digistore_id,
                'locked_at'      => $r->referral_locked_at,
                'referred_count' => (int)$r->referred_count,
            ];
        }

        Response::success(['map' => $map, 'count' => count($map)]);
    }
}
