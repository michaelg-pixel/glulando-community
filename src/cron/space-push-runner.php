<?php
/**
 * glulando.de — Space Push Runner
 * Minutely-Cron: Findet neue Space-Posts die noch nicht gepusht wurden.
 * Deckt ALLE Post-Quellen ab (PremiumContentEngine, Admin, API).
 */
function runSpacePostNotifications(): void
{
    try {
        $db = \Glulando\Core\Database::getInstance();

        // Posts der letzten 10 Minuten in Spaces, die noch nicht gepusht wurden
        $newPosts = $db->query(
            "SELECT p.id, p.webapp_id, p.space_id
             FROM posts p
             WHERE p.space_id IS NOT NULL
               AND p.moderation_status = 'approved'
               AND p.created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)
               AND p.id NOT IN (
                   SELECT CAST(JSON_EXTRACT(apq.body, '$.post_id') AS UNSIGNED)
                   FROM agent_push_queue apq
                   WHERE apq.push_type = 'space_post_check'
                   AND apq.created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
               )
             ORDER BY p.created_at DESC LIMIT 10"
        );

        $total = 0;
        foreach ($newPosts as $p) {
            $svc = new \Glulando\Services\SpaceNotificationService();
            $stats = $svc->onNewSpacePost((int)$p->id, (int)$p->webapp_id, (int)$p->space_id);
            $total += $stats['member_pushes'] + $stats['teaser_pushes'];

            // Markieren als geprueft
            $db->insert(
                "INSERT INTO agent_push_queue (webapp_id, user_id, push_type, title, body, scheduled_at, status, sent_at)
                 VALUES (?, 0, 'space_post_check', 'check', ?, NOW(), 'sent', NOW())",
                [(int)$p->webapp_id, json_encode(['post_id' => (int)$p->id])]
            );
        }

        if ($total > 0) echo "  SpacePush: {$total} gesendet (" . count($newPosts) . " Posts)\n";
    } catch (\Throwable $e) {
        echo "  SpacePush Error: " . $e->getMessage() . "\n";
    }
}
