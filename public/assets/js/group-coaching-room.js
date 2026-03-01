/**
 * PageGroupCoachingRoom.js
 * 
 * Live-Coaching-Raum für Members
 * Features: Chat mit KI-Agent, Voice-Ausgabe, Hand-heben, Teilnehmer-Liste
 * 
 * Route: /group-coaching/:id
 */

function PageGroupCoachingRoom(params) {
    const roomId = params.id;
    let room = null;
    let messages = [];
    let participants = [];
    let pollingInterval = null;
    let lastMessageId = 0;
    let isHandRaised = false;
    let isSending = false;

    const container = document.getElementById('app-content');
    container.innerHTML = `
        <div class="gc-room" id="gc-room">
            <div class="gc-room__loading">
                <div class="spinner"></div>
                <p>Coaching-Raum wird geladen...</p>
            </div>
        </div>
    `;

    joinRoom();

    // ================================================================
    // RAUM BETRETEN
    // ================================================================

    async function joinRoom() {
        try {
            const res = await API.post(`/group-coaching/${roomId}/join`);
            room = res.room;
            messages = res.messages || [];
            participants = res.participants || [];
            lastMessageId = messages.length > 0 ? messages[messages.length - 1].id : 0;

            renderRoom();
            startPolling();
        } catch (err) {
            container.innerHTML = `
                <div class="gc-room__error">
                    <h2>Raum nicht verfuegbar</h2>
                    <p>${escHtml(err.message || 'Der Coaching-Raum konnte nicht geladen werden.')}</p>
                    <button class="btn btn--primary" onclick="Router.navigate('/group-coaching')">
                        Zurueck zur Uebersicht
                    </button>
                </div>
            `;
        }
    }

    // ================================================================
    // RENDER
    // ================================================================

    function renderRoom() {
        const modeLabel = {
            'open': 'Offener Chat',
            'hand_raise': 'Hand heben',
            'moderated': 'Moderiert'
        }[room.moderation_mode] || '';

        container.innerHTML = `
            <div class="gc-room" id="gc-room">
                <div class="gc-room__header">
                    <div class="gc-room__header-left">
                        <button class="btn btn--ghost btn--sm" onclick="leaveAndGoBack()" title="Raum verlassen">
                            &larr; Zurueck
                        </button>
                        <div class="gc-room__title">
                            <h2>${escHtml(room.title)}</h2>
                            <span class="gc-badge gc-badge--live">&#9679; LIVE</span>
                            <span class="gc-badge gc-badge--mode">${modeLabel}</span>
                            ${room.voice_enabled ? '<span class="gc-badge gc-badge--voice">Voice</span>' : ''}
                        </div>
                    </div>
                    <div class="gc-room__header-right">
                        <span class="gc-participant-count" id="gc-participant-count">
                            ${participants.length}${room.max_participants > 0 ? '/' + room.max_participants : ''} Teilnehmer
                        </span>
                    </div>
                </div>

                <div class="gc-room__body">
                    <div class="gc-room__chat">
                        <div class="gc-messages" id="gc-messages">
                            ${renderMessages()}
                        </div>
                        <div class="gc-room__input" id="gc-input-area">
                            ${renderInputArea()}
                        </div>
                    </div>
                    <div class="gc-room__sidebar" id="gc-sidebar">
                        <h3>Teilnehmer</h3>
                        <div id="gc-participants-list">
                            ${renderParticipants()}
                        </div>
                        ${room.moderation_mode === 'hand_raise' ? renderHandRaiseQueue() : ''}
                    </div>
                </div>
            </div>
        `;

        scrollToBottom();
    }

    function renderMessages() {
        if (messages.length === 0) {
            return `
                <div class="gc-messages__empty">
                    <p>Die Coaching-Session hat begonnen!</p>
                    <p>Stelle deine Frage &mdash; der KI-Coach antwortet sofort.</p>
                </div>
            `;
        }

        return messages.map(msg => {
            const isAi = msg.role === 'assistant';
            const isSystem = msg.role === 'system' || msg.role === 'moderator';
            const isOwn = msg.user_id == Auth.userId();
            const isPending = msg.moderation_status === 'pending';

            if (isSystem) {
                return '<div class="gc-msg gc-msg--system"><span>' + escHtml(msg.content) + '</span></div>';
            }

            if (isAi) {
                let html = '<div class="gc-msg gc-msg--ai">';
                html += '<div class="gc-msg__avatar">AI</div>';
                html += '<div class="gc-msg__body">';
                html += '<div class="gc-msg__name">KI-Coach</div>';
                html += '<div class="gc-msg__text">' + formatAiText(msg.content) + '</div>';
                if (msg.voice_url) html += renderVoicePlayer(msg.voice_url, msg.id);
                if (msg.rag_confidence) html += '<div class="gc-msg__meta">Wissensbasis: ' + Math.round(msg.rag_confidence * 100) + '% Relevanz</div>';
                html += '</div></div>';
                return html;
            }

            let cls = 'gc-msg gc-msg--user';
            if (isOwn) cls += ' gc-msg--own';
            if (isPending) cls += ' gc-msg--pending';

            let html = '<div class="' + cls + '">';
            html += '<div class="gc-msg__avatar">' + (msg.user_name || 'U').charAt(0).toUpperCase() + '</div>';
            html += '<div class="gc-msg__body">';
            html += '<div class="gc-msg__name">' + escHtml(msg.user_name || 'Teilnehmer') + '</div>';
            html += '<div class="gc-msg__text">' + escHtml(msg.content) + '</div>';
            if (isPending) html += '<div class="gc-msg__meta">Wartet auf Freigabe</div>';
            html += '</div></div>';
            return html;
        }).join('');
    }

    function renderVoicePlayer(url, msgId) {
        return '<div class="gc-voice-player" id="gc-voice-' + msgId + '">' +
            '<button class="btn btn--sm btn--ghost gc-voice-btn" onclick="toggleVoice(\'' + url + '\', ' + msgId + ')">Anhoeren</button>' +
            '<audio id="gc-audio-' + msgId + '" src="' + url + '" preload="none"></audio>' +
            '</div>';
    }

    function renderInputArea() {
        if (room.moderation_mode === 'hand_raise' && !isHandRaised) {
            return '<div class="gc-input__hand-raise">' +
                '<button class="btn btn--primary" onclick="raiseHand()">Hand heben um eine Frage zu stellen</button>' +
                '<p class="gc-input__hint">Im Hand-heben-Modus musst du vom Coach freigegeben werden.</p>' +
                '</div>';
        }

        let html = '<div class="gc-input__form">' +
            '<textarea id="gc-message-input" class="gc-input__textarea" placeholder="Deine Frage an den KI-Coach..." rows="2" onkeydown="handleInputKeydown(event)"' +
            (isSending ? ' disabled' : '') + '></textarea>' +
            '<button class="btn btn--primary gc-input__send" onclick="sendMessage()" id="gc-send-btn"' +
            (isSending ? ' disabled' : '') + '>' + (isSending ? '...' : '&rarr;') + '</button></div>';

        if (isHandRaised) {
            html += '<button class="btn btn--ghost btn--sm" onclick="lowerHand()">Hand senken</button>';
        }
        return html;
    }

    function renderParticipants() {
        return participants.map(function(p) {
            var isMe = p.user_id == Auth.userId();
            var icon = { active: '&#9679;', hand_raised: '&#9995;', muted: '&#128263;' }[p.status] || '';
            return '<div class="gc-participant' + (isMe ? ' gc-participant--me' : '') + '">' +
                '<span class="gc-participant__status">' + icon + '</span>' +
                '<span class="gc-participant__name">' + escHtml(p.name) + (isMe ? ' (du)' : '') + '</span></div>';
        }).join('');
    }

    function renderHandRaiseQueue() {
        return '<div class="gc-hand-queue" id="gc-hand-queue"><h4>Warteschlange</h4>' +
            '<div id="gc-hand-queue-list"><p class="gc-hand-queue__empty">Keine Wortmeldungen</p></div></div>';
    }

    // ================================================================
    // INTERAKTIONEN
    // ================================================================

    window.sendMessage = async function () {
        var input = document.getElementById('gc-message-input');
        var content = input ? input.value.trim() : '';
        if (!content || isSending) return;

        isSending = true;
        updateSendButton();

        try {
            var res = await API.post('/group-coaching/' + roomId + '/messages', { content: content });

            if (res.message) addMessage(res.message);
            if (res.ai_response) {
                addMessage(res.ai_response);
                if (room.voice_auto_play && res.ai_response.voice_url) {
                    playVoice(res.ai_response.voice_url, res.ai_response.id);
                }
            }
            input.value = '';
        } catch (err) {
            showToast(err.message || 'Nachricht konnte nicht gesendet werden', 'error');
        } finally {
            isSending = false;
            updateSendButton();
        }
    };

    window.handleInputKeydown = function (e) {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
    };

    window.raiseHand = async function () {
        var preview = prompt('Optional: Worum geht es? (kurze Vorschau fuer den Coach)');
        try {
            await API.post('/group-coaching/' + roomId + '/hand-raise', { question_preview: preview || null });
            isHandRaised = true;
            document.getElementById('gc-input-area').innerHTML = renderInputArea();
            showToast('Hand gehoben — warte auf Freigabe', 'info');
        } catch (err) {
            showToast(err.message || 'Hand heben fehlgeschlagen', 'error');
        }
    };

    window.lowerHand = async function () {
        try {
            await API.delete('/group-coaching/' + roomId + '/hand-raise');
            isHandRaised = false;
            document.getElementById('gc-input-area').innerHTML = renderInputArea();
        } catch (err) {
            showToast(err.message || 'Fehler', 'error');
        }
    };

    window.toggleVoice = function (url, msgId) {
        var audio = document.getElementById('gc-audio-' + msgId);
        if (!audio) return;
        if (audio.paused) {
            document.querySelectorAll('.gc-room audio').forEach(function(a) {
                if (a.id !== 'gc-audio-' + msgId) a.pause();
            });
            audio.play();
        } else {
            audio.pause();
        }
    };

    window.leaveAndGoBack = async function () {
        stopPolling();
        try { await API.post('/group-coaching/' + roomId + '/leave'); } catch (e) {}
        Router.navigate('/group-coaching');
    };

    function playVoice(url, msgId) {
        var audio = document.getElementById('gc-audio-' + msgId);
        if (audio) audio.play();
    }

    // ================================================================
    // POLLING
    // ================================================================

    function startPolling() {
        pollingInterval = setInterval(async function() {
            try {
                var res = await API.get('/group-coaching/' + roomId + '/messages?after_id=' + lastMessageId);
                if (res.messages && res.messages.length > 0) {
                    res.messages.forEach(function(msg) {
                        if (!messages.find(function(m) { return m.id === msg.id; })) {
                            addMessage(msg);
                        }
                    });
                }
            } catch (e) {
                if (e.status === 403 || e.status === 404) {
                    stopPolling();
                    showToast('Die Coaching-Session wurde beendet.', 'info');
                }
            }
        }, 3000);
    }

    function stopPolling() {
        if (pollingInterval) { clearInterval(pollingInterval); pollingInterval = null; }
    }

    // ================================================================
    // HILFSFUNKTIONEN
    // ================================================================

    function addMessage(msg) {
        messages.push(msg);
        if (msg.id > lastMessageId) lastMessageId = msg.id;

        var cont = document.getElementById('gc-messages');
        if (!cont) return;

        var empty = cont.querySelector('.gc-messages__empty');
        if (empty) empty.remove();

        var tempDiv = document.createElement('div');
        tempDiv.innerHTML = renderSingleMessage(msg);
        cont.appendChild(tempDiv.firstElementChild);
        scrollToBottom();
    }

    function renderSingleMessage(msg) {
        if (msg.role === 'assistant') {
            return '<div class="gc-msg gc-msg--ai"><div class="gc-msg__avatar">AI</div><div class="gc-msg__body">' +
                '<div class="gc-msg__name">KI-Coach</div><div class="gc-msg__text">' + formatAiText(msg.content) + '</div>' +
                (msg.voice_url ? renderVoicePlayer(msg.voice_url, msg.id) : '') + '</div></div>';
        }
        var isOwn = msg.user_id == Auth.userId();
        return '<div class="gc-msg gc-msg--user' + (isOwn ? ' gc-msg--own' : '') + '">' +
            '<div class="gc-msg__avatar">' + (msg.user_name || 'U').charAt(0).toUpperCase() + '</div>' +
            '<div class="gc-msg__body"><div class="gc-msg__name">' + escHtml(msg.user_name || 'Teilnehmer') + '</div>' +
            '<div class="gc-msg__text">' + escHtml(msg.content) + '</div></div></div>';
    }

    function scrollToBottom() {
        var el = document.getElementById('gc-messages');
        if (el) el.scrollTop = el.scrollHeight;
    }

    function updateSendButton() {
        var btn = document.getElementById('gc-send-btn');
        var input = document.getElementById('gc-message-input');
        if (btn) { btn.disabled = isSending; btn.innerHTML = isSending ? '...' : '&rarr;'; }
        if (input) input.disabled = isSending;
    }

    function formatAiText(text) {
        return escHtml(text).replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>');
    }

    function escHtml(str) {
        if (!str) return '';
        return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function showToast(msg, type) {
        if (typeof Toast !== 'undefined') Toast.show(msg, type);
    }

    window.addEventListener('beforeunload', function() { stopPolling(); });
}
