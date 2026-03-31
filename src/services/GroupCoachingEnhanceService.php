<?php
/**
 * GroupCoachingEnhanceService.php
 * 
 * Drei Kernfeatures:
 * 1. RAG-Kontext für KI-Antworten im Coaching
 * 2. Coach-Nachrichten (Admin schreibt direkt)
 * 3. KI-AutoPilot (eigenständige Session-Moderation)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class GroupCoachingEnhanceService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // 1. RAG-Kontext für Coaching-Antworten
    // ═══════════════════════════════════════════════════════════

    public function getRagContext(int $webappId, string $query): array
    {
        try {
            $rag = new RagService();
            $chunks = $rag->retrieve($webappId, $query);
            $contextBlock = $rag->buildContextBlock($chunks);
            $confidence = !empty($chunks) ? (float)$chunks[0]['score'] : null;
            return ['context' => $contextBlock, 'confidence' => $confidence, 'chunks' => count($chunks)];
        } catch (\Throwable $e) {
            error_log("GC RAG Error: " . $e->getMessage());
            return ['context' => '', 'confidence' => null, 'chunks' => 0];
        }
    }

    // ═══════════════════════════════════════════════════════════
    // 2. Coach-Nachrichten
    // ═══════════════════════════════════════════════════════════

    public function sendCoachMessage(int $roomId, int $userId, string $content): ?object
    {
        $msgId = $this->db->insert(
            "INSERT INTO group_coaching_messages (room_id, user_id, role, content, moderation_status)
             VALUES (?, ?, 'moderator', ?, 'approved')",
            [$roomId, $userId, $content]
        );
        return $this->db->queryOne(
            "SELECT m.*, u.name AS user_name FROM group_coaching_messages m
             JOIN users u ON m.user_id = u.id WHERE m.id = ?",
            [$msgId]
        );
    }

    // ═══════════════════════════════════════════════════════════
    // 3. KI-AutoPilot: Eigenständige Session-Moderation
    // ═══════════════════════════════════════════════════════════

    /**
     * Willkommensnachricht + Agenda beim Session-Start
     */
    public function autoWelcome(int $roomId): ?object
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room || !$room->ai_enabled) return null;

        // Vorab-Fragen als Agenda-Input
        $preQuestions = $this->db->query(
            "SELECT pq.question, u.name FROM group_coaching_pre_questions pq
             JOIN users u ON pq.user_id = u.id
             WHERE pq.room_id = ? AND pq.status = 'open' ORDER BY pq.upvotes DESC LIMIT 5",
            [$roomId]
        );
        $agenda = '';
        if ($preQuestions) {
            $agenda = "\n\nVorab eingereichte Fragen:\n";
            foreach ($preQuestions as $i => $q) {
                $agenda .= ($i + 1) . ". {$q->name}: {$q->question}\n";
            }
        }

        $participants = $this->db->query(
            "SELECT u.name FROM group_coaching_participants p JOIN users u ON p.user_id = u.id
             WHERE p.room_id = ? AND p.status = 'active'", [$roomId]
        );
        $names = array_map(fn($p) => $p->name, $participants ?: []);

        // RAG-Kontext für Themenbezug
        $ragCtx = '';
        if ($room->rag_enabled && $room->description) {
            $rag = $this->getRagContext((int)$room->webapp_id, $room->title . ' ' . $room->description);
            $ragCtx = $rag['context'];
        }

        $sys = "Du bist ein KI-Coach und er\u00f6ffnest eine LIVE-Gruppencoaching-Session.\n";
        $sys .= "Session: \"{$room->title}\"\n";
        if ($room->description) $sys .= "Thema: {$room->description}\n";
        $sys .= "Teilnehmer: " . (empty($names) ? 'noch keine' : implode(', ', $names)) . "\n";
        if ($room->ai_system_prompt) $sys .= "\n--- Coach-Pers\u00f6nlichkeit ---\n{$room->ai_system_prompt}\n";
        if ($ragCtx) $sys .= $ragCtx;
        $sys .= $agenda;
        $sys .= "\n\nErstelle eine kurze, warme Begr\u00fc\u00dfung (max 150 W\u00f6rter). Stelle das Thema vor, ";
        $sys .= "nenne die Agenda-Punkte falls vorhanden, und lade die Teilnehmer ein, ihre Fragen zu stellen.";

        $aiText = $this->callSessionAi($room, $sys, []);
        if (!$aiText) return null;

        return $this->saveAiMessage($roomId, $aiText);
    }

    /**
     * Nächstes Thema / Diskussion anregen
     */
    public function autoProgress(int $roomId, ?string $topic = null): ?object
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ? AND status = 'live'", [$roomId]);
        if (!$room || !$room->ai_enabled) return null;

        $recentMsgs = $this->db->query(
            "SELECT m.role, m.content, u.name AS user_name FROM group_coaching_messages m
             LEFT JOIN users u ON m.user_id = u.id
             WHERE m.room_id = ? AND m.moderation_status = 'approved'
             ORDER BY m.created_at DESC LIMIT 15", [$roomId]
        );
        $recentMsgs = array_reverse($recentMsgs ?: []);

        $participants = $this->db->query(
            "SELECT u.name, p.messages_sent FROM group_coaching_participants p
             JOIN users u ON p.user_id = u.id WHERE p.room_id = ? AND p.status = 'active'", [$roomId]
        );
        $silent = array_filter($participants ?: [], fn($p) => $p->messages_sent == 0);
        $silentNames = array_map(fn($p) => $p->name, $silent);

        $sys = "Du bist KI-Coach in einer laufenden Gruppencoaching-Session: \"{$room->title}\".\n";
        if ($room->ai_system_prompt) $sys .= "Coach-Kontext: {$room->ai_system_prompt}\n";
        if ($topic) $sys .= "\nDer Coach m\u00f6chte jetzt \u00fcber dieses Thema sprechen: {$topic}\n";
        if (!empty($silentNames)) $sys .= "\nDiese Teilnehmer haben noch nicht gesprochen: " . implode(', ', $silentNames) . ". Beziehe sie sanft ein.\n";
        $sys .= "\nFasse kurz zusammen was bisher besprochen wurde, leite zum n\u00e4chsten Thema \u00fcber ";
        $sys .= "und stelle eine konkrete Frage an die Gruppe (max 120 W\u00f6rter).";

        $chatMsgs = [];
        foreach ($recentMsgs as $m) {
            $chatMsgs[] = [
                'role' => $m->role === 'assistant' ? 'assistant' : 'user',
                'content' => ($m->role === 'user' && $m->user_name ? "[{$m->user_name}]: " : '') . $m->content
            ];
        }

        $aiText = $this->callSessionAi($room, $sys, $chatMsgs);
        if (!$aiText) return null;

        return $this->saveAiMessage($roomId, $aiText);
    }

    /**
     * Session-Abschluss + Zusammenfassung
     */
    public function autoWrapUp(int $roomId): ?object
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room || !$room->ai_enabled) return null;

        $messages = $this->db->query(
            "SELECT m.role, m.content, u.name AS user_name FROM group_coaching_messages m
             LEFT JOIN users u ON m.user_id = u.id
             WHERE m.room_id = ? AND m.moderation_status = 'approved'
             ORDER BY m.created_at ASC", [$roomId]
        );

        $sys = "Du bist KI-Coach und beendest die Session \"{$room->title}\".\n";
        if ($room->ai_system_prompt) $sys .= "Coach-Kontext: {$room->ai_system_prompt}\n";
        $sys .= "\nErstelle einen kurzen Abschluss (max 200 W\u00f6rter):\n";
        $sys .= "1. Bedanke dich bei den Teilnehmern\n";
        $sys .= "2. Fasse die 3 wichtigsten Erkenntnisse zusammen\n";
        $sys .= "3. Gib jedem Teilnehmer einen konkreten Action-Step\n";
        $sys .= "4. Motivierender Abschluss";

        $chatMsgs = [];
        foreach (($messages ?: []) as $m) {
            $chatMsgs[] = [
                'role' => $m->role === 'assistant' ? 'assistant' : 'user',
                'content' => ($m->role === 'user' && $m->user_name ? "[{$m->user_name}]: " : '') . $m->content
            ];
        }

        $aiText = $this->callSessionAi($room, $sys, $chatMsgs);
        if (!$aiText) return null;

        return $this->saveAiMessage($roomId, $aiText);
    }

    // ═══════════════════════════════════════════════════════════
    // Helpers
    // ═══════════════════════════════════════════════════════════

    private function saveAiMessage(int $roomId, string $text): object
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        $msgId = $this->db->insert(
            "INSERT INTO group_coaching_messages (room_id, user_id, role, content, moderation_status)
             VALUES (?, NULL, 'assistant', ?, 'approved')",
            [$roomId, $text]
        );

        // Voice generieren wenn aktiv
        if ($room && $room->voice_enabled && $room->voice_id) {
            $apiCfg = $this->db->queryOne("SELECT * FROM webapp_api_configs WHERE webapp_id = ?", [$room->webapp_id]);
            $this->generateVoiceForMessage($msgId, $roomId, $text, $room->voice_provider, $room->voice_id, $apiCfg);
        }

        return $this->db->queryOne("SELECT * FROM group_coaching_messages WHERE id = ?", [$msgId]);
    }

    private function callSessionAi(object $room, string $sys, array $msgs): ?string
    {
        $apiCfg = $this->db->queryOne("SELECT * FROM webapp_api_configs WHERE webapp_id = ?", [$room->webapp_id]);
        $provider = $room->ai_provider ?: 'gemini';
        $model = $room->ai_model ?: 'gemini-2.0-flash';

        // Nutze AiService falls verf\u00fcgbar, sonst direkt
        try {
            if (class_exists('\\Glulando\\Services\\AiService')) {
                $ai = new AiService();
                return $ai->chat($provider, $model, $sys, $msgs, (int)$room->webapp_id, 800);
            }
        } catch (\Throwable $e) {}

        // Fallback: Gemini direkt
        $key = $apiCfg->gemini_api_key ?? getenv('GEMINI_API_KEY');
        if (!$key) return null;
        $contents = [];
        foreach ($msgs as $m) {
            $contents[] = ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => $m['content']]]];
        }
        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'system_instruction' => ['parts' => [['text' => $sys]]],
                'contents' => empty($contents) ? [['role' => 'user', 'parts' => [['text' => 'Starte die Session.']]]] : $contents,
                'generationConfig' => ['maxOutputTokens' => 800, 'temperature' => 0.7]
            ])
        ]);
        $res = json_decode(curl_exec($ch), true); curl_close($ch);
        return $res['candidates'][0]['content']['parts'][0]['text'] ?? null;
    }

    private function generateVoiceForMessage(int $msgId, int $roomId, string $text, string $provider, string $voiceId, ?object $cfg): void
    {
        try {
            if ($provider !== 'elevenlabs') return;
            $key = $cfg->elevenlabs_api_key ?? getenv('ELEVENLABS_API_KEY');
            if (!$key) return;
            $ch = curl_init("https://api.elevenlabs.io/v1/text-to-speech/{$voiceId}");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', "xi-api-key: {$key}"],
                CURLOPT_POSTFIELDS => json_encode(['text' => $text, 'model_id' => 'eleven_multilingual_v2',
                    'voice_settings' => ['stability' => 0.5, 'similarity_boost' => 0.75]])
            ]);
            $audio = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
            if ($code === 200 && $audio) {
                $dir = getenv('UPLOAD_PATH') ?: '/var/www/html/uploads/voice';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $file = 'gc_voice_' . uniqid() . '.mp3';
                file_put_contents("{$dir}/{$file}", $audio);
                $url = (getenv('APP_URL') ?: 'https://glulando.de') . "/uploads/voice/{$file}";
                $this->db->execute("UPDATE group_coaching_messages SET voice_url = ?, voice_provider = ? WHERE id = ?", [$url, $provider, $msgId]);
            }
        } catch (\Throwable $e) { error_log("GC AutoPilot Voice: " . $e->getMessage()); }
    }
}
