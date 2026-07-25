<?php
/**
 * glulando.de — CLI: Tagesrezept sofort erzeugen (v1.2)
 * v1.2 (25.07.2026): + --seed=N — erzeugt N zusaetzliche Rezepte sofort
 *      (ignoriert Tagessperre und Zeitfenster). Zum Auffuellen der Sammlung,
 *      damit der KI-Wochenplan (ab 5 Rezepten) getestet werden kann.
 *      Kostet pro Rezept 1 KI-Text-Call + 1 Bild (Credits).
 * v1.1 (25.07.2026): BUGFIX JSON-Spalte statt LIKE.
 *
 * Aufruf:
 *   php8.5 cli/recipe-now.php                       (regulaerer Lauf, 08-13 Uhr)
 *   php8.5 cli/recipe-now.php --replace --webapp=1  (heutiges Rezept ersetzen)
 *   php8.5 cli/recipe-now.php --seed=4 --webapp=1   (4 Rezepte sofort erzeugen)
 *   php8.5 cli/recipe-now.php --list --webapp=1     (nur anzeigen, nichts tun)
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
$listOnly = in_array('--list', $argv, true);
$wid = null; $seed = 0;
foreach ($argv as $a) {
    if (preg_match('/^--webapp=(\d+)$/', $a, $m)) $wid = (int)$m[1];
    if (preg_match('/^--seed=(\d+)$/', $a, $m))   $seed = (int)$m[1];
}

echo "==== Tagesrezept manuell ====\n";
echo "Serverzeit: " . date('Y-m-d H:i') . "\n";

try {
    $db = \Glulando\Core\Database::getInstance();

    if ($replace && !$listOnly) {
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

    if ($seed > 0 && !$listOnly) {
        if (!$wid) {
            echo "FEHLER: --seed braucht --webapp=ID\n";
            exit(1);
        }
        echo "Seeding: erzeuge {$seed} Rezept(e) fuer Webapp {$wid} …\n";
        $made = \Glulando\Services\DailyRecipePostService::seed($wid, $seed);
        echo "  erstellt: {$made}\n";
    } elseif (!$listOnly) {
        $hour = (int)date('G');
        if ($hour < 8 || $hour > 13) {
            echo "Ausserhalb des Post-Fensters (08:00-13:59) — kein regulaerer Lauf.\n";
        } else {
            $count = \Glulando\Services\DailyRecipePostService::cronRun();
            echo "Neue Tagesrezepte: {$count}\n";
        }
    }

    // Kontrollausgabe: was ist aktuell fuer den Wochenplan nutzbar?
    $sql = "SELECT id, webapp_id, space_id, media_url, created_at,
                   JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.title')) AS titel,
                   JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.nutrition.kcal')) AS kcal
            FROM posts
            WHERE is_ai_generated = 1 AND archived_at IS NULL AND " . RECIPE_TYPE_SQL;
    $params = [];
    if ($wid) { $sql .= " AND webapp_id = ?"; $params[] = $wid; }
    $sql .= " ORDER BY id DESC LIMIT 40";
    $rows = $db->query($sql, $params);

    echo "\nGesammelte Rezepte: " . count($rows) . " (ab 5 ist der Wochenplan nutzbar)\n";
    foreach ($rows as $r) {
        printf("  #%d  %s  Space %s  Bild:%s  %s kcal  %s\n",
            $r->id, substr((string)$r->created_at, 0, 10), $r->space_id ?: '-',
            $r->media_url ? 'ja' : 'nein', $r->kcal ?: '?',
            $r->titel ?: '(ohne Titel)');
    }
    echo "Fertig.\n";
} catch (\Throwable $e) {
    echo "FEHLER: " . $e->getMessage() . "\n";
    exit(1);
}
