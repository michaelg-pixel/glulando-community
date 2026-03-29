<?php
/**
 * glulando.de — Business Builder Controller v3.0
 * v3.0: + WebinarVideoPipeline, 3D-Produktbild, Digistore24, KI-Call Automation
 * Full-Stack KI Business Builder mit ALLEN Pipelines.
 * Credits aus Admin-Pool (webapp_credits).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\CourseGeneratorPipeline;
use Glulando\Services\FunnelTemplateService;
use Glulando\Services\FunnelContentPipeline;
use Glulando\Services\BusinessBuilderExtensions;
use Glulando\Services\SkillPromptHelper;
use Glulando\Services\TelephonyDiscoveryService;

class BusinessBuilderController
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /** POST /admin/business-builder/plan */
    public function plan(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Auth.', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $niche = trim($input['niche'] ?? '');
        $goal  = trim($input['goal'] ?? 'Kunden gewinnen');
        $price = trim($input['price'] ?? '297');
        $desc  = trim($input['description'] ?? '');
        $voice = trim($input['voice_provider'] ?? 'google');
        $chapters = max(3, min(15, (int)($input['chapters'] ?? 5)));
        $webinarMin = max(10, min(120, (int)($input['webinar_minutes'] ?? 60)));
        $wantCall = (bool)($input['ki_call'] ?? true);
        $wantProductImage = (bool)($input['product_image'] ?? true);

        if (!$niche) { Response::error('Nische/Thema erforderlich.', 422); return; }

        $ragCtx = '';
        try { $rag = new RagService(); $chunks = $rag->retrieve($wid, "{$niche} {$goal} {$desc}"); if (!empty($chunks)) $ragCtx = $rag->buildContextBlock($chunks); } catch (\Throwable $e) {}
        $skillCtx = SkillPromptHelper::forWizard($wid, 'business') ?? '';
        $hasPhone = TelephonyDiscoveryService::isConfigured($wid);

        $system = "Du bist ein Business-Stratege. Erstelle einen Blueprint.\n"
            . "Antworte NUR als JSON. Kein Markdown.\n"
            . ($ragCtx ? "WISSEN DES ADMINS:\n{$ragCtx}\n\n" : '')
            . ($skillCtx ? "{$skillCtx}\n\n" : '')
            . 'JSON: {"business_name":"...","funnel_type":"webinar|course|coaching|vsl|optin|challenge|tripwire|highticket",'
            . '"course":{"topic":"...","title":"...","chapters":'.$chapters.',"description":"...","level":"beginner|intermediate"},'
            . '"webinar":{"title":"...","description":"...","duration_minutes":'.$webinarMin.',"cta":"...","offer_title":"...","offer_price":'.$price.'},'
            . '"pages":{"optin_headline":"...","sales_headline":"...","thankyou_headline":"..."},'
            . '"emails":[{"subject":"...","body":"..."},{"subject":"...","body":"..."},{"subject":"...","body":"..."}],'
            . '"push":[{"title":"...","body":"...","delay_hours":0},{"title":"...","body":"...","delay_hours":24}],'
            . '"estimated_credits":0}';

        $msg = "Nische: {$niche}\nZiel: {$goal}\nPreis: {$price} EUR\nVideolektionen: {$chapters}\nWebinar: {$webinarMin} Minuten\n"
            . ($desc ? "Beschreibung: {$desc}\n" : '')
            . "Voice: {$voice}" . ($wantCall && $hasPhone ? "\nKI-Call bei Nicht-Kauf: ja" : '') . ($wantProductImage ? "\n3D-Produktbild: ja" : '');

        try {
            $result = $this->ai->chat($system, [['role'=>'user','content'=>$msg]], $this->ai->resolveModel($wid, 'content'), $wid, 0.7, 2500);
            $json = preg_replace('/^```json?\s*|```$/m', '', trim($result['content'] ?? ''));
            $bp = json_decode($json, true);
            if (!$bp && preg_match('/\{[\s\S]*\}/m', $json, $m)) $bp = json_decode($m[0], true);
            if (!$bp) { Response::error('Blueprint-Parsing fehlgeschlagen.', 500); return; }

            $bp['voice_provider'] = $voice;
            $bp['chapters'] = $chapters;
            $bp['niche'] = $niche;
            $bp['goal'] = $goal;
            $bp['price'] = $price;
            $bp['webinar_minutes'] = $webinarMin;
            $bp['ki_call'] = $wantCall && $hasPhone;
            $bp['product_image'] = $wantProductImage;
            $bp['estimated_credits'] = $this->estimateCredits($bp);

            $balance = $this->getBalance($wid);
            $jobId = $this->db->insert(
                "INSERT INTO content_generation_jobs (webapp_id, user_id, type, status, config, created_at) VALUES (?, ?, 'business_builder', 'planned', ?, NOW())",
                [$wid, $user->sub, json_encode($bp, JSON_UNESCAPED_UNICODE)]
            );
            $this->deduct($wid, $user->sub, 1, 'bb_plan', 'BB: Plan');

            Response::success(['job_id' => $jobId, 'blueprint' => $bp, 'credits' => ['estimated' => $bp['estimated_credits'], 'balance' => $balance - 1]], 'Blueprint erstellt!');
        } catch (\Throwable $e) { Response::error('Fehler: ' . $e->getMessage(), 500); }
    }

    /** POST /admin/business-builder/execute */
    public function execute(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Auth.', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $jobId = (int)($input['job_id'] ?? 0);
        if (!$jobId) { Response::error('Job-ID erforderlich.', 422); return; }

        $job = $this->db->queryOne("SELECT * FROM content_generation_jobs WHERE id = ? AND webapp_id = ? AND type = 'business_builder'", [$jobId, $wid]);
        if (!$job) { Response::error('Job nicht gefunden.', 404); return; }

        $bp = json_decode($job->config, true) ?: [];
        $results = json_decode($job->chapter_results ?? '{}', true) ?: [];
        $ext = new BusinessBuilderExtensions();

        set_time_limit(900);
        ignore_user_abort(true);
        $this->db->execute("UPDATE content_generation_jobs SET status = 'processing' WHERE id = ?", [$jobId]);

        // ══ Step 1: Videokurs (CourseGeneratorPipeline) ══
        if (empty($results['course_id']) && !empty($bp['course'])) {
            $this->saveProgress($jobId, $results, 'Videokurs: KI-Skripte + TTS + Render + Upload...');
            try {
                $pipeline = new CourseGeneratorPipeline($wid, $user->sub, $bp['voice_provider'] ?? 'google', $bp['voice_config'] ?? []);
                $cr = $pipeline->execute(['topic' => $bp['course']['topic'] ?? $bp['niche'], 'chapters' => $bp['course']['chapters'] ?? $bp['chapters'] ?? 5, 'level' => $bp['course']['level'] ?? 'beginner', 'niche' => $bp['niche'] ?? '']);
                if ($cr['success']) { $results['course_id'] = $cr['course_id']; $results['course_job_id'] = $cr['job_id']; $results['videos_created'] = $cr['chapters_created']; $results['voice_provider'] = $cr['voice_provider']; }
            } catch (\Throwable $e) { $results['course_error'] = $e->getMessage(); }
            $this->saveProgress($jobId, $results, 'Videokurs erstellt');
        }

        // ══ Step 2: 3D-Produktbild ══
        if (empty($results['product_image']) && ($bp['product_image'] ?? false) && !empty($results['course_id'])) {
            $this->saveProgress($jobId, $results, '3D-Produktbild wird generiert...');
            $imgUrl = $ext->generate3dProductImage($wid, $bp['niche'] ?? '', $bp['course']['title'] ?? $bp['niche'], $bp['price'] ?? '297');
            if ($imgUrl) {
                $ext->saveCourseProductImage($results['course_id'], $imgUrl);
                $results['product_image'] = $imgUrl;
                $this->deduct($wid, $user->sub, 2, 'bb_3d_image', 'BB: 3D-Produktbild');
            }
            $this->saveProgress($jobId, $results, '3D-Produktbild erstellt');
        }

        // ══ Step 3: Digistore24-Verknuepfung ══
        if (empty($results['digistore_linked']) && !empty($results['course_id'])) {
            $ext->linkDigistore($results['course_id'], $wid, $bp['price'] ?? '297');
            $results['digistore_linked'] = true;
            $this->saveProgress($jobId, $results, 'Bezahlanbieter verknuepft');
        }

        // ══ Step 4: Webinar erstellen + Video-Pipeline ══
        if (empty($results['webinar_id']) && !empty($bp['webinar'])) {
            $this->saveProgress($jobId, $results, 'Webinar wird erstellt...');
            $w = $bp['webinar'];
            $results['webinar_id'] = $this->db->insert(
                "INSERT INTO webinars (webapp_id, title, description, cta_text, cta_button_text, offer_title, offer_price, duration_minutes, type, status, created_at) VALUES (?, ?, ?, ?, 'Jetzt sichern', ?, ?, ?, 'evergreen', 'upcoming', NOW())",
                [$wid, $w['title'] ?? 'Webinar', $w['description'] ?? '', $w['cta'] ?? '', $w['offer_title'] ?? '', (float)($w['offer_price'] ?? 297), (int)($bp['webinar_minutes'] ?? 60)]
            );
            $this->deduct($wid, $user->sub, 2, 'bb_webinar', 'BB: Webinar');
            $this->saveProgress($jobId, $results, 'Webinar-Eintrag erstellt');

            // Webinar-Video erstellen (KI-Skript + TTS + Video + Untertitel)
            $this->saveProgress($jobId, $results, 'Webinar-Video: KI-Skript + TTS + Render + Untertitel...');
            $vidResult = $ext->createWebinarVideo($results['webinar_id'], $wid, $bp);
            if ($vidResult['success']) {
                $results['webinar_video'] = true;
                $results['webinar_duration'] = $vidResult['duration'] ?? 0;
                $this->deduct($wid, $user->sub, 8, 'bb_webinar_video', 'BB: Webinar-Video');
            } else {
                $results['webinar_video_error'] = $vidResult['error'] ?? 'Unbekannt';
            }
            $this->saveProgress($jobId, $results, 'Webinar-Video erstellt');
        }

        // ══ Step 5: Funnel (FunnelTemplateService) ══
        if (empty($results['funnel_id'])) {
            $this->saveProgress($jobId, $results, 'Funnel: Template + A/B Split + Seiten...');
            $funnelType = $bp['funnel_type'] ?? 'webinar';
            $title = ($bp['business_name'] ?? $bp['niche'] ?? 'Business') . ' Funnel';
            $fid = $this->db->insert("INSERT INTO funnels (webapp_id, title, template_type, status, settings, created_by, created_at) VALUES (?, ?, ?, 'draft', ?, ?, NOW())", [$wid, $title, $funnelType, json_encode(['business_builder' => true]), $user->sub]);
            $tplService = new FunnelTemplateService();
            $stepCount = $tplService->applyTemplate($fid, $funnelType, $wid, $user->sub, $bp['niche'] ?? '', $bp['price'] ?? '297');
            $results['funnel_id'] = $fid;
            $results['funnel_steps'] = $stepCount;
            $results['funnel_type'] = $funnelType;
            $this->deduct($wid, $user->sub, 3, 'bb_funnel', 'BB: Funnel');
            $this->saveProgress($jobId, $results, 'Funnel erstellt');
        }

        // ══ Step 6: KI-Call Automation (wenn Telefonie aktiv) ══
        if (empty($results['call_step_id']) && ($bp['ki_call'] ?? false) && !empty($results['funnel_id'])) {
            $this->saveProgress($jobId, $results, 'KI-Call Automation wird eingerichtet...');
            $callStepId = $ext->addCallAutomation($results['funnel_id'], $wid, $user->sub, $bp);
            if ($callStepId) {
                $results['call_step_id'] = $callStepId;
                $results['ki_call_active'] = true;
                $this->deduct($wid, $user->sub, 2, 'bb_ki_call', 'BB: KI-Call Automation');
            }
            $this->saveProgress($jobId, $results, 'KI-Call eingerichtet');
        }

        // ══ Step 7: FunnelContentPipeline (KI-Texte + Bilder) ══
        if (empty($results['pages_enriched']) && !empty($results['funnel_id'])) {
            $this->saveProgress($jobId, $results, 'KI-Texte + Bilder fuer alle Seiten...');
            try {
                $cp = new FunnelContentPipeline();
                $er = $cp->enrich($results['funnel_id'], $wid, ['niche' => $bp['niche'] ?? '', 'goal' => $bp['goal'] ?? '', 'price_range' => $bp['price'] ?? '297', 'audience' => $bp['audience'] ?? '', 'funnel_title' => $bp['business_name'] ?? '']);
                $results['pages_enriched'] = $er['pages_enriched'];
                $results['images_generated'] = $er['images_generated'];
                $this->deduct($wid, $user->sub, ($er['pages_enriched'] + $er['images_generated']), 'bb_content', 'BB: Content');
            } catch (\Throwable $e) { $results['content_error'] = $e->getMessage(); }
            $this->saveProgress($jobId, $results, 'Seiten befuellt');
        }

        // ══ Step 8: Push ══
        if (empty($results['push_created']) && !empty($bp['push']) && !empty($results['funnel_id'])) {
            $steps = $this->db->query("SELECT id FROM funnel_steps WHERE funnel_id = ? AND step_type NOT IN ('split_test','condition','email_sequence') ORDER BY step_order", [$results['funnel_id']]);
            foreach (($bp['push'] ?? []) as $i => $p) { if (isset($steps[$i])) $this->db->execute("UPDATE funnel_steps SET push_title = ?, push_body = ?, push_delay_hours = ? WHERE id = ?", [$p['title'] ?? '', $p['body'] ?? '', (int)($p['delay_hours'] ?? 0), $steps[$i]->id]); }
            $results['push_created'] = true;
            $this->deduct($wid, $user->sub, 1, 'bb_push', 'BB: Push');
            $this->saveProgress($jobId, $results, 'Push erstellt');
        }

        // ══ Step 9: E-Mails ══
        if (empty($results['emails_created']) && !empty($bp['emails']) && !empty($results['funnel_id'])) {
            foreach (($bp['emails'] ?? []) as $i => $em) { $this->db->insert("INSERT INTO funnel_email_sequences (funnel_id, subject, body_template, delay_hours, sort_order, status, created_at) VALUES (?, ?, ?, ?, ?, 'active', NOW())", [$results['funnel_id'], $em['subject'] ?? '', $em['body'] ?? '', ($i+1)*24, $i]); }
            $results['emails_created'] = count($bp['emails']);
            $this->deduct($wid, $user->sub, 2, 'bb_emails', 'BB: E-Mails');
            $this->saveProgress($jobId, $results, 'E-Mails erstellt');
        }

        // ══ Fertig ══
        $this->db->execute("UPDATE content_generation_jobs SET status = 'completed', progress_detail = 'Fertig' WHERE id = ?", [$jobId]);
        Response::success(['job_id' => $jobId, 'results' => $results, 'status' => 'completed', 'credits_remaining' => $this->getBalance($wid)], 'Business komplett erstellt!');
    }

    /** GET /admin/business-builder/progress/{id} */
    public function progress(array $params): void
    {
        $jobId = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'] ?? null;
        $job = $this->db->queryOne("SELECT status, chapter_results, progress_detail FROM content_generation_jobs WHERE id = ? AND webapp_id = ?", [$jobId, $wid]);
        if (!$job) { Response::error('Nicht gefunden.', 404); return; }
        Response::success(['status' => $job->status, 'results' => json_decode($job->chapter_results ?? '{}', true), 'detail' => $job->progress_detail]);
    }

    private function estimateCredits(array $bp): int
    {
        $c = 1;
        if (!empty($bp['course'])) { $ch = $bp['chapters'] ?? 5; $per = match($bp['voice_provider'] ?? 'google') { 'elevenlabs'=>12, 'cartesia'=>8, 'openai'=>9, default=>7 }; $c += 1 + ($ch * $per); }
        if ($bp['product_image'] ?? false) $c += 2;
        $c += 2; // Webinar-Eintrag
        $c += 8; // Webinar-Video
        $c += 3; // Funnel
        if ($bp['ki_call'] ?? false) $c += 2;
        $c += 8; // Content-Pipeline
        $c += 1; // Push
        $c += 2; // E-Mails
        return $c;
    }

    private function getBalance(int $wid): int { return (int)($this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid])->balance ?? 0); }

    private function deduct(int $wid, int $uid, int $amount, string $key, string $desc): void
    {
        $this->db->execute("UPDATE webapp_credits SET balance = GREATEST(0, balance - ?), total_used = total_used + ? WHERE webapp_id = ?", [$amount, $amount, $wid]);
        $bal = $this->getBalance($wid);
        $this->db->insert("INSERT INTO credit_transactions (webapp_id, user_id, amount, type, feature_key, description, balance_after, created_at) VALUES (?, ?, ?, 'debit', ?, ?, ?, NOW())", [$wid, $uid, -$amount, $key, $desc, $bal]);
    }

    private function saveProgress(int $jobId, array $results, string $detail): void
    {
        $this->db->execute("UPDATE content_generation_jobs SET chapter_results = ?, progress_detail = ? WHERE id = ?", [json_encode($results, JSON_UNESCAPED_UNICODE), $detail, $jobId]);
    }
}
