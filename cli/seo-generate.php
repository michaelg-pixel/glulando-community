<?php
/**
 * glulando.de — SEO-Generator Test-CLI v1.1
 *
 * Testet den SeoGeneratorService End-to-End mit EINEM Keyword.
 * Erzeugt (oder nutzt) eine seo_pages-Zeile, generiert Content + Bild,
 * laesst sie durchs Quality-Gate laufen und zeigt das Ergebnis.
 *
 * v1.1 23.05.2026: putenv() ergaenzt — src/config/database.php nutzt getenv(),
 *       nicht $_ENV. Ohne putenv() fiel DB_USER auf Default 'root' zurueck
 *       → "Access denied for user 'root'". Jetzt werden .env-Werte korrekt
 *       fuer getenv() verfuegbar gemacht.
 *
 * AUFRUF (auf VPS, als CLI):
 *   cd /home/glulando/htdocs/glulando.de
 *
 *   # Neues Test-Keyword anlegen + generieren:
 *   php cli/seo-generate.php --silo=online-geld-verdienen --keyword="online geld verdienen ohne startkapital"
 *
 *   # Optional mit YouTube-Video als Grundlage:
 *   php cli/seo-generate.php --silo=geld-verdienen-mit-ki --keyword="geld verdienen mit chatgpt" --youtube="https://youtu.be/XXXX"
 *
 *   # Bestehende Seite per ID neu generieren:
 *   php cli/seo-generate.php --id=5
 *
 *   # Letzte 20 Seiten + Status anzeigen:
 *   php cli/seo-generate.php --list
 *
 * Kein Risiko: schreibt nur in die seo_pages-Tabelle.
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
        putenv("{$k}={$v}"); // wichtig: src/config/database.php liest via getenv()
    }
}

use Glulando\Core\Database;
use Glulando\Services\SeoGeneratorService;

$args = getopt('', ['silo::', 'keyword::', 'youtube::', 'id::', 'webapp-id::', 'list']);
$db = Database::getInstance();
$webappId = isset($args['webapp-id']) ? (int)$args['webapp-id'] : 1;

echo "================================================\n";
echo "  SEO-Generator Test-CLI v1.1\n";
echo "  " . date('Y-m-d H:i:s') . "\n";
echo "================================================\n\n";

// ── Modus: Liste ─────────────────────────────────────────────
if (isset($args['list'])) {
    $rows = $db->query("SELECT id, silo, slug, status, quality_score, LEFT(keyword,40) AS kw FROM seo_pages ORDER BY id DESC LIMIT 20");
    if (empty($rows)) { echo "Keine seo_pages vorhanden.\n"; exit(0); }
    printf("%-5s %-10s %-22s %-6s %s\n", 'ID', 'STATUS', 'SILO', 'SCORE', 'KEYWORD');
    foreach ($rows as $r) {
        printf("%-5d %-10s %-22s %-6d %s\n", $r->id, $r->status, mb_substr($r->silo,0,22), (int)$r->quality_score, $r->kw);
    }
    exit(0);
}

// ── ID bestimmen: bestehende Seite oder neue anlegen ─────────
$pageId = isset($args['id']) ? (int)$args['id'] : 0;

if ($pageId === 0) {
    $silo = trim((string)($args['silo'] ?? ''));
    $keyword = trim((string)($args['keyword'] ?? ''));
    $youtube = trim((string)($args['youtube'] ?? ''));

    if ($silo === '' || $keyword === '') {
        echo "FEHLER: --silo und --keyword sind Pflicht (oder --id / --list nutzen).\n";
        echo "Beispiel: php cli/seo-generate.php --silo=online-geld-verdienen --keyword=\"online geld verdienen ohne startkapital\"\n";
        exit(1);
    }

    // Slug aus Keyword ableiten (gleiche Logik wie Service)
    $slug = mb_strtolower(trim($keyword));
    $slug = strtr($slug, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $slug), '-');

    // Existiert die Kombination schon? Dann wiederverwenden.
    $existing = $db->queryOne("SELECT id FROM seo_pages WHERE silo = ? AND slug = ? LIMIT 1", [$silo, $slug]);
    if ($existing) {
        $pageId = (int)$existing->id;
        echo "Seite existiert bereits (ID {$pageId}) - wird neu generiert.\n\n";
    } else {
        $db->execute(
            "INSERT INTO seo_pages (silo, slug, keyword, youtube_url, status) VALUES (?, ?, ?, ?, 'keyword_ready')",
            [$silo, $slug, $keyword, $youtube ?: null]
        );
        $row = $db->queryOne("SELECT id FROM seo_pages WHERE silo = ? AND slug = ? LIMIT 1", [$silo, $slug]);
        $pageId = (int)($row->id ?? 0);
        echo "Neue Seite angelegt: ID {$pageId}\n";
        echo "  Silo:    {$silo}\n";
        echo "  Keyword: {$keyword}\n";
        if ($youtube) echo "  YouTube: {$youtube}\n";
        echo "\n";
    }
}

if ($pageId <= 0) { echo "FEHLER: Keine gueltige Seiten-ID.\n"; exit(1); }

// ── Generierung starten ──────────────────────────────────────
echo "Generiere Seite ID {$pageId} (webapp_id={$webappId})...\n";
echo "(Gemini-Content + fal.ai-Bild + Quality-Gate - kann 30-90 Sek dauern)\n\n";
$start = microtime(true);

$service = new SeoGeneratorService($webappId);
$result = $service->generatePage($pageId);

$dur = round(microtime(true) - $start, 1);

echo "------------------------------------------------\n";
echo "  ERGEBNIS (nach {$dur}s)\n";
echo "------------------------------------------------\n";
echo "  ok:     " . ($result['ok'] ? 'JA' : 'NEIN') . "\n";
echo "  status: {$result['status']}\n";
echo "  score:  {$result['score']}/100\n";
if (!empty($result['reasons'])) {
    echo "  Hinweise:\n";
    foreach ($result['reasons'] as $r) echo "    - {$r}\n";
}

// Kurze Vorschau des Ergebnisses
$page = $db->queryOne("SELECT h1, meta_title, image_path, LENGTH(content_md) AS len FROM seo_pages WHERE id = ?", [$pageId]);
if ($page) {
    echo "\n  H1:        " . ($page->h1 ?: '-') . "\n";
    echo "  Meta-Title:" . ($page->meta_title ?: '-') . "\n";
    echo "  Bild:      " . ($page->image_path ?: 'KEINS') . "\n";
    echo "  Content:   " . (int)$page->len . " Zeichen\n";
}
echo "------------------------------------------------\n";
echo ($result['status'] === 'live' ? "✓ Seite ist LIVE\n" : "→ Seite als ENTWURF (draft) gespeichert\n");

exit($result['ok'] ? 0 : 1);
