<?php
/**
 * glulando.de — Support Service v3.2
 * v3.2: FIX abgeschnittene KI-Antworten. gemini-2.5-flash hat Thinking per Default
 *       aktiv; die Thinking-Tokens zaehlen gegen maxOutputTokens (800) — dadurch
 *       wurde die sichtbare Antwort mitten im Satz gekappt (finishReason=MAX_TOKENS).
 *       Fix: thinkingConfig.thinkingBudget=0, maxOutputTokens 2048, alle parts
 *       zusammenfuegen, finishReason loggen. Zusaetzlich estimateConfidence
 *       praeziser (kein Fehlalarm mehr bei jedem Wort "admin"/"mensch").
 * v3.1: + Struktur-Regel im System-Prompt. Bei chaotischen/langen Anfragen mit
 *       mehreren Fragen zerlegt die KI zuerst in nummerierte Einzelpunkte und
 *       beantwortet Punkt fuer Punkt.
 * v3.0: callAiProvider() mit Auto-Fallback (anthropic -> openai -> gemini).
 * v2.9: FIX Push-Link — Frontend-Route ist /admin/support (kein /tickets/{id}!).
 * v2.8: FIX escalateTicket() — Push direkt via PushService.
 * v2.7: FIX Gemini-Model auf gemini-2.5-flash
 * v2.5: escalateTicket() sendet Push + Email an Admins, dedupe ueber 1h
 */

namespace Glulando\Services;

use Glulando\Services\IntegrationKeyHelper;
use Glulando\Services\SupportContextService;
use Glulando\Services\GlulandoKnowledgeBase;
use Glulando\Services\PushService;
use Glulando\Services\MailService;
use Glulando\Core\Database;

class SupportService
{
    /** v3.0: Reihenfolge der Provider beim Auto-Fallback. */
    private const PROVIDER_FALLBACK_ORDER = ['anthropic', 'openai', 'gemini'];

    /** v3.0: Provider -> Slug-Mapping fuer IntegrationKeyHelper. */
    private const PROVIDER_KEY_SLUG = [
        'claude'    => 'anthropic',
        'anthropic' => 'anthropic',
        'openai'    => 'openai',
        'gemini'    => 'gemini',
    ];

    /** v3.2: Zentrales Output-Limit fuer alle Provider. */
    private const MAX_OUTPUT_TOKENS = 2048;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function generateAiResponse(int $webappId, int $ticketId, string $userMessage): array
    {
        $aiSettings = $this->db->query(
            "SELECT agent_name, agent_persona, base_prompt, provider_support
             FROM webapp_ai_settings WHERE webapp_id = ?", [$webappId]
        );
        $settings = $aiSettings[0] ?? null;
        $agentName = $settings->agent_name ?? 'Support-Agent';
        $persona   = $settings->agent_persona ?? 'Freundlich und loesungsorientiert';
        $provider  = $settings->provider_support ?? 'gemini';

        $history = $this->db->query(
            "SELECT sender_type, message FROM support_messages
             WHERE ticket_id = ? ORDER BY created_at DESC LIMIT 10", [$ticketId]
        );
        $history = array_reverse($history);

        $ticket = $this->db->queryOne("SELECT user_id, webapp_id FROM support_tickets WHERE id = ?", [$ticketId]);
        $userId = $ticket ? (int) $ticket->user_id : 0;
        $contextBlock = '';
        if ($userId > 0) {
            try {
                $ctx = new SupportContextService();
                $contextBlock = $ctx->buildContext($webappId, $userId, $userMessage);
            } catch (\Throwable $e) {
                error_log("SupportContextService Error: " . $e->getMessage());
            }
        }

        $isPlatformTicket = $this->isPlatformSupport($webappId);

        $sp  = "Du bist '{$agentName}', der Support-Agent dieser Community-Plattform.\n";
        $sp .= "Persoenlichkeit: {$persona}\n\nREGELN:\n";
        $sp .= "- Antworte freundlich, konkret und loesungsorientiert.\n";
        $sp .= "- Nutze das interne Wissen um SPEZIFISCHE Antworten zu geben.\n";
        $sp .= "- Beziehe dich auf den Kursfortschritt und Credit-Stand des Members wenn relevant.\n";
        $sp .= "- Verweise auf konkrete Kurse/Videos wenn die Frage dazu passt.\n";
        $sp .= "- Halte Antworten kurz (max 4-5 Saetze) aber hilfreich. Schreibe IMMER "
             . "vollstaendige Saetze und beende deine Antwort sauber.\n";
        $sp .= "- Wenn du dir unsicher bist, sag ehrlich dass du an einen Menschen weiterleitest.\n";
        $sp .= "- Bei Kuendigung, Refund oder technischen Bugs: Empfiehl menschlichen Support.\n";
        $sp .= "- Sei empathisch bei frustrierten Usern.\n";
        // v3.1: Struktur-Regel gegen chaotische Mehrfach-Anfragen.
        $sp .= "- WICHTIG: Enthaelt die Nachricht mehrere Fragen oder wirkt sie ungeordnet, "
             . "zerlege sie zuerst still in nummerierte Einzelpunkte (1., 2., 3.) und beantworte "
             . "jeden Punkt einzeln und uebersichtlich. Ignoriere Tippfehler und unwichtiges "
             . "Drumherum, konzentriere dich auf das eigentliche Anliegen. Bleibt eine Frage "
             . "unklar, frage am Ende gezielt nach.\n";
        if (!empty($settings->base_prompt)) $sp .= "\nAdmin-Kontext:\n{$settings->base_prompt}\n";
        if (!empty($contextBlock)) $sp .= $contextBlock;

        if ($isPlatformTicket) {
            $sp .= GlulandoKnowledgeBase::getKnowledgeBlock();
        } else {
            $sp .= GlulandoKnowledgeBase::getCompactBlock();
        }

        $messages = [];
        foreach ($history as $msg) {
            $role = $msg->sender_type === 'user' ? 'user' : 'assistant';
            $messages[] = ['role' => $role, 'content' => $msg->message];
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        $aiResponse = $this->callAiProvider($provider, $sp, $messages, $webappId);

        if (str_contains($aiResponse, 'kann gerade nicht') && $provider === 'gemini') {
            $fallbackKey = IntegrationKeyHelper::getKeySafe('openai', $webappId);
            if (!empty($fallbackKey)) {
                error_log("SupportService: Gemini failed, fallback auf OpenAI fuer Ticket {$ticketId}");
                $aiResponse = $this->callOpenAi($fallbackKey, $sp, $messages);
            }
        }

        $confidence = $this->estimateConfidence($aiResponse, $userMessage);
        $shouldEscalate = $this->checkEscalation($webappId, $ticketId, $userMessage, $confidence);

        if (!$shouldEscalate && $this->detectAdminReferral($aiResponse)) {
            $shouldEscalate = true;
        }

        return ['response' => $aiResponse, 'confidence' => $confidence, 'should_escalate' => $shouldEscalate];
    }

    private function detectAdminReferral(string $aiResponse): bool
    {
        $patterns = [
            '/admin/support', 'admin/support',
            'aus sicherheitsgr', "sicherheitsgr\u{00fc}nden",
            'wende dich an den admin', 'wende dich an unseren admin',
            'kontaktiere den admin', 'kontaktiere unseren admin',
            'an einen menschen weiter', 'menschlichen support', 'menschlicher support',
            'admin direkt kontaktieren', "pers\u{00f6}nlich an den admin",
            'leite ich dich weiter', 'kuemmert sich der admin',
        ];
        $lower = mb_strtolower($aiResponse);
        foreach ($patterns as $p) {
            if (str_contains($lower, mb_strtolower($p))) return true;
        }
        return false;
    }

    private function isPlatformSupport(int $webappId): bool
    {
        try {
            $row = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
            $tid = $row ? (int) $row->tenant_id : -1;
            return in_array($tid, [0, 1], true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function checkEscalation(int $webappId, int $ticketId, string $message, float $confidence): bool
    {
        $keywordRule = $this->db->query(
            "SELECT rule_value FROM support_escalation_rules
             WHERE webapp_id = ? AND rule_type = 'keyword' AND enabled = 1", [$webappId]
        );
        if (!empty($keywordRule)) {
            $keywords = json_decode($keywordRule[0]->rule_value, true) ?: [];
            $lowerMsg = mb_strtolower($message);
            foreach ($keywords as $kw) {
                if (str_contains($lowerMsg, mb_strtolower($kw))) return true;
            }
        }
        if ($confidence < 0.4) return true;

        $maxRule = $this->db->query(
            "SELECT rule_value FROM support_escalation_rules
             WHERE webapp_id = ? AND rule_type = 'max_ai_replies' AND enabled = 1", [$webappId]
        );
        if (!empty($maxRule)) {
            $maxReplies = (int) $maxRule[0]->rule_value;
            $aiCount = $this->db->query(
                "SELECT COUNT(*) as cnt FROM support_messages WHERE ticket_id = ? AND sender_type = 'ai'", [$ticketId]
            );
            if (($aiCount[0]->cnt ?? 0) >= $maxReplies) return true;
        }

        $premiumRule = $this->db->query(
            "SELECT rule_value FROM support_escalation_rules
             WHERE webapp_id = ? AND rule_type = 'premium_user' AND enabled = 1", [$webappId]
        );
        if (!empty($premiumRule)) {
            $ticket = $this->db->query(
                "SELECT u.access_level FROM support_tickets st JOIN users u ON u.id = st.user_id WHERE st.id = ?", [$ticketId]
            );
            if (($ticket[0]->access_level ?? '') === 'premium' && $confidence < 0.7) return true;
        }
        return false;
    }

    /**
     * Eskaliert Ticket -> Admin bekommt In-App + Push + Email.
     * v2.9: Korrekter Frontend-Link /admin/support?ticket={id} + Subdomain-aware Email.
     */
    public function escalateTicket(int $ticketId, string $reason): void
    {
        $ticketData = $this->db->queryOne(
            "SELECT webapp_id, subject, escalated_at, user_id FROM support_tickets WHERE id = ?",
            [$ticketId]
        );
        if (!$ticketData) return;

        $wId = (int) $ticketData->webapp_id;
        $subject = $ticketData->subject ?? 'Support';
        $previousEscalation = $ticketData->escalated_at;

        $this->db->query(
            "UPDATE support_tickets SET assigned_to = 'human',
                priority = CASE WHEN priority = 'low' THEN 'normal' WHEN priority = 'normal' THEN 'high' ELSE priority END,
                escalation_reason = ?, escalated_at = NOW(), is_read_by_admin = FALSE,
                ai_response_due_at = NULL
             WHERE id = ?",
            [mb_substr($reason, 0, 250), $ticketId]
        );

        $shouldNotify = true;
        if ($previousEscalation) {
            $diff = strtotime('now') - strtotime($previousEscalation);
            if ($diff < 3600) $shouldNotify = false;
        }

        $admins = $this->db->query(
            "SELECT u.id, u.email, u.first_name FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin')",
            [$wId]
        );

        // v2.9: Frontend-Route ist /admin/support (kein /tickets/{id}); Ticket via Query-Param
        $link = "/admin/support?ticket={$ticketId}";

        // v2.9: Subdomain aus webapps fuer korrekte Email-URL
        $subdomain = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$wId]);
        $host = !empty($subdomain->subdomain)
            ? "https://{$subdomain->subdomain}.glulando.de"
            : "https://glulando.de";
        $emailUrl = $host . $link;

        $pushTitle = "Support: Member braucht Hilfe";
        $pushBody = "Ticket #{$ticketId}: " . mb_substr($subject, 0, 80);

        $pushService = null;
        if ($shouldNotify) {
            try { $pushService = new PushService(); } catch (\Throwable $e) {
                error_log("Support Push init Fehler: " . $e->getMessage());
            }
        }

        foreach ($admins as $admin) {
            // In-App Notification (immer) — Spalte heisst 'message'
            try {
                $this->db->query(
                    "INSERT INTO notifications (user_id, webapp_id, type, title, message, link)
                     VALUES (?, ?, 'support_escalation', ?, ?, ?)",
                    [(int)$admin->id, $wId, 'Support-Eskalation', "Ticket eskaliert: " . mb_substr($reason, 0, 200), $link]
                );
            } catch (\Throwable $e) {
                error_log("Support Notification Fehler: " . $e->getMessage());
            }

            if (!$shouldNotify) continue;

            // Push direkt via PushService
            if ($pushService) {
                try {
                    $pushService->sendToUser((int)$admin->id, $wId, [
                        'title' => $pushTitle,
                        'body'  => $pushBody,
                        'url'   => $link,
                        'tag'   => "support-escalation-{$ticketId}",
                    ]);
                } catch (\Throwable $e) {
                    error_log("Support Push Fehler: " . $e->getMessage());
                }
            }

            // Email mit korrekter Subdomain-URL
            if (!empty($admin->email)) {
                try {
                    $mail = new MailService();
                    $firstName = $admin->first_name ?: 'Admin';
                    $html = "<p>Hallo {$firstName},</p>"
                          . "<p>ein Support-Ticket braucht deine Aufmerksamkeit \u{2014} die KI kommt nicht weiter oder hat sicherheitshalber an dich verwiesen.</p>"
                          . "<p><strong>Ticket #{$ticketId}:</strong> " . htmlspecialchars($subject) . "<br>"
                          . "<strong>Grund:</strong> " . htmlspecialchars($reason) . "</p>"
                          . "<p><a href=\"" . htmlspecialchars($emailUrl) . "\" style=\"display:inline-block;background:#6366f1;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;\">Ticket \u{F6}ffnen</a></p>";
                    $mail->sendRaw($admin->email, $firstName, "Support-Ticket eskaliert: {$subject}", $html);
                } catch (\Throwable $e) {
                    error_log("Support Email Fehler: " . $e->getMessage());
                }
            }
        }
    }

    public function getVoiceUploadUrl(int $webappId, int $ticketId): ?array
    {
        $bunnyKey = IntegrationKeyHelper::getKeySafe('bunny', $webappId);
        $bunnyLibrary = IntegrationKeyHelper::getEndpoint('bunny', $webappId);
        if (empty($bunnyKey) || empty($bunnyLibrary)) return null;
        $filename = "support/ticket_{$ticketId}_" . time() . '.webm';
        return [
            'upload_url' => "https://video.bunnycdn.com/library/{$bunnyLibrary}/videos",
            'cdn_url' => $filename, 'filename' => $filename,
            'api_key' => $bunnyKey, 'expires' => time() + 3600,
        ];
    }

    public function textToSpeech(int $webappId, string $text): ?string
    {
        $key = IntegrationKeyHelper::getKeySafe('openai_tts', $webappId);
        if (empty($key)) $key = IntegrationKeyHelper::getKeySafe('openai', $webappId);
        if (!empty($key)) return $this->openAiTts($key, $text);
        return null;
    }

    /**
     * v3.0: Auto-Fallback. Wenn der gewuenschte Provider keinen Key hat, probier andere durch.
     */
    private function callAiProvider(string $provider, string $sp, array $messages, int $webappId): string
    {
        $primary = $provider;
        $tried = [];
        $order = [$primary];
        foreach (self::PROVIDER_FALLBACK_ORDER as $fb) {
            if (!in_array($fb, $order, true)) $order[] = $fb;
        }

        foreach ($order as $p) {
            $slug = self::PROVIDER_KEY_SLUG[$p] ?? $p;
            $key = IntegrationKeyHelper::getKeySafe($slug, $webappId);
            if (empty($key)) { $tried[] = $p; continue; }

            if ($p !== $primary) {
                error_log("[SupportService] Primary '{$primary}' ohne Key, Fallback auf '{$p}' fuer wid={$webappId}");
            }
            switch ($p) {
                case 'openai':                    return $this->callOpenAi($key, $sp, $messages);
                case 'claude':
                case 'anthropic':                 return $this->callClaude($key, $sp, $messages);
                case 'gemini': default:           return $this->callGemini($key, $sp, $messages);
            }
        }

        error_log("[SupportService] Kein AI-Provider verfuegbar fuer wid={$webappId}. Versuchte: " . implode(',', $tried));
        return 'KI-Support nicht konfiguriert. Bitte wende dich an den Admin.';
    }

    /**
     * v3.2: thinkingBudget=0 (sonst fressen Thinking-Tokens das Output-Limit und
     * die Antwort bricht mitten im Satz ab) + alle parts zusammenfuegen.
     */
    private function callGemini(?string $apiKey, string $sp, array $messages): string
    {
        if (empty($apiKey)) return 'KI-Support nicht konfiguriert. Bitte wende dich an den Admin.';
        $contents = [];
        foreach ($messages as $msg) {
            $contents[] = ['role' => $msg['role'] === 'user' ? 'user' : 'model', 'parts' => [['text' => $msg['content']]]];
        }
        $payload = json_encode([
            'system_instruction' => ['parts' => [['text' => $sp]]],
            'contents' => $contents,
            'generationConfig' => [
                'maxOutputTokens' => self::MAX_OUTPUT_TOKENS,
                'temperature'     => 0.7,
                'thinkingConfig'  => ['thinkingBudget' => 0],
            ],
        ]);
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key={$apiKey}";
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => $payload, CURLOPT_TIMEOUT => 40]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200) {
            error_log("SupportService callGemini HTTP {$code}: " . substr((string)$body, 0, 300));
            return 'Ich kann gerade nicht antworten. Ein Mensch wird sich kuemmern.';
        }
        $data = json_decode($body, true);
        $cand = $data['candidates'][0] ?? [];
        $text = '';
        foreach (($cand['content']['parts'] ?? []) as $part) {
            if (!empty($part['text'])) $text .= $part['text'];
        }
        $text = trim($text);
        $finish = $cand['finishReason'] ?? '';
        if ($text === '') {
            error_log("SupportService callGemini leere Antwort, finishReason={$finish}");
            return 'Ich kann gerade nicht antworten. Ein Mensch wird sich kuemmern.';
        }
        if ($finish === 'MAX_TOKENS') {
            error_log("SupportService callGemini MAX_TOKENS erreicht — Antwort evtl. gekuerzt.");
        }
        return $text;
    }

    private function callOpenAi(?string $apiKey, string $sp, array $messages): string
    {
        if (empty($apiKey)) return 'KI-Support nicht konfiguriert.';
        $apiMessages = [['role' => 'system', 'content' => $sp]];
        foreach ($messages as $msg) $apiMessages[] = ['role' => $msg['role'], 'content' => $msg['content']];
        $payload = json_encode(['model' => 'gpt-4o-mini', 'messages' => $apiMessages,
            'max_tokens' => self::MAX_OUTPUT_TOKENS, 'temperature' => 0.7]);
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer {$apiKey}"],
            CURLOPT_POSTFIELDS => $payload, CURLOPT_TIMEOUT => 40]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200) {
            error_log("SupportService callOpenAi HTTP {$code}: " . substr((string)$body, 0, 300));
            return 'Ich kann gerade nicht antworten. Ein Mensch wird sich kuemmern.';
        }
        $data = json_decode($body, true);
        $text = trim((string)($data['choices'][0]['message']['content'] ?? ''));
        return $text !== '' ? $text : 'Keine Antwort generiert.';
    }

    private function callClaude(?string $apiKey, string $sp, array $messages): string
    {
        if (empty($apiKey)) return 'KI-Support nicht konfiguriert.';
        $apiMessages = [];
        foreach ($messages as $msg) $apiMessages[] = ['role' => $msg['role'], 'content' => $msg['content']];
        $payload = json_encode(['model' => 'claude-haiku-4-5-20251001', 'system' => $sp,
            'messages' => $apiMessages, 'max_tokens' => self::MAX_OUTPUT_TOKENS]);
        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "x-api-key: {$apiKey}", 'anthropic-version: 2023-06-01'],
            CURLOPT_POSTFIELDS => $payload, CURLOPT_TIMEOUT => 40]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200) {
            error_log("SupportService callClaude HTTP {$code}: " . substr((string)$body, 0, 300));
            return 'Ich kann gerade nicht antworten. Ein Mensch wird sich kuemmern.';
        }
        $data = json_decode($body, true);
        $text = '';
        foreach (($data['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text' && !empty($block['text'])) $text .= $block['text'];
        }
        $text = trim($text);
        return $text !== '' ? $text : 'Keine Antwort generiert.';
    }

    /**
     * v3.2: Praezisere Indikatoren. Vorher loeste jedes Vorkommen von "admin"
     * oder "mensch" eine Fehl-Eskalation aus (z.B. bei "Admin-Bereich").
     */
    private function estimateConfidence(string $response, string $question): float
    {
        $indicators = [
            'nicht sicher', 'weiss nicht', 'kann ich nicht', 'leite dich weiter',
            'an einen menschen', 'menschlichen support', 'wende dich an den admin',
            'nicht verfuegbar', 'nicht konfiguriert', 'unsicher', 'keine antwort',
        ];
        $lower = mb_strtolower($response);
        foreach ($indicators as $i) { if (str_contains($lower, $i)) return 0.3; }
        $wc = str_word_count($response);
        if ($wc > 50) return 0.9; if ($wc > 25) return 0.8; if ($wc > 10) return 0.7;
        return 0.6;
    }

    private function openAiTts(string $apiKey, string $text): ?string
    {
        $payload = json_encode(['model' => 'tts-1', 'input' => mb_substr($text, 0, 4096), 'voice' => 'nova', 'response_format' => 'mp3']);
        $ch = curl_init('https://api.openai.com/v1/audio/speech');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer {$apiKey}"],
            CURLOPT_POSTFIELDS => $payload, CURLOPT_TIMEOUT => 30]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200) return null;
        return 'data:audio/mp3;base64,' . base64_encode($body);
    }
}
