<?php
/**
 * glulando.de — Feed Reactions + Buddy Cleanup Cron Wrapper
 * Inkludiert von cron-hourly.php.
 * Feed-Reactions: 2x taeglich (10:00 + 16:00)
 * Buddy-Cleanup: abgelaufene Matches markieren
 */

function runFeedReactions(): void
{
    $hour = (int)date('G');
    if ($hour !== 10 && $hour !== 16) return;

    $db = \Glulando\Core\Database::getInstance();
    $webapps = $db->query("SELECT id, bubble_coach_name, name FROM webapps WHERE status = 'active'");
    $total = 0;

    foreach ($webapps as $wa) {
        try {
            $coachName = $wa->bubble_coach_name ?: $wa->name ?: 'Coach';
            $svc = new \Glulando\Services\FeedReactionService();
            $stats = $svc->processWebapp($wa->id, $coachName);
            $total += $stats['reacted'];
        } catch (\Throwable $e) {
            echo "  FeedReaction Error (webapp {$wa->id}): " . $e->getMessage() . "\n";
        }
    }

    if ($total > 0) echo "  FeedReactions: {$total} Kommentare\n";

    // Buddy-Cleanup: alte Suggestions expiren
    try {
        $expired = $db->execute(
            "UPDATE buddy_matches SET status = 'expired' WHERE status = 'suggested' AND suggested_at < DATE_SUB(NOW(), INTERVAL 14 DAY)"
        );
        if ($expired > 0) echo "  Buddy Cleanup: {$expired} expired\n";
    } catch (\Throwable $e) {}
}
