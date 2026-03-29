<?php
/**
 * glulando.de — Business Builder Controller v1.0
 * Full-Stack KI Business Builder: Erstellt alles von Kurs bis Funnel.
 * Orchestriert bestehende Services. Credits aus Admin-Pool.
 *
 * Flow: plan → confirm → execute (step-by-step)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;

class BusinessBuilderController
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->ai  = new AiService();
    }

    /**
     * POST /admin/business-builder/plan
     * KI erstellt Blueprint basierend auf Nische/Ziel
     */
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

        if (!$niche) { Response::error('Nische/Thema erforderlich.', 422); return; }

        $system = "Du bist ein Business-Stratege. Erstelle einen Blueprint fuer ein Online-Business.\n"
            . "Antworte NUR als JSON. Kein Markdown, kein Kommentar.\n"
            . "JSON-Struktur:\n"
            . '{"business_name":"...","course":{"title":"...","modules":5,"description":"..."},'
            . '"webinar":{"title":"...","cta":"...","offer_title":"...","offer_price":297},'
            . '"vsl":{"title":"...","hook":"..."},'
            . '"pages":{"optin_headline":"...","sales_headline":"...","thankyou_headline":"..."},'
            . '"funnel_type":"webinar|course|coaching|vsl",'
            . '"emails":[{"subject":"...","purpose":"welcome"},{"subject":"...","purpose":"nurture"},{"subject":"...","purpose":"offer"}],'
            . '"push":[{"title":"...","body":"...","delay_hours":0}],'
            . '"estimated_credits":50}';

        $msg = "Nische: {$niche}\nZiel: {$goal}\nPreis: {$price} EUR\n" . ($desc ? "Beschreibung: {$desc}" : '');

        try {
            $result = $this->ai->chat($system, [['role'=>'user','content'=>$msg]], $this->ai->resolveModel($wid, 'content'), $wid, 0.7, 2000);
            $json = $result['content'] ?? '';
            $json = preg_replace('/^```json?\s*|```$/m', '', trim($json));
            $blueprint = json_decode($json, true);
            if (!$blueprint) { Response::error('KI-Antwort konnte nicht geparst werden.', 500); return; }

            // Credits schaetzen
            $est = $this->estimateCredits($blueprint);
            $blueprint['estimated_credits'] = $est;

            // Balance pruefen
            $balance = (int)($this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid])->balance ?? 0);

            // Blueprint in DB speichern
            $jobId = $this->db->insert(
                "INSERT INTO content_generation_jobs (webapp_id, user_id, type, status, config, created_at) VALUES (?, ?, 'business_builder', 'planned', ?, NOW())",
                [$wid, $user->sub, json_encode($blueprint)]
            );

            // 1 Credit fuer Plan
            $this->deduct($wid, $user->sub, 1, 'business_builder_plan', 'Business Builder Plan');

            Response::success([
                'job_id'    => $jobId,
                'blueprint' => $blueprint,
                'credits'   => ['estimated' => $est, 'balance' => $balance - 1],
            ], 'Blueprint erstellt!');
        } catch (\Throwable $e) {
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /admin/business-builder/execute
     * Fuehrt Blueprint Schritt fuer Schritt aus
     */
    public function execute(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Auth.', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $jobId = (int)($input['job_id'] ?? 0);
        if (!$jobId) { Response::error('Job-ID erforderlich.', 422); return; }

        $job = $this->db->queryOne(
            "SELECT * FROM content_generation_jobs WHERE id = ? AND webapp_id = ? AND type = 'business_builder'",
            [$jobId, $wid]
        );
        if (!$job) { Response::error('Job nicht gefunden.', 404); return; }

        $bp = json_decode($job->config, true) ?: [];
        $results = json_decode($job->chapter_results ?? '{}', true) ?: [];

        set_time_limit(300);
        ignore_user_abort(true);

        $this->db->execute("UPDATE content_generation_jobs SET status = 'processing' WHERE id = ?", [$jobId]);

        // ── Step 1: Kurs erstellen ──
        if (empty($results['course_id']) && !empty($bp['course'])) {
            $cid = $this->createCourse($wid, $user->sub, $bp['course']);
            $results['course_id'] = $cid;
            $this->deduct($wid, $user->sub, 5, 'bb_course', 'BB: Kurs');
            $this->saveProgress($jobId, $results, 'Kurs erstellt');
        }

        // ── Step 2: Webinar erstellen ──
        if (empty($results['webinar_id']) && !empty($bp['webinar'])) {
            $wbid = $this->createWebinar($wid, $bp['webinar'], $bp['course']['title'] ?? '');
            $results['webinar_id'] = $wbid;
            $this->deduct($wid, $user->sub, 3, 'bb_webinar', 'BB: Webinar');
            $this->saveProgress($jobId, $results, 'Webinar erstellt');
        }

        // ── Step 3: Landing Pages erstellen ──
        if (empty($results['page_ids']) && !empty($bp['pages'])) {
            $pids = $this->createPages($wid, $user->sub, $bp);
            $results['page_ids'] = $pids;
            $this->deduct($wid, $user->sub, 6, 'bb_pages', 'BB: Landing Pages');
            $this->saveProgress($jobId, $results, 'Landing Pages erstellt');
        }

        // ── Step 4: Funnel bauen + Steps verbinden ──
        if (empty($results['funnel_id'])) {
            $fid = $this->createFunnel($wid, $user->sub, $bp, $results);
            $results['funnel_id'] = $fid;
            $this->deduct($wid, $user->sub, 3, 'bb_funnel', 'BB: Funnel');
            $this->saveProgress($jobId, $results, 'Funnel erstellt');
        }

        // ── Step 5: Push-Nachrichten ──
        if (empty($results['push_created']) && !empty($bp['push'])) {
            $this->createPushMessages($wid, $results['funnel_id'] ?? 0, $bp['push']);
            $results['push_created'] = true;
            $this->deduct($wid, $user->sub, 1, 'bb_push', 'BB: Push');
            $this->saveProgress($jobId, $results, 'Push erstellt');
        }

        // ── Step 6: E-Mail-Sequenz ──
        if (empty($results['emails_created']) && !empty($bp['emails']) && !empty($results['funnel_id'])) {
            $this->createEmails($wid, $results['funnel_id'], $bp);
            $results['emails_created'] = true;
            $this->deduct($wid, $user->sub, 2, 'bb_emails', 'BB: E-Mails');
            $this->saveProgress($jobId, $results, 'E-Mails erstellt');
        }

        // ── Fertig ──
        $this->db->execute("UPDATE content_generation_jobs SET status = 'completed' WHERE id = ?", [$jobId]);

        $balance = (int)($this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid])->balance ?? 0);

        Response::success([
            'job_id'  => $jobId,
            'results' => $results,
            'status'  => 'completed',
            'credits_remaining' => $balance,
        ], 'Business komplett erstellt!');
    }

    /**
     * GET /admin/business-builder/progress/{id}
     */
    public function progress(array $params): void
    {
        $jobId = (int)($params['id'] ?? 0);
        $wid   = $GLOBALS['webapp_id'] ?? null;
        $job   = $this->db->queryOne("SELECT status, chapter_results, progress_detail FROM content_generation_jobs WHERE id = ? AND webapp_id = ?", [$jobId, $wid]);
        if (!$job) { Response::error('Nicht gefunden.', 404); return; }
        Response::success(['status' => $job->status, 'results' => json_decode($job->chapter_results ?? '{}', true), 'detail' => $job->progress_detail]);
    }

    // ═══ BUILDERS ═══

    private function createCourse(int $wid, int $uid, array $c): int
    {
        $modules = max(3, min(10, (int)($c['modules'] ?? 5)));
        return $this->db->insert(
            "INSERT INTO courses (webapp_id, title, description, status, created_by, created_at) VALUES (?, ?, ?, 'draft', ?, NOW())",
            [$wid, $c['title'] ?? 'Mein Kurs', $c['description'] ?? '', $uid]
        );
    }

    private function createWebinar(int $wid, array $w, string $courseName): int
    {
        return $this->db->insert(
            "INSERT INTO webinars (webapp_id, title, description, cta_text, cta_button_text, offer_title, offer_price, type, status, created_at) VALUES (?, ?, ?, ?, 'Jetzt sichern', ?, ?, 'evergreen', 'upcoming', NOW())",
            [$wid, $w['title'] ?? 'Webinar', $w['description'] ?? "Lerne alles ueber {$courseName}", $w['cta'] ?? 'Sichere dir jetzt deinen Platz', $w['offer_title'] ?? $courseName, (float)($w['offer_price'] ?? 297)]
        );
    }

    private function createPages(int $wid, int $uid, array $bp): array
    {
        $p = $bp['pages'] ?? [];
        $ids = [];
        $types = [
            ['key'=>'optin',   'title'=>'Opt-in Page',   'headline'=>$p['optin_headline'] ?? 'Kostenloser Zugang'],
            ['key'=>'sales',   'title'=>'Sales Page',    'headline'=>$p['sales_headline'] ?? 'Dein Weg zum Erfolg'],
            ['key'=>'thankyou','title'=>'Thank You Page', 'headline'=>$p['thankyou_headline'] ?? 'Vielen Dank!'],
        ];
        foreach ($types as $t) {
            $ids[$t['key']] = $this->db->insert(
                "INSERT INTO landing_pages (webapp_id, title, headline, status, created_by, created_at) VALUES (?, ?, ?, 'draft', ?, NOW())",
                [$wid, $t['title'], $t['headline'], $uid]
            );
        }
        return $ids;
    }

    private function createFunnel(int $wid, int $uid, array $bp, array $results): int
    {
        $title = ($bp['business_name'] ?? 'Mein Business') . ' Funnel';
        $fid = $this->db->insert(
            "INSERT INTO funnels (webapp_id, title, template_type, status, settings, created_by, created_at) VALUES (?, ?, ?, 'draft', ?, ?, NOW())",
            [$wid, $title, $bp['funnel_type'] ?? 'webinar', json_encode(['business_builder' => true, 'blueprint' => $bp]), $uid]
        );

        // Steps anlegen + Pages verlinken
        $steps = [
            ['title'=>'Opt-in', 'type'=>'optin', 'page_key'=>'optin', 'order'=>1],
            ['title'=>'Webinar/VSL', 'type'=>'content', 'page_key'=>null, 'order'=>2],
            ['title'=>'Sales Page', 'type'=>'sales', 'page_key'=>'sales', 'order'=>3],
            ['title'=>'Thank You', 'type'=>'thankyou', 'page_key'=>'thankyou', 'order'=>4],
        ];
        $pageIds = $results['page_ids'] ?? [];
        $prevId = null;
        foreach ($steps as $s) {
            $lpId = ($s['page_key'] && isset($pageIds[$s['page_key']])) ? $pageIds[$s['page_key']] : null;
            $sid = $this->db->insert(
                "INSERT INTO funnel_steps (funnel_id, title, step_type, step_order, linked_page_id, status) VALUES (?, ?, ?, ?, ?, 'active')",
                [$fid, $s['title'], $s['type'], $s['order'], $lpId]
            );
            if ($prevId) {
                $this->db->insert(
                    "INSERT INTO funnel_connections (funnel_id, from_step_id, to_step_id, condition_type) VALUES (?, ?, ?, 'default')",
                    [$fid, $prevId, $sid]
                );
            }
            $prevId = $sid;
        }
        return $fid;
    }

    private function createPushMessages(int $wid, int $funnelId, array $pushList): void
    {
        $steps = $this->db->query("SELECT id, step_order FROM funnel_steps WHERE funnel_id = ? ORDER BY step_order", [$funnelId]);
        foreach ($pushList as $i => $p) {
            $stepId = isset($steps[$i]) ? $steps[$i]->id : ($steps[0]->id ?? 0);
            if (!$stepId) continue;
            $this->db->execute(
                "UPDATE funnel_steps SET push_title = ?, push_body = ?, push_delay_hours = ? WHERE id = ?",
                [$p['title'] ?? '', $p['body'] ?? '', (int)($p['delay_hours'] ?? 0), $stepId]
            );
        }
    }

    private function createEmails(int $wid, int $funnelId, array $bp): void
    {
        foreach (($bp['emails'] ?? []) as $i => $em) {
            $this->db->insert(
                "INSERT INTO funnel_email_sequences (funnel_id, subject, body_template, delay_hours, sort_order, status, created_at) VALUES (?, ?, ?, ?, ?, 'active', NOW())",
                [$funnelId, $em['subject'] ?? 'E-Mail '.$i, $em['purpose'] ?? '', ($i+1)*24, $i]
            );
        }
    }

    // ═══ HELPERS ═══

    private function estimateCredits(array $bp): int
    {
        $c = 1; // Plan
        if (!empty($bp['course']))  $c += 5;
        if (!empty($bp['webinar'])) $c += 3;
        if (!empty($bp['pages']))   $c += 6;
        $c += 3; // Funnel
        if (!empty($bp['push']))    $c += 1;
        if (!empty($bp['emails']))  $c += 2;
        return $c;
    }

    private function deduct(int $wid, int $uid, int $amount, string $key, string $desc): void
    {
        $this->db->execute("UPDATE webapp_credits SET balance = GREATEST(0, balance - ?), total_used = total_used + ? WHERE webapp_id = ?", [$amount, $amount, $wid]);
        $bal = (int)($this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid])->balance ?? 0);
        $this->db->insert("INSERT INTO credit_transactions (webapp_id, user_id, amount, type, feature_key, description, balance_after, created_at) VALUES (?, ?, ?, 'debit', ?, ?, ?, NOW())", [$wid, $uid, -$amount, $key, $desc, $bal]);
    }

    private function saveProgress(int $jobId, array $results, string $detail): void
    {
        $this->db->execute("UPDATE content_generation_jobs SET chapter_results = ?, progress_detail = ? WHERE id = ?",
            [json_encode($results), $detail, $jobId]);
    }
}
