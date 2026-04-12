    private function triggerBackgroundTranscribe(int $courseId): void
    {
        $scriptPath = dirname(__DIR__, 2) . '/scripts/auto-transcribe.php';
        if (!file_exists($scriptPath)) return;
        // Lock 60s (statt 300s) — schnelle Folge-Saves triggern nach kurzer Wartezeit
        $lockFile = sys_get_temp_dir() . "/gl_transcribe_{$courseId}.lock";
        if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 60) return;
        touch($lockFile);
        $php = PHP_BINARY ?: '/usr/bin/php8.5';
        exec(sprintf('%s %s %d >> /var/log/php8.5-fpm-errors.log 2>&1 &', escapeshellarg($php), escapeshellarg($scriptPath), $courseId));
    }