<?php
/**
 * glulando.de — Async Job Runner v1.3
 * v1.3: pptx_parse als bekannten Typ — wird synchron vom Controller verarbeitet,
 *       Cron markiert nur als completed wenn noch pending (Fallback)
 * v1.2: Lock-Timeout auf 30 Min fuer lange PPTX-Renders, set_time_limit(0)
 * v1.1: Standalone-faehig — kann direkt als Cron oder aus run.php aufgerufen werden
 * Verarbeitet async_jobs Queue (pptx_render, vsl_render)
 *
 * Standalone: php src/cron/async-job-runner.php
 * Crontab:    * * * * * php /home/glulando/htdocs/glulando.de/src/cron/async-job-runner.php >> /var/log/glulando/job-worker.log 2>&1
 */

// Standalone-Bootstrap wenn direkt aufgerufen
if (php_sapi_name() === 'cli' && realpath(__FILE__) === realpath($argv[0] ?? '')) {
    $envFile = dirname(__DIR__, 2) . '/.env';
    if (file_exists($envFile)) {
        foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
            [$key, $val] = explode('=', $line, 2);
            $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
            if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
        }
    }
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
    if (empty($_SERVER['DOCUMENT_ROOT'])) {
        $_SERVER['DOCUMENT_ROOT'] = '/home/glulando/htdocs/glulando.de/public';
    }
    echo "[" . date('Y-m-d H:i:s') . "] Async Job Runner standalone\n";
    runAsyncJobWorker();
    exit(0);
}

// pptx-render-processor einbinden
$pptxProcessor = dirname(__DIR__, 2) . '/scripts/pptx-render-processor.php';
if (file_exists($pptxProcessor) && !function_exists('processPptxRender')) {
    require_once $pptxProcessor;
}

function runAsyncJobWorker(): void
{
    try {
        if (empty($_SERVER['DOCUMENT_ROOT'])) {
            $_SERVER['DOCUMENT_ROOT'] = '/home/glulando/htdocs/glulando.de/public';
        }

        $db = \Glulando\Core\Database::getInstance();

        // v1.2: Lock auf 30 Min — PPTX-Renders brauchen laenger
        $lockFile = sys_get_temp_dir() . '/gl_async_worker.lock';
        if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 1800) {
            return;
        }
        touch($lockFile);

        // v1.2: Kein Zeitlimit fuer CLI
        set_time_limit(0);
        ignore_user_abort(true);

        // Stuck Jobs zuruecksetzen (>45 Min processing) — aber NICHT pptx_parse (synchron)
        $db->execute(
            "UPDATE async_jobs SET status = 'pending' WHERE status = 'processing' AND job_type != 'pptx_parse' AND started_at < DATE_SUB(NOW(), INTERVAL 45 MINUTE)"
        );

        // Max 1 Render-Job gleichzeitig (CPU-intensiv)
        // v1.3: pptx_parse ausschliessen — wird synchron vom Controller verarbeitet
        $jobs = $db->query(
            "SELECT * FROM async_jobs WHERE status = 'pending' AND job_type != 'pptx_parse' AND attempts < max_attempts ORDER BY created_at ASC LIMIT 1"
        );

        if (empty($jobs)) { @unlink($lockFile); return; }

        echo "  AsyncJobs: " . count($jobs) . " pending\n";

        foreach ($jobs as $job) {
            $jobId = (int)$job->id;
            echo "  Job #{$jobId} ({$job->job_type})...\n";

            $db->execute(
                "UPDATE async_jobs SET status = 'processing', started_at = NOW(), attempts = attempts + 1 WHERE id = ?",
                [$jobId]
            );

            // v1.2: Lock regelmaessig erneuern damit kein zweiter Worker startet
            touch($lockFile);

            try {
                $payload = json_decode($job->payload, true) ?: [];

                $result = match ($job->job_type) {
                    'pptx_render' => function_exists('processPptxRender')
                        ? processPptxRender($db, (int)$job->webapp_id, (int)$job->user_id, $payload)
                        : ['success' => false, 'error' => 'processPptxRender nicht verfuegbar'],
                    'vsl_render'  => function_exists('processVslRender')
                        ? processVslRender($db, (int)$job->webapp_id, (int)$job->user_id, $payload)
                        : ['success' => false, 'error' => 'processVslRender nicht verfuegbar'],
                    default => ['success' => false, 'error' => "Unbekannter Job-Typ: {$job->job_type}"],
                };

                if ($result['success'] ?? false) {
                    $db->execute(
                        "UPDATE async_jobs SET status = 'completed', result = ?, completed_at = NOW() WHERE id = ?",
                        [json_encode($result), $jobId]
                    );
                    echo "  Job #{$jobId}: OK\n";
                } else {
                    $err = $result['error'] ?? 'Unbekannter Fehler';
                    $attempts = (int)$job->attempts + 1;
                    $newStatus = ($attempts >= (int)$job->max_attempts) ? 'failed' : 'pending';
                    $db->execute(
                        "UPDATE async_jobs SET status = ?, error_message = ? WHERE id = ?",
                        [$newStatus, $err, $jobId]
                    );
                    echo "  Job #{$jobId}: {$err}\n";
                }
            } catch (\Throwable $e) {
                $db->execute(
                    "UPDATE async_jobs SET status = 'failed', error_message = ? WHERE id = ?",
                    [$e->getMessage(), $jobId]
                );
                echo "  Job #{$jobId} Exception: {$e->getMessage()}\n";
            }
        }

        @unlink($lockFile);
    } catch (\Throwable $e) {
        echo "  AsyncJobWorker Error: " . $e->getMessage() . "\n";
        @unlink(sys_get_temp_dir() . '/gl_async_worker.lock');
    }
}
