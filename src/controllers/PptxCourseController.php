<?php
/**
 * glulando.de — PPTX Course Controller v1.3
 * v1.3: generateScriptSingle — Slide-by-Slide, ElevenLabs voices endpoint
 * v1.2: generateScripts → ~3000 Woerter Gesamt-Script
 * v1.1: FIX getAiKey provider-aware, FIX parsePptx tenant isolation
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PptxCourseController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /pptx-course/upload */
    public function upload(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid();
        if (empty($_FILES['file'])) { Response::error('Keine Datei.', 422); return; }
        $file = $_FILES['file'];
        $allowed = ['application/vnd.openxmlformats-officedocument.presentationml.presentation','application/vnd.ms-powerpoint'];
        if (!in_array($file['type'], $allowed) && !str_ends_with(strtolower($file['name']), '.pptx')) {
            Response::error('Nur PPTX-Dateien erlaubt.', 422); return;
        }
        if ($file['size'] > 200 * 1024 * 1024) { Response::error('Max 200 MB.', 422); return; }

        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/pptx";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        $filename = 'pptx_' . time() . '_' . bin2hex(random_bytes(4)) . '.pptx';
        $targetPath = "{$uploadDir}/{$filename}";
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) { Response::error('Upload fehlgeschlagen.', 500); return; }

        $jobId = $this->db->insert(
            "INSERT INTO async_jobs (webapp_id, user_id, job_type, payload, status) VALUES (?, ?, 'pptx_parse', ?, 'pending')",
            [$wid, $user->sub, json_encode(['file_path'=>$targetPath,'file_url'=>"/uploads/{$wid}/pptx/{$filename}",'original_name'=>$file['name'],'course_title'=>pathinfo($file['name'],PATHINFO_FILENAME)])]
        );
        $slides = $this->parsePptx($targetPath, $wid, (int)$jobId, $file['name']);
        $this->db->execute("UPDATE async_jobs SET status='completed', result=?, completed_at=NOW() WHERE id=?", [json_encode(['slide_count'=>count($slides)]), $jobId]);

        Response::success(['job_id'=>(int)$jobId,'slides'=>$slides,'course_title'=>pathinfo($file['name'],PATHINFO_FILENAME),'slide_count'=>count($slides)], 'PPTX erfolgreich geparst.');
    }

    /** GET /pptx-course/slides/{jobId} */
    public function getSlides(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $slides = $this->db->query("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number ASC", [$jobId, $wid]);
        Response::success(['slides'=>$slides?:[], 'count'=>count($slides?:[])]);
    }

    /** PUT /pptx-course/slides/{jobId} */
    public function updateSlides(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        foreach ($input['slides'] ?? [] as $s) {
            $id = (int)($s['id'] ?? 0);
            if (!$id) continue;
            $this->db->execute("UPDATE course_slides SET tts_script=?, module_title=?, lesson_title=?, slide_number=? WHERE id=? AND webapp_id=? AND job_id=?",
                [$s['tts_script']??null, $s['module_title']??null, $s['lesson_title']??null, (int)($s['slide_number']??0), $id, $wid, $jobId]);
        }
        Response::success(null, 'Slides aktualisiert.');
    }

    /** POST /pptx-course/generate-script-single/{jobId}/{slideNum} — v1.3 Slide-by-Slide */
    public function generateScriptSingle(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $slideNum = (int)($params['slideNum'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $tone = $input['tone'] ?? 'professionell';
        $language = $input['language'] ?? 'de';
        $wordsTarget = (int)($input['words_per_slide'] ?? 300);

        $slide = $this->db->queryOne(
            "SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? AND slide_number=?",
            [$jobId, $wid, $slideNum]
        );
        if (!$slide) { Response::error("Folie {$slideNum} nicht gefunden.", 404); return; }

        $slideText = $slide->speaker_notes ?: $slide->lesson_title ?: 'Kein Inhalt';

        $prompt = "Du bist ein erfahrener Kurs-Dozent. Erstelle ein ausfuehrliches Voiceover-Script fuer folgende Kurs-Folie.\n\n"
            . "FOLIE (Titel: " . ($slide->lesson_title ?: '-') . "):\n{$slideText}\n\n"
            . "REGELN:\n"
            . "- Schreibe ca. {$wordsTarget} Woerter natuerlichen Sprechtext\n"
            . "- Erklaere die Inhalte ausfuehrlich mit Beispielen, Analogien und Praxistipps\n"
            . "- Schreibe als Dozent der vor einer Klasse spricht — kein Stichpunkt-Stil\n"
            . "- Beginne mit kurzer Einleitung, ende mit Zusammenfassung\n"
            . "- Ton: {$tone}, Sprache: {$language}\n"
            . "- Kein Markdown, nur Fliesstext\n\n"
            . "Antworte NUR als JSON: {\"script\": \"...\"}";

        $aiConfig = $this->getAiConfig($wid);
        if (!$aiConfig) { Response::error('Kein KI-API-Key konfiguriert.', 422); return; }

        $maxTokens = max(2000, $wordsTarget * 2);
        $result = $this->callAiSingle($aiConfig['key'], $aiConfig['provider'], $prompt, $maxTokens);

        if (!$result || empty($result)) {
            Response::error('KI-Generierung fehlgeschlagen.', 500); return;
        }

        $script = $result['script'] ?? '';
        if (empty($script)) { Response::error('Leeres Script generiert.', 500); return; }

        $wordCount = str_word_count($script);
        $this->db->execute(
            "UPDATE course_slides SET tts_script=?, status='scripted' WHERE id=?",
            [$script, $slide->id]
        );

        Response::success([
            'slide_number' => $slideNum,
            'script' => $script,
            'word_count' => $wordCount
        ], "Script fuer Folie {$slideNum} generiert ({$wordCount} Woerter).");
    }

    /** GET /pptx-course/voices/{provider} — v1.3 ElevenLabs Voices laden */
    public function getVoices(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $provider = $params['provider'] ?? 'openai';

        if ($provider === 'openai') {
            Response::success(['voices' => [
                ['id'=>'alloy','name'=>'Alloy (neutral)'],['id'=>'nova','name'=>'Nova (weiblich)'],
                ['id'=>'shimmer','name'=>'Shimmer (weiblich)'],['id'=>'echo','name'=>'Echo (maennlich)'],
                ['id'=>'onyx','name'=>'Onyx (maennlich)'],['id'=>'fable','name'=>'Fable (britisch)']
            ]]); return;
        }
        if ($provider === 'google') {
            Response::success(['voices' => [
                ['id'=>'de-DE-Standard-A','name'=>'Deutsch Standard A'],['id'=>'de-DE-Standard-B','name'=>'Deutsch Standard B'],
                ['id'=>'de-DE-Wavenet-A','name'=>'Deutsch Wavenet A'],['id'=>'de-DE-Wavenet-B','name'=>'Deutsch Wavenet B'],
                ['id'=>'en-US-Standard-A','name'=>'English Standard A'],['id'=>'en-US-Wavenet-D','name'=>'English Wavenet D']
            ]]); return;
        }
        if ($provider === 'elevenlabs') {
            $row = $this->db->queryOne(
                "SELECT api_key_encrypted FROM webapp_api_integrations WHERE webapp_id=? AND provider='elevenlabs' AND status='active' LIMIT 1", [$wid]
            );
            if (!$row) { Response::success(['voices'=>[['id'=>'21m00Tcm4TlvDq8ikWAM','name'=>'Rachel'],['id'=>'EXAVITQu4vr4xnSDxMaL','name'=>'Bella']]]); return; }

            $key = class_exists('\\Glulando\\Helpers\\IntegrationKeyHelper')
                ? \Glulando\Helpers\IntegrationKeyHelper::decrypt($row->api_key_encrypted) : $row->api_key_encrypted;

            $ch = curl_init('https://api.elevenlabs.io/v1/voices');
            curl_setopt_array($ch, [CURLOPT_HTTPHEADER=>['xi-api-key: '.$key], CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>15]);
            $resp = curl_exec($ch); curl_close($ch);
            $data = json_decode($resp, true);
            $voices = [];
            foreach (($data['voices'] ?? []) as $v) {
                $voices[] = ['id'=>$v['voice_id'], 'name'=>$v['name'] . ' (' . ($v['labels']['accent'] ?? $v['category'] ?? '') . ')'];
            }
            if (empty($voices)) $voices = [['id'=>'21m00Tcm4TlvDq8ikWAM','name'=>'Rachel (default)']];
            Response::success(['voices'=>$voices]);
            return;
        }
        Response::success(['voices'=>[]]);
    }

    /** POST /pptx-course/generate-scripts/{jobId} — Batch (Legacy, optional) */
    public function generateScripts(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $tone = $input['tone'] ?? 'professionell';
        $language = $input['language'] ?? 'de';
        $totalWords = (int)($input['total_words'] ?? 3000);

        $slides = $this->db->query("SELECT id, slide_number, speaker_notes, lesson_title FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number ASC", [$jobId, $wid]);
        if (empty($slides)) { Response::error('Keine Slides gefunden.', 404); return; }

        $slideCount = count($slides);
        $wordsPerSlide = (int)round($totalWords / $slideCount);
        $slideTexts = [];
        foreach ($slides as $s) {
            $slideTexts[] = "Folie {$s->slide_number} (Titel: ".($s->lesson_title?:'-')."): ".($s->speaker_notes?:$s->lesson_title?:'Kein Text');
        }

        $prompt = "Du bist ein erfahrener Kurs-Dozent. Analysiere {$slideCount} Folien und erstelle ausfuehrliche Voiceover-Scripts.\n"
            . "Gesamtlaenge: ~{$totalWords} Woerter (~{$wordsPerSlide}/Folie). Ton: {$tone}, Sprache: {$language}.\n"
            . "Natuerlicher Sprechtext mit Beispielen, Praxistipps. Kein Markdown.\n\n"
            . implode("\n\n", $slideTexts) . "\n\nJSON-Array: [{\"slide_number\":1,\"script\":\"...\"}]";

        $aiConfig = $this->getAiConfig($wid);
        if (!$aiConfig) { Response::error('Kein KI-API-Key konfiguriert.', 422); return; }
        $maxTokens = min(16000, max(8000, $totalWords*2));
        $scripts = $this->callAi($aiConfig['key'], $aiConfig['provider'], $prompt, $maxTokens);
        if (!$scripts) { Response::error('KI-Generierung fehlgeschlagen.', 500); return; }

        $totalGenWords = 0;
        foreach ($scripts as $sc) {
            $num = (int)($sc['slide_number']??0); $script = $sc['script']??'';
            if ($num > 0 && $script) {
                $this->db->execute("UPDATE course_slides SET tts_script=?, status='scripted' WHERE job_id=? AND webapp_id=? AND slide_number=?", [$script, $jobId, $wid, $num]);
                $totalGenWords += str_word_count($script);
            }
        }

        $updated = $this->db->query("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number ASC", [$jobId, $wid]);
        Response::success(['slides'=>$updated?:[], 'total_words'=>$totalGenWords, 'target_words'=>$totalWords], "Scripts generiert (~{$totalGenWords} Woerter).");
    }

    /** POST /pptx-course/create-course/{jobId} */
    public function createCourse(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $title = trim($input['title'] ?? 'Neuer Kurs');

        $slides = $this->db->query("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number ASC", [$jobId, $wid]);
        if (empty($slides)) { Response::error('Keine Slides.', 404); return; }

        $courseId = $this->db->insert(
            "INSERT INTO courses (webapp_id, title, description, status, generation_status, created_by, created_at) VALUES (?,?,?,'draft','draft',?,NOW())",
            [$wid, $title, $input['description']??'', $user->sub]
        );

        $modules = [];
        foreach ($slides as $s) { $m = $s->module_title ?: 'Modul 1'; if (!isset($modules[$m])) $modules[$m] = []; $modules[$m][] = $s; }

        $mi = 0;
        foreach ($modules as $modTitle => $modSlides) {
            $moduleId = $this->db->insert("INSERT INTO course_modules (course_id, title, sort_order) VALUES (?,?,?)", [$courseId, $modTitle, $mi]);
            foreach ($modSlides as $li => $slide) {
                $this->db->insert("INSERT INTO course_videos (course_id, module_id, title, video_url, transcript, sort_order) VALUES (?,?,?,?,?,?)",
                    [$courseId, (int)$moduleId, $slide->lesson_title?:"Lektion ".($li+1), $slide->video_url?:'', $slide->tts_script?:$slide->speaker_notes?:'', $li]);
                $this->db->execute("UPDATE course_slides SET course_id=? WHERE id=?", [$courseId, $slide->id]);
            }
            $mi++;
        }
        Response::success(['course_id'=>(int)$courseId,'title'=>$title,'modules'=>count($modules),'lessons'=>count($slides)], 'Kurs erstellt.');
    }

    /** POST /pptx-course/start-render/{jobId} */
    public function startRender(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $slides = $this->db->query("SELECT id FROM course_slides WHERE job_id=? AND webapp_id=? AND tts_script IS NOT NULL AND tts_script!=''", [$jobId, $wid]);
        if (empty($slides)) { Response::error('Keine Scripts vorhanden.', 422); return; }

        $renderJobId = $this->db->insert(
            "INSERT INTO async_jobs (webapp_id, user_id, job_type, payload, status) VALUES (?,?,'pptx_render',?,'pending')",
            [$wid, $this->auth()->sub, json_encode(['parse_job_id'=>$jobId,'voice_id'=>$input['voice_id']??'alloy','tts_provider'=>$input['tts_provider']??'openai','slide_count'=>count($slides)])]
        );
        Response::success(['render_job_id'=>(int)$renderJobId,'slides_to_render'=>count($slides)], 'Rendering gestartet.');
    }

    /** GET /pptx-course/render-progress/{jobId} */
    public function renderProgress(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $jobId = (int)($params['jobId'] ?? 0);
        $job = $this->db->queryOne("SELECT * FROM async_jobs WHERE id=? AND webapp_id=?", [$jobId, $wid]);
        if (!$job) { Response::error('Job nicht gefunden.', 404); return; }
        $payload = json_decode($job->payload, true)?:[];
        $parseJobId = (int)($payload['parse_job_id']??0);
        $total = (int)($payload['slide_count']??0);
        $done = (int)($this->db->queryOne("SELECT COUNT(*) as cnt FROM course_slides WHERE job_id=? AND webapp_id=? AND status IN ('video_done','uploaded')", [$parseJobId, $wid])->cnt??0);
        $failed = (int)($this->db->queryOne("SELECT COUNT(*) as cnt FROM course_slides WHERE job_id=? AND webapp_id=? AND status='failed'", [$parseJobId, $wid])->cnt??0);
        Response::success(['status'=>$job->status,'total'=>$total,'done'=>$done,'failed'=>$failed,'percent'=>$total>0?round(($done/$total)*100):0]);
    }

    // ─── Helpers ───

    private function parsePptx(string $filePath, int $wid, int $jobId, string $origName): array
    {
        $outputDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/slides/{$jobId}";
        if (!is_dir($outputDir)) mkdir($outputDir, 0755, true);
        $scriptPath = dirname(__DIR__, 2) . '/scripts/parse-pptx.py';
        $output = shell_exec(sprintf('python3 %s %s %s 2>&1', escapeshellarg($scriptPath), escapeshellarg($filePath), escapeshellarg($outputDir)));
        $parsed = json_decode($output, true);

        if (!$parsed || !is_array($parsed)) {
            $this->db->insert("INSERT INTO course_slides (webapp_id,job_id,original_filename,slide_number,lesson_title,module_title,status) VALUES (?,?,?,1,?,'Modul 1','parsed')",
                [$wid, $jobId, $origName, pathinfo($origName, PATHINFO_FILENAME)]);
            return $this->db->query("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number", [$jobId, $wid])?:[];
        }

        foreach ($parsed as $i => $slide) {
            $imgUrl = (!empty($slide['image_file']) && file_exists($slide['image_file'])) ? "/uploads/{$wid}/slides/{$jobId}/".basename($slide['image_file']) : null;
            $this->db->insert("INSERT INTO course_slides (webapp_id,job_id,original_filename,slide_number,slide_image_url,speaker_notes,lesson_title,module_title,status) VALUES (?,?,?,?,?,?,?,?,'parsed')",
                [$wid, $jobId, $origName, $i+1, $imgUrl, $slide['notes']??null, $slide['title']??("Folie ".($i+1)), 'Modul 1']);
        }
        return $this->db->query("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number", [$jobId, $wid])?:[];
    }

    private function getAiConfig(int $wid): ?array
    {
        foreach (['openai','gemini'] as $provider) {
            $row = $this->db->queryOne("SELECT api_key_encrypted, provider FROM webapp_api_integrations WHERE webapp_id=? AND provider=? AND status='active' LIMIT 1", [$wid, $provider]);
            if ($row) {
                $key = class_exists('\\Glulando\\Helpers\\IntegrationKeyHelper') ? \Glulando\Helpers\IntegrationKeyHelper::decrypt($row->api_key_encrypted) : $row->api_key_encrypted;
                return ['key'=>$key, 'provider'=>$row->provider];
            }
        }
        return null;
    }

    private function callAi(string $k, string $p, string $prompt, int $mt=8000): ?array
    { return $p==='gemini' ? $this->callGemini($k,$prompt,$mt) : $this->callOpenAi($k,$prompt,$mt); }

    /** Single-object response parser for slide-by-slide */
    private function callAiSingle(string $k, string $p, string $prompt, int $mt=4000): ?array
    {
        if ($p === 'gemini') { $r = $this->callGeminiRaw($k, $prompt, $mt); }
        else { $r = $this->callOpenAiRaw($k, $prompt, $mt); }
        if (!$r) return null;
        $parsed = json_decode($r, true);
        return is_array($parsed) ? $parsed : null;
    }

    private function callOpenAi(string $k, string $prompt, int $mt=8000): ?array
    { $c = $this->callOpenAiRaw($k,$prompt,$mt); return $c ? $this->parseAiJson($c) : null; }

    private function callOpenAiRaw(string $k, string $prompt, int $mt=8000): ?string
    {
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$k],
            CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>90,
            CURLOPT_POSTFIELDS=>json_encode(['model'=>'gpt-4o-mini','messages'=>[['role'=>'user','content'=>$prompt]],'temperature'=>0.7,'max_tokens'=>$mt,'response_format'=>['type'=>'json_object']])]);
        $resp = curl_exec($ch); curl_close($ch);
        $data = json_decode($resp, true);
        return $data['choices'][0]['message']['content'] ?? null;
    }

    private function callGemini(string $k, string $prompt, int $mt=8000): ?array
    { $c = $this->callGeminiRaw($k,$prompt,$mt); return $c ? $this->parseAiJson($c) : null; }

    private function callGeminiRaw(string $k, string $prompt, int $mt=8000): ?string
    {
        $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key='.urlencode($k));
        curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>90,
            CURLOPT_POSTFIELDS=>json_encode(['contents'=>[['parts'=>[['text'=>$prompt]]]],'generationConfig'=>['temperature'=>0.7,'maxOutputTokens'=>$mt,'responseMimeType'=>'application/json']])]);
        $resp = curl_exec($ch); curl_close($ch);
        $data = json_decode($resp, true);
        return $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
    }

    private function parseAiJson(string $c): ?array
    {
        $p = json_decode($c, true);
        if (isset($p['scripts'])) return $p['scripts'];
        if (isset($p['slides'])) return $p['slides'];
        if (is_array($p) && isset($p[0])) return $p;
        return null;
    }

    private function auth(): object { $u=$GLOBALS['auth_user']??null; if(!$u){Response::error('Nicht autorisiert',401);exit;} return $u; }
    private function wid(): int { $w=$GLOBALS['webapp_id']??0; if(!$w){Response::error('Keine WebApp.',404);exit;} return (int)$w; }
}
