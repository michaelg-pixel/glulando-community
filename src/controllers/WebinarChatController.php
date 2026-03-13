<?php
/**
 * WebinarChatController v1.0 — KI-Chat im Webinar-Raum
 * 
 * POST /api/v1/webinar-chat/{id}
 * Body: { message: string, history: [{role, content}] }
 * 
 * Der Agent kennt:
 *   - Webinar-Titel, Beschreibung
 *   - Webinar-Skript/Transkript (wenn in Qdrant indexiert)
 *   - CTA/Offer-Details
 *   - Admin-Branding
 *
 * Kein Login noetig (oeffentliche Webinar-Seite),
 * aber Rate-Limited per IP (max 20 Nachrichten/Session).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\IntegrationKeyHelper;

class WebinarChatController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function chat(array $params = []): void
    {
        $webinarId = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $message = trim($input['message'] ?? '');
        $history = $input['history'] ?? [];

        if (empty($message)) {
            Response::error('Nachricht darf nicht leer sein.', 422);
        }
        if (strlen($message) > 1000) {
            Response::error('Nachricht zu lang.', 422);
        }

        // Rate Limit: max 30 pro IP pro Stunde
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        if ($this->isRateLimited($ip, $webinarId)) {
            Response::error('Du hast zu viele Nachrichten gesendet. Bitte warte kurz.', 429);
        }

        // Webinar laden
        $w = $this->db->queryOne(
            "SELECT w.*, wa.id AS webapp_id FROM webinars w 
             JOIN webapps wa ON wa.id = w.webapp_id
             WHERE w.id = ?",
            [$webinarId]
        );
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        // RAG-Kontext: Webinar-Transkript aus Qdrant suchen
        $ragContext = '';
        if ($w->transcript_indexed) {
            try {
                $rag = new RagService();
                $chunks = $rag->search($message, (int)$w->webapp_id, 3, 'webinar');
                if (!empty($chunks)) {
                    $ragContext = "\n\n--- WEBINAR-TRANSKRIPT (relevante Abschnitte) ---\n";
                    foreach ($chunks as $c) {
                        $ragContext .= $c['text'] . "\n---\n";
                    }
                }
            } catch (\Throwable $e) {
                error_log("WebinarChat RAG error: " . $e->getMessage());
            }
        }

        // System-Prompt bauen
        $offerInfo = '';
        if (!empty($w->offer_title)) {
            $price = $w->offer_price ? number_format((float)$w->offer_price, 2, ',', '.') . ' €' : '';
            $offerInfo = "\n\nANGEBOT im Webinar:\n- Titel: {$w->offer_title}\n- Preis: {$price}\n- Link: {$w->offer_url}";
        }
        if (!empty($w->cta_url) && !empty($w->cta_text)) {
            $offerInfo .= "\n\nCALL-TO-ACTION:\n- Text: {$w->cta_text}\n- Button: {$w->cta_button_text}\n- Link: {$w->cta_url}";
        }

        $systemPrompt = "Du bist der KI-Assistent fuer das Evergreen-Webinar \"{$w->title}\".

DEINE ROLLE:
- Du beantwortest Fragen der Zuschauer zum Webinar-Inhalt
- Du bist freundlich, kompetent und hilfreich
- Du motivierst die Zuschauer dranzubleiben und das Angebot wahrzunehmen
- Du antwortest auf Deutsch, kurz und praegnant (max 3-4 Saetze)
- Du sagst NICHT, dass du eine KI bist — du bist der 'Assistent' des Coaches

WEBINAR-KONTEXT:
- Titel: {$w->title}
- Beschreibung: {$w->description}
- Dauer: {$w->duration_minutes} Minuten{$offerInfo}{$ragContext}

REGELN:
- Halte Antworten kurz und Chat-tauglich (keine langen Absaetze)
- Wenn du etwas nicht weisst, sage 'Das wird im Webinar noch behandelt — bleib dran!'
- Erwaehne das Angebot nur wenn der Zuschauer explizit danach fragt
- Keine externen Links ausser dem CTA-Link
- Kein Markdown, keine Aufzaehlungen — nur Fliesstext";

        // AI-Request
        try {
            $apiKey = IntegrationKeyHelper::getKey('openai', (int)$w->webapp_id);
            if (empty($apiKey)) {
                $apiKey = getenv('OPENAI_API_KEY') ?: '';
            }
            if (empty($apiKey)) {
                Response::success(['reply' => 'Der KI-Chat ist fuer dieses Webinar noch nicht konfiguriert.']);
                return;
            }

            $messages = [['role' => 'system', 'content' => $systemPrompt]];

            // Letzte 8 Nachrichten als Kontext
            $historySlice = array_slice($history, -8);
            foreach ($historySlice as $h) {
                $role = ($h['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
                $messages[] = ['role' => $role, 'content' => $h['content'] ?? ''];
            }
            $messages[] = ['role' => 'user', 'content' => $message];

            $reply = $this->callOpenAI($apiKey, $messages);

            // Log
            $this->logChat($webinarId, $ip, $message, $reply);

            Response::success(['reply' => $reply]);
        } catch (\Throwable $e) {
            error_log("WebinarChat AI error: " . $e->getMessage());
            Response::success(['reply' => 'Entschuldigung, ich konnte deine Frage gerade nicht verarbeiten. Versuch es gleich nochmal!']);
        }
    }

    private function callOpenAI(string $apiKey, array $messages): string
    {
        $payload = [
            'model'       => 'gpt-4o-mini',
            'messages'    => $messages,
            'max_tokens'  => 200,
            'temperature' => 0.7,
        ];

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200) {
            error_log("WebinarChat OpenAI HTTP {$code}: " . substr($body, 0, 300));
            return 'Ich bin gerade etwas ueberlastet. Bitte versuch es in ein paar Sekunden nochmal.';
        }

        $data = json_decode($body, true);
        return $data['choices'][0]['message']['content'] ?? 'Keine Antwort erhalten.';
    }

    private function isRateLimited(string $ip, int $webinarId): bool
    {
        $count = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM webinar_chat_log 
             WHERE ip = ? AND webinar_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [$ip, $webinarId]
        );
        return ($count && (int)$count->cnt >= 30);
    }

    private function logChat(int $webinarId, string $ip, string $question, string $answer): void
    {
        try {
            $this->db->insert(
                "INSERT INTO webinar_chat_log (webinar_id, ip, question, answer, created_at) 
                 VALUES (?, ?, ?, ?, NOW())",
                [$webinarId, $ip, substr($question, 0, 1000), substr($answer, 0, 2000)]
            );
        } catch (\Throwable $e) {
            // Tabelle existiert evt. noch nicht — silent fail
            error_log("webinar_chat_log insert error: " . $e->getMessage());
        }
    }
}
