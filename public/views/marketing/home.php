<?php
$meta=['title'=>'Glulando — Andere Tools verwalten deine Community. Glulando lässt sie für dich arbeiten · Launch 11. Juni 2026','description'=>'Kurs-Tool, Community-Tool, Funnel-Tool, Webinar-Tool, CRM, Kalender, Telefonie — 400 € im Monat, 7 Logins, 0 echte Verbindung. Glulando vereint alles in einem KI-System.','canonical'=>'https://glulando.de/','active'=>'home'];
require __DIR__.'/_layout-start.php';
$launchDate = '2026-06-11T20:00:00+02:00';
?>
<!-- HERO -->
<section class="hero-sec">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <div style="max-width:880px;margin:0 auto;text-align:center">
      <span class="eyebrow" data-reveal><span class="dot"></span>Launch in der Insider-Community · 11. Juni 2026 · 20:00 Uhr</span>
      <h1 data-reveal data-reveal-delay="1">Andere Tools verwalten deine Community. <span class="gold-shine">Glulando lässt sie für dich arbeiten.</span></h1>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Kurs-Tool, Community-Tool, Funnel-Tool, Webinar-Tool, CRM, Kalender, Telefonie — <strong>400&nbsp;€ im Monat, 7 Logins, 0 echte Verbindung.</strong></p>

      <div data-reveal data-reveal-delay="3" id="countdownBox" class="countdown-box">
        <div style="font-size:11px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#8a6a1f;margin-bottom:10px">Launch in</div>
        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px">
          <div style="background:var(--gold-bg);border-radius:8px;padding:10px 4px"><strong id="cdD" style="display:block;font-size:24px;font-weight:900;color:var(--ink);font-variant-numeric:tabular-nums">00</strong><span style="font-size:10px;color:var(--mute);font-weight:600;letter-spacing:.4px;text-transform:uppercase">Tage</span></div>
          <div style="background:var(--gold-bg);border-radius:8px;padding:10px 4px"><strong id="cdH" style="display:block;font-size:24px;font-weight:900;color:var(--ink);font-variant-numeric:tabular-nums">00</strong><span style="font-size:10px;color:var(--mute);font-weight:600;letter-spacing:.4px;text-transform:uppercase">Std</span></div>
          <div style="background:var(--gold-bg);border-radius:8px;padding:10px 4px"><strong id="cdM" style="display:block;font-size:24px;font-weight:900;color:var(--ink);font-variant-numeric:tabular-nums">00</strong><span style="font-size:10px;color:var(--mute);font-weight:600;letter-spacing:.4px;text-transform:uppercase">Min</span></div>
          <div style="background:var(--gold-bg);border-radius:8px;padding:10px 4px"><strong id="cdS" style="display:block;font-size:24px;font-weight:900;color:var(--ink);font-variant-numeric:tabular-nums">00</strong><span style="font-size:10px;color:var(--mute);font-weight:600;letter-spacing:.4px;text-transform:uppercase">Sek</span></div>
        </div>
        <div style="font-size:12.5px;color:var(--mute);margin-top:10px;font-weight:600">11. Juni 2026 · 20:00 Uhr · Launch #1 Genesis</div>
      </div>

      <!-- VIDEO DUMMY -->
      <div data-reveal data-reveal-delay="3" style="max-width:720px;margin:36px auto 0">
        <div style="border-radius:16px;overflow:hidden;box-shadow:var(--shadow-strong);background:#fff;border:1px solid var(--border-2);position:relative;aspect-ratio:16/9;cursor:pointer" onmouseover="this.querySelector('.vd-play').style.transform='scale(1.08)'" onmouseout="this.querySelector('.vd-play').style.transform=''">
          <div style="position:absolute;inset:0;background:radial-gradient(circle at 50% 50%,var(--gold-bg-strong),transparent 65%),linear-gradient(135deg,#fafaf7,#f0ede5)"></div>
          <div style="position:absolute;inset:0;display:grid;place-items:center">
            <div style="text-align:center;padding:0 20px">
              <div class="vd-play" style="width:80px;height:80px;border-radius:50%;background:var(--gold);display:grid;place-items:center;margin:0 auto 16px;box-shadow:0 16px 40px -10px rgba(232,201,122,.7);transition:transform .3s">
                <svg width="30" height="30" viewBox="0 0 24 24" fill="#0f0f0f"><polygon points="6 3 20 12 6 21 6 3"/></svg>
              </div>
              <div style="font-size:17px;font-weight:700;color:var(--ink);margin-bottom:4px">Glulando in 90 Sekunden</div>
              <div style="font-size:13px;color:var(--mute)">Demo-Video folgt vor Launch · Subdomain · KI-Coach · Funnels</div>
            </div>
          </div>
          <div style="position:absolute;top:12px;right:12px;background:rgba(15,15,15,.85);color:#fff;padding:4px 10px;border-radius:6px;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase">Bald verfügbar</div>
        </div>
      </div>

      <div data-reveal data-reveal-delay="4" style="display:flex;gap:12px;justify-content:center;margin-top:32px;flex-wrap:wrap">
        <a href="https://community.glulando.de/register" class="btn btn-primary">🚀 Kostenlos in die Insider-Community →</a>
      </div>
      <div data-reveal data-reveal-delay="4" class="hero-trust">
        <span>✓ Keine Kreditkarte</span><span>✓ Sofort drin</span><span>✓ Live beim Launch dabei</span>
      </div>
    </div>

    <!-- HERO MOCKUP — Admin Dashboard Replica -->
    <style>
      /* GOLD SHINE ANIMATION — langsam, subtil */
      .gold-shine{background:linear-gradient(90deg,#b88a30 0%,#e8c97a 35%,#fffbe8 50%,#e8c97a 65%,#b88a30 100%);background-size:300% 100%;background-clip:text;-webkit-background-clip:text;-webkit-text-fill-color:transparent;color:transparent;animation:goldshine 8s ease-in-out infinite}
      @keyframes goldshine{0%,20%{background-position:150% 0}60%,100%{background-position:-50% 0}}
      @media(prefers-reduced-motion:reduce){.gold-shine{animation:none;background-position:0 0}}

      .hero-sec{padding:80px 0 40px;position:relative}
      .countdown-box{margin:36px auto 0;max-width:480px;background:#fff;border:1px solid var(--gold);border-radius:14px;padding:18px 20px;box-shadow:0 8px 24px -8px rgba(232,201,122,.5)}
      .hero-trust{display:flex;gap:18px;justify-content:center;margin-top:18px;flex-wrap:wrap;color:var(--mute);font-size:13px}
      .logo-bar{display:flex;justify-content:center;align-items:center;gap:40px;flex-wrap:wrap;color:var(--dim);font-size:14px;font-weight:600}
      .insider-card{max-width:720px;margin:0 auto;background:#fff;padding:36px 32px;border:2px solid var(--gold);box-shadow:var(--shadow-strong)}
      .insider-grid{display:grid;grid-template-columns:1fr 1fr;gap:28px;margin-bottom:28px}
      .insider-cta{width:100%;padding:16px;font-size:16px}
      .hm{max-width:1100px;margin:60px auto 0;background:#fff;border:1px solid var(--border-2);border-radius:18px;padding:12px;box-shadow:var(--shadow-strong);position:relative}
      .hm-bar{display:flex;gap:6px;padding:6px 4px 10px;align-items:center}
      .hm-bar .dot{width:11px;height:11px;border-radius:50%}
      .hm-url{margin-left:auto;font-size:11px;color:var(--dim);background:var(--surface);padding:4px 12px;border-radius:6px;border:1px solid var(--border)}
      .hm-app{display:grid;grid-template-columns:56px 1fr;background:#f3f5f1;border-radius:10px;overflow:hidden;min-height:540px}
      .hm-side{background:#fff;border-right:1px solid var(--border);padding:14px 0;display:flex;flex-direction:column;align-items:center;gap:14px}
      .hm-side-icon{width:32px;height:32px;border-radius:8px;display:grid;place-items:center;color:#9ca3af;font-size:15px}
      .hm-side-icon.active{background:#d8efe5;color:#10b981}
      .hm-main{padding:20px 22px;display:grid;grid-template-columns:1.3fr 0.9fr;gap:18px;min-width:0}
      .hm-head{grid-column:1/-1;display:flex;justify-content:space-between;align-items:center;margin-bottom:4px}
      .hm-head h3{font-size:18px;font-weight:700;letter-spacing:-.01em;color:#1f2937;margin:0}
      .hm-head-r{display:flex;gap:10px;align-items:center}
      .hm-pin{display:inline-flex;gap:6px;align-items:center;background:#f3f4f6;border-radius:999px;padding:6px 12px;font-size:12.5px;font-weight:600;color:#374151}
      .hm-cog{width:30px;height:30px;border-radius:50%;background:#f3f4f6;display:grid;place-items:center;color:#9ca3af;font-size:13px}
      .hm-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
      .hm-stat{background:#fff;border:1px solid var(--border);border-radius:12px;padding:14px 12px;text-align:center}
      .hm-stat-n{font-size:24px;font-weight:800;color:#10b981;letter-spacing:-.02em;line-height:1}
      .hm-stat-l{font-size:9px;color:#9ca3af;font-weight:700;letter-spacing:1px;margin-top:6px}
      .hm-stat-s{font-size:9px;color:#d1d5db;margin-top:2px}
      .hm-card{background:#fff;border:1px solid var(--border);border-radius:12px;padding:14px;font-size:13px}
      .hm-marketing{display:flex;gap:10px;align-items:center}
      .hm-mkt-av{width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#a78bfa,#8b5cf6);flex-shrink:0}
      .hm-mkt-info{flex:1;min-width:0}
      .hm-mkt-title{font-weight:600;font-size:12.5px;color:#1f2937}
      .hm-mkt-sub{font-size:10.5px;color:#9ca3af;display:flex;gap:4px;align-items:center;margin-top:2px}
      .hm-mkt-dot{width:5px;height:5px;border-radius:50%;background:#10b981}
      .hm-tiefen{background:linear-gradient(90deg,#dbeafe,#fce7f3);border:1px solid #e0e7ff;color:#6366f1;border-radius:999px;padding:5px 10px;font-size:10.5px;font-weight:600;display:inline-flex;align-items:center;gap:4px}
      .hm-autopost{background:linear-gradient(180deg,#fafaf7,#fff);border:1px solid #e5e7eb;border-radius:12px;padding:14px}
      .hm-ap-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:6px}
      .hm-ap-title{display:flex;gap:6px;align-items:center;font-size:12.5px;font-weight:700;color:#1f2937}
      .hm-ap-aktiv{background:#10b981;color:#fff;font-size:9.5px;padding:3px 10px;border-radius:999px;font-weight:700}
      .hm-ap-meta{font-size:10.5px;color:#9ca3af;line-height:1.5;margin-bottom:10px}
      .hm-ap-btns{display:flex;gap:8px;align-items:center}
      .hm-ap-btn-primary{background:#0f172a;color:#fff;font-size:11px;font-weight:700;padding:8px 14px;border-radius:8px}
      .hm-ap-btn-link{font-size:11px;color:#6b7280;font-weight:500}
      .hm-comm-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:10px}
      .hm-comm-title{font-size:13px;font-weight:700;color:#1f2937}
      .hm-comm-actions{display:flex;gap:6px}
      .hm-comm-bot{width:24px;height:24px;border-radius:50%;background:linear-gradient(135deg,#a78bfa,#8b5cf6);display:grid;place-items:center;font-size:11px}
      .hm-comm-add{width:24px;height:24px;border-radius:50%;background:#7c3aed;color:#fff;display:grid;place-items:center;font-size:14px;font-weight:700;line-height:1}
      .hm-comm-item{display:flex;gap:10px;align-items:center;padding:8px;background:#ecfdf5;border-radius:8px;border-left:3px solid #10b981}
      .hm-comm-av{width:32px;height:32px;border-radius:8px;background:#d1fae5;color:#065f46;display:grid;place-items:center;font-weight:800;font-size:13px}
      .hm-comm-name{font-size:12.5px;font-weight:600;color:#1f2937}
      .hm-comm-mb{font-size:10.5px;color:#6b7280;margin-top:1px}
      .hm-feed-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:4px}
      .hm-feed-title{display:flex;gap:6px;align-items:center;font-size:13px;font-weight:700;color:#1f2937}
      .hm-feed-all{font-size:11px;color:#6b7280}
      .hm-feed-item{display:flex;gap:10px;padding:10px 0;border-bottom:1px solid #f3f4f6}
      .hm-feed-item:last-child{border-bottom:0}
      .hm-feed-av{width:30px;height:30px;border-radius:50%;background:linear-gradient(135deg,#94a3b8,#64748b);flex-shrink:0}
      .hm-feed-meta{flex:1;min-width:0}
      .hm-feed-name{font-size:11.5px;font-weight:700;color:#1f2937}
      .hm-feed-time{font-size:9.5px;color:#9ca3af;margin-bottom:4px}
      .hm-feed-text{font-size:11px;color:#4b5563;line-height:1.4;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
      .hm-feed-react{font-size:10px;color:#9ca3af;margin-top:4px;display:flex;gap:10px}
      @media(max-width:880px){
        .hm-app{grid-template-columns:1fr;min-height:0}
        .hm-side{flex-direction:row;justify-content:flex-start;padding:8px 12px;border-right:0;border-bottom:1px solid var(--border);overflow-x:auto;gap:8px}
        .hm-side-icon{flex-shrink:0;width:28px;height:28px;font-size:13px}
        .hm-main{grid-template-columns:1fr;padding:14px;gap:14px}
        .hm-head h3{font-size:16px}
        .hm-stat-n{font-size:20px}
        .hm-url{font-size:9px;padding:3px 8px}
      }
      @media(max-width:768px){
        .hero-sec{padding:48px 0 24px}
        .hm{margin-top:36px;padding:8px}
        .insider-card{padding:24px 20px}
        .insider-grid{grid-template-columns:1fr;gap:18px;margin-bottom:22px}
      }
      @media(max-width:560px){
        .hero-sec{padding:36px 0 16px}
        .countdown-box{padding:14px 12px;margin-top:28px}
        .countdown-box [id^="cd"]{font-size:20px !important}
        .hero-trust{gap:10px;font-size:12px}
        .logo-bar{gap:14px;font-size:12.5px}
        .hm{margin-top:28px}
        .hm-stats{gap:6px}
        .hm-stat{padding:10px 4px}
        .hm-stat-n{font-size:16px}
        .hm-stat-s{display:none}
        .hm-side{padding:6px 10px;gap:6px}
        .hm-side-icon{width:24px;height:24px;font-size:11px}
        .insider-cta{padding:14px;font-size:14.5px}
      }
      /* PAIN BLOCK */
      .pain-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;max-width:1000px;margin:0 auto}
      .pain-card{background:#fff;border:1px solid var(--border);border-radius:14px;padding:22px 20px;position:relative;transition:transform .25s,box-shadow .25s}
      .pain-card:hover{transform:translateY(-3px);box-shadow:0 12px 28px -12px rgba(0,0,0,.12)}
      .pain-x{position:absolute;top:-10px;left:20px;background:#fee2e2;color:#dc2626;width:28px;height:28px;border-radius:50%;display:grid;place-items:center;font-size:14px;font-weight:800;border:2px solid #fff;box-shadow:0 2px 8px rgba(220,38,38,.25)}
      .pain-title{font-size:15px;font-weight:700;color:var(--ink);margin:6px 0 6px}
      .pain-desc{font-size:13.5px;color:var(--mute);line-height:1.55}
      @media(max-width:980px){.pain-grid{grid-template-columns:repeat(2,1fr)}}
      @media(max-width:680px){.pain-grid{grid-template-columns:1fr;gap:14px}.pain-card{padding:18px 16px}}
    </style>

    <div data-reveal data-reveal-delay="4">
      <div class="hm" data-parallax="0.04">
        <div class="hm-bar">
          <span class="dot" style="background:#ff5f57"></span>
          <span class="dot" style="background:#febc2e"></span>
          <span class="dot" style="background:#28c840"></span>
          <span class="hm-url">deine-community.glulando.de</span>
        </div>
        <div class="hm-app">
          <div class="hm-side">
            <div class="hm-side-icon active">↑</div>
            <div class="hm-side-icon">💬</div>
            <div class="hm-side-icon">📚</div>
            <div class="hm-side-icon">💻</div>
            <div class="hm-side-icon">🌐</div>
            <div class="hm-side-icon">🎨</div>
            <div class="hm-side-icon">🏆</div>
            <div class="hm-side-icon">👥</div>
            <div class="hm-side-icon">📊</div>
            <div class="hm-side-icon">⚡</div>
            <div class="hm-side-icon">💡</div>
          </div>
          <div class="hm-main">
            <div class="hm-head">
              <h3>Admin Dashboard</h3>
              <div class="hm-head-r">
                <span class="hm-pin">📍 Glulando</span>
                <span class="hm-cog">⚙</span>
              </div>
            </div>
            <div style="display:flex;flex-direction:column;gap:14px;min-width:0">
              <div class="hm-stats">
                <div class="hm-stat"><div class="hm-stat-n">6</div><div class="hm-stat-l">MEMBERS</div><div class="hm-stat-s">+0 heute</div></div>
                <div class="hm-stat"><div class="hm-stat-n">0,00€</div><div class="hm-stat-l">UMSATZ</div><div class="hm-stat-s">30 Tage</div></div>
                <div class="hm-stat"><div class="hm-stat-n">1</div><div class="hm-stat-l">ONLINE</div><div class="hm-stat-s">aktiv</div></div>
              </div>
              <div class="hm-card">
                <div class="hm-marketing">
                  <div class="hm-mkt-av"></div>
                  <div class="hm-mkt-info">
                    <div class="hm-mkt-title">deine Marketing KI · <span style="color:#9ca3af;font-weight:400">Glulando Insider</span></div>
                    <div class="hm-mkt-sub"><span class="hm-mkt-dot"></span>Online</div>
                  </div>
                  <div class="hm-tiefen">⚡ Tiefenanalyse</div>
                </div>
              </div>
              <div class="hm-autopost">
                <div class="hm-ap-head">
                  <div class="hm-ap-title">🤖 Community AutoPost</div>
                  <div class="hm-ap-aktiv">Aktiv</div>
                </div>
                <div class="hm-ap-meta">1×/Woche · Mo, Di, Mi, Do, Fr, Sa, So um 10:00 Uhr<br>Letzter Post: 10:00</div>
                <div class="hm-ap-btns">
                  <span class="hm-ap-btn-primary">Jetzt posten</span>
                  <span class="hm-ap-btn-link">Einstellungen</span>
                </div>
              </div>
            </div>
            <div style="display:flex;flex-direction:column;gap:14px;min-width:0">
              <div class="hm-card">
                <div class="hm-comm-head">
                  <div class="hm-comm-title">Communities</div>
                  <div class="hm-comm-actions">
                    <span class="hm-comm-bot">🤖</span>
                    <span class="hm-comm-add">+</span>
                  </div>
                </div>
                <div class="hm-comm-item">
                  <div class="hm-comm-av">G</div>
                  <div>
                    <div class="hm-comm-name">Glulando Insider Community</div>
                    <div class="hm-comm-mb">31 Members</div>
                  </div>
                </div>
              </div>
              <div class="hm-card">
                <div class="hm-feed-head">
                  <div class="hm-feed-title">💬 Community Feed</div>
                  <div class="hm-feed-all">Alle →</div>
                </div>
                <div class="hm-feed-item">
                  <div class="hm-feed-av"></div>
                  <div class="hm-feed-meta">
                    <div class="hm-feed-name">Michael Gluska</div>
                    <div class="hm-feed-time">10:00</div>
                    <div class="hm-feed-text">Ey Leute, mal ehrlich: Wer hat Bock, seine Community nicht nur zu managen, sonde…</div>
                    <div class="hm-feed-react"><span>❤ 0</span><span>💬 0</span></div>
                  </div>
                </div>
                <div class="hm-feed-item">
                  <div class="hm-feed-av"></div>
                  <div class="hm-feed-meta">
                    <div class="hm-feed-name">Michael Gluska</div>
                    <div class="hm-feed-time">gestern, 20:00</div>
                    <div class="hm-feed-text">Community, ich habe heute in die Kursstatistiken geschaut und eine Frage an euch…</div>
                    <div class="hm-feed-react"><span>❤ 1</span><span>💬 1</span></div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- LOGO BAR -->
<section style="padding:30px 0;border-top:1px solid var(--border);border-bottom:1px solid var(--border);background:#fff">
  <div class="container">
    <p data-reveal style="text-align:center;color:var(--mute);font-size:13px;font-weight:600;letter-spacing:1.5px;text-transform:uppercase;margin-bottom:24px">Ersetzt deine bisherigen Tools</p>
    <div data-reveal data-reveal-delay="1" class="logo-bar">
      <span style="text-decoration:line-through">Kajabi</span><span style="text-decoration:line-through">Mentortools</span><span style="text-decoration:line-through">FunnelCockpit</span><span style="text-decoration:line-through">Webinaris</span><span style="text-decoration:line-through">ClickFunnels</span><span style="text-decoration:line-through">Skool</span>
    </div>
  </div>
</section>

<!-- PAIN BLOCK -->
<section style="padding:70px 0;background:linear-gradient(180deg,#fff,var(--surface))">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 44px">
      <span class="chip" data-reveal style="background:#fee2e2;color:#dc2626;border:1px solid #fecaca">Kennst du das?</span>
      <h2 data-reveal data-reveal-delay="1" style="margin-top:14px">Du arbeitest 60h die Woche — <span style="color:#dc2626">und deine Community schläft trotzdem.</span></h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:14px auto 0">Das Problem ist nicht dein Content. Das Problem ist dein Setup.</p>
    </div>
    <div class="pain-grid">
      <div class="pain-card" data-reveal>
        <div class="pain-x">✕</div>
        <div class="pain-title">Members verschwinden nach 4 Wochen</div>
        <div class="pain-desc">Keine Aktivität, keine Käufe, keine Empfehlungen. Du jagst sie zurück — sie kommen nie wieder.</div>
      </div>
      <div class="pain-card" data-reveal data-reveal-delay="1">
        <div class="pain-x">✕</div>
        <div class="pain-title">Du bist 24/7 im Support</div>
        <div class="pain-desc">Jede DM, jede Frage, jeder Reminder läuft über dich. Urlaub? Vergiss es. Krank? Das Business steht still.</div>
      </div>
      <div class="pain-card" data-reveal data-reveal-delay="2">
        <div class="pain-x">✕</div>
        <div class="pain-title">400&nbsp;€ Tools, die nicht reden</div>
        <div class="pain-desc">Kajabi, ActiveCampaign, Zoom, Calendly, ClickFunnels — und am Ende kopierst du Daten von Hand.</div>
      </div>
      <div class="pain-card" data-reveal>
        <div class="pain-x">✕</div>
        <div class="pain-title">Kursaufnahme = 3 Wochen Arbeit</div>
        <div class="pain-desc">Skript, Video, Schnitt, Upload, Hosting. Bis der Kurs live ist, ist das Thema schon wieder kalt.</div>
      </div>
      <div class="pain-card" data-reveal data-reveal-delay="1">
        <div class="pain-x">✕</div>
        <div class="pain-title">Funnel-Bauen frisst dein Wochenende</div>
        <div class="pain-desc">Texte, Bilder, Logik, A/B-Tests, Tracking. Du bist Marketer geworden — eigentlich wolltest du coachen.</div>
      </div>
      <div class="pain-card" data-reveal data-reveal-delay="2">
        <div class="pain-x">✕</div>
        <div class="pain-title">Deine Marke läuft auf Skool & Co.</div>
        <div class="pain-desc">Du baust Reichweite — auf einer fremden Plattform. Algorithmus ändert sich, deine Community ist weg.</div>
      </div>
    </div>
    <div class="text-center" style="margin-top:44px">
      <p data-reveal style="font-size:18px;font-weight:700;color:var(--ink);margin-bottom:18px">Das war 2024. Mit Glulando ist Schluss damit. ✋</p>
      <a data-reveal data-reveal-delay="1" href="https://community.glulando.de/register" class="btn btn-primary">Zeig mir, wie es anders geht →</a>
    </div>
  </div>
</section>

<!-- INSIDER COMMUNITY — fokussierte Single-CTA -->
<section style="padding:60px 0;background:#fff">
  <div class="container">
    <div class="text-center mb-40" style="max-width:740px;margin:0 auto 40px">
      <span class="chip chip-gold mb-12" data-reveal>🔴 Bevor wir live gehen</span>
      <h2 data-reveal data-reveal-delay="1">Komm jetzt in den <span class="gold-grad">Maschinenraum.</span></h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:18px auto 0">Die Insider-Community ist der Ort, an dem Glulando geboren wird. Du bekommst die Strategien, die in 100+ aktiven Communities <strong>wirklich funktionieren</strong> — direkt aus dem Backend, nicht aus YouTube-Tutorials. <strong>Kostenlos. Bevor alle anderen es haben.</strong></p>
    </div>
    <div data-reveal data-reveal-delay="3" class="card insider-card">
      <div class="insider-grid">
        <div>
          <div style="display:flex;gap:10px;align-items:flex-start;margin-bottom:14px">
            <div style="width:32px;height:32px;border-radius:8px;background:var(--gold-bg);border:1px solid var(--gold);display:grid;place-items:center;flex-shrink:0;font-size:16px">📚</div>
            <div>
              <div style="font-weight:700;font-size:15px;margin-bottom:2px">Strategien aus 100+ Communities</div>
              <div style="color:var(--mute);font-size:13.5px;line-height:1.5">Was Members aktiv hält, was sie zahlen lässt, was sie zurückbringt — getestet, nicht theoretisiert.</div>
            </div>
          </div>
          <div style="display:flex;gap:10px;align-items:flex-start">
            <div style="width:32px;height:32px;border-radius:8px;background:var(--gold-bg);border:1px solid var(--gold);display:grid;place-items:center;flex-shrink:0;font-size:16px">🎓</div>
            <div>
              <div style="font-weight:700;font-size:15px;margin-bottom:2px">Komplette Kurse — 0&nbsp;€</div>
              <div style="color:var(--mute);font-size:13.5px;line-height:1.5">KI-Coaching, Funnel-Building, Community-Aufbau. Direkt umsetzbar, ohne Upsell.</div>
            </div>
          </div>
        </div>
        <div>
          <div style="display:flex;gap:10px;align-items:flex-start;margin-bottom:14px">
            <div style="width:32px;height:32px;border-radius:8px;background:var(--gold-bg);border:1px solid var(--gold);display:grid;place-items:center;flex-shrink:0;font-size:16px">🚀</div>
            <div>
              <div style="font-weight:700;font-size:15px;margin-bottom:2px">Behind-the-Scenes vor Launch</div>
              <div style="color:var(--mute);font-size:13.5px;line-height:1.5">Du siehst, was kommt, bevor es live geht. Und stimmst mit ab, was als Nächstes gebaut wird.</div>
            </div>
          </div>
          <div style="display:flex;gap:10px;align-items:flex-start">
            <div style="width:32px;height:32px;border-radius:8px;background:var(--gold-bg);border:1px solid var(--gold);display:grid;place-items:center;flex-shrink:0;font-size:16px">💎</div>
            <div>
              <div style="font-weight:700;font-size:15px;margin-bottom:2px">Founder-Vorteil beim Launch</div>
              <div style="color:var(--mute);font-size:13.5px;line-height:1.5">Insider bekommen die Lifetime-Deals zuerst — bevor sie öffentlich sind.</div>
            </div>
          </div>
        </div>
      </div>
      <a href="https://community.glulando.de/register" class="btn btn-primary insider-cta">🎯 Jetzt kostenlos beitreten — Platz sichern →</a>
      <p style="text-align:center;color:var(--mute);font-size:12px;margin-top:14px">Über 31 Insider sind schon drin · Keine Kreditkarte · Jederzeit verlassbar</p>
    </div>
  </div>
</section>

<!-- 6 PILLARS -->
<section>
  <div class="container">
    <div class="text-center mb-60" style="max-width:720px;margin:0 auto 60px">
      <span class="chip chip-gold mb-12" data-reveal>Was du beim Launch bekommst</span>
      <h2 data-reveal data-reveal-delay="1">Eine Plattform. Eine KI. <span class="gold-grad">Eine Marke.</span></h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:0 auto">Was bisher 6 Tools, 3 Freelancer und 60 Stunden im Monat gebraucht hat — macht Glulando in einem Dashboard. Mit deiner KI, die nie schläft, nie krank ist und nie kündigt.</p>
    </div>
    <div class="grid grid-3">
      <a class="card" data-reveal href="/ki-coach" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M8 12l2 2 5-5"/></svg></div>
        <h3>KI-Coach 24/7 <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">Beantwortet Member-Fragen, während du schläfst. Trainiert auf deine Inhalte, deine Stimme, deinen Stil — keine generischen ChatGPT-Antworten.</p>
      </a>
      <a class="card" data-reveal data-reveal-delay="1" href="/features/community-feed" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/></svg></div>
        <h3>Live-Community <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">WhatsApp-Feed, Spaces, @mentions, Push. Tote Communities sehen anders aus — die KI moderiert mit, wenn du offline bist.</p>
      </a>
      <a class="card" data-reveal data-reveal-delay="2" href="/features/ki-kurs-autopilot" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg></div>
        <h3>Kurse & Webinare <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">3 Wochen Kursproduktion → 30 Minuten. KI generiert Videokurse mit TTS-Voice. Evergreen-Webinare. Bunny.net-CDN inklusive.</p>
      </a>
      <a class="card" data-reveal href="/features/funnel-builder" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg></div>
        <h3>Funnel-Builder 3.0 <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">Beschreib in einem Satz, was du verkaufst. KI baut den kompletten Funnel inkl. Texte, A/B-Splits & Email-Sequenz.</p>
      </a>
      <a class="card" data-reveal data-reveal-delay="1" href="/features/smartcrm" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg></div>
        <h3>SmartCRM <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">Schluss mit Excel-Listen. KI scort jeden Lead, schickt automatische Follow-ups per Email & WhatsApp — du sagst nur „heißer Lead".</p>
      </a>
      <a class="card" data-reveal data-reveal-delay="2" href="/features/branding-domain" style="text-decoration:none;display:block">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 010 20 15 15 0 010-20"/></svg></div>
        <h3>Eigene Domain & Marke <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">Kein „powered by Skool" mehr. Eigene Subdomain (deins.glulando.de) oder Custom-Domain inkl. SSL. 100&nbsp;% White-Label.</p>
      </a>
    </div>
    <div class="text-center" style="margin-top:40px"><a href="/features" class="btn btn-secondary">Alle Features ansehen →</a></div>
  </div>
</section>

<!-- FINAL CTA -->
<section style="background:linear-gradient(135deg,var(--gold-bg),#fff);position:relative;overflow:hidden">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <div style="max-width:720px;margin:0 auto;text-align:center">
      <h2 data-reveal>Am 11. Juni 2026 — 20:00 Uhr — gehen wir live.<br><span class="gold-grad">Wer drin ist, ist dabei.</span></h2>
      <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 32px">Du kannst weiter 400&nbsp;€/Monat für 7 Tools zahlen, die nicht miteinander reden. Oder du kommst jetzt in die Insider-Community — kostenlos — und siehst um 20:00 live, wie es anders geht.</p>
      <div data-reveal data-reveal-delay="2"><a href="https://community.glulando.de/register" class="btn btn-primary" style="padding:16px 32px;font-size:16px">🚀 Jetzt kostenlos beitreten →</a></div>
      <p data-reveal data-reveal-delay="3" style="color:var(--mute);font-size:12.5px;margin-top:24px">Du willst lieber direkt auf den Lifetime-Deal beim Launch warten? <a href="/founders" style="color:#8a6a1f;font-weight:600;text-decoration:underline">Auf die Founders-Liste →</a></p>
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
