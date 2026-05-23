<?php
/**
 * glulando.de — SEO-Freebie-Backfill-CLI v1.0 (23.05.2026)
 *
 * Erzeugt NUR das PDF/HTML-Freebie für Live-Ratgeber-Seiten, denen noch keins
 * zugeordnet ist (freebie_ref IS NULL, freebie_type pdf). Berührt KEINEN
 * Content/Bild/Meta → kein SEO-Churn auf bereits indexierten Seiten.
 *
 * Hintergrund: Seiten, die VOR SeoGeneratorService v1.4 generiert wurden, haben
 * kein Freebie. Dadurch kam beim DOI-Confirm keine PDF-Mail (SeoLeadController
 * bricht ohne freebie_ref korrekt ab). Dieses Script schließt die Lücke.
 *
 * AUFRUF (auf VPS):
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/seo-freebie-backfill.php              # alle Live-Seiten ohne Freebie
 *   php cli/seo-freebie-backfill.php --id=2        # nur eine bestimmte Seite
 *   php cli/seo-freebie-backfill.php --force --id=2 # auch wenn freebie_ref schon gesetzt
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos(trim($line), '#') === 0 || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v, " \t\n\r\0\x0B\"'");
        $_ENV[$k] = $v;
        putenv("{$k}={$v}"); // src/config/database.php liest via getenv()
    }
}

use Glulando\Core\Database;
use Glulando\Services\SeoPdfFreebieService;

$args     = getopt('', ['id::', 'webapp-id::', 'force']);
$db       = Database::getInstance();
$webappId = isset($args['webapp-id']) ? (int)$args['webapp-id'] : 1;
$force    = isset($args['force']);
$onlyId   = isset($args['id']) ? (int)$args['id'] : 0;

echo "=== SEO-Freebie-Backfill v1.0 — " . date('Y-m-d H:i:s') . " ===\n\n";

$where = "status='live' AND (freebie_type='pdf' OR freebie_type IS NULL)";
$params = [];
if (!$force) { $where .= " AND freebie_ref IS NULL"; }
if ($onlyId > 0) { $where .= " AND id=?"; $params[] = $onlyId; }

$pages = $db->query("SELECT id, keyword, h1 FROM seo_pages WHERE {$where} ORDER BY id", $params);
if (empty($pages)) { echo "Nichts zu tun — keine passenden Seiten gefunden.\n"; exit(0); }

echo count($pages) . " Seite(n) zu verarbeiten.\n\n";
$svc = new SeoPdfFreebieService($webappId);
$ok = 0; $fail = 0;

foreach ($pages as $p) {
    $h1 = $p->h1 ?: $p->keyword;
    echo "→ Seite #{$p->id} ({$p->keyword}) … ";
    try {
        $url = $svc->generateForPage((int)$p->id, (string)$p->keyword, (string)$h1);
        if ($url) {
            $db->execute("UPDATE seo_pages SET freebie_ref=?, freebie_type='pdf' WHERE id=?", [$url, $p->id]);
            echo "OK → {$url}\n"; $ok++;
        } else {
            echo "FEHLER (KI/Render leer)\n"; $fail++;
        }
    } catch (\Throwable $e) {
        echo "AUSNAHME: " . $e->getMessage() . "\n"; $fail++;
    }
}

echo "\n=== Fertig: {$ok} erfolgreich, {$fail} fehlgeschlagen ===\n";
exit($fail > 0 && $ok === 0 ? 1 : 0);
