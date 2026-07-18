<?php
/**
 * TEMP Debug — NACH GEBRAUCH LOESCHEN!
 * ?secret=tglog2026&ctrl=1  -> ruft ToolGeneratorController::generate() echt auf,
 *                              faengt Output + HTTP-Status ab (als admin uid18/wid1)
 * ?secret=tglog2026&real=1  -> KI mit echten Prompts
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

if (($_GET['ctrl'] ?? '') === '1') {
    // auth_user + webapp_id simulieren wie nach Middleware
    $db = Database::getInstance();
    $u = $db->queryOne("SELECT id, role, tenant_id FROM users WHERE id = 18");
    $authUser = new \stdClass();
    $authUser->sub = (int)$u->id;
    $authUser->role = $u->role;
    $authUser->tenant_id = (int)$u->tenant_id;
    $GLOBALS['auth_user'] = $authUser;
    $GLOBALS['webapp_id'] = 1;

    // JSON-Input faken (Controller liest php://input — das geht hier nicht,
    // daher patchen wir via $_POST-Fallback? Nein: getJsonInput liest stream.
    // Loesung: wir rufen generate() NICHT direkt, sondern bauen den Ablauf mit
    // einem echten Prompt nach und fangen Response ab.)
    // -> Wir setzen einen globalen Override fuer den Input.
    $GLOBALS['__debug_input'] = [
        'prompt'   => 'Erstelle einen einfachen BMI-Rechner mit Gewicht und Groesse. Zeige den BMI-Wert und eine Farbkategorie.',
        'category' => 'fitness',
        'tool_type'=> 'static',
    ];

    // Output + Status abfangen: Response ruft exit -> register_shutdown
    $capturedStatus = null;
    register_shutdown_function(function() {
        $code = http_response_code();
        fwrite(STDERR, "");
        // Nichts — wir lesen Status unten anders
    });

    ob_start();
    $status = 0;
    try {
        // Controller mit ueberschriebenem getJsonInput via anonyme Subklasse
        $ctrl = new class extends \Glulando\Controllers\ToolGeneratorController {
            protected function getJsonInput(): array {
                return $GLOBALS['__debug_input'] ?? [];
            }
        };
        // generate() endet mit Response::* -> exit. Damit wir danach weiterlaufen,
        // koennen wir exit nicht abfangen. Also Status VOR exit lesen ist nicht moeglich.
        // Workaround: wir rufen generate() in einem Shutdown-sicheren Kontext.
        $ctrl->generate([]);
        $status = http_response_code();
    } catch (\Throwable $e) {
        $out = ob_get_clean();
        header('Content-Type: text/plain; charset=utf-8');
        echo "EXCEPTION (kein exit): " . get_class($e) . "\n" . $e->getMessage() . "\n";
        echo $e->getFile() . ':' . $e->getLine() . "\n";
        echo "Bisheriger Output:\n" . $out . "\n";
        exit;
    }
    // Falls generate() NICHT mit exit endete (unwahrscheinlich):
    $out = ob_get_clean();
    header('Content-Type: text/plain; charset=utf-8');
    echo "STATUS=$status\nOUTPUT:\n$out\n";
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
$file = __DIR__ . '/../storage/logs/php-error.log';
if (!file_exists($file)) { die('log nicht gefunden'); }
echo implode("\n", array_slice(file($file, FILE_IGNORE_NEW_LINES), -60));
