<?php
/**
 * glulando.de — ChallengeCountdownController v1.0
 * Liefert aktive Challenges fuer den Feed-Countdown
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ChallengeCountdownController
{
    /** GET /community/challenges/active */
    public function active(): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::success(['challenges' => []]); return; }

        $db = Database::getInstance();
        $challenges = $db->query(
            "SELECT c.post_id, c.deadline, c.credits_winner, c.credits_2nd, c.credits_participation, c.status,
                    (SELECT COUNT(*) FROM comments cm JOIN users u ON u.id = cm.user_id WHERE cm.post_id = c.post_id AND u.role = 'member') as participants
             FROM community_challenges c
             WHERE c.webapp_id = ? AND c.status IN ('active','evaluating')
             ORDER BY c.deadline ASC LIMIT 5",
            [$wid]
        );

        Response::success(['challenges' => $challenges ?: []]);
    }
}
