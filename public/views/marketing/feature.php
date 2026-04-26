<?php
/**
 * Marketing Feature Detail Template — /features/{slug}
 * v1.3: + Pain & Solution Sections (geladen aus feature-pains.php)
 */
$slug = $GLOBALS['feature_slug'] ?? '';
$features = require __DIR__.'/feature-data.php';
$pains_all = @require __DIR__.'/feature-pains.php';

if(!isset($features[$slug])){
  http_response_code(404);
  $meta=['title'=>'Feature nicht gefunden — Glulando','description'=>'Diese Funktion existiert nicht.','active'=>'features'];
  require __DIR__.'/_layout-start.php';
  echo '<section style="padding:120px 0;text-align:center"><div class="container"><h1>404 — Feature nicht gefunden</h1><p class="lead" style="margin:20px auto 32px">Schau dir alle Features im Überblick an.</p><a href="/features" class="btn btn-primary">Alle Features ansehen</a></div></section>';
  require __DIR__.'/_layout-end.php';
  exit;
}

$f = $features[$slug];
$ps = is_array($pains_all) && isset($pains_all[$slug]) ? $pains_all[$slug] : null;
$statusLabel = ['live'=>'Live','beta'=>'Beta','soon'=>'Q3 2026','q4_2026'=>'Q4 2026','q1_2027'=>'Q1 2027','q2_2027'=>'Q2 2027','q3_2027'=>'Q3 2027','q4_2027'=>'Q4 2027','plan'=>'Geplant'][$f['status']] ?? 'Live';
$statusText  = ['live'=>'Sofort verfügbar in der Community','beta'=>'Verfügbar — wird laufend verbessert','soon'=>'Launch in Q3 2026','q4_2026'=>'Launch in Q4 2026','q1_2027'=>'Launch in Q1 2027','q2_2027'=>'Launch in Q2 2027','q3_2027'=>'Launch in Q3 2027','q4_2027'=>'Launch in Q4 2027','plan'=>'Geplant — kommt nach dem Launch'][$f['status']] ?? '';
$statusCss = in_array($f['status'],['q4_2026','q1_2027','q2_2027','q3_2027','q4_2027']) ? 'plan' : $f['status'];

$meta=[
  'title'=>$f['title'].' — Glulando',
  'description'=>$f['subtitle'].'. '.substr(strip_tags($f['description']),0,140),
  'canonical'=>'https://glulando.de/features/'.$slug,
  'active'=>'features'
];
require __DIR__.'/_layout-start.php';
?>
<style>
  .ft-hero{padding:60px 0 30px;position:relative}
  .ft-pain{padding:50px 0;background:var(--surface)}
  .ft-pain-card{padding:22px;border:1px solid var(--border);border-radius:14px;background:#fff;border-left:3px solid #d63031}
  .ft-pain-card h3{font-size:16px;margin-bottom:8px}
  .ft-sol{padding:50px 0}
  .ft-sol-card{padding:22px;border-radius:14px;background:linear-gradient(135deg,var(--gold-bg),#fff);border:1px solid var(--gold)}
  .ft-sol-card h3{font-size:16px;margin-bottom:8px}
  .ft-vid{padding:30px 0 60px}
  .ft-detail{padding:50px 0;background:var(--surface)}
  .ft-detail-grid{gap:50px;align-items:flex-start;max-width:1000px;margin:0 auto}
  .ft-uc{padding:60px 0}
  .ft-cta{padding:80px 0;background:linear-gradient(135deg,var(--gold-bg),#fff)}
  .ft-rel{padding:70px 0;background:var(--surface)}
  @media(max-width:768px){
    .ft-hero{padding:40px 0 16px}
    .ft-pain,.ft-sol{padding:36px 0}
    .ft-vid{padding:16px 0 36px}
    .ft-detail{padding:36px 0}
    .ft-detail-grid{gap:28px}
    .ft-uc{padding:40px 0}
    .ft-cta{padding:56px 0}
    .ft-rel{padding:48px 0}
    .ft-pain-card,.ft-sol-card{padding:18px}
  }
  @media(max-width:560px){
    .ft-hero h1{font-size:1.9rem}
  }
</style>
<!-- HERO -->
<section class="ft-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <nav data-reveal style="font-size:13px;color:var(--mute);margin-bottom:24px"><a href="/features" style="color:var(--mute)">Funktionen</a> <span style="margin:0 8px;color:var(--dim)">/</span> <span style="color:var(--ink-2)"><?= htmlspecialchars($f['category']) ?></span> <span style="margin:0 8px;color:var(--dim)">/</span> <span style="color:var(--ink)"><?= htmlspecialchars($f['title']) ?></span></nav>
    <div style="max-width:780px">
      <div data-reveal style="display:flex;gap:10px;align-items:center;margin-bottom:18px;flex-wrap:wrap"><span class="status <?= $statusCss ?>"><?= $statusLabel ?></span><span class="chip"><?= htmlspecialchars($f['category']) ?></span></div>
      <h1 data-reveal data-reveal-delay="1"><?= htmlspecialchars($f['title']) ?></h1>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:18px 0 0"><?= htmlspecialchars($f['subtitle']) ?></p>
      <?php if(!in_array($f['status'],['live'])): ?>
        <div data-reveal data-reveal-delay="3" style="background:var(--gold-bg);border:1px solid var(--gold);border-radius:10px;padding:14px 18px;margin-top:24px;display:flex;gap:12px;align-items:center;font-size:14px;color:#8a6a1f;font-weight:500;max-width:640px"><span style="font-size:20px">↗</span><div><?= htmlspecialchars($statusText) ?></div></div>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- PAIN -->
<?php if($ps && !empty($ps['pains'])): ?>
<section class="ft-pain">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 32px">
      <span class="chip" style="background:#fee;color:#d63031;border-color:#fcc" data-reveal>Das Problem</span>
      <h2 data-reveal data-reveal-delay="1" style="margin-top:14px">Ohne <?= htmlspecialchars($f['title']) ?> sieht's so aus.</h2>
    </div>
    <div class="grid grid-3" style="max-width:1000px;margin:0 auto">
      <?php foreach($ps['pains'] as $i=>$p): ?>
      <div class="ft-pain-card" data-reveal data-reveal-delay="<?= $i ?>">
        <div style="font-size:24px;margin-bottom:8px"><?= $p[0] ?></div>
        <h3><?= htmlspecialchars($p[1]) ?></h3>
        <p style="color:var(--mute);font-size:14px;margin:0"><?= htmlspecialchars($p[2]) ?></p>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- SOLUTION -->
<?php if($ps && !empty($ps['solutions'])): ?>
<section class="ft-sol">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 32px">
      <span class="chip chip-gold" data-reveal>Die Lösung</span>
      <h2 data-reveal data-reveal-delay="1" style="margin-top:14px"><?= htmlspecialchars($f['title']) ?> löst das so.</h2>
    </div>
    <div class="grid grid-3" style="max-width:1000px;margin:0 auto">
      <?php foreach($ps['solutions'] as $i=>$s): ?>
      <div class="ft-sol-card" data-reveal data-reveal-delay="<?= $i ?>">
        <div style="font-size:24px;margin-bottom:8px"><?= $s[0] ?></div>
        <h3><?= htmlspecialchars($s[1]) ?></h3>
        <p style="color:var(--mute);font-size:14px;margin:0"><?= htmlspecialchars($s[2]) ?></p>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- VIDEO PLACEHOLDER -->
<section class="ft-vid">
  <div class="container">
    <div data-reveal style="max-width:960px;margin:0 auto;border-radius:18px;overflow:hidden;box-shadow:var(--shadow-strong);background:#fff;border:1px solid var(--border-2);position:relative;aspect-ratio:16/9;cursor:pointer">
      <div style="position:absolute;inset:0;background:radial-gradient(circle at 50% 50%,var(--gold-bg-strong),transparent 60%)"></div>
      <div style="position:absolute;inset:0;display:grid;place-items:center">
        <div style="text-align:center;padding:0 16px">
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
<section class="ft-detail">
  <div class="container">
    <div class="grid grid-2 ft-detail-grid">
      <div data-reveal>
        <span class="chip chip-gold mb-12">Im Detail</span>
        <h2 style="font-size:1.8rem">Was steckt drin.</h2>
        <p style="color:var(--mute);font-size:15px;margin-top:14px;line-height:1.75"><?= htmlspecialchars($f['description']) ?></p>
      </div>
      <div data-reveal data-reveal-delay="1" class="card" style="background:#fff;border-color:var(--border-2)">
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
<section class="ft-uc">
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

<!-- CTA: Free Community Single-Focus -->
<section class="ft-cta">
  <div class="container">
    <div data-reveal style="max-width:640px;margin:0 auto;text-align:center">
      <span class="chip chip-gold mb-12">Sei beim Launch dabei</span>
      <h2 style="margin-bottom:14px">
        <?php if($statusCss==='plan' || in_array($f['status'],['soon'])): ?>
          Verpasse den Launch nicht.
        <?php else: ?>
          Bereit für <?= htmlspecialchars($f['title']) ?>?
        <?php endif; ?>
      </h2>
      <p class="lead" style="margin:0 auto 28px">
        <?php if($statusCss==='plan' || in_array($f['status'],['soon'])): ?>
          Tritt der Insider-Community kostenlos bei — du bekommst eine Push, sobald <?= htmlspecialchars($f['title']) ?> live geht. Plus: Strategien, Kurse, Behind-the-Scenes vor jedem Launch.
        <?php else: ?>
          Tritt der Insider-Community kostenlos bei — Strategien, Kurse, Launches, alles inklusive. Der Plattform-Launch ist am 11. Juni 2026.
        <?php endif; ?>
      </p>
      <a href="https://community.glulando.de/register" class="btn btn-primary" style="padding:16px 32px;font-size:16px">Jetzt kostenlos beitreten →</a>
      <p style="color:var(--mute);font-size:12.5px;margin-top:18px">Du willst lieber auf den Lifetime-Deal beim Launch warten? <a href="/founders" style="color:#8a6a1f;font-weight:600;text-decoration:underline">Auf die Founders-Liste →</a></p>
    </div>
  </div>
</section>

<!-- RELATED -->
<?php if(!empty($f['related'])): ?>
<section class="ft-rel">
  <div class="container">
    <div class="text-center mb-40"><span class="chip chip-gold mb-12" data-reveal>Verwandte Features</span><h2 data-reveal data-reveal-delay="1" style="font-size:1.6rem">Passt gut zu <?= htmlspecialchars($f['title']) ?></h2></div>
    <div class="grid grid-3" style="max-width:1000px;margin:0 auto">
      <?php foreach($f['related'] as $i=>$rel): if(!isset($features[$rel])) continue; $r=$features[$rel];
        $rLabel=['live'=>'Live','beta'=>'Beta','soon'=>'Q3 2026','q4_2026'=>'Q4 2026','q1_2027'=>'Q1 2027','q2_2027'=>'Q2 2027','q3_2027'=>'Q3 2027','q4_2027'=>'Q4 2027','plan'=>'Geplant'][$r['status']] ?? 'Live';
        $rCss = in_array($r['status'],['q4_2026','q1_2027','q2_2027','q3_2027','q4_2027']) ? 'plan' : $r['status']; ?>
      <a href="/features/<?= $rel ?>" data-reveal data-reveal-delay="<?= $i ?>" class="card" style="text-decoration:none;cursor:pointer;display:block;background:#fff">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:8px"><span class="chip" style="font-size:11px"><?= htmlspecialchars($r['category']) ?></span><span class="status <?= $rCss ?>"><?= $rLabel ?></span></div>
        <h3 style="font-size:17px;margin-bottom:6px"><?= htmlspecialchars($r['title']) ?> →</h3>
        <p style="color:var(--mute);font-size:14px"><?= htmlspecialchars($r['subtitle']) ?></p>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>
<?php require __DIR__.'/_layout-end.php'; ?>
