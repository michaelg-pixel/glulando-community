/**
 * glulando — Member Onboarding v3.1 (7 Verbesserungen)
 * v3.1 (02.06.2026): CSS-Fallback-Farben Light-Mode-tauglich. Frueher Dark-Theme-
 *   Fallbacks (#E2E8F0 etc.) — unsichtbar im Light-Mode (dark-mode-kill.js).
 *   Reine Sicherheitsnetz-Aenderung; /onboarding wird regulaer auf /courses
 *   umgeleitet (onboarding-to-dashboard-redirect.js v2.0).
 * 1. Fortschritts-Dots  2. Admin-konfigurierbare Chips  3. Plan-Transition
 * 4. Quick-Win Action-Button  5. Reset-Möglichkeit  6. Plan-Widget (dashboard-widgets.js)
 * 7. Emotionaler Admin-Greeting vor KI-Start
 */

Router.add('/onboarding', async function PageOnboardingV3(_, el) {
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

    // V3: Verbesserung 7 — Admin-Greeting laden
    const greetingData = await API.get('/onboarding/greeting').catch(() => null);
    const adminGreeting = greetingData?.greeting || '';
    const adminVideoUrl = greetingData?.video_url || '';
    const adminName = greetingData?.admin_name || '';

    el.innerHTML = `
    <div class="gl-onboard-chat">
        <div class="gl-onboard-header">${logoHtml}
            <h1>Willkommen bei ${H.esc(communityName)}!</h1>
            <p>Lass uns in 2 Minuten herausfinden, wie ich dir am besten helfe.</p>
            <div class="gl-ob-dots" id="ob-dots">
                <span class="gl-dot active"></span><span class="gl-dot"></span><span class="gl-dot"></span>
            </div>
        </div>
        <div class="gl-onboard-msgs" id="ob-msgs"></div>
        <div id="ob-interaction"></div>
    </div>
    <style>
    .gl-ob-dots{display:flex;gap:8px;justify-content:center;margin-top:12px}
    .gl-dot{width:10px;height:10px;border-radius:50%;background:var(--border,#cbd5e1);transition:all .3s}
    .gl-dot.active{background:var(--accent,#3B82F6);transform:scale(1.2)}
    .gl-dot.done{background:var(--success,#22C55E)}
    .gl-ob-transition{text-align:center;padding:32px 16px}
    .gl-ob-transition .gl-spinner-ring{width:40px;height:40px;border:3px solid var(--border,#cbd5e1);border-top-color:var(--accent,#3B82F6);border-radius:50%;animation:gl-spin 1s linear infinite;margin:0 auto 16px}
    @keyframes gl-spin{to{transform:rotate(360deg)}}
    .gl-ob-transition p{color:var(--text-secondary,#64748b);font-size:15px;margin:0}
    .gl-ob-action-btn{display:inline-flex;align-items:center;gap:8px;margin-top:16px;padding:12px 24px;border-radius:12px;background:var(--accent,#3B82F6);color:#fff;border:none;font-size:15px;font-weight:600;cursor:pointer;transition:all .2s}
    .gl-ob-action-btn:hover{filter:brightness(1.1);transform:translateY(-1px)}
    .gl-ob-admin-greeting{background:var(--bg-secondary,#f1f5f9);border:1px solid var(--border,#e2e8f0);border-radius:16px;padding:16px;margin:0 16px 12px;text-align:center}
    .gl-ob-admin-greeting .gl-ag-name{font-weight:600;color:var(--text-primary,#1e293b);font-size:14px;margin-bottom:6px}
    .gl-ob-admin-greeting .gl-ag-text{color:var(--text-secondary,#64748b);font-size:14px;line-height:1.5}
    .gl-ob-admin-greeting video{width:100%;max-width:320px;border-radius:12px;margin-top:10px}
    .gl-onboard-header p{color:var(--text-secondary,#64748b)!important}
    .gl-bmsg-ai{color:var(--text-primary,#1e293b)!important}
    .gl-bmsg-ai strong,.gl-bmsg-ai b{color:var(--text-primary,#0f172a)!important;font-weight:600}
    .gl-bmsg-ai em{color:var(--text-secondary,#475569)!important}
    .gl-bmsg-ai ul,.gl-bmsg-ai ol{margin:8px 0 8px 18px;padding:0}
    .gl-bmsg-ai li{margin:4px 0;line-height:1.5}
    .gl-onboard-chip{color:var(--text-primary,#1e293b)!important;border-color:var(--accent,#3B82F6)!important}
    .gl-onboard-chip:hover{background:var(--accent,#3B82F6)!important;color:#fff!important}
    .gl-ob-or{text-align:center;color:var(--text-muted,#94a3b8);font-size:13px;margin:10px 0 6px;opacity:.7}
    .gl-ob-input-row{display:flex;gap:8px;padding:0 16px 12px;align-items:center}
    .gl-ob-input-row input{flex:1;padding:12px 14px;border-radius:12px;border:1px solid var(--border,#e2e8f0);background:var(--bg-primary,#fff);color:var(--text-primary,#1e293b);font-size:15px;outline:none}
    .gl-ob-input-row input:focus{border-color:var(--accent,#3B82F6)}
    .gl-ob-input-row input::placeholder{color:var(--text-muted,#94a3b8)}
    .gl-ob-send{width:44px;height:44px;border-radius:50%;border:none;background:var(--accent,#3B82F6);color:#fff;font-size:18px;cursor:pointer;flex-shrink:0;display:flex;align-items:center;justify-content:center}
    .gl-ob-mic{width:44px;height:44px;border-radius:50%;border:1px solid var(--border,#e2e8f0);background:var(--bg-secondary,#f1f5f9);color:var(--text-primary,#1e293b);font-size:18px;cursor:pointer;flex-shrink:0;display:flex;align-items:center;justify-content:center}
    .gl-ob-mic.recording{background:#EF4444;color:#fff;animation:gl-pulse 1s infinite}
    @keyframes gl-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 10px rgba(239,68,68,0)}}
    .gl-ob-reset{display:inline-block;margin-top:12px;font-size:13px;color:var(--text-muted,#94a3b8);cursor:pointer;text-decoration:underline;text-align:center;width:100%}
    .gl-ob-reset:hover{color:var(--accent,#3B82F6)}
    </style>`;

    const msgs = document.getElementById('ob-msgs');
    const inter = document.getElementById('ob-interaction');
    const obData = {};
    let recognition = null;
    let currentStep = 0;

    // V3: Verbesserung 1 — Fortschritts-Dots updaten
    function updateDots(step) {
        const dots = document.querySelectorAll('.gl-dot');
        dots.forEach((d, i) => {
            d.classList.remove('active', 'done');
            if (i < step - 1) d.classList.add('done');
            else if (i === step - 1) d.classList.add('active');
        });
    }

    function md(text) {
        if (!text) return '';
        return text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
            .replace(/\*(.*?)\*/g, '<em>$1</em>')
            .replace(/^\s*[-•]\s+(.+)/gm, '<li>$1</li>')
            .replace(/^\s*(\d+)\.\s+(.+)/gm, '<li>$1. $2</li>')
            .replace(/(<li>.*<\/li>)/s, '<ul>$1</ul>')
            .replace(/\n{2,}/g, '<br><br>').replace(/\n/g, '<br>');
    }

    function addMsg(text, isUser = false) {
        const cls = isUser ? 'gl-bmsg gl-bmsg-user' : 'gl-bmsg gl-bmsg-ai';
        msgs.innerHTML += `<div class="${cls}">${isUser ? H.esc(text) : md(text)}</div>`;
        msgs.scrollTop = msgs.scrollHeight;
    }

    function showLoading(text = 'Denke nach...') {
        inter.innerHTML = `<div style="text-align:center;padding:20px"><div class="spinner-sm" style="display:inline-block;margin-right:8px"></div><span style="color:var(--text-muted,#64748b)">${text}</span></div>`;
    }

    // V3: Verbesserung 3 — Plan-Transition mit Animation
    function showTransition(text, duration = 3000) {
        return new Promise(resolve => {
            inter.innerHTML = `<div class="gl-ob-transition">
                <div class="gl-spinner-ring"></div>
                <p>${text}</p>
            </div>`;
            setTimeout(resolve, duration);
        });
    }

    function showOptions(chips, placeholder, callback) {
        let html = '';
        if (chips && chips.length) {
            html += `<div class="gl-onboard-chips">${chips.map(c =>
                `<button class="gl-onboard-chip" data-val="${H.esc(c.value)}">${c.icon || ''} ${c.label}</button>`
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

    function showInput(placeholder, callback) { showOptions(null, placeholder, callback); }

    function toggleVoice() {
        const btn = document.getElementById('ob-mic');
        if (!btn) return;
        if (recognition) { stopRec(); return; }
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        recognition = new SR(); recognition.lang = 'de-DE'; recognition.continuous = true; recognition.interimResults = true;
        btn.classList.add('recording'); btn.textContent = '⏹';
        let final = '';
        recognition.onresult = (e) => {
            const inp = document.getElementById('ob-text'); if (!inp) return;
            let interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                if (e.results[i].isFinal) final += e.results[i][0].transcript + ' ';
                else interim += e.results[i][0].transcript;
            }
            inp.value = (final + interim).trim();
        };
        recognition.onend = () => stopRec();
        recognition.onerror = () => stopRec();
        try { recognition.start(); } catch { stopRec(); }
    }
    function stopRec() {
        if (recognition) { try { recognition.stop(); } catch {} recognition = null; }
        const btn = document.getElementById('ob-mic');
        if (btn) { btn.classList.remove('recording'); btn.textContent = '🎤'; }
    }

    async function askAgent(msg) {
        try {
            const res = await API.post('/onboarding/message', { message: msg });
            if (res?.message) return res;
        } catch (e) { console.warn('Agent error:', e); }
        return null;
    }

    const userName = State.user?.first_name || State.user?.name?.split(' ')[0] || '';
    const adminChips = adminChips_data();
    function adminChips_data() {
        if (!greetingData?.onboarding_chips) return null;
        try { return JSON.parse(greetingData.onboarding_chips); } catch { return greetingData.onboarding_chips; }
    }

    setTimeout(async () => {
        // V3: Verbesserung 7 — Admin-Greeting vor KI-Start
        if (adminGreeting || adminVideoUrl) {
            let greetHtml = '<div class="gl-ob-admin-greeting">';
            if (adminName) greetHtml += `<div class="gl-ag-name">${H.esc(adminName)} sagt:</div>`;
            if (adminGreeting) greetHtml += `<div class="gl-ag-text">${H.esc(adminGreeting)}</div>`;
            if (adminVideoUrl) greetHtml += `<video src="${H.esc(adminVideoUrl)}" controls playsinline preload="metadata"></video>`;
            greetHtml += '</div>';
            msgs.innerHTML += greetHtml;
            await new Promise(r => setTimeout(r, 1500));
        }

        updateDots(1);
        addMsg(`Hey${userName ? ' ' + userName : ''}! Ich bin dein persönlicher KI-Coach. 🤖\n\nDamit ich dir wirklich helfen kann, erzähl mir kurz: **Was möchtest du erreichen?**`);
        stepNiche();
    }, 500);

    function stepNiche() {
        currentStep = 1; updateDots(1);
        const defaultChips = [
            { icon: '📚', label: 'Kurs absolvieren', value: 'Kurs absolvieren' },
            { icon: '💰', label: 'Business aufbauen', value: 'Business aufbauen' },
            { icon: '🔍', label: 'Zeig mir alles', value: 'Zeig mir alles' },
        ];
        const chips = (Array.isArray(adminChips) && adminChips.length) ? adminChips : defaultChips;
        showOptions(chips, 'z.B. 400€ nebenbei verdienen, Fitness-Coaching...', async (val) => {
            obData.niche = val;
            showLoading('Ich analysiere dein Ziel...');
            const reply = await askAgent(val);
            addMsg(reply?.message || `Verstehe! Du möchtest **${_summarizeGoal(val)}** — starkes Ziel! 💪\n\nWo stehst du gerade?`);
            stepLevel();
        });
    }

    function stepLevel() {
        currentStep = 2; updateDots(2);
        showOptions([
            { icon: '🌱', label: 'Ganz am Anfang', value: 'beginner' },
            { icon: '📈', label: 'Hab schon Erfahrung', value: 'intermediate' },
            { icon: '🚀', label: 'Profi — will skalieren', value: 'advanced' },
        ], 'Oder beschreib deinen Stand...', async (val) => {
            obData.level = val;
            showLoading('Notiert...');
            const reply = await askAgent(`Mein Level: ${val}`);
            addMsg(reply?.message || 'Verstanden! Was willst du als Erstes angehen?');
            stepGoal();
        });
    }

    function stepGoal() {
        currentStep = 3; updateDots(3);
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

    // V3: Verbesserung 3+4: Transition + Action-Button
    async function stepQuickWin(goal) {
        document.querySelectorAll('.gl-dot').forEach(d => { d.classList.remove('active'); d.classList.add('done'); });
        await showTransition('Ich erstelle deinen persönlichen Strategie-Plan...', 3000);

        showLoading('Dein Quick-Win wird generiert...');
        const goalMap = { content: 'Content erstellen', funnel: 'Kunden gewinnen', learn: 'Kurse durcharbeiten', sell: 'Produkt verkaufen' };
        const actionMap = {
            content: { label: '📝 Ersten Post jetzt erstellen', link: '/chat' },
            funnel:  { label: '🎯 Funnel-Planer öffnen', link: '/chat' },
            learn:   { label: '📚 Ersten Kurs starten', link: '/courses' },
            sell:    { label: '💰 Produkt-Idee ausarbeiten', link: '/chat' },
        };

        try {
            const res = await API.post('/chat/message', {
                message: `Gib mir 5 konkrete Ideen für "${obData.niche}" (Ziel: ${goalMap[goal] || goal}). Nummerierte Liste, je Emoji + Titel + 1 Satz.`,
                agent: 'coach',
                context: { type: 'onboarding', goal, niche: obData.niche, level: obData.level }
            });
            addMsg(res?.message ? `Hier ist dein Quick-Win! 🎁\n\n${res.message}` : 'Quick-Win konnte nicht generiert werden — starte einfach im Dashboard! 😊');
        } catch {
            addMsg('Kleiner Fehler — macht nichts, wir starten trotzdem durch! 💪');
        }

        await API.post('/onboarding/quick-win', { type: goal }).catch(() => {});
        await API.post('/onboarding/complete', obData).catch(() => {});
        if (State.user) State.user.onboarding_completed = true;
        setTimeout(() => stepFinish(actionMap[goal] || actionMap.content), 800);
    }

    // V3: Verbesserung 4+5 — Action-Button + Reset
    function stepFinish(action) {
        addMsg('Dein Onboarding ist abgeschlossen! 🎉\n\nDein **Strategie-Plan** ist jetzt als Widget auf deinem Dashboard sichtbar. Ich bin ab jetzt überall für dich da!');
        inter.innerHTML = `<div style="text-align:center;padding:16px">
            <button class="gl-ob-action-btn" onclick="Router.navigate('${action.link}')">${action.label}</button>
            <br/>
            <button class="btn btn-ghost" onclick="Router.navigate('/dashboard')" style="margin-top:10px;font-size:14px">
                🏠 Zum Dashboard
            </button>
            <div class="gl-ob-reset" id="ob-reset-link">Onboarding nochmal starten</div>
        </div>`;
        document.getElementById('ob-reset-link')?.addEventListener('click', resetOnboarding);
    }

    // V3: Verbesserung 5 — Reset
    async function resetOnboarding() {
        if (!confirm('Möchtest du das Onboarding wirklich nochmal durchlaufen?')) return;
        showLoading('Wird zurückgesetzt...');
        await API.post('/onboarding/reset').catch(() => {});
        if (State.user) State.user.onboarding_completed = false;
        Router.navigate('/onboarding', true);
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
