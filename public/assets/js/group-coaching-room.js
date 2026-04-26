/**
 * PageGroupCoachingRoom.js
 *
 * Live-Coaching-Raum für Members
 * Features: Chat mit KI-Agent, Voice-Ausgabe, Hand-heben, Teilnehmer-Liste
 *
 * Routen:
 * - /group-coaching         → PageGroupCoachingList (Raumliste)
 * - /group-coaching/:id     → PageGroupCoachingRoom (Live-Raum)
 *
 * v1.1: + el als 2. Parameter (Container vom Router) + null-safe Container-Lookup
 */

// ═══════════════════════════════════════════════════
// MEMBER: Raumliste
// ═══════════════════════════════════════════════════

async function PageGroupCoachingList(_, el) {
    Layout.setTitle('Gruppen-Coaching');

    el.innerHTML = '<div class="skeleton" style="height:200px"></div>';

    try {
        var data = await API.get('/group-coaching');
        var rooms = (data && data.rooms) ? data.rooms : [];

        if (!rooms.length) {
            el.innerHTML = '<div class="empty-state"><div class="icon">👥</div>' +
                '<h3>Keine Live-Sessions verf&uuml;gbar</h3>' +
                '<p class="text-muted">Aktuell sind keine Gruppen-Coaching-Sessions geplant oder aktiv.</p></div>';
            return;
        }

        var html = '<h1 class="page-title">Gruppen-Coaching</h1><div class="gc-room-grid">';

        rooms.forEach(function(r) {
            var isLive = r.status === 'live';
            var isFull = r.max_participants > 0 && r.participant_count >= r.max_participants;

            html += '<div class="card mb-3">';
            html += '<div class="card-body">';
            html += '<div class="flex justify-between items-center mb-2">';
            html += '<h3 class="font-semibold" style="margin:0">' + escH(r.title) + '</h3>';
            html += isLive ? '<span class="badge badge-success">● LIVE</span>' : '<span class="badge badge-info">Geplant</span>';
            html += '</div>';
            if (r.description) html += '<p class="text-muted text-sm mb-2">' + escH(r.description) + '</p>';
            html += '<div class="flex gap-3 text-sm text-muted mb-3">';
            html += '<span>👥 ' + (r.participant_count || 0) + (r.max_participants > 0 ? '/' + r.max_participants : '') + '</span>';
            if (r.voice_enabled) html += '<span>🎤 Voice</span>';
            html += '<span>' + r.moderation_mode + '</span>';
            if (r.scheduled_at) html += '<span>📅 ' + new Date(r.scheduled_at).toLocaleString('de-DE') + '</span>';
            html += '</div>';

            if (isLive && !isFull) {
                html += '<button class="btn btn-primary" onclick="Router.navigate(\'/group-coaching/' + r.id + '\')">Beitreten</button>';
            } else if (isLive && isFull) {
                html += '<button class="btn btn-ghost" disabled>Raum voll</button>';
            } else if (r.is_joined) {
                html += '<span class="text-sm text-muted">Bereits beigetreten</span>';
            } else {
                html += '<span class="text-sm text-muted">Wartet auf Start</span>';
            }

            html += '</div></div>';
        });

        html += '</div>';
        el.innerHTML = html;
    } catch (err) {
        el.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Fehler</h3><p>' + escH(err.message || '') + '</p></div>';
    }

    function escH(s) { return s ? s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;') : ''; }
}

// ═══════════════════════════════════════════════════
// MEMBER: Live-Coaching-Raum
// ═══════════════════════════════════════════════════

function PageGroupCoachingRoom(params, el) {
    const roomId = params.id;
    let room = null;
    let messages = [];
    let participants = [];
    let pollingInterval = null;
    let lastMessageId = 0;
    let isHandRaised = false;
    let isSending = false;

    // ★ v1.1: el als Hauptquelle, mit Fallbacks für ältere Routen-Wrapper
    const container = el
        || document.getElementById('app-content')
        || document.querySelector('.page-content')
        || document.querySelector('main')
        || document.body;
    if (!container) { console.error('[gc-room] kein Container gefunden'); return; }

    container.innerHTML = '<div class="gc-room" id="gc-room"><div class="gc-room__loading"><div class="spinner"></div><p>Coaching-Raum wird geladen...</p></div></div>';

    joinRoom();

    async function joinRoom() {
        try {
            const res = await API.post('/group-coaching/' + roomId + '/join');
            if (!res || !res.room) throw new Error('Raum nicht verf\u00fcgbar');
            room = res.room;
            messages = res.messages || [];
            participants = res.participants || [];
            lastMessageId = messages.length > 0 ? messages[messages.length - 1].id : 0;
            renderRoom();
            startPolling();
        } catch (err) {
            container.innerHTML = '<div class="gc-room__error"><h2>Raum nicht verf&uuml;gbar</h2>' +
                '<p>' + escHtml(err.message || 'Der Coaching-Raum konnte nicht geladen werden.') + '</p>' +
                '<button class="btn btn--primary" onclick="Router.navigate(\'/group-coaching\')">Zur&uuml;ck zur &Uuml;bersicht</button></div>';
        }
    }

    function renderRoom() {
        const modeLabel = { open: 'Offener Chat', hand_raise: 'Hand heben', moderated: 'Moderiert' }[room.moderation_mode] || '';

        container.innerHTML = '<div class="gc-room" id="gc-room">' +
            '<div class="gc-room__header">' +
                '<div class="gc-room__header-left">' +
                    '<button class="btn btn--ghost btn--sm" onclick="leaveAndGoBack()">&larr; Zur&uuml;ck</button>' +
                    '<div class="gc-room__title"><h2>' + escHtml(room.title) + '</h2>' +
                    '<span class="gc-badge gc-badge--live">&#9679; LIVE</span>' +
                    '<span class="gc-badge gc-badge--mode">' + modeLabel + '</span>' +
                    (room.voice_enabled ? '<span class="gc-badge gc-badge--voice">Voice</span>' : '') +
                '</div></div>' +
                '<div class="gc-room__header-right"><span class="gc-participant-count">' +
                    participants.length + (room.max_participants > 0 ? '/' + room.max_participants : '') + ' Teilnehmer' +
                '</span></div>' +
            '</div>' +
            '<div class="gc-room__body">' +
                '<div class="gc-room__chat">' +
                    '<div class="gc-messages" id="gc-messages">' + renderMessages() + '</div>' +
                    '<div class="gc-room__input" id="gc-input-area">' + renderInputArea() + '</div>' +
                '</div>' +
                '<div class="gc-room__sidebar" id="gc-sidebar"><h3>Teilnehmer</h3>' +
                    '<div id="gc-participants-list">' + renderParticipants() + '</div>' +
                    (room.moderation_mode === 'hand_raise' ? '<div class="gc-hand-queue"><h4>Warteschlange</h4><div id="gc-hand-queue-list"><p class="gc-hand-queue__empty">Keine Wortmeldungen</p></div></div>' : '') +
                '</div>' +
            '</div>' +
        '</div>';

        scrollToBottom();
    }

    function renderMessages() {
        if (messages.length === 0) {
            return '<div class="gc-messages__empty"><p>Die Coaching-Session hat begonnen!</p><p>Stelle deine Frage &mdash; der KI-Coach antwortet sofort.</p></div>';
        }

        return messages.map(function(msg) {
            return renderSingleMessage(msg);
        }).join('');
    }

    function renderSingleMessage(msg) {
        var isAi = msg.role === 'assistant';
        var isSystem = msg.role === 'system' || msg.role === 'moderator';
        var isOwn = msg.user_id == (typeof Auth !== 'undefined' ? Auth.userId() : State.user?.id);
        var isPending = msg.moderation_status === 'pending';

        if (isSystem) return '<div class="gc-msg gc-msg--system"><span>' + escHtml(msg.content) + '</span></div>';

        if (isAi) {
            var h = '<div class="gc-msg gc-msg--ai"><div class="gc-msg__avatar">AI</div><div class="gc-msg__body">';
            h += '<div class="gc-msg__name">KI-Coach</div>';
            h += '<div class="gc-msg__text">' + formatAiText(msg.content) + '</div>';
            if (msg.voice_url) h += '<div class="gc-voice-player"><button class="btn btn--sm btn--ghost gc-voice-btn" onclick="toggleVoice(\'' + msg.voice_url + '\', ' + msg.id + ')">🔊 Anh&ouml;ren</button><audio id="gc-audio-' + msg.id + '" src="' + msg.voice_url + '" preload="none"></audio></div>';
            if (msg.rag_confidence) h += '<div class="gc-msg__meta">📚 Wissensbasis: ' + Math.round(msg.rag_confidence * 100) + '% Relevanz</div>';
            h += '</div></div>';
            return h;
        }

        var cls = 'gc-msg gc-msg--user' + (isOwn ? ' gc-msg--own' : '') + (isPending ? ' gc-msg--pending' : '');
        var h = '<div class="' + cls + '">';
        h += '<div class="gc-msg__avatar">' + (msg.user_name || 'U').charAt(0).toUpperCase() + '</div>';
        h += '<div class="gc-msg__body"><div class="gc-msg__name">' + escHtml(msg.user_name || 'Teilnehmer') + '</div>';
        h += '<div class="gc-msg__text">' + escHtml(msg.content) + '</div>';
        if (isPending) h += '<div class="gc-msg__meta">⏳ Wartet auf Freigabe</div>';
        h += '</div></div>';
        return h;
    }

    function renderInputArea() {
        if (room.moderation_mode === 'hand_raise' && !isHandRaised) {
            return '<div class="gc-input__hand-raise"><button class="btn btn--primary" onclick="raiseHand()">✋ Hand heben um eine Frage zu stellen</button><p class="gc-input__hint">Im Hand-heben-Modus musst du vom Coach freigegeben werden.</p></div>';
        }
        var h = '<div class="gc-input__form"><textarea id="gc-message-input" class="gc-input__textarea" placeholder="Deine Frage an den KI-Coach..." rows="2" onkeydown="handleInputKeydown(event)"' + (isSending ? ' disabled' : '') + '></textarea>';
        h += '<button class="btn btn--primary gc-input__send" onclick="sendMessage()" id="gc-send-btn"' + (isSending ? ' disabled' : '') + '>' + (isSending ? '...' : '&rarr;') + '</button></div>';
        if (isHandRaised) h += '<button class="btn btn--ghost btn--sm" onclick="lowerHand()">✋ Hand senken</button>';
        return h;
    }

    function renderParticipants() {
        return participants.map(function(p) {
            var isMe = p.user_id == (typeof Auth !== 'undefined' ? Auth.userId() : State.user?.id);
            var icon = { active: '🟢', hand_raised: '✋', muted: '🔇' }[p.status] || '⚪';
            return '<div class="gc-participant' + (isMe ? ' gc-participant--me' : '') + '">' +
                '<span class="gc-participant__status">' + icon + '</span>' +
                '<span class="gc-participant__name">' + escHtml(p.name) + (isMe ? ' (du)' : '') + '</span></div>';
        }).join('');
    }

    // ========= INTERAKTIONEN =========

    window.sendMessage = async function () {
        var input = document.getElementById('gc-message-input');
        var content = input ? input.value.trim() : '';
        if (!content || isSending) return;

        isSending = true; updateSendButton();

        try {
            var res = await API.post('/group-coaching/' + roomId + '/messages', { content: content });
            if (res && res.message) addMessage(res.message);
            if (res && res.ai_response) {
                addMessage(res.ai_response);
                if (room.voice_auto_play && res.ai_response.voice_url) {
                    var a = document.getElementById('gc-audio-' + res.ai_response.id);
                    if (a) a.play();
                }
            }
            input.value = '';
        } catch (err) {
            if (typeof Toast !== 'undefined') Toast.error(err.message || 'Nachricht konnte nicht gesendet werden');
        } finally {
            isSending = false; updateSendButton();
        }
    };

    window.handleInputKeydown = function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); } };

    window.raiseHand = async function () {
        var preview = prompt('Optional: Worum geht es?');
        try {
            await API.post('/group-coaching/' + roomId + '/hand-raise', { question_preview: preview || null });
            isHandRaised = true;
            document.getElementById('gc-input-area').innerHTML = renderInputArea();
            if (typeof Toast !== 'undefined') Toast.info('Hand gehoben \u2014 warte auf Freigabe');
        } catch (err) { if (typeof Toast !== 'undefined') Toast.error(err.message || 'Fehler'); }
    };

    window.lowerHand = async function () {
        try {
            await API.delete('/group-coaching/' + roomId + '/hand-raise');
            isHandRaised = false;
            document.getElementById('gc-input-area').innerHTML = renderInputArea();
        } catch (err) { if (typeof Toast !== 'undefined') Toast.error(err.message || 'Fehler'); }
    };

    window.toggleVoice = function (url, msgId) {
        var audio = document.getElementById('gc-audio-' + msgId);
        if (!audio) return;
        if (audio.paused) {
            document.querySelectorAll('.gc-room audio').forEach(function(a) { if (a.id !== 'gc-audio-' + msgId) a.pause(); });
            audio.play();
        } else { audio.pause(); }
    };

    window.leaveAndGoBack = async function () {
        stopPolling();
        try { await API.post('/group-coaching/' + roomId + '/leave'); } catch (e) {}
        Router.navigate('/group-coaching');
    };

    // ========= POLLING =========

    function startPolling() {
        pollingInterval = setInterval(async function() {
            try {
                var res = await API.get('/group-coaching/' + roomId + '/messages?after_id=' + lastMessageId);
                if (res && res.messages && res.messages.length > 0) {
                    res.messages.forEach(function(msg) {
                        if (!messages.find(function(m) { return m.id === msg.id; })) addMessage(msg);
                    });
                }
            } catch (e) {
                if (e.status === 403 || e.status === 404) {
                    stopPolling();
                    if (typeof Toast !== 'undefined') Toast.info('Die Coaching-Session wurde beendet.');
                }
            }
        }, 3000);
    }

    function stopPolling() { if (pollingInterval) { clearInterval(pollingInterval); pollingInterval = null; } }

    // ========= HELPERS =========

    function addMessage(msg) {
        messages.push(msg);
        if (msg.id > lastMessageId) lastMessageId = msg.id;
        var cont = document.getElementById('gc-messages');
        if (!cont) return;
        var empty = cont.querySelector('.gc-messages__empty');
        if (empty) empty.remove();
        var tmp = document.createElement('div');
        tmp.innerHTML = renderSingleMessage(msg);
        cont.appendChild(tmp.firstElementChild);
        scrollToBottom();
    }

    function scrollToBottom() { var el = document.getElementById('gc-messages'); if (el) el.scrollTop = el.scrollHeight; }

    function updateSendButton() {
        var btn = document.getElementById('gc-send-btn');
        var input = document.getElementById('gc-message-input');
        if (btn) { btn.disabled = isSending; btn.innerHTML = isSending ? '...' : '&rarr;'; }
        if (input) input.disabled = isSending;
    }

    function formatAiText(text) { return escHtml(text).replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>'); }
    function escHtml(str) { if (!str) return ''; return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    window.addEventListener('beforeunload', function() { stopPolling(); });
}

// ═══════════════════════════════════════════════════
// ROUTE REGISTRATION
// ═══════════════════════════════════════════════════

Router.add('/group-coaching', PageGroupCoachingList, { auth: true });
Router.add('/group-coaching/:id', PageGroupCoachingRoom, { auth: true });
