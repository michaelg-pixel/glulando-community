/**
 * glulando — Bubble Editor Tools v1.0
 * Co-Editor Tools im Bubble-Panel.
 * Zeigt "Verbessern" Button wenn User Text markiert oder schreibt.
 */

const BubbleEditor = {
    TOOLS: [
        { id:'improve_post', label:'Text verbessern', icon:'&#9998;' },
        { id:'expand_idea', label:'Idee erweitern', icon:'&#128161;' },
        { id:'formulate_question', label:'Frage formulieren', icon:'&#10067;' },
        { id:'summarize_notes', label:'Zusammenfassen', icon:'&#128196;' },
    ],

    /** Editor-Toolbar in der Bubble anzeigen */
    showTools(existingText) {
        if (!BubbleAgent?.panelOpen) return;

        let toolbar = document.getElementById('bubble-editor-toolbar');
        if (toolbar) toolbar.remove();

        toolbar = document.createElement('div');
        toolbar.id = 'bubble-editor-toolbar';
        toolbar.style.cssText = 'display:flex;gap:6px;flex-wrap:wrap;padding:8px 12px;background:rgba(99,102,241,.08);border-radius:10px;margin:8px 0;';

        this.TOOLS.forEach(tool => {
            const btn = document.createElement('button');
            btn.style.cssText = 'padding:6px 10px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);border-radius:8px;color:#e2e8f0;cursor:pointer;font-size:11px;transition:all .2s;display:flex;align-items:center;gap:4px;';
            btn.innerHTML = tool.icon + ' ' + tool.label;
            btn.addEventListener('click', () => this.execute(tool.id, existingText));
            toolbar.appendChild(btn);
        });

        const chatArea = document.querySelector('.bubble-messages') || document.querySelector('.bubble-chat-area');
        if (chatArea) chatArea.appendChild(toolbar);
    },

    async execute(toolId, text) {
        if (!text || text.length < 5) {
            Toast?.info?.('Bitte gib zuerst einen Text ein.');
            return;
        }

        BubbleAgent.setState('thinking');
        BubbleAgent.addMessage('Arbeite daran... &#9998;', 'ai');

        try {
            const res = await API.post('/bubble/editor', { type: toolId, text: text.substring(0, 2000) });
            if (res?.result) {
                const html = '<div style="background:rgba(99,102,241,.08);border-left:3px solid var(--primary,#6366f1);padding:10px 12px;border-radius:0 8px 8px 0;margin:4px 0;">' +
                    '<div style="font-size:10px;color:var(--primary,#6366f1);font-weight:600;margin-bottom:4px;">CO-EDITOR</div>' +
                    '<div style="font-size:13px;white-space:pre-wrap;">' + H.esc(res.result) + '</div>' +
                    '<button class="bubble-copy-result" style="margin-top:8px;padding:4px 12px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:6px;font-size:11px;cursor:pointer;">Kopieren</button>' +
                    '</div>';
                const el = BubbleAgent.addMessage(html, 'ai');
                el?.querySelector('.bubble-copy-result')?.addEventListener('click', async () => {
                    try {
                        await navigator.clipboard.writeText(res.result);
                        Toast?.success?.('In Zwischenablage kopiert!');
                    } catch(_) {
                        // Fallback
                        const ta = document.createElement('textarea');
                        ta.value = res.result; document.body.appendChild(ta);
                        ta.select(); document.execCommand('copy'); ta.remove();
                        Toast?.success?.('Kopiert!');
                    }
                });
            }
        } catch(e) {
            BubbleAgent.addMessage('Konnte den Text leider nicht verarbeiten.', 'ai');
        }

        BubbleAgent.setState('idle');
        document.getElementById('bubble-editor-toolbar')?.remove();
    }
};

// Auto-Show: wenn User "/editor" oder "verbessere" tippt
const _origSend = BubbleAgent.send?.bind(BubbleAgent);
if (_origSend) {
    BubbleAgent.send = function(msg) {
        const lower = msg?.toLowerCase() || '';
        if (lower === '/editor' || lower === '/edit') {
            BubbleEditor.showTools('');
            return;
        }
        if (lower.startsWith('verbessere:') || lower.startsWith('improve:')) {
            const text = msg.substring(msg.indexOf(':') + 1).trim();
            if (text) { BubbleEditor.execute('improve_post', text); return; }
        }
        _origSend(msg);
    };
}
