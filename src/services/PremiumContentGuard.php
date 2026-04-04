<?php
/**
 * glulando.de — PremiumContentGuard v1.1
 * v1.1: In Paid Spaces darf NUR der Admin/Coach posten — Members koennen nur kommentieren
 * v1.0: Qualitaets-Gate (Regeln + KI + Moderation)
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class PremiumContentGuard
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * @return array{pass:bool, score:?int, feedback:?string, moderation_status:string}
     */
    public function check(int $webappId, ?int $spaceId, string $content, ?string $mediaUrl = null): array
    {
        if (!$spaceId) return self::pass();
        $space = $this->db->queryOne(
            "SELECT access_type, quality_min_chars, quality_ai_check, quality_admin_approval, name, description
             FROM community_spaces WHERE id = ? AND webapp_id = ?",
            [$spaceId, $webappId]
        );
        if (!$space) return self::pass();

        // Kein Paid Space → nur Quality-Gate fuer Credits/andere
        $isPaid = in_array($space->access_type, ['paid', 'credits']);

        // Admins duerfen IMMER posten
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) {
            $role = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
            if ($role && in_array($role->role, ['admin', 'superadmin'])) return self::pass();
        }

        // v1.1: In Paid Spaces duerfen NUR Admins posten — Members nur kommentieren
        if ($isPaid) {
            return self::fail(null,
                "In Premium-Spaces postet nur dein Coach exklusive Inhalte. "
                . "Du kannst Beitraege kommentieren und Fragen stellen — "
                . "der Coach und die Community antworten dir!"
            );
        }

        // Ab hier: Nur noch Free/Drip/Invite Spaces mit Quality-Settings
        if ($space->access_type === 'free') return self::pass();

        // ═══ Stufe 1: Regel-Check ═══
        $minChars = (int)$space->quality_min_chars ?: 80;
        $contentLen = mb_strlen(trim($content));
        if ($contentLen < $minChars && !$mediaUrl) {
            return self::fail(null, "Dein Beitrag ist zu kurz ({$contentLen}/{$minChars} Zeichen).");
        }

        $stripped = preg_replace('/[\x{1F600}-\x{1F9FF}]/u', '', $content);
        $stripped = preg_replace('/\s+/', ' ', trim($stripped));
        if (str_word_count($stripped) < 5 && !$mediaUrl) {
            return self::fail(null, "Bitte schreibe einen ausfuehrlicheren Beitrag.");
        }

        if (preg_match('/^(hey|hi|hallo|cool|nice|top|wow|danke|super|mega)\s*[.!?]?\s*$/i', trim($content))) {
            return self::fail(null, "Einzeiler passen besser als Kommentar.");
        }

        // ═══ Stufe 2: KI-Bewertung ═══
        $score = null;
        if ($space->quality_ai_check) {
            $aiResult = $this->aiQualityCheck($content, $space->name, $space->description ?? '');
            $score = $aiResult['score'] ?? null;
            if ($score !== null && $score < 5) {
                return self::fail($score, $aiResult['feedback'] ?? "Dein Beitrag hat noch Verbesserungspotenzial (Score: {$score}/10).");
            }
        }

        // ═══ Stufe 3: Admin-Freigabe ═══
        if ($space->quality_admin_approval) {
            return ['pass' => true, 'score' => $score, 'feedback' => 'Wird geprueft.', 'moderation_status' => 'pending'];
        }

        return self::pass($score);
    }

    /** Prueft ob ein User in einem Space posten darf */
    public function canPost(int $webappId, int $spaceId, int $userId): bool
    {
        $space = $this->db->queryOne("SELECT access_type FROM community_spaces WHERE id = ? AND webapp_id = ?", [$spaceId, $webappId]);
        if (!$space) return true;
        if (!in_array($space->access_type, ['paid', 'credits'])) return true;
        $role = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$userId]);
        return $role && in_array($role->role, ['admin', 'superadmin']);
    }

    private function aiQualityCheck(string $content, string $spaceName, string $spaceDesc): array
    {
        try {
            $ai = new AiService();
            $sys = "Du bewertest die Qualitaet eines Community-Beitrags fuer den Space \"{$spaceName}\".\n"
                . ($spaceDesc ? "Thema: {$spaceDesc}\n" : '')
                . "Antworte NUR mit JSON: {\"score\": 1-10, \"feedback\": \"Verbesserungsvorschlag\"}";
            $result = $ai->chat($sys, [['role' => 'user', 'content' => $content]], '', 0, 0.3, 100);
            $text = preg_replace('/```json\s*|\s*```/', '', trim($result['content'] ?? ''));
            $data = json_decode($text, true);
            if (isset($data['score'])) return ['score' => max(1, min(10, (int)$data['score'])), 'feedback' => $data['feedback'] ?? null];
        } catch (\Throwable $e) { error_log("[ContentGuard] AI: " . $e->getMessage()); }
        return ['score' => null, 'feedback' => null];
    }

    private static function pass(?int $score = null): array
    { return ['pass' => true, 'score' => $score, 'feedback' => null, 'moderation_status' => 'approved']; }

    private static function fail(?int $score, string $feedback): array
    { return ['pass' => false, 'score' => $score, 'feedback' => $feedback, 'moderation_status' => 'rejected']; }
}
