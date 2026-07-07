<?php
$meta=['title'=>'Preise — Werden zum Launch am 10. Juni 2026 freigeschaltet','description'=>'Glulando launcht am 10. Juni 2026 um 20:00 Uhr. Bis dahin findest du hier alle Infos zum Lite-Plan.','canonical'=>'https://glulando.de/preise','active'=>'pricing'];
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
    <h1 data-reveal data-reveal-delay="1">Glulando launcht am <span class="gold-grad">10. Juni 2026 um 20:00 Uhr</span>.</h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Die Preise und der Setup-Flow werden am Launch-Tag freigeschaltet. Bis dahin findest du hier alle Infos zum Lite-Plan.</p>

    <div data-reveal data-reveal-delay="3" class="card pri-card">
      <div class="chip chip-gold mb-12">⚡ Glulando Lite</div>
      <h3 style="font-size:22px;margin-bottom:10px">Was du beim Launch bekommst</h3>
      <p style="color:var(--mute);font-size:14.5px;margin-bottom:20px">Eine fertige KI-Community in 60 Sekunden &mdash; alles inklusive, kein Setup-Marathon.</p>
      <ul class="checks" style="font-size:14px;margin-bottom:24px">
        <li>10 KI-Experten + 1 KI-Coach (auto-postend)</li>
        <li>30 Tage Auto-Post-Kalender ab Tag 1</li>
        <li>Funnel- &amp; Page-Builder (KI-gest&uuml;tzt)</li>
        <li>RAG-Wissensdatenbank (PDF, YouTube, Text)</li>
        <li>AI-Branding (Logo, Farben, Slogan)</li>
        <li>Eigene Subdomain (deins.glulando.de)</li>
        <li>DS24-Affiliate-Empfehlungen integriert</li>
        <li>Push-Notifications &amp; Mobile-First</li>
      </ul>
      <p style="font-size:13px;color:var(--mute);margin:0">Preise und Setup-Flow gehen am 10. Juni 2026 um 20:00 Uhr live.</p>
    </div>

    <p data-reveal data-reveal-delay="4" style="margin-top:32px;font-size:13px;color:var(--mute)">Erst neugierig? <a href="/features" style="color:#8a6a1f;font-weight:600">Schau dir alle Features an →</a></p>
  </div>
</section>
<?php require __DIR__.'/_layout-end.php'; ?>
