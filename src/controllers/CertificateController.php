<?php
/**
 * glulando.de — Certificate Controller v1.0
 * Admin: Zertifikat-Template pro Kurs konfigurieren
 * Member: Zertifikat-Status prüfen, PDF generieren
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CertificateController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    //  ADMIN — Zertifikat-Template CRUD
    // ═══════════════════════════════════════════════════════════

    public function getTemplate(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $courseId = (int)($params['courseId'] ?? 0);

        $cert = $this->db->queryOne(
            "SELECT * FROM course_certificates WHERE webapp_id = ? AND course_id = ?",
            [$webapp->id, $courseId]
        );

        // Quizze für diesen Kurs zählen
        $quizCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM quizzes WHERE webapp_id = ? AND course_id = ? AND status = 'published'",
            [$webapp->id, $courseId]
        );

        Response::success([
            'certificate' => $cert,
            'quiz_count' => (int)($quizCount->cnt ?? 0)
        ]);
    }

    public function saveTemplate(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $courseId = (int)($params['courseId'] ?? 0);
        $input = $this->json();

        $course = $this->db->queryOne(
            "SELECT id, title FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $webapp->id]
        );
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        $existing = $this->db->queryOne(
            "SELECT id FROM course_certificates WHERE webapp_id = ? AND course_id = ?",
            [$webapp->id, $courseId]
        );

        $fields = [
            'enabled' => (bool)($input['enabled'] ?? false) ? 1 : 0,
            'title' => trim($input['title'] ?? 'Teilnahmezertifikat'),
            'subtitle' => trim($input['subtitle'] ?? '') ?: null,
            'description' => trim($input['description'] ?? '') ?: null,
            'issuer_name' => trim($input['issuer_name'] ?? '') ?: null,
            'issuer_title' => trim($input['issuer_title'] ?? '') ?: null,
            'signature_url' => trim($input['signature_url'] ?? '') ?: null,
            'logo_url' => trim($input['logo_url'] ?? '') ?: null,
            'bg_color' => $input['bg_color'] ?? '#ffffff',
            'accent_color' => $input['accent_color'] ?? '#6366f1',
            'text_color' => $input['text_color'] ?? '#1e293b',
            'require_all_quizzes' => (bool)($input['require_all_quizzes'] ?? true) ? 1 : 0,
            'require_all_videos' => (bool)($input['require_all_videos'] ?? false) ? 1 : 0,
            'min_quiz_score' => (int)($input['min_quiz_score'] ?? 70),
        ];

        if ($existing) {
            $sets = []; $vals = [];
            foreach ($fields as $k => $v) { $sets[] = "{$k} = ?"; $vals[] = $v; }
            $vals[] = $existing->id;
            $this->db->execute("UPDATE course_certificates SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
            $certId = $existing->id;
        } else {
            $cols = array_merge(['webapp_id', 'course_id'], array_keys($fields));
            $vals = array_merge([$webapp->id, $courseId], array_values($fields));
            $ph = implode(',', array_fill(0, count($vals), '?'));
            $certId = $this->db->insert(
                "INSERT INTO course_certificates (" . implode(',', $cols) . ") VALUES ({$ph})",
                $vals
            );
        }

        Response::success(['id' => $certId], 'Zertifikat-Vorlage gespeichert.');
    }

    // ═══════════════════════════════════════════════════════════
    //  ADMIN — Ausgestellte Zertifikate
    // ═══════════════════════════════════════════════════════════

    public function listIssued(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $courseId = (int)($params['courseId'] ?? 0);

        $certs = $this->db->query(
            "SELECT ic.*, u.display_name, u.email 
             FROM issued_certificates ic 
             LEFT JOIN users u ON u.id = ic.user_id 
             WHERE ic.webapp_id = ? AND ic.course_id = ? 
             ORDER BY ic.issued_at DESC",
            [$webapp->id, $courseId]
        );

        Response::success(['certificates' => $certs]);
    }

    // ═══════════════════════════════════════════════════════════
    //  MEMBER — Status & Zertifikat erhalten
    // ═══════════════════════════════════════════════════════════

    public function memberStatus(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $courseId = (int)($params['courseId'] ?? 0);

        $cert = $this->db->queryOne(
            "SELECT * FROM course_certificates WHERE webapp_id = ? AND course_id = ? AND enabled = 1",
            [$webapp->id, $courseId]
        );
        if (!$cert) {
            Response::success(['available' => false]);
            return;
        }

        // Bereits ausgestellt?
        $issued = $this->db->queryOne(
            "SELECT * FROM issued_certificates WHERE webapp_id = ? AND course_id = ? AND user_id = ?",
            [$webapp->id, $courseId, $user->sub]
        );

        // Quiz-Fortschritt
        $quizProgress = $this->getQuizProgress($webapp->id, $courseId, $user->sub, $cert->min_quiz_score);

        $eligible = $quizProgress['all_passed'];
        if ($cert->require_all_videos) {
            $videoProgress = $this->getVideoProgress($webapp->id, $courseId, $user->sub);
            $eligible = $eligible && $videoProgress['all_completed'];
        }

        Response::success([
            'available' => true,
            'eligible' => $eligible,
            'issued' => $issued,
            'quiz_progress' => $quizProgress,
            'certificate_title' => $cert->title,
        ]);
    }

    public function claim(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $courseId = (int)($params['courseId'] ?? 0);

        $cert = $this->db->queryOne(
            "SELECT * FROM course_certificates WHERE webapp_id = ? AND course_id = ? AND enabled = 1",
            [$webapp->id, $courseId]
        );
        if (!$cert) { Response::error('Kein Zertifikat für diesen Kurs.', 404); return; }

        // Bereits ausgestellt?
        $existing = $this->db->queryOne(
            "SELECT * FROM issued_certificates WHERE webapp_id = ? AND course_id = ? AND user_id = ?",
            [$webapp->id, $courseId, $user->sub]
        );
        if ($existing) {
            Response::success(['certificate' => $existing], 'Zertifikat bereits vorhanden.');
            return;
        }

        // Berechtigung prüfen
        $quizProgress = $this->getQuizProgress($webapp->id, $courseId, $user->sub, $cert->min_quiz_score);
        if (!$quizProgress['all_passed']) {
            Response::error('Noch nicht alle Quizze bestanden.', 403);
            return;
        }

        if ($cert->require_all_videos) {
            $videoProgress = $this->getVideoProgress($webapp->id, $courseId, $user->sub);
            if (!$videoProgress['all_completed']) {
                Response::error('Noch nicht alle Videos abgeschlossen.', 403);
                return;
            }
        }

        // Member-Name
        $userRow = $this->db->queryOne("SELECT display_name, email FROM users WHERE id = ?", [$user->sub]);
        $memberName = $userRow->display_name ?: explode('@', $userRow->email ?? '')[0];

        // Kurs-Titel
        $course = $this->db->queryOne("SELECT title FROM courses WHERE id = ?", [$courseId]);

        // Zertifikat-Nummer generieren
        $certNumber = 'GL-' . strtoupper(substr(md5($webapp->id . $courseId . $user->sub . time()), 0, 8));

        $issuedId = $this->db->insert(
            "INSERT INTO issued_certificates (webapp_id, course_id, user_id, certificate_id, certificate_number, member_name, course_title, quiz_avg_score, quizzes_passed, quizzes_total, issued_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $webapp->id, $courseId, $user->sub, $cert->id,
                $certNumber, $memberName, $course->title ?? 'Kurs',
                $quizProgress['avg_score'],
                $quizProgress['passed_count'],
                $quizProgress['total_count']
            ]
        );

        $issued = $this->db->queryOne("SELECT * FROM issued_certificates WHERE id = ?", [$issuedId]);
        Response::success(['certificate' => $issued], '🎓 Zertifikat ausgestellt!');
    }

    public function renderHtml(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $certNumber = $params['number'] ?? '';

        $issued = $this->db->queryOne(
            "SELECT ic.*, cc.title as cert_title, cc.subtitle, cc.description, cc.issuer_name, cc.issuer_title, cc.signature_url, cc.logo_url, cc.bg_color, cc.accent_color, cc.text_color
             FROM issued_certificates ic 
             JOIN course_certificates cc ON cc.id = ic.certificate_id
             WHERE ic.certificate_number = ? AND ic.webapp_id = ?",
            [$certNumber, $webapp->id]
        );

        if (!$issued) { Response::error('Zertifikat nicht gefunden.', 404); return; }

        // Nur eigener User oder Admin
        if ((int)$issued->user_id !== (int)$user->sub) {
            $isAdmin = $this->db->queryOne(
                "SELECT 1 FROM users WHERE id = ? AND role IN ('admin','superadmin')", [$user->sub]
            );
            if (!$isAdmin) { Response::error('Nicht berechtigt.', 403); return; }
        }

        Response::success(['certificate' => $issued]);
    }

    // ═══════════════════════════════════════════════════════════
    //  HELPERS
    // ═══════════════════════════════════════════════════════════

    private function getQuizProgress(int $webappId, int $courseId, int $userId, int $minScore): array
    {
        $quizzes = $this->db->query(
            "SELECT q.id, q.title,
                    (SELECT MAX(qa.passed) FROM quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.user_id = ?) as best_passed,
                    (SELECT MAX(qa2.percentage) FROM quiz_attempts qa2 WHERE qa2.quiz_id = q.id AND qa2.user_id = ?) as best_score
             FROM quizzes q WHERE q.webapp_id = ? AND q.course_id = ? AND q.status = 'published'",
            [$userId, $userId, $webappId, $courseId]
        );

        $total = count($quizzes);
        $passed = 0;
        $sumScore = 0;

        foreach ($quizzes as $q) {
            $score = (float)($q->best_score ?? 0);
            $sumScore += $score;
            if ($q->best_passed && $score >= $minScore) $passed++;
        }

        return [
            'total_count' => $total,
            'passed_count' => $passed,
            'all_passed' => $total > 0 && $passed >= $total,
            'avg_score' => $total > 0 ? round($sumScore / $total, 1) : 0,
            'quizzes' => $quizzes,
        ];
    }

    private function getVideoProgress(int $webappId, int $courseId, int $userId): array
    {
        $course = $this->db->queryOne("SELECT video_ids FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webappId]);
        $videos = json_decode($course->video_ids ?? '[]', true) ?: [];
        $total = count($videos);

        $completed = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_progress WHERE user_id = ? AND course_id = ? AND completed = 1",
            [$userId, $courseId]
        );

        return [
            'total' => $total,
            'completed' => (int)($completed->cnt ?? 0),
            'all_completed' => $total > 0 && (int)($completed->cnt ?? 0) >= $total,
        ];
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function webapp(object $user): object
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if ($wid) {
            $w = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$wid]);
            if ($w) return $w;
        }
        $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $w;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
