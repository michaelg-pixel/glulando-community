<?php
/**
 * glulando.de — Course Generator Pipeline v1.9
 * v1.9: FIX maxOutputTokens 8192→65536 (Gemini) / 16384 (OpenAI/Anthropic)
 *       + CURL Timeout 180→300s fuer grosse Kurse
 * v1.8: + TTS Voice Locale passend zum Zielmarkt (en-IN, en-GB, etc.)
 * v1.7: + Markt-Awareness im KI-Prompt
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Controllers\NicheResearchController;

class CourseGeneratorPipeline
{
    private Database $db;
    private int $webappId;
    private int $userId;
    private int $jobId;
    private string $voiceProvider;
    private array $voiceConfig;
    private string $language = 'de';
    private string $market = '';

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
        $this->language = in_array($input['language'] ?? '', ['de','en']) ? $input['language'] : 'de';
        $this->market = trim($input['market'] ?? '');
        $totalSteps = 1 + $chapters * 4;
        $topic = $input['niche'] ?? $input['topic'] ?? '';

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

            // v1.9: pipeline_total korrigieren falls AI weniger Kapitel liefert
            $actualTotal = 1 + count($chaptersData) * 4;
            if ($actualTotal !== $totalSteps) {
                $this->db->execute("UPDATE content_generation_jobs SET pipeline_total = ? WHERE id = ?", [$actualTotal, $this->jobId]);
            }

            foreach ($chaptersData as $i => $chapter) {
                $chapNum = $i + 1;
                $chapTitle = $chapter['title'] ?? "Lektion {$chapNum}";
                $script = $chapter['script'] ?? '';
                if (empty($script)) { $chapterResults[] = ['chapter'=>$chapNum,'error'=>'Kein Skript']; continue; }

                $this->updateStep("tts_{$chapNum}", 1 + ($i*4) + 1);
                $tts = TtsService::create($this->webappId, $this->voiceProvider);
                if (!$tts) { $tts = TtsService::createBestAvailable($this->webappId); }
                if (!$tts) return $this->fail("Kein TTS-Provider verfuegbar.");
                $tts->setMarketLocale($this->market, $this->language);
                $audioResult = $tts->synthesize($script);
                if (!$audioResult['success']) return $this->fail("TTS Lektion {$chapNum}: " . $audioResult['error']);

                $this->updateStep("image_{$chapNum}", 1 + ($i*4) + 2);
                $images = $this->generateChapterImages($chapTitle, $courseTitle, $chapNum, count($chaptersData));

                $this->updateStep("render_{$chapNum}", 1 + ($i*4) + 3);
                $enhanced = new EnhancedVideoRenderer($this->webappId, $this->language);
                $videoResult = $enhanced->render($audioResult['file'], [
                    'title' => $chapTitle, 'chapter_number' => $chapNum,
                    'total_chapters' => count($chaptersData),
                    'topic' => $topic ?: $courseTitle, 'images' => $images,
                ]);
                if (!$videoResult['success']) return $this->fail("Render Lektion {$chapNum}: " . ($videoResult['error'] ?? 'Fehler'));
                foreach ($images as $img) { if (file_exists($img)) @unlink($img); }

                $this->updateStep("upload_{$chapNum}", 1 + ($i*4) + 4);
                $bunny = BunnyService::fromWebApp($this->webappId);
                $uploadResult = $bunny ? $bunny->uploadFile($videoResult['file'], "{$courseTitle} — {$chapTitle}") : null;

                $captionUploaded = false;
                if ($bunny && ($uploadResult['success'] ?? false) && !empty($uploadResult['video_id'])) {
                    $captionUploaded = $this->uploadCaptions($bunny, $uploadResult['video_id'], $script, $videoResult['duration_seconds'] ?? 0);
                }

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
                    'has_captions' => $captionUploaded,
                    'render_mode' => $videoResult['render_mode'] ?? 'unknown',
                ];
                @unlink($audioResult['file']);
            }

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

    private function uploadCaptions(BunnyService $bunny, string $videoId, string $script, int $durationSec): bool
    {
        if ($durationSec < 3 || empty($script)) return false;
        try {
            $srt = SrtGeneratorService::fromScript($script, $durationSec * 1000);
            if (empty($srt)) return false;
            $lang = $this->language === 'en' ? 'en' : 'de';
            sleep(2);
            return $bunny->addCaptions($videoId, $srt, $lang, $lang === 'en' ? 'English' : 'Deutsch')['success'] ?? false;
        } catch (\Throwable $e) { error_log("Caption upload: " . $e->getMessage()); return false; }
    }

    private function generateChapterImages(string $chapTitle, string $courseTitle, int $num, int $total): array
    {
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->webappId);
        $images = [];
        $pexels = new PexelsService();
        $imgCount = $pexels->isConfigured() ? 1 : 3;

        if (!empty($falKey)) {
            $fal = new FalAiService($falKey);
            $prompts = [
                "Professional course visual for '{$chapTitle}'. Modern, cinematic, 16:9, no text.",
                "Abstract background for '{$courseTitle}', concept of '{$chapTitle}'. Gradient, 16:9, no text.",
                "Inspiring scene about '{$chapTitle}'. Clean, professional, 16:9, no text.",
            ];
            foreach (array_slice($prompts, 0, $imgCount) as $p) {
                $result = $fal->generateImage($p, ['size' => 'landscape_16_9']);
                if ($result['success'] && !empty($result['data']['images'][0]['url'])) {
                    $localFile = '/home/glulando/htdocs/glulando.de/storage/videos/' . uniqid('bg_') . '.jpg';
                    $imgData = @file_get_contents($result['data']['images'][0]['url']);
                    if ($imgData) { file_put_contents($localFile, $imgData); $images[] = $localFile; }
                }
            }
        }
        if (empty($images)) {
            $renderer = new VideoRenderService();
            $lbl = ($this->language === 'en' ? "Lesson {$num} of {$total}" : "Lektion {$num} von {$total}");
            $img = $renderer->generateSlideImage($chapTitle, $lbl);
            if ($img) $images[] = $img;
        }
        return $images;
    }

    private function generateStructureAndScripts(array $input): ?array
    {
        $topic = $input['topic']; $chapters = (int)($input['chapters'] ?? 5);
        $level = $input['level'] ?? 'beginner'; $niche = $input['niche'] ?? '';
        $structureType = $input['structure_type'] ?? 'flat'; $outline = $input['outline'] ?? [];
        $flatOutline = $this->flattenOutline($outline, $structureType);
        $outlineHint = '';
        if (!empty($flatOutline)) { $titles = array_map(fn($c) => $c['title'], $flatOutline); $outlineHint = "\n\nVorgegebene Gliederung:\n" . implode("\n", array_map(fn($t,$i)=>($i+1).". {$t}", $titles, array_keys($titles))); }
        $skillCtx = SkillPromptHelper::forWizard($this->webappId, 'course');
        $isEn = $this->language === 'en';
        $langInstr = $isEn ? 'Write ALL scripts in English. Professional, engaging tone.' : 'Schreibe ALLE Skripte auf Deutsch. Professionell, du-Form.';
        $system = ($isEn ? "You are an expert for online video courses. Respond ONLY with valid JSON." : "Du bist ein Experte fuer Online-Kurse. Antworte NUR mit validem JSON.") . "\n{$langInstr} Each script: 800-1500 words (5-10 min voice-over).";
        if ($skillCtx) $system .= "\n" . $skillCtx;

        $marketBlock = NicheResearchController::getMarketPromptBlock($this->market);

        $user = ($isEn ? "Video course" : "Videokurs") . ": \"{$topic}\"\n" . ($isEn ? "Lessons" : "Lektionen") . ": {$chapters}, Level: {$level}" . ($niche ? ", " . ($isEn ? "Target" : "Zielgruppe") . ": {$niche}" : "") . "{$outlineHint}{$marketBlock}\n\nJSON: {\"title\":\"...\",\"description\":\"3 sentences\",\"category\":\"...\",\"chapters\":[{\"title\":\"...\",\"description\":\"...\",\"script\":\"COMPLETE 800+ words\"}],\"learning_outcomes\":[\"...\"]}";
        foreach ($this->resolveProviders() as $p) {
            $result = $this->callProvider($p['name'], $p['key'], $p['model'], $system, $user);
            if ($result['success']) { $parsed = $this->parseJson($result['content']); if ($parsed) { $parsed['chapters'] = $this->injectModuleMetadata($parsed['chapters'] ?? [], $flatOutline); $parsed['structure_type'] = $structureType; $parsed['modules_outline'] = $outline; return $parsed; } }
        }
        return null;
    }

    private function flattenOutline(array $o, string $t): array { if ($t !== 'modular' || empty($o[0]['module'])) return $o; $f=[]; foreach ($o as $mi=>$m) { foreach ($m['lessons']??[] as $l) { $l['_module_title']=$m['module']; $l['_module_index']=$mi; $f[]=$l; } } return $f; }
    private function injectModuleMetadata(array $ch, array $fl): array { foreach ($ch as $i=>&$c) { if (isset($fl[$i])) { $c['_module_title']=$fl[$i]['_module_title']??null; $c['_module_index']=$fl[$i]['_module_index']??null; } } return $ch; }
    private function generateCourseThumbnail(string $title): ?string { $k=IntegrationKeyHelper::getKeySafe('fal',$this->webappId); if(empty($k))return null; $f=new FalAiService($k); $r=$f->generateThumbnail($title); return $r['success']?($r['data']['images'][0]['url']??null):null; }

    private function saveCourseToDb(array $structure, array $chapters, array $input): int
    {
        $cid = $this->db->insert("INSERT INTO courses (webapp_id, title, description, access_level, status, created_by, created_at) VALUES (?, ?, ?, 'member', 'draft', ?, NOW())", [$this->webappId, $structure['title']??$input['topic'], $structure['description']??'', $this->userId]);
        $mMap=[]; $isMod=($structure['structure_type']??'flat')==='modular';
        if ($isMod) { foreach ($structure['modules_outline']??[] as $mi=>$m) { $mMap[$mi]=$this->db->insert("INSERT INTO course_modules (course_id, title, description, sort_order, created_at) VALUES (?, ?, ?, ?, NOW())", [$cid, $m['module']??"Modul ".($mi+1), $m['description']??'', $mi]); } }
        $vids=[];
        foreach ($chapters as $i=>$ch) { if(empty($ch['title']))continue; $mid=($isMod&&isset($ch['module_index'])&&isset($mMap[$ch['module_index']]))?$mMap[$ch['module_index']]:null;
            $vids[]=$this->db->insert("INSERT INTO course_videos (course_id, module_id, title, description, video_url, duration_seconds, sort_order, is_free_preview, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())", [$cid, $mid, $ch['title'], $ch['description']??'', $ch['embed_url']??$ch['video_url']??'', $ch['duration_seconds']??0, $i, $ch['is_free_preview']?1:0]); }
        $this->db->execute("UPDATE courses SET video_ids = ? WHERE id = ?", [json_encode($vids), $cid]);
        return $cid;
    }

    private function resolveProviders(): array { $p=[]; foreach (['gemini'=>'gemini-2.0-flash','anthropic'=>'claude-sonnet-4-5-20250929','openai'=>'gpt-4o-mini'] as $s=>$m) { $k=IntegrationKeyHelper::getKeySafe($s,$this->webappId); if(!empty($k))$p[]=['name'=>$s,'key'=>$k,'model'=>$m]; } return $p; }
    private function updateStep(string $s, int $p): void { $this->db->execute("UPDATE content_generation_jobs SET pipeline_step=?, pipeline_progress=? WHERE id=?", [$s,$p,$this->jobId]); }
    private function fail(string $e): array { $this->db->execute("UPDATE content_generation_jobs SET status='failed', error_message=?, completed_at=NOW() WHERE id=?", [$e,$this->jobId]); return ['success'=>false,'error'=>$e,'job_id'=>$this->jobId]; }

    /** v1.9: maxOutputTokens massiv erhoeht + Timeout verlaengert */
    private function callProvider(string $n, string $k, string $m, string $sys, string $usr): array
    {
        $payload = match($n) {
            'gemini'=>['system_instruction'=>['parts'=>[['text'=>$sys]]],'contents'=>[['role'=>'user','parts'=>[['text'=>$usr]]]],'generationConfig'=>['temperature'=>0.7,'maxOutputTokens'=>65536,'responseMimeType'=>'application/json']],
            'anthropic'=>['model'=>$m,'max_tokens'=>16384,'system'=>$sys,'messages'=>[['role'=>'user','content'=>$usr]]],
            'openai'=>['model'=>$m,'max_tokens'=>16384,'messages'=>[['role'=>'system','content'=>$sys],['role'=>'user','content'=>$usr]],'response_format'=>['type'=>'json_object']],
            default=>[]
        };
        $url = match($n) { 'gemini'=>"https://generativelanguage.googleapis.com/v1beta/models/{$m}:generateContent?key={$k}", 'anthropic'=>'https://api.anthropic.com/v1/messages', 'openai'=>'https://api.openai.com/v1/chat/completions', default=>'' };
        $h = match($n) { 'gemini'=>['Content-Type: application/json'], 'anthropic'=>['x-api-key: '.$k,'anthropic-version: 2023-06-01','Content-Type: application/json'], 'openai'=>['Authorization: Bearer '.$k,'Content-Type: application/json'], default=>[] };
        if(empty($url))return ['success'=>false,'error'=>'Provider?'];
        $ch=curl_init($url); curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload),CURLOPT_HTTPHEADER=>$h,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>300]);
        $body=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        if($code>=400)return['success'=>false,'error'=>"HTTP {$code}"];
        $d=json_decode($body,true); $t=match($n){'gemini'=>$d['candidates'][0]['content']['parts'][0]['text']??null,'anthropic'=>$d['content'][0]['text']??null,'openai'=>$d['choices'][0]['message']['content']??null,default=>null};
        return $t?['success'=>true,'content'=>$t]:['success'=>false,'error'=>'Keine Antwort'];
    }

    private function parseJson(string $c): ?array { $c=preg_replace('/^```(?:json)?\s*/m','',preg_replace('/\s*```$/m','',trim($c))); $p=json_decode($c,true); if(!$p&&preg_match('/\{[\s\S]*\}/m',$c,$m))$p=json_decode($m[0],true); return $p; }

    public static function getProgress(int $jobId): ?array
    { $db=Database::getInstance(); $j=$db->queryOne("SELECT status,pipeline_step,pipeline_progress,pipeline_total,voice_provider,error_message,chapter_results FROM content_generation_jobs WHERE id=?",[$jobId]); if(!$j)return null;
        return['status'=>$j->status,'step'=>$j->pipeline_step,'progress'=>(int)$j->pipeline_progress,'total'=>(int)$j->pipeline_total,'percent'=>$j->pipeline_total>0?round(($j->pipeline_progress/$j->pipeline_total)*100):0,'voice_provider'=>$j->voice_provider,'error'=>$j->error_message,'chapters'=>$j->chapter_results?json_decode($j->chapter_results,true):null]; }
}
