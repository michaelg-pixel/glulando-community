<?php
/**
 * glulando.de — PPTX Course Controller v3.1
 * v3.1: Tolerante JSON-Shape-Erkennung — wenn ein Provider JSON ohne
 *       'script'-Feld zurueckliefert, werden Alternativnamen geprueft
 *       (voiceover, text, content, sprechtext) sowie das erste lange
 *       String-Feld als Fallback. Verhindert silent failures bei
 *       Gemini/DeepSeek, die nicht immer 'script' als Key nutzen.
 * v3.0: Provider-Chain — gemini → openai → deepseek → mistral → groq → anthropic.
 * v2.9: Aggregierte AI-Diagnostik.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Helpers\IntegrationKeyHelper;
use Glulando\Services\CourseBoxCoverService;

class PptxCourseController
{
    private Database $db;
    private static ?string $lastAiError = null;
    public function __construct() { $this->db = Database::getInstance(); }
    private static function ae(string $m): void { self::$lastAiError = (self::$lastAiError?self::$lastAiError.' || ':'').$m; }

    public function upload(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid();
        if (empty($_FILES['file'])) {
            $maxPost = ini_get('post_max_size'); $maxUpload = ini_get('upload_max_filesize');
            $cl = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($cl > 0 && ($cl > $this->parseSize($maxPost) || $cl > $this->parseSize($maxUpload))) {
                Response::error("Datei zu gross. Max: {$maxUpload}. Deine: " . round($cl/1048576, 1) . " MB.", 413);
            } else { Response::error("Keine Datei empfangen. (post_max_size={$maxPost}, upload_max_filesize={$maxUpload})", 422); }
            return;
        }
        $file = $_FILES['file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors = [1=>'upload_max_filesize',2=>'MAX_FILE_SIZE',3=>'Teilweise',4=>'Keine Datei',6=>'Temp fehlt',7=>'Schreibfehler',8=>'Extension'];
            Response::error('Upload-Fehler: ' . ($errors[$file['error']] ?? "Code {$file['error']}"), 422); return;
        }
        $nameLower = strtolower($file['name']);
        $isPdf = str_ends_with($nameLower, '.pdf');
        $isPptx = str_ends_with($nameLower, '.pptx') || str_ends_with($nameLower, '.ppt');
        $allowedMime = ['application/pdf','application/vnd.openxmlformats-officedocument.presentationml.presentation','application/vnd.ms-powerpoint'];
        if (!in_array($file['type'], $allowedMime) && !$isPdf && !$isPptx) { Response::error('Nur PDF- oder PPTX-Dateien erlaubt.', 422); return; }
        if ($file['size'] > 200*1024*1024) { Response::error('Max 200 MB.', 422); return; }
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/pptx";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        $ext = $isPdf ? 'pdf' : 'pptx';
        $filename = "pptx_".time().'_'.bin2hex(random_bytes(4)).".{$ext}";
        $targetPath = "{$uploadDir}/{$filename}";
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) { Response::error('Upload fehlgeschlagen.', 500); return; }

        $jobId = $this->db->insert(
            "INSERT INTO async_jobs (webapp_id,user_id,job_type,payload,status,started_at) VALUES (?,?,'pptx_parse',?,'processing',NOW())",
            [$wid, $user->sub, json_encode(['file_path'=>$targetPath,'file_url'=>"/uploads/{$wid}/pptx/{$filename}",'original_name'=>$file['name'],'course_title'=>pathinfo($file['name'],PATHINFO_FILENAME),'format'=>$ext])]
        );

        try {
            if ($isPdf) {
                $slides = $this->parsePdf($targetPath, $wid, (int)$jobId, $file['name']);
                $imagesReady = true;
            } else {
                $slides = $this->parsePptx($targetPath, $wid, (int)$jobId, $file['name'], true);
                $imagesReady = false;
                $bgScript = dirname(__DIR__, 2) . '/scripts/pptx-bg-images.php';
                exec(sprintf('/usr/bin/php8.5 %s %d %d >> /tmp/pptx-bg.log 2>&1 &', escapeshellarg($bgScript), $jobId, $wid));
            }
        } catch (\Throwable $e) {
            error_log("[PPTX Upload] Job {$jobId} Exception: " . $e->getMessage());
            $this->db->execute("UPDATE async_jobs SET status='failed', error_message=? WHERE id=?", [mb_substr($e->getMessage(), 0, 500), $jobId]);
            Response::error('Parsing fehlgeschlagen: ' . mb_substr($e->getMessage(), 0, 200), 500);
            return;
        }

        $imgCount = 0;
        foreach ($slides as $s) { if (!empty($s->slide_image_url)) $imgCount++; }

        $this->db->execute("UPDATE async_jobs SET status='completed', result=?, completed_at=NOW() WHERE id=?",
            [json_encode(['slide_count'=>count($slides),'images_extracted'=>$imgCount,'images_pending'=>!$imagesReady]), $jobId]);

        Response::success(['job_id'=>(int)$jobId,'slides'=>$slides,'course_title'=>pathinfo($file['name'],PATHINFO_FILENAME),
            'slide_count'=>count($slides),'images_extracted'=>$imgCount,'images_pending'=>!$imagesReady],
            $isPdf ? 'PDF geparst — Bilder sofort verfuegbar.' : 'PPTX geparst — Bilder werden im Hintergrund generiert.');
    }

    private function parsePdf(string $fp, int $wid, int $jobId, string $on): array
    {
        $od = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/slides/{$jobId}";
        if (!is_dir($od)) mkdir($od, 0755, true);
        exec(sprintf('pdftoppm -png -r 150 %s %s/slide 2>&1', escapeshellarg($fp), escapeshellarg($od)), $out, $rc);
        if ($rc !== 0) error_log("[PDF Parser] pdftoppm exit={$rc}: " . implode(' ', $out));
        $pngs = glob("{$od}/slide-*.png"); sort($pngs); $pageCount = count($pngs);
        if ($pageCount < 1) {
            $pi = trim(shell_exec(sprintf('pdfinfo %s 2>/dev/null | grep -i "^Pages:" | awk \'{print $2}\'', escapeshellarg($fp))) ?: '1');
            $pageCount = max(1, (int)$pi);
        }
        for ($i = 1; $i <= $pageCount; $i++) {
            $text = trim(shell_exec(sprintf('pdftotext -f %d -l %d -enc UTF-8 %s - 2>/dev/null', $i, $i, escapeshellarg($fp))) ?: '');
            $lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
            $title = !empty($lines[0]) ? mb_substr($lines[0], 0, 80) : "Folie {$i}";
            $imgUrl = isset($pngs[$i - 1]) ? "/uploads/{$wid}/slides/{$jobId}/" . basename($pngs[$i - 1]) : null;
            $module = ($i === 1) ? 'Einleitung' : (($i === $pageCount && $pageCount > 2) ? 'Zusammenfassung' : 'Modul ' . ((int)floor(($i - 1) / 3) + 1));
            $this->db->insert(
                "INSERT INTO course_slides (webapp_id,job_id,original_filename,slide_number,slide_image_url,text_content,lesson_title,module_title,status) VALUES (?,?,?,?,?,?,?,?,'parsed')",
                [$wid, $jobId, $on, $i, $imgUrl, $text, $title, $module]
            );
        }
        return $this->db->query("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number", [$jobId, $wid]) ?: [];
    }

    public function reParse(array $params = []): void
    {
        $this->auth(); $wid = $this->wid(); $jobId = (int)($params['jobId'] ?? 0);
        $job = $this->db->queryOne("SELECT * FROM async_jobs WHERE id=? AND webapp_id=? AND job_type='pptx_parse'", [$jobId, $wid]);
        if (!$job) { Response::error('Job nicht gefunden.', 404); return; }
        $payload = json_decode($job->payload, true) ?: [];
        $fmt = $payload['format'] ?? 'pptx';
        if ($fmt === 'pdf') {
            $this->db->execute("DELETE FROM course_slides WHERE job_id=? AND webapp_id=?", [$jobId, $wid]);
            $slides = $this->parsePdf($payload['file_path'], $wid, $jobId, $payload['original_name'] ?? '');
            Response::success(['slides' => $slides, 'count' => count($slides)], 'PDF neu geparst.');
            return;
        }
        $bgScript = dirname(__DIR__, 2) . '/scripts/pptx-bg-images.php';
        exec(sprintf('/usr/bin/php8.5 %s %d %d >> /tmp/pptx-bg.log 2>&1 &', escapeshellarg($bgScript), $jobId, $wid));
        Response::success(['status' => 'started'], 'Bildgenerierung gestartet.');
    }

    private function parseSize(string $size): int
    { $u = strtolower(substr(trim($size), -1)); $v = (int)$size;
      return match($u) { 'g'=>$v*1073741824, 'm'=>$v*1048576, 'k'=>$v*1024, default=>$v }; }

    public function getSlides(array $params = []): void
    { $this->auth(); $wid=$this->wid(); $jobId=(int)($params['jobId']??0);
      $slides=$this->db->query("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number ASC",[$jobId,$wid]);
      $hasImages = false;
      foreach ($slides ?: [] as $s) { if (!empty($s->slide_image_url)) { $hasImages = true; break; } }
      Response::success(['slides'=>$slides?:[],'count'=>count($slides?:[]),'has_images'=>$hasImages]); }

    public function updateSlides(array $params = []): void
    { $this->auth(); $wid=$this->wid(); $jobId=(int)($params['jobId']??0);
      $input=json_decode(file_get_contents('php://input'),true)?:[];
      foreach($input['slides']??[] as $s){$id=(int)($s['id']??0); if(!$id) continue;
        $this->db->execute("UPDATE course_slides SET tts_script=?,module_title=?,lesson_title=?,slide_number=? WHERE id=? AND webapp_id=? AND job_id=?",
          [$s['tts_script']??null,$s['module_title']??null,$s['lesson_title']??null,(int)($s['slide_number']??0),$id,$wid,$jobId]);}
      Response::success(null,'Slides aktualisiert.'); }

    public function generateScriptSingle(array $params = []): void
    {
        $this->auth(); $wid=$this->wid(); $jobId=(int)($params['jobId']??0); $slideNum=(int)($params['slideNum']??0);
        $input=json_decode(file_get_contents('php://input'),true)?:[];
        $tone=$input['tone']??'professionell'; $lang=$input['language']??'de'; $wt=(int)($input['words_per_slide']??300);
        $slide=$this->db->queryOne("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? AND slide_number=?",[$jobId,$wid,$slideNum]);
        if(!$slide){Response::error("Folie {$slideNum} nicht gefunden.",404);return;}
        $totalSlides = (int)($this->db->queryOne("SELECT COUNT(*) as cnt FROM course_slides WHERE job_id=? AND webapp_id=?",[$jobId,$wid])->cnt ?? 1);
        $text = $slide->speaker_notes ?: ($slide->text_content ?? '') ?: $slide->lesson_title ?: 'Kein Inhalt';
        $isFirst = ($slideNum === 1); $isLast = ($slideNum === $totalSlides);
        $positionHint = $isFirst ? "Dies ist die ERSTE Folie — starte mit einer kurzen Einleitung (NICHT 'Herzlich Willkommen')."
            : ($isLast ? "Dies ist die LETZTE Folie — fasse zusammen und gib einen Call-to-Action."
            : "Dies ist Folie {$slideNum} von {$totalSlides} — steige direkt ins Thema ein, KEINE Begruessung.");
        $prompt = "Du bist ein erfahrener Kurs-Dozent. Erstelle ein Voiceover-Script.\n\nKONTEXT: Folie {$slideNum}/{$totalSlides}\nTITEL: ".($slide->lesson_title?:'-')."\nMODUL: ".($slide->module_title?:'-')."\nINHALT:\n{$text}\n\nPOSITION: {$positionHint}\n\nREGELN:\n- Ca. {$wt} Woerter natuerlicher Sprechtext\n- Beispiele, Analogien, Praxistipps\n- Dozent-Stil, kein Stichpunkt-Vorlesen\n- Ton: {$tone}, Sprache: {$lang}\n- Kein Markdown, nur Fliesstext\n- NICHT mit 'Herzlich Willkommen' beginnen\n- Jede Folie einzigartiger Einstieg\n\nAntworte AUSSCHLIESSLICH als JSON in genau diesem Format (keine anderen Felder):\n{\"script\": \"<dein Voiceover-Text hier>\"}";
        $configs = $this->getAllAiConfigs($wid);
        if (empty($configs)) { Response::error('Kein KI-API-Key konfiguriert.', 422); return; }
        self::$lastAiError = null;
        $r = null;
        foreach ($configs as $ai) { $r = $this->callAiSingle($ai, $prompt, max(2000, $wt*2)); if ($r && !empty($r['script'] ?? '')) break; }
        if (!$r || empty($r['script'] ?? '')) {
            $diag = self::$lastAiError ? " | Diag: " . self::$lastAiError : '';
            Response::error('Alle KI-Provider fehlgeschlagen.' . $diag, 502);
            return;
        }
        $script = $r['script']; $wc = str_word_count($script);
        $this->db->execute("UPDATE course_slides SET tts_script=?,status='scripted' WHERE id=?", [$script, $slide->id]);
        Response::success(['slide_number'=>$slideNum,'script'=>$script,'word_count'=>$wc], "Script Folie {$slideNum} ({$wc} W.).");
    }

    public function getVoices(array $params = []): void
    {
        $this->auth(); $wid=$this->wid(); $p=$params['provider']??'openai';
        if($p==='openai'){Response::success(['voices'=>[['id'=>'alloy','name'=>'Alloy (neutral)'],['id'=>'nova','name'=>'Nova (weiblich)'],['id'=>'shimmer','name'=>'Shimmer (weiblich)'],['id'=>'echo','name'=>'Echo (maennlich)'],['id'=>'onyx','name'=>'Onyx (maennlich)'],['id'=>'fable','name'=>'Fable (britisch)']]]);return;}
        if($p==='google'){Response::success(['voices'=>[['id'=>'de-DE-Standard-A','name'=>'Deutsch Standard A'],['id'=>'de-DE-Standard-B','name'=>'Deutsch Standard B'],['id'=>'de-DE-Wavenet-A','name'=>'Deutsch Wavenet A'],['id'=>'de-DE-Wavenet-B','name'=>'Deutsch Wavenet B']]]);return;}
        if($p==='elevenlabs'){
            $key = IntegrationKeyHelper::getKeySafe('elevenlabs', $wid);
            if(!$key){Response::success(['voices'=>[['id'=>'21m00Tcm4TlvDq8ikWAM','name'=>'Rachel'],['id'=>'EXAVITQu4vr4xnSDxMaL','name'=>'Bella']]]);return;}
            $ch=curl_init('https://api.elevenlabs.io/v1/voices');curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['xi-api-key: '.$key],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15]);
            $resp=curl_exec($ch);$data=json_decode($resp,true);$voices=[];
            foreach(($data['voices']??[]) as $v){$voices[]=['id'=>$v['voice_id'],'name'=>$v['name'].' ('.($v['labels']['accent']??$v['category']??')').''];}
            if(empty($voices)) $voices=[['id'=>'21m00Tcm4TlvDq8ikWAM','name'=>'Rachel (default)']];
            Response::success(['voices'=>$voices]);return;
        }
        Response::success(['voices'=>[]]);
    }

    public function generateScripts(array $params = []): void
    { $this->auth(); $wid=$this->wid(); $jobId=(int)($params['jobId']??0);
      $input=json_decode(file_get_contents('php://input'),true)?:[];
      $tone=$input['tone']??'professionell'; $lang=$input['language']??'de'; $tw=(int)($input['total_words']??3000);
      $slides=$this->db->query("SELECT id,slide_number,speaker_notes,lesson_title FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number ASC",[$jobId,$wid]);
      if(empty($slides)){Response::error('Keine Slides.',404);return;}
      $n=count($slides);$wps=(int)round($tw/$n);$st=[];
      foreach($slides as $s){$st[]="Folie {$s->slide_number} (Titel: ".($s->lesson_title?:'-')."): ".($s->speaker_notes?:$s->lesson_title?:'Kein Text');}
      $prompt="Du bist ein Kurs-Dozent. {$n} Folien. ~{$tw} Woerter (~{$wps}/Folie). Ton: {$tone}, Sprache: {$lang}. Natuerlich, kein Markdown. WICHTIG: Nur Folie 1 darf eine Einleitung haben. Alle anderen steigen direkt ins Thema ein.\n\n".implode("\n\n",$st)."\n\nAntworte AUSSCHLIESSLICH als JSON-Array: [{\"slide_number\":1,\"script\":\"...\"},{\"slide_number\":2,\"script\":\"...\"}]";
      $configs=$this->getAllAiConfigs($wid); if(empty($configs)){Response::error('Kein KI-API-Key.',422);return;}
      self::$lastAiError = null; $scripts=null;
      foreach($configs as $ai){$scripts=$this->callAi($ai,$prompt,min(16000,max(8000,$tw*2)));if($scripts)break;}
      if(!$scripts){$diag=self::$lastAiError?' | Diag: '.self::$lastAiError:'';Response::error('KI fehlgeschlagen.'.$diag,502);return;}
      $tg=0;foreach($scripts as $sc){$num=(int)($sc['slide_number']??0);$scr=$sc['script']??'';
        if($num>0&&$scr){$this->db->execute("UPDATE course_slides SET tts_script=?,status='scripted' WHERE job_id=? AND webapp_id=? AND slide_number=?",[$scr,$jobId,$wid,$num]);$tg+=str_word_count($scr);}}
      $updated=$this->db->query("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number ASC",[$jobId,$wid]);
      Response::success(['slides'=>$updated?:[],'total_words'=>$tg,'target_words'=>$tw],"~{$tg} Woerter."); }

    public function createCourse(array $params = []): void
    {
        $user=$this->auth(); $wid=$this->wid(); $jobId=(int)($params['jobId']??0);
        $input=json_decode(file_get_contents('php://input'),true)?:[]; $title=trim($input['title']??'Neuer Kurs');
        $slides=$this->db->query("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number ASC",[$jobId,$wid]);
        if(empty($slides)){Response::error('Keine Slides.',404);return;}
        $courseId=$this->db->insert("INSERT INTO courses (webapp_id,title,description,status,generation_status,created_by,created_at) VALUES (?,?,?,'draft','draft',?,NOW())",
            [$wid,$title,$input['description']??'',$user->sub]);
        $modules=[];$videoIds=[];
        foreach($slides as $s){$m=$s->module_title?:'Modul 1';if(!isset($modules[$m]))$modules[$m]=[];$modules[$m][]=$s;}
        $mi=0;foreach($modules as $mt=>$ms){
            $mid=$this->db->insert("INSERT INTO course_modules (course_id,title,sort_order) VALUES (?,?,?)",[$courseId,$mt,$mi]);
            foreach($ms as $li=>$sl){
                $lessonTitle = $sl->lesson_title ?: "Lektion ".($li+1);
                $this->db->insert("INSERT INTO course_videos (course_id,module_id,title,video_url,transcript,sort_order) VALUES (?,?,?,?,?,?)",
                    [$courseId,(int)$mid,$lessonTitle,$sl->video_url?:'',$sl->tts_script?:$sl->speaker_notes?:'',$li]);
                $this->db->execute("UPDATE course_slides SET course_id=? WHERE id=?",[$courseId,$sl->id]);
                $videoIds[] = ['title'=>$lessonTitle,'video_url'=>$sl->video_url?:'','module_title'=>$mt];
            }
            $mi++;
        }
        $this->db->execute("UPDATE courses SET video_ids=? WHERE id=?", [json_encode($videoIds), $courseId]);
        $thumbUrl = null;
        try { $cr = CourseBoxCoverService::generate($title, mb_substr($input['description']??'',0,120)); if ($cr['success'] ?? false) { $thumbUrl=$cr['url']; $this->db->execute("UPDATE courses SET thumbnail_url=? WHERE id=?",[$thumbUrl,$courseId]); } } catch (\Throwable $e) {}
        Response::success(['course_id'=>(int)$courseId,'title'=>$title,'modules'=>count($modules),'lessons'=>count($slides),'thumbnail_url'=>$thumbUrl],'Kurs erstellt.');
    }

    public function startRender(array $params = []): void
    { $this->auth(); $wid=$this->wid(); $jobId=(int)($params['jobId']??0);
      $input=json_decode(file_get_contents('php://input'),true)?:[];
      $slides=$this->db->query("SELECT id FROM course_slides WHERE job_id=? AND webapp_id=? AND tts_script IS NOT NULL AND tts_script!=''",[$jobId,$wid]);
      if(empty($slides)){Response::error('Keine Scripts.',422);return;}
      $rid=$this->db->insert("INSERT INTO async_jobs (webapp_id,user_id,job_type,payload,status) VALUES (?,?,'pptx_render',?,'pending')",
        [$wid,$this->auth()->sub,json_encode(['parse_job_id'=>$jobId,'voice_id'=>$input['voice_id']??'alloy','tts_provider'=>$input['tts_provider']??'openai','slide_count'=>count($slides)])]);
      Response::success(['render_job_id'=>(int)$rid,'slides_to_render'=>count($slides)],'Rendering gestartet.'); }

    public function startVslRender(array $params = []): void
    { $user=$this->auth(); $wid=$this->wid(); $vslId=(int)($params['vslId']??0);
      $input=json_decode(file_get_contents('php://input'),true)?:[];
      $vsl=$this->db->queryOne("SELECT id,title,script FROM vsls WHERE id=? AND webapp_id=?",[$vslId,$wid]);
      if(!$vsl){Response::error('VSL nicht gefunden.',404);return;} if(empty($vsl->script)){Response::error('VSL hat kein Script.',422);return;}
      $d=(int)(str_word_count($vsl->script)/150);
      $jobId=$this->db->insert("INSERT INTO async_jobs (webapp_id,user_id,job_type,payload,status) VALUES (?,?,'vsl_render',?,'pending')",
        [$wid,$user->sub,json_encode(['vsl_id'=>$vslId,'topic'=>$vsl->title,'voice'=>$input['tts_provider']??'openai','voice_id'=>$input['voice_id']??'alloy','duration'=>min(25,$d)])]);
      Response::success(['job_id'=>(int)$jobId,'vsl_id'=>$vslId,'estimated_minutes'=>min(25,$d)],'VSL-Rendering gestartet.'); }

    public function renderProgress(array $params = []): void
    { $this->auth(); $wid=$this->wid(); $jobId=(int)($params['jobId']??0);
      $job=$this->db->queryOne("SELECT * FROM async_jobs WHERE id=? AND webapp_id=?",[$jobId,$wid]);
      if(!$job){Response::error('Job nicht gefunden.',404);return;}
      $payload=json_decode($job->payload,true)?:[];
      if($job->job_type==='vsl_render'){
        Response::success(['status'=>$job->status,'total'=>1,'done'=>$job->status==='completed'?1:0,'failed'=>$job->status==='failed'?1:0,'percent'=>$job->status==='completed'?100:($job->status==='processing'?50:0)]);return;}
      $pjid=(int)($payload['parse_job_id']??0);$total=(int)($payload['slide_count']??0);
      $done=(int)($this->db->queryOne("SELECT COUNT(*) as cnt FROM course_slides WHERE job_id=? AND webapp_id=? AND status IN ('video_done','uploaded')",[$pjid,$wid])->cnt??0);
      $failed=(int)($this->db->queryOne("SELECT COUNT(*) as cnt FROM course_slides WHERE job_id=? AND webapp_id=? AND status='failed'",[$pjid,$wid])->cnt??0);
      Response::success(['status'=>$job->status,'total'=>$total,'done'=>$done,'failed'=>$failed,'percent'=>$total>0?round(($done/$total)*100):0]); }

    private function parsePptx(string $fp, int $wid, int $jobId, string $on, bool $noImages = false): array
    {
        $od = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/slides/{$jobId}";
        if (!is_dir($od)) mkdir($od, 0755, true);
        $sp = dirname(__DIR__, 2) . '/scripts/parse-pptx.py';
        $cmd = sprintf('python3 %s %s %s', escapeshellarg($sp), escapeshellarg($fp), escapeshellarg($od));
        if ($noImages) $cmd .= ' --no-images';
        $descriptors = [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']];
        $proc = proc_open($cmd, $descriptors, $pipes);
        $stdout = ''; $stderr = '';
        if (is_resource($proc)) { $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]); $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]); proc_close($proc); }
        if ($stderr) error_log("[PPTX Parser] Job {$jobId}: {$stderr}");
        $parsed = json_decode($stdout, true);
        if (!$parsed || !is_array($parsed)) {
            error_log("[PPTX Parser] Job {$jobId}: JSON-Parse fehlgeschlagen. stdout=" . mb_substr($stdout, 0, 200));
            $this->db->insert("INSERT INTO course_slides (webapp_id,job_id,original_filename,slide_number,lesson_title,module_title,status) VALUES (?,?,?,1,?,'Einleitung','parsed')", [$wid, $jobId, $on, pathinfo($on, PATHINFO_FILENAME)]);
            return $this->db->query("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number", [$jobId, $wid]) ?: [];
        }
        foreach ($parsed as $i => $sl) {
            $img = (!empty($sl['image_file']) && file_exists($sl['image_file'])) ? "/uploads/{$wid}/slides/{$jobId}/" . basename($sl['image_file']) : null;
            $this->db->insert("INSERT INTO course_slides (webapp_id,job_id,original_filename,slide_number,slide_image_url,speaker_notes,text_content,lesson_title,module_title,status) VALUES (?,?,?,?,?,?,?,?,?,'parsed')",
                [$wid, $jobId, $on, $i + 1, $img, $sl['notes'] ?? null, $sl['text'] ?? null, $sl['title'] ?? ("Folie " . ($i + 1)), $sl['module'] ?? 'Modul ' . ((int)floor($i / 3) + 1)]);
        }
        return $this->db->query("SELECT * FROM course_slides WHERE job_id=? AND webapp_id=? ORDER BY slide_number", [$jobId, $wid]) ?: [];
    }

    private function getAllAiConfigs(int $wid): array
    {
        $defs = [
            'gemini'    => ['type'=>'gemini'],
            'openai'    => ['type'=>'openai',    'url'=>'https://api.openai.com/v1/chat/completions',     'model'=>'gpt-4o-mini'],
            'deepseek'  => ['type'=>'openai',    'url'=>'https://api.deepseek.com/v1/chat/completions',   'model'=>'deepseek-chat'],
            'mistral'   => ['type'=>'openai',    'url'=>'https://api.mistral.ai/v1/chat/completions',     'model'=>'mistral-small-latest'],
            'groq'      => ['type'=>'openai',    'url'=>'https://api.groq.com/openai/v1/chat/completions','model'=>'llama-3.3-70b-versatile'],
            'anthropic' => ['type'=>'anthropic'],
        ];
        $c=[];
        foreach($defs as $slug=>$def){
            try{ $k=IntegrationKeyHelper::getKey($slug,$wid); if(!empty($k)){$def['key']=$k;$def['slug']=$slug;$c[]=$def;}}
            catch(\RuntimeException $e){}
        }
        return $c;
    }
    private function callAi(array $ai, string $pr, int $mt=8000): ?array {
        return $ai['type']==='gemini' ? $this->callGemini($ai['key'],$pr,$mt)
            : ($ai['type']==='anthropic' ? $this->callAnthropicArr($ai['key'],$pr,$mt)
            : $this->callOpenAi($ai['key'],$ai['url'],$ai['model'],$ai['slug'],$pr,$mt));
    }
    private function callAiSingle(array $ai, string $pr, int $mt=4000): ?array
    { if($ai['type']==='gemini') $r=$this->callGeminiRaw($ai['key'],$pr,$mt);
      elseif($ai['type']==='anthropic') $r=$this->callAnthropicRaw($ai['key'],$pr,$mt);
      else $r=$this->callOpenAiRaw($ai['key'],$ai['url'],$ai['model'],$ai['slug'],$pr,$mt);
      if(!$r)return null;
      $r=trim($r); if(str_starts_with($r,'```')){$r=preg_replace('/^```(?:json)?\s*|\s*```$/i','',$r);}
      $d=json_decode($r,true); if(!is_array($d)){self::ae("{$ai['slug']}: kein JSON: ".mb_substr($r,0,120));return null;}
      // Tolerant: bevorzuge 'script', sonst alternative Feldnamen
      if(!empty($d['script']) && is_string($d['script'])) return $d;
      foreach(['voiceover','text','content','response','antwort','sprechtext','voiceover_script'] as $k){
        if(!empty($d[$k]) && is_string($d[$k])) return ['script'=>$d[$k]];
      }
      // Letzter Fallback: erstes langes String-Feld
      foreach($d as $v){ if(is_string($v) && strlen($v)>=80) return ['script'=>$v]; }
      self::ae("{$ai['slug']}: JSON ohne Script-Feld. Keys: ".implode(',',array_keys($d)));
      return null; }
    private function callOpenAi(string $k,string $url,string $model,string $tag,string $pr,int $mt=8000):?array{$c=$this->callOpenAiRaw($k,$url,$model,$tag,$pr,$mt);return $c?$this->parseAiJson($c):null;}
    private function callOpenAiRaw(string $k,string $url,string $model,string $tag,string $pr,int $mt=8000):?string
    { $ch=curl_init($url);
      curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$k],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>90,
        CURLOPT_POSTFIELDS=>json_encode(['model'=>$model,'messages'=>[['role'=>'user','content'=>$pr]],'temperature'=>0.7,'max_tokens'=>$mt,'response_format'=>['type'=>'json_object']])]);
      $r=curl_exec($ch); $err=curl_error($ch); $code=curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
      if($err){self::ae("{$tag} curl: {$err}"); error_log("[AI] {$tag} curl: {$err}"); return null;}
      $d=json_decode($r,true);
      if($code>=400){$msg=$d['error']['message']??mb_substr($r,0,150); self::ae("{$tag} HTTP {$code}: {$msg}"); error_log("[AI] {$tag} HTTP {$code}: ".mb_substr($r,0,300)); return null;}
      $c=$d['choices'][0]['message']['content']??null; if(!$c){self::ae("{$tag}: keine content"); error_log("[AI] {$tag} empty content: ".mb_substr($r,0,200));} return $c; }
    private function callGemini(string $k,string $pr,int $mt=8000):?array{$c=$this->callGeminiRaw($k,$pr,$mt);return $c?$this->parseAiJson($c):null;}
    private function callGeminiRaw(string $k,string $pr,int $mt=8000):?string
    { $ch=curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key='.urlencode($k));
      curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>90,
        CURLOPT_POSTFIELDS=>json_encode(['contents'=>[['parts'=>[['text'=>$pr]]]],'generationConfig'=>['temperature'=>0.7,'maxOutputTokens'=>$mt,'responseMimeType'=>'application/json']])]);
      $r=curl_exec($ch); $err=curl_error($ch); $code=curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
      if($err){self::ae("gemini curl: {$err}"); error_log("[AI] gemini curl: {$err}"); return null;}
      $d=json_decode($r,true);
      if($code>=400){$msg=$d['error']['message']??mb_substr($r,0,150); self::ae("gemini HTTP {$code}: {$msg}"); error_log("[AI] gemini HTTP {$code}: ".mb_substr($r,0,300)); return null;}
      $c=$d['candidates'][0]['content']['parts'][0]['text']??null; if(!$c){self::ae("gemini: keine content (".($d['promptFeedback']['blockReason']??'?').")"); error_log("[AI] gemini empty: ".mb_substr($r,0,200));} return $c; }
    private function callAnthropicArr(string $k,string $pr,int $mt=8000):?array{$c=$this->callAnthropicRaw($k,$pr,$mt);return $c?$this->parseAiJson($c):null;}
    private function callAnthropicRaw(string $k,string $pr,int $mt=4000):?string
    { $ch=curl_init('https://api.anthropic.com/v1/messages');
      curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json','x-api-key: '.$k,'anthropic-version: 2023-06-01'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>90,
        CURLOPT_POSTFIELDS=>json_encode(['model'=>'claude-haiku-4-5-20251001','max_tokens'=>min($mt,4096),'messages'=>[['role'=>'user','content'=>$pr]]])]);
      $r=curl_exec($ch); $err=curl_error($ch); $code=curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
      if($err){self::ae("anthropic curl: {$err}"); error_log("[AI] anthropic curl: {$err}"); return null;}
      $d=json_decode($r,true);
      if($code>=400){$msg=$d['error']['message']??mb_substr($r,0,150); self::ae("anthropic HTTP {$code}: {$msg}"); error_log("[AI] anthropic HTTP {$code}: ".mb_substr($r,0,300)); return null;}
      $c=$d['content'][0]['text']??null; if(!$c){self::ae("anthropic: keine content"); error_log("[AI] anthropic empty: ".mb_substr($r,0,200));} return $c; }
    private function parseAiJson(string $c):?array{$c=trim($c); if(str_starts_with($c,'```')){$c=preg_replace('/^```(?:json)?\s*|\s*```$/i','',$c);} $p=json_decode($c,true);if(isset($p['scripts']))return $p['scripts'];if(isset($p['slides']))return $p['slides'];if(is_array($p)&&isset($p[0]))return $p;return null;}
    private function auth():object{$u=$GLOBALS['auth_user']??null;if(!$u){Response::error('Nicht autorisiert',401);exit;}return $u;}
    private function wid():int{$w=$GLOBALS['webapp_id']??0;if(!$w){Response::error('Keine WebApp.',404);exit;}return(int)$w;}
}
