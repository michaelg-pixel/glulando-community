<?php
/**
 * glulando.de — Onboarding Sequence Cron Wrapper
 * Inkludiert von cron-hourly.php.
 * Fuehrt 7-Tage-Onboarding fuer neue Members aus (um 10:00).
 */

function runOnboardingSequence(): void
{
    $hour = (int)date('G');
    if ($hour !== 10) return; // Nur um 10:00

    $db = \Glulando\Core\Database::getInstance();
    $webapps = $db->query("SELECT id, bubble_coach_name, name FROM webapps WHERE status = 'active'");
    $totalProcessed = 0;

    foreach ($webapps as $wa) {
        try {
            $coachName = $wa->bubble_coach_name ?: $wa->name ?: 'Coach';
            $svc = new \Glulando\Services\OnboardingSequenceService();
            $stats = $svc->processAll($wa->id, $coachName);
            $totalProcessed += $stats['processed'];
        } catch (\Throwable $e) {
            echo "  Onboarding Error (webapp {$wa->id}): " . $e->getMessage() . "\n";
        }
    }

    if ($totalProcessed > 0) {
        echo "  Onboarding: {$totalProcessed} Steps verarbeitet\n";
    }
}
