/**
 * Guest Preview Page v1.0
 * Schicke Demo-Vorschau für potenzielle Members
 * Zeigt Features der Community ohne echte Daten
 */

async function PageGuestPreview(_, el) {
    // Webapp-Info laden (public endpoint, kein Auth nötig)
    let webapp = { name: 'Community', description: '', primary_color: '#1E40AF' };
    try {
        const res = await fetch((window.__GLULANDO__?.apiBase || '/api/v1') + '/webapp/public-info');
        if (res.ok) { const d = await res.json(); webapp = d.data || d || webapp; }
    } catch(e) {}

    const color = webapp.primary_color || '#1E40AF';
    const name = webapp.name || 'Community';

    el.innerHTML = `
    <div class="guest-preview">
      <style>
        .guest-preview { --gp-accent: ${color}; font-family: system-ui, -apple-system, sans-serif; }
        .gp-hero { background: linear-gradient(135deg, ${color}, ${color}dd, ${color}99); color: #fff; padding: 60px 20px 48px; text-align: center; position: relative; overflow: hidden; }
        .gp-hero::before { content: ''; position: absolute; inset: 0; background: radial-gradient(circle at 30% 20%, rgba(255,255,255,.12) 0%, transparent 60%); }
        .gp-hero h1 { font-size: clamp(28px, 5vw, 42px); font-weight: 800; margin: 0 0 12px; position: relative; }
        .gp-hero p { font-size: clamp(15px, 2.5vw, 18px); opacity: .9; max-width: 520px; margin: 0 auto 28px; position: relative; }
        .gp-hero .gp-cta { display: inline-flex; gap: 12px; flex-wrap: wrap; justify-content: center; position: relative; }
        .gp-btn { padding: 14px 32px; border-radius: 10px; font-weight: 700; font-size: 15px; text-decoration: none; cursor: pointer; border: none; transition: transform .15s, box-shadow .15s; }
        .gp-btn:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,.2); }
        .gp-btn-primary { background: #fff; color: ${color}; }
        .gp-btn-ghost { background: rgba(255,255,255,.15); color: #fff; backdrop-filter: blur(4px); }

        .gp-section { padding: 48px 20px; max-width: 960px; margin: 0 auto; }
        .gp-section h2 { font-size: 24px; font-weight: 800; margin: 0 0 8px; }
        .gp-section .gp-subtitle { color: var(--text-muted, #64748B); font-size: 15px; margin-bottom: 28px; }

        .gp-features { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px; }
        .gp-feature { background: var(--bg-card, #fff); border: 1px solid var(--border, #E2E8F0); border-radius: 14px; padding: 24px; transition: transform .2s, box-shadow .2s; }
        .gp-feature:hover { transform: translateY(-3px); box-shadow: 0 12px 32px rgba(0,0,0,.08); }
        .gp-feature .gp-icon { font-size: 32px; margin-bottom: 12px; }
        .gp-feature h3 { font-size: 17px; font-weight: 700; margin: 0 0 6px; }
        .gp-feature p { font-size: 13px; color: var(--text-muted, #64748B); margin: 0; line-height: 1.5; }

        .gp-mockup { background: var(--bg-card, #fff); border: 1px solid var(--border, #E2E8F0); border-radius: 14px; overflow: hidden; }
        .gp-mockup-bar { height: 36px; background: var(--bg-secondary, #F1F5F9); display: flex; align-items: center; gap: 6px; padding: 0 14px; }
        .gp-mockup-dot { width: 10px; height: 10px; border-radius: 50%; }
        .gp-mockup-body { padding: 20px; }
        .gp-chat-demo { display: flex; flex-direction: column; gap: 10px; }
        .gp-bubble { padding: 10px 14px; border-radius: 12px; font-size: 13px; max-width: 80%; line-height: 1.5; animation: gpFadeIn .4s ease both; }
        .gp-bubble-ai { background: var(--bg-secondary, #F1F5F9); align-self: flex-start; border-bottom-left-radius: 4px; }
        .gp-bubble-user { background: ${color}; color: #fff; align-self: flex-end; border-bottom-right-radius: 4px; }
        @keyframes gpFadeIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        .gp-bubble:nth-child(2) { animation-delay: .15s; }
        .gp-bubble:nth-child(3) { animation-delay: .3s; }
        .gp-bubble:nth-child(4) { animation-delay: .45s; }

        .gp-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-top: 28px; }
        .gp-stat { text-align: center; padding: 20px 12px; background: var(--bg-card, #fff); border: 1px solid var(--border, #E2E8F0); border-radius: 12px; }
        .gp-stat-num { font-size: 28px; font-weight: 800; color: ${color}; }
        .gp-stat-label { font-size: 12px; color: var(--text-muted, #64748B); margin-top: 4px; }

        .gp-testimonial { background: var(--bg-secondary, #F1F5F9); border-radius: 14px; padding: 24px; margin-top: 16px; }
        .gp-testimonial q { font-size: 15px; font-style: italic; line-height: 1.6; display: block; margin-bottom: 12px; }
        .gp-testimonial cite { font-size: 13px; color: var(--text-muted, #64748B); font-style: normal; }

        .gp-bottom-cta { background: linear-gradient(135deg, ${color}11, ${color}22); border: 2px solid ${color}33; border-radius: 16px; padding: 40px 24px; text-align: center; margin-top: 20px; }
        .gp-bottom-cta h2 { font-size: 22px; font-weight: 800; margin: 0 0 8px; }
        .gp-bottom-cta p { color: var(--text-muted, #64748B); margin: 0 0 20px; font-size: 14px; }

        @media (max-width: 640px) {
          .gp-hero { padding: 40px 16px 36px; }
          .gp-stats { grid-template-columns: 1fr; }
          .gp-features { grid-template-columns: 1fr; }
          .gp-section { padding: 32px 16px; }
        }
      </style>

      <!-- HERO -->
      <div class="gp-hero">
        <h1>${esc(name)}</h1>
        <p>${esc(webapp.description || 'Deine KI-gestützte Community für Wachstum, Lernen und Austausch.')}</p>
        <div class="gp-cta">
          <a href="/register" data-link class="gp-btn gp-btn-primary">Kostenlos starten</a>
          <a href="/login" data-link class="gp-btn gp-btn-ghost">Anmelden</a>
        </div>
      </div>

      <!-- FEATURES -->
      <div class="gp-section">
        <h2>Was dich erwartet</h2>
        <p class="gp-subtitle">Alles, was du für dein Online-Business brauchst — an einem Ort.</p>
        <div class="gp-features">
          <div class="gp-feature"><div class="gp-icon">🤖</div><h3>KI Business Coach</h3><p>Dein persönlicher Coach, der deine Ziele kennt und dich Schritt für Schritt begleitet — 24/7 verfügbar.</p></div>
          <div class="gp-feature"><div class="gp-icon">📚</div><h3>Video-Kurse</h3><p>Strukturierte Lernpfade mit immersivem Video-Player und KI-Assistent, der dir beim Lernen hilft.</p></div>
          <div class="gp-feature"><div class="gp-icon">👥</div><h3>Community</h3><p>Tausche dich mit Gleichgesinnten aus, teile Erfolge und bekomme Feedback in Echtzeit.</p></div>
          <div class="gp-feature"><div class="gp-icon">🎥</div><h3>Live-Webinare</h3><p>Interaktive Sessions mit Chat, KI-Begleitung und exklusiven Angeboten.</p></div>
          <div class="gp-feature"><div class="gp-icon">📅</div><h3>Content-Kalender</h3><p>Plane deinen Content mit KI-generierten Ideen und veröffentliche systematisch.</p></div>
          <div class="gp-feature"><div class="gp-icon">🎯</div><h3>SmartCRM</h3><p>Behalte deine Leads im Blick — von der ersten Berührung bis zum Abschluss.</p></div>
        </div>
      </div>

      <!-- KI COACH DEMO -->
      <div class="gp-section">
        <h2>Dein KI-Coach in Aktion</h2>
        <p class="gp-subtitle">Immer für dich da — intelligent, persönlich, hilfreich.</p>
        <div class="gp-mockup">
          <div class="gp-mockup-bar">
            <div class="gp-mockup-dot" style="background:#FF5F57"></div>
            <div class="gp-mockup-dot" style="background:#FFBD2E"></div>
            <div class="gp-mockup-dot" style="background:#28CA41"></div>
          </div>
          <div class="gp-mockup-body">
            <div class="gp-chat-demo">
              <div class="gp-bubble gp-bubble-ai">👋 Hi! Ich bin dein KI Business Coach. Wie kann ich dir heute helfen?</div>
              <div class="gp-bubble gp-bubble-user">Ich will meinen ersten Online-Kurs erstellen, weiß aber nicht wo ich anfangen soll.</div>
              <div class="gp-bubble gp-bubble-ai">Super Ziel! Lass uns das strukturiert angehen. Zuerst: Wer ist deine Zielgruppe und welches Problem löst dein Kurs? Das bestimmt den ganzen Aufbau. 🎯</div>
              <div class="gp-bubble gp-bubble-user">Ich bin Yoga-Lehrerin und will einen Kurs für Anfänger machen.</div>
              <div class="gp-bubble gp-bubble-ai">Perfekt! Yoga für Anfänger hat eine riesige Nachfrage. Ich schlage dir einen 5-Modul-Aufbau vor: Grundlagen → Atemtechnik → Erste Flows → Routine aufbauen → Vertiefung. Soll ich dir die Kursstruktur mit Lektionen ausarbeiten? 📚</div>
            </div>
          </div>
        </div>
      </div>

      <!-- SOCIAL PROOF -->
      <div class="gp-section">
        <h2>Werde Teil der Community</h2>
        <p class="gp-subtitle">Schließ dich anderen Unternehmern an, die ihr Business transformieren.</p>
        <div class="gp-stats">
          <div class="gp-stat"><div class="gp-stat-num">24/7</div><div class="gp-stat-label">KI-Coaching</div></div>
          <div class="gp-stat"><div class="gp-stat-num">100+</div><div class="gp-stat-label">Video-Lektionen</div></div>
          <div class="gp-stat"><div class="gp-stat-num">∞</div><div class="gp-stat-label">Möglichkeiten</div></div>
        </div>
        <div class="gp-testimonial">
          <q>Der KI-Coach hat mir in 2 Wochen geholfen, meinen ersten Funnel aufzusetzen. Alleine hätte ich Monate gebraucht.</q>
          <cite>— Community-Mitglied</cite>
        </div>
      </div>

      <!-- BOTTOM CTA -->
      <div class="gp-section">
        <div class="gp-bottom-cta">
          <h2>Bereit loszulegen?</h2>
          <p>Starte jetzt kostenlos und entdecke, was ${esc(name)} für dich tun kann.</p>
          <a href="/register" data-link class="gp-btn gp-btn-primary" style="background:${color};color:#fff;">Jetzt kostenlos registrieren</a>
        </div>
      </div>
    </div>`;

    function esc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }
}

// Route registrieren
Router.add('/guest', PageGuestPreview, { auth: false });
