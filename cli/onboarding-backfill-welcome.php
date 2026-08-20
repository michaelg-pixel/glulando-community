<?php
/**
 * glulando.de — Onboarding Backfill v1.1 (20.08.2026)
 *
 * EINMALIGER Nachhol-Lauf fuer Member, die nie eine Community-Begruessung
 * bekommen haben (Ursache: OnboardingSequenceService Day-0 lief nur 1x/Tag
 * mit 2h-Fenster; siehe Service-Header v1.2).
 *
 * Bewusst KEIN Einzel-Post pro Member: bei ~46 Nachzueglern wuerde die
 * Vorstellungsrunde geflutet und echte Member-Vorstellungen nach unten
 * gedrueckt. Stattdessen EIN Sammel-Post + pro Member eine eigene
 * In-App-Notification und ein Push mit Deep-Link auf diesen Post.
 *
 * Danach werden alle als day_number=0 completed markiert -> der stuendliche
 * Runner begruesst sie nicht erneut, neue Member laufen normal weiter.
 *
 * v1.1: .env-Loader ergaenzt — ohne ihn liefen die DB-Credentials ins Leere.
 *
 * Aufruf:
 *   php8.5 cli/onboarding-backfill-welcome.php 1 --dry-run
 *   php8.5 cli/onboarding-backfill-welcome.php 1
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

$wid    = (int)($argv[1] ?? 1);
$dryRun = in_array('--dry-run', $argv, true);

try {
    $db = Database::getInstance();
} catch (\Throwable $e) {
    echo "FEHLER DB: " . $e->getMessage() . "\n"; exit(1);
}

echo "Onboarding-Backfill webapp #{$wid}" . ($dryRun ? ' [DRY-RUN]' : '') . "\n";

// 1) Unbegruesste Member (nur echte Community-Mitglieder)
$members = $db->query(
    "SELECT u.id, u.first_name, u.name
     FROM users u
     JOIN user_community_memberships m ON m.user_id = u.id AND m.webapp_id = ?
     WHERE u.status = 'active'
       AND u.role IN ('member','free')
       AND NOT EXISTS (
         SELECT 1 FROM agent_onboarding ao
         WHERE ao.webapp_id = ? AND ao.user_id = u.id AND ao.day_number = 0
       )
     ORDER BY u.created_at ASC
     LIMIT 100",
    [$wid, $wid]
);

if (empty($members)) { echo "Nichts zu tun.\n"; exit(0); }
echo "Gefunden: " . count($members) . " Member\n";

// 2) Experte + Space + Admin
$agent = $db->queryOne(
    "SELECT id, display_name, avatar_url FROM fake_community_members
     WHERE webapp_id = ? AND is_active = 1 AND specialty IS NOT NULL
     ORDER BY RAND() LIMIT 1",
    [$wid]
);
if (!$agent) { echo "ABBRUCH: kein aktiver KI-Experte fuer webapp {$wid}.\n"; exit(1); }

$space = $db->queryOne(
    "SELECT id FROM community_spaces WHERE webapp_id = ? AND status = 'active'
     AND (name LIKE '%vorstellung%' OR name LIKE '%willkommen%' OR name LIKE '%intro%' OR name LIKE '%welcome%')
     LIMIT 1",
    [$wid]
);
$spaceId = $space ? (int)$space->id : null;

$admin = $db->queryOne(
    "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
     WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
    [$wid]
);
if (!$admin) { echo "ABBRUCH: kein Admin-User fuer webapp {$wid}.\n"; exit(1); }
$adminId = (int)$admin->id;

// 3) Sammel-Post aufbauen
$names = [];
foreach ($members as $m) {
    $n = trim((string)($m->first_name ?: $m->name));
    if ($n !== '') $names[] = $n;
}
$names    = array_values(array_unique($names));
$nameList = implode(', ', array_slice($names, 0, 60));
if (count($names) > 60) $nameList .= ' und weitere';

$content = "Willkommen an alle neuen Mitglieder! 🎉\n\n"
    . "Ich bin {$agent->display_name} und begrüße euch hier ganz herzlich: {$nameList}.\n\n"
    . "**Damit du direkt starten kannst:**\n"
    . "✅ Stell dich kurz vor — wer bist du, woran arbeitest du gerade?\n"
    . "✅ Schreib einfach, was dich beschäftigt — unsere KI-Experten antworten dir\n"
    . "✅ Frag nach einem konkreten Plan, einer Checkliste oder einer Vorlage\n"
    . "✅ Nutze den KI-Coach-Chat für persönliche Begleitung\n\n"
    . "Antworte einfach unter diesem Beitrag — wir freuen uns auf dich! 👇";

if ($dryRun) {
    echo "--- Post-Vorschau ---\n{$content}\n---------------------\n";
    echo "Space: " . ($spaceId ?: 'Haupt-Feed') . " | Experte: {$agent->display_name}\n";
    echo "DRY-RUN: nichts geschrieben.\n";
    exit(0);
}

$postId = $db->insert(
    "INSERT INTO posts (webapp_id, user_id, content, space_id, fake_member_id,
      display_name_override, avatar_url_override, likes_count, comments_count,
      is_pinned, is_ai_generated, created_at, last_activity_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, 1, NOW(), NOW())",
    [$wid, $adminId, $content, $spaceId, $agent->id, $agent->display_name, $agent->avatar_url]
);
if (!$postId) { echo "ABBRUCH: Post konnte nicht erstellt werden.\n"; exit(1); }
echo "Sammel-Post #{$postId} erstellt.\n";

try {
    $db->insert(
        "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
         VALUES (?, ?, 'post', ?, ?, NOW())",
        [$wid, $agent->id, $postId, mb_substr($content, 0, 200)]
    );
    $db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$agent->id]);
} catch (\Throwable $e) {}

// 4) Pro Member: Notification + Push + Markierung
$link = "/dashboard?openPost={$postId}";
$msg  = "{$agent->display_name} hat dich in der Vorstellungsrunde begrüßt. Sag kurz Hallo!";
$push = new \Glulando\Services\PushService();
$ok = 0; $pushed = 0;

foreach ($members as $m) {
    $uid = (int)$m->id;
    try {
        $db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
             VALUES (?, ?, 'mention', ?, ?, ?, 0, NOW())",
            [$uid, $wid, '👋 Willkommen!', $msg, $link]
        );
        $db->insert(
            "INSERT INTO agent_onboarding (webapp_id, user_id, day_number, step_type, content, completed_at)
             VALUES (?, ?, 0, 'community_welcome_backfill', ?, NOW())",
            [$wid, $uid, mb_substr($content, 0, 2000)]
        );
        $ok++;
    } catch (\Throwable $e) {
        echo "  Fehler user #{$uid}: " . $e->getMessage() . "\n";
        continue;
    }
    try {
        $r = $push->sendToUser($uid, $wid, [
            'title' => '👋 Willkommen in der Community!',
            'body'  => $msg,
            'url'   => $link,
            'data'  => ['url' => $link, 'type' => 'welcome'],
            'tag'   => "welcome-{$postId}",
        ]);
        $pushed += (int)($r['sent'] ?? 0);
    } catch (\Throwable $e) {}
    usleep(120000);
}

echo "Fertig: {$ok} markiert, {$pushed} Pushes zugestellt.\n";
