<?php
/**
 * test-intelligence.php — Testet den Intelligence-Endpoint direkt
 * Aufruf: php8.5 scripts/test-intelligence.php
 */

// .env laden
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (strpos($line, '=') !== false) putenv($line);
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';

echo "=== Intelligence Endpoint Test ===\n\n";

// 1. DB-Verbindung
try {
    $db = \Glulando\Core\Database::getInstance();
    echo "[OK] DB-Verbindung\n";
} catch (\Throwable $e) {
    echo "[FAIL] DB: " . $e->getMessage() . "\n";
    exit(1);
}

// 2. AI-Settings
$ai = $db->queryOne('SELECT model_coaching, provider_coaching FROM webapp_ai_settings WHERE webapp_id = 1');
echo "[INFO] Provider: " . ($ai->provider_coaching ?? 'NULL') . "\n";
echo "[INFO] Model: " . ($ai->model_coaching ?? 'NULL') . "\n";

// 3. API-Key vorhanden?
$key = $db->queryOne(
    "SELECT i.id, p.slug, i.test_status, LENGTH(i.api_key_enc) as key_len
     FROM webapp_api_integrations i
     JOIN api_providers p ON p.id = i.provider_id
     WHERE i.webapp_id = 1 AND p.slug = 'gemini' AND i.active = 1"
);
if ($key) {
    echo "[OK] Gemini Integration ID={$key->id}, Key-Len={$key->key_len}, Status={$key->test_status}\n";
} else {
    echo "[FAIL] Kein aktiver Gemini-Key fuer WebApp 1!\n";
}

// 4. Snapshot-Daten testen
echo "\n--- Snapshot Daten ---\n";
$members = $db->queryOne(
    "SELECT COUNT(*) as total FROM users WHERE tenant_id=1 AND role IN ('member','free')"
);
echo "Members: " . ($members->total ?? 0) . "\n";

$credits = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = 1");
echo "Credits: " . ($credits->balance ?? 0) . "\n";

$courses = $db->queryOne("SELECT COUNT(*) as c FROM courses WHERE webapp_id = 1 AND status='published'");
echo "Kurse: " . ($courses->c ?? 0) . "\n";

$funnels = $db->queryOne("SELECT COUNT(*) as c FROM funnels WHERE webapp_id = 1");
echo "Funnels: " . ($funnels->c ?? 0) . "\n";

// 5. AiService testen
echo "\n--- AiService Test ---\n";
try {
    $aiService = new \Glulando\Services\AiService();
    $model = $aiService->resolveModel(1, 'coaching');
    echo "[OK] resolveModel: " . json_encode($model) . "\n";
} catch (\Throwable $e) {
    echo "[FAIL] resolveModel: " . $e->getMessage() . "\n";
}

// 6. Kurzer KI-Test
echo "\n--- KI-Aufruf Test ---\n";
try {
    $result = $aiService->chat(
        'Antworte nur mit: TEST_OK',
        [['role' => 'user', 'content' => 'Sag TEST_OK']],
        $model,
        1,
        0.5,
        50
    );
    echo "[OK] KI-Antwort: " . substr($result['content'] ?? 'LEER', 0, 100) . "\n";
    echo "[OK] Model used: " . ($result['model'] ?? '?') . "\n";
} catch (\Throwable $e) {
    echo "[FAIL] KI-Aufruf: " . $e->getMessage() . "\n";
    echo "[TRACE] " . $e->getTraceAsString() . "\n";
}

echo "\n=== DONE ===\n";
