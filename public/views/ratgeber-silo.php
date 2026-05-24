<?php
/**
 * glulando.de — Ratgeber Silo-Pillar (SSR) v1.1
 * Hub-Seite eines Silos. Wenn eine Pillar-Seite (seo_pages, page_type='pillar',
 * status='live') existiert, wird ihr Langtext + Article/FAQ-Schema + Autorenbox
 * OBERHALB der Kinder-Liste gerendert (Topical Authority). Ohne Pillar bleibt
 * die Seite die reine Übersicht wie zuvor.
 *
 * v1.1 24.05.2026: + optionaler Pillar-Content ($pillarVar), Markdown via
 *       geschütztes Shared-Partial. Mobil-safe, rückwärtskompatibel.
 * v1.0: reine Kinder-Liste.
 *
 * Erwartet im Scope: $siloVar (string), $pagesVar (array Longtails),
 *                    optional $pillarVar (object|null aus seo_pages).
 */
$silo = $siloVar;
$pages = $pagesVar;
$pillar = $pillarVar ?? null;
$siloLabel = ucwords(str_replace('-', ' ', $silo));
$canonical = 'https://glulando.de/ratgeber/' . rawurlencode($silo) . '/';

$pillarH1   = $pillar ? ($pillar->h1 ?: $siloLabel) : $siloLabel;
$pillarBody = '';
$faqItems = [];
if ($pillar && !empty($pillar->content_md)) {
    require_once __DIR__ . '/marketing/_ratgeber-md.php';
    $pillarBody = ratgeber_md($pillar->content_md);
    if (preg_match('/## Häufige Fragen(.+)$/su', $pillar->content_md, $fm)) {
        if (preg_match_all('/### (.+?)\n(.+?)(?=\n###|\n##|$)/su', $fm[1], $fmm, PREG_SET_ORDER)) {
            foreach ($fmm as $f) $faqItems[] = ['q' => trim($f[1]), 'a' => trim($f[2])];
        }
    }
}

$meta = [
    'title'       => ($pillar && !empty($pillar->meta_title)) ? $pillar->meta_title
                     : ($siloLabel . ' – Ratgeber & Anleitungen | Glulando'),
    'description' => ($pillar && !empty($pillar->meta_desc)) ? $pillar->meta_desc
                     : ('Alle Ratgeber rund um ' . $siloLabel . ': seriöse Wege, ehrliche Zahlen, praxisnahe Anleitungen. Kostenlose Tipps von Michael Gluska.'),
    'canonical'   => $canonical,
    'active'      => 'ratgeber',
];
if ($pillar && !empty($pillar->image_path)) $meta['og_image'] = 'https://glulando.de' . $pillar->image_path;
require __DIR__ . '/marketing/_layout-start.php';
?>
<?php if ($pillar): ?>
<script type="application/ld+json"><?= json_encode([
    '@context'=>'https://schema.org','@type'=>'Article',
    'headline'=>$pillarH1,
    'description'=>$pillar->meta_desc ?: '',
    'image'=>!empty($pillar->image_path) ? ('https://glulando.de'.$pillar->image_path) : null,
    'datePublished'=>!empty($pillar->created_at) ? date('c', strtotime($pillar->created_at)) : date('c'),
    'dateModified'=>!empty($pillar->updated_at) ? date('c', strtotime($pillar->updated_at)) : date('c'),
    'author'=>['@type'=>'Person','name'=>'Michael Gluska','url'=>'https://glulando.de/ueber-uns'],
    'publisher'=>['@type'=>'Organization','name'=>'Glulando','url'=>'https://glulando.de'],
    'mainEntityOfPage'=>$canonical,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php endif; ?>
<script type="application/ld+json"><?= json_encode([
    '@context'=>'https://schema.org','@type'=>'BreadcrumbList',
    'itemListElement'=>[
        ['@type'=>'ListItem','position'=>1,'name'=>'Start','item'=>'https://glulando.de/'],
        ['@type'=>'ListItem','position'=>2,'name'=>'Ratgeber','item'=>'https://glulando.de/ratgeber/'],
        ['@type'=>'ListItem','position'=>3,'name'=>$siloLabel,'item'=>$canonical],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php if ($faqItems): ?>
<script type="application/ld+json"><?= json_encode([
    '@context'=>'https://schema.org','@type'=>'FAQPage',
    'mainEntity'=>array_map(fn($f)=>[
        '@type'=>'Question','name'=>$f['q'],
        'acceptedAnswer'=>['@type'=>'Answer','text'=>$f['a']],
    ], $faqItems),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php endif; ?>

<style>
.rgs-wrap{max-width:900px;margin:0 auto;padding:0 24px}
.rgs-bc{font-size:13px;color:var(--mute);padding:24px 0 8px;display:flex;gap:8px;flex-wrap:wrap}
.rgs-bc a{color:var(--mute)}.rgs-bc a:hover{color:var(--ink)}.rgs-bc span{color:var(--dim)}
.rgs-head{padding:8px 0 28px;border-bottom:1px solid var(--border);margin-bottom:28px}
.rgs-head h1{font-size:clamp(1.8rem,4.5vw,2.6rem);margin-bottom:10px}
.rgs-head p{color:var(--mute);font-size:16px;max-width:640px}
.rgs-cover{width:100%;border-radius:var(--r);border:1px solid var(--border);margin:8px 0 24px;aspect-ratio:16/9;object-fit:cover}
/* Pillar-Langtext (gleiche Klassen wie Ratgeber-Seite, kompakte Kopie) */
.rg-body{font-size:17px;line-height:1.75;color:var(--ink-2);overflow-wrap:break-word;margin-bottom:8px}
.rg-body h2{font-size:1.5rem;margin:36px 0 12px;scroll-margin-top:80px}
.rg-body h3{font-size:1.2rem;margin:26px 0 8px;scroll-margin-top:80px}
.rg-body p{margin:0 0 16px}
.rg-body a{color:#a48530;text-decoration:underline;text-underline-offset:2px}
.rg-body a:hover{color:#8a6a1f}
.rg-ul{margin:0 0 18px;padding-left:0;list-style:none;display:flex;flex-direction:column;gap:10px}
.rg-ul li{position:relative;padding-left:30px;font-size:16px;line-height:1.6;color:var(--ink-2)}
.rg-ul li::before{content:"✓";position:absolute;left:0;top:2px;width:20px;height:20px;border-radius:50%;background:var(--gold);color:var(--ink);font-weight:900;font-size:11px;display:grid;place-items:center}
.rg-ul li strong{color:var(--ink)}
.rg-tablewrap{overflow-x:auto;margin:0 0 24px;border:1px solid var(--border);border-radius:var(--r)}
.rg-table{width:100%;border-collapse:collapse;font-size:15px;min-width:480px}
.rg-table th{background:var(--gold-bg);color:var(--ink);text-align:left;padding:12px 14px;font-weight:700;border-bottom:2px solid var(--gold)}
.rg-table td{padding:11px 14px;border-bottom:1px solid var(--border);color:var(--ink-2)}
.rg-table tr:last-child td{border-bottom:0}
.rg-aihint{font-size:12.5px;line-height:1.5;color:var(--mute);margin:22px 0 0;padding-top:14px;border-top:1px solid var(--border)}
.rg-authorbox{display:flex;gap:16px;align-items:center;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);padding:20px;margin:32px 0 40px}
.rg-authorbox .av{width:56px;height:56px;border-radius:50%;background:var(--gold);color:var(--ink);display:grid;place-items:center;font-weight:900;font-size:22px;flex-shrink:0}
.rg-authorbox .name{font-weight:700;color:var(--ink);font-size:15px}
.rg-authorbox .bio{font-size:13.5px;color:var(--mute);margin-top:3px;line-height:1.5}
.rgs-sub{font-size:1.4rem;margin:8px 0 18px;color:var(--ink)}
.rgs-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:16px;padding-bottom:60px}
.rgs-card{display:block;background:#fff;border:1px solid var(--border);border-radius:var(--r);padding:20px;transition:transform .25s,box-shadow .25s,border-color .25s}
.rgs-card:hover{transform:translateY(-3px);box-shadow:var(--shadow);border-color:var(--border-2)}
.rgs-card h2{font-size:1.1rem;margin-bottom:6px;color:var(--ink)}
.rgs-card p{font-size:13.5px;color:var(--mute);line-height:1.5;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.rgs-card .arrow{color:#a48530;font-size:13px;font-weight:700;margin-top:10px;display:inline-block}
@media(max-width:680px){.rgs-grid{grid-template-columns:1fr}}
@media(max-width:560px){
  .rgs-wrap{padding:0 18px}
  .rg-body{font-size:16px}
  .rg-body h2{font-size:1.35rem;margin:30px 0 10px}
  .rg-body h3{font-size:1.12rem}
  .rg-authorbox{flex-direction:column;text-align:center}
}
</style>

<div class="rgs-wrap">
  <nav class="rgs-bc" aria-label="Brotkrumen">
    <a href="/">Start</a><span>›</span>
    <a href="/ratgeber/">Ratgeber</a><span>›</span>
    <span><?= htmlspecialchars($siloLabel) ?></span>
  </nav>

  <header class="rgs-head">
    <h1><?= htmlspecialchars($pillarH1) ?></h1>
    <?php if (!$pillar): ?>
      <p>Alle Ratgeber und Anleitungen rund um <?= htmlspecialchars(mb_strtolower($siloLabel)) ?> — seriös, praxisnah und mit ehrlichen Zahlen.</p>
    <?php endif; ?>
  </header>

  <?php if ($pillar): ?>
    <?php if (!empty($pillar->image_path)): ?>
      <img class="rgs-cover" src="<?= htmlspecialchars($pillar->image_path) ?>" alt="<?= htmlspecialchars($pillar->image_alt ?: $pillarH1) ?>" loading="eager">
    <?php endif; ?>
    <div class="rg-body"><?= $pillarBody ?></div>
    <p class="rg-aihint">Hinweis: Die Inhalte dieser Seite wurden mithilfe von Künstlicher Intelligenz erstellt.</p>
    <aside class="rg-authorbox">
      <div class="av">M</div>
      <div>
        <div class="name">Michael Gluska</div>
        <div class="bio">Gründer von Glulando und seit über 11 Jahren im Online-Marketing. Schreibt über seriöse Wege, online Geld zu verdienen — ohne leere Versprechen.</div>
      </div>
    </aside>
    <?php if ($pages): ?><h2 class="rgs-sub">Alle Artikel zum Thema</h2><?php endif; ?>
  <?php endif; ?>

  <div class="rgs-grid">
    <?php foreach ($pages as $p): ?>
      <a class="rgs-card" href="/ratgeber/<?= htmlspecialchars($silo) ?>/<?= htmlspecialchars($p->slug) ?>">
        <h2><?= htmlspecialchars($p->h1 ?: $p->keyword) ?></h2>
        <?php if (!empty($p->meta_desc)): ?><p><?= htmlspecialchars($p->meta_desc) ?></p><?php endif; ?>
        <span class="arrow">Weiterlesen →</span>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php require __DIR__ . '/marketing/_layout-end.php'; ?>
