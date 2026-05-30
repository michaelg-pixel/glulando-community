    private function handleDigistoreRefund(array $data): void
    {
        // v3.10: Sofort-Warnmail an Admin (platform_admin_emails) mit
        // Login-Nachweis des Kaeufers — fehlertolerant, blockiert nie.
        try { \Glulando\Services\RefundAlertService::notify($data); }
        catch (\Throwable $e) { error_log('[Billing] RefundAlert Fehler: ' . $e->getMessage()); }

        // 0. Pay-First-Community-Access (v3.6)