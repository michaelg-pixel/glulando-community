/**
 * PageAdminGroupCoaching.js
 * 
 * Admin-Verwaltung fuer Gruppen-Coaching-Raeume
 * Features: Raeume erstellen, Live-Moderation, Teilnehmer-Verwaltung, Hand-Raise Queue
 * 
 * Route: /admin/group-coaching
 */

function PageAdminGroupCoaching() {
    var rooms = [];
    var activeRoom = null;
    var moderationPolling = null;

    var container = document.getElementById('app-content');
    loadRooms();

    async function loadRooms() {
        container.innerHTML = '<div class="loading">Lade Coaching-Raeume...</div>';
        try {
            var res = await API.get('/admin/group-coaching');
            rooms = res.rooms || [];
            renderRoomList();
        } catch (err) {
            container.innerHTML = '<div class="error">Fehler: ' + escHtml(err.message) + '</div>';
        }
    }

    function renderRoomList() {
        var liveRooms = rooms.filter(function(r) { return r.status === 'live'; });
        var scheduledRooms = rooms.filter(function(r) { return r.status === 'scheduled'; });
        var otherRooms = rooms.filter(function(r) { return r.status !== 'live' && r.status !== 'scheduled'; });

        var html = '<div class="admin-gc">';
        html += '<div class="admin-gc__header"><h1>Gruppen-Coaching</h1>';
        html += '<button class="btn btn--primary" onclick="showCreateForm()">+ Neuen Raum erstellen</button></div>';

        if (liveRooms.length > 0) {
            html += '<div class="admin-gc__section"><h2>Live-Sessions</h2><div class="admin-gc__grid">';
            liveRooms.forEach(function(r) { html += renderRoomCard(r); });
            html += '</div></div>';
        }

        if (scheduledRooms.length > 0) {
            html += '<div class="admin-gc__section"><h2>Geplante Sessions</h2><div class="admin-gc__grid">';
            scheduledRooms.forEach(function(r) { html += renderRoomCard(r); });
            html += '</div></div>';
        }

        if (otherRooms.length > 0) {
            html += '<div class="admin-gc__section"><h2>Alle Raeume</h2><div class="admin-gc__grid">';
            otherRooms.forEach(function(r) { html += renderRoomCard(r); });
            html += '</div></div>';
        }

        if (rooms.length === 0) {
            html += '<div class="admin-gc__empty"><h3>Noch keine Coaching-Raeume erstellt</h3>' +
                '<p>Erstelle deinen ersten Gruppen-Coaching-Raum und lade deine Community zur Live-Session ein.</p></div>';
        }

        html += '<div id="gc-modal" class="modal" style="display:none"></div></div>';
        container.innerHTML = html;
    }

    function renderRoomCard(room) {
        var badges = { live: '<span class="gc-badge gc-badge--live">LIVE</span>',
            scheduled: '<span class="gc-badge gc-badge--scheduled">Geplant</span>',
            draft: '<span class="gc-badge gc-badge--draft">Entwurf</span>',
            ended: '<span class="gc-badge gc-badge--ended">Beendet</span>',
            archived: '<span class="gc-badge gc-badge--archived">Archiviert</span>' };

        var features = [];
        if (room.voice_enabled) features.push('Voice');
        if (room.rag_enabled) features.push('RAG');
        if (room.context_loading_enabled) features.push('Kontext');

        var html = '<div class="admin-gc__card">';
        html += '<div class="admin-gc__card-header"><h3>' + escHtml(room.title) + '</h3>' + (badges[room.status] || '') + '</div>';
        html += '<div class="admin-gc__card-body"><p>' + escHtml(room.description || 'Keine Beschreibung') + '</p>';
        html += '<div class="admin-gc__card-meta">';
        html += '<span>' + (room.active_participants || 0) + (room.max_participants > 0 ? '/' + room.max_participants : '') + ' Teilnehmer</span>';
        html += '<span>' + (room.total_messages || 0) + ' Nachrichten</span>';
        if (features.length) html += '<span>' + features.join(', ') + '</span>';
        html += '</div>';
        if (room.scheduled_at) html += '<div class="admin-gc__card-date">Geplant: ' + new Date(room.scheduled_at).toLocaleString('de-DE') + '</div>';
        html += '</div>';

        html += '<div class="admin-gc__card-actions">';
        if (room.status === 'draft') {
            html += '<button class="btn btn--sm btn--primary" onclick="setRoomStatus(' + room.id + ', \'live\')">Starten</button>';
            html += '<button class="btn btn--sm btn--ghost" onclick="showEditForm(' + room.id + ')">Bearbeiten</button>';
        }
        if (room.status === 'scheduled') {
            html += '<button class="btn btn--sm btn--primary" onclick="setRoomStatus(' + room.id + ', \'live\')">Jetzt starten</button>';
            html += '<button class="btn btn--sm btn--ghost" onclick="showEditForm(' + room.id + ')">Bearbeiten</button>';
        }
        if (room.status === 'live') {
            html += '<button class="btn btn--sm btn--accent" onclick="openModeration(' + room.id + ')">Moderieren</button>';
            html += '<button class="btn btn--sm btn--danger" onclick="setRoomStatus(' + room.id + ', \'ended\')">Beenden</button>';
        }
        if (room.status === 'ended') {
            html += '<button class="btn btn--sm btn--ghost" onclick="setRoomStatus(' + room.id + ', \'archived\')">Archivieren</button>';
        }
        html += '</div></div>';
        return html;
    }

    // ================================================================
    // RAUM ERSTELLEN / BEARBEITEN
    // ================================================================

    window.showCreateForm = function () { showRoomForm(null); };
    window.showEditForm = function (roomId) {
        var room = rooms.find(function(r) { return r.id === roomId; });
        if (room) showRoomForm(room);
    };

    function showRoomForm(existingRoom) {
        var isEdit = !!existingRoom;
        var r = existingRoom || {};

        var modal = document.getElementById('gc-modal');
        modal.style.display = 'flex';

        var html = '<div class="modal__content modal__content--lg">';
        html += '<div class="modal__header"><h2>' + (isEdit ? 'Raum bearbeiten' : 'Neuen Coaching-Raum erstellen') + '</h2>';
        html += '<button class="modal__close" onclick="closeModal()">X</button></div>';
        html += '<div class="modal__body"><div class="form-grid">';

        // Basics
        html += '<div class="form-section"><h3>Grundeinstellungen</h3>';
        html += '<div class="form-group"><label>Titel *</label><input type="text" id="gc-title" value="' + escHtml(r.title || '') + '" placeholder="z.B. Woechentliches Business-Coaching"></div>';
        html += '<div class="form-group"><label>Beschreibung</label><textarea id="gc-description" rows="3">' + escHtml(r.description || '') + '</textarea></div>';
        html += '<div class="form-row">';
        html += '<div class="form-group"><label>Geplant fuer</label><input type="datetime-local" id="gc-scheduled" value="' + (r.scheduled_at ? r.scheduled_at.slice(0, 16) : '') + '"></div>';
        html += '<div class="form-group"><label>Dauer (Min.)</label><input type="number" id="gc-duration" value="' + (r.duration_minutes || 60) + '" min="15" max="480"></div>';
        html += '</div>';
        html += '<div class="form-row">';
        html += '<div class="form-group"><label>Max. Teilnehmer (0 = unbegrenzt)</label><input type="number" id="gc-max-participants" value="' + (r.max_participants || 10) + '" min="0"></div>';
        html += '<div class="form-group"><label>Zugang</label><select id="gc-access-level">';
        html += '<option value="free"' + (r.access_level === 'free' ? ' selected' : '') + '>Kostenlos</option>';
        html += '<option value="member"' + (r.access_level === 'member' || !r.access_level ? ' selected' : '') + '>Member</option>';
        html += '<option value="premium"' + (r.access_level === 'premium' ? ' selected' : '') + '>Premium</option>';
        html += '</select></div></div></div>';

        // KI-Agent
        html += '<div class="form-section"><h3>KI-Agent</h3>';
        html += '<div class="form-group form-group--toggle"><label><input type="checkbox" id="gc-ai-enabled"' + (r.ai_enabled !== false ? ' checked' : '') + '> KI-Agent aktivieren</label></div>';
        html += '<div class="form-row">';
        html += '<div class="form-group"><label>Provider</label><select id="gc-ai-provider">';
        html += '<option value="gemini"' + (r.ai_provider === 'gemini' || !r.ai_provider ? ' selected' : '') + '>Gemini</option>';
        html += '<option value="claude"' + (r.ai_provider === 'claude' ? ' selected' : '') + '>Claude</option>';
        html += '<option value="openai"' + (r.ai_provider === 'openai' ? ' selected' : '') + '>OpenAI</option>';
        html += '</select></div>';
        html += '<div class="form-group"><label>Modell</label><input type="text" id="gc-ai-model" value="' + escHtml(r.ai_model || 'gemini-2.0-flash') + '"></div></div>';
        html += '<div class="form-group form-group--toggle"><label><input type="checkbox" id="gc-rag-enabled"' + (r.rag_enabled !== false ? ' checked' : '') + '> Wissensbasis (RAG) einbinden</label></div>';
        html += '<div class="form-group"><label>System-Prompt (optional)</label><textarea id="gc-system-prompt" rows="3">' + escHtml(r.ai_system_prompt || '') + '</textarea></div></div>';

        // Voice
        html += '<div class="form-section"><h3>Voice Clone</h3>';
        html += '<div class="form-group form-group--toggle"><label><input type="checkbox" id="gc-voice-enabled"' + (r.voice_enabled !== false ? ' checked' : '') + '> Voice-Ausgabe aktivieren</label></div>';
        html += '<div class="form-row">';
        html += '<div class="form-group"><label>Provider</label><select id="gc-voice-provider">';
        html += '<option value="elevenlabs"' + (r.voice_provider === 'elevenlabs' || !r.voice_provider ? ' selected' : '') + '>ElevenLabs (Clone)</option>';
        html += '<option value="openai_tts"' + (r.voice_provider === 'openai_tts' ? ' selected' : '') + '>OpenAI TTS</option>';
        html += '<option value="google_tts"' + (r.voice_provider === 'google_tts' ? ' selected' : '') + '>Google TTS</option>';
        html += '</select></div>';
        html += '<div class="form-group"><label>Voice ID</label><input type="text" id="gc-voice-id" value="' + escHtml(r.voice_id || '') + '"></div></div>';
        html += '<div class="form-group form-group--toggle"><label><input type="checkbox" id="gc-voice-autoplay"' + (r.voice_auto_play ? ' checked' : '') + '> Auto-Play</label></div></div>';

        // Kontext
        html += '<div class="form-section"><h3>User-Kontext</h3>';
        html += '<div class="form-group form-group--toggle"><label><input type="checkbox" id="gc-context-enabled"' + (r.context_loading_enabled !== false ? ' checked' : '') + '> Persoenlichen Kontext laden</label></div>';
        html += '<div class="form-group"><label>Max. Memories pro User</label><input type="number" id="gc-context-max" value="' + (r.context_max_memories || 10) + '" min="1" max="30"></div></div>';

        // Moderation
        html += '<div class="form-section"><h3>Moderation</h3>';
        html += '<div class="form-group"><label>Modus</label><select id="gc-moderation-mode">';
        html += '<option value="open"' + (r.moderation_mode === 'open' || !r.moderation_mode ? ' selected' : '') + '>Offen</option>';
        html += '<option value="hand_raise"' + (r.moderation_mode === 'hand_raise' ? ' selected' : '') + '>Hand heben</option>';
        html += '<option value="moderated"' + (r.moderation_mode === 'moderated' ? ' selected' : '') + '>Moderiert</option>';
        html += '</select></div></div>';

        html += '</div></div>'; // form-grid, modal__body
        html += '<div class="modal__footer"><button class="btn btn--ghost" onclick="closeModal()">Abbrechen</button>';
        html += '<button class="btn btn--primary" onclick="saveRoom(' + (isEdit ? r.id : 'null') + ')">' + (isEdit ? 'Speichern' : 'Raum erstellen') + '</button></div>';
        html += '</div>';
        modal.innerHTML = html;
    }

    window.saveRoom = async function (existingId) {
        var data = {
            title: document.getElementById('gc-title').value.trim(),
            description: document.getElementById('gc-description').value.trim(),
            scheduled_at: document.getElementById('gc-scheduled').value || null,
            duration_minutes: parseInt(document.getElementById('gc-duration').value) || 60,
            max_participants: parseInt(document.getElementById('gc-max-participants').value) || 0,
            access_level: document.getElementById('gc-access-level').value,
            ai_enabled: document.getElementById('gc-ai-enabled').checked,
            ai_provider: document.getElementById('gc-ai-provider').value,
            ai_model: document.getElementById('gc-ai-model').value.trim(),
            ai_system_prompt: document.getElementById('gc-system-prompt').value.trim() || null,
            rag_enabled: document.getElementById('gc-rag-enabled').checked,
            voice_enabled: document.getElementById('gc-voice-enabled').checked,
            voice_provider: document.getElementById('gc-voice-provider').value,
            voice_id: document.getElementById('gc-voice-id').value.trim() || null,
            voice_auto_play: document.getElementById('gc-voice-autoplay').checked,
            context_loading_enabled: document.getElementById('gc-context-enabled').checked,
            context_max_memories: parseInt(document.getElementById('gc-context-max').value) || 10,
            moderation_mode: document.getElementById('gc-moderation-mode').value
        };

        if (!data.title) { showToast('Titel ist erforderlich', 'error'); return; }

        try {
            if (existingId) {
                await API.patch('/admin/group-coaching/' + existingId, data);
                showToast('Raum aktualisiert', 'success');
            } else {
                await API.post('/admin/group-coaching', data);
                showToast('Coaching-Raum erstellt', 'success');
            }
            closeModal();
            loadRooms();
        } catch (err) {
            showToast(err.message || 'Fehler beim Speichern', 'error');
        }
    };

    // ================================================================
    // STATUS
    // ================================================================

    window.setRoomStatus = async function (roomId, status) {
        var labels = { live: 'starten', ended: 'beenden', archived: 'archivieren' };
        if (!confirm('Raum wirklich ' + (labels[status] || status) + '?')) return;

        try {
            await API.patch('/admin/group-coaching/' + roomId + '/status', { status: status });
            showToast('Raum ' + (labels[status] || status), 'success');
            loadRooms();
        } catch (err) {
            showToast(err.message || 'Fehler', 'error');
        }
    };

    // ================================================================
    // LIVE-MODERATION
    // ================================================================

    window.openModeration = async function (roomId) {
        activeRoom = rooms.find(function(r) { return r.id === roomId; });
        if (!activeRoom) return;

        try {
            var res = await API.get('/admin/group-coaching/' + roomId + '/participants');
            renderModerationView(res.participants, res.hand_raises);
            startModerationPolling(roomId);
        } catch (err) {
            showToast(err.message || 'Fehler', 'error');
        }
    };

    function renderModerationView(participantList, handRaises) {
        var html = '<div class="admin-gc__moderation">';
        html += '<div class="admin-gc__mod-header">';
        html += '<button class="btn btn--ghost" onclick="exitModeration()">&larr; Zurueck</button>';
        html += '<h2>Live-Moderation: ' + escHtml(activeRoom.title) + '</h2>';
        html += '<span class="gc-badge gc-badge--live">LIVE</span></div>';
        html += '<div class="admin-gc__mod-body">';

        // Teilnehmer
        html += '<div class="admin-gc__mod-panel"><h3>Teilnehmer (' + participantList.length + '/' + (activeRoom.max_participants || 'unbegrenzt') + ')</h3><div id="mod-participants">';
        if (participantList.length > 0) {
            participantList.forEach(function(p) {
                var icons = { active: 'Aktiv', hand_raised: 'Hand', muted: 'Stumm', kicked: 'Entfernt' };
                html += '<div class="mod-participant"><span class="mod-participant__info">' + (icons[p.status] || '') + ' ' + escHtml(p.name);
                if (p.niche) html += ' <small>(' + escHtml(p.niche) + ')</small>';
                html += '</span><span class="mod-participant__stats">' + (p.msg_count || 0) + ' Nachrichten</span>';
                html += '<div class="mod-participant__actions">';
                if (p.status === 'active') html += '<button class="btn btn--xs btn--ghost" onclick="muteParticipant(' + activeRoom.id + ',' + p.user_id + ')">Stumm</button>';
                if (p.status === 'muted') html += '<button class="btn btn--xs btn--ghost" onclick="unmuteParticipant(' + activeRoom.id + ',' + p.user_id + ')">Aktivieren</button>';
                if (p.status !== 'kicked') html += '<button class="btn btn--xs btn--danger" onclick="kickParticipant(' + activeRoom.id + ',' + p.user_id + ')">Entfernen</button>';
                html += '</div></div>';
            });
        } else {
            html += '<p>Keine Teilnehmer</p>';
        }
        html += '</div></div>';

        // Hand-Raises
        if (activeRoom.moderation_mode === 'hand_raise') {
            html += '<div class="admin-gc__mod-panel"><h3>Wortmeldungen</h3><div id="mod-hand-raises">';
            if (handRaises.length > 0) {
                handRaises.forEach(function(hr, i) {
                    html += '<div class="mod-hand-raise"><span class="mod-hand-raise__pos">#' + (i + 1) + '</span>';
                    html += '<span class="mod-hand-raise__name">' + escHtml(hr.name) + '</span>';
                    if (hr.question_preview) html += '<span class="mod-hand-raise__preview">"' + escHtml(hr.question_preview) + '"</span>';
                    html += '<div class="mod-hand-raise__actions">';
                    html += '<button class="btn btn--xs btn--primary" onclick="activateHandRaise(' + activeRoom.id + ',' + hr.id + ')">Freigeben</button>';
                    html += '<button class="btn btn--xs btn--ghost" onclick="dismissHandRaise(' + activeRoom.id + ',' + hr.id + ')">Ablehnen</button>';
                    html += '</div></div>';
                });
            } else {
                html += '<p>Keine Wortmeldungen</p>';
            }
            html += '</div></div>';
        }

        html += '</div>'; // mod-body
        html += '<div class="admin-gc__mod-footer"><button class="btn btn--danger" onclick="endSession(' + activeRoom.id + ')">Session beenden</button></div>';
        html += '</div>';
        container.innerHTML = html;
    }

    // Moderation-Aktionen
    window.muteParticipant = async function (roomId, userId) {
        await API.patch('/admin/group-coaching/' + roomId + '/participants/' + userId + '/status', { status: 'muted' });
        showToast('Teilnehmer stumm geschaltet', 'info');
        openModeration(roomId);
    };

    window.unmuteParticipant = async function (roomId, userId) {
        await API.patch('/admin/group-coaching/' + roomId + '/participants/' + userId + '/status', { status: 'active' });
        showToast('Teilnehmer aktiviert', 'success');
        openModeration(roomId);
    };

    window.kickParticipant = async function (roomId, userId) {
        if (!confirm('Teilnehmer wirklich entfernen?')) return;
        await API.patch('/admin/group-coaching/' + roomId + '/participants/' + userId + '/status', { status: 'kicked' });
        showToast('Teilnehmer entfernt', 'info');
        openModeration(roomId);
    };

    window.activateHandRaise = async function (roomId, raiseId) {
        await API.patch('/admin/group-coaching/' + roomId + '/hand-raises/' + raiseId, { action: 'activate' });
        showToast('Wortmeldung freigegeben', 'success');
        openModeration(roomId);
    };

    window.dismissHandRaise = async function (roomId, raiseId) {
        await API.patch('/admin/group-coaching/' + roomId + '/hand-raises/' + raiseId, { action: 'dismiss' });
        openModeration(roomId);
    };

    window.endSession = async function (roomId) {
        if (!confirm('Session wirklich beenden? Zusammenfassung wird automatisch generiert.')) return;
        await setRoomStatus(roomId, 'ended');
        exitModeration();
    };

    window.exitModeration = function () {
        stopModerationPolling();
        activeRoom = null;
        renderRoomList();
    };

    function startModerationPolling(roomId) {
        moderationPolling = setInterval(function() {
            if (activeRoom) openModeration(roomId);
        }, 5000);
    }

    function stopModerationPolling() {
        if (moderationPolling) { clearInterval(moderationPolling); moderationPolling = null; }
    }

    window.closeModal = function () {
        var modal = document.getElementById('gc-modal');
        if (modal) modal.style.display = 'none';
    };

    function escHtml(str) {
        if (!str) return '';
        return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function showToast(msg, type) {
        if (typeof Toast !== 'undefined') Toast.show(msg, type);
    }
}
