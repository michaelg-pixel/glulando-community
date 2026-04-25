<?php
$meta=['title'=>'Glulando — Die KI-Community-Plattform · Launch 11. Juni 2026','description'=>'Eigene KI-Community mit Kursen, Webinaren, Funnels & KI-Coach. Eigene Marke, eigene Subdomain, in unter 7 Minuten live. Tritt der Insider-Community kostenlos bei und sei beim Launch dabei.','canonical'=>'https://glulando.de/','active'=>'home'];
require __DIR__.'/_layout-start.php';

// Launch-Date für Countdown
$launchDate = '2026-06-11T10:00:00+02:00';
?>
<!-- HERO -->
<section style="padding:80px 0 40px;position:relative">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <div style="max-width:840px;margin:0 auto;text-align:center">
      <span class="eyebrow" data-reveal><span class="dot"></span>Vor-Launch · Sei einer der ersten 100 Founders</span>
      <h1 data-reveal data-reveal-delay="1">Deine eigene <span class="gold-grad">KI-Community</span> in 7 Minuten live.</h1>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Eine Plattform für alles: Community, KI-Coach, Videokurse, Webinare, Funnels & Landingpages. Eigene Marke. Eigene Subdomain. Kein Code. Kein Drittanbieter.</p>

      <!-- COUNTDOWN -->
      <div data-reveal data-reveal-delay="3" id="countdownBox" style="margin:36px auto 0;max-width:480px;background:#fff;border:1px solid var(--gold);border-radius:14px;padding:18px 20px;box-shadow:0 8px 24px -8px rgba(232,201,122,.5)">
        <div style="font-size:11px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#8a6a1f;margin-bottom:10px">Launch in</div>
        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px">
          <div style="background:var(--gold-bg);border-radius:8px;padding:10px 4px"><strong id="cdD" style="display:block;font-size:24px;font-weight:900;color:var(--ink);font-variant-numeric:tabular-nums">00</strong><span style="font-size:10px;color:var(--mute);font-weight:600;letter-spacing:.4px;text-transform:uppercase">Tage</span></div>
          <div style="background:var(--gold-bg);border-radius:8px;padding:10px 4px"><strong id="cdH" style="display:block;font-size:24px;font-weight:900;color:var(--ink);font-variant-numeric:tabular-nums">00</strong><span style="font-size:10px;color:var(--mute);font-weight:600;letter-spacing:.4px;text-transform:uppercase">Std</span></div>
          <div style="background:var(--gold-bg);border-radius:8px;padding:10px 4px"><strong id="cdM" style="display:block;font-size:24px;font-weight:900;color:var(--ink);font-variant-numeric:tabular-nums">00</strong><span style="font-size:10px;color:var(--mute);font-weight:600;letter-spacing:.4px;text-transform:uppercase">Min</span></div>
          <div style="background:var(--gold-bg);border-radius:8px;padding:10px 4px"><strong id="cdS" style="display:block;font-size:24px;font-weight:900;color:var(--ink);font-variant-numeric:tabular-nums">00</strong><span style="font-size:10px;color:var(--mute);font-weight:600;letter-spacing:.4px;text-transform:uppercase">Sek</span></div>
        </div>
        <div style="font-size:12.5px;color:var(--mute);margin-top:10px;font-weight:600">11. Juni 2026 · 10:00 Uhr · Launch #1 Genesis</div>
      </div>

      <div data-reveal data-reveal-delay="4" style="display:flex;gap:12px;justify-content:center;margin-top:32px;flex-wrap:wrap">
        <a href="https://community.glulando.de/register" class="btn btn-primary">Kostenlos beitreten →</a>
        <a href="/founders" class="btn btn-secondary">Founders-Liste sichern</a>
      </div>
      <div data-reveal data-reveal-delay="4" style="display:flex;gap:18px;justify-content:center;margin-top:18px;flex-wrap:wrap;color:var(--mute);font-size:13px">
        <span>✓ Behind-the-Scenes Videos</span><span>✓ Push-Benachrichtigung beim Launch</span><span>✓ KI-Coach kostenlos testen</span>
      </div>
    </div>

    <!-- Hero Mockup -->
    <div data-reveal data-reveal-delay="4" style="margin-top:60px;position:relative">
      <div data-parallax="0.05" style="background:#fff;border:1px solid var(--border-2);border-radius:18px;padding:14px;box-shadow:var(--shadow-strong);max-width:1000px;margin:0 auto">
        <div style="display:flex;gap:6px;padding:6px 4px 10px;align-items:center"><span style="width:11px;height:11px;border-radius:50%;background:#ff5f57"></span><span style="width:11px;height:11px;border-radius:50%;background:#febc2e"></span><span style="width:11px;height:11px;border-radius:50%;background:#28c840"></span><span style="margin-left:auto;font-size:11px;color:var(--dim)">deine-community.glulando.de</span></div>
        <div style="background:var(--surface);border-radius:10px;overflow:hidden;aspect-ratio:16/9;position:relative">
          <div style="position:absolute;inset:0;background:radial-gradient(circle at 30% 30%,rgba(232,201,122,.18),transparent 50%),radial-gradient(circle at 70% 70%,rgba(26,140,99,.1),transparent 50%)"></div>
          <div style="position:relative;height:100%;display:grid;grid-template-columns:200px 1fr;gap:1px;background:var(--border)">
            <div style="background:#fff;padding:18px 14px;display:flex;flex-direction:column;gap:10px">
              <div style="display:flex;align-items:center;gap:8px;padding:8px;background:var(--gold-bg);border-radius:6px;font-size:12px;font-weight:600;color:#8a6a1f">🏠 Home</div>
              <div style="padding:8px;font-size:12px;color:var(--mute)">💬 Feed</div><div style="padding:8px;font-size:12px;color:var(--mute)">🤖 KI-Coach</div><div style="padding:8px;font-size:12px;color:var(--mute)">🎥 Kurse</div><div style="padding:8px;font-size:12px;color:var(--mute)">📊 Funnel</div>
            </div>
            <div style="background:var(--bg-2);padding:24px;display:flex;flex-direction:column;gap:14px">
              <div style="font-size:18px;font-weight:700">Admin Dashboard</div>
              <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px"><div style="background:#fff;border:1px solid var(--border);border-radius:8px;padding:12px"><div style="color:var(--accent);font-size:18px;font-weight:800">847</div><div style="font-size:10px;color:var(--dim);font-weight:600">MEMBERS</div></div><div style="background:#fff;border:1px solid var(--border);border-radius:8px;padding:12px"><div style="color:var(--accent);font-size:18px;font-weight:800">12.430€</div><div style="font-size:10px;color:var(--dim);font-weight:600">UMSATZ 30T</div></div><div style="background:#fff;border:1px solid var(--border);border-radius:8px;padding:12px"><div style="color:var(--accent);font-size:18px;font-weight:800">42</div><div style="font-size:10px;color:var(--dim);font-weight:600">ONLINE</div></div></div>
              <div style="background:var(--gold-bg);border:1px solid var(--gold);border-radius:8px;padding:12px;font-size:11px"><div style="font-weight:700;margin-bottom:4px;color:#8a6a1f">🤖 KI-Coach · Aktiv</div><div style="color:var(--mute)">3 Members im Chat — Auto-Reply läuft</div></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 2 PATHS: Free Community vs Founders -->
<section style="padding:60px 0;background:var(--surface)">
  <div class="container">
    <div class="text-center mb-40" style="max-width:700px;margin:0 auto 40px">
      <span class="chip chip-gold mb-12" data-reveal>Bevor der Launch live geht</span>
      <h2 data-reveal data-reveal-delay="1">Du hast zwei Wege, früh dabei zu sein.</h2>
    </div>
    <div class="grid grid-2" style="max-width:920px;margin:0 auto">
      <!-- FREE COMMUNITY -->
      <div class="card" data-reveal style="background:#fff">
        <div class="chip chip-accent mb-12">⚡ Schnellstart · 30 Sek.</div>
        <h3 style="font-size:22px;margin-bottom:8px">Tritt der Insider-Community bei.</h3>
        <p style="color:var(--mute);font-size:14.5px;margin-bottom:18px">Kostenlos, ohne Verpflichtung. Du bekommst Behind-the-Scenes-Videos, kannst den KI-Coach testen, siehst die Plattform live wachsen.</p>
        <ul class="checks" style="font-size:14px;margin-bottom:22px"><li>10 Gratis-Credits zum Start</li><li>KI-Coach 5 Nachrichten/Tag</li><li>Wöchentliche Behind-the-Scenes-Videos</li><li>Push-Notification beim Launch</li><li>Bonus für Free-Members am Launch-Tag</li></ul>
        <a href="https://community.glulando.de/register" class="btn btn-primary" style="width:100%">Kostenlos beitreten</a>
      </div>
      <!-- FOUNDERS WAITLIST -->
      <div class="card" data-reveal data-reveal-delay="1" style="border:2px solid var(--gold);background:linear-gradient(180deg,#fff,var(--gold-bg));position:relative">
        <div style="position:absolute;top:-12px;right:20px;background:var(--gold);color:var(--ink);padding:5px 12px;border-radius:999px;font-size:11px;font-weight:800;letter-spacing:.3px">★ NUR 100 SLOTS</div>
        <div class="chip chip-gold mb-12">🏆 Lifetime · Profis</div>
        <h3 style="font-size:22px;margin-bottom:8px">Sichere dir den Founders-Lifetime.</h3>
        <p style="color:var(--mute);font-size:14.5px;margin-bottom:18px">Am Launch-Tag bekommst du als Erster Zugang zum einmaligen Founders-Deal — limitiert auf 100 Slots, danach nie wieder zu diesem Preis.</p>
        <ul class="checks" style="font-size:14px;margin-bottom:22px"><li>Bevorzugter Zugriff am 11.06.2026 · 10:00 Uhr</li><li>Lifetime-Zugang zum Heute-Bundle</li><li>Founders-Status in der Community</li><li>Exklusives Treuepreis-Recht für neue Module</li></ul>
        <a href="/founders" class="btn btn-secondary" style="width:100%;border-color:var(--gold);color:#8a6a1f">Mehr zur Founders-Liste →</a>
      </div>
    </div>
  </div>
</section>

<!-- LOGO BAR -->
<section style="padding:30px 0;border-top:1px solid var(--border);border-bottom:1px solid var(--border);background:#fff">
  <div class="container">
    <p data-reveal style="text-align:center;color:var(--mute);font-size:13px;font-weight:600;letter-spacing:1.5px;text-transform:uppercase;margin-bottom:24px">Ersetzt deine bisherigen Tools</p>
    <div data-reveal data-reveal-delay="1" style="display:flex;justify-content:center;align-items:center;gap:40px;flex-wrap:wrap;color:var(--dim);font-size:14px;font-weight:600">
      <span style="text-decoration:line-through">Kajabi</span><span style="text-decoration:line-through">Mentortools</span><span style="text-decoration:line-through">FunnelCockpit</span><span style="text-decoration:line-through">Webinaris</span><span style="text-decoration:line-through">ClickFunnels</span><span style="text-decoration:line-through">Skool</span>
    </div>
  </div>
</section>

<!-- 6 PILLARS -->
<section>
  <div class="container">
    <div class="text-center mb-60" style="max-width:700px;margin:0 auto 60px">
      <span class="chip chip-gold mb-12" data-reveal>Was du beim Launch bekommst</span>
      <h2 data-reveal data-reveal-delay="1">Eine Plattform. <span class="gold-grad">Alles drin.</span></h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:0 auto">Schluss mit 7 verschiedenen Tools, die nicht miteinander reden. Glulando vereint alles, was du brauchst — verbunden durch eine KI, die für dich arbeitet.</p>
    </div>
    <div class="grid grid-3">
      <a class="card" data-reveal href="/ki-coach" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M8 12l2 2 5-5"/></svg></div>
        <h3>KI-Coach 24/7 <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">Trainiert auf deine Inhalte, deine Stimme, deinen Stil. Beantwortet Member-Fragen rund um die Uhr.</p>
      </a>
      <a class="card" data-reveal data-reveal-delay="1" href="/features/community-feed" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/></svg></div>
        <h3>Live-Community <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">WhatsApp-ähnlicher Feed, Spaces, @mentions, Push. KI moderiert mit.</p>
      </a>
      <a class="card" data-reveal data-reveal-delay="2" href="/features/ki-kurs-autopilot" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg></div>
        <h3>Kurse & Webinare <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">KI generiert komplette Videokurse mit TTS. Evergreen-Webinare. Bunny.net-CDN.</p>
      </a>
      <a class="card" data-reveal href="/features/funnel-builder" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg></div>
        <h3>Funnel-Builder 3.0 <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">Canvas-Editor, KI-Wizard baut komplette Funnel inkl. Texte, A/B-Splits & Email-Sequenzen.</p>
      </a>
      <a class="card" data-reveal data-reveal-delay="1" href="/features/smartcrm" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg></div>
        <h3>SmartCRM <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">Lead-Pipeline mit KI-Scoring, automatischen Follow-ups, Email & WhatsApp.</p>
      </a>
      <a class="card" data-reveal data-reveal-delay="2" href="/features/branding-domain" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 010 20 15 15 0 010-20"/></svg></div>
        <h3>Eigene Domain & Marke <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">Eigene Subdomain (deins.glulando.de) oder Custom-Domain inkl. SSL. White-Label.</p>
      </a>
    </div>
    <div class="text-center" style="margin-top:40px"><a href="/features" class="btn btn-secondary">Alle Features ansehen →</a></div>
  </div>
</section>

<!-- FINAL CTA -->
<section style="background:linear-gradient(135deg,var(--gold-bg),#fff);position:relative;overflow:hidden">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <div style="max-width:680px;margin:0 auto;text-align:center">
      <h2 data-reveal>Bereit, dabei zu sein?</h2>
      <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 32px">Der Launch ist am 11. Juni 2026. Sei vorher schon in der Community oder auf der Founders-Liste.</p>
      <div data-reveal data-reveal-delay="2" style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
        <a href="https://community.glulando.de/register" class="btn btn-primary">Kostenlos beitreten</a>
        <a href="/founders" class="btn btn-secondary">Founders-Slot sichern</a>
      </div>
    </div>
  </div>
</section>

<script>
(function(){
  const target=new Date('<?= $launchDate ?>').getTime();
  const dEl=document.getElementById('cdD'),hEl=document.getElementById('cdH'),mEl=document.getElementById('cdM'),sEl=document.getElementById('cdS');
  function pad(n){return n<10?'0'+n:''+n}
  function tick(){
    const diff=target-Date.now();if(diff<=0){const b=document.getElementById('countdownBox');if(b)b.innerHTML='<div style="font-size:14px;font-weight:700;color:#1a8c63;text-align:center">🚀 Launch ist live!</div>';return}
    const d=Math.floor(diff/86400000),h=Math.floor((diff%86400000)/3600000),m=Math.floor((diff%3600000)/60000),s=Math.floor((diff%60000)/1000);
    dEl.textContent=pad(d);hEl.textContent=pad(h);mEl.textContent=pad(m);sEl.textContent=pad(s);
  }
  tick();setInterval(tick,1000);
})();
</script>
<?php require __DIR__.'/_layout-end.php'; ?>
