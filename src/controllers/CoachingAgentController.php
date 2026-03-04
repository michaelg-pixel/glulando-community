<?php
/**
 * glulando — Coaching Agent Config Controller
 * GET  /admin/coaching/agent-config  → Config laden
 * POST /admin/coaching/agent-config  → Config speichern (upsert)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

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

        $config = $this->db->queryOne(
            "SELECT * FROM coaching_agent_config WHERE webapp_id = ?",
            [$webappId]
        );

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
            if (array_key_exists($key, $input)) {
                $fields[] = $key;
                $values[] = $input[$key];
            }
        }

        if (empty($fields)) { Response::error('Keine Daten.', 422); return; }

        // DSGVO: Consent-Datum setzen
        if (!empty($input['voice_consent_given'])) {
            $fields[] = 'voice_consent_date';
            $values[] = date('Y-m-d H:i:s');
        }

        $existing = $this->db->queryOne(
            "SELECT id FROM coaching_agent_config WHERE webapp_id = ?", [$webappId]
        );

        if ($existing) {
            $sets = implode(', ', array_map(fn($f) => "$f = ?", $fields));
            $values[] = $webappId;
            $this->db->execute(
                "UPDATE coaching_agent_config SET $sets WHERE webapp_id = ?", $values
            );
        } else {
            $fields[] = 'webapp_id';
            $values[] = $webappId;
            $placeholders = implode(', ', array_fill(0, count($fields), '?'));
            $cols = implode(', ', $fields);
            $this->db->insert(
                "INSERT INTO coaching_agent_config ($cols) VALUES ($placeholders)", $values
            );
        }

        Response::success(null, 'Coaching-Agent-Konfiguration gespeichert.');
    }
}
