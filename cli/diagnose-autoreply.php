<?php
/**
 * Diagnose-Skript: Testet die Auto-Reply Pipeline Schritt fuer Schritt
 * Aufruf: php8.5 cli/diagnose-autoreply.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

echo "=== GLULANDO AUTO-REPLY DIAGNOSE ===\n\n";

// 1. .env laden
$envFile = __DIR__ . '/../.env';
if (!file_exists($envFile)) { die("FEHLER: .env nicht gefunden!\n"); }
foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
    [$key, $val] = explode('=', $line, 2);
    $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
    if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
}
echo "[OK] .env geladen\n";

// 2. ENCRYPTION_KEY pruefen
$encKey = getenv('ENCRYPTION_KEY');
echo "[" . ($encKey ? "OK" : "FEHLER") . "] ENCRYPTION_KEY: " . ($encKey ? strlen($encKey) . " Zeichen" : "NICHT GESETZT!") . "\n";

// 3. DB-Verbindung
try {
    $db = \Glulando\Core\Database::getInstance();
    $test = $db->queryOne("SELECT 1 as ok");
    echo "[OK] Datenbank-Verbindung\n";
} catch (\Throwable $e) { die("[FEHLER] DB: " . $e->getMessage() . "\n"); }

// 4. EncryptionService
try {
    $enc = \Glulando\Services\EncryptionService::getInstance();
    echo "[OK] EncryptionService initialisiert\n";
} catch (\Throwable $e) { die("[FEHLER] EncryptionService: " . $e->getMessage() . "\n"); }

// 5. API-Keys entschluesseln
try {
    $keys = \Glulando\Services\AiKeyResolver::resolve(1);
    echo "[" . ($keys->gemini_api_key ? "OK" : "LEER") . "] Gemini-Key: " . ($keys->gemini_api_key ? substr($keys->gemini_api_key, 0, 8) . "..." : "NICHT VORHANDEN") . "\n";
    echo "[" . ($keys->openai_api_key ? "OK" : "LEER") . "] OpenAI-Key: " . ($keys->openai_api_key ? substr($keys->openai_api_key, 0, 8) . "..." : "NICHT VORHANDEN") . "\n";
    echo "[" . ($keys->claude_api_key ? "OK" : "LEER") . "] Claude-Key: " . ($keys->claude_api_key ? substr($keys->claude_api_key, 0, 8) . "..." : "NICHT VORHANDEN") . "\n";
} catch (\Throwable $e) { echo "[FEHLER] AiKeyResolver: " . $e->getMessage() . "\n"; }

$anyKey = !empty($keys->gemini_api_key) || !empty($keys->openai_api_key) || !empty($keys->claude_api_key);
if (!$anyKey) { die("\nKEINE API-KEYS VERFUEGBAR — Auto-Reply kann nicht funktionieren!\n"); }

// 6. AiService: Model Resolution
try {
    $ai = new \Glulando\Services\AiService();
    $model = $ai->resolveModel(1, 'coaching');
    echo "[OK] Model: {$model}\n";
} catch (\Throwable $e) { echo "[FEHLER] AiService: " . $e->getMessage() . "\n"; }

// 7. Community AI Config
$cfg = $db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = 1");
echo "[" . ($cfg ? "OK" : "FEHLER") . "] community_ai_config: " . ($cfg ? "enabled={$cfg->enabled}, mode={$cfg->auto_reply_mode}" : "NICHT VORHANDEN") . "\n";

// 8. Credits
$credits = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = 1");
echo "[OK] WebApp Credits: " . ($credits->balance ?? 0) . "\n";

// 9. Admin-User
$admin = $db->queryOne("SELECT id, name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = 1 AND u.role = 'admin' LIMIT 1");
echo "[" . ($admin ? "OK" : "FEHLER") . "] Admin: " . ($admin ? "#{$admin->id} {$admin->name}" : "NICHT GEFUNDEN") . "\n";

// 10. Test AI Call
echo "\n--- TEST: KI-Call ---\n";
try {
    $sys = "Du bist ein Coach. Antworte kurz auf Deutsch.";
    $msgs = [['role' => 'user', 'content' => 'Kann man mit YouTube Geld verdienen?']];
    $result = $ai->chat($sys, $msgs, $model, 1, 0.7, 200);
    echo "[OK] KI-Antwort erhalten (" . strlen($result['content']) . " Zeichen):\n";
    echo "  > " . substr($result['content'], 0, 150) . "...\n";
    echo "  Model: " . ($result['model'] ?? $model) . ", Tokens: " . ($result['tokens_used'] ?? '?') . "\n";
} catch (\Throwable $e) {
    echo "[FEHLER] KI-Call fehlgeschlagen: " . $e->getMessage() . "\n";
    echo "  Klasse: " . get_class($e) . "\n";
    echo "  Datei: " . $e->getFile() . ":" . $e->getLine() . "\n";
}

// 11. Test buildAiReply
echo "\n--- TEST: buildAiReply ---\n";
try {
    $reply = \Glulando\Controllers\CommunityAiController::buildAiReply(
        1, 38, 'Hallo, das ist ein Test posts',
        'Kann man mit YouTube Geld verdienen?', 'Kunde Eins', 19
    );
    if ($reply) {
        echo "[OK] buildAiReply erfolgreich (" . strlen($reply) . " Zeichen):\n";
        echo "  > " . substr($reply, 0, 200) . "\n";
    } else {
        echo "[FEHLER] buildAiReply gab NULL zurueck (KI konnte nicht antworten)\n";
    }
} catch (\Throwable $e) {
    echo "[FEHLER] buildAiReply Exception: " . $e->getMessage() . "\n";
    echo "  Datei: " . $e->getFile() . ":" . $e->getLine() . "\n";
}

// 12. Queue-Status
echo "\n--- QUEUE STATUS ---\n";
$stats = $db->query("SELECT status, COUNT(*) as cnt FROM comment_auto_reply_queue GROUP BY status");
foreach ($stats as $s) echo "  {$s->status}: {$s->cnt}\n";

$lastFailed = $db->queryOne("SELECT id, comment_id, post_id, created_at, processed_at FROM comment_auto_reply_queue WHERE status = 'failed' ORDER BY id DESC LIMIT 1");
if ($lastFailed) echo "  Letzter Fehler: Queue #{$lastFailed->id}, Comment #{$lastFailed->comment_id}, Post #{$lastFailed->post_id} ({$lastFailed->processed_at})\n";

$lastDone = $db->queryOne("SELECT id, processed_at FROM comment_auto_reply_queue WHERE status = 'done' ORDER BY id DESC LIMIT 1");
if ($lastDone) echo "  Letzte Antwort: Queue #{$lastDone->id} ({$lastDone->processed_at})\n";

// 13. Crontab pruefen
echo "\n--- CRON CHECK ---\n";
$crontab = shell_exec('crontab -l 2>&1') ?: 'Keine Crontab';
if (str_contains($crontab, 'minutely') || str_contains($crontab, 'process-auto-replies')) {
    echo "[OK] Minutely Cron gefunden\n";
} else {
    echo "[WARNUNG] Kein minutely Cron gefunden!\n";
    echo "  Crontab Inhalt:\n";
    foreach (explode("\n", trim($crontab)) as $line) {
        if (str_contains($line, 'glulando')) echo "  > {$line}\n";
    }
    echo "\n  EMPFEHLUNG: Crontab eintragen:\n";
    echo "  * * * * * /usr/bin/php8.5 /home/glulando/htdocs/glulando.de/src/cron/run.php minutely >> /var/log/glulando-cron.log 2>&1\n";
}

echo "\n=== DIAGNOSE FERTIG ===\n";
