<?php
/**
 * glulando.de — Community Push Runner
 * Minutely-Cron: Coach-Posts, Gamification, Reactions, Space-Posts.
 * Ersetzt den separaten space-push-runner.
 */
function runCommunityPush(): void
{
    try {
        $svc = new \Glulando\Services\CommunityPushService();
        $s = $svc->run();
        $total = $s['coach_posts'] + $s['points'] + $s['reactions'] + $s['space_posts'];
        if ($total > 0) {
            $parts = [];
            if ($s['coach_posts']) $parts[] = "{$s['coach_posts']} Coach";
            if ($s['points']) $parts[] = "{$s['points']} Punkte";
            if ($s['reactions']) $parts[] = "{$s['reactions']} React";
            if ($s['space_posts']) $parts[] = "{$s['space_posts']} Space";
            echo "  CommunityPush: " . implode(', ', $parts) . "\n";
        }
    } catch (\Throwable $e) {
        echo "  CommunityPush Error: " . $e->getMessage() . "\n";
    }
}
