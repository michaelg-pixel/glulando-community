/**
 * glulando — Member Onboarding v2.4 (Chat-basiert)
 * v2.4: FIX Dark-Mode Kontrast, Voice-Truncation, KI-Agent nutzt Backend,
 *       Admin-Logo statt Rakete, RAG-Integration via Backend-Agent
 * v2.3: State.user.onboarding_completed sync
 * v2.2: Spracheingabe (Web Speech API)
 */

Router.add('/onboarding', async function PageOnboardingV2(_, el) {
    Layout.setTitle('Willkommen!');

    const status = await API.get('/onboarding/status');
    if (status?.completed) { Router.navigate('/dashboard', true); return; }

    await API.post('/onboarding/start').catch(() => {});

    const hasSpeech = !!(window.SpeechRecognition || window.webkitSpeechRecognition);

    // Logo: Admin-Logo > Webapp-Logo > Tenant-Logo > Fallback Rakete
    const logoUrl = State.webapp?.logo_url || State.tenant?.logo_url || null;
    const logoHtml = logoUrl
        ? `<img src="${H.esc(logoUrl)}" alt="Logo" style="width:64px;height:64px;border-radius:16px;object-fit:cover;margin-bottom:8px" />`
        : '<div style="font-size:48px;margin-bottom:8px">🚀</div>';

    // Community-Name
    const communityName = State.tenant?.name || State.webapp?.name || 'deiner Community';

    el.innerHTML = `
    <div class="gl-onboard-chat">
        <div class="gl-onboard-header">
            ${logoHtml}
            <h1>Willkommen bei ${H.esc(communityName)}!</h1>
            <p>Lass uns in 2 Minuten herausfinden, wie ich dir am besten helfe.</p>
        </div>
        <div class="gl-onboard-msgs" id="ob-msgs"></div>
        <div id="ob-interaction"></div>
    </div>
    <style>
    .gl-onboard-header p{color:var(--text-secondary,#94A3B8)!important;}
    .gl-bmsg-ai{color:var(--text-primary,#E2E8F0)!important;}
    .gl-bmsg-ai strong{color:var(--text-primary,#fff)!important;}
    .gl-bmsg-ai small,.gl-bmsg-ai em{color:var(--text-secondary,#CBD5E1)!important;}
    .gl-onboard-chip{color:var(--text-primary,#E2E8F0)!important;border-color:var(--accent,#3B82F6)!important;}
    .gl-onboard-chip:hover{background:var(--accent,#3B82F6)!important;color:#fff!important;}
    .gl-ob-mic{width:44px;height:44px;border-radius:50%;border:none;background:var(--bg-tertiary,#334155);color:var(--text-primary,#fff);font-size:20px;cursor:pointer;transition:all .2s;flex-shrink:0;display:flex;align-items:center;justify-content:center;}
    .gl-ob-mic:hover{background:var(--accent,#3B82F6);transform:scale(1.05);}
    .gl-ob-mic.recording{background:#EF4444;animation:gl-mic-pulse 1s infinite;}
    .gl-ob-mic-hint{font-size:12px;color:var(--text-muted,#94A3B8)!important;text-align:center;margin-top:6px;}
    @keyframes gl-mic-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 10px rgba(239,68,68,0)}}
    </style>`;

    const msgs = document.getElementById('ob-msgs');
    const inter = document.getElementById('ob-interaction');
    const obData = {};
    let recognition = null;

    function addMsg(text, isUser = false) {
        const cls = isUser ? 'gl-bmsg gl-bmsg-user' : 'gl-bmsg gl-bmsg-ai';
        msgs.innerHTML += `<div class="${cls}">${isUser ? H.esc(text) : text}</div>`;
        msgs.scrollTop = msgs.scrollHeight;
    }

    function showChips(options, callback) {
        inter.innerHTML = `<div class="gl-onboard-chips">${
            options.map(o => `<button class="gl-onboard-chip" data-val="${H.esc(o.value)}">${o.icon || ''} ${o.label}</button>`).join('')
        }</div>`;
        inter.querySelectorAll('.gl-onboard-chip').forEach(btn => {
            btn.addEventListener('click', () => {
                addMsg(btn.textContent.trim(), true);
                inter.innerHTML = '';
                callback(btn.dataset.val);
            });
        });
    }

    function showInput(placeholder, callback) {
        const micBtn = hasSpeech ? `<button class="gl-ob-mic" id="ob-mic" title="Spracheingabe">🎤</button>` : '';
        const micHint = hasSpeech ? `<div class="gl-ob-mic-hint">💡 Tipp: Klick auf 🎤 um per Sprache zu antworten</div>` : '';
        inter.innerHTML = `<div class="gl-onboard-input-row">
            <input id="ob-text" placeholder="${placeholder}" autofocus />
            ${micBtn}<button id="ob-send">➤</button>
        </div>${micHint}`;

        const send = () => {
            const val = document.getElementById('ob-text')?.value?.trim();
            if (!val) return;
            stopRecognition();
            addMsg(val, true);
            inter.innerHTML = '';
            callback(val);
        };
        document.getElementById('ob-send')?.addEventListener('click', send);
        document.getElementById('ob-text')?.addEventListener('keydown', e => { if (e.key === 'Enter') send(); });
        document.getElementById('ob-text')?.focus();
        if (hasSpeech) document.getElementById('ob-mic')?.addEventListener('click', () => toggleVoice());
    }

    function toggleVoice() {
        const micBtn = document.getElementById('ob-mic');
        if (!micBtn) return;
        if (recognition) { stopRecognition(); return; }

        const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
        recognition = new SpeechRec();
        recognition.lang = 'de-DE';
        recognition.continuous = true;
        recognition.interimResults = true;
        recognition.maxAlternatives = 1;

        micBtn.classList.add('recording');
        micBtn.textContent = '⏹';

        let finalTranscript = '';
        recognition.onresult = (e) => {
            const input = document.getElementById('ob-text');
            if (!input) return;
            let interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                if (e.results[i].isFinal) {
                    finalTranscript += e.results[i][0].transcript + ' ';
                } else {
                    interim += e.results[i][0].transcript;
                }
            }
            input.value = (finalTranscript + interim).trim();
        };
        recognition.onend = () => { stopRecognition(); };
        recognition.onerror = (e) => {
            console.warn('Speech error:', e.error);
            stopRecognition();
            if (e.error === 'not-allowed') addMsg('<em>🎤 Mikrofon-Zugriff verweigert. Bitte Browser-Einstellungen prüfen.</em>');
        };
        try { recognition.start(); } catch (e) { stopRecognition(); }
    }

    function stopRecognition() {
        if (recognition) { try { recognition.stop(); } catch {} recognition = null; }
        const micBtn = document.getElementById('ob-mic');
        if (micBtn) { micBtn.classList.remove('recording'); micBtn.textContent = '🎤'; }
    }

    function showLoading(text = 'Denke nach...') {
        inter.innerHTML = `<div style="text-align:center;padding:20px;"><div class="spinner-sm" style="display:inline-block;margin-right:8px"></div><span class="text-muted">${text}</span></div>`;
    }

    /** KI-Antwort vom Backend holen */
    async function askAgent(userMessage) {
        try {
            const res = await API.post('/onboarding/message', { message: userMessage });
            if (res?.message) return res.message;
        } catch (e) { console.warn('Onboarding agent error:', e); }
        return null;
    }

    function showFinish() {
        addMsg('Dein Onboarding ist abgeschlossen! 🎉<br><br>Ich bin ab jetzt <strong>überall</strong> für dich da — nutze den KI-Coach im Menü.');
        inter.innerHTML = `<div style="text-align:center;padding:16px;">
            <button class="btn btn-primary btn-lg" onclick="Router.navigate('/dashboard')" style="padding:14px 40px;font-size:16px;">
                🚀 Zum Dashboard — Loslegen!
            </button>
        </div>`;
    }

    // ─── STEP 1: Begrüßung + Nische ───
    const userName = State.user?.first_name || State.user?.name?.split(' ')[0] || '';
    setTimeout(() => {
        addMsg(`Hey${userName ? ' ' + H.esc(userName) : ''}! Ich bin dein persönlicher KI-Coach. 🤖<br><br>Damit ich dir wirklich helfen kann, erzähl mir kurz: <strong>Was möchtest du erreichen? Was ist dein Ziel?</strong>`);
        showInput('z.B. 400€ nebenbei verdienen, Fitness-Coaching aufbauen...', async (val) => {
            obData.niche = val;
            showLoading('Ich analysiere dein Ziel...');
            const aiReply = await askAgent(val);
            if (aiReply) {
                addMsg(aiReply);
            } else {
                addMsg(`Verstehe! Du möchtest <strong>${_summarizeGoal(val)}</strong> — das ist ein super Ziel! 💪<br><br>Wo stehst du gerade?`);
            }
            stepLevel();
        });
    }, 600);

    // ─── STEP 2: Level ───
    function stepLevel() {
        showChips([
            { icon: '🌱', label: 'Ganz am Anfang', value: 'beginner' },
            { icon: '📈', label: 'Hab schon Erfahrung', value: 'intermediate' },
            { icon: '🚀', label: 'Profi — will skalieren', value: 'advanced' },
        ], async (val) => {
            obData.level = val;
            showLoading('Notiert...');
            const labels = { beginner: 'ganz am Anfang', intermediate: 'schon Erfahrung', advanced: 'Profi-Level' };
            const aiReply = await askAgent(`Mein Level: ${labels[val] || val}`);
            if (aiReply) {
                addMsg(aiReply);
            } else {
                const map = { beginner: 'Perfekt — ich zeige dir Schritt für Schritt, wie du startest!', intermediate: 'Super Basis! Lass uns das aufs nächste Level bringen.', advanced: 'Top — dann geht es jetzt ums Skalieren!' };
                addMsg(`${map[val] || 'Verstanden!'}<br><br>Was willst du als Erstes angehen?`);
            }
            stepGoal();
        });
    }

    // ─── STEP 3: Ziel ───
    function stepGoal() {
        showChips([
            { icon: '📝', label: 'Content erstellen', value: 'content' },
            { icon: '🎯', label: 'Kunden gewinnen', value: 'funnel' },
            { icon: '📚', label: 'Kurse durcharbeiten', value: 'learn' },
            { icon: '💰', label: 'Produkt verkaufen', value: 'sell' },
        ], async (val) => {
            obData.goal = val;
            stepQuickWin(val);
        });
    }

    // ─── STEP 4: KI generiert Quick-Win ───
    async function stepQuickWin(goal) {
        showLoading('Ich erstelle deinen persönlichen Quick-Win...');

        const goalPrompts = {
            content: `Gib mir 5 konkrete Content-Ideen für jemanden der "${obData.niche}" als Ziel hat. Nummerierte Liste mit Emoji + Titel + 1-Satz.`,
            funnel: `Beschreibe in 5 Schritten einen einfachen Funnel passend zum Ziel "${obData.niche}". Nummerierte Liste.`,
            learn: `Erstelle einen Lernplan mit 5 Meilensteinen passend zum Ziel "${obData.niche}" für ${obData.level === 'beginner' ? 'Anfänger' : 'Fortgeschrittene'}.`,
            sell: `Nenne 3 Produktideen passend zum Ziel "${obData.niche}" mit geschätztem Preis und Zielgruppe.`,
        };

        try {
            const res = await API.post('/chat/message', {
                message: goalPrompts[goal] || goalPrompts.content,
                agent: 'coach',
                context: { type: 'onboarding', goal, niche: obData.niche, level: obData.level }
            });
            if (res?.message) {
                const html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                addMsg(`Hier ist dein erster Quick-Win! 🎁<br><br>${html}`);
            } else {
                addMsg('Der Quick-Win konnte nicht generiert werden — aber starte einfach im Dashboard! 😊');
            }
        } catch (e) {
            addMsg('Kleiner Fehler — macht nichts, wir starten trotzdem durch! 💪');
        }

        await API.post('/onboarding/quick-win', { type: goal }).catch(() => {});
        await API.post('/onboarding/complete', obData).catch(() => {});
        if (State.user) State.user.onboarding_completed = true;
        setTimeout(() => stepTelephonyConsent(), 800);
    }

    // ─── STEP 5 (optional): Telefonie-Consent ───
    async function stepTelephonyConsent() {
        try {
            const consents = await API.get('/telephony/consents');
            if (!consents || consents.error) { showFinish(); return; }
            const existing = consents.consents || [];
            if (existing.some(c => c.consent_type === 'inbound_calls' && c.granted)) { showFinish(); return; }
        } catch (e) { showFinish(); return; }

        addMsg('Noch eine Sache! 📞<br><br>In dieser Community gibt es einen <strong>KI-Telefon-Coach</strong>. Möchtest du das aktivieren?<br><em>Völlig freiwillig — jederzeit änderbar.</em>');
        showChips([
            { icon: '📞', label: 'Ja, aktivieren', value: 'yes' },
            { icon: '⏭️', label: 'Vielleicht später', value: 'skip' },
        ], async (val) => {
            if (val === 'yes') {
                try {
                    await API.post('/telephony/consents', { consents: { inbound_calls: true, outbound_reminder: true, outbound_accountability: true } });
                    addMsg('Perfekt, Telefonie aktiviert! 📞✅');
                } catch (e) { addMsg('Konnte Telefonie gerade nicht aktivieren — du kannst es später in deinem Profil machen.'); }
            } else {
                addMsg('Kein Problem! Findest du jederzeit unter Profil > Datenschutz.');
            }
            setTimeout(() => showFinish(), 600);
        });
    }

}, { auth: true });

/** Zusammenfassung des User-Ziels (Fallback wenn KI nicht antwortet) */
function _summarizeGoal(input) {
    const lower = input.toLowerCase();
    if (lower.match(/verdien|geld|euro|€|\d+.*monat/)) {
        const match = input.match(/(\d+)\s*€?/);
        return match ? `${match[1]}€ pro Monat nebenbei verdienen` : 'online Geld verdienen';
    }
    if (lower.match(/fitness|sport|abnehm|training/)) return 'ein Fitness-Business aufbauen';
    if (lower.match(/coach|berat/)) return 'als Coach durchstarten';
    if (lower.match(/shop|verkauf|produkt/)) return 'einen Online-Shop starten';
    if (input.length > 60) return input.substring(0, 57) + '...';
    return input;
}
