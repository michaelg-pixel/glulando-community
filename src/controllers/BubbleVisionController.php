<?php
/**
 * glulando.de — Bubble Vision Controller v1.1
 * v1.1: Analyse-Ergebnis automatisch in RAG/Wissensdatenbank speichern
 * v1.0: Dual-Provider Bild-Analyse (Gemini -> OpenAI Fallback)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\CoachMemoryService;
use Glulando\Services\VisionAnalysisService;
use Glulando\Services\RagService;

class BubbleVisionController
{
    private Database $db;
    private CreditService $credits;

    private const COST = 3;

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->credits = new CreditService();
    }

    /** POST /bubble/message-with-image */
    public function messageWithImage(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $input     = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg       = trim($input['message'] ?? 'Analysiere dieses Bild.');
        $imageB64  = $input['image_base64'] ?? '';
        $mediaType = $input['media_type'] ?? 'image/jpeg';

        if (empty($imageB64)) { Response::error('Kein Bild vorhanden.', 422); return; }
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($mediaType, $allowed)) { Response::error('Ungueltiger Bildtyp.', 422); return; }

        // Credit-Check
        $userBalance   = $this->credits->getBalance($user->sub, $wid);
        $webappBalance = $this->credits->getWebappBalance($wid);
        if ($userBalance < self::COST && $webappBalance < self::COST) {
            Response::error('Nicht genug Credits. Bild-Analyse kostet ' . self::COST . ' Credits.', 402);
            return;
        }

        // Coach-Config + Username
        $w = $this->db->queryOne("SELECT name, bubble_coach_name FROM webapps WHERE id = ?", [$wid]);
        $coachName = $w->bubble_coach_name ?: ($w->name ?: 'KI-Coach');
        $un = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$user->sub]);
        $userName = $un->first_name ?? ($un->name ?? 'User');

        $systemPrompt  = "Du bist {$coachName} — KI-Business-Assistent. Analysiere das hochgeladene Bild.\n";
        $systemPrompt .= "User: {$userName}. Antworte auf Deutsch, klar und praxisnah.\n";
        $systemPrompt .= "Wenn es sich um eine Werbeanzeige handelt: Analysiere Zielgruppe, Hook, CTA, ";
        $systemPrompt .= "geschaetzten CPM/CPC und gib konkrete Optimierungsvorschlaege.\n";
        $systemPrompt .= "Bei Screenshots: Beschreibe was du siehst und gib konkretes Feedback.";

        // Vision-Analyse mit Dual-Provider
        try {
            $vision = new VisionAnalysisService();
            $result = $vision->analyze($wid, $imageB64, $mediaType, $msg, $systemPrompt);
        } catch (\Throwable $e) {
            Response::error('Bild-Analyse fehlgeschlagen: ' . $e->getMessage(), 502);
            return;
        }

        // Credits abbuchen
        $newBalance = $this->chargeCredits($user->sub, $wid, $userBalance, $webappBalance);

        // Chat-History speichern
        $ai = new AiService();
        $ai->saveMessage($wid, $user->sub, 'coach', 'user', "[Bild hochgeladen] " . $msg);
        $ai->saveMessage($wid, $user->sub, 'coach', 'assistant', $result['text'], $result['tokens'], $result['model']);

        // Memory extrahieren
        $text = $result['text'];
        try {
            $text = (new CoachMemoryService())->extractAndSaveFromResponse($user->sub, $wid, $text);
        } catch (\Exception $e) {}

        // RAG: Analyse dauerhaft in Wissensdatenbank speichern
        $this->saveToRag($wid, $msg, $text, $userName);

        Response::success([
            'message'    => $text,
            'model'      => $result['model'],
            'tokens'     => $result['tokens'],
            'coach_name' => $coachName,
            'credits'    => ['used' => self::COST, 'balance' => $newBalance],
        ]);
    }

    /**
     * Analyse-Ergebnis in RAG/Qdrant speichern.
     * Laeuft non-blocking — Fehler werden nur geloggt, nie zum User.
     */
    private function saveToRag(int $wid, string $userMsg, string $analysisText, string $userName): void
    {
        try {
            // Nur speichern wenn Analyse substanziell ist (min 100 Zeichen)
            if (mb_strlen($analysisText) < 100) return;

            $now   = date('Y-m-d H:i');
            $title = "Bild-Analyse: " . mb_substr($userMsg, 0, 80) . " ({$now})";

            // Kontext fuer RAG aufbereiten
            $ragText  = "## Bild-Analyse vom {$now}\n";
            $ragText .= "Angefragt von: {$userName}\n";
            $ragText .= "Frage: {$userMsg}\n\n";
            $ragText .= "### Analyse-Ergebnis:\n{$analysisText}";

            $rag = new RagService();
            $rag->ingestText($wid, $title, $ragText);

            error_log("[Vision-RAG] Analyse gespeichert fuer wid={$wid}: {$title}");
        } catch (\Throwable $e) {
            // Nicht kritisch — nur loggen
            error_log("[Vision-RAG] Speichern fehlgeschlagen: " . $e->getMessage());
        }
    }

    private function chargeCredits(int $userId, int $wid, int $userBal, int $webappBal): int
    {
        $cost = self::COST;
        if ($userBal >= $cost) {
            $newBal = $userBal - $cost;
            $this->db->execute(
                "UPDATE user_credits SET balance = balance - ?, total_used = total_used + ? WHERE user_id = ? AND webapp_id = ?",
                [$cost, $cost, $userId, $wid]
            );
            $this->db->insert(
                "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, feature_key, description, balance_after, created_at)
                 VALUES (?, ?, ?, 'usage', 'bubble_image_analysis', 'Bild-Analyse', ?, NOW())",
                [$userId, $wid, -$cost, $newBal]
            );
            return $newBal;
        }

        $newBal = $webappBal - $cost;
        $this->db->execute(
            "UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ?",
            [$cost, $cost, $wid]
        );
        $this->db->insert(
            "INSERT INTO credit_transactions (webapp_id, user_id, amount, type, feature_key, description, balance_after, created_at)
             VALUES (?, NULL, ?, 'usage', 'bubble_image_analysis', 'Bild-Analyse', ?, NOW())",
            [$wid, -$cost, $newBal]
        );
        return $newBal;
    }
}
