<?php
$meta=['title'=>'Live-Demo — Glulando in Aktion erleben','description'=>'Schau dir die Glulando Insider-Community live an. Echter KI-Coach, echte Members, echte Funnels. Kostenlos und ohne Anmeldung.','canonical'=>'https://glulando.de/demo','active'=>'demo'];
require __DIR__.'/_layout-start.php';
?>
<style>
  .dm-hero{padding:80px 0 40px;position:relative}
  .dm-vid{padding:30px 0 70px}
  .dm-sec{padding:60px 0}
  .dm-cta-sec{padding:70px 0}
  .dm-final{padding:80px 0;text-align:center;background:linear-gradient(135deg,var(--gold-bg),#fff)}
  .dm-cta-card{max-width:640px;margin:0 auto;background:#fff;padding:32px;border:2px solid var(--gold);box-shadow:var(--shadow-strong);text-align:center}
  @media(max-width:640px){
    .dm-hero{padding:48px 0 20px}
    .dm-vid{padding:20px 0 44px}
    .dm-sec{padding:40px 0}
    .dm-cta-sec{padding:44px 0}
    .dm-final{padding:48px 0}
    .dm-cta-card{padding:24px 18px}
  }
</style>
<section class="dm-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;text-align:center;max-width:780px;margin:0 auto">
    <span class="eyebrow" data-reveal><span class="dot"></span>Echte Plattform · Keine Klick-Tour</span>
    <h1 data-reveal data-reveal-delay="1">Sieh Glulando <span class="gold-grad">live in Aktion.</span></h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Tritt der echten Glulando-Insider-Community bei. Chatte mit dem KI-Coach, sieh dir Funnels und Kurse an — kostenlos, ohne Verpflichtung.</p>
    <div data-reveal data-reveal-delay="3" style="display:flex;gap:12px;justify-content:center;margin-top:36px;flex-wrap:wrap">
      <a href="https://community.glulando.de/register" class="btn btn-primary">Community kostenlos beitreten</a>
      <a href="#video" class="btn btn-secondary">Video-Tour ansehen</a>
    </div>
  </div>
</section>

<!-- VIDEO PLACEHOLDER -->
<section id="video" class="dm-vid">
  <div class="container">
    <div data-reveal style="max-width:960px;margin:0 auto;border-radius:18px;overflow:hidden;box-shadow:var(--shadow-strong);background:#fff;border:1px solid var(--border-2);position:relative;aspect-ratio:16/9;cursor:pointer" id="videoPlaceholder">
      <div style="position:absolute;inset:0;background:radial-gradient(circle at 50% 50%,var(--gold-bg-strong),transparent 60%)"></div>
      <div style="position:absolute;inset:0;display:grid;place-items:center">
        <div style="text-align:center;padding:0 16px">
          <div style="width:88px;height:88px;border-radius:50%;background:var(--gold);display:grid;place-items:center;margin:0 auto 18px;box-shadow:0 16px 40px -10px rgba(232,201,122,.7);transition:transform .3s" onmouseover="this.style.transform='scale(1.08)'" onmouseout="this.style.transform=''">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="#0f0f0f"><polygon points="5 3 19 12 5 21 5 3"/></svg>
          </div>
          <div style="font-size:17px;font-weight:700;margin-bottom:6px;color:var(--ink)">Glulando in 90 Sekunden</div>
          <div style="font-size:13px;color:var(--mute)">Eigene Subdomain · KI-Coach · Funnels · Kurse</div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- WHAT YOU'LL SEE -->
<section class="dm-sec" style="background:var(--surface)">
  <div class="container">
    <div class="text-center mb-60" style="max-width:700px;margin:0 auto 50px"><span class="chip chip-gold mb-12" data-reveal>Was dich erwartet</span><h2 data-reveal data-reveal-delay="1">In der Community siehst du</h2></div>
    <div class="grid grid-3">
      <div class="card" data-reveal>
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg></div>
        <h3>KI-Coach im Live-Chat</h3>
        <p style="color:var(--mute);font-size:14.5px">Chatte mit unserem Marketing-KI-Coach. Stelle Fragen zu Online-Marketing, Funnels oder deiner Nische.</p>
      </div>
      <div class="card" data-reveal data-reveal-delay="1">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></div>
        <h3>Echter Community-Feed</h3>
        <p style="color:var(--mute);font-size:14.5px">Über 30 aktive Members, tägliche Posts, Erfolgsstories — sieh wie eine lebendige Community auf Glulando aussieht.</p>
      </div>
      <div class="card" data-reveal data-reveal-delay="2">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg></div>
        <h3>Beispiel-Kurse & Webinare</h3>
        <p style="color:var(--mute);font-size:14.5px">Schau dir KI-generierte Videokurse und Evergreen-Webinare an. Verstehe, was unsere KI für dich produziert.</p>
      </div>
    </div>
  </div>
</section>

<!-- DEMO BOX (Single CTA) -->
<section class="dm-cta-sec">
  <div class="container">
    <div data-reveal class="card dm-cta-card">
      <div class="chip chip-gold mb-12">⚡ In 30 Sekunden drin</div>
      <h3 style="font-size:24px;margin-bottom:10px">Community kostenlos beitreten</h3>
      <p style="color:var(--mute);font-size:14.5px;margin-bottom:24px">Erkunde die Plattform aus Member-Perspektive. Du siehst alles, was Members sehen.</p>
      <ul class="checks" style="font-size:14px;margin-bottom:24px;text-align:left;max-width:380px;margin-left:auto;margin-right:auto"><li>Wertvolle Strategien aus 100+ Communities</li><li>KI-Coach-Zugang zum Testen</li><li>Beispiel-Kurse & Webinare ansehen</li><li>Community-Feed lesen & posten</li><li>Push-Notification beim Plattform-Launch</li></ul>
      <a href="https://community.glulando.de/register" class="btn btn-primary" style="width:100%;padding:15px;font-size:15px">Jetzt kostenlos beitreten →</a>
    </div>
  </div>
</section>

<!-- TESTIMONIAL ROW -->
<section class="dm-sec" style="background:var(--surface)">
  <div class="container">
    <div class="text-center mb-40"><span class="chip chip-gold mb-12" data-reveal>Was unsere Admins sagen</span><h2 data-reveal data-reveal-delay="1">Echte Stimmen aus der Community</h2></div>
    <div class="grid grid-3">
      <?php foreach([
        ['Lukas M.','Fitness-Coach','Nach 2 Wochen Glulando hatte ich mehr Engagement als in 6 Monaten Skool. Der KI-Coach übernimmt 90% der Standardfragen.','LM'],
        ['Sarah K.','Online-Yogalehrerin','Endlich eine Plattform mit deutscher Sprache und DSGVO. Mein Voice-Clone klingt wie ich — Members merken den Unterschied nicht.','SK'],
        ['Tom R.','Marketing-Berater','Funnel-Builder ist besser als FunnelCockpit. Plus eingebauter KI-Coach plus Community = unschlagbares Bundle.','TR'],
      ] as $i=>$t): ?>
      <div class="card" data-reveal data-reveal-delay="<?=$i?>">
        <div style="display:flex;gap:12px;align-items:center;margin-bottom:14px"><div style="width:44px;height:44px;border-radius:50%;background:var(--gold);display:grid;place-items:center;font-weight:900;color:var(--ink);font-size:14px"><?=$t[3]?></div><div><div style="font-weight:700;font-size:14px"><?=$t[0]?></div><div style="font-size:12px;color:var(--mute)"><?=$t[1]?></div></div></div>
        <p style="color:var(--ink-2);font-size:14px;font-style:italic">„<?=$t[2]?>"</p>
        <div style="margin-top:14px;color:#e8a814;font-size:14px">★★★★★</div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- FINAL CTA -->
<section class="dm-final">
  <div class="container">
    <h2 data-reveal>Bereit, dabei zu sein?</h2>
    <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 32px">Tritt der Insider-Community kostenlos bei. Strategien, Kurse, Launches — alles inklusive.</p>
    <div data-reveal data-reveal-delay="2"><a href="https://community.glulando.de/register" class="btn btn-primary">Jetzt kostenlos beitreten →</a></div>
    <p data-reveal data-reveal-delay="3" style="color:var(--mute);font-size:12.5px;margin-top:24px">Du willst lieber auf den Lifetime-Deal beim Launch warten? <a href="/founders" style="color:#8a6a1f;font-weight:600;text-decoration:underline">Auf die Founders-Liste →</a></p>
  </div>
</section>
<?php require __DIR__.'/_layout-end.php'; ?>
