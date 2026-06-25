<?php
/**
 * glulando.de — SuperAdminMemberCourseController v1.2 (2026-06-25)
 *
 * SuperAdmin-Verwaltung der Mitglieder-Kurse (tenant-loser /mitglied-Bereich
 * auf glulando.de). Arbeitet auf der GELEBTEN `courses`-Tabelle, fest auf der
 * Master-Webapp (webapp_id = 1) UND gefiltert auf audience='mitglied'. Damit
 * sind Community-Kurse (audience='community') und Mitglieder-Kurse sauber
 * getrennt — beide liegen physisch auf webapp_id=1, aber nur 'mitglied'
 * erscheint hier und unter /mitglied.
 *
 * v1.2: + aiText() — KI generiert Inhaltstexte (Beschreibung, Sales-Headline,
 *         Lektionstext) via AiService auf Master-Webapp-Keys.
 *       + uploadLessonPdf() — PDF-Upload pro Lektion -> public/uploads/course-pdfs/.
 *       + createLesson/updateLesson akzeptieren jetzt pdf_url + buttons (JSON).
 *       + courseDetail liefert pdf_url + buttons je Lektion mit.
 * v1.1: + audience-Trennung (community vs mitglied) + Cover-Generierung.
 * v1.0: Initial CRUD (Kurs/Modul/Lektion).
 *
 * Routen: /api/v1/superadmin/member-courses/*
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CourseBoxCoverService;
use Glulando\Services\AiCoverGeneratorService;
use Glulando\Services\AiService;

class SuperAdminMemberCourseController
{
    private Database $db;
    private const WID = 1;                 // Master-Webapp (community.glulando.de)
    private const AUDIENCE = 'mitglied';   // nur Mitglieder-Kurse, nie Community-Kurse

    private const AI_STYLES_RANDOM = ['minimal', 'editorial', 'modern_tech', 'elegant', 'vibrant', 'natural'];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ───────────────────────────────────────────────────────────────
    // Kurse
    // ───────────────────────────────────────────────────────────────
    public function listCourses(array $params): void
    {
        $courses = $this->db->query(
            "SELECT c.id, c.title, c.slug, c.description, c.sales_headline,
                    c.thumbnail_url, c.price, c.category,
                    c.digistore_product_id, c.ds24_thankyou_url, c.status,
                    c.sort_order, c.created_at,
                    (SELECT COUNT(*) FROM course_enrollments
                     WHERE course_id = c.id AND status = 'active') AS enrollment_count,
                    (SELECT COUNT(*) FROM course_modules WHERE course_id = c.id) AS module_count,
                    (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS lesson_count
             FROM courses c
             WHERE c.webapp_id = ? AND c.audience = ?
             ORDER BY c.sort_order ASC, c.created_at DESC",
            [self::WID, self::AUDIENCE]
        );
        Response::success(['courses' => $courses]);
    }

    public function courseDetail(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($id)) { Response::error('Kurs nicht gefunden', 404); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, sales_headline, sales_bullets,
                    thumbnail_url, price, category, digistore_product_id,
                    ds24_thankyou_url, status, created_at
             FROM courses WHERE id = ?",
            [$id]
        );

        $modules = $this->db->query(
            "SELECT id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date
             FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$id]
        );

        $lessons = $this->db->query(
            "SELECT id, module_id, title, description, video_url, pdf_url, buttons,
                    thumbnail_url, sort_order, is_free_preview, drip_days, duration_seconds
             FROM course_videos WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$id]
        );
        foreach ($lessons as $l) {
            $l->buttons = $l->buttons ? (json_decode($l->buttons) ?: []) : [];
        }

        foreach ($modules as $m) {
            $m->lessons = array_values(array_filter($lessons, fn($l) => (int)$l->module_id === (int)$m->id));
        }

        Response::success(['course' => $course, 'modules' => $modules]);
    }

    public function createCourse(array $params): void
    {
        $in = $this->json();
        $title = trim((string)($in['title'] ?? ''));
        if ($title === '') { Response::error('Titel erforderlich', 422); return; }
        if (isset($in['price']) && (float)$in['price'] < 0) { Response::error('Preis darf nicht negativ sein', 422); return; }

        $slug = $this->makeSlug($title);
        $id = $this->db->insert(
            "INSERT INTO courses
                (webapp_id, audience, title, slug, description, sales_headline, sales_bullets,
                 thumbnail_url, price, category, digistore_product_id, ds24_thankyou_url,
                 payment_provider, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'digistore', 'draft', NOW())",
            [
                self::WID,
                self::AUDIENCE,
                $title,
                $slug,
                trim((string)($in['description'] ?? '')),
                trim((string)($in['sales_headline'] ?? '')),
                isset($in['sales_bullets']) ? json_encode($in['sales_bullets']) : null,
                trim((string)($in['thumbnail_url'] ?? '')),
                (float)($in['price'] ?? 0),
                (mb_substr(trim((string)($in['category'] ?? '')), 0, 100) ?: null),
                trim((string)($in['digistore_product_id'] ?? '')),
                trim((string)($in['ds24_thankyou_url'] ?? '')),
            ]
        );
        Response::success(['id' => $id, 'slug' => $slug], 'Kurs angelegt', 201);
    }

    public function updateCourse(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($id)) { Response::error('Kurs nicht gefunden', 404); return; }

        $in = $this->json();
        $allowed = ['title','description','sales_headline','sales_bullets','thumbnail_url',
                    'price','category','digistore_product_id','ds24_thankyou_url','status','sort_order'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];
            if ($k === 'sales_bullets') $v = json_encode($v);
            elseif ($k === 'price') $v = (float)$v;
            elseif ($k === 'sort_order') $v = (int)$v;
            elseif ($k === 'category') $v = (mb_substr(trim((string)$v), 0, 100) ?: null);
            elseif ($k === 'status') {
                if (!in_array($v, ['draft','published'], true)) continue;
            }
            else $v = trim((string)$v);
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE courses SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function deleteCourse(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($id)) { Response::error('Kurs nicht gefunden', 404); return; }
        $this->db->execute("DELETE FROM courses WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht');
    }

    // ───────────────────────────────────────────────────────────────
    // KI-Inhaltstexte (Beschreibung / Sales-Headline / Lektionstext)
    // ───────────────────────────────────────────────────────────────
    public function aiText(array $params): void
    {
        $in    = $this->json();
        $field = (string)($in['field'] ?? '');
        $title = trim((string)($in['title'] ?? ''));
        $ctx   = trim((string)($in['context'] ?? ''));

        if ($title === '') { Response::error('Titel/Thema erforderlich', 422); return; }
        if (!in_array($field, ['description','sales_headline','lesson'], true)) {
            Response::error('Ungueltiges Feld', 422); return;
        }

        $prompts = [
            'description'    => "Schreibe eine ansprechende, verkaufsfoerdernde Kursbeschreibung (3-5 Saetze, Du-Form, Deutsch) fuer einen Online-Kurs mit dem Thema \"{$title}\". Keine Ueberschrift, nur Flie\u00DFtext.",
            'sales_headline' => "Schreibe EINE kurze, knackige Sales-Headline (max. 12 Woerter, Deutsch, Du-Form) fuer einen Online-Kurs zum Thema \"{$title}\". Nur die Headline, keine Anfuehrungszeichen.",
            'lesson'         => "Schreibe einen kurzen, hilfreichen Lektionstext (3-6 Saetze, Du-Form, Deutsch) fuer die Kurs-Lektion \"{$title}\". Praktisch und auf den Punkt. Nur Flie\u00DFtext.",
        ];
        $system = 'Du bist ein erfahrener deutscher Online-Marketing-Texter. Antworte ausschliesslich mit dem angeforderten Text, ohne Vor- oder Nachwort.';
        $user = $prompts[$field];
        if ($ctx !== '') $user .= "\n\nKontext: " . mb_substr($ctx, 0, 500);

        try {
            $ai = new AiService();
            $model = $ai->resolveModel(self::WID, 'content');
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]], $model, self::WID, 0.8, 600);
            $text = trim((string)($res['content'] ?? ''));
            $text = trim($text, "\"'");
            if ($text === '') { Response::error('KI lieferte keinen Text', 500); return; }
            Response::success(['text' => $text]);
        } catch (\Throwable $e) {
            error_log('[MemberCourseAiText] ' . $e->getMessage());
            Response::error('KI-Text fehlgeschlagen: ' . $e->getMessage()
                . '. Hinterlege einen Claude-, OpenAI- oder Gemini-Key in den Integrations.', 500);
        }
    }

    // ───────────────────────────────────────────────────────────────
    // Cover-Generierung (3D-Box sofort + KI-Hintergrund ~30s)
    // ───────────────────────────────────────────────────────────────
    public function coverGenerate(array $params): void
    {
        $in    = $this->json();
        $mode  = (string)($in['mode'] ?? 'box');
        $title = trim((string)($in['title'] ?? ''));
        $desc  = trim((string)($in['description'] ?? ''));
        $style = trim((string)($in['style'] ?? ''));
        $topic = trim((string)($in['topic'] ?? 'auto'));

        if ($title === '') { Response::error('Titel erforderlich', 422); return; }
        if (!in_array($mode, ['box', 'ai'], true)) { Response::error('Ungueltiger mode (box|ai)', 422); return; }

        try {
            if ($mode === 'box') {
                $result = CourseBoxCoverService::generate($title, $desc);
                if (empty($result['url'])) { Response::error('3D-Box-Generierung fehlgeschlagen', 500); return; }
                Response::success(['url' => $result['url'], 'mode' => 'box', 'theme' => $result['theme'] ?? null]);
                return;
            }

            // mode === 'ai' — nutzt Master-Webapp-Integrations-Keys (webapp_id=1)
            if ($style === '') {
                $style = self::AI_STYLES_RANDOM[array_rand(self::AI_STYLES_RANDOM)];
            }
            $result = AiCoverGeneratorService::generate(self::WID, $title, $desc, $style, '', false, $topic);
            if (empty($result['success']) || empty($result['url'])) {
                Response::error('KI-Cover fehlgeschlagen: ' . ($result['error'] ?? 'unbekannt')
                    . '. Hinterlege einen Gemini-, OpenAI- oder fal.ai-Key in den Integrations.', 500);
                return;
            }
            Response::success(['url' => $result['url'], 'mode' => 'ai', 'style' => $style]);
        } catch (\Throwable $e) {
            error_log('[MemberCourseCover] ' . $e->getMessage());
            Response::error('Cover-Generierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    // ───────────────────────────────────────────────────────────────
    // Module
    // ───────────────────────────────────────────────────────────────
    public function createModule(array $params): void
    {
        $courseId = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($courseId)) { Response::error('Kurs nicht gefunden', 404); return; }

        $in = $this->json();
        if (trim((string)($in['title'] ?? '')) === '') { Response::error('Titel erforderlich', 422); return; }

        $dripType = $in['drip_type'] ?? 'immediate';
        if (!in_array($dripType, ['immediate','days_after_enrollment','days_after_previous','fixed_date'], true)) {
            $dripType = 'immediate';
        }
        $fixedDate = $this->validDatetime($in['fixed_unlock_date'] ?? null);

        $next = $this->db->queryOne("SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM course_modules WHERE course_id = ?", [$courseId]);
        $sortOrder = isset($in['sort_order']) ? (int)$in['sort_order'] : (int)$next->n;

        $id = $this->db->insert(
            "INSERT INTO course_modules (course_id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$courseId, trim($in['title']), trim((string)($in['description'] ?? '')),
             $sortOrder, $dripType, (int)($in['drip_days'] ?? 0), $fixedDate]
        );
        Response::success(['id' => $id], 'Modul angelegt', 201);
    }

    public function updateModule(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsModule($id)) { Response::error('Modul nicht gefunden', 404); return; }

        $in = $this->json();
        $allowed = ['title','description','sort_order','drip_type','drip_days','fixed_unlock_date'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];
            if (in_array($k, ['sort_order','drip_days'], true)) $v = (int)$v;
            elseif ($k === 'drip_type' && !in_array($v, ['immediate','days_after_enrollment','days_after_previous','fixed_date'], true)) continue;
            elseif ($k === 'fixed_unlock_date') $v = $this->validDatetime($v);
            else $v = trim((string)$v);
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE course_modules SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function deleteModule(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsModule($id)) { Response::error('Modul nicht gefunden', 404); return; }
        $this->db->execute("DELETE FROM course_modules WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht');
    }

    // ───────────────────────────────────────────────────────────────
    // Lektionen
    // ───────────────────────────────────────────────────────────────
    public function createLesson(array $params): void
    {
        $moduleId = (int)($params['id'] ?? 0);
        $mod = $this->db->queryOne(
            "SELECT m.id, m.course_id FROM course_modules m
             JOIN courses c ON c.id = m.course_id
             WHERE m.id = ? AND c.webapp_id = ? AND c.audience = ?",
            [$moduleId, self::WID, self::AUDIENCE]
        );
        if (!$mod) { Response::error('Modul nicht gefunden', 404); return; }

        $in = $this->json();
        if (trim((string)($in['title'] ?? '')) === '') { Response::error('Titel erforderlich', 422); return; }

        $next = $this->db->queryOne("SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM course_videos WHERE module_id = ?", [$moduleId]);
        $sortOrder = isset($in['sort_order']) ? (int)$in['sort_order'] : (int)$next->n;

        $id = $this->db->insert(
            "INSERT INTO course_videos
                (course_id, module_id, title, description, video_url, pdf_url, buttons,
                 thumbnail_url, sort_order, is_free_preview, drip_days)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [(int)$mod->course_id, $moduleId, trim($in['title']),
             trim((string)($in['description'] ?? '')),
             trim((string)($in['video_url'] ?? '')),
             trim((string)($in['pdf_url'] ?? '')) ?: null,
             $this->cleanButtons($in['buttons'] ?? null),
             trim((string)($in['thumbnail_url'] ?? '')),
             $sortOrder,
             (int)(bool)($in['is_free_preview'] ?? false),
             (int)($in['drip_days'] ?? 0)]
        );
        Response::success(['id' => $id], 'Lektion angelegt', 201);
    }

    public function updateLesson(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsLesson($id)) { Response::error('Lektion nicht gefunden', 404); return; }

        $in = $this->json();
        $allowed = ['title','description','video_url','pdf_url','buttons','thumbnail_url',
                    'sort_order','is_free_preview','drip_days','module_id'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];
            if (in_array($k, ['sort_order','drip_days'], true)) $v = (int)$v;
            elseif ($k === 'is_free_preview') $v = (int)(bool)$v;
            elseif ($k === 'buttons') $v = $this->cleanButtons($v);
            elseif ($k === 'pdf_url') $v = (trim((string)$v) ?: null);
            elseif ($k === 'module_id') {
                $v = $this->validTargetModule($id, $v);
                if ($v === null) continue; // ungueltig -> ignorieren
            }
            else $v = trim((string)$v);
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE course_videos SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function deleteLesson(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsLesson($id)) { Response::error('Lektion nicht gefunden', 404); return; }
        $this->db->execute("DELETE FROM course_videos WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht');
    }

    /**
     * POST /superadmin/member-courses/lessons/{id}/pdf — PDF zur Lektion hochladen.
     * Multipart: file (PDF, max 20 MB). Speichert public/uploads/course-pdfs/{courseId}/.
     */
    public function uploadLessonPdf(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsLesson($id)) { Response::error('Lektion nicht gefunden', 404); return; }

        if (empty($_FILES['file']) || (int)($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::error('Keine Datei.', 422); return;
        }
        $file = $_FILES['file'];
        if ((int)$file['size'] > 20 * 1024 * 1024) { Response::error('Datei zu gross (max. 20 MB).', 422); return; }

        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        $head = '';
        $fh = @fopen((string)$file['tmp_name'], 'rb');
        if ($fh) { $head = (string)fread($fh, 5); fclose($fh); }
        if ($ext !== 'pdf' || strpos($head, '%PDF') !== 0) { Response::error('Nur PDF-Dateien erlaubt.', 422); return; }

        $lesson = $this->db->queryOne("SELECT course_id FROM course_videos WHERE id = ?", [$id]);
        $courseId = (int)($lesson->course_id ?? 0);

        $docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
        if ($docRoot === '') $docRoot = (string)(realpath(__DIR__ . '/../../public') ?: '');
        $dir = $docRoot . '/uploads/course-pdfs/' . $courseId;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) { Response::error('Speicher nicht verfuegbar.', 500); return; }

        $filename = 'lesson_' . $id . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.pdf';
        $target = $dir . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $target)) { Response::error('Speichern fehlgeschlagen.', 500); return; }

        $publicUrl = '/uploads/course-pdfs/' . $courseId . '/' . $filename;
        $this->db->execute("UPDATE course_videos SET pdf_url = ? WHERE id = ?", [$publicUrl, $id]);
        Response::success(['pdf_url' => $publicUrl], 'PDF hochgeladen');
    }

    // ───────────────────────────────────────────────────────────────
    // Helpers
    // ───────────────────────────────────────────────────────────────
    /** Buttons-Array -> sauberes JSON: [{label, url}], max 5, leere raus. */
    private function cleanButtons($raw): ?string
    {
        if (!is_array($raw)) return null;
        $out = [];
        foreach ($raw as $b) {
            if (!is_array($b)) continue;
            $label = trim((string)($b['label'] ?? ''));
            $url   = trim((string)($b['url'] ?? ''));
            if ($label === '' || $url === '') continue;
            if (!preg_match('#^https?://#i', $url)) continue;
            $out[] = ['label' => mb_substr($label, 0, 60), 'url' => mb_substr($url, 0, 500)];
            if (count($out) >= 5) break;
        }
        return $out ? json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    }

    private function validTargetModule(int $lessonId, $moduleId): ?int
    {
        $mid = (int)$moduleId;
        if ($mid <= 0) return null;
        $r = $this->db->queryOne(
            "SELECT m.id FROM course_modules m
             JOIN courses c ON c.id = m.course_id
             JOIN course_videos v ON v.course_id = c.id
             WHERE m.id = ? AND v.id = ? AND c.webapp_id = ? AND c.audience = ?
             LIMIT 1",
            [$mid, $lessonId, self::WID, self::AUDIENCE]
        );
        return $r ? $mid : null;
    }

    private function validDatetime($v): ?string
    {
        if ($v === null || $v === '') return null;
        $ts = strtotime((string)$v);
        if ($ts === false) return null;
        return date('Y-m-d H:i:s', $ts);
    }

    private function ownsCourse(int $id): bool
    {
        if ($id <= 0) return false;
        return $this->db->queryOne(
            "SELECT id FROM courses WHERE id = ? AND webapp_id = ? AND audience = ?",
            [$id, self::WID, self::AUDIENCE]
        ) !== null;
    }

    private function ownsModule(int $id): bool
    {
        if ($id <= 0) return false;
        return $this->db->queryOne(
            "SELECT m.id FROM course_modules m JOIN courses c ON c.id = m.course_id
             WHERE m.id = ? AND c.webapp_id = ? AND c.audience = ?",
            [$id, self::WID, self::AUDIENCE]
        ) !== null;
    }

    private function ownsLesson(int $id): bool
    {
        if ($id <= 0) return false;
        return $this->db->queryOne(
            "SELECT v.id FROM course_videos v JOIN courses c ON c.id = v.course_id
             WHERE v.id = ? AND c.webapp_id = ? AND c.audience = ?",
            [$id, self::WID, self::AUDIENCE]
        ) !== null;
    }

    private function makeSlug(string $title): string
    {
        $base = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));
        $base = trim($base, '-');
        if ($base === '') $base = 'kurs';
        $slug = $base;
        $i = 2;
        while ($this->db->queryOne("SELECT id FROM courses WHERE webapp_id = ? AND slug = ?", [self::WID, $slug])) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
