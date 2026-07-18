<?php
/**
 * TEMP Debug — testet den KI-Call fuer webapp 1 direkt. NACH GEBRAUCH LOESCHEN!
 * Aufruf: /debug-toollog.php?secret=tglog2026        -> Log-Tail
 *         /debug-toollog.php?secret=tglog2026&ki=1    -> KI-Call-Test
 */
if (($_GET['secret'] ?? '') !== 'tglog2026') { http_response_code(403); die('Forbidden'); }
header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/../vendor/autoload.php';
if (file_exists(__DIR__ . '/../.env')) {
    foreach (file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) putenv(trim($line));
    }
}

if (($_GET['ki'] ?? '') === '1') {
    $wid = 1;
    try {
        $keys = \Glulando\Services\AiKeyResolver::resolve($wid);
        echo "KEYS webapp $wid:\n";
        foreach (['gemini_api_key','claude_api_key','openai_api_key','deepseek_api_key','groq_api_key','mistral_api_key'] as $k) {
            echo "  $k: " . (empty($keys->$k) ? 'EMPTY' : ('SET len=' . strlen($keys->$k))) . "\n";
        }
        $ai = new \Glulando\Services\AiService();
        $model = $ai->resolveModel($wid, 'coaching');
        echo "\nresolveModel(coaching) = $model\n\n";

        $sys = 'Antworte NUR mit gueltigem HTML. Beginne mit <!DOCTYPE html> und ende mit </html>.';
        $msgs = [['role' => 'user', 'content' => 'Erstelle einen simplen Zaehler mit Plus/Minus-Button.']];
        $t0 = microtime(true);
        $res = $ai->chat($sys, $msgs, $model, $wid, 0.4, 8000);
        $dt = round((microtime(true) - $t0) * 1000);
        echo "CHAT OK ({$dt}ms) model={$res['model']} tokens={$res['tokens_used']}\n";
        echo "content-len=" . strlen($res['content']) . "\n";
        echo "first120: " . substr($res['content'], 0, 120) . "\n";
        echo "has </html>: " . (str_contains($res['content'], '</html>') ? 'YES' : 'NO') . "\n";
    } catch (\Throwable $e) {
        echo "EXCEPTION: " . get_class($e) . "\n" . $e->getMessage() . "\n";
        echo $e->getFile() . ':' . $e->getLine() . "\n";
    }
    exit;
}

$file = __DIR__ . '/../storage/logs/php-error.log';
if (!file_exists($file)) { die('log nicht gefunden: ' . $file); }
$lines = file($file, FILE_IGNORE_NEW_LINES);
echo implode("\n", array_slice($lines, -80));
