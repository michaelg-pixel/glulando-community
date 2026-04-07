<?php
/**
 * glulando.de — Course Generator Pipeline v2.0
 * v2.0: ZWEIPHASEN — Struktur + einzelne Skripte (statt alles in 1 Call)
 *       Zuverlaessig 5-30 Kapitel, Bunny DB-only, TTS Fallback
 * v1.9: maxOutputTokens fix
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Controllers\NicheResearchController;

class CourseGeneratorPipeline
{
    private Database $db;
    private int $webappId, $userId, $jobId;
    private string $voiceProvider, $language = 'de', $market = '';
    private array $voiceConfig;

    public function __construct(int $wid, int $uid, string $vp = 'google', array $vc = [])
    { $this->db = Database::getInstance(); $this->webappId = $wid; $this->userId = $uid; $this->voiceProvider = $vp; $this->voiceConfig = $vc; }

    public function execute(array $input): array
    {
        $chapters = max(3, min(30, (int)($input['chapters'] ?? 5)));
        $this->language = in_array($input['language'] ?? '', ['de','en']) ? $input['language'] : 'de';
        $this->market = trim($input['market'] ?? '');
        $totalSteps = 1 + $chapters * 5; // structure + N*(script+tts+image+render+upload)
        $topic = $input['niche'] ?? $input['topic'] ?? '';

        $this->jobId = $this->db->insert(
            "INSERT INTO content_generation_jobs (webapp_id, user_id, content_type, prompt, parameters, status, pipeline_step, pipeline_progress, pipeline_total, voice_provider, created_at, started_at) VALUES (?, ?, 'course_complete', ?, ?, 'processing', 'structure', 0, ?, ?, NOW(), NOW())",
            [$this->webappId, $this->userId, $input['topic'], json_encode($input), $totalSteps, $this->voiceProvider]
        );

        try {
            // PHASE 1: Struktur (Titel + Beschreibungen, KEINE Skripte)
            $this->updateStep('structure', 0);
            $structure = $this->generateStructure($input);
            if (!$structure) return $this->fail('Kursstruktur konnte nicht generiert werden.');

            $chaptersData = $structure['chapters'] ?? [];
            $courseTitle = $structure['title'] ?? $input['topic'];
            $actualTotal = 1 + count($chaptersData) * 5;
            $this->db->execute("UPDATE content_generation_jobs SET pipeline_total = ? WHERE id = ?", [$actualTotal, $this->jobId]);
            $this->updateStep('structure_done', 1);

            // PHASE 2: Skripte einzeln generieren + Video-Pipeline
            $chapterResults = [];
            foreach ($chaptersData as $i => $chapter) {
                $chapNum = $i + 1;
                $chapTitle = $chapter['title'] ?? "Lektion {$chapNum}";
                $chapDesc = $chapter['description'] ?? '';
                $baseStep = 1 + ($i * 5);

                // 2a: Skript generieren (einzeln pro Kapitel)
                $this->updateStep("script_{$chapNum}", $baseStep + 1);
                $script = $this->generateChapterScript($courseTitle, $chapTitle, $chapDesc, $chapNum, count($chaptersData), $input);
                if (empty($script)) { $chapterResults[] = ['chapter'=>$chapNum,'title'=>$chapTitle,'error'=>'Skript-Generierung fehlgeschlagen']; continue; }

                // 2b: TTS
                $this->updateStep("tts_{$chapNum}", $baseStep + 2);
                $tts = TtsService::create($this->webappId, $this->voiceProvider);
                if (!$tts) $tts = TtsService::createBestAvailable($this->webappId);
                if (!$tts) return $this->fail("Kein TTS-Provider verfuegbar.");
                $tts->setMarketLocale($this->market, $this->language);
                $audioResult = $tts->synthesize($script);
                if (!$audioResult['success']) return $this->fail("TTS Lektion {$chapNum}: " . $audioResult['error']);

                // 2c: Bild
                $this->updateStep("image_{$chapNum}", $baseStep + 3);
                $images = $this->generateChapterImages($chapTitle, $courseTitle, $chapNum, count($chaptersData));

                // 2d: Video rendern
                $this->updateStep("render_{$chapNum}", $baseStep + 4);
                $enhanced = new EnhancedVideoRenderer($this->webappId, $this->language);
                $videoResult = $enhanced->render($audioResult['file'], ['title'=>$chapTitle,'chapter_number'=>$chapNum,'total_chapters'=>count($chaptersData),'topic'=>$topic?:$courseTitle,'images'=>$images]);
                if (!$videoResult['success']) return $this->fail("Render Lektion {$chapNum}: " . ($videoResult['error'] ?? 'Fehler'));
                foreach ($images as $img) { if (file_exists($img)) @unlink($img); }

                // 2e: Bunny Upload
                $this->updateStep("upload_{$chapNum}", $baseStep + 5);
                $bunny = BunnyService::fromWebApp($this->webappId);
                $uploadResult = $bunny ? $bunny->uploadFile($videoResult['file'], "{$courseTitle} — {$chapTitle}") : null;
                $captionUploaded = false;
                if ($bunny && ($uploadResult['success'] ?? false) && !empty($uploadResult['video_id'])) {
                    $captionUploaded = $this->uploadCaptions($bunny, $uploadResult['video_id'], $script, $videoResult['duration_seconds'] ?? 0);
                }

                $chapterResults[] = [
                    'chapter'=>$chapNum,'title'=>$chapTitle,'description'=>$chapDesc,'script'=>$script,
                    'module_title'=>$chapter['_module_title']??null,'module_index'=>$chapter['_module_index']??null,
                    'duration_seconds'=>$videoResult['duration_seconds'],'video_file'=>$videoResult['file'],
                    'video_url'=>$uploadResult['success']??false?$uploadResult['stream_url']:null,
                    'embed_url'=>$uploadResult['success']??false?$uploadResult['embed_url']:null,
                    'bunny_video_id'=>$uploadResult['video_id']??null,'is_free_preview'=>$i===0,
                    'has_captions'=>$captionUploaded,'render_mode'=>$videoResult['render_mode']??'unknown',
                ];
                @unlink($audioResult['file']);
            }

            // DB speichern
            $this->updateStep('db_save', $actualTotal);
            $courseId = $this->saveCourseToDb($structure, $chapterResults, $input);
            $thumbUrl = $this->generateCourseThumbnail($courseTitle);
            if ($thumbUrl) $this->db->execute("UPDATE courses SET thumbnail_url = ? WHERE id = ?", [$thumbUrl, $courseId]);

            $this->db->execute("UPDATE content_generation_jobs SET status = 'completed', pipeline_step = 'done', pipeline_progress = pipeline_total, result = ?, chapter_results = ?, completed_at = NOW() WHERE id = ?",
                [json_encode($structure), json_encode($chapterResults), $this->jobId]);
            foreach ($chapterResults as $cr) { if (!empty($cr['video_file']) && file_exists($cr['video_file'])) @unlink($cr['video_file']); }

            return ['success'=>true,'job_id'=>$this->jobId,'course_id'=>$courseId,'chapters_created'=>count($chapterResults),'voice_provider'=>$this->voiceProvider];
        } catch (\Throwable $e) { return $this->fail($e->getMessage()); }
    }

    /** PHASE 1: Nur Struktur (Titel + Beschreibungen, KEINE Skripte) */
    private function generateStructure(array $input): ?array
    {
        $topic = $input['topic']; $chapters = (int)($input['chapters'] ?? 5);
        $level = $input['level'] ?? 'beginner'; $niche = $input['niche'] ?? '';
        $isEn = $this->language === 'en';
        $system = ($isEn ? "You are an expert for online video courses. Respond ONLY with valid JSON." : "Du bist ein Experte fuer Online-Kurse. Antworte NUR mit validem JSON.");
        $system .= ($isEn ? "\nIMPORTANT: Generate EXACTLY {$chapters} chapters. Not more, not less." : "\nWICHTIG: Generiere GENAU {$chapters} Kapitel. Nicht mehr, nicht weniger.");
        $marketBlock = NicheResearchController::getMarketPromptBlock($this->market);
        $user = ($isEn ? "Video course" : "Videokurs") . ": \"{$topic}\"\n"
            . ($isEn ? "Chapters" : "Kapitel") . ": EXACTLY {$chapters}, Level: {$level}"
            . ($niche ? ", " . ($isEn ? "Target" : "Zielgruppe") . ": {$niche}" : "")
            . "{$marketBlock}\n\n"
            . ($isEn ? "Generate ONLY structure, NO scripts. " : "Generiere NUR die Struktur, KEINE Skripte. ")
            . "JSON: {\"title\":\"...\",\"description\":\"3 sentences\",\"category\":\"...\","
            . "\"chapters\":[{\"title\":\"...\",\"description\":\"2 sentences\"}],"
            . "\"learning_outcomes\":[\"...\"]}";
        foreach ($this->resolveProviders() as $p) {
            $result = $this->callProvider($p['name'], $p['key'], $p['model'], $system, $user, 4096);
            if ($result['success']) { $parsed = $this->parseJson($result['content']); if ($parsed && !empty($parsed['chapters'])) return $parsed; }
        }
        return null;
    }

    /** PHASE 2: Ein Skript pro Kapitel generieren */
    private function generateChapterScript(string $courseTitle, string $chapTitle, string $chapDesc, int $num, int $total, array $input): string
    {
        $isEn = $this->language === 'en';
        $level = $input['level'] ?? 'beginner';
        $system = $isEn
            ? "You are a professional scriptwriter for video courses. Write engaging, educational voice-over scripts. Respond with the script text ONLY, no JSON, no markdown."
            : "Du bist ein professioneller Skriptautor fuer Videokurse. Schreibe fesselnde, lehrreiche Voice-Over-Skripte auf Deutsch (du-Form). Antworte NUR mit dem Skript-Text, kein JSON, kein Markdown.";
        $user = ($isEn ? "Course" : "Kurs") . ": \"{$courseTitle}\"\n"
            . ($isEn ? "Chapter {$num} of {$total}" : "Kapitel {$num} von {$total}") . ": \"{$chapTitle}\"\n"
            . ($isEn ? "Description" : "Beschreibung") . ": {$chapDesc}\n"
            . "Level: {$level}\n\n"
            . ($isEn
                ? "Write a COMPLETE voice-over script, 800-1200 words (5-8 minutes speaking time). Include introduction, main content with practical examples, and conclusion with key takeaways."
                : "Schreibe ein KOMPLETTES Voice-Over-Skript, 800-1200 Woerter (5-8 Minuten Sprechzeit). Mit Einfuehrung, Hauptteil mit praktischen Beispielen, und Abschluss mit Kernbotschaften.");
        foreach ($this->resolveProviders() as $p) {
            $result = $this->callProvider($p['name'], $p['key'], $p['model'], $system, $user, 8192);
            if ($result['success'] && !empty($result['content']) && strlen($result['content']) > 200) return $result['content'];
        }
        return '';
    }

    private function uploadCaptions(BunnyService $bunny, string $videoId, string $script, int $dur): bool
    { if ($dur < 3 || empty($script)) return false; try { $srt = SrtGeneratorService::fromScript($script, $dur * 1000); if (empty($srt)) return false; $lang = $this->language === 'en' ? 'en' : 'de'; sleep(2); return $bunny->addCaptions($videoId, $srt, $lang, $lang === 'en' ? 'English' : 'Deutsch')['success'] ?? false; } catch (\Throwable $e) { error_log("Caption: " . $e->getMessage()); return false; } }

    private function generateChapterImages(string $chapTitle, string $courseTitle, int $num, int $total): array
    {
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->webappId); $images = [];
        if (!empty($falKey)) { $fal = new FalAiService($falKey); $r = $fal->generateImage("Professional course visual for '{$chapTitle}'. Modern, cinematic, 16:9, no text.", ['size'=>'landscape_16_9']); if ($r['success'] && !empty($r['data']['images'][0]['url'])) { $f = '/home/glulando/htdocs/glulando.de/storage/videos/' . uniqid('bg_') . '.jpg'; $d = @file_get_contents($r['data']['images'][0]['url']); if ($d) { file_put_contents($f, $d); $images[] = $f; } } }
        if (empty($images)) { $renderer = new VideoRenderService(); $lbl = ($this->language === 'en' ? "Lesson {$num}/{$total}" : "Lektion {$num}/{$total}"); $img = $renderer->generateSlideImage($chapTitle, $lbl); if ($img) $images[] = $img; }
        return $images;
    }

    private function generateCourseThumbnail(string $title): ?string { $k=IntegrationKeyHelper::getKeySafe('fal',$this->webappId); if(empty($k))return null; $f=new FalAiService($k); $r=$f->generateThumbnail($title); return $r['success']?($r['data']['images'][0]['url']??null):null; }

    private function saveCourseToDb(array $structure, array $chapters, array $input): int
    {
        $cid = $this->db->insert("INSERT INTO courses (webapp_id, title, description, access_level, status, created_by, created_at) VALUES (?, ?, ?, 'member', 'draft', ?, NOW())", [$this->webappId, $structure['title']??$input['topic'], $structure['description']??'', $this->userId]);
        $vids = [];
        foreach ($chapters as $i => $ch) { if (empty($ch['title']) || !empty($ch['error'])) continue;
            $vids[] = $this->db->insert("INSERT INTO course_videos (course_id, title, description, video_url, duration_seconds, sort_order, is_free_preview, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())", [$cid, $ch['title'], $ch['description']??'', $ch['embed_url']??$ch['video_url']??'', $ch['duration_seconds']??0, $i, $ch['is_free_preview']?1:0]); }
        $this->db->execute("UPDATE courses SET video_ids = ? WHERE id = ?", [json_encode($vids), $cid]);
        return $cid;
    }

    private function resolveProviders(): array { $p=[]; foreach (['gemini'=>'gemini-2.0-flash','anthropic'=>'claude-sonnet-4-5-20250929','openai'=>'gpt-4o-mini'] as $s=>$m) { $k=IntegrationKeyHelper::getKeySafe($s,$this->webappId); if(!empty($k))$p[]=['name'=>$s,'key'=>$k,'model'=>$m]; } return $p; }
    private function updateStep(string $s, int $p): void { $this->db->execute("UPDATE content_generation_jobs SET pipeline_step=?, pipeline_progress=? WHERE id=?", [$s,$p,$this->jobId]); }
    private function fail(string $e): array { $this->db->execute("UPDATE content_generation_jobs SET status='failed', error_message=?, completed_at=NOW() WHERE id=?", [$e,$this->jobId]); return ['success'=>false,'error'=>$e,'job_id'=>$this->jobId]; }

    private function callProvider(string $n, string $k, string $m, string $sys, string $usr, int $maxTokens = 8192): array
    {
        $payload = match($n) {
            'gemini'=>['system_instruction'=>['parts'=>[['text'=>$sys]]],'contents'=>[['role'=>'user','parts'=>[['text'=>$usr]]]],'generationConfig'=>['temperature'=>0.7,'maxOutputTokens'=>$maxTokens,'responseMimeType'=>($maxTokens<=4096?'application/json':'text/plain')]],
            'anthropic'=>['model'=>$m,'max_tokens'=>$maxTokens,'system'=>$sys,'messages'=>[['role'=>'user','content'=>$usr]]],
            'openai'=>['model'=>$m,'max_tokens'=>$maxTokens,'messages'=>[['role'=>'system','content'=>$sys],['role'=>'user','content'=>$usr]]],
            default=>[]
        };
        // Structure-Calls: JSON format erzwingen
        if ($n === 'openai' && $maxTokens <= 4096) $payload['response_format'] = ['type'=>'json_object'];
        $url = match($n) { 'gemini'=>"https://generativelanguage.googleapis.com/v1beta/models/{$m}:generateContent?key={$k}", 'anthropic'=>'https://api.anthropic.com/v1/messages', 'openai'=>'https://api.openai.com/v1/chat/completions', default=>'' };
        $h = match($n) { 'gemini'=>['Content-Type: application/json'], 'anthropic'=>['x-api-key: '.$k,'anthropic-version: 2023-06-01','Content-Type: application/json'], 'openai'=>['Authorization: Bearer '.$k,'Content-Type: application/json'], default=>[] };
        if(empty($url))return ['success'=>false,'error'=>'Provider?'];
        $ch=curl_init($url); curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload),CURLOPT_HTTPHEADER=>$h,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>180]);
        $body=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        if($code>=400)return['success'=>false,'error'=>"HTTP {$code}: ".substr($body,0,200)];
        $d=json_decode($body,true); $t=match($n){'gemini'=>$d['candidates'][0]['content']['parts'][0]['text']??null,'anthropic'=>$d['content'][0]['text']??null,'openai'=>$d['choices'][0]['message']['content']??null,default=>null};
        return $t?['success'=>true,'content'=>$t]:['success'=>false,'error'=>'Keine Antwort'];
    }

    private function parseJson(string $c): ?array { $c=preg_replace('/^```(?:json)?\s*/m','',preg_replace('/\s*```$/m','',trim($c))); $p=json_decode($c,true); if(!$p&&preg_match('/\{[\s\S]*\}/m',$c,$m))$p=json_decode($m[0],true); return $p; }

    public static function getProgress(int $jobId): ?array
    { $db=Database::getInstance(); $j=$db->queryOne("SELECT status,pipeline_step,pipeline_progress,pipeline_total,voice_provider,error_message,chapter_results FROM content_generation_jobs WHERE id=?",[$jobId]); if(!$j)return null;
        return['status'=>$j->status,'step'=>$j->pipeline_step,'progress'=>(int)$j->pipeline_progress,'total'=>(int)$j->pipeline_total,'percent'=>$j->pipeline_total>0?round(($j->pipeline_progress/$j->pipeline_total)*100):0,'voice_provider'=>$j->voice_provider,'error'=>$j->error_message,'chapters'=>$j->chapter_results?json_decode($j->chapter_results,true):null]; }
}
