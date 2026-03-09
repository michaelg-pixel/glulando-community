/**
 * glulando — Guest Preview v4.0 (Echte KI-API)
 * v4.0: Echter KI-Chat über /api/v1/agent/chat (3 Nachrichten)
 * - Guest-Token via /api/v1/auth/guest
 * - Echte AI-Antworten statt Keyword-Matching
 * - Limit 3 Nachrichten, dann CTA-Overlay
 */
(function () {

const host = location.hostname;
const parts = host.split('.');
const isSub = host.endsWith('.glulando.de') && !['www','app','api'].includes(parts[0]);
const tenant = isSub ? parts[0] : null;
const API = window.__GLULANDO__?.apiBase || '/api/v1';
const CTA = isSub
    ? { href:'/register', label:'Kostenlos beitreten', short:'Beitreten', icon:'👥', oTitle:'Werde Teil der Community!', oText:'Registriere dich kostenlos und erhalte vollen Zugang zum KI-Coach, Videokursen, Community und allen Tools.' }
    : { href:'/signup', label:'Eigene Community starten', short:'Starten', icon:'🚀', oTitle:'Starte deine eigene KI-Community!', oText:'White-Label Community mit KI-Coach, Videokursen und Mitgliederbereich — in 2 Minuten live.' };

const MAX = 3;
const STORAGE_KEY = 'gl_guest_msgs_' + (tenant || 'main');
function getUsed(){ try{return parseInt(localStorage.getItem(STORAGE_KEY))||0;}catch{return 0;} }
function setUsed(n){ try{localStorage.setItem(STORAGE_KEY, n);}catch{} }
function esc(s){const d=document.createElement('div');d.textContent=s;return d.innerHTML;}
function md(t){return t.replace(/\*\*(.*?)\*\*/g,'<strong>$1</strong>').replace(/\n/g,'<br>');}

// Guest-Token Management
let guestToken = null;
async function getGuestToken() {
    if (guestToken) return guestToken;
    try {
        const r = await fetch(API + '/auth/guest', { method: 'POST', headers: { 'Content-Type': 'application/json' } });
        if (!r.ok) return null;
        const d = await r.json();
        guestToken = d.data?.access_token || null;
        return guestToken;
    } catch { return null; }
}

async function sendToAI(message) {
    const token = await getGuestToken();
    if (!token) return 'Verbindung zum KI-Coach konnte nicht hergestellt werden. Bitte versuche es erneut.';
    try {
        const r = await fetch(API + '/agent/chat', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
            body: JSON.stringify({ message, agent: 'coach' })
        });
        if (r.status === 402) return 'Du hast alle kostenlosen Nachrichten verbraucht. Registriere dich für unbegrenzten Zugang! 🚀';
        if (!r.ok) return 'Der KI-Coach ist gerade nicht erreichbar. Bitte versuche es gleich nochmal.';
        const d = await r.json();
        return d.data?.message || 'Antwort konnte nicht geladen werden.';
    } catch { return 'Verbindungsfehler. Bitte prüfe deine Internetverbindung.'; }
}

Router.add('/guest', async (_, el) => {
    const c = '#1E40AF';
    let used = getUsed();

    let bName = isSub ? tenant : 'glulando';
    let bDesc = '';
    if (isSub) { try { const r = await fetch(API+'/platform/info'); if(r.ok){const d=await r.json();bName=d.data?.webapp_name||bName;bDesc=d.data?.description||'';} } catch{} }

    const memberBenefits = `
        <div class="gp-ben">
          <div class="gp-ben-item"><div class="gp-ben-ico">🤖</div><div><h3>KI Business Coach — 24/7 verfügbar</h3><p>Dein persönlicher Berater, der deine Ziele kennt und sofort konkrete Strategien liefert.</p></div></div>
          <div class="gp-ben-item"><div class="gp-ben-ico">📚</div><div><h3>Videokurse mit KI-Lernbegleitung</h3><p>Strukturierte Lernpfade mit immersivem Video-Player und KI-Assistent in Echtzeit.</p></div></div>
          <div class="gp-ben-item"><div class="gp-ben-ico">🎥</div><div><h3>Live-Webinare mit interaktivem Chat</h3><p>Nimm an Live-Sessions teil und erhalte exklusive Angebote.</p></div></div>
          <div class="gp-ben-item"><div class="gp-ben-ico">👥</div><div><h3>Community — Austausch auf Augenhöhe</h3><p>Vernetze dich mit Gleichgesinnten und bekomme ehrliches Feedback.</p></div></div>
          <div class="gp-ben-item"><div class="gp-ben-ico">📅</div><div><h3>ContentFlow — Nie wieder Content-Blockade</h3><p>Die KI generiert Content-Ideen und plant sie in deinen Kalender.</p></div></div>
          <div class="gp-ben-item"><div class="gp-ben-ico">💳</div><div><h3>Credits — KI-Power nach Bedarf</h3><p>Nutze KI-Funktionen mit einem flexiblen Credit-System.</p></div></div>
        </div>`;

    const adminBenefits = `
        <div class="gp-ben">
          <div class="gp-ben-item"><div class="gp-ben-ico">🚀</div><div><h3>In 2 Minuten live — White-Label Community</h3><p>Eigene Subdomain, eigenes Branding. Deine Kunden sehen nur deine Marke.</p></div></div>
          <div class="gp-ben-item"><div class="gp-ben-ico">🤖</div><div><h3>KI-Coach — dein digitaler Mitarbeiter</h3><p>Berät deine Mitglieder 24/7 in deinem Stil.</p></div></div>
          <div class="gp-ben-item"><div class="gp-ben-ico">📚</div><div><h3>Videokurse erstellen — mit KI in Stunden</h3><p>Kursstruktur, Lektionen, Voice-Over — alles KI-generiert.</p></div></div>
          <div class="gp-ben-item"><div class="gp-ben-ico">🎥</div><div><h3>Webinare & VSL-Funnels</h3><p>Komplettes Skript per KI, Minute-für-Minute-Ablauf inklusive.</p></div></div>
          <div class="gp-ben-item"><div class="gp-ben-ico">💰</div><div><h3>Monetarisierung — Stripe & Digistore24</h3><p>Credits, Abos, Einzelkäufe — alles automatisch.</p></div></div>
          <div class="gp-ben-item"><div class="gp-ben-ico">🔌</div><div><h3>RAG, API-Keys, Custom Tools</h3><p>Eigene Wissensdatenbanken und Custom Tools ohne Programmierkenntnisse.</p></div></div>
        </div>`;

    el.innerHTML = `
    <div id="gp" style="--gp:${c};">
    <style>
      #gp{font-family:'Inter',-apple-system,sans-serif;background:#f8fafc;min-height:100vh;color:#1e293b}
      .gp-hero{background:linear-gradient(135deg,var(--gp),#3B82F6 60%,#8B5CF6);color:#fff;padding:44px 20px 34px;text-align:center;position:relative}
      .gp-hero::before{content:'';position:absolute;inset:0;background:radial-gradient(circle at 25% 30%,rgba(255,255,255,.1),transparent 60%)}
      .gp-hero *{position:relative}
      .gp-hero h1{font-size:clamp(22px,5vw,32px);font-weight:800;margin:0 0 8px;letter-spacing:-.5px}
      .gp-hero p{opacity:.88;font-size:clamp(13px,2.5vw,16px);margin:0 auto 18px;max-width:500px;line-height:1.5}
      .gp-logo{font-size:20px;font-weight:800;margin-bottom:10px}
      .gp-logo span{opacity:.6}
      .gp-trust{display:flex;gap:18px;justify-content:center;flex-wrap:wrap;margin-top:14px;font-size:12px;opacity:.8}
      .gp-main{max-width:820px;margin:0 auto;padding:0 16px}
      @keyframes gpGlow{0%,100%{box-shadow:0 4px 14px rgba(30,64,175,.2)}50%{box-shadow:0 4px 24px rgba(30,64,175,.45)}}
      .gp-cta-pulse{animation:gpGlow 2.5s ease-in-out infinite}
      .gp-rbtn{background:var(--gp);color:#fff;padding:13px 28px;border-radius:10px;font-weight:700;font-size:15px;border:none;cursor:pointer;text-decoration:none;display:inline-block;transition:transform .15s}
      .gp-rbtn:hover{transform:translateY(-2px)}
      .gp-rbtn-w{background:rgba(255,255,255,.15);color:#fff;border:2px solid rgba(255,255,255,.3)}
      .gp-dual{display:flex;gap:12px;flex-wrap:wrap;justify-content:center;margin-top:18px}
      .gp-chat-section{margin:-18px 0 0;position:relative;z-index:2}
      .gp-cc{background:#fff;border-radius:16px;box-shadow:0 8px 32px rgba(0,0,0,.1);overflow:hidden;position:relative}
      .gp-ch{padding:12px 16px;background:linear-gradient(90deg,#059669,#10B981);color:#fff;display:flex;align-items:center;gap:10px;font-weight:600;font-size:14px}
      .gp-ch .dot{width:8px;height:8px;border-radius:50%;background:#4ADE80;animation:gpP 2s infinite}
      .gp-ms{padding:14px;min-height:170px;max-height:340px;overflow-y:auto;display:flex;flex-direction:column;gap:10px}
      .gp-m{display:flex;gap:8px;animation:gpS .3s ease both}
      .gp-mr{justify-content:flex-end}
      .gp-av{width:30px;height:30px;border-radius:50%;background:#059669;color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;flex-shrink:0}
      .gp-b{padding:10px 14px;border-radius:14px;font-size:13px;line-height:1.5;max-width:82%}
      .gp-ba{background:#F0FDF4;border:1px solid #BBF7D0;border-bottom-left-radius:4px}
      .gp-bu{background:var(--gp);color:#fff;border-bottom-right-radius:4px}
      .gp-ty{margin:0 14px 8px;padding:10px 14px;background:#F0FDF4;border:1px solid #BBF7D0;border-radius:14px;border-bottom-left-radius:4px;font-size:13px;color:#6B7280;display:none}
      .gp-ty.show{display:block}
      .gp-ib{padding:10px 14px;border-top:1px solid #E5E7EB;display:flex;gap:8px;background:#FAFBFC}
      .gp-in{flex:1;border:1px solid #D1D5DB;border-radius:10px;padding:10px 14px;font-size:14px;font-family:inherit;outline:none;transition:border .15s}
      .gp-in:focus{border-color:var(--gp);box-shadow:0 0 0 3px rgba(30,64,175,.1)}
      .gp-sn{width:38px;height:38px;border-radius:10px;background:var(--gp);color:#fff;border:none;cursor:pointer;font-size:15px;display:flex;align-items:center;justify-content:center}
      .gp-sn:disabled{opacity:.5;cursor:default}
      .gp-ht{padding:6px 14px;font-size:12px;color:#9CA3AF;text-align:center;background:#FAFBFC;border-top:1px solid #F3F4F6}
      .gp-ht strong{color:var(--gp)}
      .gp-sg{padding:0 14px 10px;display:flex;gap:6px;flex-wrap:wrap}
      .gp-s{font-size:12px;padding:6px 12px;border-radius:20px;border:1px solid #D1D5DB;background:#fff;cursor:pointer;transition:all .15s;color:#374151}
      .gp-s:hover{border-color:var(--gp);color:var(--gp);background:#EFF6FF}
      .gp-ov{display:none;position:absolute;inset:0;background:rgba(255,255,255,.96);backdrop-filter:blur(4px);z-index:10;flex-direction:column;align-items:center;justify-content:center;padding:28px;text-align:center;border-radius:16px}
      .gp-ov.show{display:flex}
      .gp-ov h3{font-size:20px;font-weight:800;margin:0 0 6px}
      .gp-ov p{color:#6B7280;font-size:14px;margin:0 0 18px;max-width:340px}
      .gp-sec{margin:36px 0}
      .gp-sec h2{font-size:20px;font-weight:800;margin:0 0 4px}
      .gp-sec>p{font-size:13px;color:#6B7280;margin:0 0 18px}
      .gp-ben{display:flex;flex-direction:column;gap:14px}
      .gp-ben-item{display:flex;gap:14px;background:#fff;border:1px solid #E5E7EB;border-radius:14px;padding:18px;transition:transform .2s,box-shadow .2s}
      .gp-ben-item:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.06)}
      .gp-ben-ico{font-size:28px;flex-shrink:0;width:44px;height:44px;display:flex;align-items:center;justify-content:center;background:#F0F9FF;border-radius:12px}
      .gp-ben-item h3{font-size:15px;font-weight:700;margin:0 0 4px;color:#111827}
      .gp-ben-item p{font-size:13px;color:#6B7280;margin:0;line-height:1.55}
      .gp-social{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:24px 0}
      .gp-sc{text-align:center;padding:14px 8px;background:#fff;border:1px solid #E5E7EB;border-radius:12px}
      .gp-sc-n{font-size:22px;font-weight:800;color:var(--gp)}
      .gp-sc-l{font-size:11px;color:#9CA3AF;margin-top:2px}
      .gp-bottom{background:linear-gradient(135deg,var(--gp),#3B82F6);border-radius:16px;padding:32px 24px;text-align:center;color:#fff;margin:32px 0}
      .gp-bottom h2{font-size:20px;font-weight:800;margin:0 0 6px}
      .gp-bottom p{opacity:.85;margin:0 0 18px;font-size:14px}
      .gp-footer{text-align:center;padding:20px 16px;font-size:13px;color:#9CA3AF;border-top:1px solid #E5E7EB}
      .gp-footer a{color:#6B7280;text-decoration:none;margin:0 6px}
      .gp-footer a:hover{color:var(--gp);text-decoration:underline}
      .gp-footer-copy{margin-top:6px;font-size:11px}
      @keyframes gpS{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
      @keyframes gpP{0%,100%{opacity:1}50%{opacity:.5}}
      @media(max-width:640px){.gp-dual{flex-direction:column;gap:8px}.gp-dual a{width:100%;text-align:center}.gp-ms{max-height:280px}}
      body.dark #gp{background:#0F172A;color:#E2E8F0}
      body.dark .gp-cc{background:#1E293B;box-shadow:0 8px 32px rgba(0,0,0,.3)}
      body.dark .gp-ba{background:#064E3B;border-color:#065F46;color:#D1FAE5}
      body.dark .gp-ib{background:#1E293B;border-color:#334155}
      body.dark .gp-in{background:#0F172A;border-color:#334155;color:#E2E8F0}
      body.dark .gp-ht{background:#1E293B;border-color:#334155;color:#64748B}
      body.dark .gp-ben-item{background:#1E293B;border-color:#334155}
      body.dark .gp-ben-item h3{color:#E2E8F0}
      body.dark .gp-ben-ico{background:#1E293B}
      body.dark .gp-sc{background:#1E293B;border-color:#334155}
      body.dark .gp-s{background:#1E293B;border-color:#334155;color:#94A3B8}
      body.dark .gp-footer{border-color:#334155}
      body.dark .gp-ov{background:rgba(15,23,42,.96)}
      body.dark .gp-ov p{color:#94A3B8}
      body.dark .gp-ty{background:#064E3B;border-color:#065F46;color:#6EE7B7}
    </style>

    <div class="gp-hero">
      <div class="gp-logo">${isSub ? esc(bName) : '<span>glu</span>lando'}</div>
      <h1>${isSub ? 'Teste den KI-Coach kostenlos' : 'Deine eigene KI-Business-Community'}</h1>
      <p>${isSub
          ? (bDesc || 'Stell eine Frage zu deinem Business — erlebe echtes KI-Coaching live.')
          : 'White-Label Community mit KI-Coach, Videokursen und Mitgliederbereich. In 2 Minuten live.'
      }</p>
      ${!isSub ? `<div class="gp-dual">
        <a href="/signup" data-link class="gp-rbtn gp-cta-pulse">🚀 Eigene Community starten</a>
        <a href="/register" data-link class="gp-rbtn gp-rbtn-w">👤 Als Member beitreten</a>
      </div>` : ''}
      <div class="gp-trust"><span>✅ Echte KI</span><span>🔒 DSGVO-konform</span><span>⚡ Sofort loslegen</span></div>
    </div>

    <div class="gp-main">
      <div class="gp-chat-section">
        <div class="gp-cc">
          <div class="gp-ch"><div class="dot"></div><span>🤖 KI Business Coach — Online</span></div>
          <div class="gp-ms" id="gp-ms">
            <div class="gp-m"><div class="gp-av">🤖</div><div class="gp-b gp-ba">
              ${used >= MAX
                ? 'Du hast alle kostenlosen Nachrichten verbraucht. Registriere dich kostenlos für unbegrenzten Zugang! 🚀'
                : `Hey! 👋 Ich bin dein KI Business Coach — eine <strong>echte KI</strong>, kein Chatbot mit fertigen Antworten. Stell mir eine Frage zu deinem Business — du hast <strong>${MAX - used} kostenlose Nachricht${MAX-used>1?'en':''}</strong>.`
              }
            </div></div>
          </div>
          <div id="gp-ty" class="gp-ty"><span>●●● </span>KI-Coach denkt nach...</div>
          ${used >= MAX ? '' : `
          <div class="gp-sg" id="gp-sg">
            <button class="gp-s" data-q="Wie gewinne ich meine ersten Kunden online?">🎯 Erste Kunden</button>
            <button class="gp-s" data-q="Wie erstelle ich einen profitablen Online-Kurs?">📚 Online-Kurs</button>
            <button class="gp-s" data-q="Wie baue ich einen Lead-Funnel auf?">🔄 Funnel</button>
            <button class="gp-s" data-q="Was ist die beste Strategie für mein Online-Business?">💡 Strategie</button>
          </div>`}
          <div class="gp-ib">
            <input class="gp-in" id="gp-in" placeholder="${used>=MAX?'Registriere dich für unbegrenzten Zugang...':'Stell deine Business-Frage...'}" autocomplete="off" maxlength="500" ${used>=MAX?'disabled':''}>
            <button class="gp-sn" id="gp-sn" ${used>=MAX?'disabled':''}>➤</button>
          </div>
          <div class="gp-ht" id="gp-ht">${used>=MAX
            ? `🔒 <a href="${CTA.href}" data-link style="color:var(--gp);font-weight:600;">${CTA.label}</a> für unbegrenzten Zugang`
            : `💬 Noch <strong>${MAX-used}</strong> kostenlose Nachricht${MAX-used>1?'en':''}`
          }</div>

          <div class="gp-ov ${used>=MAX?'show':''}" id="gp-ov">
            <div style="font-size:48px;margin-bottom:14px;">${CTA.icon}</div>
            <h3>${CTA.oTitle}</h3>
            <p>${CTA.oText}</p>
            ${isSub
              ? `<a href="${CTA.href}" data-link class="gp-rbtn gp-cta-pulse">${CTA.label}</a>`
              : `<div class="gp-dual">
                   <a href="/signup" data-link class="gp-rbtn gp-cta-pulse">🚀 Community starten</a>
                   <a href="/register" data-link class="gp-rbtn gp-rbtn-w" style="color:var(--gp);border-color:var(--gp);">👤 Member werden</a>
                 </div>`}
            <div style="margin-top:10px;font-size:12px;color:#9CA3AF;">Double Opt-In • DSGVO-konform • Keine Kreditkarte</div>
          </div>
        </div>
      </div>

      <div class="gp-social">
        <div class="gp-sc"><div class="gp-sc-n">24/7</div><div class="gp-sc-l">KI-Coaching</div></div>
        <div class="gp-sc"><div class="gp-sc-n">${isSub ? '∞' : '500+'}</div><div class="gp-sc-l">${isSub ? 'Möglichkeiten' : 'Communities'}</div></div>
        <div class="gp-sc"><div class="gp-sc-n">98%</div><div class="gp-sc-l">Zufriedenheit</div></div>
      </div>

      <div class="gp-sec">
        <h2>${isSub ? 'Was dich nach der Anmeldung erwartet' : 'Was deine Community alles kann'}</h2>
        <p>${isSub ? 'Alles was du für dein Business brauchst — an einem Ort.' : 'White-Label. Dein Branding. Maximale Zeitersparnis durch KI.'}</p>
        ${isSub ? memberBenefits : adminBenefits}
      </div>

      <div class="gp-bottom">
        <h2>${isSub ? 'Bereit loszulegen?' : 'Starte jetzt — in 2 Minuten live'}</h2>
        <p>${isSub ? 'Registriere dich kostenlos und erhalte sofort Zugang.' : 'Eigene Community, KI-Coach, Kurse, Webinare — alles inklusive.'}</p>
        ${isSub
          ? `<a href="${CTA.href}" data-link class="gp-rbtn gp-cta-pulse" style="background:#fff;color:var(--gp);">${CTA.label}</a>`
          : `<div class="gp-dual">
               <a href="/signup" data-link class="gp-rbtn gp-cta-pulse" style="background:#fff;color:var(--gp);">🚀 Community erstellen</a>
               <a href="/register" data-link class="gp-rbtn gp-rbtn-w" style="border-color:rgba(255,255,255,.4);color:#fff;">👤 Member werden</a>
             </div>`}
      </div>
    </div>

    <div class="gp-footer">
      <div>
        <a href="/login" data-link>Anmelden</a>·
        ${!isSub ? '<a href="/signup" data-link>Community erstellen</a>·' : ''}
        <a href="/register" data-link>${isSub ? 'Registrieren' : 'Member werden'}</a>·
        <a href="/p/impressum" data-link>Impressum</a>·
        <a href="/p/datenschutz" data-link>Datenschutz</a>·
        <a href="/p/agb" data-link>AGB</a>
      </div>
      <div class="gp-footer-copy">© ${new Date().getFullYear()} glulando — KI-gestützte Business-Community</div>
    </div>

    </div>`;

    if (used >= MAX) return;

    const msgs = document.getElementById('gp-ms');
    const input = document.getElementById('gp-in');
    const sendBtn = document.getElementById('gp-sn');
    const typing = document.getElementById('gp-ty');
    const hint = document.getElementById('gp-ht');
    const overlay = document.getElementById('gp-ov');
    const sugs = document.getElementById('gp-sg');

    async function send(text) {
        if (!text?.trim() || used >= MAX) return;
        used++;
        setUsed(used);
        input.value = '';
        input.disabled = true;
        sendBtn.disabled = true;
        if (sugs) sugs.style.display = 'none';

        msgs.innerHTML += `<div class="gp-m gp-mr"><div class="gp-b gp-bu">${esc(text)}</div></div>`;
        msgs.scrollTop = msgs.scrollHeight;

        const rem = MAX - used;
        if (rem > 0) hint.innerHTML = `💬 Noch <strong>${rem}</strong> kostenlose Nachricht${rem>1?'en':''}`;
        else hint.innerHTML = `⚡ <strong>Letzte Nachricht!</strong>`;

        typing.classList.add('show');

        // Echte KI-Antwort holen
        const resp = await sendToAI(text);

        typing.classList.remove('show');
        msgs.innerHTML += `<div class="gp-m"><div class="gp-av">🤖</div><div class="gp-b gp-ba">${md(resp)}</div></div>`;
        msgs.scrollTop = msgs.scrollHeight;

        if (used === 2) {
            setTimeout(() => {
                msgs.innerHTML += `<div class="gp-m"><div class="gp-av">🤖</div><div class="gp-b gp-ba" style="background:#EFF6FF;border-color:#BFDBFE;border-left:3px solid var(--gp);">💡 <strong>Tipp:</strong> Nach der Registrierung erstelle ich dir personalisierte Aktionspläne und tracke deinen Fortschritt. <a href="${CTA.href}" data-link style="color:var(--gp);font-weight:600;">${CTA.short} →</a></div></div>`;
                msgs.scrollTop = msgs.scrollHeight;
            }, 1500);
        }

        if (used >= MAX) {
            setTimeout(() => {
                overlay.classList.add('show');
                hint.innerHTML = `🔒 <a href="${CTA.href}" data-link style="color:var(--gp);font-weight:600;">${CTA.label}</a> für unbegrenzten Zugang`;
            }, 2000);
            return;
        }

        input.disabled = false; sendBtn.disabled = false; input.focus();
    }

    sendBtn.addEventListener('click', () => send(input.value.trim()));
    input.addEventListener('keydown', e => { if (e.key === 'Enter') send(input.value.trim()); });
    if (sugs) sugs.addEventListener('click', e => { const b = e.target.closest('.gp-s'); if (b) send(b.dataset.q); });

}, { auth: false });

if (location.pathname === '/guest' && !State.token) {
    Router.resolve();
}

})();
