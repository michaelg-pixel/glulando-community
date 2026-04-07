<?php
/**
 * glulando.de — Course Generator Pipeline v2.9
 * v2.9: fal.ai Diagnose direkt in chapter_results (kein Log noetig)
 * v2.8: DB-Diagnose in parameters
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Controllers\NicheResearchController;

class CourseGeneratorPipeline
{
    private Database $db;
    private int $webappId, $userId, $jobId;
    private string $voiceProvider, $language = 'de', $market = '';
    private array $voiceConfig, $visualConfig = [];
    private array $visualDiag = []; // v2.9: Diagnose pro Lektion

    public function __construct(int $wid, int $uid, string $vp = 'google', array $vc = [])
    { $this->db = Database::getInstance(); $this->webappId = $wid; $this->userId = $uid; $this->voiceProvider = $vp; $this->voiceConfig = $vc; }

    public function execute(array $input): array
    {
        $chapters = max(3, min(30, (int)($input['chapters'] ?? 5)));
        $this->language = in_array($input['language'] ?? '', ['de','en']) ? $input['language'] : 'de';
        $this->market = trim($input['market'] ?? '');
        $topic = $input['niche'] ?? $input['topic'] ?? '';
        $price = (float)($input['price'] ?? $input['price_suggestion'] ?? 0);

        $this->visualConfig = VisualQualityEngine::resolve($this->webappId, $price, $topic);

        $input['_pipeline_version'] = '2.9';
        $input['_visual_tier'] = $this->visualConfig['tier'];
        $input['_visual_ai_images'] = $this->visualConfig['ai_images'] ?? 0;
        $input['_visual_use_ai'] = $this->visualConfig['use_ai_images'] ?? false;
        $input['_visual_niche'] = $this->visualConfig['niche_category'] ?? 'unknown';
        $input['_fal_key_exists'] = !empty(IntegrationKeyHelper::getKeySafe('fal', $this->webappId));

        $this->jobId = $this->db->insert(
            "INSERT INTO content_generation_jobs (webapp_id, user_id, content_type, prompt, parameters, status, pipeline_step, pipeline_progress, pipeline_total, voice_provider, created_at, started_at) VALUES (?, ?, 'course_complete', ?, ?, 'processing', 'structure', 0, ?, ?, NOW(), NOW())",
            [$this->webappId, $this->userId, $topic, json_encode($input), 1 + $chapters * 5, $this->voiceProvider]
        );

        $jid = $this->jobId; $db = $this->db;
        register_shutdown_function(function() use ($jid, $db) {
            $err = error_get_last();
            if ($err && in_array($err['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE])) {
                try { $db->execute("UPDATE content_generation_jobs SET status='failed', error_message=?, completed_at=NOW() WHERE id=? AND status='processing'", ['PHP Fatal: ' . substr($err['message'], 0, 400) . ' in ' . basename($err['file'] ?? '') . ':' . ($err['line'] ?? 0), $jid]); } catch(\Throwable $e) {}
            }
        });
        @ini_set('memory_limit', '512M');

        try {
            $this->updateStep('structure', 0);
            $structure = $this->generateStructure($input);
            if (!$structure) return $this->fail('Kursstruktur konnte nicht generiert werden.');
            $lessons = $this->flattenModules($structure);
            $courseTitle = $structure['title'] ?? $topic;
            $actualTotal = 1 + count($lessons) * 5;
            $this->db->execute("UPDATE content_generation_jobs SET pipeline_total = ? WHERE id = ?", [$actualTotal, $this->jobId]);
            $this->updateStep('structure_done', 1);

            $chapterResults = [];
            foreach ($lessons as $i => $lesson) {
                $num = $i + 1; $title = $lesson['title'] ?? "Lektion {$num}"; $desc = $lesson['description'] ?? ''; $base = 1 + ($i * 5);

                $this->updateStep("script_{$num}", $base + 1);
                $script = $this->generateChapterScript($courseTitle, $title, $desc, $num, count($lessons), $input);
                if (empty($script)) { $chapterResults[] = ['chapter'=>$num,'title'=>$title,'error'=>'Skript fehlgeschlagen','_mod_idx'=>$lesson['_mod_idx']??0]; continue; }

                $this->updateStep("tts_{$num}", $base + 2);
                $tts = TtsService::create($this->webappId, $this->voiceProvider) ?: TtsService::createBestAvailable($this->webappId);
                if (!$tts) return $this->fail("Kein TTS-Provider.");
                $tts->setMarketLocale($this->market, $this->language);
                $audio = $tts->synthesize($script);
                if (!$audio['success']) return $this->fail("TTS {$num}: " . $audio['error']);

                $this->updateStep("image_{$num}", $base + 3);
                $this->visualDiag = [];
                try { $images = $this->generateVisuals($title, $script, $num, count($lessons)); }
                catch (\Throwable $e) { $this->visualDiag['exception'] = $e->getMessage(); $images = []; }

                $this->updateStep("render_{$num}", $base + 4);
                $renderer = new EnhancedVideoRenderer($this->webappId, $this->language);
                $lessonPexels = VisualQualityEngine::lessonSearchTerms($title, $topic);
                $vConf = array_merge($this->visualConfig, ['pexels_keywords' => $lessonPexels]);
                $video = $renderer->render($audio['file'], ['title'=>$title,'chapter_number'=>$num,'total_chapters'=>count($lessons),'topic'=>$topic?:$courseTitle,'images'=>$images,'visual'=>$vConf]);
                if (!$video['success']) return $this->fail("Render {$num}: " . ($video['error'] ?? 'Fehler'));
                foreach ($images as $img) { if (file_exists($img)) @unlink($img); }

                $this->updateStep("upload_{$num}", $base + 5);
                $bunny = BunnyService::fromWebApp($this->webappId);
                $upload = $bunny ? $bunny->uploadFile($video['file'], "{$courseTitle} — {$title}") : null;
                $captions = false;
                if ($bunny && ($upload['success'] ?? false) && ($upload['video_id'] ?? '')) {
                    $captions = $this->uploadCaptions($bunny, $upload['video_id'], $script, $video['duration_seconds'] ?? 0);
                }
                $cr = [
                    'chapter'=>$num,'title'=>$title,'description'=>$desc,'script'=>$script,
                    'duration_seconds'=>$video['duration_seconds'],'video_file'=>$video['file'],
                    'embed_url'=>$upload['success']??false?$upload['embed_url']:null,
                    'bunny_video_id'=>$upload['video_id']??null,'is_free_preview'=>$i===0,
                    'has_captions'=>$captions,'render_mode'=>$video['render_mode']??'unknown',
                    '_mod_idx'=>$lesson['_mod_idx']??0,
                    '_images_total'=>count($images),
                    '_visual_diag'=>$this->visualDiag,
                ];
                $chapterResults[] = $cr;
                @unlink($audio['file']);
            }

            $this->updateStep('db_save', $actualTotal);
            $courseId = $this->saveCourseToDb($structure, $chapterResults, $input);
            $thumb = $this->generateCourseThumbnail($courseTitle);
            if ($thumb) $this->db->execute("UPDATE courses SET thumbnail_url = ? WHERE id = ?", [$thumb, $courseId]);
            $this->db->execute("UPDATE content_generation_jobs SET status='completed', pipeline_step='done', pipeline_progress=pipeline_total, result=?, chapter_results=?, completed_at=NOW() WHERE id=?",
                [json_encode($structure), json_encode($chapterResults), $this->jobId]);
            foreach ($chapterResults as $cr) { if (!empty($cr['video_file']) && file_exists($cr['video_file'])) @unlink($cr['video_file']); }
            return ['success'=>true,'job_id'=>$this->jobId,'course_id'=>$courseId,'chapters_created'=>count($chapterResults)];
        } catch (\Throwable $e) { return $this->fail($e->getMessage()); }
    }

    /** v2.9: Diagnose direkt in $this->visualDiag schreiben */
    private function generateVisuals(string $title, string $script, int $num, int $total): array
    {
        $theme = $this->visualConfig['theme'] ?? null;
        $slideData = InfographicSlideService::extractFromScript($script, $title, $this->language);
        $slides = InfographicSlideService::generateForLesson($slideData, $num, $total, -1, $theme);
        $this->visualDiag['gd_slides'] = count($slides);

        $aiCount = (int)($this->visualConfig['ai_images'] ?? 0);
        $useAi = $this->visualConfig['use_ai_images'] ?? false;
        $this->visualDiag['ai_requested'] = $aiCount;
        $this->visualDiag['use_ai'] = $useAi;

        if (!$useAi || $aiCount <= 0) {
            $this->visualDiag['skip_reason'] = 'use_ai=false or count=0';
            return $slides;
        }

        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->webappId);
        $this->visualDiag['fal_key_len'] = strlen($falKey);
        if (!$falKey) {
            $this->visualDiag['skip_reason'] = 'fal_key_empty';
            return $slides;
        }

        $fal = new FalAiService($falKey);
        $niche = $this->visualConfig['niche_category'] ?? 'general';
        $style = $this->visualConfig['slide_style'] ?? 'professional';
        $prompts = VisualQualityEngine::aiImagePrompts($title, mb_substr($script, 0, 300), $niche, $style, $aiCount);
        $this->visualDiag['prompts_count'] = count($prompts);
        $aiFiles = [];
        $apiResults = [];

        foreach ($prompts as $pi => $prompt) {
            $apiResult = ['idx' => $pi, 'prompt_start' => mb_substr($prompt, 0, 60)];
            try {
                $result = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'landscape_16_9']);
                $apiResult['success'] = $result['success'];
                $apiResult['error'] = $result['error'] ?? null;
                if ($result['success'] && !empty($result['data']['images'][0]['url'])) {
                    $imgUrl = $result['data']['images'][0]['url'];
                    $apiResult['img_url'] = mb_substr($imgUrl, 0, 80);
                    $localFile = '/home/glulando/htdocs/glulando.de/storage/videos/' . uniqid('ai_') . '.png';
                    $imgData = @file_get_contents($imgUrl);
                    $apiResult['download_bytes'] = $imgData ? strlen($imgData) : 0;
                    if ($imgData && file_put_contents($localFile, $imgData)) {
                        $aiFiles[] = $localFile;
                        $apiResult['saved'] = true;
                    } else {
                        $apiResult['saved'] = false;
                    }
                } else {
                    $apiResult['no_image_url'] = true;
                    $apiResult['data_keys'] = $result['data'] ? array_keys($result['data']) : [];
                }
            } catch (\Throwable $e) {
                $apiResult['exception'] = $e->getMessage();
            }
            $apiResults[] = $apiResult;
        }

        $this->visualDiag['fal_results'] = $apiResults;
        $this->visualDiag['ai_success'] = count($aiFiles);

        if (empty($aiFiles)) return $slides;

        $merged = []; $aiIdx = 0;
        $gap = max(1, (int)ceil(count($slides) / (count($aiFiles) + 1)));
        foreach ($slides as $si => $slide) {
            $merged[] = $slide;
            if (($si + 1) % $gap === 0 && $aiIdx < count($aiFiles)) { $merged[] = $aiFiles[$aiIdx++]; }
        }
        while ($aiIdx < count($aiFiles)) { $merged[] = $aiFiles[$aiIdx++]; }
        $this->visualDiag['merged_total'] = count($merged);
        return $merged;
    }

    private function generateStructure(array $input): ?array
    {
        $topic = $input['topic']; $chapters = (int)($input['chapters'] ?? 5); $level = $input['level'] ?? 'beginner'; $niche = $input['niche'] ?? '';
        $isEn = $this->language === 'en'; $modCount = max(1, min(6, (int)ceil($chapters / 4)));
        $system = ($isEn ? "You are an expert for online video courses. Respond ONLY with valid JSON." : "Du bist ein Experte fuer Online-Kurse. Antworte NUR mit validem JSON.")
            . ($isEn ? "\nCreate {$modCount} modules with total EXACTLY {$chapters} lessons." : "\nErstelle {$modCount} Module mit insgesamt GENAU {$chapters} Lektionen.");
        $marketBlock = NicheResearchController::getMarketPromptBlock($this->market);
        $user = ($isEn ? "Video course" : "Videokurs") . ": \"{$topic}\"\nModules: {$modCount}, " . ($isEn ? "Total lessons" : "Lektionen") . ": {$chapters}, Level: {$level}"
            . ($niche ? ", " . ($isEn ? "Target" : "Zielgruppe") . ": {$niche}" : "") . "{$marketBlock}\n\n"
            . "JSON: {\"title\":\"...\",\"description\":\"...\",\"category\":\"...\",\"modules\":[{\"title\":\"...\",\"description\":\"...\",\"lessons\":[{\"title\":\"...\",\"description\":\"...\"}]}],\"learning_outcomes\":[\"...\"]}";
        foreach ($this->resolveProviders() as $p) { $r = $this->callProvider($p['name'], $p['key'], $p['model'], $system, $user, 4096);
            if ($r['success']) { $parsed = $this->parseJson($r['content']); if ($parsed && (!empty($parsed['modules']) || !empty($parsed['chapters']))) return $parsed; } }
        return null;
    }

    private function flattenModules(array $s): array
    { $out = [];
        if (!empty($s['modules'])) { foreach ($s['modules'] as $mi => $mod) { foreach ($mod['lessons'] ?? [] as $l) { $l['_mod_idx'] = $mi; $out[] = $l; } } }
        elseif (!empty($s['chapters'])) { foreach ($s['chapters'] as $ch) { $ch['_mod_idx'] = 0; $out[] = $ch; } }
        return $out; }

    private function generateChapterScript(string $ct, string $t, string $d, int $n, int $tot, array $in): string
    {
        $isEn = $this->language === 'en';
        $sys = ($isEn ? "You are a scriptwriter. Plain speech text ONLY. No markdown." : "Du bist Skriptautor. NUR Sprechtext. Kein Markdown.");
        $usr = ($isEn?"Course":"Kurs").": \"{$ct}\"\n".($isEn?"Lesson {$n}/{$tot}":"Lektion {$n}/{$tot}").": \"{$t}\"\n".($isEn?"Desc":"Beschreibung").": {$d}\nLevel: ".($in['level']??'beginner')
            ."\n\n".($isEn?"Write COMPLETE voice-over, 800-1200 words. Plain text.":"Komplettes Voice-Over-Skript, 800-1200 Woerter. Nur Fliesstext.");
        foreach ($this->resolveProviders() as $p) { $r = $this->callProvider($p['name'], $p['key'], $p['model'], $sys, $usr, 8192); if ($r['success'] && strlen($r['content']??'') > 200) return $r['content']; }
        return '';
    }

    private function uploadCaptions(BunnyService $b, string $vid, string $s, int $d): bool
    { if ($d < 3) return false; try { $srt = SrtGeneratorService::fromScript($s, $d*1000); if (!$srt) return false; sleep(2); return $b->addCaptions($vid, $srt, $this->language==='en'?'en':'de', $this->language==='en'?'English':'Deutsch')['success']??false; } catch (\Throwable $e) { return false; } }

    private function generateCourseThumbnail(string $t): ?string
    { $box = CourseBoxCoverService::generate($t); if ($box['success']) return $box['url'];
        $k = IntegrationKeyHelper::getKeySafe('fal', $this->webappId); if (!$k) return null;
        $r = (new FalAiService($k))->generateThumbnail($t); return $r['success'] ? ($r['data']['images'][0]['url'] ?? null) : null; }

    private function saveCourseToDb(array $structure, array $chapters, array $input): int
    {
        $cid = $this->db->insert("INSERT INTO courses (webapp_id, title, description, access_level, status, created_by, created_at) VALUES (?, ?, ?, 'member', 'published', ?, NOW())",
            [$this->webappId, $structure['title']??$input['topic'], $structure['description']??'', $this->userId]);
        $modules = $structure['modules'] ?? []; $modMap = [];
        if (!empty($modules)) { foreach ($modules as $mi => $mod) { $modMap[$mi] = $this->db->insert("INSERT INTO course_modules (course_id, title, description, sort_order, drip_type, drip_days) VALUES (?, ?, ?, ?, 'immediate', 0)", [$cid, $mod['title']??'Modul '.($mi+1), $mod['description']??'', $mi]); } }
        else { $modMap[0] = $this->db->insert("INSERT INTO course_modules (course_id, title, description, sort_order, drip_type, drip_days) VALUES (?, ?, '', 0, 'immediate', 0)", [$cid, $structure['title'] ?? 'Kurs']); }
        $vids = [];
        foreach ($chapters as $i => $ch) { if (empty($ch['title']) || !empty($ch['error'])) continue;
            $mi = $ch['_mod_idx'] ?? 0; $modId = $modMap[$mi] ?? ($modMap[0] ?? null);
            $vids[] = $this->db->insert("INSERT INTO course_videos (course_id, module_id, title, description, video_url, duration_seconds, sort_order, is_free_preview, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [$cid, $modId, $ch['title'], $ch['description']??'', $ch['embed_url']??'', $ch['duration_seconds']??0, $i, $ch['is_free_preview']?1:0]); }
        $this->db->execute("UPDATE courses SET video_ids = ? WHERE id = ?", [json_encode($vids), $cid]);
        return $cid;
    }

    private function resolveProviders(): array { $p=[]; foreach (['gemini'=>'gemini-2.0-flash','anthropic'=>'claude-sonnet-4-5-20250929','openai'=>'gpt-4o-mini'] as $s=>$m) { $k=IntegrationKeyHelper::getKeySafe($s,$this->webappId); if(!$k)continue; $p[]=['name'=>$s,'key'=>$k,'model'=>$m]; } return $p; }
    private function updateStep(string $s, int $p): void { $this->db->execute("UPDATE content_generation_jobs SET pipeline_step=?, pipeline_progress=? WHERE id=?", [$s,$p,$this->jobId]); }
    private function fail(string $e): array { $this->db->execute("UPDATE content_generation_jobs SET status='failed', error_message=?, completed_at=NOW() WHERE id=?", [$e,$this->jobId]); return ['success'=>false,'error'=>$e,'job_id'=>$this->jobId]; }

    private function callProvider(string $n, string $k, string $m, string $sys, string $usr, int $maxTokens = 8192): array
    {
        $payload = match($n) { 'gemini'=>['system_instruction'=>['parts'=>[['text'=>$sys]]],'contents'=>[['role'=>'user','parts'=>[['text'=>$usr]]]],'generationConfig'=>['temperature'=>0.7,'maxOutputTokens'=>$maxTokens,'responseMimeType'=>($maxTokens<=4096?'application/json':'text/plain')]], 'anthropic'=>['model'=>$m,'max_tokens'=>$maxTokens,'system'=>$sys,'messages'=>[['role'=>'user','content'=>$usr]]], 'openai'=>['model'=>$m,'max_tokens'=>$maxTokens,'messages'=>[['role'=>'system','content'=>$sys],['role'=>'user','content'=>$usr]]], default=>[] };
        if ($n === 'openai' && $maxTokens <= 4096) $payload['response_format'] = ['type'=>'json_object'];
        $url = match($n) { 'gemini'=>"https://generativelanguage.googleapis.com/v1beta/models/{$m}:generateContent?key={$k}", 'anthropic'=>'https://api.anthropic.com/v1/messages', 'openai'=>'https://api.openai.com/v1/chat/completions', default=>'' };
        $h = match($n) { 'gemini'=>['Content-Type: application/json'], 'anthropic'=>['x-api-key: '.$k,'anthropic-version: 2023-06-01','Content-Type: application/json'], 'openai'=>['Authorization: Bearer '.$k,'Content-Type: application/json'], default=>[] };
        if(!$url) return ['success'=>false,'error'=>'Provider?'];
        $ch=curl_init($url); curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload),CURLOPT_HTTPHEADER=>$h,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>180]);
        $body=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        if($code>=400) return['success'=>false,'error'=>"HTTP {$code}"];
        $d=json_decode($body,true); $t=match($n){'gemini'=>$d['candidates'][0]['content']['parts'][0]['text']??null,'anthropic'=>$d['content'][0]['text']??null,'openai'=>$d['choices'][0]['message']['content']??null,default=>null};
        return $t?['success'=>true,'content'=>$t]:['success'=>false,'error'=>'Keine Antwort'];
    }

    private function parseJson(string $c): ?array { $c=preg_replace('/^```(?:json)?\s*/m','',preg_replace('/\s*```$/m','',trim($c))); $p=json_decode($c,true); if(!$p&&preg_match('/\{[\s\S]*\}/m',$c,$m))$p=json_decode($m[0],true); return $p; }

    public static function getProgress(int $jid): ?array
    { $db=Database::getInstance(); $j=$db->queryOne("SELECT status,pipeline_step,pipeline_progress,pipeline_total,voice_provider,error_message FROM content_generation_jobs WHERE id=?",[$jid]); if(!$j)return null;
        return['status'=>$j->status,'step'=>$j->pipeline_step,'progress'=>(int)$j->pipeline_progress,'total'=>(int)$j->pipeline_total,'percent'=>$j->pipeline_total>0?round(($j->pipeline_progress/$j->pipeline_total)*100):0,'voice_provider'=>$j->voice_provider,'error'=>$j->error_message]; }
}
