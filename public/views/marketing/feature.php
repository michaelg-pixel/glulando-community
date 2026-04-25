<?php
/**
 * Marketing Feature Detail Template — /features/{slug}
 * Liest $GLOBALS['feature_slug'], findet Feature in feature-data.php, rendert Detail-Page.
 */
$slug = $GLOBALS['feature_slug'] ?? '';
$features = require __DIR__.'/feature-data.php';

if(!isset($features[$slug])){
  http_response_code(404);
  $meta=['title'=>'Feature nicht gefunden — Glulando','description'=>'Diese Funktion existiert nicht.','active'=>'features'];
  require __DIR__.'/_layout-start.php';
  echo '<section style="padding:120px 0;text-align:center"><div class="container"><h1>404 — Feature nicht gefunden</h1><p class="lead" style="margin:20px auto 32px">Schau dir alle Features im Überblick an.</p><a href="/features" class="btn btn-primary">Alle Features ansehen</a></div></section>';
  require __DIR__.'/_layout-end.php';
  exit;
}

$f = $features[$slug];
$statusLabel = ['live'=>'Live','beta'=>'Beta','soon'=>'Q3 2026','plan'=>'Geplant'][$f['status']] ?? 'Live';
$statusText  = ['live'=>'Sofort verfügbar in jedem Plan','beta'=>'Verfügbar — wird laufend verbessert','soon'=>'Launch in Q3 2026 — automatisch in deinem Plan enthalten','plan'=>'Geplant — automatisch in deinem Plan enthalten, sobald live'][$f['status']];

$meta=[
  'title'=>$f['title'].' — Glulando',
  'description'=>$f['subtitle'].'. '.substr(strip_tags($f['description']),0,140),
  'canonical'=>'https://glulando.de/features/'.$slug,
  'active'=>'features'
];
require __DIR__.'/_layout-start.php';
?>
<!-- HERO -->
<section style="padding:60px 0 30px;position:relative">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <nav data-reveal style="font-size:13px;color:var(--mute);margin-bottom:24px"><a href="/features" style="color:var(--mute)">Funktionen</a> <span style="margin:0 8px;color:var(--dim)">/</span> <span style="color:var(--ink-2)"><?= htmlspecialchars($f['category']) ?></span> <span style="margin:0 8px;color:var(--dim)">/</span> <span style="color:var(--ink)"><?= htmlspecialchars($f['title']) ?></span></nav>
    <div style="max-width:780px">
      <div data-reveal style="display:flex;gap:10px;align-items:center;margin-bottom:18px;flex-wrap:wrap"><span class="status <?= $f['status'] ?>"><?= $statusLabel ?></span><span class="chip"><?= htmlspecialchars($f['category']) ?></span></div>
      <h1 data-reveal data-reveal-delay="1"><?= htmlspecialchars($f['title']) ?></h1>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:18px 0 0"><?= htmlspecialchars($f['subtitle']) ?></p>
      <?php if(in_array($f['status'],['soon','plan','beta'])): ?>
        <div data-reveal data-reveal-delay="3" style="background:var(--gold-bg);border:1px solid var(--gold);border-radius:10px;padding:14px 18px;margin-top:24px;display:flex;gap:12px;align-items:center;font-size:14px;color:#8a6a1f;font-weight:500;max-width:640px"><span style="font-size:20px">↗</span><div><?= $statusText ?></div></div>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- VIDEO PLACEHOLDER -->
<section style="padding:30px 0 60px">
  <div class="container">
    <div data-reveal style="max-width:960px;margin:0 auto;border-radius:18px;overflow:hidden;box-shadow:var(--shadow-strong);background:#fff;border:1px solid var(--border-2);position:relative;aspect-ratio:16/9;cursor:pointer">
      <div style="position:absolute;inset:0;background:radial-gradient(circle at 50% 50%,var(--gold-bg-strong),transparent 60%)"></div>
      <div style="position:absolute;inset:0;display:grid;place-items:center">
        <div style="text-align:center;padding:0 20px">
          <div style="width:88px;height:88px;border-radius:50%;background:var(--gold);display:grid;place-items:center;margin:0 auto 18px;box-shadow:0 16px 40px -10px rgba(232,201,122,.7);transition:transform .3s" onmouseover="this.style.transform='scale(1.08)'" onmouseout="this.style.transform=''">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="#0f0f0f"><polygon points="5 3 19 12 5 21 5 3"/></svg>
          </div>
          <div style="font-size:17px;font-weight:700;margin-bottom:6px;color:var(--ink)"><?= htmlspecialchars($f['title']) ?> — Live-Demo</div>
          <div style="font-size:13px;color:var(--mute)">Video-Walkthrough folgt vor Launch</div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- WAS ES MACHT -->
<section style="padding:50px 0">
  <div class="container">
    <div class="grid grid-2" style="gap:50px;align-items:flex-start;max-width:1000px;margin:0 auto">
      <div data-reveal>
        <span class="chip chip-gold mb-12">Was es macht</span>
        <h2 style="font-size:1.8rem">Im Detail.</h2>
        <p style="color:var(--mute);font-size:15px;margin-top:14px;line-height:1.75"><?= htmlspecialchars($f['description']) ?></p>
      </div>
      <div data-reveal data-reveal-delay="1" class="card" style="background:var(--surface);border-color:var(--border-2)">
        <div style="font-weight:700;margin-bottom:14px;font-size:14px;text-transform:uppercase;letter-spacing:1px;color:var(--mute)">Features</div>
        <ul class="checks" style="font-size:14.5px">
          <?php foreach($f['bullets'] as $b): ?>
            <li><?= htmlspecialchars($b) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</section>

<!-- USE CASES -->
<section style="padding:60px 0;background:var(--surface)">
  <div class="container">
    <div class="text-center mb-40"><span class="chip chip-gold mb-12" data-reveal>Anwendungsfälle</span><h2 data-reveal data-reveal-delay="1">So nutzen es Coaches & Online-Unternehmer</h2></div>
    <div class="grid grid-3" style="max-width:1000px;margin:0 auto">
      <?php foreach($f['use_cases'] as $i=>$uc): ?>
      <div class="card" data-reveal data-reveal-delay="<?= $i ?>" style="background:#fff">
        <div style="width:36px;height:36px;border-radius:8px;background:var(--gold-bg);border:1px solid var(--gold);display:grid;place-items:center;font-weight:900;color:#8a6a1f;margin-bottom:14px"><?= $i+1 ?></div>
        <h3 style="font-size:16px"><?= htmlspecialchars($uc[0]) ?></h3>
        <p style="color:var(--mute);font-size:14px"><?= htmlspecialchars($uc[1]) ?></p>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- DUAL CTA: Free Community + 69€ -->
<section style="padding:80px 0;background:linear-gradient(135deg,var(--gold-bg),#fff)">
  <div class="container">
    <div class="text-center mb-40" style="max-width:680px;margin:0 auto 40px">
      <h2 data-reveal>
        <?php if(in_array($f['status'],['soon','plan'])): ?>
          Verpasse den Launch nicht.
        <?php else: ?>
          Bereit, <?= htmlspecialchars($f['title']) ?> zu nutzen?
        <?php endif; ?>
      </h2>
      <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 0">
        <?php if(in_array($f['status'],['soon','plan'])): ?>
          Werde jetzt Member oder Founder — und sei dabei, sobald das Feature live geht.
        <?php else: ?>
          Founders-Preis: 69 €/Monat · alle Features inklusive · Lifetime-Upgrades garantiert.
        <?php endif; ?>
      </p>
    </div>
    <div class="grid grid-2" style="max-width:880px;margin:0 auto">
      <div class="card" data-reveal style="background:#fff">
        <div class="chip mb-12">Kostenlos · Member</div>
        <h3 style="font-size:20px;margin-bottom:8px">Erstmal kostenlos reinschauen</h3>
        <p style="color:var(--mute);font-size:14.5px;margin-bottom:18px">Tritt der Glulando-Insider-Community bei. Du bekommst eine Push, sobald <?= htmlspecialchars($f['title']) ?> live ist.</p>
        <ul class="checks" style="font-size:13.5px;margin-bottom:20px"><li>Sofortige Push bei Launch</li><li>10 Gratis-Credits zum Start</li><li>KI-Coach-Zugang</li><li>Alle Kurse & Webinare lesen</li></ul>
        <a href="https://community.glulando.de/register" class="btn btn-secondary" style="width:100%">Kostenlos beitreten</a>
      </div>
      <div class="card" data-reveal data-reveal-delay="1" style="border:2px solid var(--gold);background:linear-gradient(180deg,#fff,var(--gold-bg));position:relative">
        <div style="position:absolute;top:-12px;right:20px;background:var(--gold);color:var(--ink);padding:5px 12px;border-radius:999px;font-size:11px;font-weight:800;letter-spacing:.3px">★ FOUNDERS-PREIS</div>
        <div class="chip chip-gold mb-12">Direkt einsteigen</div>
        <h3 style="font-size:20px;margin-bottom:8px">Eigene Community starten</h3>
        <div style="display:flex;align-items:baseline;gap:8px;margin-bottom:8px"><div style="font-size:36px;font-weight:900;letter-spacing:-.02em">69 €</div><div style="color:var(--mute);font-size:14px">/Monat</div></div>
        <p style="color:var(--mute);font-size:13.5px;margin-bottom:18px">Oder <strong style="color:var(--ink)">759 €/Jahr</strong> — du sparst 1 Monat. Founders-Preis bleibt für immer dein Preis.</p>
        <ul class="checks" style="font-size:13.5px;margin-bottom:20px"><li>Eigene Subdomain + SSL</li><li>KI-Coach mit deinem Wissen</li><li>Alle Features (auch zukünftige!)</li><li>Bis 500 Members · 300 Credits/Monat</li></ul>
        <a href="https://app.glulando.de/signup?plan=starter" class="btn btn-primary" style="width:100%">7 Tage kostenfrei testen</a>
      </div>
    </div>
  </div>
</section>

<!-- RELATED -->
<?php if(!empty($f['related'])): ?>
<section style="padding:70px 0">
  <div class="container">
    <div class="text-center mb-40"><span class="chip chip-gold mb-12" data-reveal>Verwandte Features</span><h2 data-reveal data-reveal-delay="1" style="font-size:1.6rem">Passt gut zu <?= htmlspecialchars($f['title']) ?></h2></div>
    <div class="grid grid-3" style="max-width:1000px;margin:0 auto">
      <?php foreach($f['related'] as $i=>$rel): if(!isset($features[$rel])) continue; $r=$features[$rel]; $rStatus=['live'=>'Live','beta'=>'Beta','soon'=>'Q3 2026','plan'=>'Geplant'][$r['status']]; ?>
      <a href="/features/<?= $rel ?>" data-reveal data-reveal-delay="<?= $i ?>" class="card" style="text-decoration:none;cursor:pointer;display:block">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px"><span class="chip" style="font-size:11px"><?= htmlspecialchars($r['category']) ?></span><span class="status <?= $r['status'] ?>"><?= $rStatus ?></span></div>
        <h3 style="font-size:17px;margin-bottom:6px"><?= htmlspecialchars($r['title']) ?> →</h3>
        <p style="color:var(--mute);font-size:14px"><?= htmlspecialchars($r['subtitle']) ?></p>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>
<?php require __DIR__.'/_layout-end.php'; ?>
