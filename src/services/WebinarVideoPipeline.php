<?php
/**
 * WebinarVideoPipeline v1.0
 * Vollautomatische Webinar-Video-Erstellung
 *
 * Pipeline: Skript → Abschnitte → TTS-Audio → Slide-Bilder → 
 *           FFmpeg-Video pro Abschnitt → Concat → Untertitel (SRT) →
 *           Bunny.net Upload → video_url + Status update
 *
 * Wird per CLI aufgerufen: cli/webinar-video.php <webinar_id>
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarVideoPipeline
{
    private Database $db;
    private int $webinarId;
    private int $webappId;
    private string $workDir;
    private array $log = [];

    private const BASE_DIR = '/home/glulando/htdocs/glulando.de/storage/webinar-videos';

    public function __construct(int $webinarId)
    {
        $this->db = Database::getInstance();
        $this->webinarId = $webinarId;
        $this->workDir = self::BASE_DIR . '/' . $webinarId;
        if (!is_dir($this->workDir)) @mkdir($this->workDir, 0755, true);
    }

    /**
     * Komplette Pipeline ausfuehren
     * @return array{success: bool, video_url?: string, error?: string}
     */
    public function run(): array
    {
        $this->log('Pipeline gestartet');

        // 1. Webinar + Skript laden
        $w = $this->db->queryOne("SELECT * FROM webinars WHERE id = ?", [$this->webinarId]);
        if (!$w) return $this->fail('Webinar nicht gefunden');
        $this->webappId = (int)$w->webapp_id;

        $script = $this->db->queryOne(
            "SELECT script_text, script_outline FROM webinar_scripts WHERE webinar_id = ? ORDER BY id DESC LIMIT 1",
            [$this->webinarId]
        );
        if (!$script || empty($script->script_text)) return $this->fail('Kein Skript vorhanden');

        // Status auf 'rendering'
        $this->db->execute("UPDATE webinars SET status = 'rendering' WHERE id = ?", [$this->webinarId]);

        // 2. Skript in Abschnitte aufteilen
        $sections = $this->splitScript($script->script_text);
        if (empty($sections)) return $this->fail('Skript konnte nicht aufgeteilt werden');
        $this->log(count($sections) . ' Abschnitte erkannt');

        // 3. Outline laden fuer Slide-Titel
        $outline = json_decode($script->script_outline ?: '[]', true) ?: [];

        // 4. TTS-Provider holen
        $tts = TtsService::createBestAvailable($this->webappId);
        if (!$tts) return $this->fail('Kein TTS-Provider verfuegbar');

        // 5. Pro Abschnitt: Audio + Slide + Video
        $segmentFiles = [];
        $srtEntries = [];
        $totalDuration = 0;

        foreach ($sections as $i => $section) {
            $num = $i + 1;
            $title = $outline[$i]['title'] ?? "Abschnitt {$num}";
            $this->log("Abschnitt {$num}/{$num}: {$title}");

            // 5a. TTS Audio
            $audioFile = $this->workDir . "/audio_{$num}.mp3";
            $ttsResult = $tts->synthesize($section['text'], $audioFile);
            if (!$ttsResult['success']) {
                $this->log("TTS Fehler Abschnitt {$num}: " . ($ttsResult['error'] ?? ''));
                continue;
            }
            $audioDuration = $ttsResult['duration_seconds'];
            $this->log("Audio {$num}: {$audioDuration}s");

            // 5b. Slide-Bild generieren
            $renderer = new VideoRenderService();
            $slideImage = $renderer->generateSlideImage($title, $section['subtitle'] ?? '', [
                'bg_color_1' => '#0F172A',
                'bg_color_2' => '#1E40AF',
            ]);
            if (empty($slideImage)) {
                // Fallback: schwarzes Bild
                $slideImage = $this->generateBlackSlide();
            }

            // 5c. Video-Segment rendern
            $segmentFile = $this->workDir . "/segment_{$num}.mp4";
            $renderResult = $renderer->render($slideImage, $audioFile, [
                'title' => $title,
                'chapter_number' => $num,
                'total_chapters' => count($sections),
            ]);

            if (!$renderResult['success']) {
                $this->log("Render Fehler Abschnitt {$num}: " . ($renderResult['error'] ?? ''));
                continue;
            }

            // Segment umbenennen
            if ($renderResult['file'] !== $segmentFile) {
                rename($renderResult['file'], $segmentFile);
            }
            $segmentFiles[] = $segmentFile;

            // 5d. SRT-Eintrag (Untertitel)
            $srtEntries = array_merge($srtEntries,
                $this->generateSrtEntries($section['text'], $totalDuration, count($srtEntries))
            );

            $totalDuration += $audioDuration;

            // Temp Slide aufraeumen
            if ($slideImage && file_exists($slideImage)) @unlink($slideImage);
        }

        if (empty($segmentFiles)) return $this->fail('Keine Segmente gerendert');

        // 6. Segmente zusammenfuegen
        $this->log('Segmente zusammenfuegen...');
        $finalVideo = $this->workDir . '/webinar_final.mp4';
        $concatResult = $this->concatSegments($segmentFiles, $finalVideo);
        if (!$concatResult) return $this->fail('Concat fehlgeschlagen');

        // 7. SRT-Datei schreiben
        $srtFile = $this->workDir . '/subtitles.srt';
        $srtContent = $this->buildSrtFile($srtEntries);
        file_put_contents($srtFile, $srtContent);
        $this->log('Untertitel: ' . count($srtEntries) . ' Eintraege');

        // 8. Optional: Untertitel einbrennen (hardcoded subs)
        $finalWithSubs = $this->workDir . '/webinar_subs.mp4';
        $burnResult = $this->burnSubtitles($finalVideo, $srtFile, $finalWithSubs);
        $uploadFile = $burnResult ? $finalWithSubs : $finalVideo;

        // 9. Bunny.net Upload
        $this->log('Upload zu Bunny.net...');
        $bunny = BunnyService::fromWebApp($this->webappId);
        if (!$bunny) {
            // Kein Bunny → lokalen Pfad als Video-URL nutzen
            $publicPath = '/storage/webinar-videos/' . $this->webinarId . '/' . basename($uploadFile);
            $videoUrl = $publicPath;
            $this->log('Kein Bunny.net — lokaler Pfad: ' . $videoUrl);
        } else {
            $uploadResult = $bunny->uploadFile($uploadFile, $w->title . ' — Webinar');
            if (!$uploadResult['success']) return $this->fail('Bunny Upload: ' . ($uploadResult['error'] ?? ''));

            $videoUrl = $uploadResult['embed_url'];
            $videoId = $uploadResult['video_id'];
            $this->log('Bunny Upload OK: ' . $videoId);

            // Untertitel als Captions hinzufuegen (soft subs)
            if (!empty($srtContent)) {
                $bunny->addCaptions($videoId, $srtContent, 'de', 'Deutsch');
                $this->log('Bunny Captions hinzugefuegt');
            }
        }

        // 10. Webinar updaten
        $this->db->execute(
            "UPDATE webinars SET video_url = ?, status = 'upcoming', duration_minutes = ? WHERE id = ?",
            [$videoUrl, (int)ceil($totalDuration / 60), $this->webinarId]
        );
        $this->log("Fertig! video_url={$videoUrl}, Status=upcoming, Dauer={$totalDuration}s");

        // Temp-Segmente aufraeumen
        foreach ($segmentFiles as $f) @unlink($f);

        // Pipeline-Log speichern
        $this->savePipelineLog();

        return ['success' => true, 'video_url' => $videoUrl, 'duration' => $totalDuration];
    }

    // ═══════════════════════════════════════════════════════════
    //  SKRIPT AUFTEILEN
    // ═══════════════════════════════════════════════════════════

    private function splitScript(string $script): array
    {
        $sections = [];
        $parts = preg_split('/^##\s+(.+)$/m', $script, -1, PREG_SPLIT_DELIM_CAPTURE);

        // parts[0] = vor erstem ##, parts[1] = Titel 1, parts[2] = Text 1, ...
        for ($i = 1; $i < count($parts); $i += 2) {
            $title = trim($parts[$i]);
            $text = trim($parts[$i + 1] ?? '');
            if (empty($text) || mb_strlen($text) < 20) continue;
            $sections[] = ['title' => $title, 'subtitle' => '', 'text' => $text];
        }

        // Fallback: wenn keine ## gefunden, ganzen Text als 1 Abschnitt
        if (empty($sections) && mb_strlen($script) > 50) {
            $sections[] = ['title' => 'Webinar', 'subtitle' => '', 'text' => $script];
        }

        return $sections;
    }

    // ═══════════════════════════════════════════════════════════
    //  UNTERTITEL (SRT)
    // ═══════════════════════════════════════════════════════════

    private function generateSrtEntries(string $text, float $startOffset, int $indexOffset): array
    {
        $entries = [];
        $sentences = preg_split('/(?<=[.!?])\s+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $wordsPerSecond = 2.5; // durchschnittliche Sprechgeschwindigkeit
        $currentTime = $startOffset;

        foreach ($sentences as $sentence) {
            $sentence = trim($sentence);
            if (empty($sentence)) continue;

            $wordCount = str_word_count($sentence);
            $duration = max(1.5, $wordCount / $wordsPerSecond);

            // Lange Saetze aufteilen (max 80 Zeichen pro Untertitel)
            $chunks = $this->splitLongSentence($sentence, 80);

            $chunkDuration = $duration / count($chunks);
            foreach ($chunks as $chunk) {
                $entries[] = [
                    'index' => $indexOffset + count($entries) + 1,
                    'start' => $currentTime,
                    'end' => $currentTime + $chunkDuration,
                    'text' => $chunk,
                ];
                $currentTime += $chunkDuration;
            }
        }

        return $entries;
    }

    private function splitLongSentence(string $sentence, int $maxChars): array
    {
        if (mb_strlen($sentence) <= $maxChars) return [$sentence];
        $words = explode(' ', $sentence);
        $chunks = [];
        $current = '';
        foreach ($words as $word) {
            if (mb_strlen($current . ' ' . $word) > $maxChars && $current !== '') {
                $chunks[] = trim($current);
                $current = $word;
            } else {
                $current .= ($current ? ' ' : '') . $word;
            }
        }
        if ($current) $chunks[] = trim($current);
        return $chunks;
    }

    private function buildSrtFile(array $entries): string
    {
        $srt = '';
        foreach ($entries as $e) {
            $srt .= $e['index'] . "\n";
            $srt .= $this->formatSrtTime($e['start']) . ' --> ' . $this->formatSrtTime($e['end']) . "\n";
            $srt .= $e['text'] . "\n\n";
        }
        return $srt;
    }

    private function formatSrtTime(float $seconds): string
    {
        $h = floor($seconds / 3600);
        $m = floor(($seconds % 3600) / 60);
        $s = floor($seconds % 60);
        $ms = round(($seconds - floor($seconds)) * 1000);
        return sprintf('%02d:%02d:%02d,%03d', $h, $m, $s, $ms);
    }

    // ═══════════════════════════════════════════════════════════
    //  VIDEO-CONCAT + UNTERTITEL EINBRENNEN
    // ═══════════════════════════════════════════════════════════

    private function concatSegments(array $files, string $outFile): bool
    {
        $listFile = $this->workDir . '/concat.txt';
        $lines = array_map(fn($f) => "file '" . addslashes($f) . "'", $files);
        file_put_contents($listFile, implode("\n", $lines));

        $cmd = sprintf(
            'ffmpeg -y -f concat -safe 0 -i %s -c copy -movflags +faststart %s 2>&1',
            escapeshellarg($listFile), escapeshellarg($outFile)
        );
        exec($cmd, $output, $code);
        @unlink($listFile);

        return $code === 0 && file_exists($outFile);
    }

    private function burnSubtitles(string $videoFile, string $srtFile, string $outFile): bool
    {
        if (!file_exists($srtFile) || filesize($srtFile) < 10) return false;

        $cmd = sprintf(
            'ffmpeg -y -i %s -vf "subtitles=%s:force_style=\'FontSize=22,PrimaryColour=&H00FFFFFF,OutlineColour=&H80000000,Outline=2,Shadow=1,MarginV=40\'" '
            . '-c:v libx264 -preset fast -crf 23 -c:a copy -movflags +faststart %s 2>&1',
            escapeshellarg($videoFile),
            escapeshellarg($srtFile),
            escapeshellarg($outFile)
        );
        exec($cmd, $output, $code);

        return $code === 0 && file_exists($outFile);
    }

    private function generateBlackSlide(): string
    {
        $file = $this->workDir . '/black_slide.png';
        exec("ffmpeg -y -f lavfi -i color=c=#0F172A:s=1920x1080:d=1 -frames:v 1 " . escapeshellarg($file) . " 2>&1");
        return file_exists($file) ? $file : '';
    }

    // ═══════════════════════════════════════════════════════════
    //  LOGGING
    // ═══════════════════════════════════════════════════════════

    private function log(string $msg): void
    {
        $ts = date('H:i:s');
        $this->log[] = "[{$ts}] {$msg}";
        error_log("WebinarVideo #{$this->webinarId}: {$msg}");
    }

    private function fail(string $error): array
    {
        $this->log("FEHLER: {$error}");
        $this->db->execute("UPDATE webinars SET status = 'draft' WHERE id = ?", [$this->webinarId]);
        $this->savePipelineLog();
        return ['success' => false, 'error' => $error];
    }

    private function savePipelineLog(): void
    {
        try {
            $logText = implode("\n", $this->log);
            $this->db->execute(
                "UPDATE webinar_scripts SET pipeline_log = ?, updated_at = NOW() WHERE webinar_id = ?",
                [$logText, $this->webinarId]
            );
        } catch (\Throwable $e) {}
    }
}
