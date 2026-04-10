<?php
/**
 * glulando.de — AiLabelController v1.0
 * Lightweight endpoint for member-facing AI agent labels.
 * Returns {virtualUid: disclosureLabel} map for the current webapp.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AiLabelController
{
    public function labels(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) {
            $u = $GLOBALS['auth_user'] ?? null;
            if ($u) {
                $db = Database::getInstance();
                $w = $db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status='active' LIMIT 1", [$u->sub]);
                $wid = $w ? (int)$w->id : 0;
            }
        }
        if (!$wid) { Response::success(['labels' => []]); return; }

        $db = Database::getInstance();
        $agents = $db->query(
            "SELECT id, ai_disclosure_label, specialty FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 AND specialty IS NOT NULL AND ai_disclosure_label IS NOT NULL",
            [$wid]
        );

        $labels = [];
        foreach ($agents as $a) {
            $vuid = 900000 + (int)$a->id;
            $labels[(string)$vuid] = $a->ai_disclosure_label;
        }

        Response::success(['labels' => $labels]);
    }
}
