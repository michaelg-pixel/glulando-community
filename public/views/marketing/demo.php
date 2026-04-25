<?php
$meta=['title'=>'Live-Demo — Glulando in Aktion erleben','description'=>'Schau dir die Glulando Insider-Community live an. Echter KI-Coach, echte Members, echte Funnels. Kostenlos und ohne Anmeldung.','canonical'=>'https://glulando.de/demo','active'=>'demo'];
require __DIR__.'/_layout-start.php';
?>
<section style="padding:80px 0 40px;position:relative">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;text-align:center;max-width:780px;margin:0 auto">
    <span class="eyebrow" data-reveal><span class="dot"></span>Echte Plattform · Keine Klick-Tour</span>
    <h1 data-reveal data-reveal-delay="1">Sieh Glulando <span class="gradient-text">live in Aktion.</span></h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Tritt der echten Glulando-Insider-Community bei. Chatte mit dem KI-Coach, sieh dir Funnels und Kurse an — kostenlos, ohne Verpflichtung.</p>
    <div data-reveal data-reveal-delay="3" style="display:flex;gap:12px;justify-content:center;margin-top:36px;flex-wrap:wrap">
      <a href="https://community.glulando.de/register" class="btn btn-primary">Community kostenlos beitreten</a>
      <a href="#video" class="btn btn-secondary">Video-Tour ansehen</a>
    </div>
  </div>
</section>

<!-- VIDEO PLACEHOLDER -->
<section id="video" style="padding:30px 0 70px">
  <div class="container">
    <div data-reveal style="max-width:960px;margin:0 auto;border-radius:18px;overflow:hidden;box-shadow:var(--shadow);background:linear-gradient(180deg,var(--surface),var(--surface-2));border:1px solid var(--border-strong);position:relative;aspect-ratio:16/9;cursor:pointer" id="videoPlaceholder">
      <div style="position:absolute;inset:0;background:radial-gradient(circle at 50% 50%,rgba(102,126,234,.25),transparent 60%)"></div>
      <div style="position:absolute;inset:0;display:grid;place-items:center">
        <div style="text-align:center">
          <div style="width:88px;height:88px;border-radius:50%;background:var(--grad);display:grid;place-items:center;margin:0 auto 18px;box-shadow:0 20px 50px -10px rgba(102,126,234,.7);transition:transform .3s" onmouseover="this.style.transform='scale(1.08)'" onmouseout="this.style.transform=''">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="white"><polygon points="5 3 19 12 5 21 5 3"/></svg>
          </div>
          <div style="font-size:17px;font-weight:700;margin-bottom:6px">Glulando in 90 Sekunden</div>
          <div style="font-size:13px;color:var(--text-muted)">Eigene Subdomain · KI-Coach · Funnels · Kurse</div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- WHAT YOU'LL SEE -->
<section style="padding:60px 0;background:linear-gradient(180deg,var(--bg),var(--bg-2))">
  <div class="container">
    <div class="text-center mb-60" style="max-width:700px;margin:0 auto 50px"><span class="chip mb-12" data-reveal>Was dich erwartet</span><h2 data-reveal data-reveal-delay="1">In der Community siehst du</h2></div>
    <div class="grid grid-3">
      <div class="card" data-reveal>
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg></div>
        <h3>KI-Coach im Live-Chat</h3>
        <p style="color:var(--text-muted);font-size:14.5px">Chatte mit unserem Marketing-KI-Coach. Stelle Fragen zu Online-Marketing, Funnels oder deiner Nische.</p>
      </div>
      <div class="card" data-reveal data-reveal-delay="1">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></div>
        <h3>Echter Community-Feed</h3>
        <p style="color:var(--text-muted);font-size:14.5px">Über 30 aktive Members, tägliche Posts, Erfolgsstories — sieh wie eine lebendige Community auf Glulando aussieht.</p>
      </div>
      <div class="card" data-reveal data-reveal-delay="2">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg></div>
        <h3>Beispiel-Kurse & Webinare</h3>
        <p style="color:var(--text-muted);font-size:14.5px">Schau dir KI-generierte Videokurse und Evergreen-Webinare an. Verstehe, was unsere KI für dich produziert.</p>
      </div>
    </div>
  </div>
</section>

<!-- 2-COLUMN: DEMO PATHS -->
<section style="padding:70px 0">
  <div class="container">
    <div class="text-center mb-40"><h2 data-reveal>Zwei Wege, Glulando kennenzulernen</h2></div>
    <div class="grid grid-2" style="max-width:900px;margin:0 auto">
      <div class="card" data-reveal>
        <div class="chip chip-accent mb-12">⚡ Schnellstart · 30 Sek.</div>
        <h3 style="font-size:20px;margin-bottom:10px">Community beitreten</h3>
        <p style="color:var(--text-muted);font-size:14.5px;margin-bottom:18px">Registrier dich kostenlos, erkunde die Plattform aus Member-Perspektive. Du erhältst 10 Gratis-Credits und siehst alles, was Members sehen.</p>
        <ul class="checks" style="font-size:13.5px;margin-bottom:20px"><li>10 Gratis-Credits</li><li>KI-Coach-Zugang</li><li>Community-Feed lesen & posten</li><li>Beispiel-Kurse ansehen</li></ul>
        <a href="https://community.glulando.de/register" class="btn btn-primary" style="width:100%">Jetzt beitreten</a>
      </div>
      <div class="card" data-reveal data-reveal-delay="1">
        <div class="chip mb-12">📅 Persönlich · 15 Min.</div>
        <h3 style="font-size:20px;margin-bottom:10px">Live-Demo mit uns</h3>
        <p style="color:var(--text-muted);font-size:14.5px;margin-bottom:18px">Buche einen 15-min Call. Wir zeigen dir Glulando aus Admin-Perspektive: Subdomain-Setup, KI-Coach trainieren, ersten Funnel bauen.</p>
        <ul class="checks" style="font-size:13.5px;margin-bottom:20px"><li>Komplette Admin-Tour</li><li>Eigener Use-Case besprochen</li><li>Migrations-Pfad geklärt</li><li>Pricing-Beratung</li></ul>
        <a href="https://app.glulando.de/signup?plan=starter" class="btn btn-secondary" style="width:100%">Direkt starten</a>
      </div>
    </div>
  </div>
</section>

<!-- TESTIMONIAL ROW -->
<section style="padding:60px 0;background:linear-gradient(180deg,var(--bg-2),var(--bg))">
  <div class="container">
    <div class="text-center mb-40"><span class="chip mb-12" data-reveal>Was unsere Admins sagen</span><h2 data-reveal data-reveal-delay="1">Echte Stimmen aus der Community</h2></div>
    <div class="grid grid-3">
      <?php foreach([
        ['Lukas M.','Fitness-Coach','Nach 2 Wochen Glulando hatte ich mehr Engagement als in 6 Monaten Skool. Der KI-Coach übernimmt 90% der Standardfragen.','LM'],
        ['Sarah K.','Online-Yogalehrerin','Endlich eine Plattform mit deutscher Sprache und DSGVO. Mein Voice-Clone klingt wie ich — Members merken den Unterschied nicht.','SK'],
        ['Tom R.','Marketing-Berater','Funnel-Builder ist besser als FunnelCockpit. Plus eingebauter KI-Coach plus Community = unschlagbares Bundle.','TR'],
      ] as $i=>$t): ?>
      <div class="card" data-reveal data-reveal-delay="<?=$i?>">
        <div style="display:flex;gap:12px;align-items:center;margin-bottom:14px"><div style="width:44px;height:44px;border-radius:50%;background:var(--grad);display:grid;place-items:center;font-weight:800;color:#fff;font-size:14px"><?=$t[3]?></div><div><div style="font-weight:700;font-size:14px"><?=$t[0]?></div><div style="font-size:12px;color:var(--text-muted)"><?=$t[1]?></div></div></div>
        <p style="color:var(--text-muted);font-size:14px;font-style:italic">„<?=$t[2]?>"</p>
        <div style="margin-top:14px;color:#fbbf24;font-size:14px">★★★★★</div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section style="padding:80px 0;text-align:center"><div class="container"><h2 data-reveal>Bereit zu starten?</h2><p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 32px">Tritt der Community kostenlos bei oder starte direkt deine eigene.</p><div data-reveal data-reveal-delay="2" style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap"><a href="https://community.glulando.de/register" class="btn btn-secondary">Kostenlos beitreten</a><a href="https://app.glulando.de/signup?plan=starter" class="btn btn-primary">Pro starten — 69 €/M</a></div></div></section>
<?php require __DIR__.'/_layout-end.php'; ?>
