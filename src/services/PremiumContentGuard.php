<?php
/**
 * glulando.de — PremiumContentGuard v1.0
 * Qualitaets-Gate fuer Paid Spaces:
 *   1) Regel-Check (Laenge, Substanz, Spam)
 *   2) KI-Bewertung (Mehrwert-Score 1-10 + Feedback)
 *   3) Admin-Freigabe-Queue (optional)
 *
 * Gibt Result-Objekt zurueck: {pass, score, feedback, moderation_status}
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class PremiumContentGuard
{
    private Database $db;
    private const MIN_DEFAULT_CHARS = 80;
    private const QUALITY_THRESHOLD = 5; // Score 1-10, ab 5 = OK

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Prueft ob ein Post die Qualitaetsanforderungen des Spaces erfuellt.
     * @return array{pass:bool, score:?int, feedback:?string, moderation_status:string}
     */
    public function check(int $webappId, ?int $spaceId, string $content, ?string $mediaUrl = null): array
    {
        // Kein Space oder kein Paid Space → immer durchlassen
        if (!$spaceId) return self::pass();
        $space = $this->db->queryOne(
            "SELECT access_type, quality_min_chars, quality_ai_check, quality_admin_approval, name, description
             FROM community_spaces WHERE id = ? AND webapp_id = ?",
            [$spaceId, $webappId]
        );
        if (!$space || !in_array($space->access_type, ['paid', 'credits'])) return self::pass();

        // Admins/Coaches duerfen immer posten
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) {
            $role = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
            if ($role && in_array($role->role, ['admin', 'superadmin'])) return self::pass();
        }

        // ═══ Stufe 1: Regel-Check ═══
        $minChars = (int)$space->quality_min_chars ?: self::MIN_DEFAULT_CHARS;
        $contentLen = mb_strlen(trim($content));

        if ($contentLen < $minChars && !$mediaUrl) {
            return self::fail(null,
                "Dein Beitrag ist zu kurz ({$contentLen}/{$minChars} Zeichen). "
                . "In diesem Premium-Space erwarten wir ausfuehrlichere Beitraege mit echtem Mehrwert."
            );
        }

        // Substanz-Check: Keine reinen Emoji/Einzeiler
        $stripped = preg_replace('/[\x{1F600}-\x{1F9FF}]/u', '', $content);
        $stripped = preg_replace('/\s+/', ' ', trim($stripped));
        $wordCount = str_word_count($stripped);
        if ($wordCount < 5 && !$mediaUrl) {
            return self::fail(null,
                "Bitte schreibe einen ausfuehrlicheren Beitrag. "
                . "Teile dein Wissen, eine Erfahrung oder eine konkrete Frage — das hilft allen im Space."
            );
        }

        // Spam/Low-Value Patterns
        if (preg_match('/^(hey|hi|hallo|cool|nice|top|wow|danke|super|mega)\s*[.!?]?\s*$/i', trim($content))) {
            return self::fail(null,
                "Einzeiler wie diese passen besser als Kommentar. "
                . "Fuer einen eigenen Post im Premium-Space braucht es mehr Substanz."
            );
        }

        // ═══ Stufe 2: KI-Bewertung (wenn aktiviert) ═══
        $score = null;
        $feedback = null;
        if ($space->quality_ai_check) {
            $aiResult = $this->aiQualityCheck($content, $space->name, $space->description ?? '');
            $score = $aiResult['score'] ?? null;
            $feedback = $aiResult['feedback'] ?? null;

            if ($score !== null && $score < self::QUALITY_THRESHOLD) {
                return self::fail($score,
                    $feedback ?: "Dein Beitrag hat noch Verbesserungspotenzial (Score: {$score}/10). "
                    . "Versuche konkreter zu werden oder teile eine persoenliche Erfahrung."
                );
            }
        }

        // ═══ Stufe 3: Admin-Freigabe ═══
        if ($space->quality_admin_approval) {
            return [
                'pass' => true,
                'score' => $score,
                'feedback' => 'Dein Beitrag wird vom Coach geprueft und zeitnah freigeschaltet.',
                'moderation_status' => 'pending',
            ];
        }

        return self::pass($score);
    }

    private function aiQualityCheck(string $content, string $spaceName, string $spaceDesc): array
    {
        try {
            $ai = new AiService();
            $sys = "Du bewertest die Qualitaet eines Community-Beitrags fuer den Premium-Space \"{$spaceName}\".\n"
                . ($spaceDesc ? "Space-Thema: {$spaceDesc}\n" : '')
                . "Bewerte nach: Relevanz zum Thema, Mehrwert fuer andere, Konkretheit, Tiefe.\n"
                . "Antworte NUR mit JSON: {\"score\": 1-10, \"feedback\": \"Ein Satz Verbesserungsvorschlag\"}\n"
                . "Score 7-10: Sehr wertvoll. Score 5-6: OK. Score 1-4: Zu wenig Mehrwert.";

            $result = $ai->chat($sys, [['role' => 'user', 'content' => $content]], '', 0, 0.3, 100);
            $text = trim($result['content'] ?? '');
            $text = preg_replace('/```json\s*|\s*```/', '', $text);
            $data = json_decode($text, true);

            if (isset($data['score'])) {
                return [
                    'score' => max(1, min(10, (int)$data['score'])),
                    'feedback' => $data['feedback'] ?? null,
                ];
            }
        } catch (\Throwable $e) {
            error_log("[PremiumContentGuard] AI check failed: " . $e->getMessage());
        }
        // Bei AI-Fehler: durchlassen
        return ['score' => null, 'feedback' => null];
    }

    private static function pass(?int $score = null): array
    {
        return ['pass' => true, 'score' => $score, 'feedback' => null, 'moderation_status' => 'approved'];
    }

    private static function fail(?int $score, string $feedback): array
    {
        return ['pass' => false, 'score' => $score, 'feedback' => $feedback, 'moderation_status' => 'rejected'];
    }
}
