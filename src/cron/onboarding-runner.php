<?php
/**
 * glulando.de — Onboarding Sequence Cron Wrapper v1.1
 * Inkludiert von cli/cron-hourly.php.
 *
 * v1.1 (20.08.2026): Stundenfilter von "nur 10:00" auf 8-20 Uhr erweitert.
 *      Grund: Day-0 (Community-Begruessung in der Vorstellungsrunde) selektiert
 *      im Service nur Member aus einem engen Zeitfenster. Zusammen mit dem
 *      1x-taeglichen Lauf wurde faktisch NUR begruesst, wer sich zwischen
 *      08:00 und 10:00 registriert hat — alle anderen fielen komplett raus
 *      (18./19./20.08.: 0 Begruessungen bei 15 Neuanmeldungen).
 *      Nachtstunden bleiben aus, damit keine Pushes um 03:00 rausgehen.
 *      Mengenbegrenzung + Idempotenz liegen im Service
 *      (LIMIT pro Lauf, NOT EXISTS auf agent_onboarding.day_number = 0).
 * v1.0: 7-Tage-Onboarding fuer neue Members (nur um 10:00).
 */

function runOnboardingSequence(): void
{
    $hour = (int)date('G');
    if ($hour < 8 || $hour > 20) return; // keine Pushes nachts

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
