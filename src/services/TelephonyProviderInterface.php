<?php
/**
 * glulando.de — Telephony Provider Interface
 * Einheitliches Interface fuer alle Telefonie-Anbieter.
 */

namespace Glulando\Services;

interface TelephonyProviderInterface
{
    /**
     * Verbindungstest — prüft ob API-Key gültig ist.
     * @return array ['success' => bool, 'info' => string, 'agents' => array]
     */
    public function testConnection(): array;

    /**
     * Verfügbare Agents/Assistants auflisten.
     * @return array [['id' => '...', 'name' => '...'], ...]
     */
    public function listAgents(): array;

    /**
     * Einzelnen Anruf starten.
     * @param array $params [to_number, agent_id, from_number, lead_name, context, metadata]
     * @return array ['call_id' => string, 'status' => string]
     */
    public function createCall(array $params): array;

    /**
     * Anruf-Details abrufen (Status, Dauer, Transkript).
     * @return array ['status', 'duration_seconds', 'transcript', 'recording_url']
     */
    public function getCall(string $callId): array;

    /**
     * Webhook-Payload parsen → einheitliches Format.
     * @return array ['call_id', 'status', 'duration_seconds', 'transcript']
     */
    public function parseWebhook(array $payload): array;

    /**
     * Provider-Name für UI.
     */
    public function getName(): string;

    /**
     * Welche Config-Felder braucht dieser Provider?
     * @return array [['key' => 'agent_id', 'label' => 'Agent ID', 'type' => 'text', 'required' => true], ...]
     */
    public function getConfigFields(): array;
}
