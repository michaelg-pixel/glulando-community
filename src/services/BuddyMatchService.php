<?php
/**
 * glulando.de — Buddy Match Service v1.0
 * Verbindet Members mit aehnlichen Fragen/Zielen.
 *
 * Match-Kriterien:
 *   1. Gleiches Kurs-Kapitel (+-1)
 *   2. Aehnliche Fragen gestellt (Chat-Keywords)
 *   3. Aehnliches Ziel (aus Onboarding/Intent)
 *   4. Beide aktiv in letzten 7 Tagen
 *   5. Noch nicht gematched
 *
 * Bubble-to-Bubble: Member A fragt → Bubble erkennt dass
 * Member B das Problem geloest hat → schlaegt Verbindung vor.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class BuddyMatchService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Findet den besten Buddy fuer einen Member basierend auf einer Frage.
     * Returnt null wenn kein passender Match.
     */
    public function findMatch(int $wid, int $userId, string $question): ?array
    {
        // Bereits vorhandene aktive Matches pruefen
        $recentMatch = $this->db->queryOne(
            "SELECT id FROM buddy_matches WHERE webapp_id = ? AND (user_a_id = ? OR user_b_id = ?) AND status = 'suggested' AND suggested_at > DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$wid, $userId, $userId]
        );
        if ($recentMatch) return null; // Nicht zu oft vorschlagen

        // Keywords aus der Frage extrahieren
        $keywords = $this->extractKeywords($question);
        if (empty($keywords)) return null;

        // Kandidaten: aktive Members mit aehnlichen Chat-Themen
        $candidates = $this->findCandidates($wid, $userId, $keywords);
        if (empty($candidates)) return null;

        // Besten Match scoren
        $best = null;
        $bestScore = 0;

        foreach ($candidates as $candidate) {
            $score = $this->calculateScore($wid, $userId, $candidate->id, $keywords);
            if ($score > $bestScore && $score >= 0.5) {
                $bestScore = $score;
                $best = $candidate;
            }
        }

        if (!$best) return null;

        // Match speichern
        $matchId = $this->db->insert(
            "INSERT INTO buddy_matches (webapp_id, user_a_id, user_b_id, match_reason, match_score) VALUES (?, ?, ?, ?, ?)",
            [$wid, $userId, $best->id, mb_substr($question, 0, 200), round($bestScore, 2)]
        );

        return [
            'match_id' => $matchId,
            'buddy_id' => (int)$best->id,
            'buddy_name' => $best->first_name ?: $best->name,
            'score' => round($bestScore, 2),
            'reason' => $this->buildMatchReason($best, $keywords),
        ];
    }

    /**
     * Prompt-Block fuer die Bubble wenn ein Match gefunden wurde.
     */
    public function getMatchPromptBlock(array $match): string
    {
        return "BUDDY-MATCH GEFUNDEN:\n"
            . "Es gibt ein Community-Mitglied das bei einem aehnlichen Thema helfen kann: {$match['buddy_name']}.\n"
            . "Schlage dem User vor sich mit {$match['buddy_name']} auszutauschen.\n"
            . "Formuliere: \"{$match['buddy_name']} hatte ein aehnliches Thema und kann dir bestimmt helfen. Soll ich euch verbinden?\"\n"
            . "Wenn der User nein sagt: beantworte die Frage selbst (1 Credit).\n"
            . "HINWEIS: Buddy-Vorschlag spart Credits und staerkt die Community.";
    }

    /**
     * Pending Buddy-Vorschlaege fuer einen User.
     */
    public function getPendingSuggestions(int $wid, int $userId): array
    {
        return $this->db->query(
            "SELECT bm.id, bm.match_reason, bm.match_score, bm.suggested_at,
                    CASE WHEN bm.user_a_id = ? THEN bm.user_b_id ELSE bm.user_a_id END as buddy_id,
                    u.first_name as buddy_first_name, u.name as buddy_name, u.avatar_url as buddy_avatar
             FROM buddy_matches bm
             JOIN users u ON u.id = CASE WHEN bm.user_a_id = ? THEN bm.user_b_id ELSE bm.user_a_id END
             WHERE bm.webapp_id = ? AND (bm.user_a_id = ? OR bm.user_b_id = ?)
             AND bm.status = 'suggested' AND bm.suggested_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY bm.suggested_at DESC LIMIT 3",
            [$userId, $userId, $wid, $userId, $userId]
        );
    }

    /**
     * Match akzeptieren/ablehnen.
     */
    public function respond(int $matchId, int $userId, string $response): bool
    {
        if (!in_array($response, ['accepted', 'rejected'])) return false;

        $match = $this->db->queryOne(
            "SELECT id FROM buddy_matches WHERE id = ? AND (user_a_id = ? OR user_b_id = ?) AND status = 'suggested'",
            [$matchId, $userId, $userId]
        );
        if (!$match) return false;

        $this->db->execute(
            "UPDATE buddy_matches SET status = ?, responded_at = NOW() WHERE id = ?",
            [$response, $matchId]
        );
        return true;
    }

    /** Keywords aus einer Frage extrahieren */
    private function extractKeywords(string $text): array
    {
        $lower = mb_strtolower($text);
        // Stoppwoerter entfernen
        $stops = ['ich','du','er','sie','es','wir','ihr','mein','dein','sein','das','die','der','den','dem','ein','eine','und','oder','aber','wie','was','wann','wo','kann','muss','soll','will','habe','hat','bin','ist','nicht','noch','schon','auch','nur','mit','von','fuer','auf','in','an','zu','bei','nach','aus','um'];
        $words = preg_split('/[\s,;.!?]+/', $lower);
        $keywords = array_filter($words, fn($w) => mb_strlen($w) > 3 && !in_array($w, $stops));
        return array_values(array_unique(array_slice($keywords, 0, 8)));
    }

    /** Kandidaten finden die aehnliche Themen besprochen haben */
    private function findCandidates(int $wid, int $userId, array $keywords): array
    {
        if (empty($keywords)) return [];

        // LIKE-Bedingungen bauen (max 5 Keywords)
        $likes = [];
        $params = [$wid, $userId, $wid];
        foreach (array_slice($keywords, 0, 5) as $kw) {
            $likes[] = "cm.content LIKE ?";
            $params[] = '%' . $kw . '%';
        }
        $likeStr = implode(' OR ', $likes);

        return $this->db->query(
            "SELECT DISTINCT u.id, u.first_name, u.name, u.avatar_url
             FROM chat_messages cm
             JOIN users u ON u.id = cm.user_id
             WHERE cm.webapp_id = ? AND cm.user_id != ? AND cm.role = 'user'
             AND u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
             AND u.role IN ('free','member') AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             AND ({$likeStr})
             AND cm.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             LIMIT 10",
            $params
        );
    }

    /** Match-Score berechnen */
    private function calculateScore(int $wid, int $userId, int $candidateId, array $keywords): float
    {
        $score = 0.3; // Base

        // 1. Gleiches Kurs-Kapitel?
        $userCourse = $this->db->queryOne("SELECT course_id FROM course_progress WHERE user_id = ? ORDER BY updated_at DESC LIMIT 1", [$userId]);
        $candCourse = $this->db->queryOne("SELECT course_id FROM course_progress WHERE user_id = ? ORDER BY updated_at DESC LIMIT 1", [$candidateId]);
        if ($userCourse && $candCourse && $userCourse->course_id === $candCourse->course_id) {
            $score += 0.25;
        }

        // 2. Aehnliches Ziel?
        $userIntent = $this->db->queryOne("SELECT niche FROM user_intent_profiles WHERE user_id = ?", [$userId]);
        $candIntent = $this->db->queryOne("SELECT niche FROM user_intent_profiles WHERE user_id = ?", [$candidateId]);
        if ($userIntent && $candIntent && !empty($userIntent->niche) && !empty($candIntent->niche)) {
            if (mb_strtolower($userIntent->niche) === mb_strtolower($candIntent->niche)) {
                $score += 0.3;
            }
        }

        // 3. Keyword-Overlap in Chat-History
        $candMsgs = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM chat_messages WHERE user_id = ? AND webapp_id = ? AND role = 'user' AND created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)",
            [$candidateId, $wid]
        );
        if (($candMsgs->cnt ?? 0) >= 3) $score += 0.15; // Aktiver User

        return min(1.0, $score);
    }

    /** Match-Reason Text bauen */
    private function buildMatchReason(object $buddy, array $keywords): string
    {
        $name = $buddy->first_name ?: $buddy->name;
        $topic = !empty($keywords) ? implode(', ', array_slice($keywords, 0, 3)) : 'aehnliches Thema';
        return "{$name} hatte ein aehnliches Thema ({$topic}) und kann dir helfen.";
    }
}
