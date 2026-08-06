<?php
/**
 * glulando.de — Webapp/Community Cloner v1.1
 *
 * v1.1: .env-Loader nutzt jetzt putenv() — config/database.php liest via getenv().
 *
 * Dupliziert eine komplette Community (Webapp) inkl. Spaces, Posts, Kommentare,
 * Kurse, KI-Experten, Knowledge-Base, Tools, Gamification, Landingpages, Webinare.
 * ECHTE Mitglieder werden NICHT kopiert (nur der Admin-User wird Mitglied).
 *
 * AUFRUF (auf VPS):
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/clone-webapp.php --src=1 --subdomain=leicht-ab-40 --name="Leicht ab 40" --admin-user=18 --dry-run
 *   (dann ohne --dry-run erneut)
 *
 * Der Ziel-Tenant ist identisch mit dem Quell-Tenant (keine Tenant-Migration).
 * Idempotenz: NICHT idempotent — pro Lauf entsteht eine neue Webapp.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos(trim($line), '#') === 0 || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if ($k === '') continue;
        $_ENV[$k] = $v;
        putenv($k . '=' . $v);
    }
}

use Glulando\Core\Database;

$args      = getopt('', ['src::', 'subdomain:', 'name:', 'admin-user::', 'dry-run']);
$SRC       = isset($args['src']) ? (int)$args['src'] : 1;
$SUB       = strtolower(trim((string)($args['subdomain'] ?? '')));
$NAME      = trim((string)($args['name'] ?? ''));
$ADMIN     = isset($args['admin-user']) ? (int)$args['admin-user'] : 0;
$DRY       = isset($args['dry-run']);

if (!preg_match('/^[a-z0-9\-]{3,32}$/', $SUB)) { fwrite(STDERR, "FEHLER: --subdomain ungueltig\n"); exit(1); }
if (strlen($NAME) < 2)                          { fwrite(STDERR, "FEHLER: --name fehlt\n"); exit(1); }
if ($ADMIN < 1)                                 { fwrite(STDERR, "FEHLER: --admin-user fehlt\n"); exit(1); }

$db  = Database::getInstance();
$pdo = $db->getPdo();

echo "=== Webapp-Cloner v1.1 ===\n";
echo "Quelle: webapp #{$SRC}  ->  Ziel: '{$NAME}' ({$SUB}.glulando.de)\n";
if ($DRY) echo "*** DRY RUN — keine Aenderungen ***\n";
echo "\n";

/** Spalten-Metadaten (gecached) */
function tableMeta(\PDO $pdo, string $t): ?array
{
    static $cache = [];
    if (array_key_exists($t, $cache)) return $cache[$t];
    $st = $pdo->prepare("SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $st->execute([$t]);
    $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
    if (!$rows) return $cache[$t] = null;
    $cols = []; $auto = null;
    foreach ($rows as $r) {
        $cols[] = $r['COLUMN_NAME'];
        if (stripos((string)$r['EXTRA'], 'auto_increment') !== false) $auto = $r['COLUMN_NAME'];
    }
    return $cache[$t] = ['cols' => $cols, 'auto' => $auto ?: 'id'];
}

/**
 * Klont eine Tabelle. $spec:
 *   table   string
 *   map     string|null  Name der ID-Map die befuellt wird
 *   parent  ['col'=>..,'map'=>..]  wenn Tabelle kein webapp_id hat
 *   remap   [spalte => mapName]
 *   set     [spalte => fixerWert]
 */
function cloneSpec(\PDO $pdo, array $spec, array &$maps, int $src, int $new, int $admin, bool $dry): array
{
    $t = $spec['table'];
    $meta = tableMeta($pdo, $t);
    if (!$meta) return ['ok' => 0, 'fail' => 0, 'note' => 'Tabelle fehlt'];

    $auto  = $meta['auto'];
    $cols  = $meta['cols'];
    $remap = $spec['remap'] ?? [];

    if (!empty($spec['parent'])) {
        $pmap = $maps[$spec['parent']['map']] ?? [];
        if (!$pmap) return ['ok' => 0, 'fail' => 0, 'note' => 'kein Parent'];
        $ids   = array_keys($pmap);
        $ph    = implode(',', array_fill(0, count($ids), '?'));
        $st    = $pdo->prepare("SELECT * FROM `{$t}` WHERE `{$spec['parent']['col']}` IN ({$ph}) ORDER BY `{$auto}` ASC");
        $st->execute($ids);
        $remap[$spec['parent']['col']] = $spec['parent']['map'];
    } else {
        if (!in_array('webapp_id', $cols, true)) return ['ok' => 0, 'fail' => 0, 'note' => 'kein webapp_id'];
        $st = $pdo->prepare("SELECT * FROM `{$t}` WHERE webapp_id = ? ORDER BY `{$auto}` ASC");
        $st->execute([$src]);
    }

    $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
    if (!$rows) return ['ok' => 0, 'fail' => 0];
    if ($dry)  return ['ok' => count($rows), 'fail' => 0, 'note' => 'dry'];

    $insCols = array_values(array_filter($cols, fn($c) => $c !== $auto));
    $ph      = implode(',', array_fill(0, count($insCols), '?'));
    $sqlIns  = "INSERT INTO `{$t}` (`" . implode('`,`', $insCols) . "`) VALUES ({$ph})";
    $ins     = $pdo->prepare($sqlIns);

    $ok = 0; $fail = 0; $errs = [];
    foreach ($rows as $row) {
        $vals = [];
        foreach ($insCols as $c) {
            $v = $row[$c] ?? null;
            if ($c === 'webapp_id') {
                $v = $new;
            } elseif (isset($remap[$c])) {
                $v = ($v !== null && isset($maps[$remap[$c]][(int)$v])) ? $maps[$remap[$c]][(int)$v] : null;
            } elseif (in_array($c, ['user_id', 'created_by', 'author_user_id', 'admin_user_id'], true) && $v !== null) {
                $v = $admin;
            }
            if (array_key_exists($c, $spec['set'] ?? [])) $v = $spec['set'][$c];
            $vals[] = $v;
        }
        try {
            $ins->execute($vals);
            if (!empty($spec['map'])) {
                $maps[$spec['map']][(int)$row[$auto]] = (int)$pdo->lastInsertId();
            }
            $ok++;
        } catch (\Throwable $e) {
            $fail++;
            if (count($errs) < 2) $errs[] = substr($e->getMessage(), 0, 120);
        }
    }
    return ['ok' => $ok, 'fail' => $fail, 'note' => $errs ? implode(' | ', $errs) : ''];
}

// ---------------------------------------------------------------- Quelle laden
$srcApp = $db->queryOne("SELECT * FROM webapps WHERE id = ?", [$SRC]);
if (!$srcApp) { fwrite(STDERR, "FEHLER: webapp #{$SRC} nicht gefunden\n"); exit(1); }
if ($db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$SUB])) {
    fwrite(STDERR, "FEHLER: Subdomain '{$SUB}' bereits vergeben\n"); exit(1);
}
$adminUser = $db->queryOne("SELECT id, tenant_id FROM users WHERE id = ?", [$ADMIN]);
if (!$adminUser) { fwrite(STDERR, "FEHLER: User #{$ADMIN} nicht gefunden\n"); exit(1); }

// --------------------------------------------------------------- Klon-Reihenfolge
$PLAN = [
    ['table' => 'fake_community_members',   'map' => 'fm'],
    ['table' => 'community_spaces',         'map' => 'space'],
    ['table' => 'community_space_ai_config','remap' => ['space_id' => 'space']],
    ['table' => 'community_ai_config'],
    ['table' => 'webapp_settings'],
    ['table' => 'webapp_ai_settings'],
    ['table' => 'webapp_access_settings'],
    ['table' => 'webapp_rag_settings'],
    ['table' => 'webapp_skills'],
    ['table' => 'ai_provider_configs'],
    ['table' => 'ai_agents'],
    ['table' => 'autopilot_config'],
    ['table' => 'content_brand_kit'],
    ['table' => 'niche_profiles'],
    ['table' => 'gamification_earn_rules'],
    ['table' => 'gamification_rewards'],
    ['table' => 'courses',                  'map' => 'course'],
    ['table' => 'course_modules',           'map' => 'module', 'parent' => ['col' => 'course_id', 'map' => 'course']],
    ['table' => 'course_videos',            'parent' => ['col' => 'course_id', 'map' => 'course'], 'remap' => ['module_id' => 'module']],
    ['table' => 'course_slides',            'remap' => ['course_id' => 'course', 'module_id' => 'module']],
    ['table' => 'course_price_tiers',       'remap' => ['course_id' => 'course']],
    ['table' => 'course_bundles'],
    ['table' => 'posts',                    'map' => 'post', 'remap' => ['space_id' => 'space', 'fake_member_id' => 'fm']],
    ['table' => 'comments',                 'map' => 'comment', 'parent' => ['col' => 'post_id', 'map' => 'post'],
                                            'remap' => ['fake_member_id' => 'fm', 'parent_id' => 'comment']],
    ['table' => 'community_widgets'],
    ['table' => 'generated_tools',          'remap' => ['space_id' => 'space']],
    ['table' => 'pdf_resources'],
    ['table' => 'knowledge_sources',        'map' => 'ks'],
    ['table' => 'knowledge_chunks',         'remap' => ['source_id' => 'ks']],
    ['table' => 'funnels',                  'map' => 'funnel'],
    ['table' => 'funnel_steps',             'parent' => ['col' => 'funnel_id', 'map' => 'funnel']],
    ['table' => 'landing_pages',            'remap' => ['funnel_id' => 'funnel']],
    ['table' => 'webinars',                 'map' => 'webinar'],
    ['table' => 'webinar_fake_chats',       'remap' => ['webinar_id' => 'webinar']],
    ['table' => 'legal_pages'],
    ['table' => 'email_sequences'],
    ['table' => 'email_templates'],
    ['table' => 'challenges'],
    ['table' => 'community_challenges'],
    ['table' => 'chat_rooms'],
    ['table' => 'product_catalog'],
    ['table' => 'digistore_product_mappings'],
    ['table' => 'custom_skills'],
    ['table' => 'meal_plans'],
];

// ------------------------------------------------------------------- Ausfuehrung
$maps   = [];
$newId  = 0;
$totOk  = 0;
$totBad = 0;

if (!$DRY) $pdo->beginTransaction();

try {
    // 1. Webapp-Zeile klonen
    $wMeta = tableMeta($pdo, 'webapps');
    $wCols = array_values(array_filter($wMeta['cols'], fn($c) => $c !== 'id'));
    $fixed = [
        'name' => $NAME, 'subdomain' => $SUB, 'status' => 'active',
        'members_count' => 0, 'is_system_protected' => 0, 'is_discoverable' => 0,
        'public_indexable' => 0, 'public_indexable_at' => null,
        'digistore_order_id' => null, 'signup_source' => 'clone',
        'created_at' => date('Y-m-d H:i:s'),
    ];
    $vals = [];
    foreach ($wCols as $c) {
        $vals[] = array_key_exists($c, $fixed) ? $fixed[$c] : ($srcApp->$c ?? null);
    }
    if ($DRY) {
        $newId = -1;
        echo "[DRY] webapps: 1 Zeile\n";
    } else {
        $ph = implode(',', array_fill(0, count($wCols), '?'));
        $st = $pdo->prepare("INSERT INTO webapps (`" . implode('`,`', $wCols) . "`) VALUES ({$ph})");
        $st->execute($vals);
        $newId = (int)$pdo->lastInsertId();
        echo "Neue Webapp-ID: {$newId}\n\n";
    }

    // 2. Alle Tabellen klonen
    foreach ($PLAN as $spec) {
        $r = cloneSpec($pdo, $spec, $maps, $SRC, $newId, $ADMIN, $DRY);
        $totOk  += $r['ok'];
        $totBad += $r['fail'];
        if ($r['ok'] || $r['fail'] || !empty($r['note'])) {
            printf("  %-28s ok=%-5d fail=%-3d %s\n", $spec['table'], $r['ok'], $r['fail'], $r['note'] ?? '');
        }
    }

    // 3. Admin als Mitglied eintragen
    if (!$DRY) {
        $pdo->prepare("INSERT INTO user_community_memberships (user_id, webapp_id, role)
                       VALUES (?, ?, 'moderator')")->execute([$ADMIN, $newId]);
        $pdo->prepare("UPDATE webapps SET members_count = 1 WHERE id = ?")->execute([$newId]);
        $pdo->commit();
    }
} catch (\Throwable $e) {
    if (!$DRY && $pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "\nABBRUCH: " . $e->getMessage() . "\n");
    exit(1);
}

echo "\n=== FERTIG ===\n";
echo "Zeilen kopiert: {$totOk}, Fehler: {$totBad}\n";
if (!$DRY) {
    echo "URL: https://{$SUB}.glulando.de\n";
    echo "Admin: User #{$ADMIN} (Rolle moderator, Tenant {$adminUser->tenant_id})\n";
    echo "HINWEIS: Subdomain muss in Cloudflare als Wildcard/A-Record erreichbar sein.\n";
}
exit($totBad > 0 ? 1 : 0);
