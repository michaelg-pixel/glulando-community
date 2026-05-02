<?php
/**
 * ai-label-backfill.php v1.0
 *
 * EU AI Act Art. 50 Compliance — Selbstheilender Backfill.
 *
 * Setzt fehlende Transparenz-Labels nach:
 *   - posts.is_ai_generated = 1 wenn fake_member_id IS NOT NULL
 *   - comments.is_ai_reply  = 1 wenn fake_member_id IS NOT NULL
 *
 * Hintergrund: Mehrere Insert-Pfade (FakeMemberCronService, ExpertReplyService,
 * MentionService, CoachingArmyService, AutoReplyQueue) — statt jeden einzeln
 * zu patchen, läuft dieser Job alle 5 Min und zieht Labels nach.
 *
 * Aufruf: Wird aus run.php (5-min-Tick) eingebunden.
 */

function runAiLabelBackfill(): void
{
    try {
        $db = \Glulando\Core\Database::getInstance();

        $p = $db->execute(
            "UPDATE posts
             SET is_ai_generated = 1
             WHERE fake_member_id IS NOT NULL
               AND (is_ai_generated = 0 OR is_ai_generated IS NULL)
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );

        $c = $db->execute(
            "UPDATE comments
             SET is_ai_reply = 1
             WHERE fake_member_id IS NOT NULL
               AND (is_ai_reply = 0 OR is_ai_reply IS NULL)
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );

        if ($p > 0 || $c > 0) {
            echo "  AiLabelBackfill: posts={$p}, comments={$c}\n";
        }
    } catch (\Throwable $e) {
        echo "  AiLabelBackfill Error: " . $e->getMessage() . "\n";
        error_log("[AiLabelBackfill] " . $e->getMessage());
    }
}
