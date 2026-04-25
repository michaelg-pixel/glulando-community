<?php
/**
 * glulando.de — Challenge Evaluator Cron Runner v1.0
 * Bewertet abgelaufene community_challenges (deadline <= NOW + status='active')
 * und vergibt Punkte (gamification_points) an Sieger + Teilnehmer.
 *
 * Aufruf: aus src/cron/run.php im hourly-Mode via runChallengeEvaluation()
 */

use Glulando\Services\ChallengeEvaluatorService;

function runChallengeEvaluation(): void
{
    try {
        $svc = new ChallengeEvaluatorService();
        $count = $svc->evaluateExpired();
        if ($count > 0) {
            echo "  Challenge-Evaluator: {$count} Challenges ausgewertet\n";
        }
    } catch (\Throwable $e) {
        echo "  Challenge-Evaluator Error: " . $e->getMessage() . "\n";
    }
}
