<?php
$meta=['title'=>'Features — Alle Funktionen von Glulando im Überblick','description'=>'KI-Coach, Community-Feed, Videokurs-Generator, Webinar-System, Funnel-Builder 3.0, SmartCRM, Custom Domains. Alle Features die du für deine eigene Online-Community brauchst.','canonical'=>'https://glulando.de/features','active'=>'features'];
require __DIR__.'/_layout-start.php';
?>
<section style="padding:80px 0 40px;position:relative">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;text-align:center;max-width:780px;margin:0 auto">
    <span class="eyebrow" data-reveal><span class="dot"></span>Alle Features</span>
    <h1 data-reveal data-reveal-delay="1">Eine Plattform. <span class="gradient-text">Alles was du brauchst.</span></h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Von der ersten Landingpage bis zum vollautomatischen Webinar-Funnel — Glulando vereint alle Tools, die sonst in 7 verschiedenen Abos verteilt sind.</p>
  </div>
</section>

<!-- KI-COACH -->
<section style="padding:60px 0">
  <div class="container">
    <div class="grid grid-2" style="align-items:center;gap:60px">
      <div data-reveal>
        <span class="chip chip-accent mb-12">🤖 KI-Intelligenz</span>
        <h2>Dein eigener KI-Coach — 24/7</h2>
        <p style="color:var(--text-muted);margin-bottom:20px">Trainiert auf deinen PDFs, Videos und Skripten. Antwortet im Stil und mit der Stimme, die du vorgibst. Erkennt Member-Kontext, gibt personalisierte Empfehlungen, eskaliert bei Bedarf an dich.</p>
        <ul class="checks"><li>RAG-System (Qdrant Vektor-Datenbank) für semantische Suche</li><li>Voice-Clone via ElevenLabs / Cartesia</li><li>Behavioral Memory — der Coach erinnert sich an jeden Member</li><li>Multi-Provider-Setup (Gemini, OpenAI, Anthropic)</li><li>Eigener API-Key oder inklusive Credits</li></ul>
        <a href="/ki-coach" class="btn btn-secondary" style="margin-top:24px">Mehr zum KI-Coach →</a>
      </div>
      <div data-reveal data-reveal-delay="1" class="card" style="padding:0;overflow:hidden">
        <div style="background:var(--bg);padding:24px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:12px"><div style="width:36px;height:36px;border-radius:50%;background:var(--grad)"></div><div><div style="font-weight:600;font-size:14px">Dein KI-Coach</div><div style="font-size:11px;color:var(--accent)">● Online</div></div></div>
        <div style="padding:20px;display:flex;flex-direction:column;gap:14px">
          <div style="background:var(--surface-2);padding:12px 14px;border-radius:14px 14px 14px 4px;font-size:13.5px;max-width:80%">Hi Maria! Ich seh, du bist heute zum 3. Mal hier — top 🔥 Sollen wir den Salespage-Entwurf von gestern fertig machen?</div>
          <div style="background:var(--grad);padding:12px 14px;border-radius:14px 14px 4px 14px;font-size:13.5px;max-width:80%;align-self:flex-end;color:#fff">Ja gerne! Was fehlt noch?</div>
          <div style="background:var(--surface-2);padding:12px 14px;border-radius:14px 14px 14px 4px;font-size:13.5px;max-width:90%">Drei Dinge: Headline-A/B-Test, Hero-Bild und Garantie-Box. Soll ich das jetzt für dich generieren? <span style="color:var(--accent)">(2 Credits)</span></div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- COMMUNITY + KURSE -->
<section style="padding:60px 0;background:linear-gradient(180deg,var(--bg),var(--bg-2))">
  <div class="container">
    <div class="grid grid-2" style="align-items:center;gap:60px">
      <div data-reveal class="card" style="padding:0;overflow:hidden;order:2">
        <div style="padding:24px;display:flex;flex-direction:column;gap:16px">
          <div style="display:flex;gap:12px;align-items:flex-start"><div style="width:36px;height:36px;border-radius:50%;background:var(--grad);flex-shrink:0"></div><div><div style="font-weight:600;font-size:13px;margin-bottom:4px">Lukas M.</div><div style="font-size:13px;color:var(--text-muted)">Erster Verkauf gerade durchgezogen — danke an die Community! 🚀</div><div style="font-size:11px;color:var(--text-dim);margin-top:6px">❤️ 24 · 💬 8</div></div></div>
          <div style="display:flex;gap:12px;align-items:flex-start"><div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#10b981,#059669);flex-shrink:0"></div><div><div style="font-weight:600;font-size:13px;margin-bottom:4px">Sarah K.</div><div style="font-size:13px;color:var(--text-muted)">Wer ist dabei beim Live-Webinar heute Abend? KI-Coach sagt mir, das Thema passt 1:1 zu meinem Plan</div><div style="font-size:11px;color:var(--text-dim);margin-top:6px">❤️ 12 · 💬 3</div></div></div>
        </div>
      </div>
      <div data-reveal data-reveal-delay="1" style="order:1">
        <span class="chip chip-accent mb-12">💬 Community</span>
        <h2>Live-Feed wie WhatsApp — nur smarter</h2>
        <p style="color:var(--text-muted);margin-bottom:20px">Members posten, kommentieren, vernetzen sich. KI moderiert mit, beantwortet Fragen, schlägt Buddys vor und postet Erfolgsstories automatisch.</p>
        <ul class="checks"><li>Posts, Likes, Kommentare, @mentions</li><li>Spaces (kostenpflichtig oder gratis)</li><li>Buddy-Matching nach Interessen</li><li>Auto-Reply mit konfigurierbarer Verzögerung</li><li>Push-Benachrichtigungen (eigener VAPID-Key)</li></ul>
      </div>
    </div>
  </div>
</section>

<!-- KURSE / WEBINARE -->
<section style="padding:60px 0">
  <div class="container">
    <div class="text-center mb-60" style="max-width:700px;margin:0 auto 50px"><span class="chip mb-12" data-reveal>🎥 Content</span><h2 data-reveal data-reveal-delay="1">Kurse & Webinare — vollautomatisch</h2></div>
    <div class="grid grid-2">
      <div class="card" data-reveal>
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg></div>
        <h3>KI-Kurs-Autopilot</h3>
        <p style="color:var(--text-muted);font-size:14.5px;margin-bottom:14px">Du gibst das Thema vor — Glulando schreibt das Skript, generiert Stimme via TTS, rendert Videos via FFmpeg, lädt zu Bunny.net hoch. Komplette Module mit Lektionen.</p>
        <div style="display:flex;gap:6px;flex-wrap:wrap"><span class="chip">Skript</span><span class="chip">TTS</span><span class="chip">FFmpeg</span><span class="chip">Bunny CDN</span></div>
      </div>
      <div class="card" data-reveal data-reveal-delay="1">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
        <h3>Evergreen-Webinare</h3>
        <p style="color:var(--text-muted);font-size:14.5px;margin-bottom:14px">3 rechtssichere Modi: Aufzeichnung · Just-in-Time · Live-ähnlich. Inkl. Fake-Chat-Plan, CTA-Stempel, Scarcity-Anzeigen, Reminder-Mails. Mentortools-Stil.</p>
        <div style="display:flex;gap:6px;flex-wrap:wrap"><span class="chip">DSGVO</span><span class="chip">Replay-Page</span><span class="chip">Scarcity</span></div>
      </div>
    </div>
  </div>
</section>

<!-- FUNNEL + CRM -->
<section style="padding:60px 0;background:linear-gradient(180deg,var(--bg-2),var(--bg))">
  <div class="container">
    <div class="text-center mb-60" style="max-width:700px;margin:0 auto 50px"><span class="chip mb-12" data-reveal>📈 Marketing</span><h2 data-reveal data-reveal-delay="1">Funnel-Builder 3.0 & SmartCRM</h2></div>
    <div class="grid grid-3">
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg></div><h3>Canvas-Editor</h3><p style="color:var(--text-muted);font-size:14.5px">19 Node-Typen, Drag&Drop, Verbindungs-Logik, A/B-Splits, Versionshistorie.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg></div><h3>Page-Builder</h3><p style="color:var(--text-muted);font-size:14.5px">Salespage, Opt-in, VSL, Danke-Seite. KI generiert Texte und Layout in Sekunden.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg></div><h3>SmartCRM</h3><p style="color:var(--text-muted);font-size:14.5px">Pipeline mit KI-Lead-Scoring, automatischen Follow-ups & WhatsApp-Integration.</p></div>
      <div class="card" data-reveal><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.13.96.36 1.9.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0122 16.92z"/></svg></div><h3>KI-Telefonie</h3><p style="color:var(--text-muted);font-size:14.5px">Retell AI / Vapi / Bland — KI ruft Members an oder Members rufen KI an.</p></div>
      <div class="card" data-reveal data-reveal-delay="1"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4z"/><path d="M4 9h16M9 9v11"/></svg></div><h3>Custom Domains</h3><p style="color:var(--text-muted);font-size:14.5px">Eigene Domain via CNAME — automatisches SSL, White-Label, kein Glulando-Branding.</p></div>
      <div class="card" data-reveal data-reveal-delay="2"><div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></div><h3>Analytics & Tracking</h3><p style="color:var(--text-muted);font-size:14.5px">Echtzeit-Stats pro Funnel-Step, Heatmaps, Conversion-Reports, Google-Ads-Integration.</p></div>
    </div>
  </div>
</section>

<section style="padding:80px 0;text-align:center"><div class="container"><h2 data-reveal>Bereit zum Start?</h2><p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 32px">7 Tage kostenfrei testen. Keine Kreditkarte. Keine Verpflichtung.</p><div data-reveal data-reveal-delay="2" style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap"><a href="https://app.glulando.de/signup?plan=starter" class="btn btn-primary">Jetzt starten — 69 €/M</a><a href="/preise" class="btn btn-secondary">Preise ansehen</a></div></div></section>
<?php require __DIR__.'/_layout-end.php'; ?>
