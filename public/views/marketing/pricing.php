<?php
$meta=['title'=>'Preise — Werden zum Launch am 11. Juni 2026 freigeschaltet','description'=>'Glulando launcht am 11. Juni 2026. Tritt der kostenlosen Insider-Community bei oder sichere dir einen Founders-Slot.','canonical'=>'https://glulando.de/preise','active'=>'pricing'];
require __DIR__.'/_layout-start.php';
?>
<section style="padding:80px 0 30px;position:relative;min-height:60vh;display:flex;align-items:center">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;text-align:center;max-width:780px;margin:0 auto">
    <span class="eyebrow" data-reveal><span class="dot"></span>Preise werden zum Launch freigeschaltet</span>
    <h1 data-reveal data-reveal-delay="1">Glulando launcht am <span class="gold-grad">11. Juni 2026</span>.</h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Bis zum Launch gibt es <strong style="color:var(--ink)">zwei Wege</strong>, früh dabei zu sein. Wähle, was zu dir passt.</p>

    <!-- 2 PATHS -->
    <div class="grid grid-2" style="max-width:840px;margin:48px auto 0;gap:18px;text-align:left">
      <div class="card" data-reveal data-reveal-delay="3" style="background:#fff">
        <div class="chip chip-accent mb-12">⚡ Schnellstart · 30 Sek.</div>
        <h3 style="font-size:20px;margin-bottom:8px">Kostenlose Insider-Community</h3>
        <p style="color:var(--mute);font-size:14px;margin-bottom:16px">Tritt jetzt bei, kein Risiko. Behind-the-Scenes, KI-Coach testen, Push-Notification beim Launch.</p>
        <ul class="checks" style="font-size:13.5px;margin-bottom:18px"><li>10 Gratis-Credits</li><li>KI-Coach 5 Nachrichten/Tag</li><li>Wöchentliche Behind-the-Scenes-Videos</li><li>Bonus für Free-Members am Launch-Tag</li></ul>
        <a href="https://community.glulando.de/register" class="btn btn-primary" style="width:100%">Kostenlos beitreten</a>
      </div>
      <div class="card" data-reveal data-reveal-delay="4" style="background:linear-gradient(180deg,#fff,var(--gold-bg));border:2px solid var(--gold);position:relative">
        <div style="position:absolute;top:-12px;right:20px;background:var(--gold);color:var(--ink);padding:5px 12px;border-radius:999px;font-size:11px;font-weight:800;letter-spacing:.3px">★ 100 SLOTS</div>
        <div class="chip chip-gold mb-12">🏆 Lifetime · Profis</div>
        <h3 style="font-size:20px;margin-bottom:8px">Founders-Liste sichern</h3>
        <p style="color:var(--mute);font-size:14px;margin-bottom:16px">Beim Launch bekommst du als Erster Zugang zum einmaligen Lifetime-Deal. Limitiert auf 100 Slots.</p>
        <ul class="checks" style="font-size:13.5px;margin-bottom:18px"><li>Bevorzugter Zugriff am 11.06.2026</li><li>Exklusiver Lifetime-Preis</li><li>Founders-Status in der Community</li><li>Treuepreise für zukünftige Module</li></ul>
        <a href="/founders" class="btn btn-secondary" style="width:100%;border-color:var(--gold);color:#8a6a1f">Mehr zur Founders-Liste →</a>
      </div>
    </div>

    <p data-reveal data-reveal-delay="4" style="margin-top:32px;font-size:13px;color:var(--mute)">Du fragst dich, was Glulando alles kann? <a href="/features" style="color:#8a6a1f;font-weight:700">Schau dir alle Features an →</a></p>
  </div>
</section>
<?php require __DIR__.'/_layout-end.php'; ?>
