<?php
/**
 * PushTextPersonalizer v1.2
 * v1.2: LangHelper i18n — Push-Texte in WebApp-Sprache (DE/EN)
 * v1.1: Budget-Limit pro Cron-Run (MAX_CALLS_PER_RUN)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PushTextPersonalizer
{
    private Database $db;
    private const MAX_CALLS_PER_RUN = 200;
    private static int $callCount = 0;
    private static array $keyCache = [];
    private static array $ctxCache = [];

    public function __construct() { $this->db = Database::getInstance(); }
    public static function getCallCount(): int { return self::$callCount; }
    public static function hasBudget(): bool { return self::$callCount < self::MAX_CALLS_PER_RUN; }

    public function personalize(int $wid, int $userId, string $type, string $memberName, string $coachName, array $context = []): ?array
    {
        if (!self::hasBudget()) return null;
        $apiKey = $this->resolveGeminiKey($wid);
        if (!$apiKey) return null;
        $memberContext = $this->buildMemberContext($wid, $userId);
        $prompt = $this->buildPrompt($wid, $type, $memberName, $coachName, $memberContext, $context);
        try { self::$callCount++; $result = $this->callGemini($apiKey, $prompt); if ($result) return $result; } catch (\Throwable $e) { error_log("[PushPersonalizer] Error: " . $e->getMessage()); }
        return null;
    }

    private function buildMemberContext(int $wid, int $userId): string
    {
        $cacheKey = "{$wid}:{$userId}";
        if (isset(self::$ctxCache[$cacheKey])) return self::$ctxCache[$cacheKey];
        $lines = [];
        $completed = $this->db->query("SELECT c.title FROM course_progress cp JOIN courses c ON c.id = cp.course_id WHERE cp.user_id = ? AND c.webapp_id = ? AND cp.completed = 1 ORDER BY cp.completed_at DESC LIMIT 5", [$userId, $wid]);
        if (!empty($completed)) { $lines[] = "Completed courses: " . implode(', ', array_map(fn($r) => $r->title, $completed)); }
        $inProg = $this->db->query("SELECT c.title, ROUND(cp.progress_percent) as pct FROM course_progress cp JOIN courses c ON c.id = cp.course_id WHERE cp.user_id = ? AND c.webapp_id = ? AND cp.completed = 0 AND cp.progress_percent > 5 ORDER BY cp.updated_at DESC LIMIT 3", [$userId, $wid]);
        if (!empty($inProg)) { $lines[] = "In progress: " . implode(', ', array_map(fn($r) => "{$r->title} ({$r->pct}%)", $inProg)); }
        $posts = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]);
        if ($posts && (int)$posts->cnt > 0) $lines[] = "Community posts: " . (int)$posts->cnt;
        $memory = $this->db->query("SELECT key_name, value FROM coach_memory WHERE user_id = ? AND webapp_id = ? ORDER BY updated_at DESC LIMIT 5", [$userId, $wid]);
        if (!empty($memory)) $lines[] = "Known info: " . implode(', ', array_map(fn($r) => "{$r->key_name}: {$r->value}", $memory));
        $result = empty($lines) ? 'No data available.' : implode("\n", $lines);
        if (count(self::$ctxCache) < 500) self::$ctxCache[$cacheKey] = $result;
        return $result;
    }

    /** v1.2: Language-aware prompt */
    private function buildPrompt(int $wid, string $type, string $name, string $coach, string $memberCtx, array $context): string
    {
        $isEn = LangHelper::get($wid) === 'en';

        if ($isEn) {
            $base = "You are {$coach}, a personal coach. Write a push notification for {$name}.\n\nMEMBER CONTEXT:\n{$memberCtx}\n\n";
            $typeInst = match ($type) {
                'course_recommend' => sprintf("TASK: Recommend the course \"%s\". Explain in 1 sentence WHY this course fits based on their progress.", $context['course_title'] ?? ''),
                'course_continue' => sprintf("TASK: Motivate to continue \"%s\" (%d%% done). Personal and concrete.", $context['course_title'] ?? '', $context['progress'] ?? 0),
                'reactivation' => sprintf("TASK: %s hasn't been here for %d days. Warm welcome-back message. Mention what's waiting. No guilt.", $name, $context['days_inactive'] ?? 7),
                default => "TASK: Motivating push notification.",
            };
            $rules = "FORMAT: JSON ONLY:\n{\"title\":\"Max 50 chars\",\"body\":\"Max 120 chars\"}\n\nRULES: casual you/your, use name, no emojis in title, max 1 emoji in body, no advertising.";
        } else {
            $base = "Du bist {$coach}, ein persoenlicher Coach. Schreibe eine Push-Benachrichtigung fuer {$name}.\n\nMEMBER-KONTEXT:\n{$memberCtx}\n\n";
            $typeInst = match ($type) {
                'course_recommend' => sprintf("AUFGABE: Empfiehl den Kurs \"%s\". Erklaere in 1 Satz WARUM dieser Kurs basierend auf dem bisherigen Fortschritt passt.", $context['course_title'] ?? ''),
                'course_continue' => sprintf("AUFGABE: Motiviere weiterzumachen bei \"%s\" (%d%% geschafft). Persoenlich und konkret.", $context['course_title'] ?? '', $context['progress'] ?? 0),
                'reactivation' => sprintf("AUFGABE: {$name} war %d Tage nicht da. Herzliche Rueckkehr-Nachricht. Erwaehne konkret was wartet. Kein Vorwurf.", $context['days_inactive'] ?? 7),
                default => "AUFGABE: Motivierende Push-Nachricht.",
            };
            $rules = "FORMAT: NUR JSON:\n{\"title\":\"Max 50 Zeichen\",\"body\":\"Max 120 Zeichen\"}\n\nREGELN: du/dein, Name nutzen, keine Emojis im Title, max 1 Emoji im Body, keine Werbung.";
        }

        return $base . $typeInst . "\n\n" . $rules;
    }

    private function callGemini(string $apiKey, string $prompt): ?array
    {
        $payload = ['contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]], 'generationConfig' => ['temperature' => 0.8, 'maxOutputTokens' => 100]];
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}";
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 3]);
        $body = curl_exec($ch); $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($httpCode >= 400 || !$body) return null;
        $decoded = json_decode($body, true);
        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!$text) return null;
        $clean = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($text)));
        $parsed = json_decode($clean, true);
        if (!$parsed || empty($parsed['title']) || empty($parsed['body'])) return null;
        $parsed['title'] = mb_substr($parsed['title'], 0, 60);
        $parsed['body'] = mb_substr($parsed['body'], 0, 140);
        return $parsed;
    }

    private function resolveGeminiKey(int $wid): ?string
    {
        if (isset(self::$keyCache[$wid])) return self::$keyCache[$wid] ?: null;
        $key = null;
        try { $row = $this->db->queryOne("SELECT wai.api_key_enc FROM webapp_api_integrations wai JOIN api_providers ap ON ap.id = wai.provider_id WHERE wai.webapp_id = ? AND ap.slug = 'gemini' AND wai.active = 1 LIMIT 1", [$wid]); if ($row && !empty($row->api_key_enc)) $key = EncryptionService::getInstance()->decryptSafe($row->api_key_enc); } catch (\Throwable $e) {}
        if (!$key) $key = getenv('GEMINI_API_KEY') ?: null;
        self::$keyCache[$wid] = $key ?? '';
        return $key;
    }
}
