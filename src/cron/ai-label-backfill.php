<?php
/**
 * ai-label-backfill.php v1.1
 *
 * EU AI Act Art. 50 Compliance — Selbstheilender Backfill.
 *
 * v1.1 (2026-05-27): + 2 zusaetzliche Regeln (Defense-in-Depth).
 *   Trigger war Post 1809: AutopilotService::createFeedPost() schrieb unter
 *   Coach-Account, ohne fake_member_id, ohne metadata, is_ai_generated=0.
 *   Quelle ist gefixed (AutopilotService v1.1) — Backfill faengt jetzt
 *   zusaetzlich:
 *     (B) Posts mit display_name_override IS NOT NULL  (Author-Override =
 *         per Definition KI-Identitaet, nie ein echter User-Post)
 *     (C) Posts deren created_at sekundengenau mit einem
 *         autopilot_log.feed_post-Eintrag matched (sicher: nur Autopilot
 *         logged dort mit dieser action_type)
 *
 * Originale Regel:
 *   - posts.is_ai_generated = 1 wenn fake_member_id IS NOT NULL
 *   - comments.is_ai_reply  = 1 wenn fake_member_id IS NOT NULL
 *
 * Hintergrund: Mehrere Insert-Pfade (FakeMemberCronService, ExpertReplyService,
 * MentionService, CoachingArmyService, AutoReplyQueue, AutopilotService) —
 * statt jeden einzeln zu patchen, laeuft dieser Job alle 5 Min und zieht
 * Labels nach.
 *
 * Aufruf: Wird aus run.php (5-min-Tick) eingebunden.
 */

function runAiLabelBackfill(): void
{
    try {
        $db = \Glulando\Core\Database::getInstance();

        // Regel A: fake_member_id IS NOT NULL  (Original)
        $pA = $db->execute(
            "UPDATE posts
             SET is_ai_generated = 1
             WHERE fake_member_id IS NOT NULL
               AND (is_ai_generated = 0 OR is_ai_generated IS NULL)
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );

        // Regel B (v1.1): display_name_override IS NOT NULL
        // Begruendung: Override = KI-Identitaet, nie echter User-Post.
        $pB = $db->execute(
            "UPDATE posts
             SET is_ai_generated = 1
             WHERE display_name_override IS NOT NULL
               AND TRIM(display_name_override) <> ''
               AND (is_ai_generated = 0 OR is_ai_generated IS NULL)
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );

        // Regel C (v1.1): autopilot_log.feed_post-Match per Sekunde + webapp_id
        // Begruendung: AutopilotService::createFeedPost loggt unmittelbar nach
        // dem posts-INSERT mit action_type='feed_post'. Match auf
        // (webapp_id, created_at) ist deterministisch.
        $pC = $db->execute(
            "UPDATE posts p
             JOIN autopilot_log al
               ON al.webapp_id = p.webapp_id
              AND al.action_type = 'feed_post'
              AND ABS(TIMESTAMPDIFF(SECOND, al.created_at, p.created_at)) <= 2
             SET p.is_ai_generated = 1
             WHERE (p.is_ai_generated = 0 OR p.is_ai_generated IS NULL)
               AND p.created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );

        $c = $db->execute(
            "UPDATE comments
             SET is_ai_reply = 1
             WHERE fake_member_id IS NOT NULL
               AND (is_ai_reply = 0 OR is_ai_reply IS NULL)
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );

        $pTotal = (int)$pA + (int)$pB + (int)$pC;
        if ($pTotal > 0 || $c > 0) {
            echo "  AiLabelBackfill: posts={$pTotal} (A={$pA},B={$pB},C={$pC}), comments={$c}\n";
        }
    } catch (\Throwable $e) {
        echo "  AiLabelBackfill Error: " . $e->getMessage() . "\n";
        error_log("[AiLabelBackfill] " . $e->getMessage());
    }
}
