/**
 * admin-funnel-wizard.js v1.2
 * v1.2: Komplett neues Design — Chat-Bubbles, styled Buttons, Umlaute
 */
(function () {
    let wizardState = {};
    let wizardPhase = 'goal';
    let busy = false;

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
                    <button class="fw-back" onclick="Router.navigate('/admin/funnels')">\u2190 Zur\u00fcck</button>
                    <div>
                        <h2 class="fw-title">\u2728 Funnel-Wizard</h2>
                        <p class="fw-phase" id="wizard-phase-label">Ziel festlegen</p>
                    </div>
                </div>
                <div class="fw-chat" id="wizard-chat"></div>
                <div class="fw-btns" id="wizard-buttons"></div>
                <div class="fw-input-row">
                    <input class="fw-input" id="wizard-input" placeholder="Nachricht eingeben..." />
                    <button class="fw-send" id="wizard-send">Senden</button>
                </div>
            </div>`;

        document.getElementById('wizard-send').onclick = sendMessage;
        document.getElementById('wizard-input').addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
        });

        wizardState = {};
        wizardPhase = 'goal';
        await sendToWizard('', null);
    });

    function addMsg(text, isBot = true) {
        const chat = document.getElementById('wizard-chat');
        if (!chat) return;
        const div = document.createElement('div');
        div.className = isBot ? 'fw-msg fw-msg-bot' : 'fw-msg fw-msg-user';
        if (isBot) {
            div.innerHTML = '<div class="fw-avatar">\uD83C\uDFAF</div><div class="fw-bubble fw-bubble-bot">' + formatText(text) + '</div>';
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
            btn.onclick = () => { if (busy) return; const val = typeof opt === 'string' ? opt : opt.value; addMsg(val, false); sendToWizard(val, null); };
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
            addMsg('Fertig! Dein Funnel hat **' + (d.steps||0) + ' Steps** und ist bereit.\n\nGesch\u00e4tzte Credits: **' + (d.credits||0) + ' Credits**', true);
            renderButtons([
                { label: 'Canvas \u00f6ffnen', action: '_open', primary: true },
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
            goal: 'Ziel festlegen', niche: 'Nische w\u00e4hlen', price: 'Preisrahmen',
            phone: 'Telefonie', payment: 'Zahlung', preview: 'Vorschau',
            confirm: 'Best\u00e4tigung', creating: 'Wird erstellt...',
        };
        const el = document.getElementById('wizard-phase-label');
        if (el) el.textContent = labels[wizardPhase] || wizardPhase;
    }

    function injectStyles() {
        if (document.getElementById('fw-css')) return;
        const s = document.createElement('style');
        s.id = 'fw-css';
        s.textContent = `
.fw-wrap{display:flex;flex-direction:column;height:calc(100vh - 60px);max-width:680px;margin:0 auto;background:#fff;border-radius:16px;border:1px solid #e2e8f0;overflow:hidden}
.fw-header{display:flex;align-items:center;gap:12px;padding:16px 20px;border-bottom:1px solid #e2e8f0;background:#fafbfc}
.fw-back{background:none;border:none;color:#64748b;cursor:pointer;font-size:14px;padding:4px 8px;border-radius:6px}
.fw-back:hover{background:#f1f5f9;color:#1e293b}
.fw-title{font-size:16px;font-weight:700;color:#1e293b;margin:0}
.fw-phase{font-size:12px;color:#94a3b8;margin:2px 0 0}
.fw-chat{flex:1;overflow-y:auto;padding:20px;display:flex;flex-direction:column;gap:16px}
.fw-msg{display:flex;gap:10px;align-items:flex-start}
.fw-msg-user{justify-content:flex-end}
.fw-avatar{width:32px;height:32px;border-radius:50%;background:#ede9fe;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0}
.fw-bubble{max-width:85%;padding:12px 16px;border-radius:16px;font-size:13px;line-height:1.6}
.fw-bubble-bot{background:#f8fafc;border:1px solid #e2e8f0;border-bottom-left-radius:4px;color:#1e293b}
.fw-bubble-user{background:#6366f1;color:#fff;border-bottom-right-radius:4px}
.fw-btns{display:flex;flex-wrap:wrap;gap:8px;padding:0 20px 12px}
.fw-btn{padding:10px 18px;border-radius:10px;border:1.5px solid #e2e8f0;background:#fff;color:#334155;font-size:13px;font-weight:500;cursor:pointer;transition:all .15s}
.fw-btn:hover{border-color:#6366f1;color:#6366f1;background:#f5f3ff}
.fw-btn-primary{background:#6366f1;color:#fff;border-color:#6366f1}
.fw-btn-primary:hover{background:#4f46e5;border-color:#4f46e5}
.fw-input-row{display:flex;gap:8px;padding:16px 20px;border-top:1px solid #e2e8f0;background:#fafbfc}
.fw-input{flex:1;padding:10px 16px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:13px;outline:none;font-family:inherit}
.fw-input:focus{border-color:#6366f1}
.fw-send{padding:10px 20px;border-radius:10px;border:none;background:#6366f1;color:#fff;font-size:13px;font-weight:600;cursor:pointer}
.fw-send:hover{background:#4f46e5}
.fw-send:disabled{opacity:.5;cursor:not-allowed}
@media(max-width:768px){.fw-wrap{height:calc(100vh - 52px);border-radius:0;border:none}}
`;
        document.head.appendChild(s);
    }
})();
