<?php
/**
 * glulando — DSGVO Auto-Delete Runner v1.2 (2026-05-17)
 *
 * v1.2: + Platform-Course-Expire (zusaetzlicher Piggyback fuer globale Kurse)
 * v1.1: + Course-Subscription-Expire piggyback
 * v1.0: Initial - taeglich von run.php (mode='daily') aufgerufen.
 *
 * Cron-Setup: laeuft bereits via existierendem daily-Cron-Job
 *   /usr/bin/php /home/glulando/htdocs/glulando.de/src/cron/run.php daily
 */

function runDsgvoAutoDelete(): void
{
    try {
        $stats = \Glulando\Services\DsgvoAutoDeleteService::executePending();
        if ($stats['processed'] > 0 || $stats['failed'] > 0) {
            echo "  DSGVO Auto-Delete: {$stats['processed']} ausgef\u{00fc}hrt, {$stats['failed']} fehlgeschlagen\n";
        }
    } catch (\Throwable $e) {
        echo "  DSGVO Auto-Delete Error: " . $e->getMessage() . "\n";
    }

    // v1.1: Course-Subscription-Expire (Tenant-Kurse)
    try {
        $expired = (new \Glulando\Services\CourseSubscriptionService())->expireOverdue(0);
        if ($expired > 0) {
            echo "  Course-Subscription-Expire: {$expired} enrollments revoked\n";
        }
    } catch (\Throwable $e) {
        echo "  Course-Subscription-Expire Error: " . $e->getMessage() . "\n";
    }

    // v1.2: Platform-Course-Expire (Globale Kurse)
    try {
        $expired = (new \Glulando\Services\PlatformCourseService())->expireOverdue();
        if ($expired > 0) {
            echo "  Platform-Course-Expire: {$expired} enrollments revoked\n";
        }
    } catch (\Throwable $e) {
        echo "  Platform-Course-Expire Error: " . $e->getMessage() . "\n";
    }
}
