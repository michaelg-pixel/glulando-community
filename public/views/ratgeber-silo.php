<?php
/**
 * glulando.de — Ratgeber Silo-Pillar (SSR) v1.0
 * Hub-Seite eines Silos: listet alle Longtail-Seiten des Silos.
 * Erwartet im Scope: $siloVar (string), $pagesVar (array von Zeilen mit slug,h1,keyword,meta_desc)
 */
$silo = $siloVar;
$pages = $pagesVar;
$siloLabel = ucwords(str_replace('-', ' ', $silo));
$canonical = 'https://glulando.de/ratgeber/' . rawurlencode($silo) . '/';

$meta = [
    'title'       => $siloLabel . ' – Ratgeber & Anleitungen | Glulando',
    'description' => 'Alle Ratgeber rund um ' . $siloLabel . ': seriöse Wege, ehrliche Zahlen, praxisnahe Anleitungen. Kostenlose Tipps von Michael Gluska.',
    'canonical'   => $canonical,
    'active'      => 'ratgeber',
];
require __DIR__ . '/marketing/_layout-start.php';
?>
<script type="application/ld+json"><?= json_encode([
    '@context'=>'https://schema.org','@type'=>'BreadcrumbList',
    'itemListElement'=>[
        ['@type'=>'ListItem','position'=>1,'name'=>'Start','item'=>'https://glulando.de/'],
        ['@type'=>'ListItem','position'=>2,'name'=>'Ratgeber','item'=>'https://glulando.de/ratgeber/'],
        ['@type'=>'ListItem','position'=>3,'name'=>$siloLabel,'item'=>$canonical],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>

<style>
.rgs-wrap{max-width:900px;margin:0 auto;padding:0 24px}
.rgs-bc{font-size:13px;color:var(--mute);padding:24px 0 8px;display:flex;gap:8px;flex-wrap:wrap}
.rgs-bc a{color:var(--mute)}.rgs-bc a:hover{color:var(--ink)}.rgs-bc span{color:var(--dim)}
.rgs-head{padding:8px 0 28px;border-bottom:1px solid var(--border);margin-bottom:28px}
.rgs-head h1{font-size:clamp(1.8rem,4.5vw,2.6rem);margin-bottom:10px}
.rgs-head p{color:var(--mute);font-size:16px;max-width:640px}
.rgs-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:16px;padding-bottom:60px}
.rgs-card{display:block;background:#fff;border:1px solid var(--border);border-radius:var(--r);padding:20px;transition:transform .25s,box-shadow .25s,border-color .25s}
.rgs-card:hover{transform:translateY(-3px);box-shadow:var(--shadow);border-color:var(--border-2)}
.rgs-card h2{font-size:1.1rem;margin-bottom:6px;color:var(--ink)}
.rgs-card p{font-size:13.5px;color:var(--mute);line-height:1.5;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.rgs-card .arrow{color:#a48530;font-size:13px;font-weight:700;margin-top:10px;display:inline-block}
@media(max-width:680px){.rgs-grid{grid-template-columns:1fr}}
</style>

<div class="rgs-wrap">
  <nav class="rgs-bc" aria-label="Brotkrumen">
    <a href="/">Start</a><span>›</span>
    <a href="/ratgeber/">Ratgeber</a><span>›</span>
    <span><?= htmlspecialchars($siloLabel) ?></span>
  </nav>
  <header class="rgs-head">
    <h1><?= htmlspecialchars($siloLabel) ?></h1>
    <p>Alle Ratgeber und Anleitungen rund um <?= htmlspecialchars(mb_strtolower($siloLabel)) ?> — seriös, praxisnah und mit ehrlichen Zahlen.</p>
  </header>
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
