    // ═══════════════════════════════════════════════════════════
    // API-KEY AUFLÖSUNG: webapp_api_configs → webapp_api_integrations → .env
    // UPDATE 06.03.2026: Stufe 2 = webapp_api_integrations (verschlüsselt)
    // ═══════════════════════════════════════════════════════════

    private function resolveApiKey(string $provider, ?int $webappId): string
    {
        if ($webappId) {
            // Stufe 1: webapp_api_configs (Admin-eigener Key)
            $key = $this->getWebappApiKey($webappId, $provider);
            if ($key) return $key;

            // Stufe 2: webapp_api_integrations (verschlüsselter Key aus Integrations-UI)
            $key = $this->getIntegrationApiKey($webappId, $provider);
            if ($key) return $key;
        }

        // Stufe 3: .env Plattform-Fallback
        $envVar = $this->providerEnvKey[$provider] ?? null;
        if ($envVar && $envKey = getenv($envVar)) return $envKey;

        throw new \RuntimeException(
            "Kein API-Key für Provider '{$provider}' konfiguriert. " .
            ($webappId ? "Bitte unter Admin → Einstellungen → API-Keys eintragen." : "Bitte .env prüfen.")
        );
    }

    /**
     * Stufe 1: Key aus webapp_api_configs (Legacy-Felder, direkt entschlüsselt)
     */
    private function getWebappApiKey(int $webappId, string $provider): ?string
    {
        if (!isset($this->apiConfigCache[$webappId])) {
            $this->apiConfigCache[$webappId] = $this->db->queryOne(
                "SELECT * FROM webapp_api_configs WHERE webapp_id = ?",
                [$webappId]
            );
        }

        $config = $this->apiConfigCache[$webappId];
        if (!$config) return null;

        $field = $this->providerKeyField[$provider] ?? null;
        if (!$field) return null;

        $val = $config->$field ?? null;
        if (empty($val)) return null;

        return $this->decryptKey($val);
    }

    /**
     * Stufe 2: Key aus webapp_api_integrations (api_key_enc, per Slug)
     * Slug-Mapping: gemini→1, openai→2, anthropic→3
     */
    private function getIntegrationApiKey(int $webappId, string $provider): ?string
    {
        // Provider-Slug → api_providers.slug Mapping
        $slugMap = [
            'gemini'    => 'gemini',
            'anthropic' => 'anthropic',
            'openai'    => 'openai',
        ];
        $slug = $slugMap[$provider] ?? null;
        if (!$slug) return null;

        $row = $this->db->queryOne(
            "SELECT wai.api_key_enc FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = ? AND wai.active = 1
             LIMIT 1",
            [$webappId, $slug]
        );

        if (!$row || empty($row->api_key_enc)) return null;

        return $this->decryptKey($row->api_key_enc);
    }

    /**
     * AES-256-GCM Entschlüsselung mit Klartext-Fallback
     */
    private function decryptKey(string $encrypted): ?string
    {
        try {
            $enc = EncryptionService::getInstance();
            $decrypted = $enc->decryptSafe($encrypted);
            return !empty($decrypted) ? $decrypted : $encrypted; // Klartext-Fallback
        } catch (\RuntimeException $e) {
            error_log("AiService decryptKey fallback: " . $e->getMessage());
            return $encrypted; // Klartext-Fallback
        }
    }