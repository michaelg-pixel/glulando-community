/**
 * glulando — Bubble Buddy Suggestions v1.0
 * Zeigt pending Buddy-Vorschlaege als Chips in der Bubble.
 * Pollt alle 10 Minuten.
 */

const BubbleBuddies = {
    _interval: null,
    _shown: new Set(),

    start() {
        this.check();
        this._interval = setInterval(() => this.check(), 600000); // 10 Min
    },

    stop() {
        if (this._interval) clearInterval(this._interval);
    },

    async check() {
        if (!BubbleAgent?.initialized) return;
        try {
            const res = await API.get('/bubble/buddies');
            const buddies = res?.buddies || [];
            for (const b of buddies) {
                if (this._shown.has(b.id)) continue;
                this._shown.add(b.id);
                this.showSuggestion(b);
            }
        } catch(_) {}
    },

    showSuggestion(buddy) {
        if (!BubbleAgent.panelOpen) {
            BubbleAgent.showBadge(1);
            return;
        }

        const name = buddy.buddy_first_name || buddy.buddy_name || 'Mitglied';
        const reason = buddy.match_reason || 'aehnliches Thema';
        const html = '<div style="background:rgba(99,102,241,.1);border:1px solid rgba(99,102,241,.3);border-radius:12px;padding:12px;margin:4px 0;">' +
            '<div style="font-size:11px;color:var(--bubble-proactive,#f59e0b);font-weight:600;margin-bottom:4px;">Buddy-Vorschlag</div>' +
            '<div style="font-size:13px;margin-bottom:8px;">' + H.esc(name) + ' hat ein aehnliches Thema. Wollt ihr euch austauschen?</div>' +
            '<div style="font-size:11px;color:var(--text-muted,#94A3B8);margin-bottom:8px;">' + H.esc(reason) + '</div>' +
            '<div style="display:flex;gap:8px;">' +
            '<button class="buddy-accept" data-id="' + buddy.id + '" style="flex:1;padding:6px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:8px;cursor:pointer;font-size:12px;">Verbinden</button>' +
            '<button class="buddy-reject" data-id="' + buddy.id + '" style="flex:1;padding:6px;background:rgba(255,255,255,.06);color:var(--text-muted);border:1px solid rgba(255,255,255,.1);border-radius:8px;cursor:pointer;font-size:12px;">Nein danke</button>' +
            '</div></div>';

        const msgEl = BubbleAgent.addMessage(html, 'ai');
        if (!msgEl) return;

        msgEl.querySelector('.buddy-accept')?.addEventListener('click', async (e) => {
            const id = e.target.dataset.id;
            await API.post('/bubble/buddies/' + id + '/respond', { response: 'accepted' });
            e.target.closest('div[style*="background:rgba(99"]').innerHTML =
                '<div style="color:#22c55e;font-size:13px;font-weight:600;">Verbunden! Schau in deine Nachrichten.</div>';
            Toast?.success?.('Buddy verbunden!');
        });

        msgEl.querySelector('.buddy-reject')?.addEventListener('click', async (e) => {
            const id = e.target.dataset.id;
            await API.post('/bubble/buddies/' + id + '/respond', { response: 'rejected' });
            e.target.closest('div[style*="background:rgba(99"]').style.opacity = '0.4';
            e.target.closest('div[style*="background:rgba(99"]').innerHTML =
                '<div style="font-size:12px;color:var(--text-muted);">Kein Problem!</div>';
        });
    }
};

// Auto-Start
const _origCheckRoute4 = BubbleAgent.checkRoute.bind(BubbleAgent);
BubbleAgent.checkRoute = async function() {
    await _origCheckRoute4();
    if (BubbleAgent.initialized) BubbleBuddies.start();
    else BubbleBuddies.stop();
};
