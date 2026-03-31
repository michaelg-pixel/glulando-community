<?php
/**
 * glulando — Coaching Agent Config Controller v1.1
 * v1.1: + Voice Clone Upload (POST /admin/coaching/clone-voice)
 *
 * GET  /admin/coaching/agent-config  → Config laden
 * POST /admin/coaching/agent-config  → Config speichern
 * POST /admin/coaching/clone-voice   → Audio hochladen → ElevenLabs Clone
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CoachingVoiceService;

class CoachingAgentController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getConfig(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp ID fehlt.', 400); return; }

        $config = $this->db->queryOne("SELECT * FROM coaching_agent_config WHERE webapp_id = ?", [$webappId]);

        Response::success([
            'config' => $config ? (array) $config : [
                'agent_enabled' => 0, 'agent_name' => 'KI-Coach',
                'coaching_style' => 'motivierend', 'energy_level' => 'mittel',
                'llm_provider' => 'gemini', 'llm_model' => 'gemini-2.0-flash',
                'voice_enabled' => 0, 'voice_provider' => 'elevenlabs',
                'rag_enabled' => 1, 'proactive_enabled' => 0, 'auto_escalation' => 1,
            ],
        ]);
    }

    public function saveConfig(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp ID fehlt.', 400); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $allowed = [
            'agent_enabled', 'agent_name', 'personality_prompt', 'coaching_style',
            'energy_level', 'language', 'llm_provider', 'llm_model',
            'voice_enabled', 'voice_provider', 'voice_clone_id', 'voice_sample_url',
            'voice_consent_given', 'rag_enabled', 'proactive_enabled',
            'proactive_checkin_days', 'auto_escalation', 'greeting_message',
            'fallback_message', 'max_messages_per_day',
        ];

        $fields = []; $values = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $input)) { $fields[] = $key; $values[] = $input[$key]; }
        }
        if (empty($fields)) { Response::error('Keine Daten.', 422); return; }

        if (!empty($input['voice_consent_given'])) { $fields[] = 'voice_consent_date'; $values[] = date('Y-m-d H:i:s'); }

        $existing = $this->db->queryOne("SELECT id FROM coaching_agent_config WHERE webapp_id = ?", [$webappId]);

        if ($existing) {
            $sets = implode(', ', array_map(fn($f) => "$f = ?", $fields));
            $values[] = $webappId;
            $this->db->execute("UPDATE coaching_agent_config SET $sets WHERE webapp_id = ?", $values);
        } else {
            $fields[] = 'webapp_id'; $values[] = $webappId;
            $this->db->insert("INSERT INTO coaching_agent_config (" . implode(', ', $fields) . ") VALUES (" . implode(', ', array_fill(0, count($fields), '?')) . ")", $values);
        }

        Response::success(null, 'Coaching-Agent-Konfiguration gespeichert.');
    }

    /**
     * POST /admin/coaching/clone-voice
     * Empfängt Audio-Upload, sendet an ElevenLabs, speichert Voice-ID.
     */
    public function cloneVoice(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp ID fehlt.', 400); return; }

        // Datei aus $_FILES oder Base64 aus JSON
        $filePath = null;
        $voiceName = 'Coach Voice';

        if (!empty($_FILES['audio']['tmp_name'])) {
            // Multipart Upload
            $filePath = $_FILES['audio']['tmp_name'];
            $voiceName = $_POST['voice_name'] ?? 'Coach Voice';

            $allowed = ['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav', 'audio/mp4', 'audio/x-m4a', 'audio/ogg', 'audio/webm'];
            $mime = mime_content_type($filePath);
            if (!in_array($mime, $allowed)) {
                Response::error("Ung\u00fcltiges Format: {$mime}. Erlaubt: MP3, WAV, M4A, OGG", 422);
                return;
            }

            $maxSize = 25 * 1024 * 1024; // 25 MB
            if (filesize($filePath) > $maxSize) {
                Response::error('Datei zu gro\u00df (max. 25 MB)', 422);
                return;
            }
        } else {
            // JSON mit base64 Audio
            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            if (!empty($input['audio_base64'])) {
                $audio = base64_decode($input['audio_base64']);
                $filePath = tempnam(sys_get_temp_dir(), 'voice_');
                file_put_contents($filePath, $audio);
                $voiceName = $input['voice_name'] ?? 'Coach Voice';
            }
        }

        if (!$filePath || !file_exists($filePath)) {
            Response::error('Keine Audiodatei empfangen. Bitte Audio-Sample hochladen.', 422);
            return;
        }

        try {
            $svc = new CoachingVoiceService();
            $result = $svc->cloneVoice($webappId, $filePath, $voiceName);

            Response::success([
                'voice_id' => $result['voice_id'],
                'name' => $result['name'],
            ], 'Voice Clone erfolgreich erstellt!');
        } catch (\Throwable $e) {
            Response::error('Voice Clone fehlgeschlagen: ' . $e->getMessage(), 500);
        } finally {
            // Temp-Datei aufr\u00e4umen (nur bei Base64)
            if (isset($input['audio_base64']) && $filePath) @unlink($filePath);
        }
    }
}
