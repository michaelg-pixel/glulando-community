/**
 * glulando — Guest Preview v3.0 (Conversion-Optimized)
 * Interaktiver KI-Coach Demo (3-4 Nachrichten)
 * Ziel: maximale Anmeldequote
 */
(function () {

// Intelligente Demo-Antworten nach Keywords
const DEMO_RESPONSES = [
    { keys: ['instagram','insta','social','reichweite','follower'], answer: 'Super Thema! Hier sind 3 bewährte Strategien:\n\n**1)** Story-Polls für Engagement — steigert die Interaktion um bis zu 40%\n**2)** Carousel-Posts mit konkretem Mehrwert — werden 3x häufiger geteilt\n**3)** Reels mit Hook in den ersten 2 Sekunden\n\nSoll ich dir einen konkreten Content-Plan für die nächsten 7 Tage erstellen?' },
    { keys: ['funnel','lead','leads','kunden','kundengewinnung'], answer: 'Lead-Generierung ist der Schlüssel! Mein Empfehlung:\n\n**1)** Erstelle ein kostenloses PDF/Checkliste als Lead-Magnet\n**2)** Baue eine simple Landing Page mit Opt-in\n**3)** Schalte gezielte Ads auf deine Zielgruppe\n\nDamit starten viele meiner Klienten — manche generieren schon in Woche 1 erste Leads. Willst du, dass ich dir eine Funnel-Struktur entwerfe?' },
    { keys: ['kurs','online-kurs','videokurs','coaching','programm'], answer: 'Online-Kurse sind eine geniale Einnahmequelle! So würde ich vorgehen:\n\n**1)** Definiere ein klares Ergebnis (Was kann der Teilnehmer danach?)\n**2)** Strukturiere 5-7 Module à 3-5 Lektionen\n**3)** Starte mit einer Beta-Runde zum reduzierten Preis\n\nIch kann dir die komplette Kursstruktur mit Lektionstiteln und Lernzielen generieren — direkt hier in der Plattform.' },
    { keys: ['geld','verdien','umsatz','einkommen','monetar','preis','pricing'], answer: 'Die Frage nach dem Umsatz ist entscheidend! Hier mein Framework:\n\n**1)** Kostenlose Inhalte → Vertrauen aufbauen\n**2)** Niedrigpreis-Produkt (€27-97) → erste Käufer\n**3)** Premium-Angebot (€497+) → Hauptumsatz\n\nMit dieser Leiter steigern meine Klienten ihren Umsatz im Schnitt um 3x innerhalb von 90 Tagen.' },
    { keys: ['content','beitrag','post','schreib','text','blog'], answer: 'Content-Erstellung leicht gemacht! Meine 3-Säulen-Methode:\n\n**Säule 1:** Expertise zeigen (Tipps, How-Tos)\n**Säule 2:** Persönlichkeit (Behind the Scenes, Learnings)\n**Säule 3:** Social Proof (Ergebnisse, Testimonials)\n\nIch kann dir einen kompletten Content-Kalender mit 30 Tagen Ideen generieren!' },
    { keys: ['webinar','live','workshop'], answer: 'Webinare sind der stärkste Conversion-Kanal! Meine Struktur:\n\n**Minute 0-5:** Hook + Versprechen\n**Minute 5-25:** 3 Kern-Learnings\n**Minute 25-35:** Dein Angebot\n**Minute 35-45:** Q&A + Urgency\n\nHier auf der Plattform kannst du Webinare mit KI-Unterstützung erstellen — inklusive automatischer Nachfass-Sequenz.' },
    { keys: ['hilf','start','anfang','beginn','wo','wie','was soll'], answer: 'Willkommen! Lass mich dir eine Roadmap geben:\n\n**Woche 1:** Positionierung & Zielgruppe definieren\n**Woche 2:** Lead-Magnet erstellen + Landing Page\n**Woche 3:** Ersten Content veröffentlichen\n**Woche 4:** Erstes Angebot launchen\n\nDas Beste: Ich begleite dich bei jedem dieser Schritte — Schritt für Schritt, personalisiert auf dein Business.' },
];

const FALLBACK_RESPONSES = [
    'Spannende Frage! Dazu hätte ich einiges zu sagen. In der Vollversion kann ich dir eine detaillierte Strategie mit konkreten Schritten erstellen — maßgeschneidert auf dein Business.',
    'Das ist ein wichtiges Thema! Ich würde gerne tiefer einsteigen und dir einen personalisierten Aktionsplan erstellen. Dafür brauche ich nur etwas mehr Kontext über dein Business.',
    'Gute Überlegung! Mit der richtigen Strategie ist da enormes Potenzial. Ich kann dir einen konkreten Plan mit Meilensteinen erstellen — willst du loslegen?',
];

function findResponse(msg) {
    const lower = msg.toLowerCase();
    for (const r of DEMO_RESPONSES) {
        if (r.keys.some(k => lower.includes(k))) return r.answer;
    }
    return FALLBACK_RESPONSES[Math.floor(Math.random() * FALLBACK_RESPONSES.length)];
}

function simpleMarkdown(text) {
    return text
        .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
        .replace(/\n/g, '<br>');
}

Router.add('/guest', async (_, el) => {
    const color = '#1E40AF';
    let msgCount = 0;
    const MAX_FREE = 3;

    el.innerHTML = `
    <div id="gp" style="--gp:${color};">
    <style>
      #gp{font-family:'Inter',-apple-system,sans-serif;background:#f8fafc;min-height:100vh;color:#1e293b}
      .gp-hero{background:linear-gradient(135deg,var(--gp),#3B82F6 60%,#8B5CF6);color:#fff;padding:48px 20px 36px;text-align:center;position:relative}
      .gp-hero::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 25% 30%,rgba(255,255,255,.1),transparent 60%)}
      .gp-hero *{position:relative}
      .gp-hero h1{font-size:clamp(24px,5vw,36px);font-weight:800;margin:0 0 8px;letter-spacing:-.5px}
      .gp-hero p{opacity:.88;font-size:clamp(14px,2.5vw,17px);margin:0 auto 24px;max-width:480px;line-height:1.5}
      .gp-logo{font-size:22px;font-weight:800;margin-bottom:12px;letter-spacing:-.5px}
      .gp-logo span{opacity:.6}
      .gp-trust{display:flex;gap:24px;justify-content:center;flex-wrap:wrap;margin-top:20px;font-size:13px;opacity:.8}
      .gp-trust span{display:flex;align-items:center;gap:4px}

      .gp-main{max-width:800px;margin:0 auto;padding:0 16px}
      .gp-chat-section{margin:-20px 0 0;position:relative;z-index:2}
      .gp-chat-card{background:#fff;border-radius:16px;box-shadow:0 8px 32px rgba(0,0,0,.1);overflow:hidden}
      .gp-chat-header{padding:14px 18px;background:linear-gradient(90deg,#059669,#10B981);color:#fff;display:flex;align-items:center;gap:10px;font-weight:600;font-size:15px}
      .gp-chat-header .dot{width:8px;height:8px;border-radius:50%;background:#4ADE80;animation:gpPulse 2s infinite}
      .gp-msgs{padding:16px;min-height:200px;max-height:380px;overflow-y:auto;display:flex;flex-direction:column;gap:10px}
      .gp-msg{display:flex;gap:8px;animation:gpSlide .3s ease both}
      .gp-msg-r{justify-content:flex-end}
      .gp-avatar{width:32px;height:32px;border-radius:50%;background:#059669;color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0}
      .gp-bubble{padding:10px 14px;border-radius:14px;font-size:14px;line-height:1.55;max-width:82%}
      .gp-bubble-ai{background:#F0FDF4;border:1px solid #BBF7D0;border-bottom-left-radius:4px}
      .gp-bubble-user{background:var(--gp);color:#fff;border-bottom-right-radius:4px}
      .gp-typing{padding:10px 14px;background:#F0FDF4;border:1px solid #BBF7D0;border-radius:14px;border-bottom-left-radius:4px;font-size:14px;color:#6B7280;display:none}
      .gp-typing.show{display:block}
      .gp-input-bar{padding:12px 16px;border-top:1px solid #E5E7EB;display:flex;gap:8px;align-items:center;background:#FAFBFC}
      .gp-input{flex:1;border:1px solid #D1D5DB;border-radius:10px;padding:10px 14px;font-size:14px;font-family:inherit;outline:none;transition:border .15s}
      .gp-input:focus{border-color:var(--gp);box-shadow:0 0 0 3px rgba(30,64,175,.1)}
      .gp-send{width:40px;height:40px;border-radius:10px;background:var(--gp);color:#fff;border:none;cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;transition:transform .1s}
      .gp-send:hover{transform:scale(1.05)}
      .gp-send:disabled{opacity:.5;cursor:default;transform:none}
      .gp-hint{padding:8px 16px;font-size:12px;color:#9CA3AF;text-align:center;background:#FAFBFC;border-top:1px solid #F3F4F6}
      .gp-hint strong{color:var(--gp)}
      .gp-suggestions{padding:0 16px 12px;display:flex;gap:6px;flex-wrap:wrap}
      .gp-sug{font-size:12px;padding:6px 12px;border-radius:20px;border:1px solid #D1D5DB;background:#fff;cursor:pointer;transition:all .15s;color:#374151}
      .gp-sug:hover{border-color:var(--gp);color:var(--gp);background:#EFF6FF}

      .gp-cta-overlay{display:none;position:absolute;inset:0;background:rgba(255,255,255,.95);backdrop-filter:blur(4px);z-index:10;flex-direction:column;align-items:center;justify-content:center;padding:32px;text-align:center;border-radius:16px}
      .gp-cta-overlay.show{display:flex}
      .gp-cta-overlay h3{font-size:20px;font-weight:800;margin:0 0 8px}
      .gp-cta-overlay p{color:#6B7280;font-size:14px;margin:0 0 20px;max-width:320px}
      .gp-reg-btn{background:var(--gp);color:#fff;padding:14px 32px;border-radius:10px;font-weight:700;font-size:15px;border:none;cursor:pointer;text-decoration:none;display:inline-block;transition:transform .15s,box-shadow .15s}
      .gp-reg-btn:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(30,64,175,.25)}

      .gp-features{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:12px;margin:32px 0}
      .gp-feat{background:#fff;border:1px solid #E5E7EB;border-radius:12px;padding:20px;transition:transform .2s,box-shadow .2s}
      .gp-feat:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.06)}
      .gp-feat .ico{font-size:28px;margin-bottom:8px}
      .gp-feat h3{font-size:15px;font-weight:700;margin:0 0 4px}
      .gp-feat p{font-size:13px;color:#6B7280;margin:0;line-height:1.4}

      .gp-social{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:24px 0}
      .gp-social-card{text-align:center;padding:16px 8px;background:#fff;border:1px solid #E5E7EB;border-radius:12px}
      .gp-social-num{font-size:24px;font-weight:800;color:var(--gp)}
      .gp-social-lbl{font-size:11px;color:#9CA3AF;margin-top:2px}

      .gp-bottom{background:linear-gradient(135deg,var(--gp),#3B82F6);border-radius:16px;padding:36px 24px;text-align:center;color:#fff;margin:32px 0}
      .gp-bottom h2{font-size:22px;font-weight:800;margin:0 0 8px}
      .gp-bottom p{opacity:.85;margin:0 0 20px;font-size:14px}
      .gp-bottom-sub{margin-top:12px;font-size:12px;opacity:.65}

      .gp-footer{text-align:center;padding:24px 16px;font-size:13px;color:#9CA3AF;border-top:1px solid #E5E7EB}
      .gp-footer a{color:#6B7280;text-decoration:none;margin:0 8px}
      .gp-footer a:hover{color:var(--gp);text-decoration:underline}
      .gp-footer-copy{margin-top:8px;font-size:11px}

      .gp-sticky{display:none;position:fixed;bottom:0;left:0;right:0;background:#fff;border-top:1px solid #E5E7EB;padding:10px 16px;z-index:50;box-shadow:0 -4px 16px rgba(0,0,0,.06)}
      .gp-sticky a{display:block;background:var(--gp);color:#fff;text-align:center;padding:12px;border-radius:10px;font-weight:700;font-size:15px;text-decoration:none}

      @keyframes gpSlide{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
      @keyframes gpPulse{0%,100%{opacity:1}50%{opacity:.5}}
      @media(max-width:640px){
        .gp-social{grid-template-columns:1fr 1fr 1fr}
        .gp-features{grid-template-columns:1fr}
        .gp-sticky{display:block}
        .gp-msgs{min-height:160px;max-height:300px}
      }
      body.dark #gp{background:#0F172A;color:#E2E8F0}
      body.dark .gp-chat-card{background:#1E293B;box-shadow:0 8px 32px rgba(0,0,0,.3)}
      body.dark .gp-bubble-ai{background:#064E3B;border-color:#065F46;color:#D1FAE5}
      body.dark .gp-input-bar{background:#1E293B;border-color:#334155}
      body.dark .gp-input{background:#0F172A;border-color:#334155;color:#E2E8F0}
      body.dark .gp-hint{background:#1E293B;border-color:#334155;color:#64748B}
      body.dark .gp-feat{background:#1E293B;border-color:#334155}
      body.dark .gp-social-card{background:#1E293B;border-color:#334155}
      body.dark .gp-sug{background:#1E293B;border-color:#334155;color:#94A3B8}
      body.dark .gp-footer{border-color:#334155}
      body.dark .gp-cta-overlay{background:rgba(15,23,42,.95)}
      body.dark .gp-cta-overlay p{color:#94A3B8}
      body.dark .gp-typing{background:#064E3B;border-color:#065F46;color:#6EE7B7}
    </style>

    <!-- HERO -->
    <div class="gp-hero">
      <div class="gp-logo"><span>glu</span>lando</div>
      <h1>Teste deinen KI-Business-Coach</h1>
      <p>Stell eine Frage zu deinem Business — und erlebe, wie KI-Coaching funktioniert. Kostenlos & sofort.</p>
      <div class="gp-trust">
        <span>✅ Kostenlos testen</span>
        <span>🔒 Keine Anmeldung nötig</span>
        <span>⚡ Sofort loslegen</span>
      </div>
    </div>

    <!-- CHAT -->
    <div class="gp-main">
      <div class="gp-chat-section">
        <div class="gp-chat-card" style="position:relative;">
          <div class="gp-chat-header">
            <div class="dot"></div>
            <span>🤖 KI Business Coach — Online</span>
          </div>
          <div class="gp-msgs" id="gp-msgs">
            <div class="gp-msg">
              <div class="gp-avatar">🤖</div>
              <div class="gp-bubble gp-bubble-ai">
                Hey! 👋 Ich bin dein KI Business Coach. Stell mir eine Frage zu deinem Online-Business — ich gebe dir sofort eine konkrete Strategie. <strong>Du hast ${MAX_FREE} kostenlose Nachrichten.</strong>
              </div>
            </div>
          </div>
          <div id="gp-typing" class="gp-typing" style="margin:0 16px 8px;"><span>●●● </span>KI-Coach denkt nach...</div>
          <div class="gp-suggestions" id="gp-suggestions">
            <button class="gp-sug" data-q="Wie gewinne ich mehr Kunden über Instagram?">📱 Instagram Kunden</button>
            <button class="gp-sug" data-q="Wie erstelle ich meinen ersten Online-Kurs?">📚 Online-Kurs erstellen</button>
            <button class="gp-sug" data-q="Wie baue ich einen Lead-Funnel auf?">🎯 Lead-Funnel</button>
            <button class="gp-sug" data-q="Wie kann ich online Geld verdienen?">💰 Online verdienen</button>
          </div>
          <div class="gp-input-bar">
            <input class="gp-input" id="gp-input" placeholder="Stell deine Business-Frage..." autocomplete="off" maxlength="300">
            <button class="gp-send" id="gp-send" title="Senden">➤</button>
          </div>
          <div class="gp-hint" id="gp-hint">💬 Noch <strong>${MAX_FREE}</strong> kostenlose Nachrichten</div>

          <!-- CTA OVERLAY nach Limit -->
          <div class="gp-cta-overlay" id="gp-cta-overlay">
            <div style="font-size:48px;margin-bottom:16px;">🚀</div>
            <h3>Das war ein kleiner Vorgeschmack!</h3>
            <p>Registriere dich kostenlos und erhalte unbegrenzten Zugang zum KI-Coach, Videokurse, Community und mehr.</p>
            <a href="/register" data-link class="gp-reg-btn">Jetzt kostenlos starten</a>
            <div style="margin-top:12px;font-size:13px;color:#9CA3AF;">Keine Kreditkarte • Double Opt-In • Sofort Zugang</div>
          </div>
        </div>
      </div>

      <!-- SOCIAL PROOF -->
      <div class="gp-social">
        <div class="gp-social-card"><div class="gp-social-num">24/7</div><div class="gp-social-lbl">KI-Coaching</div></div>
        <div class="gp-social-card"><div class="gp-social-num">500+</div><div class="gp-social-lbl">Mitglieder</div></div>
        <div class="gp-social-card"><div class="gp-social-num">98%</div><div class="gp-social-lbl">Zufriedenheit</div></div>
      </div>

      <!-- FEATURES -->
      <h2 style="font-size:20px;font-weight:800;margin:0 0 4px;">Was dich nach der Anmeldung erwartet</h2>
      <p style="font-size:14px;color:#6B7280;margin:0 0 16px;">Alles was du brauchst — an einem Ort.</p>
      <div class="gp-features">
        <div class="gp-feat"><div class="ico">🤖</div><h3>KI Business Coach</h3><p>Unbegrenzte persönliche Beratung — 24/7, maßgeschneidert auf dein Business.</p></div>
        <div class="gp-feat"><div class="ico">📚</div><h3>Video-Kurse</h3><p>Strukturierte Lernpfade mit immersivem Player und KI-Assistent.</p></div>
        <div class="gp-feat"><div class="ico">👥</div><h3>Community</h3><p>Austausch mit Gleichgesinnten, Feedback und Motivation.</p></div>
        <div class="gp-feat"><div class="ico">🎥</div><h3>Live-Webinare</h3><p>Interaktive Sessions mit Chat und exklusiven Angeboten.</p></div>
        <div class="gp-feat"><div class="ico">📅</div><h3>ContentFlow</h3><p>KI-generierte Content-Ideen und automatischer Kalender.</p></div>
        <div class="gp-feat"><div class="ico">🎯</div><h3>SmartCRM</h3><p>Leads verfolgen von der ersten Berührung bis zum Abschluss.</p></div>
      </div>

      <!-- BOTTOM CTA -->
      <div class="gp-bottom">
        <h2>Bereit, dein Business aufs nächste Level zu bringen?</h2>
        <p>Starte jetzt kostenlos — keine Kreditkarte, kein Risiko.</p>
        <a href="/register" data-link class="gp-reg-btn" style="background:#fff;color:var(--gp);">Kostenlos registrieren</a>
        <div class="gp-bottom-sub">Double Opt-In • DSGVO-konform • Jederzeit kündbar</div>
      </div>
    </div>

    <!-- FOOTER -->
    <div class="gp-footer">
      <div>
        <a href="/login" data-link>Anmelden</a>·
        <a href="/register" data-link>Registrieren</a>·
        <a href="/p/impressum" data-link>Impressum</a>·
        <a href="/p/datenschutz" data-link>Datenschutz</a>·
        <a href="/p/agb" data-link>AGB</a>
      </div>
      <div class="gp-footer-copy">© ${new Date().getFullYear()} glulando — KI-gestützte Business-Community</div>
    </div>

    <!-- STICKY MOBILE CTA -->
    <div class="gp-sticky" id="gp-sticky">
      <a href="/register" data-link>🚀 Kostenlos starten</a>
    </div>

    </div>`;

    // === CHAT LOGIC ===
    const msgs = document.getElementById('gp-msgs');
    const input = document.getElementById('gp-input');
    const sendBtn = document.getElementById('gp-send');
    const typing = document.getElementById('gp-typing');
    const hint = document.getElementById('gp-hint');
    const overlay = document.getElementById('gp-cta-overlay');
    const suggestions = document.getElementById('gp-suggestions');

    async function sendMessage(text) {
        if (!text?.trim() || msgCount >= MAX_FREE + 1) return;
        msgCount++;
        input.value = '';
        input.disabled = true;
        sendBtn.disabled = true;
        suggestions.style.display = 'none';

        // User bubble
        msgs.innerHTML += `<div class="gp-msg gp-msg-r"><div class="gp-bubble gp-bubble-user">${escHtml(text)}</div></div>`;
        msgs.scrollTop = msgs.scrollHeight;

        // Remaining counter
        const remaining = MAX_FREE - msgCount;
        if (remaining > 0) {
            hint.innerHTML = `💬 Noch <strong>${remaining}</strong> kostenlose Nachricht${remaining > 1 ? 'en' : ''}`;
        } else if (remaining === 0) {
            hint.innerHTML = `⚡ <strong>Letzte kostenlose Nachricht!</strong> Danach → kostenlose Registrierung`;
        }

        // Typing indicator
        typing.classList.add('show');
        const delay = 1200 + Math.random() * 800;
        await new Promise(r => setTimeout(r, delay));
        typing.classList.remove('show');

        if (msgCount > MAX_FREE) {
            // Limit reached — show overlay
            overlay.classList.add('show');
            hint.innerHTML = `🔒 Limit erreicht — <a href="/register" data-link style="color:var(--gp);font-weight:600;">kostenlos registrieren</a> für unbegrenzten Zugang`;
            return;
        }

        // AI response
        const response = findResponse(text);
        msgs.innerHTML += `<div class="gp-msg"><div class="gp-avatar">🤖</div><div class="gp-bubble gp-bubble-ai">${simpleMarkdown(response)}</div></div>`;
        msgs.scrollTop = msgs.scrollHeight;

        input.disabled = false;
        sendBtn.disabled = false;
        input.focus();

        // After 2nd message, add soft CTA
        if (msgCount === 2) {
            setTimeout(() => {
                msgs.innerHTML += `<div class="gp-msg"><div class="gp-avatar">🤖</div><div class="gp-bubble gp-bubble-ai" style="background:#EFF6FF;border-color:#BFDBFE;border-left:3px solid var(--gp);">💡 <strong>Tipp:</strong> Nach der kostenlosen Registrierung kann ich dir personalisierte Aktionspläne erstellen, deinen Fortschritt tracken und noch viel mehr. <a href="/register" data-link style="color:var(--gp);font-weight:600;">Jetzt kostenlos starten →</a></div></div>`;
                msgs.scrollTop = msgs.scrollHeight;
            }, 1500);
        }

        // After 3rd (last) message, final nudge
        if (msgCount === MAX_FREE) {
            setTimeout(() => {
                overlay.classList.add('show');
            }, 2000);
        }
    }

    sendBtn.addEventListener('click', () => sendMessage(input.value.trim()));
    input.addEventListener('keydown', e => { if (e.key === 'Enter') sendMessage(input.value.trim()); });

    // Suggestion buttons
    suggestions.addEventListener('click', e => {
        const btn = e.target.closest('.gp-sug');
        if (btn) sendMessage(btn.dataset.q);
    });

    // Sticky CTA visibility
    const stickyEl = document.getElementById('gp-sticky');
    if (stickyEl) {
        let ticking = false;
        window.addEventListener('scroll', () => {
            if (ticking) return;
            ticking = true;
            requestAnimationFrame(() => {
                stickyEl.style.display = window.scrollY > 400 ? 'block' : 'none';
                ticking = false;
            });
        }, { passive: true });
    }

    function escHtml(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

}, { auth: false });

})();
