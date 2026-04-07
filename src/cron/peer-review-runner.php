<?php
/**
 * peer-review-runner.php v1.1
 * v1.1: + runExpertTasks() — Task execution by Expert Agents (plans, checklists etc.)
 * v1.0: Called from run.php (hourly) — peer reviews need 8+ min delay after expert replies
 */

function runPeerReviews(): void
{
    try {
        $svc = new \Glulando\Services\FakeMemberPeerReviewService();
        $db = \Glulando\Core\Database::getInstance();
        $configs = $db->query("SELECT webapp_id FROM community_ai_config WHERE fake_members_enabled = 1");
        $total = 0;
        foreach ($configs as $cfg) {
            $total += $svc->handlePeerReviews((int)$cfg->webapp_id);
        }
        if ($total > 0) echo "  PeerReview: {$total} reviews\n";
    } catch (\Throwable $e) {
        echo "  PeerReview Error: " . $e->getMessage() . "\n";
    }
}

function runExpertTasks(): void
{
    try {
        $svc = new \Glulando\Services\FakeMemberTaskService();
        $db = \Glulando\Core\Database::getInstance();
        $configs = $db->query("SELECT webapp_id FROM community_ai_config WHERE fake_members_enabled = 1");
        $total = 0;
        foreach ($configs as $cfg) {
            $total += $svc->handleTaskRequests((int)$cfg->webapp_id);
        }
        if ($total > 0) echo "  ExpertTasks: {$total} tasks executed\n";
    } catch (\Throwable $e) {
        echo "  ExpertTasks Error: " . $e->getMessage() . "\n";
    }
}
