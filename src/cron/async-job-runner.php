<?php
/**
 * glulando.de — Async Job Queue Runner v1.0
 * Verarbeitet pending async_jobs (pptx_render, vsl_render)
 * Wird aus run.php minutely aufgerufen
 */

function runAsyncJobWorker(): void
{
    $script = dirname(__DIR__, 2) . '/scripts/job-worker.php';
    if (!file_exists($script)) { echo "  AsyncJobs: job-worker.php nicht gefunden\n"; return; }

    $db = \Glulando\Core\Database::getInstance();
    $pending = $db->queryOne("SELECT COUNT(*) as cnt FROM async_jobs WHERE status = 'pending' AND attempts < max_attempts");
    $count = (int)($pending->cnt ?? 0);
    if ($count === 0) return;

    // Lock pruefen — nur 1 Worker gleichzeitig
    $lockFile = sys_get_temp_dir() . '/gl_job_worker.lock';
    if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 600) return; // 10 Min Lock
    touch($lockFile);

    $php = PHP_BINARY ?: '/usr/bin/php8.5';
    $cmd = sprintf('%s %s >> /var/log/glulando/job-worker.log 2>&1 &',
        escapeshellarg($php), escapeshellarg($script));
    exec($cmd);
    echo "  AsyncJobs: {$count} pending → Worker gestartet\n";
}
