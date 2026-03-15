/**
 * glulando — Member Onboarding v2.5 (Chat-basiert, flexibel)
 * v2.5: Jeder Step: Chips + Freitext + Voice. Markdown→HTML. KI-Agent flexibel.
 */

Router.add('/onboarding', async function PageOnboardingV2(_, el) {
    Layout.setTitle('Willkommen!');

    const status = await API.get('/onboarding/status');
    if (status?.completed) { Router.navigate('/dashboard', true); return; }
    await API.post('/onboarding/start').catch(() => {});

    const hasSpeech = !!(window.SpeechRecognition || window.webkitSpeechRecognition);
    const logoUrl = State.webapp?.logo_url || State.tenant?.logo_url || null;
    const logoHtml = logoUrl
        ? `<img src="${H.esc(logoUrl)}" alt="Logo" style="width:64px;height:64px;border-radius:16px;object-fit:cover" />`
        : '<div style="font-size:48px">🚀</div>';
    const communityName = State.tenant?.name || State.webapp?.name || 'deiner Community';

    el.innerHTML = `
    <div class="gl-onboard-chat">
        <div class="gl-onboard-header">${logoHtml}
            <h1>Willkommen bei ${H.esc(communityName)}!</h1>
            <p>Lass uns in 2 Minuten herausfinden, wie ich dir am besten helfe.</p>
        </div>
        <div class="gl-onboard-msgs" id="ob-msgs"></div>
        <div id="ob-interaction"></div>
    </div>
    <style>
    .gl-onboard-header p{color:var(--text-secondary,#94A3B8)!important}
    .gl-bmsg-ai{color:var(--text-primary,#E2E8F0)!important}
    .gl-bmsg-ai strong,.gl-bmsg-ai b{color:#fff!important;font-weight:600}
    .gl-bmsg-ai em{color:var(--text-secondary,#CBD5E1)!important}
    .gl-bmsg-ai ul,.gl-bmsg-ai ol{margin:8px 0 8px 18px;padding:0}
    .gl-bmsg-ai li{margin:4px 0;line-height:1.5}
    .gl-onboard-chip{color:var(--text-primary,#E2E8F0)!important;border-color:var(--accent,#3B82F6)!important}
    .gl-onboard-chip:hover{background:var(--accent,#3B82F6)!important;color:#fff!important}
    .gl-ob-or{text-align:center;color:var(--text-muted,#64748B);font-size:13px;margin:10px 0 6px;opacity:.7}
    .gl-ob-input-row{display:flex;gap:8px;padding:0 16px 12px;align-items:center}
    .gl-ob-input-row input{flex:1;padding:12px 14px;border-radius:12px;border:1px solid var(--border,#334155);background:var(--bg-tertiary,#1E293B);color:var(--text-primary,#E2E8F0);font-size:15px;outline:none}
    .gl-ob-input-row input:focus{border-color:var(--accent,#3B82F6)}
    .gl-ob-input-row input::placeholder{color:var(--text-muted,#64748B)}
    .gl-ob-send{width:44px;height:44px;border-radius:50%;border:none;background:var(--accent,#3B82F6);color:#fff;font-size:18px;cursor:pointer;flex-shrink:0;display:flex;align-items:center;justify-content:center}
    .gl-ob-send:hover{filter:brightness(1.1)}
    .gl-ob-mic{width:44px;height:44px;border-radius:50%;border:none;background:var(--bg-tertiary,#334155);color:var(--text-primary,#fff);font-size:18px;cursor:pointer;flex-shrink:0;display:flex;align-items:center;justify-content:center}
    .gl-ob-mic:hover{background:var(--accent,#3B82F6)}
    .gl-ob-mic.recording{background:#EF4444;animation:gl-pulse 1s infinite}
    @keyframes gl-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 10px rgba(239,68,68,0)}}
    </style>`;

    const msgs = document.getElementById('ob-msgs');
    const inter = document.getElementById('ob-interaction');
    const obData = {};
    let recognition = null;
    let currentStep = 0;

    // ─── Markdown → HTML (einfach) ───
    function md(text) {
        if (!text) return '';
        return text
            .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
            .replace(/\*(.*?)\*/g, '<em>$1</em>')
            .replace(/^\s*[-•]\s+(.+)/gm, '<li>$1</li>')
            .replace(/^\s*(\d+)\.\s+(.+)/gm, '<li>$1. $2</li>')
            .replace(/(<li>.*<\/li>)/s, '<ul>$1</ul>')
            .replace(/\n{2,}/g, '<br><br>')
            .replace(/\n/g, '<br>');
    }

    function addMsg(text, isUser = false) {
        const cls = isUser ? 'gl-bmsg gl-bmsg-user' : 'gl-bmsg gl-bmsg-ai';
        const html = isUser ? H.esc(text) : md(text);
        msgs.innerHTML += `<div class="${cls}">${html}</div>`;
        msgs.scrollTop = msgs.scrollHeight;
    }

    function showLoading(text = 'Denke nach...') {
        inter.innerHTML = `<div style="text-align:center;padding:20px"><div class="spinner-sm" style="display:inline-block;margin-right:8px"></div><span style="color:var(--text-muted,#94A3B8)">${text}</span></div>`;
    }

    /** Chips + Freitext + Voice */
    function showOptions(chips, placeholder, callback) {
        let html = '';
        if (chips && chips.length) {
            html += `<div class="gl-onboard-chips">${chips.map(c =>
                `<button class="gl-onboard-chip" data-val="${H.esc(c.value)}">${c.icon||''} ${c.label}</button>`
            ).join('')}</div>`;
            html += `<div class="gl-ob-or">— oder schreib einfach —</div>`;
        }
        const micHtml = hasSpeech ? `<button class="gl-ob-mic" id="ob-mic" title="Spracheingabe">🎤</button>` : '';
        html += `<div class="gl-ob-input-row">
            <input id="ob-text" placeholder="${placeholder || 'Deine Antwort...'}" />
            ${micHtml}<button class="gl-ob-send" id="ob-send">➤</button>
        </div>`;
        inter.innerHTML = html;

        const doSend = (val) => { if (!val) return; stopRec(); addMsg(val, true); inter.innerHTML = ''; callback(val); };

        inter.querySelectorAll('.gl-onboard-chip').forEach(btn => {
            btn.addEventListener('click', () => doSend(btn.textContent.trim()));
        });
        document.getElementById('ob-send')?.addEventListener('click', () => doSend(document.getElementById('ob-text')?.value?.trim()));
        document.getElementById('ob-text')?.addEventListener('keydown', e => { if (e.key === 'Enter') doSend(document.getElementById('ob-text')?.value?.trim()); });
        document.getElementById('ob-text')?.focus();
        if (hasSpeech) document.getElementById('ob-mic')?.addEventListener('click', toggleVoice);
    }

    /** Nur Freitext + Voice (kein Chips) */
    function showInput(placeholder, callback) { showOptions(null, placeholder, callback); }

    // ─── Voice ───
    function toggleVoice() {
        const btn = document.getElementById('ob-mic');
        if (!btn) return;
        if (recognition) { stopRec(); return; }
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        recognition = new SR();
        recognition.lang = 'de-DE';
        recognition.continuous = true;
        recognition.interimResults = true;
        btn.classList.add('recording'); btn.textContent = '⏹';
        let final = '';
        recognition.onresult = (e) => {
            const inp = document.getElementById('ob-text');
            if (!inp) return;
            let interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                if (e.results[i].isFinal) final += e.results[i][0].transcript + ' ';
                else interim += e.results[i][0].transcript;
            }
            inp.value = (final + interim).trim();
        };
        recognition.onend = () => stopRec();
        recognition.onerror = (e) => { stopRec(); if (e.error === 'not-allowed') addMsg('🎤 Mikrofon-Zugriff verweigert.'); };
        try { recognition.start(); } catch(e) { stopRec(); }
    }
    function stopRec() {
        if (recognition) { try { recognition.stop(); } catch{} recognition = null; }
        const btn = document.getElementById('ob-mic');
        if (btn) { btn.classList.remove('recording'); btn.textContent = '🎤'; }
    }

    /** KI-Antwort holen */
    async function askAgent(msg) {
        try {
            const res = await API.post('/onboarding/message', { message: msg });
            if (res?.message) return res.message;
        } catch(e) { console.warn('Agent error:', e); }
        return null;
    }

    // ─── FLOW ───
    const userName = State.user?.first_name || State.user?.name?.split(' ')[0] || '';

    setTimeout(async () => {
        addMsg(`Hey${userName ? ' ' + userName : ''}! Ich bin dein persönlicher KI-Coach. 🤖\n\nDamit ich dir wirklich helfen kann, erzähl mir kurz: **Was möchtest du erreichen? Was ist dein Ziel?**`);
        stepNiche();
    }, 500);

    // Step 1: Was ist dein Ziel?
    function stepNiche() {
        showInput('z.B. 400€ nebenbei verdienen, Fitness-Coaching...', async (val) => {
            obData.niche = val;
            showLoading('Ich analysiere dein Ziel...');
            const reply = await askAgent(val);
            addMsg(reply || `Verstehe! Du möchtest **${_summarizeGoal(val)}** — starkes Ziel! 💪\n\nWo stehst du gerade?`);
            stepLevel();
        });
    }

    // Step 2: Wo stehst du?
    function stepLevel() {
        showOptions([
            { icon: '🌱', label: 'Ganz am Anfang', value: 'beginner' },
            { icon: '📈', label: 'Hab schon Erfahrung', value: 'intermediate' },
            { icon: '🚀', label: 'Profi — will skalieren', value: 'advanced' },
        ], 'Oder beschreib deinen Stand...', async (val) => {
            obData.level = val;
            showLoading('Notiert...');
            const reply = await askAgent(`Mein Level: ${val}`);
            addMsg(reply || 'Verstanden! Was willst du als Erstes angehen?');
            stepGoal();
        });
    }

    // Step 3: Was zuerst?
    function stepGoal() {
        showOptions([
            { icon: '📝', label: 'Content erstellen', value: 'content' },
            { icon: '🎯', label: 'Kunden gewinnen', value: 'funnel' },
            { icon: '📚', label: 'Kurse durcharbeiten', value: 'learn' },
            { icon: '💰', label: 'Produkt verkaufen', value: 'sell' },
        ], 'Oder sag mir was du brauchst...', async (val) => {
            obData.goal = val;
            stepQuickWin(val);
        });
    }

    // Step 4: Quick-Win
    async function stepQuickWin(goal) {
        showLoading('Ich erstelle deinen persönlichen Quick-Win...');
        const prompts = {
            content: `Gib mir 5 konkrete Content-Ideen für "${obData.niche}". Nummerierte Liste, je Emoji + Titel + 1 Satz.`,
            funnel: `Beschreibe 5 Schritte eines einfachen Funnels für "${obData.niche}". Nummeriert.`,
            learn: `Erstelle einen Lernplan mit 5 Meilensteinen für "${obData.niche}".`,
            sell: `Nenne 3 Produktideen für "${obData.niche}" mit Preis und Zielgruppe.`,
        };
        try {
            const res = await API.post('/chat/message', {
                message: prompts[goal] || prompts.content,
                agent: 'coach',
                context: { type: 'onboarding', goal, niche: obData.niche, level: obData.level }
            });
            addMsg(res?.message ? `Hier ist dein Quick-Win! 🎁\n\n${res.message}` : 'Quick-Win konnte nicht generiert werden — starte einfach im Dashboard! 😊');
        } catch(e) {
            addMsg('Kleiner Fehler — macht nichts, wir starten trotzdem durch! 💪');
        }

        await API.post('/onboarding/quick-win', { type: goal }).catch(() => {});
        await API.post('/onboarding/complete', obData).catch(() => {});
        if (State.user) State.user.onboarding_completed = true;
        setTimeout(stepFinish, 800);
    }

    function stepFinish() {
        addMsg('Dein Onboarding ist abgeschlossen! 🎉\n\nIch bin ab jetzt **überall** für dich da — nutze den KI-Coach im Menü.');
        inter.innerHTML = `<div style="text-align:center;padding:16px">
            <button class="btn btn-primary btn-lg" onclick="Router.navigate('/dashboard')" style="padding:14px 40px;font-size:16px">
                🚀 Zum Dashboard — Loslegen!
            </button>
        </div>`;
    }

}, { auth: true });

function _summarizeGoal(input) {
    const l = input.toLowerCase();
    if (l.match(/verdien|geld|euro|€|\d+.*monat/)) {
        const m = input.match(/(\d+)\s*€?/);
        return m ? `${m[1]}€/Monat nebenbei verdienen` : 'online Geld verdienen';
    }
    if (l.match(/fitness|sport|abnehm/)) return 'ein Fitness-Business aufbauen';
    if (l.match(/coach|berat/)) return 'als Coach durchstarten';
    if (l.match(/shop|verkauf|produkt/)) return 'einen Online-Shop starten';
    return input.length > 50 ? input.substring(0, 47) + '...' : input;
}
