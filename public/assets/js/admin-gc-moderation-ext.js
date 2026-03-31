/**
 * admin-gc-moderation-ext.js
 * 
 * Erweitert den Moderations-View um:
 * 1. KI-AutoPilot Steuerung (Welcome, Progress, WrapUp)
 * 2. Coach-Nachrichtenfeld (Admin schreibt direkt im Raum)
 * 3. Live-Chat-Feed (letzte Nachrichten sichtbar)
 * 
 * Wird NACH admin-group-coaching.js geladen
 */

(function() {
    // Original openModeration merken und erweitern
    var _origOpenModeration = window.openModeration;
    if (!_origOpenModeration) return;

    window.openModeration = async function(roomId) {
        await _origOpenModeration(roomId);
        // Nach Render: UI injizieren
        setTimeout(function() { injectModerationExt(roomId); }, 80);
    };

    function injectModerationExt(roomId) {
        var container = document.getElementById('app-content');
        if (!container) return;

        // Pr\u00fcfe ob schon injiziert
        if (document.getElementById('gc-mod-ext')) return;

        // Vor dem "Session beenden" Button einf\u00fcgen
        var endBtn = container.querySelector('.btn-danger');
        if (!endBtn) return;

        var ext = document.createElement('div');
        ext.id = 'gc-mod-ext';

        // ═══ AutoPilot Toolbar ═══
        ext.innerHTML = '<div class="card mb-3"><div class="card-header"><h3>🤖 KI-AutoPilot</h3></div><div class="card-body">'
            + '<div class="gc-autopilot-bar">'
            + '<button class="btn btn-primary btn-sm" id="gc-ap-welcome" onclick="gcAutoWelcome(' + roomId + ')">👋 Session er&ouml;ffnen</button>'
            + '<button class="btn btn-ghost btn-sm" id="gc-ap-progress" onclick="gcAutoProgress(' + roomId + ')">➡️ N&auml;chstes Thema</button>'
            + '<button class="btn btn-ghost btn-sm" id="gc-ap-wrapup" onclick="gcAutoWrapUp(' + roomId + ')">🏁 Abschluss</button>'
            + '</div>'
            + '<div id="gc-ap-topic-row" style="display:none;margin-top:8px">'
            + '<div class="flex gap-2"><input class="form-input" id="gc-ap-topic" type="text" placeholder="Thema angeben (optional)">'
            + '<button class="btn btn-primary btn-sm" onclick="gcAutoProgressWithTopic(' + roomId + ')">Senden</button>'
            + '<button class="btn btn-ghost btn-sm" onclick="document.getElementById(\'gc-ap-topic-row\').style.display=\'none\'">✕</button></div>'
            + '</div>'
            + '<div id="gc-ap-status" class="text-sm text-muted mt-2" style="display:none"></div>'
            + '</div></div>'

            // ═══ Coach-Nachrichten ═══
            + '<div class="card mb-3"><div class="card-header"><h3>💬 Coach-Nachricht senden</h3></div><div class="card-body">'
            + '<div class="flex gap-2">'
            + '<textarea class="form-textarea" id="gc-coach-msg" rows="2" placeholder="Deine Nachricht an die Teilnehmer..." style="flex:1;resize:none"></textarea>'
            + '<div style="display:flex;flex-direction:column;gap:4px">'
            + '<button class="btn btn-primary btn-sm" onclick="gcSendCoachMsg(' + roomId + ',false)" style="white-space:nowrap">Senden</button>'
            + '<button class="btn btn-ghost btn-sm" onclick="gcSendCoachMsg(' + roomId + ',true)" style="white-space:nowrap;font-size:11px">+ KI</button>'
            + '</div></div>'
            + '<p class="text-sm text-muted mt-1">\"+ KI\" = KI reagiert auf deine Nachricht</p>'
            + '</div></div>'

            // ═══ Live-Chat-Feed ═══
            + '<div class="card mb-3"><div class="card-header flex justify-between items-center">'
            + '<h3>📨 Live-Chat</h3>'
            + '<button class="btn btn-ghost btn-sm" onclick="gcRefreshChat(' + roomId + ')">Aktualisieren</button>'
            + '</div><div class="card-body" id="gc-live-chat" style="max-height:300px;overflow-y:auto">'
            + '<p class="text-muted text-sm">Wird geladen...</p>'
            + '</div></div>';

        endBtn.parentNode.insertBefore(ext, endBtn);

        // Chat laden
        gcRefreshChat(roomId);
    }

    // ═══ AutoPilot Funktionen ═══

    window.gcAutoWelcome = async function(roomId) {
        setApStatus('KI er\u00f6ffnet die Session...');
        disableApButtons(true);
        try {
            var res = await API.post('/admin/group-coaching/' + roomId + '/auto-welcome');
            Toast.success('Session er\u00f6ffnet');
            gcRefreshChat(roomId);
        } catch (err) { Toast.error(err.message || 'Fehler'); }
        finally { disableApButtons(false); setApStatus(''); }
    };

    window.gcAutoProgress = function(roomId) {
        var row = document.getElementById('gc-ap-topic-row');
        if (row) row.style.display = row.style.display === 'none' ? 'block' : 'none';
    };

    window.gcAutoProgressWithTopic = async function(roomId) {
        var topic = document.getElementById('gc-ap-topic')?.value?.trim() || '';
        setApStatus('KI leitet zum n\u00e4chsten Thema...');
        disableApButtons(true);
        try {
            await API.post('/admin/group-coaching/' + roomId + '/auto-progress', { topic: topic || null });
            Toast.success('Thema\u00fcbergang gesendet');
            document.getElementById('gc-ap-topic-row').style.display = 'none';
            document.getElementById('gc-ap-topic').value = '';
            gcRefreshChat(roomId);
        } catch (err) { Toast.error(err.message || 'Fehler'); }
        finally { disableApButtons(false); setApStatus(''); }
    };

    window.gcAutoWrapUp = async function(roomId) {
        if (!confirm('Session-Abschluss durch KI generieren?')) return;
        setApStatus('KI erstellt Zusammenfassung...');
        disableApButtons(true);
        try {
            await API.post('/admin/group-coaching/' + roomId + '/auto-wrapup');
            Toast.success('Abschluss gesendet');
            gcRefreshChat(roomId);
        } catch (err) { Toast.error(err.message || 'Fehler'); }
        finally { disableApButtons(false); setApStatus(''); }
    };

    // ═══ Coach-Nachricht senden ═══

    window.gcSendCoachMsg = async function(roomId, triggerAi) {
        var ta = document.getElementById('gc-coach-msg');
        var content = ta ? ta.value.trim() : '';
        if (!content) { Toast.error('Nachricht eingeben'); return; }

        try {
            await API.post('/admin/group-coaching/' + roomId + '/coach-message', {
                content: content,
                trigger_ai: triggerAi
            });
            ta.value = '';
            Toast.success(triggerAi ? 'Gesendet + KI antwortet' : 'Gesendet');
            gcRefreshChat(roomId);
        } catch (err) { Toast.error(err.message || 'Fehler'); }
    };

    // ═══ Live-Chat-Feed ═══

    window.gcRefreshChat = async function(roomId) {
        var chatEl = document.getElementById('gc-live-chat');
        if (!chatEl) return;

        try {
            var res = await API.get('/admin/group-coaching/' + roomId + '/participants');
            var msgRes = await API.get('/group-coaching/' + roomId + '/messages?limit=30');
            var messages = (msgRes && msgRes.messages) ? msgRes.messages : [];

            if (messages.length === 0) {
                chatEl.innerHTML = '<p class="text-muted text-sm">Noch keine Nachrichten</p>';
                return;
            }

            var html = '';
            messages.slice(-20).forEach(function(m) {
                var roleIcon = { assistant: '🤖', moderator: '👨\u200d🏫', user: '👤', system: 'ℹ️' }[m.role] || '💬';
                var roleCls = m.role === 'assistant' ? 'gc-chat-ai' : m.role === 'moderator' ? 'gc-chat-coach' : '';
                var name = m.role === 'assistant' ? 'KI-Coach' : m.role === 'moderator' ? 'Coach' : (m.user_name || 'Member');
                var time = m.created_at ? new Date(m.created_at).toLocaleTimeString('de-DE', {hour:'2-digit',minute:'2-digit'}) : '';

                html += '<div class="gc-chat-msg ' + roleCls + '">';
                html += '<div class="gc-chat-msg__head"><span>' + roleIcon + ' <strong>' + escH(name) + '</strong></span><span class="text-muted">' + time + '</span></div>';
                html += '<div class="gc-chat-msg__text">' + escH(m.content).substring(0, 300) + (m.content.length > 300 ? '...' : '') + '</div>';
                if (m.voice_url) html += '<span class="text-sm text-muted">🔊 Voice</span>';
                if (m.rag_confidence) html += '<span class="text-sm text-muted"> &middot; 📚 RAG ' + Math.round(m.rag_confidence * 100) + '%</span>';
                html += '</div>';
            });

            chatEl.innerHTML = html;
            chatEl.scrollTop = chatEl.scrollHeight;
        } catch (err) {
            chatEl.innerHTML = '<p class="text-danger text-sm">' + escH(err.message || 'Fehler') + '</p>';
        }
    };

    // ═══ Helpers ═══

    function setApStatus(msg) {
        var el = document.getElementById('gc-ap-status');
        if (el) { el.textContent = msg; el.style.display = msg ? 'block' : 'none'; }
    }

    function disableApButtons(disabled) {
        ['gc-ap-welcome','gc-ap-progress','gc-ap-wrapup'].forEach(function(id) {
            var btn = document.getElementById(id);
            if (btn) btn.disabled = disabled;
        });
    }

    function escH(s) { return s ? s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;') : ''; }
})();
