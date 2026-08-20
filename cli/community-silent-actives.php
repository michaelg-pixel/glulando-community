<?php
/**
 * cli/community-silent-actives.php — Stille Mitleser v1.0 (20.08.2026)
 *
 * Listet Community-Mitglieder, die regelmaessig reinschauen (last_seen_at),
 * aber wenig oder gar nichts schreiben. Das sind die Leute, die eine
 * persoenliche Ansprache am ehesten aktiviert.
 *
 * Prioritaeten:
 *   A = hat schon mind. 1 Beitrag/Kommentar + war zuletzt aktiv  -> Huerde genommen
 *   B = 0 Beitraege, in den letzten 48h online                   -> heisser Kandidat
 *   C = 0 Beitraege, letzter Besuch laenger her                  -> lauwarm
 *
 * Aufruf:
 *   php8.5 cli/community-silent-actives.php            (webapp 1, 7 Tage)
 *   php8.5 cli/community-silent-actives.php 1 14       (webapp 1, 14 Tage)
 *   php8.5 cli/community-silent-actives.php 1 7 --csv  (CSV zum Kopieren)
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

use Glulando\Core\Database;

$args = array_values(array_filter(array_slice($argv, 1), fn($a) => !str_starts_with($a, '--')));
$wid  = (int)($args[0] ?? 1);
$days = (int)($args[1] ?? 7);
if ($wid  <= 0) $wid  = 1;
if ($days <= 0) $days = 7;
$asCsv = in_array('--csv', $argv, true);

try {
    $db = Database::getInstance();
} catch (\Throwable $e) {
    echo "FEHLER DB: " . $e->getMessage() . "\n"; exit(1);
}

$rows = $db->query(
    "SELECT
        u.id,
        COALESCE(NULLIF(TRIM(u.first_name), ''), NULLIF(TRIM(u.name), ''), '?') AS vorname,
        u.email,
        u.last_seen_at,
        u.created_at,
        TIMESTAMPDIFF(HOUR, u.last_seen_at, UTC_TIMESTAMP()) AS h_seit_besuch,
        (SELECT COUNT(*) FROM posts p
          WHERE p.user_id = u.id AND p.webapp_id = ?
            AND (p.is_ai_generated IS NULL OR p.is_ai_generated = 0)
            AND p.fake_member_id IS NULL) AS posts,
        (SELECT COUNT(*) FROM comments c
          JOIN posts p2 ON p2.id = c.post_id AND p2.webapp_id = ?
          WHERE c.user_id = u.id AND c.fake_member_id IS NULL) AS kommentare
     FROM user_community_memberships m
     JOIN users u ON u.id = m.user_id
     WHERE m.webapp_id = ?
       AND u.status = 'active'
       AND u.role IN ('member','free')
       AND u.email NOT LIKE '%+%'
       AND u.last_seen_at IS NOT NULL
       AND u.last_seen_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL {$days} DAY)
     ORDER BY u.last_seen_at DESC
     LIMIT 200",
    [$wid, $wid, $wid]
);

if (empty($rows)) {
    echo "Keine aktiven Mitleser in den letzten {$days} Tagen (webapp {$wid}).\n";
    exit(0);
}

$buckets = ['A' => [], 'B' => [], 'C' => []];
foreach ($rows as $r) {
    $beitraege = (int)$r->posts + (int)$r->kommentare;
    $h = (int)$r->h_seit_besuch;
    if ($beitraege > 0)      $prio = 'A';
    elseif ($h <= 48)        $prio = 'B';
    else                     $prio = 'C';
    $r->beitraege = $beitraege;
    $buckets[$prio][] = $r;
}

$fmtZeit = function ($h) {
    if ($h < 1)  return 'gerade eben';
    if ($h < 24) return "vor {$h}h";
    return 'vor ' . intdiv($h, 24) . 'd';
};

if ($asCsv) {
    echo "prio;id;vorname;email;zuletzt_online;beitraege\n";
    foreach ($buckets as $prio => $list) {
        foreach ($list as $r) {
            echo sprintf(
                "%s;%d;%s;%s;%s;%d\n",
                $prio, (int)$r->id, str_replace(';', ',', $r->vorname),
                $r->email, $fmtZeit((int)$r->h_seit_besuch), $r->beitraege
            );
        }
    }
    exit(0);
}

$labels = [
    'A' => 'A — hat schon geschrieben (erste Huerde genommen)',
    'B' => 'B — stumm, aber in den letzten 48h online',
    'C' => 'C — stumm, letzter Besuch laenger her',
];

$gesamt = count($rows);
$stumm  = count($buckets['B']) + count($buckets['C']);

echo "\n=== Stille Mitleser — WebApp #{$wid}, letzte {$days} Tage ===\n";
echo "{$gesamt} Mitglieder aktiv, davon {$stumm} ohne einen einzigen Beitrag\n";

foreach ($buckets as $prio => $list) {
    if (empty($list)) continue;
    echo "\n" . $labels[$prio] . "  (" . count($list) . ")\n";
    echo str_repeat('-', 72) . "\n";
    foreach ($list as $r) {
        echo sprintf(
            "  #%-4d %-16s %-32s %-13s %s\n",
            (int)$r->id,
            mb_strimwidth($r->vorname, 0, 16, ''),
            mb_strimwidth((string)$r->email, 0, 32, ''),
            $fmtZeit((int)$r->h_seit_besuch),
            $r->beitraege > 0 ? "{$r->beitraege} Beitr." : ''
        );
    }
}

echo "\nNaechster Schritt: A und B einzeln anschreiben (kein Newsletter).\n";
echo "CSV-Export: php8.5 cli/community-silent-actives.php {$wid} {$days} --csv\n\n";
