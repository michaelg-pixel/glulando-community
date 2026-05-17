<?php
/**
 * glulando.de - Course Subscription Expire Runner v1.0
 *
 * Standalone-Cron-Task: Sucht abgelaufene Subscriptions und revoked Zugang.
 *
 * Auslagern aus run.php weil die Hauptdatei laut User-Memory nicht
 * partial-modifiziert werden soll. Wird via Crontab direkt aufgerufen
 * ODER spaeter in run.php als require_once eingebunden.
 *
 * Manueller Aufruf:
 *   php /home/glulando/htdocs/glulando.de/src/cron/course-subscription-expire-runner.php
 *
 * Crontab-Eintrag (1x taeglich um 03:30):
 *   30 3 * * * cd /home/glulando/htdocs/glulando.de && php src/cron/course-subscription-expire-runner.php >> /var/log/glulando-cron.log 2>&1
 *
 * Alternativ-Integration in run.php:
 *   require_once __DIR__ . '/course-subscription-expire-runner.php';
 *   if ($mode === 'daily') { runCourseSubscriptionExpire(); }
 */

// Standalone-Modus: autoload + env laden wenn nicht schon via run.php
if (!function_exists('runCourseSubscriptionExpire')) {

    if (!class_exists('Glulando\\Core\\Database')) {
        require_once __DIR__ . '/../../vendor/autoload.php';
        $envFile = __DIR__ . '/../../.env';
        if (file_exists($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
                [$k, $v] = explode('=', $line, 2);
                $k = trim($k); $v = trim($v, " \t\n\r\0\x0B\"'");
                if (!isset($_ENV[$k])) { $_ENV[$k] = $v; putenv("{$k}={$v}"); }
            }
        }
    }

    /**
     * Iteriert ueber alle aktiven Webapps und ruft expireOverdue() auf.
     * Cancelled-Subscriptions mit next_billing_at < NOW() -> revoked.
     * past_due-Subscriptions mit last_payment_at < NOW()-3 Tage -> revoked.
     */
    function runCourseSubscriptionExpire(): void
    {
        try {
            $db = \Glulando\Core\Database::getInstance();
            $svc = new \Glulando\Services\CourseSubscriptionService();

            // Global ueber alle Webapps - der Service filtert intern bei Bedarf
            $total = $svc->expireOverdue(0);

            if ($total > 0) {
                echo "  Course-Subscription-Expire: {$total} enrollments revoked\n";
            }
        } catch (\Throwable $e) {
            echo "  Course-Subscription-Expire Error: " . $e->getMessage() . "\n";
            error_log("[CourseSubExpire] " . $e->getMessage());
        }
    }
}

// Direkter CLI-Aufruf: Funktion sofort starten
if (PHP_SAPI === 'cli' && isset($argv[0]) && basename($argv[0]) === 'course-subscription-expire-runner.php') {
    echo "[" . date('Y-m-d H:i:s') . "] CourseSubscriptionExpire startet...\n";
    runCourseSubscriptionExpire();
    echo "[" . date('Y-m-d H:i:s') . "] Fertig.\n";
}
