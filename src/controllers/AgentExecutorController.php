<?php
/**
 * glulando.de — Agent Executor Controller v2.0
 * v2.0: Funnel-Actions: analyze_funnel, update_funnel_step, update_landing_page
 * KI-gesteuerte Aktionen auf der Plattform.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\PushService;
use Glulando\Services\CreditService;

class AgentExecutorController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /admin/agent/execute
     * Body: { action, params }
     */
    public function execute(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        $tid  = $GLOBALS['tenant_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $role = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        if (!in_array($role->role ?? '', ['admin', 'superadmin'])) {
            Response::error('Nur Admins.', 403); return;
        }

        $input  = json_decode(file_get_contents('php://input'), true) ?: [];
        $action = $input['action'] ?? '';
        $p      = $input['params'] ?? [];

        $result = match ($action) {
            'send_push'          => $this->sendPush($wid, $tid, $p),
            'send_push_course'   => $this->sendPushCourse($wid, $p),
            'create_post'        => $this->createPost($wid, $user->sub, $p),
            'update_course'      => $this->updateCourse($wid, $p),
            'create_quiz_post'   => $this->createQuizPost($wid, $user->sub, $p),
            'pin_post'           => $this->pinPost($wid, $p),
            'analyze_funnel'     => $this->analyzeFunnel($wid, $p),
            'update_funnel_step' => $this->updateFunnelStep($wid, $p),
            'update_landing_page'=> $this->updateLandingPage($wid, $p),
            default              => ['ok' => false, 'error' => 'Unbekannte Aktion: ' . $action],
        };

        if ($result['ok'] ?? false) {
            Response::success($result, $result['message'] ?? 'Aktion ausgefuehrt.');
        } else {
            Response::error($result['error'] ?? 'Fehler.', 400);
        }
    }

    // ═══════════════════════════════════════════
    // FUNNEL ACTIONS (v2.0)
    // ═══════════════════════════════════════════

    /** Funnel analysieren — KI-gestuetzt */
    private function analyzeFunnel(int $wid, array $p): array
    {
        $funnelId = (int)($p['funnel_id'] ?? 0);
        if (!$funnelId) return ['ok' => false, 'error' => 'Funnel-ID benoetigt.'];

        $funnel = $this->db->queryOne("SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$funnelId, $wid]);
        if (!$funnel) return ['ok' => false, 'error' => 'Funnel nicht gefunden.'];

        $steps = $this->db->query("SELECT * FROM funnel_steps WHERE funnel_id = ? ORDER BY step_order", [$funnelId]);
        $emails = $this->db->query("SELECT * FROM funnel_email_sequences WHERE funnel_id = ?", [$funnelId]);

        // Landing Pages der Steps laden
        $pages = [];
        foreach ($steps as $s) {
            if ($s->linked_page_id) {
                $page = $this->db->queryOne(
                    "SELECT id, title, headline, subheadline, cta_text, status, view_count, conversion_count FROM landing_pages WHERE id = ?",
                    [$s->linked_page_id]
                );
                if ($page) $pages[$s->id] = $page;
            }
        }

        $stepData = [];
        foreach ($steps as $s) {
            $sd = [
                'id' => $s->id, 'title' => $s->title, 'type' => $s->step_type,
                'status' => $s->status ?? 'active',
                'push_title' => $s->push_title, 'push_body' => $s->push_body,
            ];
            if (isset($pages[$s->id])) {
                $pg = $pages[$s->id];
                $sd['landing_page'] = [
                    'id' => $pg->id, 'title' => $pg->title,
                    'headline' => $pg->headline, 'subheadline' => $pg->subheadline,
                    'cta' => $pg->cta_text, 'views' => $pg->view_count,
                    'conversions' => $pg->conversion_count,
                ];
            }
            $stepData[] = $sd;
        }

        return [
            'ok' => true,
            'message' => 'Funnel-Daten geladen.',
            'funnel' => [
                'id' => $funnel->id, 'title' => $funnel->title,
                'status' => $funnel->status, 'views' => $funnel->total_views ?? 0,
                'conversions' => $funnel->total_conversions ?? 0,
            ],
            'steps' => $stepData,
            'emails' => count($emails),
        ];
    }

    /** Funnel-Step updaten (Titel, Push-Texte, Config) */
    private function updateFunnelStep(int $wid, array $p): array
    {
        $stepId = (int)($p['step_id'] ?? 0);
        if (!$stepId) return ['ok' => false, 'error' => 'Step-ID benoetigt.'];

        $step = $this->db->queryOne(
            "SELECT fs.* FROM funnel_steps fs JOIN funnels f ON f.id = fs.funnel_id WHERE fs.id = ? AND f.webapp_id = ?",
            [$stepId, $wid]
        );
        if (!$step) return ['ok' => false, 'error' => 'Step nicht gefunden.'];

        $fields = []; $vals = [];
        if (!empty($p['title']))      { $fields[] = "title = ?";      $vals[] = $p['title']; }
        if (!empty($p['push_title'])) { $fields[] = "push_title = ?"; $vals[] = $p['push_title']; }
        if (!empty($p['push_body']))  { $fields[] = "push_body = ?";  $vals[] = $p['push_body']; }
        if (isset($p['push_delay_hours'])) { $fields[] = "push_delay_hours = ?"; $vals[] = (int)$p['push_delay_hours']; }
        if (isset($p['email_tag']))   { $fields[] = "email_tag = ?";  $vals[] = $p['email_tag']; }
        if (isset($p['call_script'])){ $fields[] = "call_script = ?"; $vals[] = $p['call_script']; }
        if (empty($fields)) return ['ok' => false, 'error' => 'Keine Aenderungen angegeben.'];

        $vals[] = $stepId;
        $this->db->execute("UPDATE funnel_steps SET " . implode(', ', $fields) . " WHERE id = ?", $vals);

        return ['ok' => true, 'message' => 'Funnel-Step "' . $step->title . '" aktualisiert.', 'step_id' => $stepId, 'changes' => count($fields)];
    }

    /** Landing Page updaten (Headline, CTA, Texte) */
    private function updateLandingPage(int $wid, array $p): array
    {
        $pageId = (int)($p['page_id'] ?? 0);
        $stepId = (int)($p['step_id'] ?? 0);

        // Page-ID aus Step ableiten wenn nicht direkt gegeben
        if (!$pageId && $stepId) {
            $step = $this->db->queryOne(
                "SELECT fs.linked_page_id FROM funnel_steps fs JOIN funnels f ON f.id = fs.funnel_id WHERE fs.id = ? AND f.webapp_id = ?",
                [$stepId, $wid]
            );
            $pageId = (int)($step->linked_page_id ?? 0);
        }
        if (!$pageId) return ['ok' => false, 'error' => 'Keine Landing-Page-ID.'];

        $page = $this->db->queryOne("SELECT * FROM landing_pages WHERE id = ? AND webapp_id = ?", [$pageId, $wid]);
        if (!$page) return ['ok' => false, 'error' => 'Landing Page nicht gefunden.'];

        $fields = []; $vals = [];
        if (!empty($p['headline']))       { $fields[] = "headline = ?";       $vals[] = $p['headline']; }
        if (!empty($p['subheadline']))    { $fields[] = "subheadline = ?";    $vals[] = $p['subheadline']; }
        if (!empty($p['cta_text']))       { $fields[] = "cta_text = ?";       $vals[] = $p['cta_text']; }
        if (!empty($p['cta_url']))        { $fields[] = "cta_url = ?";        $vals[] = $p['cta_url']; }
        if (!empty($p['body_html']))      { $fields[] = "body_html = ?";      $vals[] = $p['body_html']; }
        if (!empty($p['meta_title']))     { $fields[] = "meta_title = ?";     $vals[] = $p['meta_title']; }
        if (!empty($p['meta_description'])){ $fields[] = "meta_description = ?"; $vals[] = $p['meta_description']; }
        if (!empty($p['optin_headline'])) { $fields[] = "optin_headline = ?"; $vals[] = $p['optin_headline']; }
        if (!empty($p['optin_button_text'])){ $fields[] = "optin_button_text = ?"; $vals[] = $p['optin_button_text']; }
        if (empty($fields)) return ['ok' => false, 'error' => 'Keine Aenderungen angegeben.'];

        $vals[] = $pageId;
        $this->db->execute("UPDATE landing_pages SET " . implode(', ', $fields) . " WHERE id = ?", $vals);

        return [
            'ok' => true,
            'message' => 'Landing Page "' . $page->title . '" aktualisiert (' . count($fields) . ' Felder).',
            'page_id' => $pageId,
            'changes' => count($fields),
            'old_headline' => $page->headline,
        ];
    }

    // ═══════════════════════════════════════════
    // EXISTING ACTIONS
    // ═══════════════════════════════════════════

    /** Push an alle Members */
    private function sendPush(int $wid, ?int $tid, array $p): array
    {
        $title = trim($p['title'] ?? '');
        $body  = trim($p['body'] ?? '');
        $url   = $p['url'] ?? '/dashboard';
        if (!$title || !$body) return ['ok' => false, 'error' => 'Titel und Text benoetigt.'];

        try {
            $push = new PushService();
            $result = $push->sendToWebApp($wid, [
                'title' => $title, 'body' => $body, 'url' => $url,
                'icon' => '/assets/img/icon-192.png',
            ]);
            return ['ok' => true, 'message' => 'Push an alle Members gesendet.', 'sent' => $result['sent'] ?? 0];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Push-Fehler: ' . $e->getMessage()];
        }
    }

    /** Push an Kurs-Teilnehmer */
    private function sendPushCourse(int $wid, array $p): array
    {
        $courseId = (int)($p['course_id'] ?? 0);
        $title   = trim($p['title'] ?? '');
        $body    = trim($p['body'] ?? '');
        if (!$courseId || !$title || !$body) return ['ok' => false, 'error' => 'Kurs-ID, Titel und Text benoetigt.'];

        $course = $this->db->queryOne("SELECT title FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $wid]);
        if (!$course) return ['ok' => false, 'error' => 'Kurs nicht gefunden.'];

        $members = $this->db->query(
            "SELECT DISTINCT ce.user_id FROM course_enrollments ce WHERE ce.course_id = ? AND ce.webapp_id = ?
             UNION SELECT DISTINCT cp.user_id FROM course_progress cp WHERE cp.course_id = ?",
            [$courseId, $wid, $courseId]
        );

        $push = new PushService();
        $sent = 0;
        foreach ($members as $m) {
            try {
                $push->sendToUser((int)$m->user_id, $wid, [
                    'title' => $title, 'body' => $body,
                    'url' => '/courses/' . $courseId, 'icon' => '/assets/img/icon-192.png',
                ]);
                $sent++;
            } catch (\Throwable $e) {}
        }
        return ['ok' => true, 'message' => "Push an {$sent} Kurs-Teilnehmer gesendet.", 'sent' => $sent, 'course' => $course->title];
    }

    /** Community-Post erstellen */
    private function createPost(int $wid, int $userId, array $p): array
    {
        $content = trim($p['content'] ?? '');
        $spaceId = !empty($p['space_id']) ? (int)$p['space_id'] : null;
        $pin     = (bool)($p['pin'] ?? false);
        if (!$content) return ['ok' => false, 'error' => 'Post-Inhalt benoetigt.'];

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, space_id, content, is_pinned, likes_count, comments_count, created_at)
             VALUES (?, ?, ?, ?, ?, 0, 0, NOW())",
            [$wid, $userId, $spaceId, $content, $pin ? 1 : 0]
        );
        return ['ok' => true, 'message' => 'Community-Beitrag veroeffentlicht.', 'post_id' => $postId, 'preview' => mb_substr($content, 0, 80)];
    }

    /** Kurs-Beschreibung / Titel updaten */
    private function updateCourse(int $wid, array $p): array
    {
        $courseId = (int)($p['course_id'] ?? 0);
        if (!$courseId) return ['ok' => false, 'error' => 'Kurs-ID benoetigt.'];

        $course = $this->db->queryOne("SELECT id, title, description FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $wid]);
        if (!$course) return ['ok' => false, 'error' => 'Kurs nicht gefunden.'];

        $fields = []; $vals = [];
        if (!empty($p['title']))       { $fields[] = "title = ?"; $vals[] = $p['title']; }
        if (!empty($p['description'])) { $fields[] = "description = ?"; $vals[] = $p['description']; }
        if (empty($fields)) return ['ok' => false, 'error' => 'Keine Aenderungen.'];

        $vals[] = $courseId;
        $this->db->execute("UPDATE courses SET " . implode(', ', $fields) . " WHERE id = ?", $vals);
        return ['ok' => true, 'message' => 'Kurs "' . $course->title . '" aktualisiert.', 'course_id' => $courseId];
    }

    /** Feedback-Post mit Umfrage-Stil */
    private function createQuizPost(int $wid, int $userId, array $p): array
    {
        $question = trim($p['question'] ?? '');
        $courseId = (int)($p['course_id'] ?? 0);
        if (!$question) return ['ok' => false, 'error' => 'Frage benoetigt.'];

        $content = $question;
        if ($courseId) {
            $course = $this->db->queryOne("SELECT title FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $wid]);
            if ($course) $content = "Feedback zu \"" . $course->title . "\":\n\n" . $question;
        }

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, is_pinned, likes_count, comments_count, created_at)
             VALUES (?, ?, ?, 1, 0, 0, NOW())",
            [$wid, $userId, $content]
        );
        return ['ok' => true, 'message' => 'Feedback-Post erstellt und angepinnt.', 'post_id' => $postId];
    }

    /** Post pinnen */
    private function pinPost(int $wid, array $p): array
    {
        $postId = (int)($p['post_id'] ?? 0);
        if (!$postId) return ['ok' => false, 'error' => 'Post-ID benoetigt.'];
        $post = $this->db->queryOne("SELECT id FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $wid]);
        if (!$post) return ['ok' => false, 'error' => 'Post nicht gefunden.'];
        $this->db->execute("UPDATE posts SET is_pinned = 1 WHERE id = ?", [$postId]);
        return ['ok' => true, 'message' => 'Post angepinnt.'];
    }
}
