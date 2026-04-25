<?php
$meta=['title'=>'Preise — Werden zum Launch am 11. Juni 2026 freigeschaltet','description'=>'Glulando launcht am 11. Juni 2026. Tritt jetzt der kostenlosen Insider-Community bei und sei beim Launch dabei.','canonical'=>'https://glulando.de/preise','active'=>'pricing'];
require __DIR__.'/_layout-start.php';
?>
<style>
  .pri-hero{padding:80px 0 30px;position:relative;min-height:60vh;display:flex;align-items:center}
  .pri-card{max-width:560px;margin:48px auto 0;background:#fff;padding:36px 32px;border:2px solid var(--gold);box-shadow:var(--shadow-strong);text-align:left}
  @media(max-width:640px){
    .pri-hero{padding:48px 0 16px;min-height:auto}
    .pri-card{margin-top:32px;padding:26px 20px}
  }
</style>
<section class="pri-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;text-align:center;max-width:720px;margin:0 auto">
    <span class="eyebrow" data-reveal><span class="dot"></span>Preise werden zum Launch freigeschaltet</span>
    <h1 data-reveal data-reveal-delay="1">Glulando launcht am <span class="gold-grad">11. Juni 2026</span>.</h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Bis dahin gibt es nur einen Weg, früh dabei zu sein: tritt jetzt der kostenlosen Insider-Community bei. Genau dort findet der Launch statt.</p>

    <!-- SINGLE COMMUNITY BOX -->
    <div data-reveal data-reveal-delay="3" class="card pri-card">
      <div class="chip chip-gold mb-12">⚡ Kostenlos · 30 Sekunden</div>
      <h3 style="font-size:22px;margin-bottom:10px">Tritt der Insider-Community bei</h3>
      <p style="color:var(--mute);font-size:14.5px;margin-bottom:20px">Kein Kreditkarte. Keine Verpflichtung. Du bist beim Launch automatisch dabei.</p>
      <ul class="checks" style="font-size:14px;margin-bottom:24px">
        <li>Wertvolle Strategien aus 100+ Communities</li>
        <li>Kostenlose Kurse zu KI-Coaching, Funnels & Community-Aufbau</li>
        <li>Behind-the-Scenes-Videos vor jedem Launch</li>
        <li>Push-Notification, sobald wir live gehen</li>
      </ul>
      <a href="https://community.glulando.de/register" class="btn btn-primary" style="width:100%;padding:15px;font-size:15px">Jetzt kostenlos beitreten →</a>
    </div>

    <p data-reveal data-reveal-delay="4" style="margin-top:32px;font-size:13px;color:var(--mute)">Du willst lieber auf den Lifetime-Deal beim Launch warten? <a href="/founders" style="color:#8a6a1f;font-weight:600;text-decoration:underline">Auf die Founders-Liste →</a></p>
    <p data-reveal data-reveal-delay="4" style="margin-top:14px;font-size:13px;color:var(--mute)">Erst neugierig? <a href="/features" style="color:#8a6a1f;font-weight:600">Schau dir alle Features an →</a></p>
  </div>
</section>
<?php require __DIR__.'/_layout-end.php'; ?>
