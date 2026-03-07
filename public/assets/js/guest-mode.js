/**
 * glulando — Guest Preview v3.1 (Conversion-Optimized)
 * Erkennt Subdomain vs Hauptdomain → unterschiedliche CTAs
 * Interaktiver KI-Coach Demo (3 Nachrichten)
 */
(function () {

// Subdomain-Erkennung
const host = location.hostname;
const parts = host.split('.');
const isSubdomain = host.endsWith('.glulando.de') && !['www','app','api'].includes(parts[0]);
const tenantSlug = isSubdomain ? parts[0] : null;

// CTA-Config je nach Kontext
const CTA = isSubdomain
    ? { href: '/register', label: 'Kostenlos beitreten', labelShort: 'Beitreten', icon: '👥', overlayTitle: 'Werde Teil der Community!', overlayText: 'Registriere dich kostenlos und erhalte vollen Zugang zum KI-Coach, Kurse und Community.' }
    : { href: '/signup', label: 'Eigene Community starten', labelShort: 'Starten', icon: '🚀', overlayTitle: 'Starte deine eigene KI-Community!', overlayText: 'Erstelle in 2 Minuten deine eigene White-Label Community mit KI-Coach, Kursen und Mitgliederbereic.' };

// Demo-Antworten
const RESPONSES = [
    { keys: ['instagram','insta','social','reichweite','follower'], answer: 'Super Thema! Hier sind 3 bewährte Strategien:\n\n**1)** Story-Polls für Engagement — steigert die Interaktion um bis zu 40%\n**2)** Carousel-Posts mit konkretem Mehrwert — werden 3x häufiger geteilt\n**3)** Reels mit Hook in den ersten 2 Sekunden\n\nSoll ich dir einen konkreten Content-Plan für 7 Tage erstellen?' },
    { keys: ['funnel','lead','leads','kunden','kundengewinnung'], answer: 'Lead-Generierung ist der Schlüssel! Meine Empfehlung:\n\n**1)** Erstelle ein kostenloses PDF/Checkliste als Lead-Magnet\n**2)** Baue eine simple Landing Page mit Opt-in\n**3)** Schalte gezielte Ads auf deine Zielgruppe\n\nManche starten schon in Woche 1 mit ersten Leads. Soll ich dir eine Funnel-Struktur entwerfen?' },
    { keys: ['kurs','online-kurs','videokurs','coaching','programm'], answer: 'Online-Kurse sind eine geniale Einnahmequelle! So würde ich vorgehen:\n\n**1)** Definiere ein klares Ergebnis (Was kann der Teilnehmer danach?)\n**2)** Strukturiere 5-7 Module à 3-5 Lektionen\n**3)** Starte mit einer Beta-Runde zum reduzierten Preis\n\nIch kann dir die komplette Kursstruktur mit Lektionstiteln generieren — direkt hier.' },
    { keys: ['geld','verdien','umsatz','einkommen','monetar','preis'], answer: 'Hier mein Framework:\n\n**1)** Kostenlose Inhalte → Vertrauen aufbauen\n**2)** Niedrigpreis-Produkt (€27-97) → erste Käufer\n**3)** Premium-Angebot (€497+) → Hauptumsatz\n\nMit dieser Leiter steigern meine Klienten ihren Umsatz im Schnitt um 3x innerhalb von 90 Tagen.' },
    { keys: ['content','beitrag','post','schreib','text','blog'], answer: 'Content leicht gemacht! Meine 3-Säulen-Methode:\n\n**Säule 1:** Expertise zeigen (Tipps, How-Tos)\n**Säule 2:** Persönlichkeit (Behind the Scenes, Learnings)\n**Säule 3:** Social Proof (Ergebnisse, Testimonials)\n\nIch kann dir einen Content-Kalender mit 30 Tagen Ideen generieren!' },
    { keys: ['webinar','live','workshop'], answer: 'Webinare sind der stärkste Conversion-Kanal! Meine Struktur:\n\n**Min 0-5:** Hook + Versprechen\n**Min 5-25:** 3 Kern-Learnings\n**Min 25-35:** Dein Angebot\n**Min 35-45:** Q&A + Urgency\n\nHier kannst du Webinare mit KI-Unterstützung erstellen — inklusive Nachfass-Sequenz.' },
    { keys: ['hilf','start','anfang','beginn','wo','wie','was soll'], answer: 'Willkommen! Deine Roadmap:\n\n**Woche 1:** Positionierung & Zielgruppe definieren\n**Woche 2:** Lead-Magnet + Landing Page\n**Woche 3:** Ersten Content veröffentlichen\n**Woche 4:** Erstes Angebot launchen\n\nIch begleite dich bei jedem Schritt — personalisiert auf dein Business.' },
];
const FALLBACKS = [
    'Spannende Frage! In der Vollversion kann ich dir eine detaillierte Strategie mit konkreten Schritten erstellen — maßgeschneidert auf dein Business.',
    'Das ist ein wichtiges Thema! Ich würde gerne tiefer einsteigen und dir einen personalisierten Aktionsplan erstellen.',
    'Gute Überlegung! Mit der richtigen Strategie ist da enormes Potenzial. Ich kann dir einen konkreten Plan erstellen.',
];
function findResponse(msg) {
    const l = msg.toLowerCase();
    for (const r of RESPONSES) { if (r.keys.some(k => l.includes(k))) return r.answer; }
    return FALLBACKS[Math.floor(Math.random() * FALLBACKS.length)];
}
function md(t) { return t.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>'); }
function esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

Router.add('/guest', async (_, el) => {
    const color = '#1E40AF';
    let msgCount = 0;
    const MAX_FREE = 3;

    // Versuche Tenant-Branding zu laden
    let brandName = isSubdomain ? tenantSlug : 'glulando';
    let brandDesc = '';
    if (isSubdomain) {
        try {
            const r = await fetch((window.__GLULANDO__?.apiBase || '/api/v1') + '/platform/info');
            if (r.ok) { const d = await r.json(); brandName = d.data?.webapp_name || brandName; brandDesc = d.data?.description || ''; }
        } catch {}
    }

    el.innerHTML = `
    <div id="gp" style="--gp:${color};">
    <style>
      #gp{font-family:'Inter',-apple-system,sans-serif;background:#f8fafc;min-height:100vh;color:#1e293b}
      .gp-hero{background:linear-gradient(135deg,var(--gp),#3B82F6 60%,#8B5CF6);color:#fff;padding:48px 20px 36px;text-align:center;position:relative}
      .gp-hero::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 25% 30%,rgba(255,255,255,.1),transparent 60%)}
      .gp-hero *{position:relative}
      .gp-hero h1{font-size:clamp(22px,5vw,34px);font-weight:800;margin:0 0 8px;letter-spacing:-.5px}
      .gp-hero p{opacity:.88;font-size:clamp(14px,2.5vw,16px);margin:0 auto 20px;max-width:480px;line-height:1.5}
      .gp-logo{font-size:20px;font-weight:800;margin-bottom:10px;letter-spacing:-.5px}
      .gp-logo span{opacity:.6}
      .gp-trust{display:flex;gap:20px;justify-content:center;flex-wrap:wrap;margin-top:16px;font-size:13px;opacity:.8}

      .gp-main{max-width:800px;margin:0 auto;padding:0 16px}
      .gp-chat-section{margin:-20px 0 0;position:relative;z-index:2}
      .gp-chat-card{background:#fff;border-radius:16px;box-shadow:0 8px 32px rgba(0,0,0,.1);overflow:hidden;position:relative}
      .gp-chat-header{padding:12px 16px;background:linear-gradient(90deg,#059669,#10B981);color:#fff;display:flex;align-items:center;gap:10px;font-weight:600;font-size:14px}
      .gp-chat-header .dot{width:8px;height:8px;border-radius:50%;background:#4ADE80;animation:gpP 2s infinite}
      .gp-msgs{padding:14px;min-height:180px;max-height:360px;overflow-y:auto;display:flex;flex-direction:column;gap:10px}
      .gp-msg{display:flex;gap:8px;animation:gpS .3s ease both}
      .gp-msg-r{justify-content:flex-end}
      .gp-av{width:30px;height:30px;border-radius:50%;background:#059669;color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;flex-shrink:0}
      .gp-b{padding:10px 14px;border-radius:14px;font-size:14px;line-height:1.5;max-width:82%}
      .gp-b-ai{background:#F0FDF4;border:1px solid #BBF7D0;border-bottom-left-radius:4px}
      .gp-b-u{background:var(--gp);color:#fff;border-bottom-right-radius:4px}
      .gp-typing{margin:0 14px 8px;padding:10px 14px;background:#F0FDF4;border:1px solid #BBF7D0;border-radius:14px;border-bottom-left-radius:4px;font-size:13px;color:#6B7280;display:none}
      .gp-typing.show{display:block}
      .gp-input-bar{padding:10px 14px;border-top:1px solid #E5E7EB;display:flex;gap:8px;background:#FAFBFC}
      .gp-inp{flex:1;border:1px solid #D1D5DB;border-radius:10px;padding:10px 14px;font-size:14px;font-family:inherit;outline:none;transition:border .15s}
      .gp-inp:focus{border-color:var(--gp);box-shadow:0 0 0 3px rgba(30,64,175,.1)}
      .gp-snd{width:38px;height:38px;border-radius:10px;background:var(--gp);color:#fff;border:none;cursor:pointer;font-size:15px;display:flex;align-items:center;justify-content:center;transition:transform .1s}
      .gp-snd:hover{transform:scale(1.05)}
      .gp-snd:disabled{opacity:.5;cursor:default;transform:none}
      .gp-hint{padding:6px 14px;font-size:12px;color:#9CA3AF;text-align:center;background:#FAFBFC;border-top:1px solid #F3F4F6}
      .gp-hint strong{color:var(--gp)}
      .gp-sugs{padding:0 14px 10px;display:flex;gap:6px;flex-wrap:wrap}
      .gp-sg{font-size:12px;padding:6px 12px;border-radius:20px;border:1px solid #D1D5DB;background:#fff;cursor:pointer;transition:all .15s;color:#374151}
      .gp-sg:hover{border-color:var(--gp);color:var(--gp);background:#EFF6FF}

      .gp-overlay{display:none;position:absolute;inset:0;background:rgba(255,255,255,.96);backdrop-filter:blur(4px);z-index:10;flex-direction:column;align-items:center;justify-content:center;padding:32px;text-align:center;border-radius:16px}
      .gp-overlay.show{display:flex}
      .gp-overlay h3{font-size:20px;font-weight:800;margin:0 0 8px}
      .gp-overlay p{color:#6B7280;font-size:14px;margin:0 0 20px;max-width:340px}
      .gp-rbtn{background:var(--gp);color:#fff;padding:14px 32px;border-radius:10px;font-weight:700;font-size:15px;border:none;cursor:pointer;text-decoration:none;display:inline-block;transition:transform .15s,box-shadow .15s}
      .gp-rbtn:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(30,64,175,.25)}
      .gp-rbtn-w{background:#fff;color:var(--gp);border:2px solid var(--gp)}

      .gp-dual-cta{display:flex;gap:12px;flex-wrap:wrap;justify-content:center;margin-top:20px}

      .gp-features{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:12px;margin:28px 0}
      .gp-feat{background:#fff;border:1px solid #E5E7EB;border-radius:12px;padding:18px;transition:transform .2s,box-shadow .2s}
      .gp-feat:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.06)}
      .gp-feat .ico{font-size:26px;margin-bottom:6px}
      .gp-feat h3{font-size:14px;font-weight:700;margin:0 0 3px}
      .gp-feat p{font-size:12px;color:#6B7280;margin:0;line-height:1.4}

      .gp-social{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:20px 0}
      .gp-sc{text-align:center;padding:14px 8px;background:#fff;border:1px solid #E5E7EB;border-radius:12px}
      .gp-sc-n{font-size:22px;font-weight:800;color:var(--gp)}
      .gp-sc-l{font-size:11px;color:#9CA3AF;margin-top:2px}

      .gp-bottom{background:linear-gradient(135deg,var(--gp),#3B82F6);border-radius:16px;padding:32px 24px;text-align:center;color:#fff;margin:28px 0}
      .gp-bottom h2{font-size:20px;font-weight:800;margin:0 0 6px}
      .gp-bottom p{opacity:.85;margin:0 0 18px;font-size:14px}

      .gp-footer{text-align:center;padding:20px 16px;font-size:13px;color:#9CA3AF;border-top:1px solid #E5E7EB}
      .gp-footer a{color:#6B7280;text-decoration:none;margin:0 6px}
      .gp-footer a:hover{color:var(--gp);text-decoration:underline}
      .gp-footer-copy{margin-top:6px;font-size:11px}

      .gp-sticky{display:none;position:fixed;bottom:0;left:0;right:0;background:#fff;border-top:1px solid #E5E7EB;padding:10px 16px;z-index:50;box-shadow:0 -4px 16px rgba(0,0,0,.06)}
      .gp-sticky a{display:block;background:var(--gp);color:#fff;text-align:center;padding:12px;border-radius:10px;font-weight:700;font-size:15px;text-decoration:none}

      @keyframes gpS{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
      @keyframes gpP{0%,100%{opacity:1}50%{opacity:.5}}
      @media(max-width:640px){.gp-features{grid-template-columns:1fr}.gp-sticky{display:block}.gp-msgs{min-height:160px;max-height:280px}.gp-dual-cta{flex-direction:column;gap:8px}.gp-dual-cta a{width:100%;text-align:center}}
      body.dark #gp{background:#0F172A;color:#E2E8F0}
      body.dark .gp-chat-card{background:#1E293B;box-shadow:0 8px 32px rgba(0,0,0,.3)}
      body.dark .gp-b-ai{background:#064E3B;border-color:#065F46;color:#D1FAE5}
      body.dark .gp-input-bar,.gp-hint{background:#1E293B}
      body.dark .gp-inp{background:#0F172A;border-color:#334155;color:#E2E8F0}
      body.dark .gp-feat,.gp-sc{background:#1E293B;border-color:#334155}
      body.dark .gp-sg{background:#1E293B;border-color:#334155;color:#94A3B8}
      body.dark .gp-footer{border-color:#334155}
      body.dark .gp-overlay{background:rgba(15,23,42,.96)}
      body.dark .gp-overlay p{color:#94A3B8}
      body.dark .gp-typing{background:#064E3B;border-color:#065F46;color:#6EE7B7}
    </style>

    <!-- HERO -->
    <div class="gp-hero">
      <div class="gp-logo">${isSubdomain ? esc(brandName) : '<span>glu</span>lando'}</div>
      <h1>${isSubdomain ? 'Teste den KI-Coach kostenlos' : 'Deine eigene KI-Business-Community'}</h1>
      <p>${isSubdomain
          ? (brandDesc || 'Stell eine Frage zu deinem Business — erlebe, wie KI-Coaching funktioniert.')
          : 'Erstelle deine White-Label Community mit KI-Coach, Videokursen und Mitgliederbereich. In 2 Minuten live.'
      }</p>
      ${!isSubdomain ? `
      <div class="gp-dual-cta">
        <a href="/signup" data-link class="gp-rbtn">🚀 Eigene Community starten</a>
        <a href="/register" data-link class="gp-rbtn gp-rbtn-w" style="background:rgba(255,255,255,.15);color:#fff;border-color:rgba(255,255,255,.3);">👤 Als Member beitreten</a>
      </div>` : ''}
      <div class="gp-trust">
        <span>✅ Kostenlos testen</span>
        <span>🔒 DSGVO-konform</span>
        <span>⚡ Sofort loslegen</span>
      </div>
    </div>

    <!-- CHAT -->
    <div class="gp-main">
      <div class="gp-chat-section">
        <div class="gp-chat-card">
          <div class="gp-chat-header">
            <div class="dot"></div>
            <span>🤖 KI Business Coach — Online</span>
          </div>
          <div class="gp-msgs" id="gp-msgs">
            <div class="gp-msg"><div class="gp-av">🤖</div><div class="gp-b gp-b-ai">
              Hey! 👋 Ich bin dein KI Business Coach. Stell mir eine Frage — ich gebe dir sofort eine Strategie. <strong>Du hast ${MAX_FREE} kostenlose Nachrichten.</strong>
            </div></div>
          </div>
          <div id="gp-typing" class="gp-typing"><span>●●● </span>KI-Coach denkt nach...</div>
          <div class="gp-sugs" id="gp-sugs">
            <button class="gp-sg" data-q="Wie gewinne ich Kunden über Instagram?">📱 Instagram</button>
            <button class="gp-sg" data-q="Wie erstelle ich einen Online-Kurs?">📚 Online-Kurs</button>
            <button class="gp-sg" data-q="Wie baue ich einen Lead-Funnel?">🎯 Funnel</button>
            <button class="gp-sg" data-q="Wie kann ich online Geld verdienen?">💰 Online verdienen</button>
          </div>
          <div class="gp-input-bar">
            <input class="gp-inp" id="gp-inp" placeholder="Stell deine Business-Frage..." autocomplete="off" maxlength="300">
            <button class="gp-snd" id="gp-snd" title="Senden">➤</button>
          </div>
          <div class="gp-hint" id="gp-hint">💬 Noch <strong>${MAX_FREE}</strong> kostenlose Nachrichten</div>

          <div class="gp-overlay" id="gp-ov">
            <div style="font-size:48px;margin-bottom:16px;">${CTA.icon}</div>
            <h3>${CTA.overlayTitle}</h3>
            <p>${CTA.overlayText}</p>
            ${isSubdomain
              ? `<a href="${CTA.href}" data-link class="gp-rbtn">${CTA.label}</a>`
              : `<div class="gp-dual-cta">
                   <a href="/signup" data-link class="gp-rbtn">🚀 Eigene Community starten</a>
                   <a href="/register" data-link class="gp-rbtn gp-rbtn-w">👤 Als Member beitreten</a>
                 </div>`
            }
            <div style="margin-top:12px;font-size:12px;color:#9CA3AF;">Double Opt-In • DSGVO-konform • Keine Kreditkarte</div>
          </div>
        </div>
      </div>

      <!-- SOCIAL PROOF -->
      <div class="gp-social">
        <div class="gp-sc"><div class="gp-sc-n">24/7</div><div class="gp-sc-l">KI-Coaching</div></div>
        <div class="gp-sc"><div class="gp-sc-n">${isSubdomain ? '∞' : '500+'}</div><div class="gp-sc-l">${isSubdomain ? 'Möglichkeiten' : 'Communities'}</div></div>
        <div class="gp-sc"><div class="gp-sc-n">98%</div><div class="gp-sc-l">Zufriedenheit</div></div>
      </div>

      <!-- FEATURES -->
      <h2 style="font-size:18px;font-weight:800;margin:0 0 4px;">${isSubdomain ? 'Was dich nach der Anmeldung erwartet' : 'Was deine Community bietet'}</h2>
      <p style="font-size:13px;color:#6B7280;margin:0 0 12px;">${isSubdomain ? 'Alles was du brauchst — an einem Ort.' : 'White-Label. Dein Branding. Deine Kunden.'}</p>
      <div class="gp-features">
        <div class="gp-feat"><div class="ico">🤖</div><h3>KI Business Coach</h3><p>${isSubdomain ? 'Persönliche Beratung 24/7' : 'Dein Coach berät deine Mitglieder automatisch'}</p></div>
        <div class="gp-feat"><div class="ico">📚</div><h3>Video-Kurse</h3><p>${isSubdomain ? 'Strukturierte Lernpfade mit KI-Assistent' : 'Erstelle Kurse mit KI-generiertem Content'}</p></div>
        <div class="gp-feat"><div class="ico">👥</div><h3>Community</h3><p>${isSubdomain ? 'Austausch mit Gleichgesinnten' : 'Feed, Posts, Likes — wie ein eigenes Netzwerk'}</p></div>
        <div class="gp-feat"><div class="ico">🎥</div><h3>Live-Webinare</h3><p>${isSubdomain ? 'Interaktive Sessions mit Chat' : 'Webinare mit KI-Begleitung und Verkaufs-CTAs'}</p></div>
        <div class="gp-feat"><div class="ico">📅</div><h3>ContentFlow</h3><p>${isSubdomain ? 'KI-Content-Ideen und Kalender' : 'Plane Content für deine Mitglieder mit KI'}</p></div>
        <div class="gp-feat"><div class="ico">💳</div><h3>${isSubdomain ? 'Credits' : 'Monetarisierung'}</h3><p>${isSubdomain ? 'KI-Features mit Credits nutzen' : 'Credits, Stripe, Digistore24 — automatisch'}</p></div>
      </div>

      <!-- BOTTOM CTA -->
      <div class="gp-bottom">
        <h2>${isSubdomain ? 'Bereit loszulegen?' : 'Starte jetzt deine eigene Community'}</h2>
        <p>${isSubdomain ? 'Registriere dich kostenlos — keine Kreditkarte nötig.' : 'White-Label, KI-Coach, Kurse, Community — alles inklusive.'}</p>
        ${isSubdomain
          ? `<a href="${CTA.href}" data-link class="gp-rbtn" style="background:#fff;color:var(--gp);">${CTA.label}</a>`
          : `<div class="gp-dual-cta">
               <a href="/signup" data-link class="gp-rbtn" style="background:#fff;color:var(--gp);">🚀 Community erstellen</a>
               <a href="/register" data-link class="gp-rbtn gp-rbtn-w" style="border-color:rgba(255,255,255,.4);color:#fff;">👤 Als Member beitreten</a>
             </div>`
        }
        <div style="margin-top:10px;font-size:12px;opacity:.6;">Double Opt-In • DSGVO-konform • Jederzeit kündbar</div>
      </div>
    </div>

    <!-- FOOTER -->
    <div class="gp-footer">
      <div>
        <a href="/login" data-link>Anmelden</a>·
        ${!isSubdomain ? '<a href="/signup" data-link>Community erstellen</a>·' : ''}
        <a href="/register" data-link>${isSubdomain ? 'Registrieren' : 'Member werden'}</a>·
        <a href="/p/impressum" data-link>Impressum</a>·
        <a href="/p/datenschutz" data-link>Datenschutz</a>·
        <a href="/p/agb" data-link>AGB</a>
      </div>
      <div class="gp-footer-copy">© ${new Date().getFullYear()} glulando — KI-gestützte Business-Community</div>
    </div>

    <!-- STICKY MOBILE CTA -->
    <div class="gp-sticky" id="gp-sticky"><a href="${CTA.href}" data-link>${CTA.icon} ${CTA.label}</a></div>

    </div>`;

    // === CHAT LOGIC ===
    const msgs = document.getElementById('gp-msgs');
    const input = document.getElementById('gp-inp');
    const sendBtn = document.getElementById('gp-snd');
    const typing = document.getElementById('gp-typing');
    const hint = document.getElementById('gp-hint');
    const overlay = document.getElementById('gp-ov');
    const sugs = document.getElementById('gp-sugs');

    async function send(text) {
        if (!text?.trim() || msgCount >= MAX_FREE + 1) return;
        msgCount++;
        input.value = '';
        input.disabled = true;
        sendBtn.disabled = true;
        sugs.style.display = 'none';

        msgs.innerHTML += `<div class="gp-msg gp-msg-r"><div class="gp-b gp-b-u">${esc(text)}</div></div>`;
        msgs.scrollTop = msgs.scrollHeight;

        const rem = MAX_FREE - msgCount;
        if (rem > 0) hint.innerHTML = `💬 Noch <strong>${rem}</strong> kostenlose Nachricht${rem > 1 ? 'en' : ''}`;
        else if (rem === 0) hint.innerHTML = `⚡ <strong>Letzte Nachricht!</strong> Danach → kostenlose Registrierung`;

        typing.classList.add('show');
        await new Promise(r => setTimeout(r, 1200 + Math.random() * 800));
        typing.classList.remove('show');

        if (msgCount > MAX_FREE) { overlay.classList.add('show'); hint.innerHTML = `🔒 <a href="${CTA.href}" data-link style="color:var(--gp);font-weight:600;">${CTA.label}</a> für unbegrenzten Zugang`; return; }

        const resp = findResponse(text);
        msgs.innerHTML += `<div class="gp-msg"><div class="gp-av">🤖</div><div class="gp-b gp-b-ai">${md(resp)}</div></div>`;
        msgs.scrollTop = msgs.scrollHeight;
        input.disabled = false; sendBtn.disabled = false; input.focus();

        if (msgCount === 2) {
            setTimeout(() => {
                msgs.innerHTML += `<div class="gp-msg"><div class="gp-av">🤖</div><div class="gp-b gp-b-ai" style="background:#EFF6FF;border-color:#BFDBFE;border-left:3px solid var(--gp);">💡 <strong>Tipp:</strong> Nach der Registrierung kann ich personalisierte Pläne erstellen und deinen Fortschritt tracken. <a href="${CTA.href}" data-link style="color:var(--gp);font-weight:600;">${CTA.labelShort} →</a></div></div>`;
                msgs.scrollTop = msgs.scrollHeight;
            }, 1500);
        }
        if (msgCount === MAX_FREE) { setTimeout(() => overlay.classList.add('show'), 2000); }
    }

    sendBtn.addEventListener('click', () => send(input.value.trim()));
    input.addEventListener('keydown', e => { if (e.key === 'Enter') send(input.value.trim()); });
    sugs.addEventListener('click', e => { const b = e.target.closest('.gp-sg'); if (b) send(b.dataset.q); });

    const sticky = document.getElementById('gp-sticky');
    if (sticky) {
        let t = false;
        window.addEventListener('scroll', () => { if (t) return; t = true; requestAnimationFrame(() => { sticky.style.display = scrollY > 400 ? 'block' : 'none'; t = false; }); }, { passive: true });
    }

}, { auth: false });

})();
