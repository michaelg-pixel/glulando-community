<?php
/**
 * BubbleContentActionsController v1.0
 * Echte Content-Aenderungen aus der Bubble heraus.
 *
 * Die KI-Bubble kann via ##VA_ACTION## diese Aktionen ausfuehren:
 *   - Kurs: Modul/Lektion hinzufuegen, Titel aendern, Reihenfolge
 *   - Webinar: Skript-Abschnitt ueberarbeiten, CTA-Timing aendern
 *   - Funnel: Step-Headline/CTA optimieren, Email hinzufuegen
 *   - Landing Page: Headline/Text aendern, Sektion einfuegen
 *   - VSL: Headline/CTA aendern
 *
 * Jede Aktion wird geloggt in content_action_log.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiServiceHelper;
use Glulando\Services\CreditService;

class BubbleContentActionsController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /admin/bubble/content-actions/execute
     * Body: { action, data }
     */
    public function execute(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $action = $input['action'] ?? '';
        $data = $input['data'] ?? [];

        if (empty($action)) { Response::error('Aktion erforderlich.', 422); return; }

        $result = match ($action) {
            // Kurse
            'course_add_module' => $this->courseAddModule($wid, $data),
            'course_add_lesson' => $this->courseAddLesson($wid, $data),
            'course_edit_title' => $this->courseEditTitle($wid, $data),
            'course_reorder' => $this->courseReorder($wid, $data),
            // Webinare
            'webinar_edit_script' => $this->webinarEditScript($wid, $data),
            'webinar_edit_cta' => $this->webinarEditCta($wid, $data),
            'webinar_edit_title' => $this->webinarEditTitle($wid, $data),
            // Funnels
            'funnel_edit_headline' => $this->funnelEditHeadline($wid, $data),
            'funnel_add_email' => $this->funnelAddEmail($wid, $data),
            'funnel_edit_cta' => $this->funnelEditCta($wid, $data),
            // Landing Pages
            'page_edit_headline' => $this->pageEditHeadline($wid, $data),
            'page_edit_text' => $this->pageEditText($wid, $data),
            'page_add_section' => $this->pageAddSection($wid, $data),
            // VSL
            'vsl_edit_headline' => $this->vslEditHeadline($wid, $data),
            'vsl_edit_cta' => $this->vslEditCta($wid, $data),
            // KI-Optimierung
            'ai_optimize_text' => $this->aiOptimizeText($wid, $data),
            default => ['success' => false, 'error' => "Unbekannte Aktion: {$action}"],
        };

        if ($result['success'] ?? false) {
            $this->logAction($wid, (int)$user->sub, $action, $data, $result);
        }

        Response::success($result);
    }

    // ═══════════════════════════════════════════════════════════
    //  KURS-AKTIONEN
    // ═══════════════════════════════════════════════════════════

    private function courseAddModule(int $wid, array $data): array
    {
        $courseId = (int)($data['course_id'] ?? 0);
        $title = trim($data['title'] ?? '');
        if (!$courseId || !$title) return ['success' => false, 'error' => 'course_id und title erforderlich'];

        $course = $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $wid]);
        if (!$course) return ['success' => false, 'error' => 'Kurs nicht gefunden'];

        $maxOrder = $this->db->queryOne("SELECT MAX(sort_order) as mx FROM course_modules WHERE course_id = ?", [$courseId]);
        $order = ((int)($maxOrder->mx ?? 0)) + 1;

        $moduleId = $this->db->insert(
            "INSERT INTO course_modules (course_id, title, description, sort_order, created_at) VALUES (?, ?, ?, ?, NOW())",
            [$courseId, $title, $data['description'] ?? '', $order]
        );

        return ['success' => true, 'module_id' => $moduleId, 'title' => $title, 'message' => "Modul \"{$title}\" hinzugefuegt"];
    }

    private function courseAddLesson(int $wid, array $data): array
    {
        $courseId = (int)($data['course_id'] ?? 0);
        $title = trim($data['title'] ?? '');
        if (!$courseId || !$title) return ['success' => false, 'error' => 'course_id und title erforderlich'];

        $course = $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $wid]);
        if (!$course) return ['success' => false, 'error' => 'Kurs nicht gefunden'];

        $moduleId = !empty($data['module_id']) ? (int)$data['module_id'] : null;
        $maxOrder = $this->db->queryOne("SELECT MAX(sort_order) as mx FROM course_videos WHERE course_id = ?", [$courseId]);
        $order = ((int)($maxOrder->mx ?? 0)) + 1;

        $lessonId = $this->db->insert(
            "INSERT INTO course_videos (course_id, module_id, title, description, sort_order, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
            [$courseId, $moduleId, $title, $data['description'] ?? '', $order]
        );

        return ['success' => true, 'lesson_id' => $lessonId, 'title' => $title, 'message' => "Lektion \"{$title}\" hinzugefuegt"];
    }

    private function courseEditTitle(int $wid, array $data): array
    {
        $courseId = (int)($data['course_id'] ?? 0);
        $newTitle = trim($data['title'] ?? '');
        if (!$courseId || !$newTitle) return ['success' => false, 'error' => 'course_id und title erforderlich'];

        $affected = $this->db->execute(
            "UPDATE courses SET title = ? WHERE id = ? AND webapp_id = ?",
            [$newTitle, $courseId, $wid]
        );
        return $affected > 0
            ? ['success' => true, 'message' => "Kurstitel zu \"{$newTitle}\" geaendert"]
            : ['success' => false, 'error' => 'Kurs nicht gefunden'];
    }

    private function courseReorder(int $wid, array $data): array
    {
        $courseId = (int)($data['course_id'] ?? 0);
        $order = $data['order'] ?? []; // [{id: 1, sort_order: 0}, ...]
        if (!$courseId || empty($order)) return ['success' => false, 'error' => 'course_id und order erforderlich'];

        foreach ($order as $item) {
            $this->db->execute(
                "UPDATE course_videos SET sort_order = ? WHERE id = ? AND course_id = ?",
                [(int)$item['sort_order'], (int)$item['id'], $courseId]
            );
        }
        return ['success' => true, 'message' => count($order) . " Lektionen neu sortiert"];
    }

    // ═══════════════════════════════════════════════════════════
    //  WEBINAR-AKTIONEN
    // ═══════════════════════════════════════════════════════════

    private function webinarEditScript(int $wid, array $data): array
    {
        $webinarId = (int)($data['webinar_id'] ?? 0);
        $sectionIndex = (int)($data['section_index'] ?? -1);
        $newText = trim($data['text'] ?? '');
        if (!$webinarId || $sectionIndex < 0 || !$newText) return ['success' => false, 'error' => 'webinar_id, section_index und text erforderlich'];

        $script = $this->db->queryOne(
            "SELECT id, script_text FROM webinar_scripts WHERE webinar_id = ? ORDER BY id DESC LIMIT 1", [$webinarId]
        );
        if (!$script || empty($script->script_text)) return ['success' => false, 'error' => 'Kein Skript vorhanden'];

        // Abschnitte splitten (## Ueberschriften)
        $sections = preg_split('/^(## .+)$/m', $script->script_text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $parts = [];
        for ($i = 0; $i < count($sections); $i++) {
            if (preg_match('/^## /', $sections[$i])) {
                $parts[] = $sections[$i] . ($sections[$i + 1] ?? '');
                $i++;
            } elseif ($i === 0 && !empty(trim($sections[$i]))) {
                $parts[] = $sections[$i];
            }
        }

        if ($sectionIndex >= count($parts)) return ['success' => false, 'error' => 'Abschnitt nicht gefunden'];

        // Titel beibehalten, nur Text ersetzen
        if (preg_match('/^(## .+\n)/', $parts[$sectionIndex], $m)) {
            $parts[$sectionIndex] = $m[1] . "\n" . $newText;
        } else {
            $parts[$sectionIndex] = $newText;
        }

        $newScript = implode("\n\n", $parts);
        $this->db->execute("UPDATE webinar_scripts SET script_text = ?, updated_at = NOW() WHERE id = ?", [$newScript, $script->id]);

        return ['success' => true, 'message' => "Webinar-Abschnitt {$sectionIndex} ueberarbeitet"];
    }

    private function webinarEditCta(int $wid, array $data): array
    {
        $webinarId = (int)($data['webinar_id'] ?? 0);
        if (!$webinarId) return ['success' => false, 'error' => 'webinar_id erforderlich'];

        $sets = []; $params = [];
        if (isset($data['cta_reveal_at_second'])) {
            $sets[] = 'cta_reveal_at_second = ?'; $params[] = (int)$data['cta_reveal_at_second'];
        }
        if (isset($data['cta_text'])) {
            $sets[] = 'cta_text = ?'; $params[] = trim($data['cta_text']);
        }
        if (isset($data['cta_url'])) {
            $sets[] = 'cta_url = ?'; $params[] = trim($data['cta_url']);
        }
        if (empty($sets)) return ['success' => false, 'error' => 'Keine Aenderungen'];

        $params[] = $webinarId; $params[] = $wid;
        $this->db->execute("UPDATE webinars SET " . implode(', ', $sets) . " WHERE id = ? AND webapp_id = ?", $params);

        return ['success' => true, 'message' => 'Webinar-CTA aktualisiert'];
    }

    private function webinarEditTitle(int $wid, array $data): array
    {
        $webinarId = (int)($data['webinar_id'] ?? 0);
        $title = trim($data['title'] ?? '');
        if (!$webinarId || !$title) return ['success' => false, 'error' => 'webinar_id und title erforderlich'];

        $this->db->execute("UPDATE webinars SET title = ? WHERE id = ? AND webapp_id = ?", [$title, $webinarId, $wid]);
        return ['success' => true, 'message' => "Webinar-Titel zu \"{$title}\" geaendert"];
    }

    // ═══════════════════════════════════════════════════════════
    //  FUNNEL-AKTIONEN
    // ═══════════════════════════════════════════════════════════

    private function funnelEditHeadline(int $wid, array $data): array
    {
        $stepId = (int)($data['step_id'] ?? 0);
        $headline = trim($data['headline'] ?? '');
        if (!$stepId || !$headline) return ['success' => false, 'error' => 'step_id und headline erforderlich'];

        // Landing Page des Steps finden
        $lp = $this->db->queryOne(
            "SELECT lp.id FROM landing_pages lp
             JOIN funnel_steps fs ON fs.id = lp.funnel_step_id
             WHERE fs.id = ? AND fs.webapp_id = ?", [$stepId, $wid]
        );
        if (!$lp) return ['success' => false, 'error' => 'Step hat keine Landing Page'];

        // Erste Headline-Section finden und aendern
        $section = $this->db->queryOne(
            "SELECT id, elements FROM landing_page_sections WHERE page_id = ? ORDER BY sort_order ASC LIMIT 1", [$lp->id]
        );
        if ($section) {
            $elements = json_decode($section->elements, true) ?: [];
            foreach ($elements as &$el) {
                if (($el['type'] ?? '') === 'headline') {
                    $el['html'] = "<h1>{$headline}</h1>";
                    break;
                }
            }
            $this->db->execute("UPDATE landing_page_sections SET elements = ? WHERE id = ?", [json_encode($elements), $section->id]);
        }

        return ['success' => true, 'message' => "Funnel-Headline zu \"{$headline}\" geaendert"];
    }

    private function funnelAddEmail(int $wid, array $data): array
    {
        $funnelId = (int)($data['funnel_id'] ?? 0);
        $subject = trim($data['subject'] ?? '');
        $body = trim($data['body'] ?? '');
        if (!$funnelId || !$subject) return ['success' => false, 'error' => 'funnel_id und subject erforderlich'];

        $maxOrder = $this->db->queryOne(
            "SELECT MAX(sequence_order) as mx FROM funnel_email_sequences WHERE funnel_id = ?", [$funnelId]
        );
        $order = ((int)($maxOrder->mx ?? 0)) + 1;
        $delay = (int)($data['delay_hours'] ?? 24);

        $emailId = $this->db->insert(
            "INSERT INTO funnel_email_sequences (funnel_id, webapp_id, subject, body_html, delay_hours, sequence_order, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'active', NOW())",
            [$funnelId, $wid, $subject, $body, $delay, $order]
        );

        return ['success' => true, 'email_id' => $emailId, 'message' => "E-Mail \"{$subject}\" hinzugefuegt (Delay: {$delay}h)"];
    }

    private function funnelEditCta(int $wid, array $data): array
    {
        $stepId = (int)($data['step_id'] ?? 0);
        $ctaText = trim($data['cta_text'] ?? '');
        if (!$stepId || !$ctaText) return ['success' => false, 'error' => 'step_id und cta_text erforderlich'];

        $lp = $this->db->queryOne(
            "SELECT lp.id FROM landing_pages lp
             JOIN funnel_steps fs ON fs.id = lp.funnel_step_id
             WHERE fs.id = ? AND fs.webapp_id = ?", [$stepId, $wid]
        );
        if (!$lp) return ['success' => false, 'error' => 'Step hat keine Landing Page'];

        // CTA-Button in Sections finden
        $sections = $this->db->query("SELECT id, elements FROM landing_page_sections WHERE page_id = ?", [$lp->id]);
        $updated = false;
        foreach ($sections as $sec) {
            $elements = json_decode($sec->elements, true) ?: [];
            foreach ($elements as &$el) {
                if (($el['type'] ?? '') === 'cta_button') {
                    $el['text'] = $ctaText;
                    $updated = true;
                    break;
                }
            }
            if ($updated) {
                $this->db->execute("UPDATE landing_page_sections SET elements = ? WHERE id = ?", [json_encode($elements), $sec->id]);
                break;
            }
        }

        return $updated
            ? ['success' => true, 'message' => "CTA-Text zu \"{$ctaText}\" geaendert"]
            : ['success' => false, 'error' => 'Kein CTA-Button gefunden'];
    }

    // ═══════════════════════════════════════════════════════════
    //  LANDING PAGE AKTIONEN
    // ═══════════════════════════════════════════════════════════

    private function pageEditHeadline(int $wid, array $data): array
    {
        $pageId = (int)($data['page_id'] ?? 0);
        $headline = trim($data['headline'] ?? '');
        if (!$pageId || !$headline) return ['success' => false, 'error' => 'page_id und headline erforderlich'];

        $page = $this->db->queryOne("SELECT id FROM landing_pages WHERE id = ? AND webapp_id = ?", [$pageId, $wid]);
        if (!$page) return ['success' => false, 'error' => 'Seite nicht gefunden'];

        $section = $this->db->queryOne(
            "SELECT id, elements FROM landing_page_sections WHERE page_id = ? ORDER BY sort_order ASC LIMIT 1", [$pageId]
        );
        if (!$section) return ['success' => false, 'error' => 'Keine Sektionen'];

        $elements = json_decode($section->elements, true) ?: [];
        foreach ($elements as &$el) {
            if (in_array($el['type'] ?? '', ['headline', 'h1', 'heading'])) {
                $el['html'] = "<h1>{$headline}</h1>";
                break;
            }
        }
        $this->db->execute("UPDATE landing_page_sections SET elements = ? WHERE id = ?", [json_encode($elements), $section->id]);

        return ['success' => true, 'message' => "Headline zu \"{$headline}\" geaendert"];
    }

    private function pageEditText(int $wid, array $data): array
    {
        $sectionId = (int)($data['section_id'] ?? 0);
        $elementIndex = (int)($data['element_index'] ?? 0);
        $newText = trim($data['text'] ?? '');
        if (!$sectionId || !$newText) return ['success' => false, 'error' => 'section_id und text erforderlich'];

        $section = $this->db->queryOne("SELECT id, elements, page_id FROM landing_page_sections WHERE id = ?", [$sectionId]);
        if (!$section) return ['success' => false, 'error' => 'Sektion nicht gefunden'];

        // WebApp-Check
        $page = $this->db->queryOne("SELECT webapp_id FROM landing_pages WHERE id = ?", [$section->page_id]);
        if (!$page || (int)$page->webapp_id !== $wid) return ['success' => false, 'error' => 'Zugriff verweigert'];

        $elements = json_decode($section->elements, true) ?: [];
        if (isset($elements[$elementIndex])) {
            $elements[$elementIndex]['html'] = $newText;
            $this->db->execute("UPDATE landing_page_sections SET elements = ? WHERE id = ?", [json_encode($elements), $sectionId]);
            return ['success' => true, 'message' => 'Text aktualisiert'];
        }
        return ['success' => false, 'error' => 'Element nicht gefunden'];
    }

    private function pageAddSection(int $wid, array $data): array
    {
        $pageId = (int)($data['page_id'] ?? 0);
        $type = $data['section_type'] ?? 'text';
        $content = trim($data['content'] ?? '');
        if (!$pageId || !$content) return ['success' => false, 'error' => 'page_id und content erforderlich'];

        $page = $this->db->queryOne("SELECT id FROM landing_pages WHERE id = ? AND webapp_id = ?", [$pageId, $wid]);
        if (!$page) return ['success' => false, 'error' => 'Seite nicht gefunden'];

        $maxOrder = $this->db->queryOne("SELECT MAX(sort_order) as mx FROM landing_page_sections WHERE page_id = ?", [$pageId]);
        $order = ((int)($maxOrder->mx ?? 0)) + 1;

        $elements = [['type' => 'text', 'html' => $content]];
        if ($type === 'cta') {
            $elements = [
                ['type' => 'headline', 'html' => '<h2>' . ($data['headline'] ?? 'Jetzt starten') . '</h2>'],
                ['type' => 'cta_button', 'text' => $data['button_text'] ?? 'Jetzt sichern', 'url' => $data['button_url'] ?? '#'],
            ];
        }

        $sectionId = $this->db->insert(
            "INSERT INTO landing_page_sections (page_id, section_type, layout, elements, sort_order, created_at)
             VALUES (?, ?, 'full', ?, ?, NOW())",
            [$pageId, $type, json_encode($elements), $order]
        );

        return ['success' => true, 'section_id' => $sectionId, 'message' => "Sektion \"{$type}\" hinzugefuegt"];
    }

    // ═══════════════════════════════════════════════════════════
    //  VSL-AKTIONEN
    // ═══════════════════════════════════════════════════════════

    private function vslEditHeadline(int $wid, array $data): array
    {
        $vslId = (int)($data['vsl_id'] ?? 0);
        $headline = trim($data['headline'] ?? '');
        if (!$vslId || !$headline) return ['success' => false, 'error' => 'vsl_id und headline erforderlich'];

        $this->db->execute("UPDATE vsls SET headline = ? WHERE id = ? AND webapp_id = ?", [$headline, $vslId, $wid]);
        return ['success' => true, 'message' => "VSL-Headline zu \"{$headline}\" geaendert"];
    }

    private function vslEditCta(int $wid, array $data): array
    {
        $vslId = (int)($data['vsl_id'] ?? 0);
        if (!$vslId) return ['success' => false, 'error' => 'vsl_id erforderlich'];

        $sets = []; $params = [];
        if (isset($data['cta_text'])) { $sets[] = 'cta_text = ?'; $params[] = trim($data['cta_text']); }
        if (isset($data['cta_url'])) { $sets[] = 'cta_url = ?'; $params[] = trim($data['cta_url']); }
        if (isset($data['cta_timestamp'])) { $sets[] = 'cta_timestamp = ?'; $params[] = (int)$data['cta_timestamp']; }
        if (empty($sets)) return ['success' => false, 'error' => 'Keine Aenderungen'];

        $params[] = $vslId; $params[] = $wid;
        $this->db->execute("UPDATE vsls SET " . implode(', ', $sets) . " WHERE id = ? AND webapp_id = ?", $params);

        return ['success' => true, 'message' => 'VSL-CTA aktualisiert'];
    }

    // ═══════════════════════════════════════════════════════════
    //  KI-OPTIMIERUNG
    // ═══════════════════════════════════════════════════════════

    private function aiOptimizeText(int $wid, array $data): array
    {
        $text = trim($data['text'] ?? '');
        $goal = $data['goal'] ?? 'conversion';
        if (empty($text)) return ['success' => false, 'error' => 'text erforderlich'];

        $goalPrompt = match ($goal) {
            'conversion' => 'Optimiere fuer maximale Conversion. Starkerer Hook, klarerer CTA, mehr Dringlichkeit.',
            'engagement' => 'Optimiere fuer mehr Engagement. Persoenlicher, emotionaler, mehr Fragen.',
            'clarity' => 'Optimiere fuer Klarheit. Kuerzer, praegnanter, einfacher.',
            'seo' => 'Optimiere fuer SEO. Natuerliche Keywords, bessere Struktur.',
            default => 'Verbessere den Text allgemein.',
        };

        $result = AiServiceHelper::callRaw($wid,
            "Du bist ein Copywriting-Experte. {$goalPrompt} Antworte NUR mit dem verbesserten Text.",
            "Verbessere diesen Text:\n\n{$text}",
            0.7, 2000
        );

        if (!$result['success']) return ['success' => false, 'error' => 'KI-Optimierung fehlgeschlagen'];

        return [
            'success' => true,
            'original' => $text,
            'optimized' => $result['content'],
            'goal' => $goal,
            'message' => "Text fuer '{$goal}' optimiert",
        ];
    }

    // ═══════════════════════════════════════════════════════════
    //  LOGGING
    // ═══════════════════════════════════════════════════════════

    private function logAction(int $wid, int $userId, string $action, array $data, array $result): void
    {
        try {
            $this->db->insert(
                "INSERT INTO content_action_log (webapp_id, user_id, action, action_data, result_data, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())",
                [$wid, $userId, $action, json_encode($data), json_encode($result)]
            );
        } catch (\Throwable $e) {}
    }
}
