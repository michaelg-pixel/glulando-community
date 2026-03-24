<?php
/**
 * PushTextPersonalizer v1.0
 * Generiert persoenliche Push-Texte via Gemini Flash.
 *
 * Wird NUR fuer 2 Faelle genutzt:
 *   1. Kurs-Empfehlungen (course_new, course_continue)
 *   2. Reactivation (inactive 7d+)
 *
 * 1 Gemini-Flash-Call pro Push = ~0.003 EUR.
 * Fallback: statisches Template wenn API fehlschlaegt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PushTextPersonalizer
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Generiert personalisierten Push-Text.
     * Gibt ['title' => ..., 'body' => ...] zurueck.
     * Bei Fehler: null (Caller nutzt statisches Template).
     */
    public function personalize(
        int    $wid,
        int    $userId,
        string $type,
        string $memberName,
        string $coachName,
        array  $context = []
    ): ?array {
        $apiKey = $this->resolveGeminiKey($wid);
        if (!$apiKey) return null;

        $memberContext = $this->buildMemberContext($wid, $userId);
        $prompt = $this->buildPrompt(
            $type, $memberName, $coachName, $memberContext, $context
        );

        try {
            $result = $this->callGemini($apiKey, $prompt);
            if ($result) return $result;
        } catch (\Throwable $e) {
            error_log("[PushPersonalizer] Error: " . $e->getMessage());
        }

        return null;
    }

    private function buildMemberContext(int $wid, int $userId): string
    {
        $lines = [];

        // Abgeschlossene Kurse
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

        // Laufende Kurse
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

        // Letzte Community-Aktivitaet
        $posts = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM posts
             WHERE user_id = ? AND webapp_id = ?",
            [$userId, $wid]
        );
        if ($posts && (int)$posts->cnt > 0) {
            $lines[] = "Community-Posts: " . (int)$posts->cnt;
        }

        // Letzte Chat-Themen (Coach-Memory)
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

        return empty($lines) ? 'Keine Daten vorhanden.' : implode("\n", $lines);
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
                . "passt. Beziehe dich auf abgeschlossene Kurse oder Interessen.",
                $context['course_title'] ?? ''
            ),
            'course_continue' => sprintf(
                "AUFGABE: Motiviere weiterzumachen bei \"%s\" (%d%% geschafft). "
                . "Erwaehne was als naechstes kommt oder warum sich das "
                . "Abschliessen lohnt. Persoenlich und konkret.",
                $context['course_title'] ?? '',
                $context['progress'] ?? 0
            ),
            'reactivation' => sprintf(
                "AUFGABE: {$name} war %d Tage nicht da. Schreibe eine "
                . "herzliche Rueckkehr-Nachricht. Erwaehne konkret was "
                . "auf ihn/sie wartet (offene Kurse, neue Inhalte). "
                . "Kein Vorwurf, nur Motivation.",
                $context['days_inactive'] ?? 7
            ),
            default => "AUFGABE: Schreibe eine motivierende Push-Nachricht.",
        };

        return $base . $typeInst . "\n\n"
            . "FORMAT: Antworte NUR mit JSON, kein Markdown:\n"
            . "{\"title\":\"Max 50 Zeichen, knackig\","
            . "\"body\":\"Max 120 Zeichen, persoenlich und motivierend\"}\n\n"
            . "REGELN:\n"
            . "- Sprich mit du/dein\n"
            . "- Nutze den Namen {$name}\n"
            . "- Keine Emojis im Title, max 1 im Body\n"
            . "- KEINE Werbung, kein Verkauf\n"
            . "- Wie ein Coach der sich wirklich kuemmert";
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
                'maxOutputTokens' => 150,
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
            CURLOPT_TIMEOUT        => 10,
        ]);

        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode >= 400 || !$body) return null;

        $decoded = json_decode($body, true);
        $text = $decoded['candidates'][0]['content']['parts'][0]['text']
            ?? null;
        if (!$text) return null;

        // JSON aus Antwort extrahieren (Gemini liefert manchmal Backticks)
        $clean = preg_replace('/^```(?:json)?\s*/m', '',
            preg_replace('/\s*```$/m', '', trim($text)));
        $parsed = json_decode($clean, true);

        if (!$parsed || empty($parsed['title']) || empty($parsed['body'])) {
            return null;
        }

        // Laenge-Limits erzwingen
        $parsed['title'] = mb_substr($parsed['title'], 0, 60);
        $parsed['body']  = mb_substr($parsed['body'], 0, 140);

        return $parsed;
    }

    private function resolveGeminiKey(int $wid): ?string
    {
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
                return EncryptionService::getInstance()
                    ->decryptSafe($row->api_key_enc);
            }
        } catch (\Throwable $e) {}

        return getenv('GEMINI_API_KEY') ?: null;
    }
}
