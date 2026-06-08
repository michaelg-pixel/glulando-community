<?php
/**
 * glulando.de — SEO Indexing Backfill CLI v1.0
 *
 * Meldet alle bereits live geschalteten Ratgeber-Seiten einmalig an die
 * Google Indexing-API (URL_UPDATED). Setzt bei Erfolg seo_pages.indexed_at,
 * damit nicht doppelt gepingt wird. Best-effort, gedrosselt.
 *
 * Voraussetzung: GOOGLE_INDEXING_SA_JSON in .env gesetzt + Service-Account
 * als Inhaber in der Search Console hinterlegt.
 *
 * AUFRUF (auf VPS):
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/seo-index-backfill.php --check        # nur Token-Test, kein Ping
 *   php cli/seo-index-backfill.php                # alle ungepingten live-Seiten
 *   php cli/seo-index-backfill.php --limit=50     # max. N (API-Tageslimit ~200)
 *   php cli/seo-index-backfill.php --force        # auch schon gepingte erneut
 *
 * Kein Risiko: schreibt nur indexed_at in seo_pages.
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
        $_ENV[$k] = $v;
        putenv("{$k}={$v}");
    }
}

use Glulando\Core\Database;
use Glulando\Services\SeoIndexingService;

$args  = getopt('', ['limit::', 'check', 'force']);
$limit = isset($args['limit']) ? max(1, (int)$args['limit']) : 200; // API-Tageslimit
$force = isset($args['check']) ? false : isset($args['force']);
$db    = Database::getInstance();

echo "================================================\n";
echo "  SEO Indexing Backfill v1.0  " . date('Y-m-d H:i:s') . "\n";
echo "================================================\n\n";

// ── Konfig-/Token-Test ───────────────────────────────────────
$token = SeoIndexingService::mintToken('https://www.googleapis.com/auth/indexing');
if (!$token) {
    echo "FEHLER: Kein Google-Token. Pruefe GOOGLE_INDEXING_SA_JSON in .env\n";
    echo "  - Pfad korrekt + Datei lesbar?\n";
    echo "  - Indexing-API im Google-Projekt aktiviert?\n";
    exit(1);
}
echo "OK: Google Service-Account authentifiziert.\n\n";

if (isset($args['check'])) {
    echo "--check: nur Token-Test, kein Ping. Fertig.\n";
    exit(0);
}

// ── Live-Seiten holen ────────────────────────────────────────
$where = "status = 'live' AND slug IS NOT NULL AND slug <> ''";
if (!$force) $where .= " AND indexed_at IS NULL";

$pages = $db->query(
    "SELECT id, silo, slug FROM seo_pages WHERE {$where} ORDER BY id ASC LIMIT {$limit}"
);

$total = count($pages ?: []);
if ($total === 0) { echo "Keine Seiten zu melden (alle gepingt oder keine live).\n"; exit(0); }

echo "Melde {$total} Seite(n) an Google (Limit {$limit})...\n\n";

$ok = 0; $fail = 0;
foreach ($pages as $p) {
    $url = 'https://glulando.de/ratgeber/' . rawurlencode($p->silo) . '/' . rawurlencode($p->slug);
    $sent = SeoIndexingService::pingUrl($url);
    if ($sent) {
        $db->execute("UPDATE seo_pages SET indexed_at = NOW() WHERE id = ?", [$p->id]);
        $ok++;
        echo "  ✓ #{$p->id}  {$url}\n";
    } else {
        $fail++;
        echo "  ✗ #{$p->id}  {$url}  (Ping fehlgeschlagen)\n";
    }
    usleep(300000); // 0,3s Drossel — schont das Quota
}

echo "\n------------------------------------------------\n";
echo "  Erfolg: {$ok}   Fehler: {$fail}   Gesamt: {$total}\n";
echo "------------------------------------------------\n";
exit($fail > 0 && $ok === 0 ? 1 : 0);
