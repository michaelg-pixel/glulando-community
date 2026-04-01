/**
 * glulando.de — Group Coaching Community Post Patch v1.0
 * Rendert [gc-rsvp:ID] und [gc-join:ID] Marker in Community-Posts
 * als klickbare RSVP- und Beitreten-Buttons.
 */

(function() {

    // Community-Feed beobachten und Coaching-Posts patchen
    function patchCoachingPosts() {
        document.querySelectorAll('.post-content, .feed-post-content, [class*="post"] p, .card-body').forEach(el => {
            if (el.dataset.gcPatched) return;
            const html = el.innerHTML || '';

            // [gc-rsvp:ID] → RSVP-Button
            if (html.includes('[gc-rsvp:')) {
                el.innerHTML = html.replace(/\[gc-rsvp:(\d+)\]/g, (_, id) => {
                    return `<div class="gc-action-block" data-gc-id="${id}" data-gc-mode="rsvp">
                        <div class="gc-action-bar">
                            <button class="gc-rsvp-btn" onclick="GcPostActions.register(${id}, this)"
                                style="background:linear-gradient(135deg,#10B981,#059669);color:#fff;border:0;padding:10px 20px;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer;width:100%;">
                                \u2705 Platz reservieren
                            </button>
                        </div>
                        <div class="gc-rsvp-info" style="display:flex;justify-content:space-between;align-items:center;margin-top:6px;font-size:12px;color:var(--text-muted);">
                            <span class="gc-count" id="gc-count-${id}">L\u00e4dt...</span>
                            <a href="#" onclick="Router.navigate('/group-coaching/${id}');return false;" style="color:var(--primary);text-decoration:none;font-weight:500;">Details \u2192</a>
                        </div>
                    </div>`;
                });
                el.dataset.gcPatched = '1';
                // Status laden
                const ids = [...el.querySelectorAll('[data-gc-id]')].map(b => b.dataset.gcId);
                ids.forEach(id => GcPostActions.loadStatus(id));
            }

            // [gc-join:ID] → Beitreten-Button (LIVE)
            if (html.includes('[gc-join:')) {
                el.innerHTML = html.replace(/\[gc-join:(\d+)\]/g, (_, id) => {
                    return `<div class="gc-action-block" data-gc-id="${id}" data-gc-mode="join">
                        <button onclick="Router.navigate('/group-coaching/${id}')"
                            style="background:linear-gradient(135deg,#EF4444,#DC2626);color:#fff;border:0;padding:12px 20px;border-radius:10px;font-size:15px;font-weight:700;cursor:pointer;width:100%;animation:gc-pulse 2s infinite;">
                            \uD83D\uDD34 Jetzt beitreten
                        </button>
                    </div>`;
                });
                el.dataset.gcPatched = '1';
            }
        });
    }

    // ★ Auch /group-coaching/ID als Plaintext in Links umwandeln
    function patchPlainLinks() {
        document.querySelectorAll('.post-content, .feed-post-content, .card-body').forEach(el => {
            if (el.dataset.gcLinkPatched) return;
            const html = el.innerHTML || '';
            if (html.includes('/group-coaching/') && !html.includes('gc-action-block') && !html.includes('href')) {
                el.innerHTML = html.replace(/(?:👉\s*)?(?:Jetzt beitreten:\s*)?\/group-coaching\/(\d+)/g, (_, id) => {
                    return `<a href="#" onclick="Router.navigate('/group-coaching/${id}');return false;"
                        style="display:inline-block;background:var(--primary);color:#fff;padding:8px 16px;border-radius:8px;text-decoration:none;font-weight:600;margin-top:4px;">
                        \uD83D\uDC49 Zur Session</a>`;
                });
                el.dataset.gcLinkPatched = '1';
            }
        });
    }

    // RSVP-Aktionen
    window.GcPostActions = {
        async loadStatus(roomId) {
            const res = await API.get('/group-coaching/' + roomId + '/rsvp-status');
            if (!res) return;
            const countEl = document.getElementById('gc-count-' + roomId);
            const block = document.querySelector('[data-gc-id="' + roomId + '"][data-gc-mode="rsvp"]');
            if (!block) return;
            const btn = block.querySelector('.gc-rsvp-btn');

            const max = res.max_participants || '\u221E';
            if (countEl) countEl.textContent = res.participant_count + '/' + max + ' angemeldet';

            if (res.registered) {
                btn.innerHTML = '\u2705 Angemeldet \u2014 Abmelden?';
                btn.style.background = 'var(--bg-secondary)';
                btn.style.color = 'var(--text-primary)';
                btn.style.border = '2px solid var(--success)';
                btn.onclick = function() { GcPostActions.unregister(roomId, btn); };
            }

            // Session laeuft bereits → Button aendern
            if (res.room_status === 'live') {
                btn.innerHTML = '\uD83D\uDD34 Jetzt beitreten';
                btn.style.background = 'linear-gradient(135deg,#EF4444,#DC2626)';
                btn.style.color = '#fff';
                btn.style.border = '0';
                btn.onclick = function() { Router.navigate('/group-coaching/' + roomId); };
            }
        },

        async register(roomId, btn) {
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.post('/group-coaching/' + roomId + '/register');
            if (res && res.success !== false) {
                Toast.success(res.waitlisted ? 'Auf Warteliste (Pos. ' + res.position + ')' : 'Platz reserviert!');
                this.loadStatus(roomId);
            } else {
                Toast.error(res?.message || res?.error || 'Fehler');
                btn.disabled = false;
                btn.innerHTML = '\u2705 Platz reservieren';
            }
        },

        async unregister(roomId, btn) {
            if (!confirm('Platz wirklich aufgeben?')) return;
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.del('/group-coaching/' + roomId + '/register');
            Toast.success('Abgemeldet');
            this.loadStatus(roomId);
        }
    };

    // Pulse-Animation fuer LIVE-Button
    const style = document.createElement('style');
    style.textContent = `
        @keyframes gc-pulse { 0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)} 50%{box-shadow:0 0 0 10px rgba(239,68,68,0)} }
        .gc-action-block { margin: 8px 0; }
    `;
    document.head.appendChild(style);

    // MutationObserver: Neue Posts im Feed erkennen
    const obs = new MutationObserver(() => { patchCoachingPosts(); patchPlainLinks(); });
    obs.observe(document.body, { childList: true, subtree: true });

    // Initial + bei Navigation
    setTimeout(() => { patchCoachingPosts(); patchPlainLinks(); }, 500);
    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(() => setTimeout(() => { patchCoachingPosts(); patchPlainLinks(); }, 300));
    }

})();
