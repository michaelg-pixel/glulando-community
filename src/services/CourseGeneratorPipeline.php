<?php
/**
 * glulando.de — Course Generator Pipeline v1.2
 * v1.2: Modul-Struktur (Module → Lektionen), Limit 30 Videos
 * v1.1: Alle Keys via IntegrationKeyHelper
 * 
 * 1. LLM → Kursstruktur + Skripte
 * 2. TTS → Voice-Over pro Lektion
 * 3. fal.ai → Thumbnail + Bilder
 * 4. FFmpeg → Video rendern
 * 5. Bunny.net → Upload
 * 6. DB → Kurs + Module + Videos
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

    public function execute(array $input): array
    {
        $chapters = max(3, min(30, (int)($input['chapters'] ?? 5)));
        $totalSteps = 1 + $chapters * 4;

        $this->jobId = $this->db->insert(
            "INSERT INTO content_generation_jobs (webapp_id, user_id, content_type, prompt, parameters, status, pipeline_step, pipeline_progress, pipeline_total, voice_provider, created_at, started_at)
             VALUES (?, ?, 'course_complete', ?, ?, 'processing', 'structure', 0, ?, ?, NOW(), NOW())",
            [$this->webappId, $this->userId, $input['topic'], json_encode($input), $totalSteps, $this->voiceProvider]
        );

        try {
            $this->updateStep('structure', 0);
            $structure = $this->generateStructureAndScripts($input);
            if (!$structure) return $this->fail('Kursstruktur konnte nicht generiert werden.');
            $this->updateStep('structure_done', 1);

            $chapterResults = [];
            $courseTitle = $structure['title'] ?? $input['topic'];
            $chaptersData = $structure['chapters'] ?? [];

            foreach ($chaptersData as $i => $chapter) {
                $chapNum = $i + 1;
                $chapTitle = $chapter['title'] ?? "Lektion {$chapNum}";
                $script = $chapter['script'] ?? '';
                if (empty($script)) { $chapterResults[] = ['chapter'=>$chapNum,'error'=>'Kein Skript']; continue; }

                $this->updateStep("tts_{$chapNum}", 1 + ($i*4) + 1);
                $tts = TtsService::create($this->webappId, $this->voiceProvider);
                if (!$tts) return $this->fail("TTS '{$this->voiceProvider}' nicht verfuegbar.");
                $audioResult = $tts->synthesize($script);
                if (!$audioResult['success']) return $this->fail("TTS Lektion {$chapNum}: " . $audioResult['error']);

                $this->updateStep("image_{$chapNum}", 1 + ($i*4) + 2);
                $imagePath = $this->generateChapterImage($chapTitle, $courseTitle, $chapNum, count($chaptersData));

                $this->updateStep("render_{$chapNum}", 1 + ($i*4) + 3);
                $renderer = new VideoRenderService();
                $videoResult = $renderer->render($imagePath, $audioResult['file'], [
                    'title' => $chapTitle, 'chapter_number' => $chapNum, 'total_chapters' => count($chaptersData),
                ]);
                if (!$videoResult['success']) return $this->fail("Render Lektion {$chapNum}: " . $videoResult['error']);

                $this->updateStep("upload_{$chapNum}", 1 + ($i*4) + 4);
                $bunny = BunnyService::fromWebApp($this->webappId);
                $uploadResult = $bunny ? $bunny->uploadFile($videoResult['file'], "{$courseTitle} — {$chapTitle}") : null;

                $chapterResults[] = [
                    'chapter' => $chapNum, 'title' => $chapTitle,
                    'description' => $chapter['description'] ?? '', 'script' => $script,
                    'module_title' => $chapter['_module_title'] ?? null,
                    'module_index' => $chapter['_module_index'] ?? null,
                    'duration_seconds' => $videoResult['duration_seconds'],
                    'video_file' => $videoResult['file'],
                    'video_url' => $uploadResult['success'] ?? false ? $uploadResult['stream_url'] : null,
                    'embed_url' => $uploadResult['success'] ?? false ? $uploadResult['embed_url'] : null,
                    'bunny_video_id' => $uploadResult['video_id'] ?? null,
                    'is_free_preview' => $i === 0,
                ];
                @unlink($audioResult['file']);
            }

            $this->updateStep('db_save', $totalSteps);
            $courseId = $this->saveCourseToDb($structure, $chapterResults, $input);

            $thumbUrl = $this->generateCourseThumbnail($courseTitle);
            if ($thumbUrl) $this->db->execute("UPDATE courses SET thumbnail_url = ? WHERE id = ?", [$thumbUrl, $courseId]);

            $this->db->execute(
                "UPDATE content_generation_jobs SET status = 'completed', pipeline_step = 'done',
                 pipeline_progress = pipeline_total, result = ?, chapter_results = ?, completed_at = NOW() WHERE id = ?",
                [json_encode($structure), json_encode($chapterResults), $this->jobId]
            );

            foreach ($chapterResults as $cr) {
                if (!empty($cr['video_file']) && file_exists($cr['video_file'])) @unlink($cr['video_file']);
            }

            return ['success'=>true,'job_id'=>$this->jobId,'course_id'=>$courseId,
                'chapters_created'=>count($chapterResults),'voice_provider'=>$this->voiceProvider];
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // LLM — Struktur + Skripte
    // ═══════════════════════════════════════════════════════════

    private function generateStructureAndScripts(array $input): ?array
    {
        $topic = $input['topic'];
        $chapters = (int)($input['chapters'] ?? 5);
        $level = $input['level'] ?? 'beginner';
        $niche = $input['niche'] ?? '';
        $structureType = $input['structure_type'] ?? 'flat';
        $outline = $input['outline'] ?? [];

        // Flatten modular outline to chapters list for script generation
        $flatOutline = $this->flattenOutline($outline, $structureType);
        $outlineHint = '';
        if (!empty($flatOutline)) {
            $titles = array_map(fn($c) => $c['title'], $flatOutline);
            $outlineHint = "\n\nVorgegebene Gliederung (bitte exakt uebernehmen):\n" . implode("\n", array_map(fn($t,$i)=>($i+1).". {$t}", $titles, array_keys($titles)));
        }

        $system = "Du bist ein Experte fuer Online-Kurse. Erstelle Skripte fuer einen Videokurs.
WICHTIG: Antworte NUR mit validem JSON. Kein Markdown, keine Backticks.
Jedes Skript: 800-1500 Woerter (5-10 Min Voice-Over). Deutsch, professionell.";

        $user = "Videokurs: \"{$topic}\"
Lektionen: {$chapters}, Level: {$level}" . ($niche ? ", Zielgruppe: {$niche}" : "") . "{$outlineHint}

JSON-Format:
{
  \"title\": \"Kurstitel\",
  \"description\": \"3 Saetze\",
  \"category\": \"Kategorie\",
  \"chapters\": [
    {\"title\": \"...\", \"description\": \"...\", \"script\": \"VOLLSTAENDIGES Skript 800+ Woerter\"}
  ],
  \"learning_outcomes\": [\"...\"]
}";

        $providers = $this->resolveProviders();
        foreach ($providers as $p) {
            $result = $this->callProvider($p['name'], $p['key'], $p['model'], $system, $user);
            if ($result['success']) {
                $parsed = $this->parseJson($result['content']);
                if ($parsed) {
                    // Inject module metadata into chapters for DB save
                    $parsed['chapters'] = $this->injectModuleMetadata($parsed['chapters'] ?? [], $flatOutline);
                    $parsed['structure_type'] = $structureType;
                    $parsed['modules_outline'] = $outline;
                    return $parsed;
                }
            }
        }
        return null;
    }

    /**
     * Flacht modulare Outline ab: Module→Lektionen → flache Liste mit _module_* Metadaten
     */
    private function flattenOutline(array $outline, string $type): array
    {
        if ($type !== 'modular' || empty($outline[0]['module'])) {
            return $outline; // schon flach
        }
        $flat = [];
        foreach ($outline as $mi => $mod) {
            foreach ($mod['lessons'] ?? [] as $lesson) {
                $lesson['_module_title'] = $mod['module'];
                $lesson['_module_index'] = $mi;
                $flat[] = $lesson;
            }
        }
        return $flat;
    }

    /**
     * Uebertraegt _module_title/_module_index von Outline auf generierte Chapters
     */
    private function injectModuleMetadata(array $chapters, array $flatOutline): array
    {
        foreach ($chapters as $i => &$ch) {
            if (isset($flatOutline[$i])) {
                $ch['_module_title'] = $flatOutline[$i]['_module_title'] ?? null;
                $ch['_module_index'] = $flatOutline[$i]['_module_index'] ?? null;
            }
        }
        return $chapters;
    }

    // ═══════════════════════════════════════════════════════════
    // BILD-GENERIERUNG
    // ═══════════════════════════════════════════════════════════

    private function generateChapterImage(string $chapTitle, string $courseTitle, int $num, int $total): string
    {
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->webappId);
        if (!empty($falKey)) {
            $fal = new FalAiService($falKey);
            $result = $fal->generateImage(
                "Professional course slide for '{$chapTitle}' of '{$courseTitle}'. Abstract, dark blue gradient, no text, 16:9.",
                ['size' => 'landscape_16_9']
            );
            if ($result['success'] && !empty($result['data']['images'][0]['url'])) {
                $imgUrl = $result['data']['images'][0]['url'];
                $localFile = '/home/glulando/htdocs/glulando.de/storage/videos/' . uniqid('bg_') . '.jpg';
                $imgData = @file_get_contents($imgUrl);
                if ($imgData) { file_put_contents($localFile, $imgData); return $localFile; }
            }
        }
        $renderer = new VideoRenderService();
        return $renderer->generateSlideImage($chapTitle, "Lektion {$num} von {$total}") ?: '';
    }

    private function generateCourseThumbnail(string $title): ?string
    {
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->webappId);
        if (empty($falKey)) return null;
        $fal = new FalAiService($falKey);
        $result = $fal->generateThumbnail($title);
        return $result['success'] ? ($result['data']['images'][0]['url'] ?? null) : null;
    }

    // ═══════════════════════════════════════════════════════════
    // DB SAVE — mit Modul-Struktur
    // ═══════════════════════════════════════════════════════════

    private function saveCourseToDb(array $structure, array $chapters, array $input): int
    {
        $courseId = $this->db->insert(
            "INSERT INTO courses (webapp_id, title, description, access_level, status, created_by, created_at)
             VALUES (?, ?, ?, 'member', 'draft', ?, NOW())",
            [$this->webappId, $structure['title'] ?? $input['topic'], $structure['description'] ?? '', $this->userId]
        );

        // Module erstellen (wenn modular)
        $moduleIdMap = []; // module_index → DB module_id
        $isModular = ($structure['structure_type'] ?? 'flat') === 'modular';

        if ($isModular) {
            $modulesOutline = $structure['modules_outline'] ?? [];
            foreach ($modulesOutline as $mi => $mod) {
                $modTitle = $mod['module'] ?? "Modul " . ($mi + 1);
                $modDesc = $mod['description'] ?? '';
                $moduleId = $this->db->insert(
                    "INSERT INTO course_modules (course_id, title, description, sort_order, created_at) VALUES (?, ?, ?, ?, NOW())",
                    [$courseId, $modTitle, $modDesc, $mi]
                );
                $moduleIdMap[$mi] = $moduleId;
            }
        }

        $videoIds = [];
        foreach ($chapters as $i => $ch) {
            if (empty($ch['title'])) continue;
            $moduleId = null;
            if ($isModular && isset($ch['module_index']) && isset($moduleIdMap[$ch['module_index']])) {
                $moduleId = $moduleIdMap[$ch['module_index']];
            }
            $vid = $this->db->insert(
                "INSERT INTO course_videos (course_id, module_id, title, description, video_url, duration_seconds, sort_order, is_free_preview, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [$courseId, $moduleId, $ch['title'], $ch['description'] ?? '', $ch['embed_url'] ?? $ch['video_url'] ?? '',
                 $ch['duration_seconds'] ?? 0, $i, $ch['is_free_preview'] ? 1 : 0]
            );
            $videoIds[] = $vid;
        }

        $this->db->execute("UPDATE courses SET video_ids = ? WHERE id = ?", [json_encode($videoIds), $courseId]);
        return $courseId;
    }

    // ═══════════════════════════════════════════════════════════
    // AI PROVIDERS + HELPERS
    // ═══════════════════════════════════════════════════════════

    private function resolveProviders(): array
    {
        $providers = [];
        $slugs = [
            'gemini'    => ['model' => 'gemini-2.0-flash'],
            'anthropic' => ['model' => 'claude-sonnet-4-5-20250929'],
            'openai'    => ['model' => 'gpt-4o-mini'],
        ];
        foreach ($slugs as $slug => $meta) {
            $key = IntegrationKeyHelper::getKeySafe($slug, $this->webappId);
            if (!empty($key)) $providers[] = ['name'=>$slug,'key'=>$key,'model'=>$meta['model']];
        }
        return $providers;
    }

    private function updateStep(string $step, int $progress): void
    {
        $this->db->execute("UPDATE content_generation_jobs SET pipeline_step = ?, pipeline_progress = ? WHERE id = ?", [$step, $progress, $this->jobId]);
    }

    private function fail(string $error): array
    {
        $this->db->execute("UPDATE content_generation_jobs SET status = 'failed', error_message = ?, completed_at = NOW() WHERE id = ?", [$error, $this->jobId]);
        return ['success'=>false,'error'=>$error,'job_id'=>$this->jobId];
    }

    private function callProvider(string $name, string $key, string $model, string $sys, string $usr): array
    {
        $payload = match ($name) {
            'gemini' => ['system_instruction'=>['parts'=>[['text'=>$sys]]],'contents'=>[['role'=>'user','parts'=>[['text'=>$usr]]]],'generationConfig'=>['temperature'=>0.7,'maxOutputTokens'=>8192,'responseMimeType'=>'application/json']],
            'anthropic' => ['model'=>$model,'max_tokens'=>8192,'system'=>$sys,'messages'=>[['role'=>'user','content'=>$usr]]],
            'openai' => ['model'=>$model,'max_tokens'=>8192,'messages'=>[['role'=>'system','content'=>$sys],['role'=>'user','content'=>$usr]],'response_format'=>['type'=>'json_object']],
            default => [],
        };
        $url = match ($name) {
            'gemini' => "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}",
            'anthropic' => 'https://api.anthropic.com/v1/messages',
            'openai' => 'https://api.openai.com/v1/chat/completions',
            default => '',
        };
        $headers = match ($name) {
            'gemini' => ['Content-Type: application/json'],
            'anthropic' => ['x-api-key: '.$key,'anthropic-version: 2023-06-01','Content-Type: application/json'],
            'openai' => ['Authorization: Bearer '.$key,'Content-Type: application/json'],
            default => [],
        };
        if (empty($url)) return ['success'=>false,'error'=>'Unbekannter Provider'];
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload),CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>180]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code >= 400) return ['success'=>false,'error'=>"HTTP {$code}"];
        $data = json_decode($body, true);
        $text = match ($name) {
            'gemini' => $data['candidates'][0]['content']['parts'][0]['text'] ?? null,
            'anthropic' => $data['content'][0]['text'] ?? null,
            'openai' => $data['choices'][0]['message']['content'] ?? null,
            default => null,
        };
        return $text ? ['success'=>true,'content'=>$text] : ['success'=>false,'error'=>'Keine Antwort'];
    }

    private function parseJson(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m','',preg_replace('/\s*```$/m','',trim($content)));
        $parsed = json_decode($clean, true);
        if (!$parsed && preg_match('/\{[\s\S]*\}/m',$clean,$m)) $parsed = json_decode($m[0], true);
        return $parsed;
    }

    public static function getProgress(int $jobId): ?array
    {
        $db = Database::getInstance();
        $job = $db->queryOne("SELECT status, pipeline_step, pipeline_progress, pipeline_total, voice_provider, error_message, chapter_results FROM content_generation_jobs WHERE id = ?", [$jobId]);
        if (!$job) return null;
        return [
            'status'=>$job->status,'step'=>$job->pipeline_step,'progress'=>(int)$job->pipeline_progress,
            'total'=>(int)$job->pipeline_total,
            'percent'=>$job->pipeline_total > 0 ? round(($job->pipeline_progress/$job->pipeline_total)*100) : 0,
            'voice_provider'=>$job->voice_provider,'error'=>$job->error_message,
            'chapters'=>$job->chapter_results ? json_decode($job->chapter_results, true) : null,
        ];
    }
}
