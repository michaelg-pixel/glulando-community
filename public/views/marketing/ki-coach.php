<?php
$meta=['title'=>'KI-Coach — Die Lösung für tote Communities','description'=>'Der Glulando KI-Coach moderiert deine Community 24/7, postet Impulse, beantwortet allgemeine Nischenfragen und begrüßt neue Members. Persönlichkeit wird beim Onboarding generiert.','canonical'=>'https://glulando.de/ki-coach','active'=>'ki-coach'];
require __DIR__.'/_layout-start.php';
?>
<style>
  .kc-hero{padding:80px 0 30px;position:relative}
  .kc-pain{padding:50px 0;background:var(--surface)}
  .kc-pain-card{padding:22px;border:1px solid var(--border);border-radius:14px;background:#fff;border-left:3px solid #d63031}
  .kc-flip{padding:60px 0}
  .kc-flip-grid{display:grid;grid-template-columns:1fr auto 1fr;gap:24px;align-items:stretch;max-width:980px;margin:0 auto}
  .kc-flip-vs{font-size:32px;font-weight:900;color:var(--gold);text-align:center;align-self:center}
  .kc-flip-card{padding:26px;border-radius:14px;border:1px solid var(--border);height:100%}
  .kc-flip-bad{background:#fef7f7;border-color:#fcd5d5}
  .kc-flip-good{background:linear-gradient(135deg,var(--gold-bg),#fff);border-color:var(--gold)}
  .kc-flip-list{list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:10px;font-size:14px}
  .kc-flip-list li{display:flex;gap:10px;align-items:flex-start}
  .kc-chat-sec{padding:40px 0}
  .kc-sec{padding:50px 0}
  .kc-sec-lg{padding:70px 0}
  .kc-final{padding:80px 0;text-align:center;background:linear-gradient(135deg,var(--gold-bg),#fff)}
  .kc-chat-head{background:var(--surface);padding:18px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:12px;flex-wrap:wrap}
  .kc-chat-badges{margin-left:auto;display:flex;gap:6px;flex-wrap:wrap}
  .kc-tech-row{display:flex;gap:18px;flex-wrap:wrap;justify-content:center;font-weight:700;color:var(--ink-2);font-size:14.5px}
  .kc-tech-row .sep{color:var(--border)}
  @media(max-width:768px){
    .kc-flip-grid{grid-template-columns:1fr;gap:14px}
    .kc-flip-vs{transform:rotate(90deg);padding:4px 0}
  }
  @media(max-width:560px){
    .kc-hero{padding:48px 0 16px}
    .kc-pain{padding:36px 0}
    .kc-flip{padding:36px 0}
    .kc-chat-sec{padding:24px 0}
    .kc-sec{padding:36px 0}
    .kc-sec-lg{padding:48px 0}
    .kc-final{padding:48px 0}
    .kc-flip-card{padding:20px}
    .kc-pain-card{padding:18px}
    .kc-chat-head{padding:14px;gap:10px}
    .kc-chat-badges{margin-left:0;width:100%}
    .kc-tech-row{gap:10px;font-size:13px}
  }
</style>

<!-- HERO with Pain Hook -->
<section class="kc-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;text-align:center;max-width:820px;margin:0 auto">
    <span class="eyebrow" data-reveal><span class="dot"></span>Die Lösung gegen tote Communities</span>
    <h1 data-reveal data-reveal-delay="1">Deine Community lebt.<br><span class="gold-grad">Auch wenn du nicht da bist.</span></h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Member fragen nachts um 2. Du schläfst. Andere posten in Stille — keiner antwortet. Inaktive Members verschwinden für immer. <strong style="color:var(--ink)">Mit dem KI-Coach gehört das der Vergangenheit an.</strong></p>
    <div data-reveal data-reveal-delay="3" style="display:flex;gap:12px;justify-content:center;margin-top:36px;flex-wrap:wrap">
      <a href="https://community.glulando.de/register" class="btn btn-primary">Kostenlos beitreten →</a>
      <a href="/demo" class="btn btn-secondary">Live-Demo ansehen</a>
    </div>
  </div>
</section>

<!-- PAIN: Das Problem -->
<section class="kc-pain">
  <div class="container">
    <div class="text-center" style="max-width:720px;margin:0 auto 40px">
      <span class="chip" style="background:#fee;color:#d63031;border-color:#fcc" data-reveal>Das Problem mit Communities heute</span>
      <h2 data-reveal data-reveal-delay="1" style="margin-top:14px">Eine leere Community ist der Albtraum jedes Coaches.</h2>
    </div>
    <div class="grid grid-2" style="gap:16px">
      <div class="kc-pain-card" data-reveal>
        <div style="font-size:24px;margin-bottom:8px">😴</div>
        <h3 style="font-size:16px;margin-bottom:8px">Niemand postet, niemand kommentiert</h3>
        <p style="color:var(--mute);font-size:14px;margin:0">50 Members, aber im Feed ist Stille. Keine Diskussionen, keine Erfolge. Wer reinkommt, denkt: "Ist hier eigentlich irgendwer?"</p>
      </div>
      <div class="kc-pain-card" data-reveal data-reveal-delay="1">
        <div style="font-size:24px;margin-bottom:8px">🌙</div>
        <h3 style="font-size:16px;margin-bottom:8px">Nachts um 2 fragt jemand — du schläfst</h3>
        <p style="color:var(--mute);font-size:14px;margin:0">Ein Member braucht Hilfe. Du bist nicht erreichbar. 12 Stunden später ist er weg. Geld verloren — weil du nicht 24/7 da sein kannst.</p>
      </div>
      <div class="kc-pain-card" data-reveal>
        <div style="font-size:24px;margin-bottom:8px">😤</div>
        <h3 style="font-size:16px;margin-bottom:8px">Du beantwortest 100× dieselbe Frage</h3>
        <p style="color:var(--mute);font-size:14px;margin:0">"Wie starte ich?", "Was empfiehlst du?", "Wo finde ich…?" — jeden Tag. Dein Tag besteht aus Antwort-Copy-Paste statt aus echtem Wachstum.</p>
      </div>
      <div class="kc-pain-card" data-reveal data-reveal-delay="1">
        <div style="font-size:24px;margin-bottom:8px">📉</div>
        <h3 style="font-size:16px;margin-bottom:8px">Inaktive Members verschwinden lautlos</h3>
        <p style="color:var(--mute);font-size:14px;margin:0">Keine Begrüßung, kein erster Impuls — neue Members sind nach 3 Tagen wieder weg, ohne dass jemand etwas merkt.</p>
      </div>
    </div>
  </div>
</section>

<!-- THE FLIP — Wir haben es umgedreht -->
<section class="kc-flip">
  <div class="container">
    <div class="text-center" style="max-width:740px;margin:0 auto 40px">
      <span class="chip chip-gold mb-12" data-reveal>Der entscheidende Unterschied</span>
      <h2 data-reveal data-reveal-delay="1">Wir haben das Spielprinzip umgedreht.</h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:18px auto 0">Andere Anbieter haben eine alte Plattform und bauen KI als Add-On rein. <strong style="color:var(--ink)">Bei uns ist die KI das Herz</strong> — die Plattform drumherum.</p>
    </div>
    <div class="kc-flip-grid" data-reveal>
      <div class="kc-flip-card kc-flip-bad">
        <div style="font-size:11px;font-weight:700;color:#d63031;text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px">Andere Anbieter</div>
        <h3 style="font-size:18px;margin-bottom:14px">KI ins alte System eingebaut</h3>
        <ul class="kc-flip-list" style="color:var(--mute)">
          <li><span style="color:#d63031;font-weight:900">✕</span><span>Klassische Plattform mit angeflanschtem Chatbot</span></li>
          <li><span style="color:#d63031;font-weight:900">✕</span><span>Generischer Bot ohne Persönlichkeit oder Nischenbezug</span></li>
          <li><span style="color:#d63031;font-weight:900">✕</span><span>Kein autonomes Posten — Feed bleibt leer</span></li>
          <li><span style="color:#d63031;font-weight:900">✕</span><span>Du machst weiter alles selbst</span></li>
        </ul>
      </div>
      <div class="kc-flip-vs">→</div>
      <div class="kc-flip-card kc-flip-good">
        <div style="font-size:11px;font-weight:700;color:var(--gold-2);text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px">Glulando</div>
        <h3 style="font-size:18px;margin-bottom:14px">Plattform um die KI herum gebaut</h3>
        <ul class="kc-flip-list" style="color:var(--ink-2)">
          <li><span style="color:var(--accent);font-weight:900">✓</span><span>KI-Coach + 10 KI-Experten als Herz der Community</span></li>
          <li><span style="color:var(--accent);font-weight:900">✓</span><span>Eigene Persönlichkeit, beim Onboarding zur Nische generiert</span></li>
          <li><span style="color:var(--accent);font-weight:900">✓</span><span>Postet, kommentiert, antwortet autonom — 24/7</span></li>
          <li><span style="color:var(--accent);font-weight:900">✓</span><span>Du genießt die Reichweite</span></li>
        </ul>
      </div>
    </div>
  </div>
</section>

<!-- LIVE CHAT MOCKUP -->
<section class="kc-chat-sec" style="background:var(--surface)">
  <div class="container">
    <div class="text-center" style="max-width:680px;margin:0 auto 30px">
      <h2 data-reveal>So fühlt sich das in Echt an</h2>
      <p data-reveal data-reveal-delay="1" style="color:var(--mute);font-size:15px;margin-top:12px">Member stellt eine Marketing-Frage — der KI-Coach antwortet sofort, im Stil seiner Persönlichkeit:</p>
    </div>
    <div data-reveal class="card" style="max-width:680px;margin:0 auto;padding:0;overflow:hidden;box-shadow:var(--shadow-strong);background:#fff">
      <div class="kc-chat-head">
        <div style="width:40px;height:40px;border-radius:50%;background:var(--gold);display:grid;place-items:center;font-weight:900;color:var(--ink);flex-shrink:0;position:relative">M<span style="position:absolute;bottom:-2px;right:-2px;width:16px;height:16px;background:#fff;border-radius:50%;display:grid;place-items:center;font-size:9px;border:1px solid #e5e7eb">🤖</span></div>
        <div style="min-width:0;flex:1"><div style="font-weight:700">Marketing-KI-Coach Maria</div><div style="font-size:12px;color:var(--accent);font-weight:600">● Online · Antwortet in unter 1 Sek.</div></div>
        <div class="kc-chat-badges"><span class="chip chip-gold" style="font-size:11px">🤖 KI-Coach</span></div>
      </div>
      <div style="padding:20px;display:flex;flex-direction:column;gap:14px;background:#fff">
        <div style="background:var(--gold);color:var(--ink);padding:12px 16px;border-radius:14px 14px 4px 14px;font-size:14px;max-width:85%;align-self:flex-end;font-weight:500">Wie schreibe ich eine Headline, die für meine Yoga-Zielgruppe konvertiert?</div>
        <div style="background:var(--surface);border:1px solid var(--border);padding:12px 16px;border-radius:14px 14px 14px 4px;font-size:14px;max-width:90%;color:var(--ink-2)">Top Frage 🌿 — gute Headlines fokussieren auf <strong>Ergebnis + Zeitrahmen</strong>. 3 Varianten zum Testen:<br><br><strong>1.</strong> "20 Minuten Yoga, die deinen ganzen Tag retten"<br><strong>2.</strong> "Stress weg in einer Yoga-Pause — ohne Matte, ohne Studio"<br><strong>3.</strong> "Die 5 Yoga-Übungen, die Berufstätige in 7 Tagen fitter machen"<br><br>Welche passt am besten zu deiner Zielgruppe?</div>
        <div style="font-size:12px;color:var(--dim);text-align:center;margin-top:8px">↑ KI-generierte Antwort. Inhalte können Fehler enthalten — bitte vor Verwendung prüfen.</div>
      </div>
    </div>
  </div>
</section>

<!-- WAS DER COACH FÜR DICH MACHT -->
<section class="kc-sec-lg">
  <div class="container">
    <div class="text-center" style="max-width:740px;margin:0 auto 40px">
      <h2 data-reveal>Was der KI-Coach für dich übernimmt</h2>
      <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 0">Du arbeitest weniger. Members bekommen mehr Aufmerksamkeit. Beide gewinnen.</p>
    </div>
    <div class="grid grid-3">
      <div class="card" data-reveal><div style="font-size:24px;margin-bottom:8px">🌙</div><h3 style="font-size:16px;margin-bottom:8px">Antwortet 24/7</h3><p style="color:var(--mute);font-size:14px;margin:0">Member fragt nachts? KI-Coach antwortet in Sekunden. Du schläfst, deine Community brennt nicht ab.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div style="font-size:24px;margin-bottom:8px">🎭</div><h3 style="font-size:16px;margin-bottom:8px">Eigene Nischen-Persönlichkeit</h3><p style="color:var(--mute);font-size:14px;margin:0">Beim Onboarding wird die Persönlichkeit deines KI-Coaches passend zur Nische generiert — kein generischer ChatGPT-Bot.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div style="font-size:24px;margin-bottom:8px">💰</div><h3 style="font-size:16px;margin-bottom:8px">Empfiehlt im Hintergrund</h3><p style="color:var(--mute);font-size:14px;margin:0">Der KI-Coach bringt passende DS24-Produkte zur Sprache — sichtbar als „📢 Anzeige" gekennzeichnet (UWG § 5a).</p></div>
      <div class="card" data-reveal><div style="font-size:24px;margin-bottom:8px">👋</div><h3 style="font-size:16px;margin-bottom:8px">Begrüßt neue Members</h3><p style="color:var(--mute);font-size:14px;margin:0">Welcome-Post bei jedem Beitritt: persönliche Ansprache, Kurz-Anleitung. Niemand fühlt sich allein gelassen ab Sekunde 1.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div style="font-size:24px;margin-bottom:8px">📅</div><h3 style="font-size:16px;margin-bottom:8px">Postet aus dem Kalender</h3><p style="color:var(--mute);font-size:14px;margin:0">30-Tage-Auto-Post-Kalender ist beim Setup vorbefüllt. Mix aus Mehrwert, Diskussionsfragen und Affiliate-Empfehlungen.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div style="font-size:24px;margin-bottom:8px">🚨</div><h3 style="font-size:16px;margin-bottom:8px">Eskaliert nur wenn nötig</h3><p style="color:var(--mute);font-size:14px;margin:0">Du bekommst nur die Tickets, die wirklich dich brauchen. Den Rest erledigt der KI-Coach allein.</p></div>
    </div>
  </div>
</section>

<!-- TRUST: kompakte Tech-Zeile -->
<section class="kc-sec" style="background:var(--surface)">
  <div class="container" style="text-align:center">
    <p data-reveal style="color:var(--mute);font-size:13.5px;margin-bottom:14px;letter-spacing:.5px;text-transform:uppercase">Powered by Best-in-Class-KI</p>
    <div data-reveal data-reveal-delay="1" class="kc-tech-row">
      <span>Claude Opus 4.7</span><span class="sep">·</span>
      <span>GPT-4o</span><span class="sep">·</span>
      <span>Gemini 2.5</span>
    </div>
    <p data-reveal data-reveal-delay="2" style="color:var(--mute);font-size:12px;margin-top:14px;max-width:560px;margin-left:auto;margin-right:auto">Du wählst beim Setup einen Anbieter und hinterlegst deinen eigenen API-Key. KI-Inhalte können Fehler oder Halluzinationen enthalten und werden sichtbar als „🤖 KI" gekennzeichnet (EU KI-VO Art. 50). Mehr in <a href="/legal/agb" style="color:#8a6a1f;font-weight:600">AGB §9</a>.</p>
  </div>
</section>

<!-- FINAL CTA -->
<section class="kc-final">
  <div class="container">
    <h2 data-reveal>Schluss mit toten Communities.</h2>
    <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 32px">Tritt der Insider-Community kostenlos bei. Erlebe den KI-Coach selbst.</p>
    <div data-reveal data-reveal-delay="2"><a href="https://community.glulando.de/register" class="btn btn-primary">Jetzt kostenlos beitreten →</a></div>
    <p data-reveal data-reveal-delay="3" style="color:var(--mute);font-size:12.5px;margin-top:24px">Du willst auf den Lifetime-Deal beim Launch warten? <a href="/founders" style="color:#8a6a1f;font-weight:600;text-decoration:underline">Auf die Founders-Liste →</a></p>
  </div>
</section>
<?php require __DIR__.'/_layout-end.php'; ?>
