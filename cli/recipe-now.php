<?php
/**
 * glulando.de — CLI: Tagesrezept sofort erzeugen (v1.1)
 * v1.1 (25.07.2026): BUGFIX JSON-Spalte — posts.metadata ist vom Typ JSON,
 *      das LIKE-Muster hat nie gematcht (weder beim Loeschen noch in der
 *      Kontrollausgabe). Jetzt JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.type')).
 *
 * Zweck: nach einem Update sofort ein neues Tagesrezept posten, ohne auf den
 * naechsten Cron-Lauf zu warten.
 *
 * Aufruf:
 *   php8.5 /home/glulando/htdocs/glulando.de/cli/recipe-now.php
 *   php8.5 cli/recipe-now.php --replace            (heutiges Rezept ersetzen)
 *   php8.5 cli/recipe-now.php --replace --webapp=1 (nur eine Community)
 *
 * Hinweis: DailyRecipePostService::cronRun() postet nur zwischen 08:00 und
 * 13:59 Serverzeit — ausserhalb des Fensters passiert nichts.
 */

require_once __DIR__ . '/../vendor/autoload.php';

$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$k])) { $_ENV[$k] = $v; putenv("{$k}={$v}"); }
    }
}

const RECIPE_TYPE_SQL = "JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.type')) = 'daily_recipe'";

$replace = in_array('--replace', $argv, true);
$wid = null;
foreach ($argv as $a) {
    if (preg_match('/^--webapp=(\d+)$/', $a, $m)) $wid = (int)$m[1];
}

echo "==== Tagesrezept manuell ====\n";
echo "Serverzeit: " . date('Y-m-d H:i') . "\n";

try {
    $db = \Glulando\Core\Database::getInstance();

    if ($replace) {
        $sql = "SELECT id, webapp_id FROM posts
                WHERE is_ai_generated = 1 AND DATE(created_at) = CURDATE()
                  AND " . RECIPE_TYPE_SQL;
        $params = [];
        if ($wid) { $sql .= " AND webapp_id = ?"; $params[] = $wid; }
        $rows = $db->query($sql, $params);
        foreach ($rows as $r) {
            $db->execute("DELETE FROM post_bookmarks WHERE post_id = ?", [$r->id]);
            $db->execute("DELETE FROM comments WHERE post_id = ?", [$r->id]);
            $db->execute("DELETE FROM likes WHERE post_id = ?", [$r->id]);
            $db->execute("DELETE FROM posts WHERE id = ?", [$r->id]);
            echo "  geloescht: Post #{$r->id} (Webapp {$r->webapp_id})\n";
        }
        if (!$rows) echo "  kein heutiges Tagesrezept gefunden.\n";
    }

    $hour = (int)date('G');
    if ($hour < 8 || $hour > 13) {
        echo "Ausserhalb des Post-Fensters (08:00-13:59) — es wird nichts gepostet.\n";
        exit(0);
    }

    $count = \Glulando\Services\DailyRecipePostService::cronRun();
    echo "Neue Tagesrezepte: {$count}\n";

    $rows = $db->query(
        "SELECT id, webapp_id, space_id, media_url, LEFT(content, 60) AS head
         FROM posts
         WHERE is_ai_generated = 1 AND DATE(created_at) = CURDATE()
           AND " . RECIPE_TYPE_SQL . "
         ORDER BY id DESC"
    );
    foreach ($rows as $r) {
        printf("  #%d Webapp %d Space %s Bild: %s | %s\n",
            $r->id, $r->webapp_id, $r->space_id ?: '-', $r->media_url ? 'ja' : 'nein',
            trim(str_replace("\n", ' ', $r->head)));
    }
    echo "Fertig.\n";
} catch (\Throwable $e) {
    echo "FEHLER: " . $e->getMessage() . "\n";
    exit(1);
}
