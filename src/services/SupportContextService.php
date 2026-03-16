<?php
/**
 * glulando.de — Support Context Service v1.0
 * Sammelt intelligenten Kontext fuer KI-Support-Antworten:
 * - RAG Wissensdatenbank (Qdrant)
 * - Video-Transkripte aus Kursen (Keyword-Match)
 * - Member-Profil (Credits, Kurse, Fortschritt)
 * - Kursstruktur der Community
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SupportContextService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Baut den kompletten Kontext-Block fuer den Support-Prompt.
     */
    public function buildContext(int $webappId, int $userId, string $question): string
    {
        $parts = [];

        // 1. Member-Profil
        $profile = $this->getMemberProfile($webappId, $userId);
        if ($profile) $parts[] = $profile;

        // 2. RAG Wissensdatenbank
        $ragBlock = $this->getRagContext($webappId, $question);
        if ($ragBlock) $parts[] = $ragBlock;

        // 3. Video-Transkripte
        $transcripts = $this->getRelevantTranscripts($webappId, $question);
        if ($transcripts) $parts[] = $transcripts;

        // 4. Kursstruktur
        $courses = $this->getCourseOverview($webappId);
        if ($courses) $parts[] = $courses;

        if (empty($parts)) return '';
        return "\n\n--- INTERNES WISSEN (nutze dies fuer deine Antwort) ---\n" . implode("\n\n", $parts);
    }

    /**
     * Member-Profil: Credits, Kurse, Fortschritt, Level
     */
    private function getMemberProfile(int $webappId, int $userId): string
    {
        $user = $this->db->queryOne(
            "SELECT u.first_name, u.last_name, u.email, u.access_level, u.last_login_at,
                    u.created_at as member_since
             FROM users u WHERE u.id = ?", [$userId]
        );
        if (!$user) return '';

        // Credits
        $credits = $this->db->queryOne(
            "SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]
        );
        $balance = $credits ? (int) $credits->balance : 0;

        // Kurs-Fortschritt
        $progress = $this->db->query(
            "SELECT c.title, c.video_ids,
                    COUNT(cp.id) as started,
                    SUM(CASE WHEN cp.completed = 1 THEN 1 ELSE 0 END) as done
             FROM courses c
             LEFT JOIN course_progress cp ON cp.course_id = c.id AND cp.user_id = ?
             WHERE c.webapp_id = ? AND c.status = 'published'
             GROUP BY c.id HAVING started > 0
             ORDER BY MAX(cp.updated_at) DESC LIMIT 5", [$userId, $webappId]
        );

        $name = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: $user->email;
        $lines = ["## Member-Profil"];
        $lines[] = "Name: {$name}";
        $lines[] = "Level: {$user->access_level}";
        $lines[] = "Credits: {$balance}";
        $lines[] = "Mitglied seit: " . ($user->member_since ? date('d.m.Y', strtotime($user->member_since)) : '?');

        if (!empty($progress)) {
            $lines[] = "\nAktive Kurse:";
            foreach ($progress as $p) {
                $total = count(json_decode($p->video_ids ?? '[]', true) ?: []);
                $pct = $total > 0 ? round(((int) $p->done / $total) * 100) : 0;
                $lines[] = "- {$p->title}: {$p->done}/{$total} Videos ({$pct}%)";
            }
        }

        return implode("\n", $lines);
    }

    /**
     * RAG Wissensdatenbank durchsuchen
     */
    private function getRagContext(int $webappId, string $question): string
    {
        try {
            $rag = new RagService();
            $chunks = $rag->retrieve($webappId, $question);
            if (empty($chunks)) return '';
            return $rag->buildContextBlock($chunks);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Relevante Video-Transkripte per Keyword-Match finden
     */
    private function getRelevantTranscripts(int $webappId, string $question): string
    {
        $courses = $this->db->query(
            "SELECT id, title, video_ids FROM courses WHERE webapp_id = ? AND status = 'published'",
            [$webappId]
        );
        if (empty($courses)) return '';

        // Keywords aus Frage extrahieren (Woerter > 3 Zeichen)
        $words = preg_split('/[\s,.\-!?]+/', mb_strtolower($question));
        $keywords = array_filter($words, fn($w) => mb_strlen($w) > 3);
        if (empty($keywords)) return '';

        $matches = [];
        foreach ($courses as $course) {
            $videos = json_decode($course->video_ids ?? '[]', true) ?: [];
            foreach ($videos as $v) {
                if (!is_array($v) || empty($v['transcript'])) continue;
                $t = mb_strtolower($v['transcript']);
                $score = 0;
                foreach ($keywords as $kw) {
                    $score += mb_substr_count($t, $kw);
                }
                if ($score > 0) {
                    $matches[] = [
                        'course' => $course->title,
                        'video' => $v['title'] ?? 'Unbekannt',
                        'transcript' => $v['transcript'],
                        'score' => $score,
                    ];
                }
            }
        }

        if (empty($matches)) return '';

        // Top 3 nach Score sortieren
        usort($matches, fn($a, $b) => $b['score'] - $a['score']);
        $matches = array_slice($matches, 0, 3);

        $lines = ["## Relevante Video-Inhalte"];
        foreach ($matches as $m) {
            // Max 800 Zeichen pro Transkript-Snippet
            $snippet = mb_substr($m['transcript'], 0, 800);
            if (mb_strlen($m['transcript']) > 800) $snippet .= '...';
            $lines[] = "**{$m['course']} > {$m['video']}:**\n{$snippet}";
        }
        return implode("\n\n", $lines);
    }

    /**
     * Kursstruktur-Uebersicht fuer die KI
     */
    private function getCourseOverview(int $webappId): string
    {
        $courses = $this->db->query(
            "SELECT title, description, access_level, video_ids
             FROM courses WHERE webapp_id = ? AND status = 'published'
             ORDER BY sort_order ASC LIMIT 10", [$webappId]
        );
        if (empty($courses)) return '';

        $lines = ["## Verfuegbare Kurse"];
        foreach ($courses as $c) {
            $vids = json_decode($c->video_ids ?? '[]', true) ?: [];
            $cnt = count($vids);
            $access = $c->access_level === 'free' ? 'Kostenlos' : 'Mitglieder';
            $lines[] = "- **{$c->title}** ({$cnt} Videos, {$access})";
        }
        return implode("\n", $lines);
    }
}
