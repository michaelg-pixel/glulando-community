<?php
/**
 * glulando.de — AI Premium Controller
 * Premium-KI-Antworten via ai_premium_credits-Voucher.
 *
 * Pro Frage: 1 Credit verbraucht. Antwort kommt mit:
 *  - Hochwertigerem Modell (Claude Sonnet 4.5 statt Haiku)
 *  - 3000 Tokens (statt 1500)
 *  - Premium-System-Prompt: detailliert, strukturiert, mit Reasoning
 *
 * Endpoints:
 *  GET   /api/v1/ai/premium-status   — verbleibende Credits
 *  POST  /api/v1/ai/premium-ask      — Frage stellen, Antwort erhalten
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class AiPremiumController
{
    private Database $db;
    private const PREMIUM_MODEL = 'claude-sonnet-4-5';
    private const PREMIUM_MAX_TOKENS = 3000;
    private const MAX_QUESTION_LENGTH = 2000;

    public function __construct() { $this->db = Database::getInstance(); }

    public function status(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $credits = $this->getRemainingCredits((int)$user->sub, (int)$webapp->id);
        Response::success(['credits' => $credits]);
    }

    public function ask(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $input = $this->json();
        $question = trim((string)($input['question'] ?? ''));
        if ($question === '') Response::error('Frage darf nicht leer sein.', 422);
        if (mb_strlen($question) > self::MAX_QUESTION_LENGTH) Response::error('Max ' . self::MAX_QUESTION_LENGTH . ' Zeichen.', 422);

        // Aeltesten Voucher mit verbleibenden Credits finden
        $voucher = $this->db->queryOne(
            "SELECT id, meta FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'ai_premium_credits'
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at ASC LIMIT 1",
            [$user->sub, $webapp->id]
        );
        if (!$voucher) Response::error('Keine Premium-Credits verfuegbar.', 422);

        $meta = is_string($voucher->meta) ? (json_decode($voucher->meta, true) ?: []) : ($voucher->meta ?: []);
        $remaining = isset($meta['credits']) ? (int)$meta['credits'] : 0;
        if ($remaining <= 0) Response::error('Keine Credits mehr in diesem Voucher.', 422);

        // Premium-System-Prompt
        $systemPrompt = "Du bist ein erfahrener Coach in der Community. Beantworte die Frage des Members ausfuehrlich, "
                      . "strukturiert und mit konkreten Schritten. Nutze diese Struktur:\n\n"
                      . "1. **Kern-Antwort** (2-3 Saetze, direkt auf den Punkt)\n"
                      . "2. **Hintergrund / Reasoning** (warum das so ist)\n"
                      . "3. **Konkrete Schritte** (3-5 nummerierte Punkte)\n"
                      . "4. **Haeufige Fallen** (was Member oft falsch machen)\n"
                      . "5. **Naechste Schritte** (was als naechstes zu tun ist)\n\n"
                      . "Antworte auf Deutsch. Sei direkt, praktisch und ohne Marketing-Floskeln.";

        $messages = [['role' => 'user', 'content' => $question]];

        try {
            $ai = new AiService();
            $result = $ai->chat($systemPrompt, $messages, self::PREMIUM_MODEL, (int)$webapp->id, 0.65, self::PREMIUM_MAX_TOKENS);
        } catch (\Throwable $e) {
            error_log('[AiPremium] AI failed: ' . $e->getMessage());
            Response::error('KI-Service voruebergehend nicht verfuegbar. Versuch es spaeter erneut.', 503);
        }

        // Credit dekrementieren
        $newRemaining = max(0, $remaining - 1);
        $meta['credits'] = $newRemaining;
        $meta['last_used_at'] = date('c');
        $consumedClause = $newRemaining <= 0 ? ', consumed_at = NOW()' : '';
        $this->db->execute(
            "UPDATE user_perks SET meta = ? {$consumedClause} WHERE id = ?",
            [json_encode($meta), $voucher->id]
        );

        // Optional: in chat_messages persistieren
        try {
            $ai->saveMessage((int)$webapp->id, (int)$user->sub, 'premium_ai', 'user', $question, 0, self::PREMIUM_MODEL);
            $ai->saveMessage((int)$webapp->id, (int)$user->sub, 'premium_ai', 'assistant', $result['content'], (int)($result['tokens_used'] ?? 0), $result['model'] ?? self::PREMIUM_MODEL);
        } catch (\Throwable $e) {}

        Response::success([
            'answer'              => $result['content'],
            'model'               => $result['model'] ?? self::PREMIUM_MODEL,
            'credits_remaining'   => $newRemaining,
            'tokens_used'         => (int)($result['tokens_used'] ?? 0),
        ]);
    }

    private function getRemainingCredits(int $userId, int $webappId): int
    {
        $rows = $this->db->query(
            "SELECT meta FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'ai_premium_credits'
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())",
            [$userId, $webappId]
        );
        $sum = 0;
        foreach ($rows as $r) {
            $m = is_string($r->meta) ? (json_decode($r->meta, true) ?: []) : ($r->meta ?: []);
            $sum += (int)($m['credits'] ?? 0);
        }
        return $sum;
    }

    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
