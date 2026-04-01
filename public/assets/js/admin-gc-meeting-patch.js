/**
 * glulando.de — Admin GC Meeting Patch v2.0
 * v2.0: + "Video + KI-Chat" Modus (Jitsi Meet)
 * Erweitert das Coaching-Formular um Session-Typ Auswahl.
 */

(function() {

    const obs = new MutationObserver(() => patchForm());
    obs.observe(document.body, { childList: true, subtree: true });

    function patchForm() {
        const aiCheck = document.getElementById('gc-ai-enabled');
        const titleField = document.getElementById('gc-title');
        if (!aiCheck || !titleField || document.getElementById('gc-meeting-section')) return;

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
                    <option value="internal">KI-Coaching (nur Chat)</option>
                    <option value="video_chat">\uD83C\uDFA5 Video + KI-Chat (Jitsi Meet)</option>
                    <option value="zoom">Zoom Meeting (externer Link)</option>
                    <option value="google_meet">Google Meet (externer Link)</option>
                    <option value="teams">Microsoft Teams (externer Link)</option>
                    <option value="custom">Anderer Link</option>
                </select>
                <div class="text-xs text-muted mt-1" id="gc-meeting-hint">KI-Agent beantwortet Fragen im Chat.</div>
            </div>
            <div class="form-group" id="gc-meeting-url-group" style="display:none;">
                <label>Meeting-Link *</label>
                <input class="form-input" type="url" id="gc-meeting-url" placeholder="https://meet.google.com/abc-def-ghi">
            </div>
            <div id="gc-video-info" style="display:none;background:linear-gradient(135deg,rgba(139,92,246,.06),rgba(59,130,246,.06));padding:10px;border-radius:8px;font-size:13px;margin-top:8px;">
                <strong>\uD83C\uDFA5 Video + KI-Chat</strong><br>
                Jitsi Meet wird eingebettet. Members sehen Video links, KI-Chat rechts.<br>
                KI-Coach h\u00f6rt mit und kann Fragen beantworten.<br>
                <span class="text-muted">Kostenlos, kein Account n\u00f6tig.</span>
            </div>`;
        insertAfter.after(section);

        const meetingType = document.getElementById('gc-meeting-type');
        const meetingUrlGroup = document.getElementById('gc-meeting-url-group');
        const videoInfo = document.getElementById('gc-video-info');
        const hint = document.getElementById('gc-meeting-hint');

        const hints = {
            internal: 'KI-Agent beantwortet Fragen im Chat.',
            video_chat: 'Video-Call + KI-Chat parallel. Bestes Coaching-Erlebnis!',
            zoom: 'Members werden zu Zoom weitergeleitet. KI wird deaktiviert.',
            google_meet: 'Members werden zu Google Meet weitergeleitet.',
            teams: 'Members werden zu Teams weitergeleitet.',
            custom: 'Members werden zum externen Link weitergeleitet.',
        };

        meetingType.addEventListener('change', () => {
            const val = meetingType.value;
            const isExternal = !['internal','video_chat'].includes(val);
            const isVideo = val === 'video_chat';

            meetingUrlGroup.style.display = isExternal ? '' : 'none';
            videoInfo.style.display = isVideo ? '' : 'none';
            hint.textContent = hints[val] || '';

            if (isExternal && aiCheck.checked) {
                aiCheck.checked = false;
                Toast.info('KI-Agent deaktiviert (externes Meeting)');
            }
            if (isVideo && !aiCheck.checked) {
                aiCheck.checked = true;
            }
        });

        aiCheck.addEventListener('change', () => {
            if (aiCheck.checked && !['internal','video_chat'].includes(meetingType.value)) {
                meetingType.value = 'internal';
                meetingUrlGroup.style.display = 'none';
                videoInfo.style.display = 'none';
            }
        });
    }

    // saveRoom patchen um Meeting-Daten mitzusenden
    const origSave = window.saveRoom;
    if (origSave) {
        window.saveRoom = async function(existingId) {
            // Zuerst normal speichern
            await origSave.apply(this, arguments);

            // Dann Meeting-Daten separat senden
            const meetingType = document.getElementById('gc-meeting-type');
            const meetingUrl = document.getElementById('gc-meeting-url');
            if (!meetingType) return;

            const roomId = existingId || window._lastCreatedRoomId;
            if (!roomId) return;

            try {
                await API.patch('/group-coaching/' + roomId + '/meeting', {
                    meeting_type: meetingType.value,
                    meeting_url: meetingUrl?.value || null,
                    video_enabled: meetingType.value === 'video_chat',
                });
            } catch (e) { /* Silent — Raum wurde schon gespeichert */ }
        };
    }

    // Member-Ansicht: Meeting-Banner fuer externe Links
    function patchMemberView() {
        const gcRoom = document.querySelector('.gc-room, [class*="group-coaching"]');
        if (!gcRoom || gcRoom.dataset.meetingPatched) return;
        const roomData = window._gcRoomData;
        if (!roomData || !roomData.meeting_url || roomData.meeting_type === 'internal' || roomData.meeting_type === 'video_chat') return;

        gcRoom.dataset.meetingPatched = '1';
        const labels = { zoom:'Zoom Meeting', google_meet:'Google Meet', teams:'Microsoft Teams', custom:'Meeting' };
        const label = labels[roomData.meeting_type] || 'Meeting';

        const banner = document.createElement('div');
        banner.style.cssText = 'background:linear-gradient(135deg,#3B82F6,#1D4ED8);color:#fff;padding:16px;border-radius:12px;margin:12px;text-align:center;';
        banner.innerHTML = `<div style="font-size:16px;font-weight:700;margin-bottom:8px;">${label} beitreten</div>
            <a href="${roomData.meeting_url}" target="_blank" rel="noopener" style="display:inline-block;background:#fff;color:#1D4ED8;padding:10px 24px;border-radius:8px;text-decoration:none;font-weight:600;">${label} starten</a>`;
        gcRoom.insertBefore(banner, gcRoom.firstChild);
    }

    setTimeout(patchMemberView, 1000);
    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(() => setTimeout(patchMemberView, 500));
    }
})();
