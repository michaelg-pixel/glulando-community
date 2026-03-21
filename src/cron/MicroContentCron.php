<?php
/**
 * glulando.de — Micro Content Cron v1.0
 * Wird von run.php (hourly) aufgerufen.
 *
 * Zeitplan:
 *   08:00-09:00 → Daily Nuggets
 *   12:00-13:00 → Quiz des Tages
 *   Sonntag 18:00-19:00 → Wochen-Report
 *
 * Auslieferung: Push-Nachricht via SmartPushService
 */

namespace Glulando\Cron;

use Glulando\Core\Database;
use Glulando\Services\MicroContentService;
use Glulando\Services\SmartPushService;

class MicroContentCron
{
    public static function run(): array
    {
        $db = Database::getInstance();
        $hour = (int)date('G');
        $dayOfWeek = (int)date('w'); // 0=Sonntag
        $stats = ['nuggets' => 0, 'quizzes' => 0, 'reports' => 0, 'skipped' => 0];

        $webapps = $db->query("SELECT id, bubble_coach_name, name FROM webapps WHERE status = 'active'");
        $micro = new MicroContentService();
        $push = new SmartPushService();

        foreach ($webapps as $wa) {
            $coachName = $wa->bubble_coach_name ?: $wa->name ?: 'Coach';

            // RAG aktiv pruefen
            $ragSettings = $db->queryOne("SELECT rag_enabled FROM webapp_rag_settings WHERE webapp_id = ?", [$wa->id]);
            if (!$ragSettings || !$ragSettings->rag_enabled) continue;

            // Aktive Members holen (letzte 14 Tage aktiv)
            $members = $db->query(
                "SELECT u.id, u.first_name, u.name FROM users u
                 WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
                 AND u.role = 'member'
                 AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
                 LIMIT 50",
                [$wa->id]
            );

            foreach ($members as $member) {
                // Daily Nugget: 08:00-09:00
                if ($hour >= 8 && $hour < 9) {
                    $nugget = $micro->generateDailyNugget($wa->id, $member->id, $coachName);
                    if ($nugget) {
                        $push->schedule($wa->id, $member->id, 'daily_nugget', $coachName, $nugget['body'], '/courses');
                        $stats['nuggets']++;
                    } else {
                        $stats['skipped']++;
                    }
                }

                // Quiz: 12:00-13:00
                if ($hour >= 12 && $hour < 13) {
                    $quiz = $micro->generateQuiz($wa->id, $member->id, $coachName);
                    if ($quiz) {
                        $body = $quiz['body'] . "\n" . implode(' ', $quiz['quiz']['options'] ?? []);
                        $push->schedule($wa->id, $member->id, 'daily_quiz', $coachName, mb_substr($body, 0, 200), '/courses');
                        $stats['quizzes']++;
                    } else {
                        $stats['skipped']++;
                    }
                }

                // Wochen-Report: Sonntag 18:00-19:00
                if ($dayOfWeek === 0 && $hour >= 18 && $hour < 19) {
                    $report = $micro->generateWeeklyReport($wa->id, $member->id, $coachName);
                    if ($report) {
                        $push->schedule($wa->id, $member->id, 'weekly_report', "Deine Woche mit {$coachName}", mb_substr($report['body'], 0, 200), '/dashboard');
                        $stats['reports']++;
                    } else {
                        $stats['skipped']++;
                    }
                }

                usleep(200000); // 200ms zwischen Members (API-Rate-Limit)
            }
        }

        return $stats;
    }
}
