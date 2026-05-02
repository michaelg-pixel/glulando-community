<?php
/**
 * cli/test-affiliate-gaps.php — Diagnose-Tool fuer AffiliateGapAnalyzer
 *
 * Nutzung:
 *   php8.5 cli/test-affiliate-gaps.php <webapp_id>
 *
 * Beispiel:
 *   php8.5 cli/test-affiliate-gaps.php 1
 *
 * Zeigt:
 *   - Aktiven Affiliate-Katalog
 *   - Anzahl analysierbarer Member-Beitraege (letzte 7 Tage)
 *   - AI-Ergebnis: gefundene Luecken
 */

$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (strpos($line, '=') !== false) putenv($line);
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\AffiliateGapAnalyzer;

$wid = (int)($argv[1] ?? 0);
if ($wid <= 0) {
    echo "Usage: php8.5 cli/test-affiliate-gaps.php <webapp_id>\n";
    exit(1);
}

$db = Database::getInstance();

$wa = $db->queryOne("SELECT id, name FROM webapps WHERE id = ?", [$wid]);
if (!$wa) { echo "[FAIL] WebApp {$wid} nicht gefunden\n"; exit(1); }

echo "\n=== Affiliate-Gap-Diagnose fuer WebApp {$wid} ({$wa->name}) ===\n\n";

// 1) Katalog
$catalog = $db->query(
    "SELECT id, name, target_audience, active FROM product_catalog
     WHERE webapp_id = ? AND category = 'affiliate' ORDER BY active DESC, priority DESC",
    [$wid]
);
echo "[KATALOG] " . count($catalog) . " Affiliate-Produkte (" . count(array_filter($catalog, fn($p) => $p->active)) . " aktiv):\n";
foreach ($catalog as $p) {
    $flag = $p->active ? '*' : ' ';
    echo "  {$flag} #{$p->id} {$p->name}\n";
}
if (empty($catalog)) echo "  (Katalog leer)\n";

// 2) Datenbasis
$counts = $db->queryOne(
    "SELECT
       (SELECT COUNT(*) FROM posts p JOIN users u ON u.id=p.user_id
        WHERE p.webapp_id=? AND p.created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)
          AND (p.is_ai_generated IS NULL OR p.is_ai_generated=0)
          AND p.fake_member_id IS NULL AND u.role IN ('member','free')
          AND CHAR_LENGTH(p.content)>=20) as posts,
       (SELECT COUNT(*) FROM comments c JOIN users u ON u.id=c.user_id JOIN posts p ON p.id=c.post_id
        WHERE p.webapp_id=? AND c.created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)
          AND (c.is_ai_reply IS NULL OR c.is_ai_reply=0)
          AND c.fake_member_id IS NULL AND u.role IN ('member','free')
          AND CHAR_LENGTH(c.content)>=15) as comments",
    [$wid, $wid]
);
$postCnt = (int)($counts->posts ?? 0);
$commCnt = (int)($counts->comments ?? 0);
$total   = $postCnt + $commCnt;
echo "\n[DATEN] {$postCnt} Posts + {$commCnt} Kommentare (echte Member, letzte 7 Tage)\n";
if ($total < 5) {
    echo "  -> Zu wenig Daten (<5). Analyzer wird leer zurueckgeben.\n";
}

// 3) Analyzer ausfuehren
echo "\n[AI] Rufe AffiliateGapAnalyzer auf...\n";
$start = microtime(true);
try {
    $gaps = (new AffiliateGapAnalyzer())->getGapsForBriefing($wid);
    $ms = round((microtime(true) - $start) * 1000);
    echo "[OK] {$ms}ms — " . count($gaps) . " Luecken gefunden:\n\n";
    if (empty($gaps)) {
        echo "  (keine Luecken — Katalog deckt alles ab oder zu wenig Daten)\n";
    } else {
        foreach ($gaps as $i => $g) {
            $n = $i + 1;
            echo "  {$n}. THEMA:    {$g['theme']}\n";
            echo "     GRUND:    {$g['reason']}\n";
            echo "     DS24:     {$g['search_terms']}\n\n";
        }
    }
} catch (\Throwable $e) {
    echo "[FAIL] " . $e->getMessage() . "\n";
    exit(1);
}

echo "=== Fertig ===\n";
