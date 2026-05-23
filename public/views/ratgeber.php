<?php
/**
 * glulando.de — Ratgeber-Seite (SSR) v1.0
 * Rendert eine seo_pages-Zeile im Marketing-Design (gleiche Layout-Includes
 * wie home.php). Wird von public/index.php dispatcht bei /ratgeber/{silo}/{slug}.
 *
 * Erwartet im Scope: $page (object aus seo_pages, status=live)
 *
 * Enthält: H1, Intro, Markdown-Content, Titelbild, Autorenbox (E-E-A-T),
 * Breadcrumbs, FAQ-Schema, Article-Schema, interne Links (im content_md).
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
    // [text](url)
    $s = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function($m){
        $url = $m[2];
        $rel = (strpos($url, '/') === 0) ? '' : ' rel="noopener"';
        return '<a href="' . htmlspecialchars($url, ENT_QUOTES) . '"' . $rel . '>' . $m[1] . '</a>';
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
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
        ['@type'=>'ListItem','position'=>1,'name'=>'Start','item'=>'https://glulando.de/'],
        ['@type'=>'ListItem','position'=>2,'name'=>'Ratgeber','item'=>'https://glulando.de/ratgeber/'],
        ['@type'=>'ListItem','position'=>3,'name'=>$siloLabel,'item'=>'https://glulando.de/ratgeber/'.rawurlencode($silo).'/'],
        ['@type'=>'ListItem','position'=>4,'name'=>$h1,'item'=>$canonical],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php if ($faqItems): ?>
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'FAQPage',
    'mainEntity' => array_map(fn($f) => [
        '@type'=>'Question','name'=>$f['q'],
        'acceptedAnswer'=>['@type'=>'Answer','text'=>$f['a']],
    ], $faqItems),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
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
.rg-body{font-size:17px;line-height:1.75;color:var(--ink-2)}
.rg-body h2{font-size:1.5rem;margin:36px 0 12px;scroll-margin-top:80px}
.rg-body h3{font-size:1.2rem;margin:26px 0 8px;scroll-margin-top:80px}
.rg-body p{margin:0 0 16px}
.rg-body a{color:#a48530;text-decoration:underline;text-underline-offset:2px}
.rg-body a:hover{color:#8a6a1f}
.rg-ul{margin:0 0 18px;padding-left:0;list-style:none;display:flex;flex-direction:column;gap:9px}
.rg-ul li{display:flex;gap:10px;align-items:flex-start;font-size:16px;color:var(--ink-2)}
.rg-ul li::before{content:"✓";flex-shrink:0;width:20px;height:20px;border-radius:50%;background:var(--gold);color:var(--ink);font-weight:900;font-size:11px;display:grid;place-items:center;margin-top:4px}
.rg-tablewrap{overflow-x:auto;margin:0 0 24px;border:1px solid var(--border);border-radius:var(--r)}
.rg-table{width:100%;border-collapse:collapse;font-size:15px;min-width:480px}
.rg-table th{background:var(--gold-bg);color:var(--ink);text-align:left;padding:12px 14px;font-weight:700;border-bottom:2px solid var(--gold)}
.rg-table td{padding:11px 14px;border-bottom:1px solid var(--border);color:var(--ink-2)}
.rg-table tr:last-child td{border-bottom:0}
.rg-authorbox{display:flex;gap:16px;align-items:center;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);padding:20px;margin:40px 0}
.rg-authorbox .av{width:56px;height:56px;border-radius:50%;background:var(--gold);color:var(--ink);display:grid;place-items:center;font-weight:900;font-size:22px;flex-shrink:0}
.rg-authorbox .name{font-weight:700;color:var(--ink);font-size:15px}
.rg-authorbox .bio{font-size:13.5px;color:var(--mute);margin-top:3px;line-height:1.5}
.rg-cta{background:linear-gradient(135deg,var(--gold-bg),#fff);border:1px solid var(--gold);border-radius:var(--r);padding:28px 24px;text-align:center;margin:40px 0}
.rg-cta h3{font-size:1.3rem;margin-bottom:8px}
.rg-cta p{color:var(--mute);font-size:14.5px;margin-bottom:18px}
@media(max-width:560px){.rg-body{font-size:16px}.rg-authorbox{flex-direction:column;text-align:center}}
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

  <!-- Autorenbox (E-E-A-T) -->
  <aside class="rg-authorbox">
    <div class="av">M</div>
    <div>
      <div class="name">Michael Gluska</div>
      <div class="bio">Gründer von Glulando und seit über 11 Jahren im Online-Marketing. Schreibt über seriöse Wege, online Geld zu verdienen — ohne leere Versprechen.</div>
    </div>
  </aside>

  <!-- Lead-CTA (Funnel-Eingang) -->
  <div class="rg-cta">
    <h3>Hol dir das kostenlose Praxis-Paket</h3>
    <p>Tritt unserer Community bei und sichere dir die passende Anleitung als PDF — kostenlos.</p>
    <a href="/ratgeber/<?= htmlspecialchars($silo) ?>/<?= htmlspecialchars($slug) ?>#lead" class="btn btn-primary">Jetzt kostenlos sichern</a>
  </div>
</article>

<?php require __DIR__ . '/marketing/_layout-end.php'; ?>
