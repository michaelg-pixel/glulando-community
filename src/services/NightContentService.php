<?php
/**
 * NightContentService v1.1
 * v1.1 30.07.2026: BUGFIX — users.webapp_id und users.active existieren nicht.
 *   1) reEngageMembers(): "WHERE u.webapp_id = ? AND u.role='member'
 *      AND u.active = 1" -> SQLSTATE 42S22, der Task waere beim ersten
 *      Montags-Lauf sofort gescheitert. Jetzt ueber
 *      user_community_memberships + u.status='active' +
 *      role NOT IN ('superadmin','admin') (Member sind je nach Signup
 *      'member' ODER 'free').
 *   2) getAdminId(): gleiche Falle. Besonders heikel, weil
 *      planWeeklyContent() den Rueckgabewert als user_id in scheduled_posts
 *      schreibt — bei Fehlschlag waeren 7 Posts mit user_id = 0 im Feed
 *      gelandet (Beitraege ohne Autor). Admin haengt ueber tenant_id am
 *      Tenant. Zusaetzlich Guard: ohne Admin wird gar nicht erst geplant.
 * v1.0: Content-bezogene Nacht-Tasks:
 * - Community Content Planer (7 Posts fuer naechste Woche)
 * - RAG Auto-Index (neue Transkripte + Posts in Qdrant)
 * - 3D-Thumbnails fuer Kurse ohne Bild
 * - Member Re-Engagement (personalisierte Nachrichten)
 * - Kurs-Feedback Analyse (Drop-off + Quiz-Ergebnisse)
 * - Webinar-Replay Kapitelmarken
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class NightContentService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * Community Content Planer — 7 Posts fuer naechste Woche generieren
     */
    public function planWeeklyContent(int $wid): array
    {
        // v1.1: Ohne Admin kein Autor -> gar nicht erst planen.
        $adminId = $this->getAdminId($wid);
        if ($adminId <= 0) {
            return ['planned' => 0, 'error' => 'Kein Admin fuer diese WebApp gefunden', '_credits' => 0];
        }

        // Top-Performing Posts als Inspiration laden
        $topPosts = $this->db->query(
            "SELECT content, likes_count, comments_count FROM posts
             WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             ORDER BY (likes_count + comments_count * 2) DESC LIMIT 5", [$wid]
        ) ?: [];

        $inspiration = implode("\n", array_map(fn($p) =>
            "- " . mb_substr($p->content, 0, 80) . " ({$p->likes_count}L/{$p->comments_count}K)", $topPosts));

        $wa = $this->db->queryOne("SELECT name, bubble_coach_name FROM webapps WHERE id = ?", [$wid]);
        $community = $wa->name ?? 'Community';

        try {
            $r = $this->ai->chat(
                "Erstelle 7 Community-Posts (Montag-Sonntag) fuer '{$community}'. "
                . "Antworte NUR als JSON: [{\"day\":\"Montag\",\"content\":\"...\",\"type\":\"motivation|tipp|frage|challenge\"},...]\n"
                . "Deutsch, authentisch, engagierend. Variiere die Typen.",
                [['role' => 'user', 'content' => "Inspiration aus Top-Posts:\n{$inspiration}"]],
                '', $wid, 0.8, 2000
            );
            $json = json_decode(preg_replace('/^```json?\s*|```$/m', '', trim($r['content'])), true);
            if (!$json || !is_array($json)) return ['planned' => 0, '_credits' => 1];

            // Als scheduled_posts speichern
            $baseDate = new \DateTime('next Monday', new \DateTimeZone('Europe/Berlin'));
            $planned = 0;
            foreach ($json as $i => $post) {
                $schedAt = clone $baseDate;
                $schedAt->modify("+{$i} days");
                $schedAt->setTime(rand(8, 11), rand(0, 59)); // Morgens posten

                $this->db->insert(
                    "INSERT INTO scheduled_posts (webapp_id, user_id, content, scheduled_at, status, created_at)
                     VALUES (?, ?, ?, ?, 'scheduled', NOW())",
                    [$wid, $adminId, $post['content'] ?? '', $schedAt->format('Y-m-d H:i:s')]
                );
                $planned++;
            }
            return ['planned' => $planned, '_credits' => 3];
        } catch (\Throwable $e) {
            return ['planned' => 0, 'error' => $e->getMessage(), '_credits' => 1];
        }
    }

    /**
     * RAG Auto-Index — neue Kurs-Transkripte + Community-Posts in Qdrant indexieren
     */
    public function autoIndexRag(int $wid): array
    {
        $indexed = 0;

        try {
            $rag = new RagService();

            // 1. Neue Kurs-Transkripte (letzte 24h)
            $transcripts = $this->db->query(
                "SELECT cv.id, cv.title, cv.transcript FROM course_videos cv
                 JOIN courses c ON c.id = cv.course_id
                 WHERE c.webapp_id = ? AND cv.transcript IS NOT NULL AND cv.transcript != ''
                 AND cv.id NOT IN (SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.source_id')) AS UNSIGNED)
                     FROM rag_chunks WHERE webapp_id = ? AND source_type = 'course_video')
                 LIMIT 20", [$wid, $wid]
            ) ?: [];

            foreach ($transcripts as $t) {
                $chunks = $this->chunkText($t->transcript, 500);
                foreach ($chunks as $ci => $chunk) {
                    $rag->addChunk($wid, $chunk, 'course_video', [
                        'source_id' => $t->id, 'title' => $t->title, 'chunk_index' => $ci
                    ]);
                    $indexed++;
                }
            }

            // 2. Community-Posts mit viel Engagement (>5 Likes)
            $posts = $this->db->query(
                "SELECT p.id, p.content FROM posts p
                 WHERE p.webapp_id = ? AND p.likes_count >= 5
                 AND p.created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
                 AND p.id NOT IN (SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.source_id')) AS UNSIGNED)
                     FROM rag_chunks WHERE webapp_id = ? AND source_type = 'community_post')
                 LIMIT 10", [$wid, $wid]
            ) ?: [];

            foreach ($posts as $p) {
                if (mb_strlen($p->content) < 50) continue;
                $rag->addChunk($wid, $p->content, 'community_post', ['source_id' => $p->id]);
                $indexed++;
            }

            // 3. Webinar-Skripte
            $scripts = $this->db->query(
                "SELECT ws.webinar_id, w.title, ws.script_text FROM webinar_scripts ws
                 JOIN webinars w ON w.id = ws.webinar_id
                 WHERE w.webapp_id = ? AND ws.script_text IS NOT NULL
                 AND ws.webinar_id NOT IN (SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.source_id')) AS UNSIGNED)
                     FROM rag_chunks WHERE webapp_id = ? AND source_type = 'webinar_script')
                 LIMIT 5", [$wid, $wid]
            ) ?: [];

            foreach ($scripts as $s) {
                $chunks = $this->chunkText($s->script_text, 500);
                foreach (array_slice($chunks, 0, 10) as $ci => $chunk) {
                    $rag->addChunk($wid, $chunk, 'webinar_script', [
                        'source_id' => $s->webinar_id, 'title' => $s->title, 'chunk_index' => $ci
                    ]);
                    $indexed++;
                }
            }

        } catch (\Throwable $e) {
            return ['indexed' => $indexed, 'error' => $e->getMessage(), '_credits' => 0];
        }

        return ['indexed' => $indexed, '_credits' => 0];
    }

    /**
     * 3D-Thumbnails fuer alle Kurse ohne Bild generieren
     */
    public function generateMissingThumbnails(int $wid): array
    {
        $courses = $this->db->query(
            "SELECT id, title FROM courses WHERE webapp_id = ?
             AND (thumbnail_url IS NULL OR thumbnail_url = '') LIMIT 5", [$wid]
        ) ?: [];

        if (empty($courses)) return ['generated' => 0, '_credits' => 0];

        $ext = new BusinessBuilderExtensions();
        $generated = 0;
        foreach ($courses as $c) {
            $url = $ext->generate3dProductImage($wid, '', $c->title, '');
            if ($url) {
                $ext->saveCourseProductImage($c->id, $url);
                $generated++;
            }
        }
        return ['generated' => $generated, '_credits' => $generated * 2];
    }

    /**
     * Member Re-Engagement — personalisierte Nachrichten an inaktive Member
     *
     * v1.1: Zuordnung ueber user_community_memberships statt users.webapp_id,
     * Status ueber u.status (users hat kein active-Feld).
     */
    public function reEngageMembers(int $wid): array
    {
        $inactive = $this->db->query(
            "SELECT u.id, u.name, u.first_name, DATEDIFF(NOW(), u.last_login_at) as days
             FROM user_community_memberships m
             JOIN users u ON u.id = m.user_id
             WHERE m.webapp_id = ? AND u.status = 'active'
             AND u.role NOT IN ('superadmin','admin')
             AND u.last_login_at < DATE_SUB(NOW(), INTERVAL 14 DAY)
             AND u.id NOT IN (SELECT user_id FROM notifications WHERE webapp_id = ? AND type = 'reengagement' AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY))
             ORDER BY u.last_login_at ASC LIMIT 10", [$wid, $wid]
        ) ?: [];

        if (empty($inactive)) return ['contacted' => 0, '_credits' => 0];

        $contacted = 0;
        $coachName = $this->db->queryOne("SELECT bubble_coach_name FROM webapps WHERE id = ?", [$wid])->bubble_coach_name ?? 'dein Coach';

        foreach ($inactive as $m) {
            $name = $m->first_name ?? $m->name ?? 'du';
            try {
                $r = $this->ai->chat(
                    "Schreibe eine kurze, persoenliche Push-Nachricht (max 100 Zeichen) um '{$name}' zurueckzuholen. Von '{$coachName}'. Empathisch, nicht pushy. NUR den Text.",
                    [['role' => 'user', 'content' => "{$name} war {$m->days} Tage nicht aktiv."]],
                    '', $wid, 0.8, 100
                );
                $msg = trim($r['content'], " \t\n\r\"'");
                if (mb_strlen($msg) > 5) {
                    // Push senden
                    try {
                        $push = new PushService();
                        $push->sendToUser($m->id, $wid, [
                            'title' => $coachName, 'body' => $msg,
                            'url' => '/dashboard', 'icon' => '/assets/img/icon-192.png'
                        ]);
                    } catch (\Throwable $e) {}

                    // Notification speichern (Cooldown)
                    $this->db->insert(
                        "INSERT INTO notifications (webapp_id, user_id, type, title, message, created_at) VALUES (?, ?, 'reengagement', ?, ?, NOW())",
                        [$wid, $m->id, $coachName, $msg]
                    );
                    $contacted++;
                }
            } catch (\Throwable $e) {}
        }
        return ['contacted' => $contacted, '_credits' => max(1, (int)ceil($contacted / 3))];
    }

    /**
     * Kurs-Feedback Analyse — Drop-off + Quiz-Ergebnisse auswerten
     */
    public function analyzeCoursePerformance(int $wid): array
    {
        $courses = $this->db->query(
            "SELECT c.id, c.title,
                    (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) as enrolled,
                    (SELECT AVG(cp.progress_percent) FROM course_progress cp WHERE cp.course_id = c.id) as avg_progress,
                    (SELECT COUNT(*) FROM course_progress cp WHERE cp.course_id = c.id AND cp.completed = 1) as completed
             FROM courses c WHERE c.webapp_id = ? AND c.status = 'published'
             HAVING enrolled >= 3 LIMIT 5", [$wid]
        ) ?: [];

        if (empty($courses)) return ['analyzed' => 0, '_credits' => 0];

        $results = [];
        foreach ($courses as $c) {
            $completionRate = $c->enrolled > 0 ? round(($c->completed / $c->enrolled) * 100) : 0;
            $results[] = [
                'course' => $c->title,
                'enrolled' => (int)$c->enrolled,
                'avg_progress' => round((float)$c->avg_progress),
                'completion_rate' => $completionRate,
                'needs_attention' => $completionRate < 30
            ];
        }
        return ['analyzed' => count($results), 'courses' => $results, '_credits' => 1];
    }

    // ── Helpers ──

    private function chunkText(string $text, int $maxWords = 500): array
    {
        $words = preg_split('/\s+/', $text);
        $chunks = [];
        for ($i = 0; $i < count($words); $i += $maxWords) {
            $chunk = implode(' ', array_slice($words, $i, $maxWords));
            if (mb_strlen($chunk) > 50) $chunks[] = $chunk;
        }
        return $chunks;
    }

    /** v1.1: Admin haengt ueber tenant_id am Tenant, nicht ueber users.webapp_id. */
    private function getAdminId(int $wid): int
    {
        $r = $this->db->queryOne(
            "SELECT u.id FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin'
             ORDER BY u.id ASC LIMIT 1", [$wid]
        );
        return (int)($r->id ?? 0);
    }
}
