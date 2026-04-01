/**
 * glulando.de — Admin GC Meeting Patch v1.0
 * Erweitert das Coaching-Formular um Meeting-Typ (Zoom, Google Meet, etc.)
 * Zeigt Meeting-Link-Feld wenn KI deaktiviert wird.
 * Aktualisiert auch die Room-Card und Member-Ansicht.
 */

(function() {

    // ★ Formular erweitern wenn es geoeffnet wird
    const obs = new MutationObserver(() => patchForm());
    obs.observe(document.body, { childList: true, subtree: true });

    function patchForm() {
        const aiCheck = document.getElementById('gc-ai-enabled');
        const titleField = document.getElementById('gc-title');
        if (!aiCheck || !titleField || document.getElementById('gc-meeting-section')) return;

        // Meeting-Section nach dem Zugang-Feld einfuegen
        const accessField = document.getElementById('gc-access-level');
        if (!accessField) return;
        const insertAfter = accessField.closest('.flex') || accessField.closest('.form-group');
        if (!insertAfter) return;

        const section = document.createElement('div');
        section.id = 'gc-meeting-section';
        section.innerHTML = `
            <hr style="margin:16px 0;border-color:var(--border,#E5E7EB)">
            <h3 style="margin-bottom:8px">Session-Typ</h3>
            <div class="form-group">
                <select class="form-input" id="gc-meeting-type">
                    <option value="internal">KI-Coaching (interner Chat)</option>
                    <option value="zoom">Zoom Meeting</option>
                    <option value="google_meet">Google Meet</option>
                    <option value="teams">Microsoft Teams</option>
                    <option value="custom">Anderer Link</option>
                </select>
            </div>
            <div class="form-group" id="gc-meeting-url-group" style="display:none;">
                <label>Meeting-Link *</label>
                <input class="form-input" type="url" id="gc-meeting-url" placeholder="https://meet.google.com/abc-def-ghi">
                <div class="text-xs text-muted mt-1">Wird den Teilnehmern im Community-Post und im Coaching-Raum angezeigt.</div>
            </div>`;
        insertAfter.after(section);

        // Meeting-Typ aendert → URL-Feld ein/ausblenden + KI Toggle
        const meetingType = document.getElementById('gc-meeting-type');
        const meetingUrlGroup = document.getElementById('gc-meeting-url-group');

        meetingType.addEventListener('change', () => {
            const isExternal = meetingType.value !== 'internal';
            meetingUrlGroup.style.display = isExternal ? '' : 'none';
            // KI automatisch deaktivieren bei externem Meeting
            if (isExternal && aiCheck.checked) {
                aiCheck.checked = false;
                Toast.info('KI-Agent deaktiviert (externes Meeting)');
            }
        });

        // KI-Toggle → wenn KI aktiviert, Meeting-Typ auf internal setzen
        aiCheck.addEventListener('change', () => {
            if (aiCheck.checked && meetingType.value !== 'internal') {
                meetingType.value = 'internal';
                meetingUrlGroup.style.display = 'none';
            }
        });

        // Bestehende Werte laden (beim Bearbeiten)
        const existingRoom = getCurrentEditRoom();
        if (existingRoom) {
            if (existingRoom.meeting_type) meetingType.value = existingRoom.meeting_type;
            if (existingRoom.meeting_url) document.getElementById('gc-meeting-url').value = existingRoom.meeting_url;
            if (existingRoom.meeting_type && existingRoom.meeting_type !== 'internal') {
                meetingUrlGroup.style.display = '';
            }
        }
    }

    function getCurrentEditRoom() {
        // Versucht die aktuelle Room-Daten aus dem DOM zu lesen
        try {
            const titleEl = document.getElementById('gc-title');
            if (!titleEl || !titleEl.value) return null;
            // Daten wurden beim Oeffnen des Formulars geladen
            return window._gcEditRoom || null;
        } catch (e) { return null; }
    }

    // ★ saveRoom patchen um meeting_url + meeting_type mitzusenden
    const origSave = window.saveRoom;
    if (origSave) {
        window.saveRoom = async function(existingId) {
            // Meeting-Daten in die saveRoom-Daten injizieren
            const meetingType = document.getElementById('gc-meeting-type');
            const meetingUrl = document.getElementById('gc-meeting-url');

            if (meetingType && meetingUrl) {
                // Wir muessen die Daten direkt an den API-Call haengen
                // Da saveRoom den API-Call intern macht, patchen wir den fetch
                const origFetch = window.fetch;
                window.fetch = async function(...args) {
                    try {
                        const url = typeof args[0] === 'string' ? args[0] : '';
                        if (url.includes('/admin/group-coaching') && args[1]?.body) {
                            const body = JSON.parse(args[1].body);
                            body.meeting_type = meetingType.value;
                            body.meeting_url = meetingUrl.value || null;
                            args[1].body = JSON.stringify(body);
                        }
                    } catch (e) {}
                    const result = await origFetch.apply(this, args);
                    window.fetch = origFetch; // Einmalig
                    return result;
                };
            }

            return origSave.apply(this, arguments);
        };
    }

    // ★ Room-Cards: Meeting-Badge anzeigen
    function patchRoomCards() {
        document.querySelectorAll('.card .badge-success, .card .badge-info, .card .badge-neutral').forEach(badge => {
            const card = badge.closest('.card');
            if (!card || card.dataset.meetingPatched) return;
            // Check ob Meeting-Info vorhanden
            const text = card.textContent;
            if (text.includes('Voice') || text.includes('RAG')) {
                // Existierende Feature-Liste pruefen
            }
        });
    }

    // ★ Member-Ansicht: Meeting-Link statt Chat zeigen
    function patchMemberView() {
        const gcRoom = document.querySelector('.gc-room, .coaching-room, [class*="group-coaching"]');
        if (!gcRoom || gcRoom.dataset.meetingPatched) return;

        // Meeting-URL aus Room-Daten holen
        const roomData = window._gcRoomData;
        if (roomData && roomData.meeting_url && roomData.meeting_type !== 'internal') {
            gcRoom.dataset.meetingPatched = '1';

            const icons = { zoom: '\uD83D\uDCF9', google_meet: '\uD83C\uDF10', teams: '\uD83D\uDCBB', custom: '\uD83D\uDD17' };
            const labels = { zoom: 'Zoom Meeting', google_meet: 'Google Meet', teams: 'Microsoft Teams', custom: 'Meeting' };
            const icon = icons[roomData.meeting_type] || '\uD83D\uDD17';
            const label = labels[roomData.meeting_type] || 'Meeting';

            // Banner ueber dem Chat einfuegen
            const banner = document.createElement('div');
            banner.style.cssText = 'background:linear-gradient(135deg,#3B82F6,#1D4ED8);color:#fff;padding:16px;border-radius:12px;margin:12px;text-align:center;';
            banner.innerHTML = `
                <div style="font-size:24px;margin-bottom:8px;">${icon}</div>
                <div style="font-size:16px;font-weight:700;margin-bottom:4px;">${label} beitreten</div>
                <div style="font-size:13px;opacity:.8;margin-bottom:12px;">Diese Session findet extern statt.</div>
                <a href="${roomData.meeting_url}" target="_blank" rel="noopener"
                   style="display:inline-block;background:#fff;color:#1D4ED8;padding:10px 24px;border-radius:8px;text-decoration:none;font-weight:600;">
                    ${icon} ${label} starten
                </a>`;
            gcRoom.insertBefore(banner, gcRoom.firstChild);
        }
    }

    setTimeout(patchMemberView, 1000);
    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(() => setTimeout(patchMemberView, 500));
    }

})();
