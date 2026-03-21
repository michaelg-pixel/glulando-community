<?php
/**
 * glulando.de — Bubble Config Controller v1
 * Liefert Coach-Daten fuer die Agent Bubble im Member-Bereich
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BubbleConfigController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /bubble/config */
    public function getConfig(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $w = $this->db->queryOne(
            "SELECT name, agent_avatar_url, bubble_coach_name, primary_color FROM webapps WHERE id = ?",
            [$wid]
        );

        if (!$w) { Response::error('WebApp nicht gefunden.', 404); return; }

        $coachName = $w->bubble_coach_name ?: $w->name ?: 'KI-Coach';

        Response::success([
            'coach_name'    => $coachName,
            'avatar_url'    => $w->agent_avatar_url,
            'primary_color' => $w->primary_color ?: '#6366f1',
        ]);
    }
}
