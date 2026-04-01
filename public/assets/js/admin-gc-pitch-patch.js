/**
 * glulando.de — Admin GC Auto-Pitch Patch v1.0
 * Automatischer KI-Pitch wenn Session endet.
 * Hooked in den Status-Wechsel "ended" und triggert Kurs-Empfehlung.
 * Members koennen Fragen zum empfohlenen Kurs stellen.
 */

(function() {

    // ★ Hook: Wenn Session auf "ended" gesetzt wird → Pitch triggern
    const origFetch = window.fetch;
    window.fetch = async function(...args) {
        const response = await origFetch.apply(this, args);

        // Nur bei Status-Update auf "ended" reagieren
        try {
            const url = typeof args[0] === 'string' ? args[0] : args[0]?.url || '';
            const body = args[1]?.body;
            if (url.includes('/admin/group-coaching/') && url.includes('/status') && body) {
                const data = typeof body === 'string' ? JSON.parse(body) : body;
                if (data?.status === 'ended') {
                    const match = url.match(/group-coaching\/(\d+)\/status/);
                    if (match) {
                        const roomId = match[1];
                        setTimeout(() => triggerAutoPitch(roomId), 2000); // 2s warten bis Summary fertig
                    }
                }
            }
        } catch (e) { /* silent */ }

        return response;
    };

    async function triggerAutoPitch(roomId) {
        // Pruefen ob auto_pitch aktiviert ist
        const preview = await API.get('/group-coaching/' + roomId + '/pitch-preview');
        if (!preview?.room?.auto_pitch_enabled || !preview?.can_pitch) return;

        Toast.info('KI analysiert Session f\u00fcr Kursempfehlung...');

        const result = await API.post('/group-coaching/' + roomId + '/pitch');
        if (result?.message_id) {
            Toast.success('Kursempfehlung gesendet! (' + result.courses_recommended + ' Kurse)');
        }
    }

    // ★ Kurs-Frage-Button in Coaching-Room Nachrichten injizieren
    function patchPitchMessages() {
        document.querySelectorAll('.gc-message[data-role="assistant"], .coaching-msg.assistant').forEach(el => {
            if (el.dataset.pitchPatched) return;
            const text = el.textContent || '';

            // Erkennt Pitch-Nachrichten anhand von Keywords
            if ((text.includes('empfehle') || text.includes('Kurs') || text.includes('Videokurs') || text.includes('Lektion'))
                && (text.includes('Session') || text.includes('Coaching') || text.includes('gelernt') || text.includes('passt'))
                && text.length > 100) {

                // Kurs-Frage-Button hinzufuegen
                const btn = document.createElement('div');
                btn.style.cssText = 'margin-top:8px;padding-top:8px;border-top:1px solid rgba(0,0,0,.1);';
                btn.innerHTML = `
                    <div style="font-size:12px;color:var(--text-muted);margin-bottom:6px;">Fragen zum empfohlenen Kurs?</div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                        <button class="gc-ask-btn" data-q="Was lerne ich in dem Kurs genau?" style="font-size:12px;padding:4px 10px;border-radius:12px;border:1px solid var(--border);background:var(--bg-secondary);cursor:pointer;">Was lerne ich?</button>
                        <button class="gc-ask-btn" data-q="Wie lang dauert der Kurs?" style="font-size:12px;padding:4px 10px;border-radius:12px;border:1px solid var(--border);background:var(--bg-secondary);cursor:pointer;">Wie lang?</button>
                        <button class="gc-ask-btn" data-q="Ist der Kurs für Anfänger geeignet?" style="font-size:12px;padding:4px 10px;border-radius:12px;border:1px solid var(--border);background:var(--bg-secondary);cursor:pointer;">F\u00fcr Anf\u00e4nger?</button>
                    </div>`;
                el.appendChild(btn);
                el.dataset.pitchPatched = '1';

                // Klick-Handler fuer Quick-Fragen
                btn.querySelectorAll('.gc-ask-btn').forEach(b => {
                    b.addEventListener('click', async () => {
                        const question = b.dataset.q;
                        b.disabled = true; b.textContent = '...';
                        const roomId = getCurrentRoomId();
                        if (!roomId) return;
                        const res = await API.post('/group-coaching/' + roomId + '/course-question', { question });
                        if (res?.answer) {
                            Toast.success('Antwort erhalten');
                            // Page refresh um neue Nachricht zu sehen
                            if (typeof window._gcRefresh === 'function') window._gcRefresh();
                        } else {
                            Toast.error('Keine Antwort');
                        }
                        b.disabled = false; b.textContent = b.dataset.q.substring(0, 20) + '...';
                    });
                });
            }
        });
    }

    function getCurrentRoomId() {
        const path = location.pathname;
        const match = path.match(/group-coaching\/(\d+)/);
        return match ? match[1] : null;
    }

    // MutationObserver fuer neue Nachrichten
    const obs = new MutationObserver(() => patchPitchMessages());
    obs.observe(document.body, { childList: true, subtree: true });
    setTimeout(patchPitchMessages, 1000);

    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(() => setTimeout(patchPitchMessages, 500));
    }

})();
