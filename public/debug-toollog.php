<?php
/**
 * TEMP Debug — NACH GEBRAUCH LOESCHEN!
 * ?secret=tglog2026            -> Log-Tail
 * ?secret=tglog2026&ki=1       -> KI-Call-Test
 * ?secret=tglog2026&full=1     -> voller generate()-Pfad (deduct + insert, mit cleanup)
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

use Glulando\Core\Database;
use Glulando\Services\AiService;
use Glulando\Services\AiKeyResolver;
use Glulando\Services\CreditService;

$wid = 1; $uid = 18; // admin webapp 1

if (($_GET['full'] ?? '') === '1') {
    $db = Database::getInstance();
    $credits = new CreditService();
    try {
        echo "1) getCost...\n";
        $cost = $credits->getCost('tool_generate'); if ($cost <= 0) $cost = 5;
        echo "   cost=$cost balance=" . $credits->getBalance($uid, $wid) . " hasCredits=" . var_export($credits->hasCredits($uid,$wid,$cost),true) . "\n";

        echo "2) KI...\n";
        $ai = new AiService();
        $model = $ai->resolveModel($wid, 'coaching');
        $res = $ai->chat('Antworte NUR mit HTML von <!DOCTYPE html> bis </html>.',
            [['role'=>'user','content'=>'Simpler Zaehler mit Plus/Minus.']], $model, $wid, 0.4, 8000);
        // extractHtml nachbilden
        $c = $res['content']; $html = null;
        if (preg_match('/```html\s*(<!DOCTYPE.*?<\/html>)\s*```/si',$c,$m)) $html=trim($m[1]);
        elseif (preg_match('/(<!DOCTYPE.*?<\/html>)/si',$c,$m)) $html=trim($m[1]);
        echo "   html-extracted=" . ($html ? ('YES len='.strlen($html)) : 'NULL') . "\n";
        if (!$html) { echo "   -> waere 422\n"; exit; }

        echo "3) deduct...\n";
        $bal = $credits->deduct($uid, $wid, 'tool_generate', 'DEBUG test');
        echo "   deduct OK newBalance=$bal\n";

        echo "4) insert...\n";
        $slug = 'debug-test-' . substr(uniqid(),-4);
        $toolId = $db->insert(
            "INSERT INTO generated_tools (webapp_id, user_id, role, title, description, category, prompt, html_content, tool_slug, tool_type, linked_course_id, credits_used, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
            [$wid, null, 'admin', 'DEBUG Tool', 'debug', 'allgemein', 'debug prompt', $html, $slug, 'static', null, $cost]
        );
        echo "   insert OK id=$toolId\n";

        echo "5) cleanup...\n";
        $db->execute("DELETE FROM generated_tools WHERE id = ?", [$toolId]);
        $credits->add($uid, $wid, $cost, 'refund', 'DEBUG refund');
        echo "   cleanup OK (tool geloescht, credits zurueck)\n";
        echo "\n==> generate()-Pfad KOMPLETT OK. Fehler liegt NICHT im Backend.\n";
    } catch (\Throwable $e) {
        echo "\nEXCEPTION: " . get_class($e) . "\n" . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() . "\n";
        echo $e->getTraceAsString() . "\n";
    }
    exit;
}

if (($_GET['ki'] ?? '') === '1') {
    try {
        $keys = AiKeyResolver::resolve($wid);
        foreach (['gemini_api_key','claude_api_key','openai_api_key'] as $k)
            echo "$k: " . (empty($keys->$k)?'EMPTY':'SET') . "\n";
        $ai = new AiService(); $model = $ai->resolveModel($wid,'coaching');
        echo "model=$model\n";
        $res = $ai->chat('HTML only.', [['role'=>'user','content'=>'Zaehler.']], $model, $wid, 0.4, 8000);
        echo "OK model={$res['model']} len=" . strlen($res['content']) . "\n";
    } catch (\Throwable $e) { echo "EXC: ".$e->getMessage()."\n"; }
    exit;
}

$file = __DIR__ . '/../storage/logs/php-error.log';
if (!file_exists($file)) { die('log nicht gefunden'); }
echo implode("\n", array_slice(file($file, FILE_IGNORE_NEW_LINES), -80));
