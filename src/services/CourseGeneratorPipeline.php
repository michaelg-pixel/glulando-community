<?php
/**
 * glulando.de — Course Generator Pipeline v1.0
 * Orchestriert die komplette Video-Kurs-Erstellung:
 * 
 * 1. LLM → Kursstruktur + Skripte
 * 2. TTS → Voice-Over pro Kapitel
 * 3. fal.ai → Thumbnail + Kapitel-Bilder
 * 4. FFmpeg → Video rendern
 * 5. Bunny.net → Upload + Streaming
 * 6. DB → Kurs + Videos anlegen
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseGeneratorPipeline
{
    private Database $db;
    private int $webappId;
    private int $userId;
    private int $jobId;
    private string $voiceProvider;
    private array $voiceConfig;

    public function __construct(int $webappId, int $userId, string $voiceProvider = 'google', array $voiceConfig = [])
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
        $this->userId = $userId;
        $this->voiceProvider = $voiceProvider;
        $this->voiceConfig = $voiceConfig;
    }

    /**
     * Komplette Pipeline ausfuehren
     */
    public function execute(array $input): array
    {
        $chapters = max(3, min(15, (int)($input['chapters'] ?? 5)));
        $totalSteps = 1 + $chapters * 4; // structure + (script+tts+render+upload) per chapter

        // Job anlegen
        $this->jobId = $this->db->insert(
            "INSERT INTO content_generation_jobs (webapp_id, user_id, content_type, prompt, parameters, status, pipeline_step, pipeline_progress, pipeline_total, voice_provider, created_at, started_at)
             VALUES (?, ?, 'course_complete', ?, ?, 'processing', 'structure', 0, ?, ?, NOW(), NOW())",
            [$this->webappId, $this->userId, $input['topic'], json_encode($input), $totalSteps, $this->voiceProvider]
        );

        try {
            // ── SCHRITT 1: Kursstruktur + Skripte generieren ──
            $this->updateStep('structure', 0);
            $structure = $this->generateStructureAndScripts($input);
            if (!$structure) return $this->fail('Kursstruktur konnte nicht generiert werden.');
            $this->updateStep('structure_done', 1);

            // ── SCHRITT 2-5: Pro Kapitel: TTS → Bild → Video → Upload ──
            $chapterResults = [];
            $courseTitle = $structure['title'] ?? $input['topic'];
            $chaptersData = $structure['chapters'] ?? [];

            foreach ($chaptersData as $i => $chapter) {
                $chapNum = $i + 1;
                $chapTitle = $chapter['title'] ?? "Kapitel {$chapNum}";
                $script = $chapter['script'] ?? $chapter['script_outline'] ?? '';

                if (empty($script)) {
                    $chapterResults[] = ['chapter' => $chapNum, 'error' => 'Kein Skript vorhanden'];
                    continue;
                }

                // 2a) TTS — Voice-Over generieren
                $this->updateStep("tts_chapter_{$chapNum}", 1 + ($i * 4) + 1);
                $tts = TtsService::create($this->webappId, $this->voiceProvider);
                if (!$tts) return $this->fail("TTS-Provider '{$this->voiceProvider}' nicht verfuegbar.");

                $audioResult = $tts->synthesize($script);
                if (!$audioResult['success']) return $this->fail("TTS Kapitel {$chapNum}: " . $audioResult['error']);

                // 2b) Bild — Hintergrundbild fuer Kapitel
                $this->updateStep("image_chapter_{$chapNum}", 1 + ($i * 4) + 2);
                $imagePath = $this->generateChapterImage($chapTitle, $courseTitle, $chapNum, count($chaptersData));

                // 2c) Video — FFmpeg rendern
                $this->updateStep("render_chapter_{$chapNum}", 1 + ($i * 4) + 3);
                $renderer = new VideoRenderService();
                $videoResult = $renderer->render($imagePath, $audioResult['file'], [
                    'title' => $chapTitle,
                    'chapter_number' => $chapNum,
                    'total_chapters' => count($chaptersData),
                ]);
                if (!$videoResult['success']) return $this->fail("Render Kapitel {$chapNum}: " . $videoResult['error']);

                // 2d) Bunny.net — Upload
                $this->updateStep("upload_chapter_{$chapNum}", 1 + ($i * 4) + 4);
                $bunny = BunnyService::fromWebApp($this->webappId);
                $uploadResult = null;

                if ($bunny) {
                    $uploadResult = $bunny->uploadFile($videoResult['file'], "{$courseTitle} — {$chapTitle}");
                }

                $chapterResults[] = [
                    'chapter' => $chapNum,
                    'title' => $chapTitle,
                    'description' => $chapter['description'] ?? '',
                    'duration_seconds' => $videoResult['duration_seconds'],
                    'video_file' => $videoResult['file'],
                    'video_url' => $uploadResult['success'] ?? false ? $uploadResult['stream_url'] : null,
                    'embed_url' => $uploadResult['success'] ?? false ? $uploadResult['embed_url'] : null,
                    'bunny_video_id' => $uploadResult['video_id'] ?? null,
                    'is_free_preview' => $i === 0,
                ];

                // Audio-Datei aufraeumen
                @unlink($audioResult['file']);
            }

            // ── SCHRITT 6: Kurs + Videos in DB anlegen ──
            $this->updateStep('db_save', $totalSteps);
            $courseId = $this->saveCourseToDb($structure, $chapterResults, $input);

            // Thumbnail fuer Kurs generieren
            $thumbUrl = $this->generateCourseThumbnail($courseTitle);

            if ($thumbUrl) {
                $this->db->execute("UPDATE courses SET thumbnail_url = ? WHERE id = ?", [$thumbUrl, $courseId]);
            }

            // Job abschliessen
            $this->db->execute(
                "UPDATE content_generation_jobs SET status = 'completed', pipeline_step = 'done',
                 pipeline_progress = pipeline_total, result = ?, chapter_results = ?, completed_at = NOW()
                 WHERE id = ?",
                [json_encode($structure), json_encode($chapterResults), $this->jobId]
            );

            // Video-Dateien aufraeumen (Bunny hat sie jetzt)
            foreach ($chapterResults as $cr) {
                if (!empty($cr['video_file']) && file_exists($cr['video_file'])) @unlink($cr['video_file']);
            }

            return [
                'success' => true,
                'job_id' => $this->jobId,
                'course_id' => $courseId,
                'chapters_created' => count($chapterResults),
                'voice_provider' => $this->voiceProvider,
            ];

        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // SCHRITT 1: LLM — Struktur + Skripte
    // ═══════════════════════════════════════════════════════════

    private function generateStructureAndScripts(array $input): ?array
    {
        $topic = $input['topic'];
        $chapters = (int)($input['chapters'] ?? 5);
        $level = $input['level'] ?? 'beginner';
        $niche = $input['niche'] ?? '';
        $lessonsPerModule = (int)($input['lessons_per_module'] ?? 3);

        $system = "Du bist ein Experte fuer Online-Kurse. Erstelle einen Videokurs mit ausfuehrlichen Skripten.
WICHTIG: Antworte NUR mit validem JSON. Kein Markdown, keine Backticks.
Jedes Kapitel-Skript muss 800-1500 Woerter lang sein (fuer ca. 5-10 Minuten Voice-Over).
Sprache: Deutsch, professionell aber verstaendlich.";

        $user = "Erstelle einen Videokurs: \"{$topic}\"
Kapitel: {$chapters}, Level: {$level}" . ($niche ? ", Zielgruppe: {$niche}" : "") . "

JSON-Format:
{
  \"title\": \"Kurstitel\",
  \"description\": \"Beschreibung (3 Saetze)\",
  \"category\": \"Kategorie\",
  \"chapters\": [
    {
      \"title\": \"Kapitel 1: ...\",
      \"description\": \"Was der Zuschauer lernt\",
      \"script\": \"VOLLSTAENDIGES Sprecherskript fuer das Video. Mindestens 800 Woerter. Beginne mit einer Begruessung, erklaere das Thema ausfuehrlich mit Beispielen, und schliesse mit einer Zusammenfassung ab.\"
    }
  ],
  \"learning_outcomes\": [\"...\"]
}";

        // callAI aus ContentGeneratorController-Logik
        $keys = $this->loadApiKeys();
        $providers = $this->resolveProviders($keys);

        foreach ($providers as $p) {
            $result = $this->callProvider($p['name'], $p['key'], $p['model'], $system, $user);
            if ($result['success']) {
                return $this->parseJson($result['content']);
            }
        }
        return null;
    }

    // ═══════════════════════════════════════════════════════════
    // BILD-GENERIERUNG
    // ═══════════════════════════════════════════════════════════

    private function generateChapterImage(string $chapTitle, string $courseTitle, int $num, int $total): string
    {
        // Versuche fal.ai
        $keys = $this->loadApiKeys();
        $falKey = $keys->fal_api_key ?? null;

        if ($falKey && strlen($falKey) > 10) {
            $fal = new FalAiService($falKey);
            $result = $fal->generateImage(
                "Professional course slide background for chapter '{$chapTitle}' of online course '{$courseTitle}'. "
                . "Abstract, modern, dark blue gradient, no text, cinematic, 16:9 aspect ratio.",
                ['size' => 'landscape_16_9']
            );

            if ($result['success'] && !empty($result['data']['images'][0]['url'])) {
                $imgUrl = $result['data']['images'][0]['url'];
                $localFile = '/home/glulando/htdocs/glulando.de/storage/videos/' . uniqid('bg_') . '.jpg';
                $imgData = file_get_contents($imgUrl);
                if ($imgData) { file_put_contents($localFile, $imgData); return $localFile; }
            }
        }

        // Fallback: FFmpeg-generiertes Slide
        $renderer = new VideoRenderService();
        $slide = $renderer->generateSlideImage($chapTitle, "Kapitel {$num} von {$total}");
        return $slide ?: '';
    }

    private function generateCourseThumbnail(string $title): ?string
    {
        $keys = $this->loadApiKeys();
        $falKey = $keys->fal_api_key ?? null;
        if (!$falKey || strlen($falKey) < 10) return null;

        $fal = new FalAiService($falKey);
        $result = $fal->generateThumbnail($title);
        return $result['success'] ? ($result['data']['images'][0]['url'] ?? null) : null;
    }

    // ═══════════════════════════════════════════════════════════
    // DB SAVE
    // ═══════════════════════════════════════════════════════════

    private function saveCourseToDb(array $structure, array $chapters, array $input): int
    {
        $courseId = $this->db->insert(
            "INSERT INTO courses (webapp_id, title, description, category, access_level, status, created_by, created_at)
             VALUES (?, ?, ?, ?, 'member', 'draft', ?, NOW())",
            [$this->webappId, $structure['title'] ?? $input['topic'], $structure['description'] ?? '', $structure['category'] ?? '', $this->userId]
        );

        $videoIds = [];
        foreach ($chapters as $i => $ch) {
            if (empty($ch['title'])) continue;
            $vid = $this->db->insert(
                "INSERT INTO course_videos (course_id, title, description, video_url, duration_seconds, sort_order, is_free_preview, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                [$courseId, $ch['title'], $ch['description'] ?? '', $ch['embed_url'] ?? $ch['video_url'] ?? '', $ch['duration_seconds'] ?? 0, $i, $ch['is_free_preview'] ? 1 : 0]
            );
            $videoIds[] = $vid;
        }

        $this->db->execute("UPDATE courses SET video_ids = ? WHERE id = ?", [json_encode($videoIds), $courseId]);

        return $courseId;
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS (AI-Calls — gleiche Logik wie ContentGeneratorController)
    // ═══════════════════════════════════════════════════════════

    private function updateStep(string $step, int $progress): void
    {
        $this->db->execute(
            "UPDATE content_generation_jobs SET pipeline_step = ?, pipeline_progress = ? WHERE id = ?",
            [$step, $progress, $this->jobId]
        );
    }

    private function fail(string $error): array
    {
        $this->db->execute(
            "UPDATE content_generation_jobs SET status = 'failed', error_message = ?, completed_at = NOW() WHERE id = ?",
            [$error, $this->jobId]
        );
        return ['success' => false, 'error' => $error, 'job_id' => $this->jobId];
    }

    private function loadApiKeys(): object
    {
        $keys = $this->db->queryOne("SELECT * FROM webapp_api_configs WHERE webapp_id = ?", [$this->webappId]);
        if ($keys) return $keys;
        $platform = $this->db->query("SELECT `key`, `value` FROM platform_settings WHERE `key` IN ('fal_api_key','gemini_api_key','claude_api_key','openai_api_key')");
        $obj = new \stdClass();
        foreach ($platform as $p) $obj->{$p->key} = $p->value;
        return $obj;
    }

    private function resolveProviders(object $keys): array
    {
        $providers = [];
        if (($k = $keys->fal_api_key ?? null) && strlen($k) > 10) $providers[] = ['name' => 'fal', 'key' => $k, 'model' => 'fal-ai/any-llm'];
        if (($k = $keys->gemini_api_key ?? null) && strlen($k) > 10) $providers[] = ['name' => 'gemini', 'key' => $k, 'model' => 'gemini-2.0-flash'];
        if (($k = $keys->claude_api_key ?? null) && strlen($k) > 10) $providers[] = ['name' => 'claude', 'key' => $k, 'model' => 'claude-sonnet-4-5-20250929'];
        if (($k = $keys->openai_api_key ?? null) && strlen($k) > 10) $providers[] = ['name' => 'openai', 'key' => $k, 'model' => 'gpt-4o-mini'];
        return $providers;
    }

    private function callProvider(string $name, string $key, string $model, string $sys, string $usr): array
    {
        $payload = match ($name) {
            'fal' => ['model' => 'google/gemini-flash-2.0', 'prompt' => $usr, 'system_prompt' => $sys],
            'gemini' => ['system_instruction' => ['parts' => [['text' => $sys]]], 'contents' => [['role' => 'user', 'parts' => [['text' => $usr]]]], 'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 8192, 'responseMimeType' => 'application/json']],
            'claude' => ['model' => $model, 'max_tokens' => 8192, 'system' => $sys, 'messages' => [['role' => 'user', 'content' => $usr]]],
            'openai' => ['model' => $model, 'max_tokens' => 8192, 'messages' => [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $usr]], 'response_format' => ['type' => 'json_object']],
        };
        $url = match ($name) {
            'fal' => 'https://fal.run/fal-ai/any-llm',
            'gemini' => "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}",
            'claude' => 'https://api.anthropic.com/v1/messages',
            'openai' => 'https://api.openai.com/v1/chat/completions',
        };
        $headers = match ($name) {
            'fal' => ['Authorization: Key ' . $key, 'Content-Type: application/json'],
            'gemini' => ['Content-Type: application/json'],
            'claude' => ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'Content-Type: application/json'],
            'openai' => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
        };
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code >= 400) return ['success' => false, 'error' => "HTTP {$code}"];
        $data = json_decode($body, true);
        $text = match ($name) {
            'fal' => $data['output'] ?? null,
            'gemini' => $data['candidates'][0]['content']['parts'][0]['text'] ?? null,
            'claude' => $data['content'][0]['text'] ?? null,
            'openai' => $data['choices'][0]['message']['content'] ?? null,
        };
        return $text ? ['success' => true, 'content' => $text] : ['success' => false, 'error' => 'Keine Antwort'];
    }

    private function parseJson(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', $content);
        $clean = preg_replace('/\s*```$/m', '', trim($clean));
        $parsed = json_decode($clean, true);
        if (!$parsed && preg_match('/\{[\s\S]*\}/m', $clean, $m)) $parsed = json_decode($m[0], true);
        return $parsed;
    }

    /**
     * Fortschritt abfragen (fuer Polling)
     */
    public static function getProgress(int $jobId): ?array
    {
        $db = Database::getInstance();
        $job = $db->queryOne("SELECT status, pipeline_step, pipeline_progress, pipeline_total, voice_provider, error_message, chapter_results FROM content_generation_jobs WHERE id = ?", [$jobId]);
        if (!$job) return null;
        return [
            'status' => $job->status,
            'step' => $job->pipeline_step,
            'progress' => (int)$job->pipeline_progress,
            'total' => (int)$job->pipeline_total,
            'percent' => $job->pipeline_total > 0 ? round(($job->pipeline_progress / $job->pipeline_total) * 100) : 0,
            'voice_provider' => $job->voice_provider,
            'error' => $job->error_message,
            'chapters' => $job->chapter_results ? json_decode($job->chapter_results, true) : null,
        ];
    }
}
