<?php
/**
 * TEMP Debug — NACH GEBRAUCH LOESCHEN!
 * ?secret=tglog2026            -> Log-Tail
 * ?secret=tglog2026&ki=1       -> KI simpel
 * ?secret=tglog2026&full=1     -> voller generate()-Pfad
 * ?secret=tglog2026&real=1     -> KI mit echtem Kalorie-Rechner-Prompt (5x)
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

$wid = 1; $uid = 18;

function extractHtml(string $content): ?string {
    if (preg_match('/```html\s*(<!DOCTYPE.*?<\/html>)\s*```/si', $content, $m)) return trim($m[1]);
    if (preg_match('/(<!DOCTYPE.*?<\/html>)/si', $content, $m)) return trim($m[1]);
    $t = trim($content);
    if (str_starts_with($t, '<!DOCTYPE') || str_starts_with($t, '<html')) return $t;
    return null;
}

if (($_GET['real'] ?? '') === '1') {
    $ai = new AiService();
    $model = $ai->resolveModel($wid, 'coaching');
    $sys = <<<P
Du bist ein professioneller Frontend-Entwickler. Erstelle ein vollstaendiges, lauffaehiges HTML/CSS/JS Tool als EINE EINZIGE HTML-Datei.
REGELN:
- Reines HTML5 + CSS3 + Vanilla JavaScript — KEINE externen Libraries
- Mobile-first, voll responsiv
- Primaerfarbe: #6366f1
- Deutsche Texte
ANTWORT-FORMAT: Antworte NUR mit dem HTML-Code. Beginne mit <!DOCTYPE html> und ende mit </html>.
P;
    $prompts = [
        'Erstelle einen Kalorie-Rechner der BMR und TDEE berechnet. Eingaben: Alter, Geschlecht, Gewicht (kg), Groesse (cm), Aktivitaetslevel (1-5). Zeige das Ergebnis mit Farbskala und Empfehlung.',
        'Erstelle ein 8-Fragen Quiz das den Persoenlichkeitstyp bestimmt (4 Typen). Jede Frage hat 4 Antworten. Am Ende: Typ-Name, Beschreibung, Staerken, passende Empfehlung.',
        'Erstelle einen 30-Tage Habit-Tracker. Der User gibt eine Gewohnheit ein und kann jeden Tag abhaken. Zeige Streak, Erfolgsquote in Prozent und motivierende Nachrichten.',
    ];
    foreach ($prompts as $i => $p) {
        echo "=== Prompt " . ($i+1) . " ===\n";
        try {
            $t0 = microtime(true);
            $res = $ai->chat($sys, [['role'=>'user','content'=>$p]], $model, $wid, 0.4, 8000);
            $dt = round((microtime(true)-$t0)*1000);
            $html = extractHtml($res['content']);
            echo "  {$dt}ms model={$res['model']} tokens={$res['tokens_used']} contentLen=" . strlen($res['content']) . "\n";
            echo "  html-extract: " . ($html ? ('OK len='.strlen($html)) : '!!! NULL -> 422 !!!') . "\n";
            echo "  endsWith </html>: " . (str_contains($res['content'],'</html>')?'YES':'NO (truncated!)') . "\n";
            if (!$html) echo "  last80: ..." . substr($res['content'], -80) . "\n";
        } catch (\Throwable $e) {
            echo "  EXCEPTION: " . $e->getMessage() . "\n";
        }
    }
    exit;
}

if (($_GET['full'] ?? '') === '1') {
    $db = Database::getInstance(); $credits = new CreditService();
    try {
        $cost = $credits->getCost('tool_generate'); if ($cost<=0) $cost=5;
        echo "cost=$cost bal=".$credits->getBalance($uid,$wid)." has=".var_export($credits->hasCredits($uid,$wid,$cost),true)."\n";
        $ai=new AiService(); $model=$ai->resolveModel($wid,'coaching');
        $res=$ai->chat('HTML von <!DOCTYPE html> bis </html>.',[['role'=>'user','content'=>'Zaehler.']],$model,$wid,0.4,8000);
        $html=extractHtml($res['content']); echo "html=".($html?'OK':'NULL')."\n";
        if(!$html){echo "422\n";exit;}
        $bal=$credits->deduct($uid,$wid,'tool_generate','DBG'); echo "deduct OK $bal\n";
        $slug='dbg-'.substr(uniqid(),-4);
        $tid=$db->insert("INSERT INTO generated_tools (webapp_id,user_id,role,title,description,category,prompt,html_content,tool_slug,tool_type,linked_course_id,credits_used,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'active')",[$wid,null,'admin','DBG','d','allgemein','p',$html,$slug,'static',null,$cost]);
        echo "insert OK $tid\n";
        $db->execute("DELETE FROM generated_tools WHERE id=?",[$tid]); $credits->add($uid,$wid,$cost,'refund','DBG');
        echo "OK komplett\n";
    } catch(\Throwable $e){ echo "EXC: ".$e->getMessage()." @".$e->getFile().":".$e->getLine()."\n"; }
    exit;
}

if (($_GET['ki'] ?? '') === '1') {
    try {
        $ai=new AiService(); $model=$ai->resolveModel($wid,'coaching'); echo "model=$model\n";
        $res=$ai->chat('HTML only.',[['role'=>'user','content'=>'Zaehler.']],$model,$wid,0.4,8000);
        echo "OK len=".strlen($res['content'])."\n";
    } catch(\Throwable $e){ echo "EXC: ".$e->getMessage()."\n"; }
    exit;
}

$file = __DIR__ . '/../storage/logs/php-error.log';
if (!file_exists($file)) { die('log nicht gefunden'); }
echo implode("\n", array_slice(file($file, FILE_IGNORE_NEW_LINES), -80));
