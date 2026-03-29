<?php
/**
 * glulando.de — Business Builder Controller v4.0
 * v4.0: + Quizzes, Zertifikat, Salespage+Dankeseite, Verkaufsvideo (VSL)
 * Kompletter KI-Business-Ersteller: 13 Steps, alles automatisch.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\CourseGeneratorPipeline;
use Glulando\Services\CourseCompletionService;
use Glulando\Services\FunnelTemplateService;
use Glulando\Services\FunnelContentPipeline;
use Glulando\Services\BusinessBuilderExtensions;
use Glulando\Services\SkillPromptHelper;
use Glulando\Services\TelephonyDiscoveryService;

class BusinessBuilderController
{
    private Database $db;
    private AiService $ai;

    public function __construct() { $this->db = Database::getInstance(); $this->ai = new AiService(); }

    /** POST /admin/business-builder/plan */
    public function plan(): void
    {
        $user = $GLOBALS['auth_user'] ?? null; $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Auth.', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $niche = trim($input['niche'] ?? '');
        if (!$niche) { Response::error('Nische/Thema erforderlich.', 422); return; }

        $goal = trim($input['goal'] ?? 'Kunden gewinnen');
        $price = trim($input['price'] ?? '297');
        $desc = trim($input['description'] ?? '');
        $voice = trim($input['voice_provider'] ?? 'google');
        $chapters = max(3, min(15, (int)($input['chapters'] ?? 5)));
        $webinarMin = max(10, min(120, (int)($input['webinar_minutes'] ?? 60)));
        $wantQuiz = (bool)($input['quizzes'] ?? true);
        $wantCert = (bool)($input['certificate'] ?? true);
        $wantSalespage = (bool)($input['salespage'] ?? true);
        $wantVsl = (bool)($input['sales_video'] ?? true);
        $wantCall = (bool)($input['ki_call'] ?? true);
        $wantImg = (bool)($input['product_image'] ?? true);
        $hasPhone = TelephonyDiscoveryService::isConfigured($wid);

        $ragCtx = '';
        try { $rag = new RagService(); $c = $rag->retrieve($wid, "{$niche} {$goal} {$desc}"); if ($c) $ragCtx = $rag->buildContextBlock($c); } catch (\Throwable $e) {}
        $skillCtx = SkillPromptHelper::forWizard($wid, 'business') ?? '';

        $system = "Du bist ein Business-Stratege. Erstelle einen Blueprint.\nAntworte NUR als JSON.\n"
            . ($ragCtx ? "WISSEN DES ADMINS:\n{$ragCtx}\n\n" : '') . ($skillCtx ? "{$skillCtx}\n\n" : '')
            . 'JSON: {"business_name":"...","funnel_type":"webinar|course|coaching|vsl|highticket",'
            . '"course":{"topic":"...","title":"...","chapters":'.$chapters.',"description":"...","level":"beginner|intermediate"},'
            . '"webinar":{"title":"...","description":"...","duration_minutes":'.$webinarMin.',"cta":"...","offer_title":"...","offer_price":'.$price.'},'
            . '"pages":{"optin_headline":"...","sales_headline":"...","thankyou_headline":"..."},'
            . '"emails":[{"subject":"...","body":"..."},{"subject":"...","body":"..."},{"subject":"...","body":"..."}],'
            . '"push":[{"title":"...","body":"...","delay_hours":0},{"title":"...","body":"...","delay_hours":24}],"estimated_credits":0}';

        $msg = "Nische: {$niche}\nZiel: {$goal}\nPreis: {$price} EUR\nLektionen: {$chapters}\nWebinar: {$webinarMin}min\nVoice: {$voice}\n" . ($desc ? "Details: {$desc}\n" : '');

        try {
            $r = $this->ai->chat($system, [['role'=>'user','content'=>$msg]], $this->ai->resolveModel($wid, 'content'), $wid, 0.7, 2500);
            $json = preg_replace('/^```json?\s*|```$/m', '', trim($r['content'] ?? ''));
            $bp = json_decode($json, true);
            if (!$bp && preg_match('/\{[\s\S]*\}/m', $json, $m)) $bp = json_decode($m[0], true);
            if (!$bp) { Response::error('Blueprint-Parsing fehlgeschlagen.', 500); return; }

            $bp += ['voice_provider'=>$voice,'chapters'=>$chapters,'niche'=>$niche,'goal'=>$goal,'price'=>$price,
                'webinar_minutes'=>$webinarMin,'ki_call'=>$wantCall&&$hasPhone,'product_image'=>$wantImg,
                'quizzes'=>$wantQuiz,'certificate'=>$wantCert,'salespage'=>$wantSalespage,'sales_video'=>$wantVsl];
            $bp['estimated_credits'] = $this->estimateCredits($bp);

            $balance = $this->getBalance($wid);
            $jobId = $this->db->insert("INSERT INTO content_generation_jobs (webapp_id, user_id, type, status, config, created_at) VALUES (?, ?, 'business_builder', 'planned', ?, NOW())", [$wid, $user->sub, json_encode($bp, JSON_UNESCAPED_UNICODE)]);
            $this->deduct($wid, $user->sub, 1, 'bb_plan', 'BB: Plan');
            Response::success(['job_id'=>$jobId,'blueprint'=>$bp,'credits'=>['estimated'=>$bp['estimated_credits'],'balance'=>$balance-1]], 'Blueprint!');
        } catch (\Throwable $e) { Response::error($e->getMessage(), 500); }
    }

    /** POST /admin/business-builder/execute — 13 Steps */
    public function execute(): void
    {
        $user = $GLOBALS['auth_user'] ?? null; $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Auth.', 401); return; }
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $jobId = (int)($input['job_id'] ?? 0);
        if (!$jobId) { Response::error('Job-ID.', 422); return; }
        $job = $this->db->queryOne("SELECT * FROM content_generation_jobs WHERE id = ? AND webapp_id = ? AND type = 'business_builder'", [$jobId, $wid]);
        if (!$job) { Response::error('Job nicht gefunden.', 404); return; }

        $bp = json_decode($job->config, true) ?: [];
        $r = json_decode($job->chapter_results ?? '{}', true) ?: [];
        $ext = new BusinessBuilderExtensions();
        $ccs = new CourseCompletionService();
        set_time_limit(900); ignore_user_abort(true);
        $this->db->execute("UPDATE content_generation_jobs SET status = 'processing' WHERE id = ?", [$jobId]);

        // ═══ 1: Videokurs ═══
        if (empty($r['course_id']) && !empty($bp['course'])) {
            $this->prog($jobId, $r, 'Videokurs: KI-Skripte + TTS + Video + Upload...');
            try {
                $p = new CourseGeneratorPipeline($wid, $user->sub, $bp['voice_provider'] ?? 'google', $bp['voice_config'] ?? []);
                $cr = $p->execute(['topic'=>$bp['course']['topic']??$bp['niche'],'chapters'=>$bp['chapters']??5,'level'=>$bp['course']['level']??'beginner','niche'=>$bp['niche']??'']);
                if ($cr['success']) { $r['course_id']=$cr['course_id']; $r['videos_created']=$cr['chapters_created']; $r['voice_provider']=$cr['voice_provider']; }
            } catch (\Throwable $e) { $r['course_error']=$e->getMessage(); }
            $this->prog($jobId, $r, 'Videokurs erstellt');
        }

        // ═══ 2: Quizzes (KI-generiert, pro Lektion + Abschlussprüfung) ═══
        if (empty($r['quizzes_created']) && ($bp['quizzes'] ?? true) && !empty($r['course_id'])) {
            $this->prog($jobId, $r, 'KI-Quizzes werden generiert...');
            try {
                $qr = $ccs->generateQuizzes($r['course_id'], $wid, $user->sub, $bp['niche'] ?? '');
                $r['quizzes_created'] = $qr['quizzes_created'];
                $r['questions_total'] = $qr['questions_total'];
                $this->deduct($wid, $user->sub, max(1, $qr['quizzes_created']), 'bb_quizzes', 'BB: Quizzes');
            } catch (\Throwable $e) { $r['quiz_error']=$e->getMessage(); }
            $this->prog($jobId, $r, 'Quizzes erstellt');
        }

        // ═══ 3: Zertifikat ═══
        if (empty($r['certificate_id']) && ($bp['certificate'] ?? true) && !empty($r['course_id'])) {
            $this->prog($jobId, $r, 'Zertifikat wird konfiguriert...');
            $r['certificate_id'] = $ccs->createCertificate($r['course_id'], $wid, $bp['niche'] ?? '');
            $this->prog($jobId, $r, 'Zertifikat erstellt');
        }

        // ═══ 4: 3D-Produktbild ═══
        if (empty($r['product_image']) && ($bp['product_image'] ?? false) && !empty($r['course_id'])) {
            $this->prog($jobId, $r, '3D-Produktbild...');
            $img = $ext->generate3dProductImage($wid, $bp['niche']??'', $bp['course']['title']??$bp['niche'], $bp['price']??'297');
            if ($img) { $ext->saveCourseProductImage($r['course_id'], $img); $r['product_image']=$img; $this->deduct($wid,$user->sub,2,'bb_3d','BB: 3D-Bild'); }
            $this->prog($jobId, $r, '3D-Bild erstellt');
        }

        // ═══ 5: Digistore24 ═══
        if (empty($r['digistore_linked']) && !empty($r['course_id'])) {
            $ext->linkDigistore($r['course_id'], $wid, $bp['price']??'297');
            $r['digistore_linked']=true; $this->prog($jobId, $r, 'Bezahlanbieter verknuepft');
        }

        // ═══ 6: Kurs-Salespage + Dankeseite ═══
        if (empty($r['salespage_id']) && ($bp['salespage'] ?? true) && !empty($r['course_id'])) {
            $this->prog($jobId, $r, 'Salespage + Dankeseite werden erstellt...');
            $spId = $ccs->createCourseSalespage($r['course_id'], $wid, $user->sub, $bp);
            if ($spId) { $r['salespage_id']=$spId; $this->deduct($wid,$user->sub,2,'bb_salespage','BB: Salespage'); }
            $this->prog($jobId, $r, 'Salespage erstellt');
        }

        // ═══ 7: Verkaufsvideo (VSL) ═══
        if (empty($r['vsl_url']) && ($bp['sales_video'] ?? true) && !empty($r['course_id'])) {
            $this->prog($jobId, $r, 'Verkaufsvideo: KI-Skript + TTS + Render...');
            $vsl = $ccs->createSalesVideo($r['course_id'], $wid, $bp);
            if ($vsl) { $r['vsl_url']=$vsl; $this->deduct($wid,$user->sub,5,'bb_vsl','BB: Verkaufsvideo'); }
            $this->prog($jobId, $r, 'Verkaufsvideo erstellt');
        }

        // ═══ 8: Webinar + Video ═══
        if (empty($r['webinar_id']) && !empty($bp['webinar'])) {
            $this->prog($jobId, $r, 'Webinar + Video...');
            $w = $bp['webinar'];
            $r['webinar_id'] = $this->db->insert("INSERT INTO webinars (webapp_id, title, description, cta_text, cta_button_text, offer_title, offer_price, duration_minutes, type, status, created_at) VALUES (?, ?, ?, ?, 'Jetzt sichern', ?, ?, ?, 'evergreen', 'upcoming', NOW())", [$wid, $w['title']??'Webinar', $w['description']??'', $w['cta']??'', $w['offer_title']??'', (float)($w['offer_price']??297), (int)($bp['webinar_minutes']??60)]);
            $this->deduct($wid,$user->sub,2,'bb_webinar','BB: Webinar');
            $vid = $ext->createWebinarVideo($r['webinar_id'], $wid, $bp);
            if ($vid['success']) { $r['webinar_video']=true; $r['webinar_duration']=$vid['duration']??0; $this->deduct($wid,$user->sub,8,'bb_wv','BB: Webinar-Video'); }
            $this->prog($jobId, $r, 'Webinar erstellt');
        }

        // ═══ 9: Funnel ═══
        if (empty($r['funnel_id'])) {
            $this->prog($jobId, $r, 'Funnel: Template + A/B Split...');
            $ft = $bp['funnel_type']??'webinar'; $title = ($bp['business_name']??$bp['niche']??'Business').' Funnel';
            $fid = $this->db->insert("INSERT INTO funnels (webapp_id, title, template_type, status, settings, created_by, created_at) VALUES (?, ?, ?, 'draft', ?, ?, NOW())", [$wid, $title, $ft, json_encode(['business_builder'=>true]), $user->sub]);
            $sc = (new FunnelTemplateService())->applyTemplate($fid, $ft, $wid, $user->sub, $bp['niche']??'', $bp['price']??'297');
            $r['funnel_id']=$fid; $r['funnel_steps']=$sc; $r['funnel_type']=$ft;
            $this->deduct($wid,$user->sub,3,'bb_funnel','BB: Funnel');
            $this->prog($jobId, $r, 'Funnel erstellt');
        }

        // ═══ 10: KI-Call ═══
        if (empty($r['call_step_id']) && ($bp['ki_call']??false) && !empty($r['funnel_id'])) {
            $this->prog($jobId, $r, 'KI-Call Automation...');
            $cs = $ext->addCallAutomation($r['funnel_id'], $wid, $user->sub, $bp);
            if ($cs) { $r['call_step_id']=$cs; $r['ki_call_active']=true; $this->deduct($wid,$user->sub,2,'bb_call','BB: KI-Call'); }
            $this->prog($jobId, $r, 'KI-Call eingerichtet');
        }

        // ═══ 11: Content-Pipeline ═══
        if (empty($r['pages_enriched']) && !empty($r['funnel_id'])) {
            $this->prog($jobId, $r, 'KI-Texte + Bilder...');
            try {
                $er = (new FunnelContentPipeline())->enrich($r['funnel_id'], $wid, ['niche'=>$bp['niche']??'','goal'=>$bp['goal']??'','price_range'=>$bp['price']??'297','audience'=>$bp['audience']??'','funnel_title'=>$bp['business_name']??'']);
                $r['pages_enriched']=$er['pages_enriched']; $r['images_generated']=$er['images_generated'];
                $this->deduct($wid,$user->sub,$er['pages_enriched']+$er['images_generated'],'bb_content','BB: Content');
            } catch (\Throwable $e) { $r['content_error']=$e->getMessage(); }
            $this->prog($jobId, $r, 'Seiten befuellt');
        }

        // ═══ 12: Push ═══
        if (empty($r['push_created']) && !empty($bp['push']) && !empty($r['funnel_id'])) {
            $steps = $this->db->query("SELECT id FROM funnel_steps WHERE funnel_id = ? AND step_type NOT IN ('split_test','condition','email_sequence') ORDER BY step_order", [$r['funnel_id']]);
            foreach (($bp['push']??[]) as $i => $p) { if (isset($steps[$i])) $this->db->execute("UPDATE funnel_steps SET push_title=?,push_body=?,push_delay_hours=? WHERE id=?",[$p['title']??'',$p['body']??'',(int)($p['delay_hours']??0),$steps[$i]->id]); }
            $r['push_created']=true; $this->deduct($wid,$user->sub,1,'bb_push','BB: Push');
        }

        // ═══ 13: E-Mails ═══
        if (empty($r['emails_created']) && !empty($bp['emails']) && !empty($r['funnel_id'])) {
            foreach (($bp['emails']??[]) as $i => $em) { $this->db->insert("INSERT INTO funnel_email_sequences (funnel_id, subject, body_template, delay_hours, sort_order, status, created_at) VALUES (?, ?, ?, ?, ?, 'active', NOW())", [$r['funnel_id'],$em['subject']??'',($em['body']??''),($i+1)*24,$i]); }
            $r['emails_created']=count($bp['emails']); $this->deduct($wid,$user->sub,2,'bb_emails','BB: E-Mails');
        }

        $this->db->execute("UPDATE content_generation_jobs SET status='completed', chapter_results=?, progress_detail='Fertig' WHERE id=?", [json_encode($r,JSON_UNESCAPED_UNICODE),$jobId]);
        Response::success(['job_id'=>$jobId,'results'=>$r,'status'=>'completed','credits_remaining'=>$this->getBalance($wid)], 'Business komplett!');
    }

    /** GET /admin/business-builder/progress/{id} */
    public function progress(array $params): void
    {
        $j = $this->db->queryOne("SELECT status,chapter_results,progress_detail FROM content_generation_jobs WHERE id=? AND webapp_id=?",[(int)($params['id']??0),$GLOBALS['webapp_id']??0]);
        if (!$j) { Response::error('Nicht gefunden.',404); return; }
        Response::success(['status'=>$j->status,'results'=>json_decode($j->chapter_results??'{}',true),'detail'=>$j->progress_detail]);
    }

    private function estimateCredits(array $bp): int
    {
        $c = 1;
        if (!empty($bp['course'])) { $ch=$bp['chapters']??5; $per=match($bp['voice_provider']??'google'){'elevenlabs'=>12,'cartesia'=>8,'openai'=>9,default=>7}; $c+=1+($ch*$per); }
        if ($bp['quizzes']??true) $c += max(1, ($bp['chapters']??5)+1); // pro Lektion + Abschluss
        if ($bp['certificate']??true) $c += 0; // kostenlos
        if ($bp['product_image']??false) $c += 2;
        if ($bp['salespage']??true) $c += 2;
        if ($bp['sales_video']??true) $c += 5;
        $c += 10; // Webinar + Video
        $c += 3; // Funnel
        if ($bp['ki_call']??false) $c += 2;
        $c += 8; // Content
        $c += 3; // Push + E-Mails
        return $c;
    }

    private function getBalance(int $wid): int { return (int)($this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id=?",[$wid])->balance??0); }
    private function deduct(int $wid, int $uid, int $a, string $k, string $d): void { $this->db->execute("UPDATE webapp_credits SET balance=GREATEST(0,balance-?),total_used=total_used+? WHERE webapp_id=?",[$a,$a,$wid]); $b=$this->getBalance($wid); $this->db->insert("INSERT INTO credit_transactions (webapp_id,user_id,amount,type,feature_key,description,balance_after,created_at) VALUES (?,?,?,'debit',?,?,?,NOW())",[$wid,$uid,-$a,$k,$d,$b]); }
    private function prog(int $j, array $r, string $d): void { $this->db->execute("UPDATE content_generation_jobs SET chapter_results=?,progress_detail=? WHERE id=?",[json_encode($r,JSON_UNESCAPED_UNICODE),$d,$j]); }
}
