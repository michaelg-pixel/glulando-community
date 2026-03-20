/**
 * admin-funnel-wizard.js v1.0 — Funnel KI-Wizard Chat-UI
 * Chat-basierter Wizard mit Buttons, Freitext, Credit-Vorschau
 */
(function () {
    let wizardState = {};
    let wizardPhase = 'goal';
    let busy = false;

    Router.add('/admin/funnels/wizard', async () => {
        Layout.setTitle('Funnel-Wizard');
        const main = document.getElementById('main-content');
        main.innerHTML = `
            <div class="flex flex-col h-full max-w-2xl mx-auto">
                <div class="flex items-center gap-3 p-4 border-b bg-white">
                    <button onclick="Router.navigate('/admin/funnels')" class="text-gray-400 hover:text-gray-700">&larr;</button>
                    <div>
                        <h2 class="font-semibold text-sm">Funnel-Wizard</h2>
                        <p class="text-xs text-gray-400" id="wizard-phase-label">Ziel festlegen</p>
                    </div>
                </div>
                <div id="wizard-chat" class="flex-1 overflow-y-auto p-4 space-y-4" style="min-height:300px"></div>
                <div id="wizard-buttons" class="px-4 pb-2 flex flex-wrap gap-2"></div>
                <div class="p-4 border-t bg-white flex gap-2">
                    <input id="wizard-input" class="flex-1 border rounded-xl px-4 py-2.5 text-sm" placeholder="Nachricht eingeben..." />
                    <button id="wizard-send" class="bg-blue-600 text-white px-4 py-2.5 rounded-xl text-sm font-medium">Senden</button>
                </div>
            </div>`;

        document.getElementById('wizard-send').onclick = sendMessage;
        document.getElementById('wizard-input').addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
        });

        // Initial greet
        wizardState = {};
        wizardPhase = 'goal';
        await sendToWizard('', null);
    });

    function addMsg(text, isBot = true) {
        const chat = document.getElementById('wizard-chat');
        const div = document.createElement('div');
        div.className = isBot
            ? 'flex gap-3 items-start'
            : 'flex gap-3 items-start justify-end';
        const bubble = document.createElement('div');
        bubble.className = isBot
            ? 'bg-white border rounded-2xl rounded-tl-md px-4 py-3 text-sm max-w-[85%] shadow-sm'
            : 'bg-blue-600 text-white rounded-2xl rounded-tr-md px-4 py-3 text-sm max-w-[85%]';
        bubble.innerHTML = formatText(text);
        if (isBot) {
            div.innerHTML = '<div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center text-sm flex-shrink-0">&#x1F3AF;</div>';
        }
        div.appendChild(bubble);
        chat.appendChild(div);
        chat.scrollTop = chat.scrollHeight;
    }

    function formatText(t) {
        return (t || '')
            .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
            .replace(/\n/g, '<br>');
    }

    function renderButtons(buttons) {
        const wrap = document.getElementById('wizard-buttons');
        wrap.innerHTML = '';
        if (!buttons || !buttons.length) return;
        buttons.forEach(b => {
            const btn = document.createElement('button');
            btn.className = b.primary
                ? 'bg-blue-600 text-white px-4 py-2 rounded-xl text-sm font-medium hover:bg-blue-700 transition'
                : 'border border-gray-300 px-4 py-2 rounded-xl text-sm hover:bg-gray-50 transition';
            btn.textContent = b.label;
            btn.onclick = () => {
                if (busy) return;
                addMsg(b.label, false);
                sendToWizard('', b.action);
            };
            wrap.appendChild(btn);
        });
    }

    function renderOptions(options) {
        if (!options || !options.length) return;
        const wrap = document.getElementById('wizard-buttons');
        options.forEach(opt => {
            const btn = document.createElement('button');
            btn.className = 'border border-gray-300 px-4 py-2 rounded-xl text-sm hover:bg-gray-50 transition';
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
        const msg = input.value.trim();
        if (!msg) return;
        input.value = '';
        addMsg(msg, false);
        await sendToWizard(msg, null);
    }

    async function sendToWizard(message, action) {
        busy = true;
        document.getElementById('wizard-buttons').innerHTML = '';
        const sendBtn = document.getElementById('wizard-send');
        if (sendBtn) sendBtn.disabled = true;

        try {
            const res = await API.post('/admin/funnels/wizard/chat', {
                message, action, phase: wizardPhase, state: wizardState,
            });
            const d = res.data || res;
            wizardState = d.state || wizardState;
            wizardPhase = d.phase || wizardPhase;
            updatePhaseLabel();

            if (d.reply) addMsg(d.reply, true);
            if (d.buttons) renderButtons(d.buttons);
            if (d.options) renderOptions(d.options);

            // Auto-Trigger: KI generiert
            if (d.auto_action) {
                setTimeout(() => sendToWizard('', d.auto_action), 500);
                return;
            }

            // Trigger Create
            if (d.trigger_create) {
                await createFunnel();
            }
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
            const d = res.data || res;
            addMsg(`Fertig! Dein Funnel hat **${d.steps} Steps** und ist bereit.\n\nGeschaetzte Credits fuer KI-Generierung: **${d.credits} Credits**`, true);
            renderButtons([
                { label: 'Canvas oeffnen', action: '_open', primary: true },
                { label: 'Zur Funnel-Liste', action: '_list' },
            ]);
            // Override button handlers for navigation
            const wrap = document.getElementById('wizard-buttons');
            const btns = wrap.querySelectorAll('button');
            if (btns[0]) btns[0].onclick = () => Router.navigate('/admin/funnels/' + d.funnel_id);
            if (btns[1]) btns[1].onclick = () => Router.navigate('/admin/funnels');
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
})();
