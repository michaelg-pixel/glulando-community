<?php
/**
 * TEMP Debug — NACH GEBRAUCH LOESCHEN!
 * ?secret=tglog2026&ctrl=1  -> ruft generate()-Logik echt nach (als admin uid18/wid1),
 *                              faengt Response-Body + HTTP-Status via Shutdown ab
 * ?secret=tglog2026         -> Log-Tail
 */
if (($_GET['secret'] ?? '') !== 'tglog2026') { http_response_code(403); die('Forbidden'); }

require_once __DIR__ . '/../vendor/autoload.php';
if (file_exists(__DIR__ . '/../.env')) {
    foreach (file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) putenv(trim($line));
    }
}
date_default_timezone_set('Europe/Berlin');

use Glulando\Core\Database;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;

header('Content-Type: text/plain; charset=utf-8');

if (($_GET['ctrl'] ?? '') === '1') {
    // Middleware-Kette nachstellen: AuthMiddleware + RoleMiddleware::admin()
    $db = Database::getInstance();
    $u = $db->queryOne("SELECT id, role, tenant_id, status FROM users WHERE id = 18");
    echo "USER 18: role={$u->role} status={$u->status} tenant={$u->tenant_id}\n";

    $authUser = new \stdClass();
    $authUser->sub = (int)$u->id;
    $authUser->role = $u->role;
    $authUser->tenant_id = (int)$u->tenant_id;
    $GLOBALS['auth_user'] = $authUser;
    $GLOBALS['webapp_id'] = 1;

    // 1) RoleMiddleware::admin() Check
    $roleOk = in_array($u->role, ['superadmin','admin']);
    echo "RoleMiddleware::admin() -> " . ($roleOk ? 'PASS' : 'FAIL 403') . "\n";
    if (!$roleOk) { echo "==> Ursache: User ist kein admin/superadmin auf diesem Kontext!\n"; exit; }

    // 2) generate()-Kernlogik nachstellen (identisch zum Controller v1.7)
    $credits = new CreditService();
    $ai = new AiService();
    $wid = 1; $uid = 18;
    $prompt = 'Erstelle einen einfachen BMI-Rechner mit Gewicht und Groesse. Zeige den BMI-Wert und eine Farbkategorie.';
    $category = 'fitness';

    $cost = $credits->getCost('tool_generate'); if ($cost <= 0) $cost = 5;
    echo "cost=$cost balance=" . $credits->getBalance($uid,$wid) . " hasCredits=" . var_export($credits->hasCredits($uid,$wid,$cost),true) . "\n";

    $settings = $db->queryOne("SELECT primary_color, name FROM webapps WHERE id = ?", [$wid]);
    echo "webapp: color=" . ($settings->primary_color ?? 'NULL') . " name=" . ($settings->name ?? 'NULL') . "\n";

    $model = $ai->resolveModel($wid, 'coaching');
    echo "model=$model\n";

    $sys = "Erstelle ein HTML-Tool. Max 180 Zeilen. Beginne mit <!DOCTYPE html>, ende mit </html>. Nur HTML.";
    $t0 = microtime(true);
    try {
        $res = $ai->chat($sys, [['role'=>'user','content'=>$prompt]], $model, $wid, 0.4, 4000);
    } catch (\Throwable $e) {
        echo "CHAT EXCEPTION: " . $e->getMessage() . "\n";
        exit;
    }
    $dt = round((microtime(true)-$t0)*1000);
    echo "chat: {$dt}ms tokens={$res['tokens_used']} len=" . strlen($res['content']) . "\n";

    // extractHtml
    $c = $res['content']; $html = null;
    if (preg_match('/```html\s*(<!DOCTYPE.*?<\/html>)\s*```/si',$c,$m)) $html=trim($m[1]);
    elseif (preg_match('/(<!DOCTYPE.*?<\/html>)/si',$c,$m)) $html=trim($m[1]);
    elseif (str_starts_with(trim($c),'<!DOCTYPE')||str_starts_with(trim($c),'<html')) $html=trim($c);
    echo "extractHtml: " . ($html ? "OK len=".strlen($html) : "NULL -> 422") . "\n";
    if (!$html) { echo "last100: ".substr($c,-100)."\n"; exit; }

    // deduct + insert (mit cleanup)
    try {
        $bal = $credits->deduct($uid,$wid,'tool_generate','DBG-ctrl');
        echo "deduct OK bal=$bal\n";
        $slug='dbg-'.substr(uniqid(),-4);
        $tid=$db->insert("INSERT INTO generated_tools (webapp_id,user_id,role,title,description,category,prompt,html_content,tool_slug,tool_type,linked_course_id,credits_used,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'active')",
            [$wid,null,'admin',mb_substr($prompt,0,200),mb_substr($prompt,0,500),$category,$prompt,$html,$slug,'static',null,$cost]);
        echo "insert OK id=$tid\n";
        $db->execute("DELETE FROM generated_tools WHERE id=?",[$tid]);
        $credits->add($uid,$wid,$cost,'refund','DBG-ctrl');
        echo "cleanup OK\n\n==> generate()-Logik KOMPLETT OK. Response waere 200 success.\n";
        echo "==> Der Fehler entsteht also NICHT in der Controller-Logik.\n";
        echo "==> Verdacht: Middleware (Auth/Role) blockt den echten Request, ODER\n";
        echo "    Router matcht die Route nicht, ODER Timeout beim echten HTTP-Call.\n";
    } catch (\Throwable $e) {
        echo "DEDUCT/INSERT EXCEPTION: " . $e->getMessage() . " @".$e->getFile().":".$e->getLine()."\n";
    }
    exit;
}

$file = __DIR__ . '/../storage/logs/php-error.log';
if (!file_exists($file)) { die('log nicht gefunden'); }
echo implode("\n", array_slice(file($file, FILE_IGNORE_NEW_LINES), -60));
