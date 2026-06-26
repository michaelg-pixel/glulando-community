<?php
/**
 * glulando.de — Ratgeber-Seite (SSR) v2.1
 * v2.1 26.06.2026: + dynamischer "Das könnte dich auch interessieren"-Block
 *       (SeoRelatedLinksService) direkt vor dem Lead-Opt-in. Verlinkt zur
 *       LAUFZEIT die Seiten mit den wenigsten eingehenden internen Links +
 *       die neuesten -> löst die Verwaisung neuer Ratgeber-Seiten (Crawl-Pfad
 *       fuer Google, behebt "Gefunden, zurzeit nicht indexiert"). Fail-silent.
 * v2.0 25.05.2026: + YouTube-Embed. Wenn seo_pages.youtube_url gesetzt ist,
 *       wird das Video nach dem Artikeltext (vor dem Tool) als lazy-load
 *       iframe ausgegeben. Privacy-Mode (youtube-nocookie.com) fuer DACH-DSGVO,
 *       responsive 16:9, mobil-safe. Conditional: ohne youtube_url kein Block.
 *       Schliesst die Luecke ggue. Master-Plan §3 (Embed war nicht umgesetzt).
 * v1.9 24.05.2026: + Bonus-Videokurs-Vorschau (Thumbnail + Titel) in der
 *       Opt-in-Box, wenn ein passender Freebie-Kurs gematcht ist
 *       (freebie_course_id). Visueller Conversion-Hebel. Conditional +
 *       mobil-safe; ohne Match bleibt die Box unveraendert.
 * v1.8 24.05.2026: + KI-Transparenzhinweis (EU AI Act Art. 50 Abs. 4) als
 *       dezenter Block direkt nach dem Artikel-Text. Greift automatisch auf
 *       allen (auch zukuenftigen) Ratgeber-Seiten. Neutral formuliert
 *       (keine "redaktionell geprueft"-Aussage). Mobil-safe, var(--mute).
 * v1.7 23.05.2026: BUGFIXES (Bug-Check).
 *       - ratgeber_inline(): Link-URL wurde doppelt escaped (htmlspecialchars
 *         im Callback, obwohl $s bereits escaped war) -> externe Links mit &
 *         brachen. Inneres htmlspecialchars entfernt.
 *       - JSON-LD: + JSON_HEX_TAG in allen 3 Schema-Bloecken -> kein
 *         Ausbruch aus <script> falls ein Feld zufaellig "<" / "</script>" enthaelt.
 * v1.6 23.05.2026: MOBIL-FIX. Listen (* **Label:** Wert) wurden durch
 *       display:flex als anonymes Flex-Item in eine enge 2. Spalte gequetscht.
 *       Jetzt Block-Layout + absolut positioniertes Icon -> Text fliesst sauber,
 *       haengender Einzug, voll lesbar auf schmalen Screens. + overflow-wrap
 *       gegen lange dt. Woerter. + schmaleres Padding auf Mobile (mehr Breite).
 *       Wirkt automatisch auf alle (auch zukuenftigen) Ratgeber-Seiten.
 * v1.5 23.05.2026: Community-CTA-Banner -> lebendige Feed-Preview (Social Proof:
 *       Live-Status + 2 Posts + Fade + CTA). Ausgelagert nach
 *       marketing/_community-feed.php (silo-aware). KI-Posts m. Pflicht-Badge.
 * v1.4 23.05.2026: + Silo-Default-Tool-Map. Seite ohne tool_key bekommt
 *       automatisch das Tool ihres Silos (file_exists-geschützt). tool_key
 *       bleibt Override. -> Tools erscheinen automatisch, sobald Datei existiert.
 * v1.3 23.05.2026: + Tool-Block (iframe auf /tools/{tool_key}.html), lazy-load,
 *       file_exists-Schutz, basename gegen Path-Traversal.
 * v1.2 23.05.2026: Silo-aware Community-CTA -> community.glulando.de/register
 *       als warmer Direkt-CTA VOR dem Freebie-Opt-in. Dunkles Banner, mobil.
 * v1.1 23.05.2026: Toter #lead-CTA -> echtes Opt-in-Formular (PDF/Videokurs
 *       gegen E-Mail, DOI). POST /api/seo-lead, Honeypot, Inline-JS, mobil.
 * v1.0: Initial — rendert eine seo_pages-Zeile im Marketing-Design.
 *
 * Erwartet im Scope: $page (object aus seo_pages, status=live)
 */

$silo   = $page->silo;
$slug   = $page->slug;
$h1     = $page->h1 ?: $page->keyword;
$canonical = 'https://glulando.de/ratgeber/' . rawurlencode($silo) . '/' . rawurlencode($slug);
$siloLabel = ucwords(str_replace('-', ' ', $silo));
$updated = !empty($page->updated_at) ? date('d.m.Y', strtotime($page->updated_at)) : date('d.m.Y');

// ── Minimaler, sicherer Markdown→HTML-Renderer ───────────────────────────
function ratgeber_md(string $md): string {
    $lines = preg_split('/\R/', $md);
    $html = ''; $inUl = false; $inTable = false; $tableRows = [];

    $flushTable = function() use (&$html, &$tableRows, &$inTable) {
        if (!$tableRows) { $inTable = false; return; }
        $html .= '<div class="rg-tablewrap"><table class="rg-table">';
        foreach ($tableRows as $i => $row) {
            $cells = array_map('trim', explode('|', trim($row, '| ')));
            // Trennzeile (---|---) überspringen
            if ($i === 1 && preg_match('/^[\s\-:|]+$/', $row)) continue;
            $tag = ($i === 0) ? 'th' : 'td';
            $html .= '<tr>';
            foreach ($cells as $c) $html .= "<{$tag}>" . ratgeber_inline($c) . "</{$tag}>";
            $html .= '</tr>';
        }
        $html .= '</table></div>';
        $tableRows = []; $inTable = false;
    };

    foreach ($lines as $line) {
        $t = rtrim($line);

        // Tabelle (Zeile mit | )
        if (strpos($t, '|') !== false && substr_count($t, '|') >= 2) {
            if ($inUl) { $html .= '</ul>'; $inUl = false; }
            $inTable = true; $tableRows[] = $t; continue;
        } elseif ($inTable) {
            $flushTable();
        }

        if ($t === '') { if ($inUl) { $html .= '</ul>'; $inUl = false; } continue; }

        if (preg_match('/^### (.+)/', $t, $m)) {
            if ($inUl) { $html .= '</ul>'; $inUl = false; }
            $id = ratgeber_slug($m[1]);
            $html .= '<h3 id="' . $id . '">' . ratgeber_inline($m[1]) . '</h3>'; continue;
        }
        if (preg_match('/^## (.+)/', $t, $m)) {
            if ($inUl) { $html .= '</ul>'; $inUl = false; }
            $id = ratgeber_slug($m[1]);
            $html .= '<h2 id="' . $id . '">' . ratgeber_inline($m[1]) . '</h2>'; continue;
        }
        if (preg_match('/^# (.+)/', $t)) { continue; } // H1 separat oben gerendert

        if (preg_match('/^[-*] (.+)/', $t, $m)) {
            if (!$inUl) { $html .= '<ul class="rg-ul">'; $inUl = true; }
            $html .= '<li>' . ratgeber_inline($m[1]) . '</li>'; continue;
        }

        if ($inUl) { $html .= '</ul>'; $inUl = false; }
        $html .= '<p>' . ratgeber_inline($t) . '</p>';
    }
    if ($inTable) $flushTable();
    if ($inUl) $html .= '</ul>';
    return $html;
}
function ratgeber_inline(string $s): string {
    $s = htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    // **bold**
    $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
    // [text](url) — $url ist durch das obige htmlspecialchars bereits
    // attribut-sicher escaped (& -> &amp;, " -> &quot;). KEIN erneutes
    // Escapen hier (sonst Doppel-Escaping -> kaputte externe Links).
    $s = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function($m){
        $url = $m[2];
        $rel = (strpos($url, '/') === 0) ? '' : ' rel="noopener"';
        return '<a href="' . $url . '"' . $rel . '>' . $m[1] . '</a>';
    }, $s);
    return $s;
}
function ratgeber_slug(string $s): string {
    $s = mb_strtolower(strip_tags($s));
    $s = strtr($s, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
    return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}

// FAQ aus content_md für Schema extrahieren (### unter "## Häufige Fragen")
$faqItems = [];
if (preg_match('/## Häufige Fragen(.+)$/su', $page->content_md, $fm)) {
    if (preg_match_all('/### (.+?)\n(.+?)(?=\n###|\n##|$)/su', $fm[1], $fmm, PREG_SET_ORDER)) {
        foreach ($fmm as $f) $faqItems[] = ['q' => trim($f[1]), 'a' => trim($f[2])];
    }
}

$bodyHtml = ratgeber_md($page->content_md);

// Dynamischer "Weitere Ratgeber"-Block (interne Verlinkung gegen Verwaisung).
// Fail-silent: bei Fehler kein Block, Seite bleibt intakt.
$relatedHtml = '';
try {
    $relatedHtml = \Glulando\Services\SeoRelatedLinksService::renderHtml((int)$page->id, $silo);
} catch (\Throwable $e) {
    error_log('[Ratgeber] Related-Links fehl p#' . ($page->id ?? '?') . ': ' . $e->getMessage());
}

// Freebie-Label fürs Formular
$freebieIsVideo = ($page->freebie_type ?? 'pdf') === 'video_course';
$leadHeadline   = $freebieIsVideo ? 'Hol dir den kostenlosen Videokurs' : 'Hol dir das kostenlose PDF';
$leadSub        = $freebieIsVideo
    ? 'Trag deine E-Mail ein — du bekommst den passenden Videokurs sofort freigeschaltet. Kein Spam.'
    : 'Trag deine E-Mail ein — du bekommst die passende Schritt-für-Schritt-Anleitung als PDF, kostenlos. Kein Spam.';

// Bonus-Videokurs-Vorschau (visueller Conversion-Hebel) — nur wenn ein
// passender Freebie-Kurs gematcht wurde. Fail-silent: ohne Match kein Block.
$bonusCourse = null;
if (!empty($page->freebie_course_id)) {
    try { $bonusCourse = (new \Glulando\Services\SeoFreebieMatchService())->getCourse((int)$page->freebie_course_id); }
    catch (\Throwable $e) { $bonusCourse = null; }
}

// YouTube-Embed (v2.0): nur wenn youtube_url gesetzt. 11-stellige Video-ID aus
// allen gaengigen URL-Formen extrahieren. Ohne Treffer kein Embed.
$ytId = '';
if (!empty($page->youtube_url)
    && preg_match('~(?:v=|youtu\.be/|embed/|shorts/|live/)([A-Za-z0-9_-]{11})~', $page->youtube_url, $ym)) {
    $ytId = $ym[1];
}

// Tool-Einbettung (v1.4): tool_key (Override) ODER Silo-Default-Tool.
// file_exists-Schutz: fehlt die Tool-Datei, wird nichts gerendert.
$siloToolMap = [
    'online-geld-verdienen'   => 'nebenverdienst-rechner',
    'geld-verdienen-mit-ki'   => 'ki-einkommen-rechner',
    'passives-einkommen'      => 'passiv-einkommen-rechner',
    'nebenjob'                => 'nebenverdienst-rechner',
    'affiliate-marketing'     => 'affiliate-einnahmen-rechner',
    'online-business-starten' => 'business-potenzial-rechner',
];
$toolKey = trim($page->tool_key ?? '');
if ($toolKey === '') { $toolKey = $siloToolMap[$silo] ?? ''; }
$toolKey  = $toolKey ? basename($toolKey) : '';
$toolFile = $toolKey ? (__DIR__ . '/../tools/' . $toolKey . '.html') : '';
$hasTool  = ($toolKey !== '' && is_file($toolFile));

// ── Meta für Layout ──────────────────────────────────────────────────────
$meta = [
    'title'       => $page->meta_title ?: $h1,
    'description' => $page->meta_desc ?: '',
    'canonical'   => $canonical,
    'active'      => 'ratgeber',
];
if (!empty($page->image_path)) $meta['og_image'] = 'https://glulando.de' . $page->image_path;

require __DIR__ . '/marketing/_layout-start.php';
?>
<!-- Schema.org: Article + Breadcrumb + FAQ + Person -->
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'Article',
    'headline' => $h1,
    'description' => $page->meta_desc ?: '',
    'image' => !empty($page->image_path) ? ('https://glulando.de' . $page->image_path) : null,
    'datePublished' => !empty($page->created_at) ? date('c', strtotime($page->created_at)) : date('c'),
    'dateModified' => !empty($page->updated_at) ? date('c', strtotime($page->updated_at)) : date('c'),
    'author' => ['@type' => 'Person', 'name' => 'Michael Gluska', 'url' => 'https://glulando.de/ueber-uns'],
    'publisher' => ['@type' => 'Organization', 'name' => 'Glulando', 'url' => 'https://glulando.de'],
    'mainEntityOfPage' => $canonical,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
        ['@type'=>'ListItem','position'=>1,'name'=>'Start','item'=>'https://glulando.de/'],
        ['@type'=>'ListItem','position'=>2,'name'=>'Ratgeber','item'=>'https://glulando.de/ratgeber/'],
        ['@type'=>'ListItem','position'=>3,'name'=>$siloLabel,'item'=>'https://glulando.de/ratgeber/'.rawurlencode($silo).'/'],
        ['@type'=>'ListItem','position'=>4,'name'=>$h1,'item'=>$canonical],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php if ($faqItems): ?>
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'FAQPage',
    'mainEntity' => array_map(fn($f) => [
        '@type'=>'Question','name'=>$f['q'],
        'acceptedAnswer'=>['@type'=>'Answer','text'=>$f['a']],
    ], $faqItems),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php endif; ?>

<style>
.rg-wrap{max-width:820px;margin:0 auto;padding:0 24px}
.rg-bc{font-size:13px;color:var(--mute);padding:24px 0 8px;display:flex;gap:8px;flex-wrap:wrap}
.rg-bc a{color:var(--mute)}.rg-bc a:hover{color:var(--ink)}
.rg-bc span{color:var(--dim)}
.rg-hero{padding:16px 0 8px}
.rg-hero h1{font-size:clamp(1.8rem,4.5vw,2.8rem);margin-bottom:14px}
.rg-meta-row{display:flex;align-items:center;gap:14px;flex-wrap:wrap;color:var(--mute);font-size:13.5px;margin-bottom:20px}
.rg-author-mini{display:flex;align-items:center;gap:8px}
.rg-author-mini .av{width:30px;height:30px;border-radius:50%;background:var(--gold);color:var(--ink);display:grid;place-items:center;font-weight:900;font-size:13px}
.rg-cover{width:100%;border-radius:var(--r);border:1px solid var(--border);margin:8px 0 28px;aspect-ratio:16/9;object-fit:cover}
.rg-body{font-size:17px;line-height:1.75;color:var(--ink-2);overflow-wrap:break-word}
.rg-body h2{font-size:1.5rem;margin:36px 0 12px;scroll-margin-top:80px}
.rg-body h3{font-size:1.2rem;margin:26px 0 8px;scroll-margin-top:80px}
.rg-body p{margin:0 0 16px}
.rg-body a{color:#a48530;text-decoration:underline;text-underline-offset:2px}
.rg-body a:hover{color:#8a6a1f}
/* Listen: Block-Layout + absolut positioniertes Icon -> Text fliesst als
   zusammenhaengender Block mit haengendem Einzug. Kein Flex-Quetschen mehr,
   "Label: Wert"-Eintraege bleiben auf Mobile voll lesbar. */
.rg-ul{margin:0 0 18px;padding-left:0;list-style:none;display:flex;flex-direction:column;gap:10px}
.rg-ul li{position:relative;padding-left:30px;font-size:16px;line-height:1.6;color:var(--ink-2)}
.rg-ul li::before{content:"✓";position:absolute;left:0;top:2px;width:20px;height:20px;border-radius:50%;background:var(--gold);color:var(--ink);font-weight:900;font-size:11px;display:grid;place-items:center}
.rg-ul li strong{color:var(--ink)}
.rg-tablewrap{overflow-x:auto;margin:0 0 24px;border:1px solid var(--border);border-radius:var(--r)}
.rg-table{width:100%;border-collapse:collapse;font-size:15px;min-width:480px}
.rg-table th{background:var(--gold-bg);color:var(--ink);text-align:left;padding:12px 14px;font-weight:700;border-bottom:2px solid var(--gold)}
.rg-table td{padding:11px 14px;border-bottom:1px solid var(--border);color:var(--ink-2)}
.rg-table tr:last-child td{border-bottom:0}
/* KI-Transparenzhinweis (EU AI Act Art. 50) — dezent, dem Inhalt zugeordnet */
.rg-aihint{font-size:12.5px;line-height:1.5;color:var(--mute);margin:22px 0 0;padding-top:14px;border-top:1px solid var(--border)}
/* YouTube-Embed (v2.0): responsive 16:9, lazy, mobil-safe */
.rg-video{margin:36px 0}
.rg-video h2{font-size:1.5rem;margin:0 0 14px;scroll-margin-top:80px}
.rg-video-frame{position:relative;width:100%;aspect-ratio:16/9;border-radius:var(--r);overflow:hidden;border:1px solid var(--border);background:#000}
.rg-video-frame iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
.rg-tool{margin:36px 0}
.rg-tool h2{font-size:1.5rem;margin:0 0 14px;scroll-margin-top:80px}
.rg-tool iframe{display:block;width:100%;border:1px solid var(--border);border-radius:var(--r);background:#fff;height:880px;max-height:92vh}
.rg-authorbox{display:flex;gap:16px;align-items:center;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);padding:20px;margin:40px 0}
.rg-authorbox .av{width:56px;height:56px;border-radius:50%;background:var(--gold);color:var(--ink);display:grid;place-items:center;font-weight:900;font-size:22px;flex-shrink:0}
.rg-authorbox .name{font-weight:700;color:var(--ink);font-size:15px}
.rg-authorbox .bio{font-size:13.5px;color:var(--mute);margin-top:3px;line-height:1.5}
/* Weitere Ratgeber (dynamische interne Verlinkung gegen Verwaisung) */
.rg-related{margin:40px 0 8px}
.rg-related h2{font-size:1.35rem;margin:0 0 14px}
.rg-related-list{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:1fr 1fr;gap:10px}
.rg-related-list li{margin:0}
.rg-related-list a{display:block;padding:13px 15px;background:var(--surface);border:1px solid var(--border);border-radius:12px;color:var(--ink-2);text-decoration:none;font-size:14.5px;line-height:1.4;font-weight:600;transition:border-color .15s,transform .15s}
.rg-related-list a:hover{border-color:var(--gold);transform:translateY(-1px);color:var(--ink)}
@media(max-width:560px){.rg-related-list{grid-template-columns:1fr}}
/* Lead-Opt-in */
.rg-lead{background:linear-gradient(135deg,var(--gold-bg),#fff);border:1px solid var(--gold);border-radius:var(--r);padding:28px 24px;margin:40px 0;scroll-margin-top:80px}
.rg-lead h3{font-size:1.35rem;margin-bottom:8px}
.rg-lead>p{color:var(--mute);font-size:14.5px;margin-bottom:18px;line-height:1.55}
.rg-lead-form{display:flex;gap:10px}
.rg-hp{position:absolute;left:-9999px;width:1px;height:1px;opacity:0}
.rg-lead-form input[type=email]{flex:1;min-width:0;padding:14px 16px;border:1px solid var(--border);border-radius:12px;font-size:16px;background:#fff;color:var(--ink)}
.rg-lead-form input[type=email]:focus{outline:none;border-color:var(--gold);box-shadow:0 0 0 3px var(--gold-bg)}
.rg-lead-form button{padding:14px 22px;background:var(--gold);color:var(--ink);font-weight:800;font-size:15px;border:none;border-radius:12px;cursor:pointer;white-space:nowrap;transition:opacity .15s,transform .15s}
.rg-lead-form button:hover{opacity:.92;transform:translateY(-1px)}
.rg-lead-form button:disabled{opacity:.6;cursor:default;transform:none}
.rg-lead-msg{margin-top:12px;font-size:14px;font-weight:600}
.rg-lead-msg.ok{color:#1f7a4d}.rg-lead-msg.err{color:#c0392b}
.rg-lead-legal{margin-top:12px;font-size:12px;color:var(--mute);line-height:1.5}
.rg-lead-legal a{color:#a48530}
/* Bonus-Kurs-Vorschau in der Opt-in-Box (visueller Hebel) */
.rg-bonus{display:flex;gap:13px;align-items:center;background:#fff;border:1px solid var(--gold);border-radius:14px;padding:11px;margin:0 0 18px}
.rg-bonus-img{width:104px;height:66px;border-radius:10px;object-fit:cover;flex-shrink:0;border:1px solid var(--border)}
.rg-bonus-txt{display:flex;flex-direction:column;gap:3px;min-width:0}
.rg-bonus-tag{font-size:11px;font-weight:800;color:#a48530;text-transform:uppercase;letter-spacing:.4px}
.rg-bonus-title{font-size:15px;font-weight:800;color:var(--ink);line-height:1.25;overflow-wrap:break-word}
.rg-bonus-sub{font-size:12.5px;color:var(--mute);line-height:1.4}
@media(max-width:560px){.rg-bonus-img{width:84px;height:58px}}
@media(max-width:560px){
  .rg-wrap{padding:0 18px}
  .rg-body{font-size:16px}
  .rg-body h2{font-size:1.35rem;margin:30px 0 10px}
  .rg-body h3{font-size:1.12rem}
  .rg-authorbox{flex-direction:column;text-align:center}
  .rg-lead{padding:24px 18px}
  .rg-lead-form{flex-direction:column}
  .rg-lead-form button{width:100%}
}
</style>

<article class="rg-wrap">
  <nav class="rg-bc" aria-label="Brotkrumen">
    <a href="/">Start</a><span>›</span>
    <a href="/ratgeber/">Ratgeber</a><span>›</span>
    <a href="/ratgeber/<?= htmlspecialchars($silo) ?>/"><?= htmlspecialchars($siloLabel) ?></a><span>›</span>
    <span><?= htmlspecialchars($h1) ?></span>
  </nav>

  <header class="rg-hero">
    <h1><?= htmlspecialchars($h1) ?></h1>
    <div class="rg-meta-row">
      <div class="rg-author-mini">
        <span class="av">M</span>
        <span>Michael Gluska</span>
      </div>
      <span>·</span>
      <span>Aktualisiert am <?= $updated ?></span>
    </div>
  </header>

  <?php if (!empty($page->image_path)): ?>
    <img class="rg-cover" src="<?= htmlspecialchars($page->image_path) ?>" alt="<?= htmlspecialchars($page->image_alt ?: $h1) ?>" loading="eager">
  <?php endif; ?>

  <div class="rg-body">
    <?= $bodyHtml ?>
  </div>

  <!-- KI-Transparenzhinweis (EU AI Act Art. 50 Abs. 4) -->
  <p class="rg-aihint">Hinweis: Die Inhalte dieser Seite wurden mithilfe von Künstlicher Intelligenz erstellt.</p>

  <?php if ($ytId): ?>
  <!-- YouTube-Embed (lazy, Privacy-Mode youtube-nocookie für DACH-DSGVO) -->
  <section class="rg-video" aria-label="Video zum Thema">
    <h2>Video zum Thema</h2>
    <div class="rg-video-frame">
      <iframe src="https://www.youtube-nocookie.com/embed/<?= htmlspecialchars($ytId) ?>"
              title="Video: <?= htmlspecialchars($h1) ?>" loading="lazy"
              allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
              referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($hasTool): ?>
  <!-- Interaktives Tool (Linkmagnet, iframe auf statische Tool-Schablone) -->
  <section class="rg-tool" aria-label="Interaktives Tool">
    <h2>Jetzt selbst berechnen</h2>
    <iframe src="/tools/<?= htmlspecialchars($toolKey) ?>.html" loading="lazy" title="Interaktives Tool zum Thema <?= htmlspecialchars($h1) ?>"></iframe>
  </section>
  <?php endif; ?>

  <!-- Autorenbox (E-E-A-T) -->
  <aside class="rg-authorbox">
    <div class="av">M</div>
    <div>
      <div class="name">Michael Gluska</div>
      <div class="bio">Gründer von Glulando und seit über 11 Jahren im Online-Marketing. Schreibt über seriöse Wege, online Geld zu verdienen — ohne leere Versprechen.</div>
    </div>
  </aside>

  <!-- Community-Feed-Preview (Social Proof -> Direkt-Registrierung), silo-aware -->
  <?php require __DIR__ . '/marketing/_community-feed.php'; ?>

  <!-- Dynamische interne Verlinkung (gegen Verwaisung, Crawl-Pfad für Google) -->
  <?= $relatedHtml ?>

  <!-- Lead-Opt-in (Conversion-Hebel, DOI) -->
  <section id="lead" class="rg-lead">
    <h3><?= htmlspecialchars($leadHeadline) ?></h3>
    <p><?= htmlspecialchars($leadSub) ?></p>
    <?php if ($bonusCourse): ?>
    <div class="rg-bonus">
      <?php if (!empty($bonusCourse->thumbnail)): ?>
      <img class="rg-bonus-img" src="<?= htmlspecialchars($bonusCourse->thumbnail) ?>" alt="<?= htmlspecialchars($bonusCourse->title) ?>" loading="lazy">
      <?php endif; ?>
      <div class="rg-bonus-txt">
        <span class="rg-bonus-tag">🎁 Gratis-Bonus dazu</span>
        <span class="rg-bonus-title"><?= htmlspecialchars($bonusCourse->title) ?></span>
        <span class="rg-bonus-sub">Kompletter Videokurs — sofort nach Bestätigung freigeschaltet</span>
      </div>
    </div>
    <?php endif; ?>
    <div class="rg-lead-form" id="rgForm">
      <input type="text" class="rg-hp" id="rgHp" name="company" tabindex="-1" autocomplete="off" aria-hidden="true">
      <input type="email" id="rgEmail" placeholder="deine@email.de" inputmode="email" autocomplete="email" aria-label="E-Mail-Adresse">
      <button type="button" id="rgSubmit">Gratis sichern</button>
    </div>
    <div id="rgMsg" class="rg-lead-msg" role="status" aria-live="polite"></div>
    <p class="rg-lead-legal">Mit dem Absenden bestätigst du den Erhalt der E-Mail und stimmst unserer
      <a href="/legal/datenschutz">Datenschutzerklärung</a> zu. Double-Opt-in, jederzeit abbestellbar.</p>
  </section>
</article>

<script>
(function(){
  var btn=document.getElementById('rgSubmit'),em=document.getElementById('rgEmail'),
      msg=document.getElementById('rgMsg'),hp=document.getElementById('rgHp'),frm=document.getElementById('rgForm'),
      lg=document.querySelector('.rg-lead-legal');
  if(!btn)return;
  function show(t,ok){msg.textContent=t;msg.className='rg-lead-msg '+(ok?'ok':'err');}
  function submit(){
    var email=(em.value||'').trim();
    if(!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)){show('Bitte gib eine gültige E-Mail-Adresse ein.',false);em.focus();return;}
    btn.disabled=true;btn.textContent='Senden…';
    fetch('/api/seo-lead',{method:'POST',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({email:email,company:hp.value,page_id:<?= (int)$page->id ?>})})
      .then(function(r){return r.json();})
      .then(function(d){
        if(d&&d.success){
          frm.style.display='none';if(lg)lg.style.display='none';
          show('✓ Fast geschafft! Prüfe dein Postfach und bestätige die E-Mail — danach ist dein Freebie freigeschaltet.',true);
        }else{show((d&&d.message)||'Etwas ist schiefgelaufen. Bitte erneut versuchen.',false);btn.disabled=false;btn.textContent='Gratis sichern';}
      })
      .catch(function(){show('Verbindungsfehler. Bitte erneut versuchen.',false);btn.disabled=false;btn.textContent='Gratis sichern';});
  }
  btn.addEventListener('click',submit);
  em.addEventListener('keydown',function(e){if(e.key==='Enter')submit();});
})();
</script>

<?php require __DIR__ . '/marketing/_layout-end.php'; ?>
