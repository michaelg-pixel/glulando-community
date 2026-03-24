<?php
/**
 * PushTextPersonalizer v1.1
 * Generiert persoenliche Push-Texte via Gemini Flash.
 *
 * v1.1: Budget-Limit pro Cron-Run (MAX_CALLS_PER_RUN).
 *       Bei 500k Members: max 200 KI-Calls/Run = ~100s, Rest Fallback.
 * v1.0: Initial.
 *
 * Wird NUR fuer 2 Faelle genutzt:
 *   1. Kurs-Empfehlungen (course_new, course_continue)
 *   2. Reactivation (inactive 7d+)
 *
 * Kosten bei 200 Calls: ~$0.007/Run = quasi kostenlos.
 * Fallback: statisches Template wenn Budget oder API fehlschlaegt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PushTextPersonalizer
{
    private Database $db;

    /**
     * Max KI-Calls pro Cron-Run (global, alle WebApps zusammen).
     * 200 × 0.5s = 100s — akzeptabel fuer Cron.
     * Rest bekommt statisches Template (kein Qualitaetsverlust).
     */
    private const MAX_CALLS_PER_RUN = 200;

    /** Globaler Call-Counter (lebt pro PHP-Prozess = pro Cron-Run) */
    private static int $callCount = 0;

    /** Gecachter Gemini-Key pro WebApp (verhindert wiederholte DB-Lookups) */
    private static array $keyCache = [];

    /** Gecachter Member-Kontext (verhindert doppelte Queries im selben Run) */
    private static array $ctxCache = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Wie viele KI-Calls wurden in diesem Run gemacht?
     */
    public static function getCallCount(): int
    {
        return self::$callCount;
    }

    /**
     * Budget noch verfuegbar?
     */
    public static function hasBudget(): bool
    {
        return self::$callCount < self::MAX_CALLS_PER_RUN;
    }

    /**
     * Generiert personalisierten Push-Text.
     * Gibt ['title' => ..., 'body' => ...] zurueck.
     * Bei Fehler oder Budget-Limit: null → Caller nutzt Template.
     */
    public function personalize(
        int    $wid,
        int    $userId,
        string $type,
        string $memberName,
        string $coachName,
        array  $context = []
    ): ?array {
        // Budget-Check
        if (!self::hasBudget()) return null;

        $apiKey = $this->resolveGeminiKey($wid);
        if (!$apiKey) return null;

        $memberContext = $this->buildMemberContext($wid, $userId);
        $prompt = $this->buildPrompt(
            $type, $memberName, $coachName, $memberContext, $context
        );

        try {
            self::$callCount++;
            $result = $this->callGemini($apiKey, $prompt);
            if ($result) return $result;
        } catch (\Throwable $e) {
            error_log("[PushPersonalizer] Error: " . $e->getMessage());
        }

        return null;
    }

    private function buildMemberContext(int $wid, int $userId): string
    {
        // Cache-Check
        $cacheKey = "{$wid}:{$userId}";
        if (isset(self::$ctxCache[$cacheKey])) {
            return self::$ctxCache[$cacheKey];
        }

        $lines = [];

        $completed = $this->db->query(
            "SELECT c.title FROM course_progress cp
             JOIN courses c ON c.id = cp.course_id
             WHERE cp.user_id = ? AND c.webapp_id = ? AND cp.completed = 1
             ORDER BY cp.completed_at DESC LIMIT 5",
            [$userId, $wid]
        );
        if (!empty($completed)) {
            $titles = array_map(fn($r) => $r->title, $completed);
            $lines[] = "Abgeschlossene Kurse: " . implode(', ', $titles);
        }

        $inProg = $this->db->query(
            "SELECT c.title, ROUND(cp.progress_percent) as pct
             FROM course_progress cp
             JOIN courses c ON c.id = cp.course_id
             WHERE cp.user_id = ? AND c.webapp_id = ? AND cp.completed = 0
               AND cp.progress_percent > 5
             ORDER BY cp.updated_at DESC LIMIT 3",
            [$userId, $wid]
        );
        if (!empty($inProg)) {
            $parts = array_map(fn($r) => "{$r->title} ({$r->pct}%)", $inProg);
            $lines[] = "Laufende Kurse: " . implode(', ', $parts);
        }

        $posts = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM posts
             WHERE user_id = ? AND webapp_id = ?",
            [$userId, $wid]
        );
        if ($posts && (int)$posts->cnt > 0) {
            $lines[] = "Community-Posts: " . (int)$posts->cnt;
        }

        $memory = $this->db->query(
            "SELECT key_name, value FROM coach_memory
             WHERE user_id = ? AND webapp_id = ?
             ORDER BY updated_at DESC LIMIT 5",
            [$userId, $wid]
        );
        if (!empty($memory)) {
            $parts = array_map(fn($r) => "{$r->key_name}: {$r->value}", $memory);
            $lines[] = "Bekannte Infos: " . implode(', ', $parts);
        }

        $result = empty($lines)
            ? 'Keine Daten vorhanden.'
            : implode("\n", $lines);

        // Cache speichern (max 500 Eintraege um RAM zu schonen)
        if (count(self::$ctxCache) < 500) {
            self::$ctxCache[$cacheKey] = $result;
        }

        return $result;
    }

    private function buildPrompt(
        string $type, string $name, string $coach,
        string $memberCtx, array $context
    ): string {
        $base = "Du bist {$coach}, ein persoenlicher Coach. "
            . "Schreibe eine Push-Benachrichtigung fuer {$name}.\n\n"
            . "MEMBER-KONTEXT:\n{$memberCtx}\n\n";

        $typeInst = match ($type) {
            'course_recommend' => sprintf(
                "AUFGABE: Empfiehl den Kurs \"%s\". Erklaere in 1 Satz "
                . "WARUM dieser Kurs basierend auf dem bisherigen Fortschritt "
                . "passt. Beziehe dich auf abgeschlossene Kurse.",
                $context['course_title'] ?? ''
            ),
            'course_continue' => sprintf(
                "AUFGABE: Motiviere weiterzumachen bei \"%s\" (%d%% geschafft). "
                . "Persoenlich und konkret.",
                $context['course_title'] ?? '',
                $context['progress'] ?? 0
            ),
            'reactivation' => sprintf(
                "AUFGABE: {$name} war %d Tage nicht da. Herzliche "
                . "Rueckkehr-Nachricht. Erwaehne konkret was wartet. "
                . "Kein Vorwurf.",
                $context['days_inactive'] ?? 7
            ),
            default => "AUFGABE: Motivierende Push-Nachricht.",
        };

        return $base . $typeInst . "\n\n"
            . "FORMAT: NUR JSON:\n"
            . "{\"title\":\"Max 50 Zeichen\","
            . "\"body\":\"Max 120 Zeichen\"}\n\n"
            . "REGELN: du/dein, Name nutzen, keine Emojis im Title, "
            . "max 1 Emoji im Body, keine Werbung.";
    }

    private function callGemini(string $apiKey, string $prompt): ?array
    {
        $payload = [
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => $prompt]],
            ]],
            'generationConfig' => [
                'temperature' => 0.8,
                'maxOutputTokens' => 100,
            ],
        ];

        $url = "https://generativelanguage.googleapis.com/v1beta/models/"
            . "gemini-2.0-flash:generateContent?key={$apiKey}";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);

        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode >= 400 || !$body) return null;

        $decoded = json_decode($body, true);
        $text = $decoded['candidates'][0]['content']['parts'][0]['text']
            ?? null;
        if (!$text) return null;

        $clean = preg_replace('/^```(?:json)?\s*/m', '',
            preg_replace('/\s*```$/m', '', trim($text)));
        $parsed = json_decode($clean, true);

        if (!$parsed || empty($parsed['title']) || empty($parsed['body'])) {
            return null;
        }

        $parsed['title'] = mb_substr($parsed['title'], 0, 60);
        $parsed['body']  = mb_substr($parsed['body'], 0, 140);

        return $parsed;
    }

    private function resolveGeminiKey(int $wid): ?string
    {
        // Key-Cache pro WebApp
        if (isset(self::$keyCache[$wid])) {
            return self::$keyCache[$wid] ?: null;
        }

        $key = null;
        try {
            $row = $this->db->queryOne(
                "SELECT wai.api_key_enc
                 FROM webapp_api_integrations wai
                 JOIN api_providers ap ON ap.id = wai.provider_id
                 WHERE wai.webapp_id = ? AND ap.slug = 'gemini'
                   AND wai.active = 1 LIMIT 1",
                [$wid]
            );
            if ($row && !empty($row->api_key_enc)) {
                $key = EncryptionService::getInstance()
                    ->decryptSafe($row->api_key_enc);
            }
        } catch (\Throwable $e) {}

        if (!$key) {
            $key = getenv('GEMINI_API_KEY') ?: null;
        }

        self::$keyCache[$wid] = $key ?? '';
        return $key;
    }
}
