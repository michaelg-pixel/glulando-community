<?php
/**
 * glulando.de — Orphan Cleanup Runner v1.0.1
 * v1.0.1: Quote-Mismatch (Parse Error) in Bookmarks-Zeile behoben
 *
 * Standalone-Cron (NICHT in run.php eingebunden, laeuft eigenstaendig):
 * Entfernt verwaiste Zeilen, die durch User- oder Webapp-Loeschungen
 * ohne vollstaendige Cascade entstehen (Safety-Net fuer ALLE Loesch-Pfade).
 *
 * Hintergrund (Bug-Scan 02.07.2026): 3.740 Orphans gefunden —
 * user_community_memberships, gamification_points, course_enrollments,
 * notifications (User-Delete) sowie posts + Abhaengigkeiten (Webapp-Delete).
 *
 * Crontab (taeglich 04:30):
 * 30 4 * * * php /home/glulando/htdocs/glulando.de/src/cron/orphan-cleanup-runner.php >> /var/log/glulando-orphan-cleanup.log 2>&1
 */

require_once __DIR__ . '/../../vendor/autoload.php';

// .env laden (gleiches Muster wie run.php)
$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

use Glulando\Core\Database;

// File-Lock gegen Parallel-Laeufe
$lockFile = sys_get_temp_dir() . '/glulando_orphan_cleanup.lock';
$fp = @fopen($lockFile, 'c');
if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
    if ($fp) fclose($fp);
    echo "Orphan-Cleanup: laeuft bereits, skip.\n";
    exit(0);
}

try {
    $db = Database::getInstance();
    $total = 0;

    $run = function (string $label, string $sql) use ($db, &$total): void {
        try {
            $n = $db->execute($sql);
            if ($n > 0) { echo "  {$label}: {$n}\n"; $total += $n; }
        } catch (\Throwable $e) {
            echo "  {$label} Error: " . $e->getMessage() . "\n";
        }
    };

    echo "Orphan-Cleanup " . date('Y-m-d H:i') . "\n";

    // ── User-Orphans (User geloescht, Referenzen uebrig) ──
    $run('Memberships (User)',   "DELETE m FROM user_community_memberships m LEFT JOIN users u ON u.id = m.user_id WHERE u.id IS NULL");
    $run('Gamification-Points',  "DELETE g FROM gamification_points g LEFT JOIN users u ON u.id = g.user_id WHERE u.id IS NULL");
    $run('User-Gamification',    "DELETE g FROM user_gamification g LEFT JOIN users u ON u.id = g.user_id WHERE u.id IS NULL");
    $run('Course-Enrollments',   "DELETE ce FROM course_enrollments ce LEFT JOIN users u ON u.id = ce.user_id WHERE u.id IS NULL");
    $run('Course-Progress',      "DELETE cp FROM course_progress cp LEFT JOIN users u ON u.id = cp.user_id WHERE u.id IS NULL");
    $run('Notifications',        "DELETE n FROM notifications n LEFT JOIN users u ON u.id = n.user_id WHERE u.id IS NULL");
    $run('Member-Points',        "DELETE mp FROM member_points mp LEFT JOIN users u ON u.id = mp.user_id WHERE u.id IS NULL");
    $run('Push-Subscriptions',   "DELETE ps FROM push_subscriptions ps LEFT JOIN users u ON u.id = ps.user_id WHERE u.id IS NULL");

    // ── Webapp-Orphans (Community geloescht, Content uebrig) ──
    // Reihenfolge wichtig: erst Abhaengigkeiten der Posts, dann Posts selbst.
    $run('Comments (tote Posts)',   "DELETE c FROM comments c JOIN posts p ON p.id = c.post_id LEFT JOIN webapps w ON w.id = p.webapp_id WHERE w.id IS NULL");
    $run('Likes (tote Posts)',      "DELETE l FROM likes l JOIN posts p ON p.id = l.post_id LEFT JOIN webapps w ON w.id = p.webapp_id WHERE w.id IS NULL");
    $run('Bookmarks (tote Posts)',  "DELETE b FROM post_bookmarks b JOIN posts p ON p.id = b.post_id LEFT JOIN webapps w ON w.id = p.webapp_id WHERE w.id IS NULL");
    $run('Poll-Votes (tote Posts)', "DELETE v FROM post_poll_votes v JOIN posts p ON p.id = v.post_id LEFT JOIN webapps w ON w.id = p.webapp_id WHERE w.id IS NULL");
    $run('RSVPs (tote Posts)',      "DELETE r FROM post_rsvps r JOIN posts p ON p.id = r.post_id LEFT JOIN webapps w ON w.id = p.webapp_id WHERE w.id IS NULL");
    $run('Posts (tote Webapps)',    "DELETE p FROM posts p LEFT JOIN webapps w ON w.id = p.webapp_id WHERE w.id IS NULL");
    $run('Memberships (Webapp)',    "DELETE m FROM user_community_memberships m LEFT JOIN webapps w ON w.id = m.webapp_id WHERE w.id IS NULL");
    $run('Space-Members (Webapp)',  "DELETE sm FROM community_space_members sm JOIN community_spaces s ON s.id = sm.space_id LEFT JOIN webapps w ON w.id = s.webapp_id WHERE w.id IS NULL");
    $run('Spaces (tote Webapps)',   "DELETE s FROM community_spaces s LEFT JOIN webapps w ON w.id = s.webapp_id WHERE w.id IS NULL");

    echo "Fertig. Gesamt: {$total} Zeilen entfernt.\n";
} finally {
    flock($fp, LOCK_UN);
    fclose($fp);
}
