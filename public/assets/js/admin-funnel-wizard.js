/**
 * admin-funnel-wizard.js v1.4
 * v1.4: Vollstaendig responsive — Mobile-First, safe-area, Keyboard-Handling
 * v1.3: Mikrofon-Button (Web Speech API)
 * v1.2: Chat-Bubbles, styled Buttons, Umlaute
 */
(function () {
    let wizardState = {};
    let wizardPhase = 'goal';
    let busy = false;
    let recognition = null;
    let isRecording = false;

    function getMain() {
        return document.getElementById('page-content') || document.querySelector('.page-content');
    }

    Router.add('/admin/funnels/wizard', async () => {
        Layout.setTitle('Funnel-Wizard');
        const main = getMain();
        if (!main) return;
        injectStyles();
        main.innerHTML = `
            <div class="fw-wrap">
                <div class="fw-header">
                    <button class="fw-back" onclick="Router.navigate('/admin/funnels')">&#8592; Zur&#252;ck</button>
                    <div class="fw-header-text">
                        <h2 class="fw-title">&#10024; Funnel-Wizard</h2>
                        <p class="fw-phase" id="wizard-phase-label">Ziel festlegen</p>
                    </div>
                </div>
                <div class="fw-chat" id="wizard-chat"></div>
                <div class="fw-btns" id="wizard-buttons"></div>
                <div class="fw-input-row">
                    <input class="fw-input" id="wizard-input" placeholder="Nachricht eingeben..." />
                    <button class="fw-mic" id="wizard-mic" title="Spracheingabe">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/>
                            <path d="M19 10v2a7 7 0 0 1-14 0v-2"/>
                            <line x1="12" y1="19" x2="12" y2="23"/>
                            <line x1="8" y1="23" x2="16" y2="23"/>
                        </svg>
                    </button>
                    <button class="fw-send" id="wizard-send">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="22" y1="2" x2="11" y2="13"/>
                            <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                        </svg>
                    </button>
                </div>
            </div>`;

        document.getElementById('wizard-send').onclick = sendMessage;
        document.getElementById('wizard-mic').onclick = toggleVoice;
        document.getElementById('wizard-input').addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
        });

        // Mobile: Scroll chat when keyboard opens
        const inp = document.getElementById('wizard-input');
        if (inp) {
            inp.addEventListener('focus', () => {
                setTimeout(() => {
                    const chat = document.getElementById('wizard-chat');
                    if (chat) chat.scrollTop = chat.scrollHeight;
                }, 300);
            });
        }

        wizardState = {};
        wizardPhase = 'goal';
        initSpeech();
        await sendToWizard('', null);
    });

    /* ── Speech Recognition ─────────────────────── */

    function initSpeech() {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) { hideMic(); return; }
        recognition = new SR();
        recognition.lang = 'de-DE';
        recognition.continuous = false;
        recognition.interimResults = true;

        recognition.onresult = (e) => {
            const input = document.getElementById('wizard-input');
            if (!input) return;
            let transcript = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                transcript += e.results[i][0].transcript;
            }
            input.value = transcript;
        };
        recognition.onend = () => { stopRecUI(); };
        recognition.onerror = (e) => {
            stopRecUI();
            if (e.error === 'not-allowed') {
                Toast?.show?.('Mikrofon-Zugriff nicht erlaubt', 'error');
            }
        };
    }

    function toggleVoice() {
        if (!recognition) return;
        if (isRecording) {
            recognition.stop();
            stopRecUI();
            sendMessage();
        } else {
            try { recognition.start(); startRecUI(); }
            catch (e) { stopRecUI(); }
        }
    }

    function startRecUI() {
        isRecording = true;
        const mic = document.getElementById('wizard-mic');
        if (mic) mic.classList.add('fw-mic-active');
    }
    function stopRecUI() {
        isRecording = false;
        const mic = document.getElementById('wizard-mic');
        if (mic) mic.classList.remove('fw-mic-active');
    }
    function hideMic() {
        const mic = document.getElementById('wizard-mic');
        if (mic) mic.style.display = 'none';
    }

    /* ── Chat Logic ─────────────────────────────── */

    function addMsg(text, isBot = true) {
        const chat = document.getElementById('wizard-chat');
        if (!chat) return;
        const div = document.createElement('div');
        div.className = isBot ? 'fw-msg fw-msg-bot' : 'fw-msg fw-msg-user';
        if (isBot) {
            div.innerHTML = '<div class="fw-avatar">&#127919;</div><div class="fw-bubble fw-bubble-bot">' + formatText(text) + '</div>';
        } else {
            div.innerHTML = '<div class="fw-bubble fw-bubble-user">' + formatText(text) + '</div>';
        }
        chat.appendChild(div);
        chat.scrollTop = chat.scrollHeight;
    }

    function formatText(t) {
        return (t || '').replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>');
    }

    function renderButtons(buttons) {
        const wrap = document.getElementById('wizard-buttons');
        if (!wrap) return;
        wrap.innerHTML = '';
        if (!buttons || !buttons.length) return;
        buttons.forEach(b => {
            const btn = document.createElement('button');
            btn.className = b.primary ? 'fw-btn fw-btn-primary' : 'fw-btn';
            btn.textContent = b.label;
            btn.onclick = () => { if (busy) return; addMsg(b.label, false); sendToWizard('', b.action); };
            wrap.appendChild(btn);
        });
    }

    function renderOptions(options) {
        if (!options || !options.length) return;
        const wrap = document.getElementById('wizard-buttons');
        if (!wrap) return;
        options.forEach(opt => {
            const btn = document.createElement('button');
            btn.className = 'fw-btn';
            btn.textContent = typeof opt === 'string' ? opt : opt.label;
            btn.onclick = () => {
                if (busy) return;
                const val = typeof opt === 'string' ? opt : opt.value;
                addMsg(val, false);
                sendToWizard(val, null);
            };
            wrap.appendChild(btn);
        });
    }

    async function sendMessage() {
        if (busy) return;
        const input = document.getElementById('wizard-input');
        if (!input) return;
        const msg = input.value.trim();
        if (!msg) return;
        input.value = '';
        addMsg(msg, false);
        await sendToWizard(msg, null);
    }

    async function sendToWizard(message, action) {
        busy = true;
        const wb = document.getElementById('wizard-buttons');
        if (wb) wb.innerHTML = '';
        const sendBtn = document.getElementById('wizard-send');
        if (sendBtn) sendBtn.disabled = true;

        try {
            const res = await API.post('/admin/funnels/wizard/chat', {
                message, action, phase: wizardPhase, state: wizardState,
            });
            const d = res?.data || res || {};
            wizardState = d.state || wizardState;
            wizardPhase = d.phase || wizardPhase;
            updatePhaseLabel();

            if (d.reply) addMsg(d.reply, true);
            if (d.buttons) renderButtons(d.buttons);
            if (d.options) renderOptions(d.options);
            if (d.auto_action) { setTimeout(() => sendToWizard('', d.auto_action), 500); return; }
            if (d.trigger_create) { await createFunnel(); }
        } catch (e) {
            addMsg('Etwas ist schiefgelaufen. Bitte versuch es nochmal.', true);
        } finally {
            busy = false;
            if (sendBtn) sendBtn.disabled = false;
        }
    }

    async function createFunnel() {
        addMsg('Funnel wird erstellt...', true);
        try {
            const res = await API.post('/admin/funnels/wizard/generate', { state: wizardState });
            const d = res?.data || res || {};
            addMsg('Fertig! Dein Funnel hat **' + (d.steps||0) + ' Steps** und ist bereit.\n\nCredits: **' + (d.credits||0) + ' Credits**', true);
            renderButtons([
                { label: 'Canvas oeffnen', action: '_open', primary: true },
                { label: 'Zur Funnel-Liste', action: '_list' },
            ]);
            const wrap = document.getElementById('wizard-buttons');
            if (wrap) {
                const btns = wrap.querySelectorAll('button');
                if (btns[0]) btns[0].onclick = () => Router.navigate('/admin/funnels/' + (d.funnel_id || d.id));
                if (btns[1]) btns[1].onclick = () => Router.navigate('/admin/funnels');
            }
        } catch (e) {
            addMsg('Fehler beim Erstellen. Bitte erneut versuchen.', true);
            renderButtons([{ label: 'Nochmal', action: 'create', primary: true }]);
        }
    }

    function updatePhaseLabel() {
        const labels = {
            goal: 'Ziel festlegen', niche: 'Nische waehlen', price: 'Preisrahmen',
            phone: 'Telefonie', payment: 'Zahlung', preview: 'Vorschau',
            confirm: 'Bestaetigung', creating: 'Wird erstellt...',
        };
        const el = document.getElementById('wizard-phase-label');
        if (el) el.textContent = labels[wizardPhase] || wizardPhase;
    }

    function injectStyles() {
        if (document.getElementById('fw-css')) return;
        const s = document.createElement('style');
        s.id = 'fw-css';
        s.textContent = `
/* ── Base (Desktop) ──────────────────── */
.fw-wrap{display:flex;flex-direction:column;height:calc(100vh - 60px);max-width:680px;margin:0 auto;background:#fff;border-radius:16px;border:1px solid #e2e8f0;overflow:hidden;position:relative}
.fw-header{display:flex;align-items:center;gap:12px;padding:14px 20px;border-bottom:1px solid #e2e8f0;background:#fafbfc;flex-shrink:0}
.fw-header-text{min-width:0}
.fw-back{background:none;border:none;color:#64748b;cursor:pointer;font-size:14px;padding:6px 10px;border-radius:8px;flex-shrink:0;-webkit-tap-highlight-color:transparent}
.fw-back:hover{background:#f1f5f9;color:#1e293b}
.fw-title{font-size:16px;font-weight:700;color:#1e293b;margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.fw-phase{font-size:12px;color:#94a3b8;margin:2px 0 0}
.fw-chat{flex:1;overflow-y:auto;padding:20px;display:flex;flex-direction:column;gap:16px;-webkit-overflow-scrolling:touch;overscroll-behavior:contain}
.fw-msg{display:flex;gap:10px;align-items:flex-start;animation:fw-fadeIn .25s ease}
.fw-msg-user{justify-content:flex-end}
.fw-avatar{width:32px;height:32px;border-radius:50%;background:#ede9fe;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0}
.fw-bubble{max-width:80%;padding:12px 16px;border-radius:16px;font-size:14px;line-height:1.6;word-break:break-word}
.fw-bubble-bot{background:#f8fafc;border:1px solid #e2e8f0;border-bottom-left-radius:4px;color:#1e293b}
.fw-bubble-user{background:#6366f1;color:#fff;border-bottom-right-radius:4px}
.fw-btns{display:flex;flex-wrap:wrap;gap:8px;padding:4px 20px 12px;flex-shrink:0}
.fw-btn{padding:10px 18px;border-radius:10px;border:1.5px solid #e2e8f0;background:#fff;color:#334155;font-size:13px;font-weight:500;cursor:pointer;transition:all .15s;-webkit-tap-highlight-color:transparent;line-height:1.3}
.fw-btn:hover{border-color:#6366f1;color:#6366f1;background:#f5f3ff}
.fw-btn:active{transform:scale(.97)}
.fw-btn-primary{background:#6366f1;color:#fff;border-color:#6366f1}
.fw-btn-primary:hover{background:#4f46e5;border-color:#4f46e5}
.fw-input-row{display:flex;align-items:center;gap:8px;padding:10px 16px;border-top:1px solid #e2e8f0;background:#fafbfc;flex-shrink:0}
.fw-input{flex:1;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:14px;outline:none;font-family:inherit;min-width:0;background:#fff}
.fw-input:focus{border-color:#6366f1;box-shadow:0 0 0 3px rgba(99,102,241,.1)}
.fw-mic,.fw-send{width:42px;height:42px;border-radius:10px;border:none;display:flex;align-items:center;justify-content:center;cursor:pointer;flex-shrink:0;transition:all .15s;-webkit-tap-highlight-color:transparent}
.fw-mic{background:#f1f5f9;color:#64748b}
.fw-mic:hover{background:#e2e8f0;color:#4f46e5}
.fw-mic-active{background:#ef4444!important;color:#fff!important;animation:fw-pulse 1.2s ease infinite}
.fw-send{background:#6366f1;color:#fff}
.fw-send:hover{background:#4f46e5}
.fw-send:disabled{opacity:.5;cursor:not-allowed}
@keyframes fw-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 8px rgba(239,68,68,0)}}
@keyframes fw-fadeIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}

/* ── Tablet ──────────────────────────── */
@media(max-width:768px){
.fw-wrap{height:calc(100dvh - 52px);border-radius:0;border:none;max-width:100%}
.fw-header{padding:12px 16px;gap:10px}
.fw-title{font-size:15px}
.fw-chat{padding:16px 14px;gap:14px}
.fw-bubble{max-width:88%;font-size:14px;padding:10px 14px}
.fw-avatar{width:28px;height:28px;font-size:14px}
.fw-btns{padding:4px 14px 10px;gap:8px;flex-wrap:wrap}
.fw-btn{padding:10px 16px;font-size:13px;min-height:44px;flex:0 1 auto}
.fw-input-row{padding:10px 14px;gap:8px}
.fw-input{padding:10px 12px;font-size:16px}
.fw-mic,.fw-send{width:44px;height:44px}
}

/* ── Mobile Small (< 480px) ─────────── */
@media(max-width:480px){
.fw-wrap{height:calc(100dvh - 48px)}
.fw-header{padding:10px 12px;gap:8px}
.fw-title{font-size:14px}
.fw-phase{font-size:11px}
.fw-chat{padding:12px 10px;gap:10px}
.fw-msg{gap:8px}
.fw-avatar{width:26px;height:26px;font-size:13px}
.fw-bubble{max-width:90%;padding:10px 12px;font-size:13px;border-radius:14px}
.fw-btns{padding:4px 10px 8px;gap:6px}
.fw-btn{padding:9px 14px;font-size:12px;min-height:42px;border-radius:8px}
.fw-input-row{padding:8px 10px;gap:6px;padding-bottom:max(8px,env(safe-area-inset-bottom))}
.fw-input{padding:10px;font-size:16px;border-radius:8px}
.fw-mic,.fw-send{width:42px;height:42px;border-radius:8px}
}

/* ── iPhone safe area ────────────────── */
@supports(padding-bottom:env(safe-area-inset-bottom)){
.fw-input-row{padding-bottom:max(10px,env(safe-area-inset-bottom))}
}
`;
        document.head.appendChild(s);
    }
})();
