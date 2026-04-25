<?php
$meta=['title'=>'KI-Coach — Dein digitaler Mitarbeiter, der nie schläft','description'=>'Der Glulando KI-Coach lernt deine Inhalte, übernimmt deine Stimme und beantwortet Member-Fragen 24/7. Trainiert auf RAG, Behavioral Memory und Voice-Clone-Technologie.','canonical'=>'https://glulando.de/ki-coach','active'=>'ki-coach'];
require __DIR__.'/_layout-start.php';
?>
<style>
  .kc-hero{padding:80px 0 40px;position:relative}
  .kc-chat-sec{padding:30px 0 70px}
  .kc-sec{padding:50px 0}
  .kc-sec-lg{padding:70px 0}
  .kc-final{padding:80px 0;text-align:center;background:linear-gradient(135deg,var(--gold-bg),#fff)}
  .kc-chat-head{background:var(--surface);padding:18px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:12px;flex-wrap:wrap}
  .kc-chat-badges{margin-left:auto;display:flex;gap:6px;flex-wrap:wrap}
  @media(max-width:560px){
    .kc-hero{padding:48px 0 20px}
    .kc-chat-sec{padding:20px 0 44px}
    .kc-sec{padding:36px 0}
    .kc-sec-lg{padding:48px 0}
    .kc-final{padding:48px 0}
    .kc-chat-head{padding:14px 14px;gap:10px}
    .kc-chat-badges{margin-left:0;width:100%}
  }
</style>
<section class="kc-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;text-align:center;max-width:780px;margin:0 auto">
    <span class="eyebrow" data-reveal><span class="dot"></span>Powered by Gemini · OpenAI · Anthropic</span>
    <h1 data-reveal data-reveal-delay="1">Dein <span class="gold-grad">KI-Coach</span><br>arbeitet, während du schläfst.</h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Trainiert auf deine Inhalte. Spricht mit deiner Stimme. Erinnert sich an jeden Member. Beantwortet Fragen, schlägt Lösungen vor, eskaliert bei Bedarf an dich.</p>
    <div data-reveal data-reveal-delay="3" style="display:flex;gap:12px;justify-content:center;margin-top:36px;flex-wrap:wrap">
      <a href="https://community.glulando.de/register" class="btn btn-primary">Kostenlos beitreten →</a>
      <a href="/demo" class="btn btn-secondary">Live-Demo ansehen</a>
    </div>
  </div>
</section>

<!-- LIVE CHAT MOCKUP -->
<section class="kc-chat-sec">
  <div class="container">
    <div data-reveal class="card" style="max-width:680px;margin:0 auto;padding:0;overflow:hidden;box-shadow:var(--shadow-strong);background:#fff">
      <div class="kc-chat-head">
        <div style="width:40px;height:40px;border-radius:50%;background:var(--gold);display:grid;place-items:center;font-weight:900;color:var(--ink);flex-shrink:0">M</div>
        <div style="min-width:0;flex:1"><div style="font-weight:700">Marketing-Coach Maria</div><div style="font-size:12px;color:var(--accent);font-weight:600">● Online · Antwortet meist in unter 1 Sek.</div></div>
        <div class="kc-chat-badges"><span class="chip chip-gold" style="font-size:11px">RAG aktiv</span></div>
      </div>
      <div style="padding:20px;display:flex;flex-direction:column;gap:14px;background:#fff">
        <div style="background:var(--gold);color:var(--ink);padding:12px 16px;border-radius:14px 14px 4px 14px;font-size:14px;max-width:85%;align-self:flex-end;font-weight:500">Wie schreibe ich eine Headline, die für meine Yoga-Zielgruppe konvertiert?</div>
        <div style="background:var(--surface);border:1px solid var(--border);padding:12px 16px;border-radius:14px 14px 14px 4px;font-size:14px;max-width:90%;color:var(--ink-2)">Top Frage 🌿 — basierend auf deinem Skript "Yoga für Vielbeschäftigte" und den Top-Posts aus deiner Community würde ich 3 Varianten testen:<br><br><strong>1.</strong> "20 Minuten Yoga, die deinen ganzen Tag retten"<br><strong>2.</strong> "Stress weg in einer Yoga-Pause — ohne Matte, ohne Studio"<br><strong>3.</strong> "Die 5 Yoga-Übungen, die Berufstätige in 7 Tagen fitter machen"<br><br>Soll ich für jede Variante direkt eine Salespage entwerfen?</div>
        <div style="font-size:12px;color:var(--dim);text-align:center;margin-top:8px">↑ Echte Antwort des KI-Coaches in unter 1.2 Sekunden</div>
      </div>
    </div>
  </div>
</section>

<!-- 4 PILLARS -->
<section class="kc-sec" style="background:var(--surface)">
  <div class="container">
    <div class="text-center mb-60" style="max-width:700px;margin:0 auto 50px"><h2 data-reveal>Was kein anderer Coach kann</h2><p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 0">Andere Plattformen geben dir einen Chatbot. Glulando gibt dir einen Mitarbeiter, der mit dir wächst.</p></div>
    <div class="grid grid-2">
      <div class="card" data-reveal>
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></div>
        <h3>RAG mit deinen Inhalten <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">Lade PDFs, Videos, Skripte hoch — Glulando indexiert alles in Qdrant. Der Coach zitiert wörtlich aus deinen Materialien, nie aus generischem Wissen.</p>
      </div>
      <div class="card" data-reveal data-reveal-delay="1">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg></div>
        <h3>Voice-Clone <span class="status beta" style="vertical-align:middle">Beta</span></h3>
        <p style="color:var(--mute);font-size:14.5px">3 Minuten deiner Stimme reichen. Glulando trainiert via ElevenLabs / Cartesia einen Voice-Clone — Coach antwortet hörbar in deiner Stimme.</p>
      </div>
      <div class="card" data-reveal>
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg></div>
        <h3>Behavioral Memory <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">Der Coach merkt sich, was jeder Member geschrieben, gekauft und gefragt hat. Erinnert sich auch in 6 Monaten an Details. Persistent, nicht episodenhaft.</p>
      </div>
      <div class="card" data-reveal data-reveal-delay="1">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></div>
        <h3>24/7 Verfügbarkeit <span class="status live" style="vertical-align:middle">Live</span></h3>
        <p style="color:var(--mute);font-size:14.5px">Member fragen nachts um 2? Der Coach antwortet in Sekunden — auch wenn du im Urlaub bist. Eskalation an dich nur bei wirklich kritischen Fällen.</p>
      </div>
    </div>
  </div>
</section>

<!-- USE CASES -->
<section class="kc-sec-lg">
  <div class="container">
    <div class="text-center mb-40"><span class="chip chip-gold mb-12" data-reveal>Anwendungsfälle</span><h2 data-reveal data-reveal-delay="1">Was der KI-Coach für dich übernimmt</h2></div>
    <div class="grid grid-3">
      <div class="card" data-reveal><h3 style="font-size:16px;margin-bottom:8px">📋 Onboarding neuer Members</h3><p style="color:var(--mute);font-size:14px">Neue Members werden automatisch begrüßt, durch deine Inhalte geführt, mit personalisiertem 90-Tage-Plan abgeholt.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><h3 style="font-size:16px;margin-bottom:8px">💬 Community-Moderation</h3><p style="color:var(--mute);font-size:14px">Coach antwortet auf Posts, schlägt Buddys vor, erinnert inaktive Members und postet Erfolgsstories.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><h3 style="font-size:16px;margin-bottom:8px">🎯 Sales-Empfehlungen</h3><p style="color:var(--mute);font-size:14px">Coach erkennt Kaufinteresse im Chat, schlägt passende Kurse vor, empfiehlt Webinare zur passenden Zeit.</p></div>
      <div class="card" data-reveal><h3 style="font-size:16px;margin-bottom:8px">📞 Telefonie <span class="status plan">Geplant</span></h3><p style="color:var(--mute);font-size:14px">Members können den Coach via Retell AI / Vapi anrufen — er antwortet in deiner Stimme, in Echtzeit.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><h3 style="font-size:16px;margin-bottom:8px">📝 Content-Generierung</h3><p style="color:var(--mute);font-size:14px">Salespages, Email-Sequenzen, Social Posts — generiert auf Basis deines Stils und deiner Wissensbasis.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><h3 style="font-size:16px;margin-bottom:8px">🎫 Support-Tickets</h3><p style="color:var(--mute);font-size:14px">Erste Antwort sofort, Eskalation bei komplexen Fällen. Du bekommst nur die Tickets, die wirklich dich brauchen.</p></div>
    </div>
  </div>
</section>

<!-- TECH SPECS -->
<section class="kc-sec" style="background:var(--surface)">
  <div class="container">
    <div class="text-center mb-40"><h2 data-reveal>Tech-Stack</h2><p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 0">Best-in-Class-Komponenten, in einer Plattform vereint.</p></div>
    <div class="grid grid-4" data-reveal>
      <div class="card text-center"><div style="font-size:24px;margin-bottom:8px">🧠</div><div style="font-weight:700;margin-bottom:4px;font-size:14px">LLMs</div><div style="font-size:12.5px;color:var(--mute)">Gemini 2.5<br>GPT-4o<br>Claude Opus 4.7</div></div>
      <div class="card text-center"><div style="font-size:24px;margin-bottom:8px">🎙️</div><div style="font-weight:700;margin-bottom:4px;font-size:14px">Voice</div><div style="font-size:12.5px;color:var(--mute)">ElevenLabs<br>Cartesia<br>Google TTS</div></div>
      <div class="card text-center"><div style="font-size:24px;margin-bottom:8px">📊</div><div style="font-weight:700;margin-bottom:4px;font-size:14px">RAG</div><div style="font-size:12.5px;color:var(--mute)">Qdrant Cloud<br>Vektor-Suche<br>Hybrid-Retrieval</div></div>
      <div class="card text-center"><div style="font-size:24px;margin-bottom:8px">📞</div><div style="font-weight:700;margin-bottom:4px;font-size:14px">Telefonie</div><div style="font-size:12.5px;color:var(--mute)">Retell AI<br>Vapi<br>Bland AI</div></div>
    </div>
  </div>
</section>

<!-- FINAL CTA: Free Community Single-Focus -->
<section class="kc-final">
  <div class="container">
    <h2 data-reveal>Sei beim Launch dabei.</h2>
    <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 32px">Tritt der Insider-Community kostenlos bei. Strategien, Kurse, Launches — alles inklusive.</p>
    <div data-reveal data-reveal-delay="2"><a href="https://community.glulando.de/register" class="btn btn-primary">Jetzt kostenlos beitreten →</a></div>
    <p data-reveal data-reveal-delay="3" style="color:var(--mute);font-size:12.5px;margin-top:24px">Du willst lieber auf den Lifetime-Deal beim Launch warten? <a href="/founders" style="color:#8a6a1f;font-weight:600;text-decoration:underline">Auf die Founders-Liste →</a></p>
  </div>
</section>
<?php require __DIR__.'/_layout-end.php'; ?>
