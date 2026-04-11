<?php
/**
 * glulando.de — Async Job Runner v1.1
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

        // Lock — nur 1 Worker gleichzeitig
        $lockFile = sys_get_temp_dir() . '/gl_async_worker.lock';
        if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 600) {
            return; // Anderer Worker laeuft noch (max 10 Min)
        }
        touch($lockFile);

        // Stuck Jobs zuruecksetzen (>30 Min processing)
        $db->execute(
            "UPDATE async_jobs SET status = 'pending' WHERE status = 'processing' AND started_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)"
        );

        // Max 2 Jobs pro Durchlauf
        $jobs = $db->query(
            "SELECT * FROM async_jobs WHERE status = 'pending' AND attempts < max_attempts ORDER BY created_at ASC LIMIT 2"
        );

        if (empty($jobs)) { @unlink($lockFile); return; }

        echo "  AsyncJobs: " . count($jobs) . " pending\n";

        // job-worker.php Funktionen laden (enthaelt processVslRender)
        $jobWorker = dirname(__DIR__, 2) . '/scripts/job-worker.php';

        foreach ($jobs as $job) {
            $jobId = (int)$job->id;
            echo "  Job #{$jobId} ({$job->job_type})...\n";

            $db->execute(
                "UPDATE async_jobs SET status = 'processing', started_at = NOW(), attempts = attempts + 1 WHERE id = ?",
                [$jobId]
            );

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
                    echo "  ✅ Job #{$jobId}: OK\n";
                } else {
                    $err = $result['error'] ?? 'Unbekannter Fehler';
                    $attempts = (int)$job->attempts + 1;
                    $newStatus = ($attempts >= (int)$job->max_attempts) ? 'failed' : 'pending';
                    $db->execute(
                        "UPDATE async_jobs SET status = ?, error_message = ? WHERE id = ?",
                        [$newStatus, $err, $jobId]
                    );
                    echo "  ❌ Job #{$jobId}: {$err}\n";
                }
            } catch (\Throwable $e) {
                $db->execute(
                    "UPDATE async_jobs SET status = 'failed', error_message = ? WHERE id = ?",
                    [$e->getMessage(), $jobId]
                );
                echo "  💥 Job #{$jobId}: {$e->getMessage()}\n";
            }
        }

        @unlink($lockFile);
    } catch (\Throwable $e) {
        echo "  AsyncJobWorker Error: " . $e->getMessage() . "\n";
        @unlink(sys_get_temp_dir() . '/gl_async_worker.lock');
    }
}
