    // ─── Health Check ───────────────────────────────────────
    $router->get('/api/health', function () {
        \Glulando\Core\Response::success(['status' => 'ok', 'version' => '1.5.0', 'time' => date('c')]);
    });

    // ─── Platform Info (oeffentlich) ────────────────────────
    $router->get('/api/v1/platform/info', function () {
        $db = \Glulando\Core\Database::getInstance();
        $settings = $db->query("SELECT `key`, `value` FROM platform_settings WHERE `key` IN ('platform_version', 'maintenance_mode', 'signup_credits')");
        $info = [];
        foreach ($settings as $s) { $info[$s->key] = $s->value; }
        \Glulando\Core\Response::success([
            'platform' => 'glulando', 'version' => $info['platform_version'] ?? '1.5.0',
            'maintenance' => ($info['maintenance_mode'] ?? 'false') === 'true',
            'signup_credits' => (int) ($info['signup_credits'] ?? 10),
        ]);
    });
};