<?php
/**
 * glulando.de — PPTX Course Controller v1.1
 * v1.1: FIX getAiKey provider-aware, FIX parsePptx tenant isolation
 * Upload PPTX → Parse Slides → Edit Scripts → TTS → Video → Bunny → Course
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PptxCourseController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /pptx-course/upload — PPTX hochladen + Slides parsen */
    public function upload(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid();
        if (empty($_FILES['file'])) { Response::error('Keine Datei.', 422); return; }
        $file = $_FILES['file'];
        $allowed = [
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/vnd.ms-powerpoint'
        ];
        if (!in_array($file['type'], $allowed) && !str_ends_with(strtolower($file['name']), '.pptx')) {
            Response::error('Nur PPTX-Dateien erlaubt.', 422); return;
        }
        if ($file['size'] > 200 * 1024 * 1024) { Response::error('Max 200 MB.', 422); return; }

        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/pptx";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        $filename = 'pptx_' . time() . '_' . bin2hex(random_bytes(4)) . '.pptx';
        $targetPath = "{$uploadDir}/{$filename}";
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            Response::error('Upload fehlgeschlagen.', 500); return;
        }

        $jobId = $this->db->insert(
            "INSERT INTO async_jobs (webapp_id, user_id, job_type, payload, status) VALUES (?, ?, 'pptx_parse', ?, 'pending')",
            [$wid, $user->sub, json_encode([
                'file_path' => $targetPath,
                'file_url' => "/uploads/{$wid}/pptx/{$filename}",
                'original_name' => $file['name'],
                'course_title' => pathinfo($file['name'], PATHINFO_FILENAME)
            ])]
        );

        $slides = $this->parsePptx($targetPath, $wid, (int)$jobId, $file['name']);

        $this->db->execute(
            "UPDATE async_jobs SET status = 'completed', result = ?, completed_at = NOW() WHERE id = ?",
            [json_encode(['slide_count' => count($slides)]), $jobId]
        );

        Response::success([
            'job_id' => (int)$jobId,
            'slides' => $slides,
            'course_title' => pathinfo($file['name'], PATHINFO_FILENAME),
            'slide_count' => count($slides)
        ], 'PPTX erfolgreich geparst.');
    }

    /** GET /pptx-course/slides/{jobId} */
    public function getSlides(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $slides = $this->db->query(
            "SELECT * FROM course_slides WHERE job_id = ? AND webapp_id = ? ORDER BY slide_number ASC",
            [$jobId, $wid]
        );
        Response::success(['slides' => $slides ?: [], 'count' => count($slides ?: [])]);
    }

    /** PUT /pptx-course/slides/{jobId} */
    public function updateSlides(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $slides = $input['slides'] ?? [];

        foreach ($slides as $s) {
            $id = (int)($s['id'] ?? 0);
            if (!$id) continue;
            $this->db->execute(
                "UPDATE course_slides SET tts_script = ?, module_title = ?, lesson_title = ?, slide_number = ? WHERE id = ? AND webapp_id = ? AND job_id = ?",
                [$s['tts_script'] ?? null, $s['module_title'] ?? null, $s['lesson_title'] ?? null, (int)($s['slide_number'] ?? 0), $id, $wid, $jobId]
            );
        }
        Response::success(null, 'Slides aktualisiert.');
    }

    /** POST /pptx-course/generate-scripts/{jobId} */
    public function generateScripts(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $tone = $input['tone'] ?? 'professionell';
        $language = $input['language'] ?? 'de';

        $slides = $this->db->query(
            "SELECT id, slide_number, speaker_notes, lesson_title FROM course_slides WHERE job_id = ? AND webapp_id = ? ORDER BY slide_number ASC",
            [$jobId, $wid]
        );
        if (empty($slides)) { Response::error('Keine Slides gefunden.', 404); return; }

        $slideTexts = [];
        foreach ($slides as $s) {
            $slideTexts[] = "Slide {$s->slide_number}: " . ($s->speaker_notes ?: $s->lesson_title ?: 'Kein Text');
        }

        $prompt = "Du bist ein professioneller Kurs-Sprecher. Erstelle fuer jede Folie ein natuerliches Voiceover-Script.\n"
            . "Ton: {$tone}\nSprache: {$language}\n\nFolien:\n" . implode("\n", $slideTexts)
            . "\n\nAntworte NUR als JSON-Array: [{\"slide_number\": 1, \"script\": \"...\"}]";

        // FIX v1.1: Provider-aware AI key + call
        $aiConfig = $this->getAiConfig($wid);
        if (!$aiConfig) { Response::error('Kein KI-API-Key konfiguriert.', 422); return; }

        $scripts = $this->callAi($aiConfig['key'], $aiConfig['provider'], $prompt);
        if (!$scripts) { Response::error('KI-Generierung fehlgeschlagen.', 500); return; }

        foreach ($scripts as $sc) {
            $num = (int)($sc['slide_number'] ?? 0);
            $script = $sc['script'] ?? '';
            if ($num > 0 && $script) {
                $this->db->execute(
                    "UPDATE course_slides SET tts_script = ?, status = 'scripted' WHERE job_id = ? AND webapp_id = ? AND slide_number = ?",
                    [$script, $jobId, $wid, $num]
                );
            }
        }

        $updated = $this->db->query(
            "SELECT * FROM course_slides WHERE job_id = ? AND webapp_id = ? ORDER BY slide_number ASC",
            [$jobId, $wid]
        );
        Response::success(['slides' => $updated ?: []], 'Scripts generiert.');
    }

    /** POST /pptx-course/create-course/{jobId} */
    public function createCourse(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $title = trim($input['title'] ?? 'Neuer Kurs');

        $slides = $this->db->query(
            "SELECT * FROM course_slides WHERE job_id = ? AND webapp_id = ? ORDER BY slide_number ASC",
            [$jobId, $wid]
        );
        if (empty($slides)) { Response::error('Keine Slides.', 404); return; }

        $courseId = $this->db->insert(
            "INSERT INTO courses (webapp_id, title, description, status, generation_status, created_by, created_at) VALUES (?, ?, ?, 'draft', 'draft', ?, NOW())",
            [$wid, $title, $input['description'] ?? '', $user->sub]
        );

        $modules = [];
        foreach ($slides as $s) {
            $modTitle = $s->module_title ?: 'Modul 1';
            if (!isset($modules[$modTitle])) $modules[$modTitle] = [];
            $modules[$modTitle][] = $s;
        }

        $mi = 0;
        foreach ($modules as $modTitle => $modSlides) {
            $moduleId = $this->db->insert(
                "INSERT INTO course_modules (course_id, title, sort_order) VALUES (?, ?, ?)",
                [$courseId, $modTitle, $mi]
            );
            foreach ($modSlides as $li => $slide) {
                $videoUrl = $slide->video_url ?: '';
                $this->db->insert(
                    "INSERT INTO course_videos (course_id, module_id, title, video_url, transcript, sort_order) VALUES (?, ?, ?, ?, ?, ?)",
                    [$courseId, (int)$moduleId, $slide->lesson_title ?: "Lektion " . ($li + 1), $videoUrl, $slide->tts_script ?: $slide->speaker_notes ?: '', $li]
                );
                $this->db->execute("UPDATE course_slides SET course_id = ? WHERE id = ?", [$courseId, $slide->id]);
            }
            $mi++;
        }

        Response::success([
            'course_id' => (int)$courseId,
            'title' => $title,
            'modules' => count($modules),
            'lessons' => count($slides)
        ], 'Kurs erstellt.');
    }

    /** POST /pptx-course/start-render/{jobId} */
    public function startRender(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $slides = $this->db->query(
            "SELECT id FROM course_slides WHERE job_id = ? AND webapp_id = ? AND tts_script IS NOT NULL AND tts_script != ''",
            [$jobId, $wid]
        );
        if (empty($slides)) { Response::error('Keine Scripts vorhanden.', 422); return; }

        $renderJobId = $this->db->insert(
            "INSERT INTO async_jobs (webapp_id, user_id, job_type, payload, status) VALUES (?, ?, 'pptx_render', ?, 'pending')",
            [$wid, $this->auth()->sub, json_encode([
                'parse_job_id' => $jobId,
                'voice_id' => $input['voice_id'] ?? 'alloy',
                'tts_provider' => $input['tts_provider'] ?? 'openai',
                'slide_count' => count($slides)
            ])]
        );

        Response::success([
            'render_job_id' => (int)$renderJobId,
            'slides_to_render' => count($slides)
        ], 'Rendering gestartet.');
    }

    /** GET /pptx-course/render-progress/{jobId} */
    public function renderProgress(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);

        $job = $this->db->queryOne("SELECT * FROM async_jobs WHERE id = ? AND webapp_id = ?", [$jobId, $wid]);
        if (!$job) { Response::error('Job nicht gefunden.', 404); return; }

        $payload = json_decode($job->payload, true) ?: [];
        $parseJobId = (int)($payload['parse_job_id'] ?? 0);
        $total = (int)($payload['slide_count'] ?? 0);

        $done = (int)($this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_slides WHERE job_id = ? AND webapp_id = ? AND status IN ('video_done','uploaded')",
            [$parseJobId, $wid]
        )->cnt ?? 0);

        $failed = (int)($this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_slides WHERE job_id = ? AND webapp_id = ? AND status = 'failed'",
            [$parseJobId, $wid]
        )->cnt ?? 0);

        Response::success([
            'status' => $job->status,
            'total' => $total,
            'done' => $done,
            'failed' => $failed,
            'percent' => $total > 0 ? round(($done / $total) * 100) : 0
        ]);
    }

    // ─── Helpers ───

    private function parsePptx(string $filePath, int $wid, int $jobId, string $origName): array
    {
        $outputDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/slides/{$jobId}";
        if (!is_dir($outputDir)) mkdir($outputDir, 0755, true);

        $scriptPath = dirname(__DIR__, 2) . '/scripts/parse-pptx.py';
        $cmd = sprintf('python3 %s %s %s 2>&1', escapeshellarg($scriptPath), escapeshellarg($filePath), escapeshellarg($outputDir));
        $output = shell_exec($cmd);
        $parsed = json_decode($output, true);

        if (!$parsed || !is_array($parsed)) {
            $this->db->insert(
                "INSERT INTO course_slides (webapp_id, job_id, original_filename, slide_number, lesson_title, module_title, status) VALUES (?, ?, ?, 1, ?, 'Modul 1', 'parsed')",
                [$wid, $jobId, $origName, pathinfo($origName, PATHINFO_FILENAME)]
            );
            // FIX v1.1: tenant-scoped fallback query
            return $this->db->query("SELECT * FROM course_slides WHERE job_id = ? AND webapp_id = ? ORDER BY slide_number", [$jobId, $wid]) ?: [];
        }

        foreach ($parsed as $i => $slide) {
            $imgUrl = null;
            if (!empty($slide['image_file']) && file_exists($slide['image_file'])) {
                $imgUrl = "/uploads/{$wid}/slides/{$jobId}/" . basename($slide['image_file']);
            }
            $this->db->insert(
                "INSERT INTO course_slides (webapp_id, job_id, original_filename, slide_number, slide_image_url, speaker_notes, lesson_title, module_title, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'parsed')",
                [$wid, $jobId, $origName, $i + 1, $imgUrl, $slide['notes'] ?? null, $slide['title'] ?? ("Folie " . ($i + 1)), 'Modul 1']
            );
        }

        return $this->db->query("SELECT * FROM course_slides WHERE job_id = ? AND webapp_id = ? ORDER BY slide_number", [$jobId, $wid]) ?: [];
    }

    /** FIX v1.1: Returns provider + key so callAi can route correctly */
    private function getAiConfig(int $wid): ?array
    {
        // Prefer OpenAI, then Gemini
        foreach (['openai', 'gemini'] as $provider) {
            $row = $this->db->queryOne(
                "SELECT api_key_encrypted, provider FROM webapp_api_integrations WHERE webapp_id = ? AND provider = ? AND status = 'active' LIMIT 1",
                [$wid, $provider]
            );
            if ($row) {
                $key = class_exists('\\Glulando\\Helpers\\IntegrationKeyHelper')
                    ? \Glulando\Helpers\IntegrationKeyHelper::decrypt($row->api_key_encrypted)
                    : $row->api_key_encrypted;
                return ['key' => $key, 'provider' => $row->provider];
            }
        }
        return null;
    }

    /** FIX v1.1: Provider-aware AI call (OpenAI or Gemini) */
    private function callAi(string $apiKey, string $provider, string $prompt): ?array
    {
        if ($provider === 'gemini') {
            return $this->callGemini($apiKey, $prompt);
        }
        return $this->callOpenAi($apiKey, $prompt);
    }

    private function callOpenAi(string $apiKey, string $prompt): ?array
    {
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90,
            CURLOPT_POSTFIELDS => json_encode([
                'model' => 'gpt-4o-mini',
                'messages' => [['role' => 'user', 'content' => $prompt]],
                'temperature' => 0.7, 'max_tokens' => 4000,
                'response_format' => ['type' => 'json_object']
            ])
        ]);
        $resp = curl_exec($ch); curl_close($ch);
        $data = json_decode($resp, true);
        $content = $data['choices'][0]['message']['content'] ?? '';
        return $this->parseAiJson($content);
    }

    private function callGemini(string $apiKey, string $prompt): ?array
    {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . urlencode($apiKey);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90,
            CURLOPT_POSTFIELDS => json_encode([
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 4000, 'responseMimeType' => 'application/json']
            ])
        ]);
        $resp = curl_exec($ch); curl_close($ch);
        $data = json_decode($resp, true);
        $content = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        return $this->parseAiJson($content);
    }

    private function parseAiJson(string $content): ?array
    {
        $parsed = json_decode($content, true);
        if (isset($parsed['scripts'])) return $parsed['scripts'];
        if (isset($parsed['slides'])) return $parsed['slides'];
        if (is_array($parsed) && isset($parsed[0])) return $parsed;
        return null;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function wid(): int
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (!$wid) { Response::error('Keine WebApp.', 404); exit; }
        return (int)$wid;
    }
}
