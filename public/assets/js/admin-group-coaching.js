/**
 * PageAdminGroupCoaching.js
 * 
 * Admin-Verwaltung für Gruppen-Coaching-Räume
 * Features: Räume erstellen, Live-Moderation, Teilnehmer-Verwaltung, Hand-Raise Queue
 * 
 * Route: /admin/group-coaching
 */

function PageAdminGroupCoaching(_, el) {
    Layout.setTitle('Gruppen-Coaching');

    var rooms = [];
    var activeRoom = null;
    var moderationPolling = null;

    var container = el || document.getElementById('app-content');
    loadRooms();

    async function loadRooms() {
        container.innerHTML = '<div class="skeleton" style="height:200px"></div>';
        try {
            var res = await API.get('/admin/group-coaching');
            rooms = res.rooms || [];
            renderRoomList();
        } catch (err) {
            container.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Fehler</h3><p>' + escHtml(err.message) + '</p></div>';
        }
    }

    function renderRoomList() {
        var liveRooms = rooms.filter(function(r) { return r.status === 'live'; });
        var scheduledRooms = rooms.filter(function(r) { return r.status === 'scheduled'; });
        var otherRooms = rooms.filter(function(r) { return r.status !== 'live' && r.status !== 'scheduled'; });

        var html = '<div class="admin-gc">';
        html += '<div class="flex justify-between items-center mb-4"><h1 class="page-title" style="margin:0">Gruppen-Coaching</h1>';
        html += '<button class="btn btn-primary" onclick="showCreateForm()">+ Neuen Raum erstellen</button></div>';

        if (liveRooms.length > 0) {
            html += '<h2 class="mb-2">Live-Sessions</h2><div class="admin-gc__grid">';
            liveRooms.forEach(function(r) { html += renderRoomCard(r); });
            html += '</div>';
        }

        if (scheduledRooms.length > 0) {
            html += '<h2 class="mb-2 mt-4">Geplante Sessions</h2><div class="admin-gc__grid">';
            scheduledRooms.forEach(function(r) { html += renderRoomCard(r); });
            html += '</div>';
        }

        if (otherRooms.length > 0) {
            html += '<h2 class="mb-2 mt-4">Alle R&auml;ume</h2><div class="admin-gc__grid">';
            otherRooms.forEach(function(r) { html += renderRoomCard(r); });
            html += '</div>';
        }

        if (rooms.length === 0) {
            html += '<div class="empty-state"><div class="icon">👥</div><h3>Noch keine Coaching-R&auml;ume erstellt</h3>' +
                '<p class="text-muted">Erstelle deinen ersten Gruppen-Coaching-Raum und lade deine Community zur Live-Session ein.</p></div>';
        }

        html += '<div id="gc-modal" class="modal-backdrop hidden"></div></div>';
        container.innerHTML = html;
    }

    function renderRoomCard(room) {
        var statusBadges = {
            live: '<span class="badge badge-success">● LIVE</span>',
            scheduled: '<span class="badge badge-info">Geplant</span>',
            draft: '<span class="badge badge-neutral">Entwurf</span>',
            ended: '<span class="badge badge-neutral">Beendet</span>',
            archived: '<span class="badge badge-neutral">Archiviert</span>'
        };

        var features = [];
        if (room.voice_enabled) features.push('🎤 Voice');
        if (room.rag_enabled) features.push('📚 RAG');
        if (room.context_loading_enabled) features.push('🧠 Kontext');

        var html = '<div class="card mb-3">';
        html += '<div class="card-body">';
        html += '<div class="flex justify-between items-center mb-2">';
        html += '<h3 class="font-semibold" style="margin:0">' + escHtml(room.title) + '</h3>';
        html += (statusBadges[room.status] || '') + '</div>';
        if (room.description) html += '<p class="text-muted text-sm mb-2">' + escHtml(room.description) + '</p>';
        html += '<div class="flex gap-3 text-sm text-muted mb-2">';
        html += '<span>👥 ' + (room.active_participants || 0) + (room.max_participants > 0 ? '/' + room.max_participants : '') + '</span>';
        html += '<span>💬 ' + (room.total_messages || 0) + '</span>';
        if (features.length) html += '<span>' + features.join(' · ') + '</span>';
        html += '</div>';
        if (room.scheduled_at) html += '<div class="text-sm text-muted mb-2">📅 ' + new Date(room.scheduled_at).toLocaleString('de-DE') + '</div>';

        html += '<div class="flex gap-2 mt-2">';
        if (room.status === 'draft') {
            html += '<button class="btn btn-primary btn-sm" onclick="setRoomStatus(' + room.id + ', \'live\')">Starten</button>';
            html += '<button class="btn btn-ghost btn-sm" onclick="showEditForm(' + room.id + ')">Bearbeiten</button>';
        }
        if (room.status === 'scheduled') {
            html += '<button class="btn btn-primary btn-sm" onclick="setRoomStatus(' + room.id + ', \'live\')">Jetzt starten</button>';
            html += '<button class="btn btn-ghost btn-sm" onclick="showEditForm(' + room.id + ')">Bearbeiten</button>';
        }
        if (room.status === 'live') {
            html += '<button class="btn btn-primary btn-sm" onclick="openModeration(' + room.id + ')">Moderieren</button>';
            html += '<button class="btn btn-danger btn-sm" onclick="setRoomStatus(' + room.id + ', \'ended\')">Beenden</button>';
        }
        if (room.status === 'ended') {
            html += '<button class="btn btn-ghost btn-sm" onclick="setRoomStatus(' + room.id + ', \'archived\')">Archivieren</button>';
        }
        html += '</div></div></div>';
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
        modal.className = 'modal-backdrop';

        var html = '<div class="modal-content" style="max-width:700px;max-height:90vh;overflow-y:auto;">';
        html += '<div class="modal-header"><h3>' + (isEdit ? 'Raum bearbeiten' : 'Neuen Coaching-Raum erstellen') + '</h3>';
        html += '<button class="btn btn-ghost btn-sm" onclick="closeModal()">✕</button></div>';
        html += '<div class="modal-body">';

        html += '<div class="form-group"><label>Titel *</label><input class="form-input" type="text" id="gc-title" value="' + escHtml(r.title || '') + '" placeholder="z.B. W&ouml;chentliches Business-Coaching"></div>';
        html += '<div class="form-group"><label>Beschreibung</label><textarea class="form-textarea" id="gc-description" rows="2">' + escHtml(r.description || '') + '</textarea></div>';
        html += '<div class="flex gap-3"><div class="form-group" style="flex:1"><label>Geplant f&uuml;r</label><input class="form-input" type="datetime-local" id="gc-scheduled" value="' + (r.scheduled_at ? r.scheduled_at.slice(0, 16) : '') + '"></div>';
        html += '<div class="form-group" style="flex:1"><label>Dauer (Min.)</label><input class="form-input" type="number" id="gc-duration" value="' + (r.duration_minutes || 60) + '" min="15"></div></div>';
        html += '<div class="flex gap-3"><div class="form-group" style="flex:1"><label>Max. Teilnehmer (0 = ∞)</label><input class="form-input" type="number" id="gc-max-participants" value="' + (r.max_participants || 10) + '" min="0"></div>';
        html += '<div class="form-group" style="flex:1"><label>Zugang</label><select class="form-input" id="gc-access-level"><option value="free"' + (r.access_level === 'free' ? ' selected' : '') + '>Kostenlos</option><option value="member"' + (r.access_level === 'member' || !r.access_level ? ' selected' : '') + '>Member</option><option value="premium"' + (r.access_level === 'premium' ? ' selected' : '') + '>Premium</option></select></div></div>';

        html += '<hr style="margin:16px 0;border-color:var(--border,#E5E7EB)"><h3 style="margin-bottom:8px">KI-Agent</h3>';
        html += '<div class="form-group"><label><input type="checkbox" id="gc-ai-enabled"' + (r.ai_enabled !== false ? ' checked' : '') + '> KI-Agent aktivieren</label></div>';
        html += '<div class="flex gap-3"><div class="form-group" style="flex:1"><label>Provider</label><select class="form-input" id="gc-ai-provider"><option value="gemini"' + (r.ai_provider === 'gemini' || !r.ai_provider ? ' selected' : '') + '>Gemini</option><option value="claude"' + (r.ai_provider === 'claude' ? ' selected' : '') + '>Claude</option><option value="openai"' + (r.ai_provider === 'openai' ? ' selected' : '') + '>OpenAI</option></select></div>';
        html += '<div class="form-group" style="flex:1"><label>Modell</label><input class="form-input" type="text" id="gc-ai-model" value="' + escHtml(r.ai_model || 'gemini-2.0-flash') + '"></div></div>';
        html += '<div class="form-group"><label><input type="checkbox" id="gc-rag-enabled"' + (r.rag_enabled !== false ? ' checked' : '') + '> Wissensbasis (RAG) einbinden</label></div>';
        html += '<div class="form-group"><label>System-Prompt</label><textarea class="form-textarea" id="gc-system-prompt" rows="2">' + escHtml(r.ai_system_prompt || '') + '</textarea></div>';

        html += '<hr style="margin:16px 0;border-color:var(--border,#E5E7EB)"><h3 style="margin-bottom:8px">Voice Clone</h3>';
        html += '<div class="form-group"><label><input type="checkbox" id="gc-voice-enabled"' + (r.voice_enabled !== false ? ' checked' : '') + '> Voice-Ausgabe aktivieren</label></div>';
        html += '<div class="flex gap-3"><div class="form-group" style="flex:1"><label>Provider</label><select class="form-input" id="gc-voice-provider"><option value="elevenlabs"' + (r.voice_provider === 'elevenlabs' || !r.voice_provider ? ' selected' : '') + '>ElevenLabs (Clone)</option><option value="openai_tts"' + (r.voice_provider === 'openai_tts' ? ' selected' : '') + '>OpenAI TTS</option><option value="google_tts"' + (r.voice_provider === 'google_tts' ? ' selected' : '') + '>Google TTS</option></select></div>';
        html += '<div class="form-group" style="flex:1"><label>Voice ID</label><input class="form-input" type="text" id="gc-voice-id" value="' + escHtml(r.voice_id || '') + '"></div></div>';
        html += '<div class="form-group"><label><input type="checkbox" id="gc-voice-autoplay"' + (r.voice_auto_play ? ' checked' : '') + '> Auto-Play</label></div>';

        html += '<hr style="margin:16px 0;border-color:var(--border,#E5E7EB)"><h3 style="margin-bottom:8px">User-Kontext &amp; Moderation</h3>';
        html += '<div class="form-group"><label><input type="checkbox" id="gc-context-enabled"' + (r.context_loading_enabled !== false ? ' checked' : '') + '> Pers&ouml;nlichen Kontext laden</label></div>';
        html += '<div class="flex gap-3"><div class="form-group" style="flex:1"><label>Max. Memories</label><input class="form-input" type="number" id="gc-context-max" value="' + (r.context_max_memories || 10) + '" min="1" max="30"></div>';
        html += '<div class="form-group" style="flex:1"><label>Modus</label><select class="form-input" id="gc-moderation-mode"><option value="open"' + (r.moderation_mode === 'open' || !r.moderation_mode ? ' selected' : '') + '>Offen</option><option value="hand_raise"' + (r.moderation_mode === 'hand_raise' ? ' selected' : '') + '>Hand heben</option><option value="moderated"' + (r.moderation_mode === 'moderated' ? ' selected' : '') + '>Moderiert</option></select></div></div>';

        html += '</div>'; // modal-body
        html += '<div class="modal-footer"><button class="btn btn-ghost" onclick="closeModal()">Abbrechen</button>';
        html += '<button class="btn btn-primary" onclick="saveRoom(' + (isEdit ? r.id : 'null') + ')">' + (isEdit ? 'Speichern' : 'Erstellen') + '</button></div>';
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

        if (!data.title) { Toast.error('Titel ist erforderlich'); return; }

        try {
            if (existingId) {
                await API.patch('/admin/group-coaching/' + existingId, data);
                Toast.success('Raum aktualisiert');
            } else {
                await API.post('/admin/group-coaching', data);
                Toast.success('Coaching-Raum erstellt');
            }
            closeModal();
            loadRooms();
        } catch (err) {
            Toast.error(err.message || 'Fehler beim Speichern');
        }
    };

    window.setRoomStatus = async function (roomId, status) {
        var labels = { live: 'starten', ended: 'beenden', archived: 'archivieren' };
        if (!confirm('Raum wirklich ' + (labels[status] || status) + '?')) return;
        try {
            await API.patch('/admin/group-coaching/' + roomId + '/status', { status: status });
            Toast.success('Raum ' + (labels[status] || status));
            loadRooms();
        } catch (err) { Toast.error(err.message || 'Fehler'); }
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
        } catch (err) { Toast.error(err.message || 'Fehler'); }
    };

    function renderModerationView(participantList, handRaises) {
        var html = '<div class="flex items-center gap-3 mb-4">';
        html += '<button class="btn btn-ghost btn-sm" onclick="exitModeration()">&larr; Zur&uuml;ck</button>';
        html += '<h1 class="page-title" style="margin:0">Live: ' + escHtml(activeRoom.title) + '</h1>';
        html += '<span class="badge badge-success">● LIVE</span></div>';

        // Teilnehmer
        html += '<div class="card mb-3"><div class="card-header"><h3>Teilnehmer (' + participantList.length + '/' + (activeRoom.max_participants || '∞') + ')</h3></div><div class="card-body">';
        if (participantList.length > 0) {
            participantList.forEach(function(p) {
                var statusLabel = { active: '🟢 Aktiv', hand_raised: '✋ Hand', muted: '🔇 Stumm', kicked: '❌ Entfernt' };
                html += '<div class="flex justify-between items-center mb-2 pb-2" style="border-bottom:1px solid var(--border,#E5E7EB)">';
                html += '<div><strong>' + escHtml(p.name) + '</strong> <span class="text-sm text-muted">' + (statusLabel[p.status] || p.status) + '</span>';
                if (p.niche) html += ' · <span class="text-sm text-muted">' + escHtml(p.niche) + '</span>';
                html += ' · <span class="text-sm text-muted">' + (p.msg_count || 0) + ' Nachrichten</span></div>';
                html += '<div class="flex gap-1">';
                if (p.status === 'active') html += '<button class="btn btn-ghost btn-sm" onclick="muteParticipant(' + activeRoom.id + ',' + p.user_id + ')">🔇 Stumm</button>';
                if (p.status === 'muted') html += '<button class="btn btn-ghost btn-sm" onclick="unmuteParticipant(' + activeRoom.id + ',' + p.user_id + ')">🔊 Aktivieren</button>';
                if (p.status !== 'kicked') html += '<button class="btn btn-danger btn-sm" onclick="kickParticipant(' + activeRoom.id + ',' + p.user_id + ')">Entfernen</button>';
                html += '</div></div>';
            });
        } else { html += '<p class="text-muted">Keine Teilnehmer</p>'; }
        html += '</div></div>';

        // Hand-Raises
        if (activeRoom.moderation_mode === 'hand_raise') {
            html += '<div class="card mb-3"><div class="card-header"><h3>✋ Wortmeldungen</h3></div><div class="card-body">';
            if (handRaises.length > 0) {
                handRaises.forEach(function(hr, i) {
                    html += '<div class="flex justify-between items-center mb-2 pb-2" style="border-bottom:1px solid var(--border,#E5E7EB)">';
                    html += '<div><span class="badge badge-neutral">#' + (i + 1) + '</span> <strong>' + escHtml(hr.name) + '</strong>';
                    if (hr.question_preview) html += ' <span class="text-sm text-muted">&mdash; "' + escHtml(hr.question_preview) + '"</span>';
                    html += '</div><div class="flex gap-1">';
                    html += '<button class="btn btn-primary btn-sm" onclick="activateHandRaise(' + activeRoom.id + ',' + hr.id + ')">Freigeben</button>';
                    html += '<button class="btn btn-ghost btn-sm" onclick="dismissHandRaise(' + activeRoom.id + ',' + hr.id + ')">Ablehnen</button>';
                    html += '</div></div>';
                });
            } else { html += '<p class="text-muted">Keine Wortmeldungen</p>'; }
            html += '</div></div>';
        }

        html += '<button class="btn btn-danger" onclick="endSession(' + activeRoom.id + ')">Session beenden</button>';
        container.innerHTML = html;
    }

    window.muteParticipant = async function (rid, uid) { await API.patch('/admin/group-coaching/' + rid + '/participants/' + uid + '/status', { status: 'muted' }); Toast.info('Stumm geschaltet'); openModeration(rid); };
    window.unmuteParticipant = async function (rid, uid) { await API.patch('/admin/group-coaching/' + rid + '/participants/' + uid + '/status', { status: 'active' }); Toast.success('Aktiviert'); openModeration(rid); };
    window.kickParticipant = async function (rid, uid) { if (!confirm('Teilnehmer entfernen?')) return; await API.patch('/admin/group-coaching/' + rid + '/participants/' + uid + '/status', { status: 'kicked' }); Toast.info('Entfernt'); openModeration(rid); };
    window.activateHandRaise = async function (rid, hid) { await API.patch('/admin/group-coaching/' + rid + '/hand-raises/' + hid, { action: 'activate' }); Toast.success('Freigegeben'); openModeration(rid); };
    window.dismissHandRaise = async function (rid, hid) { await API.patch('/admin/group-coaching/' + rid + '/hand-raises/' + hid, { action: 'dismiss' }); openModeration(rid); };
    window.endSession = async function (rid) { if (!confirm('Session beenden?')) return; await setRoomStatus(rid, 'ended'); exitModeration(); };

    window.exitModeration = function () { stopModerationPolling(); activeRoom = null; renderRoomList(); };

    function startModerationPolling(roomId) { moderationPolling = setInterval(function() { if (activeRoom) openModeration(roomId); }, 5000); }
    function stopModerationPolling() { if (moderationPolling) { clearInterval(moderationPolling); moderationPolling = null; } }

    window.closeModal = function () { var m = document.getElementById('gc-modal'); if (m) m.className = 'modal-backdrop hidden'; };
    function escHtml(s) { if (!s) return ''; return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
}

// ═══════════════════════════════════════════════════
// ROUTE REGISTRATION
// ═══════════════════════════════════════════════════

Router.add('/admin/group-coaching', PageAdminGroupCoaching, { auth: true, admin: true });
