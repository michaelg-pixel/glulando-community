/**
 * coaching-voice-player.js
 * 
 * Patch f&uuml;r coaching-room.js:
 * 1. Audio-Player bei Nachrichten mit voice_url
 * 2. KI-Antworten mit voice_url abspielen
 * 
 * Wird NACH coaching-room.js geladen.
 */

(function() {
    // Original-Renderer &uuml;berschreiben
    var _origRenderMsg = window.renderCoachMsg;
    if (!_origRenderMsg) return;

    window.renderCoachMsg = function(m) {
        if (m.message_type === 'system') {
            return '<div class="text-center text-sm text-muted" style="padding:8px 0;">\u2014 ' + H.esc(m.content) + ' \u2014</div>';
        }

        var mine = m.is_mine;
        var aiTag = m.is_ai ? '<span style="font-size:10px;opacity:0.7;margin-left:4px;">\ud83e\udd16</span>' : '';
        var html = '';

        if (m.media_url && m.message_type === 'image') {
            html += '<div style="margin-bottom:6px;"><img src="' + H.esc(m.media_url) + '" style="max-height:200px;border-radius:8px;cursor:pointer;" onclick="window.open(\'' + H.esc(m.media_url) + '\',\'_blank\')"></div>';
        }
        if (m.content) html += '<div style="white-space:pre-wrap;">' + H.esc(m.content) + '</div>';

        // Voice-Player
        if (m.voice_url) {
            html += buildVoicePlayer(m.voice_url, m.voice_provider);
        }

        var ini = (m.sender && m.sender.name) ? m.sender.name[0].toUpperCase() : '?';
        var nameHtml = !mine ? '<div class="text-sm font-semibold" style="margin-bottom:4px;">' + H.esc(m.sender && m.sender.name || '') + aiTag + '</div>' : '';
        var avatarHtml = !mine ? '<div class="avatar" style="width:32px;height:32px;font-size:13px;flex-shrink:0;">' + ini + '</div>' : '';

        return '<div class="flex gap-2 mb-3 ' + (mine ? 'flex-row-reverse' : '') + '" style="max-width:85%;' + (mine ? 'margin-left:auto' : '') + '">'
            + avatarHtml
            + '<div style="padding:10px 14px;border-radius:12px;' + (mine ? 'background:var(--primary);color:#fff;border-bottom-right-radius:4px;' : 'background:var(--bg-secondary);border-bottom-left-radius:4px;') + '">'
            + nameHtml + html
            + '<div class="text-sm" style="margin-top:4px;opacity:0.6;font-size:11px;">' + H.ago(m.created_at) + '</div>'
            + '</div></div>';
    };

    // KI-Antwort mit Voice patchen
    var _origAppendAi = window.appendCoachAiMsg;
    window.appendCoachAiMsg = function(container, msg) {
        if (!container || typeof container.appendChild !== 'function') return;

        var ini = (msg.sender && msg.sender.name) ? msg.sender.name[0].toUpperCase() : '\ud83e\udd16';
        var voiceHtml = msg.voice_url ? buildVoicePlayer(msg.voice_url, '') : '';

        var div = document.createElement('div');
        div.className = 'flex gap-2 mb-3';
        div.style.maxWidth = '85%';
        div.innerHTML = '<div class="avatar" style="width:32px;height:32px;font-size:13px;flex-shrink:0;">' + ini + '</div>'
            + '<div style="padding:10px 14px;border-radius:12px;background:var(--bg-secondary);border-bottom-left-radius:4px;">'
            + '<div class="text-sm font-semibold" style="margin-bottom:4px;">' + H.esc(msg.sender && msg.sender.name || 'KI-Coach') + ' <span style="font-size:10px;opacity:0.7;">\ud83e\udd16</span></div>'
            + '<div style="white-space:pre-wrap;">' + H.esc(msg.content || '') + '</div>'
            + voiceHtml
            + '<div class="text-sm" style="margin-top:4px;opacity:0.6;font-size:11px;">gerade eben</div>'
            + '</div>';

        container.appendChild(div);
        container.scrollTop = container.scrollHeight;

        // Auto-Play wenn kurze Nachricht
        if (msg.voice_url && (msg.content || '').length < 300) {
            setTimeout(function() {
                var audio = div.querySelector('audio');
                if (audio) audio.play().catch(function() {});
            }, 500);
        }
    };

    // ═══ Voice Player Builder ═══

    function buildVoicePlayer(url, provider) {
        var id = 'vp-' + Math.random().toString(36).substr(2, 6);
        return '<div class="coaching-voice-player" style="margin-top:8px;">'
            + '<div class="flex items-center gap-2">'
            + '<button class="btn btn-ghost btn-sm" onclick="toggleCoachVoice(\'' + id + '\',\'' + H.esc(url) + '\')" id="' + id + '-btn" '
            + 'style="width:36px;height:36px;border-radius:50%;padding:0;display:flex;align-items:center;justify-content:center;font-size:16px;background:var(--primary-bg);">'
            + '\u25b6\ufe0f</button>'
            + '<div id="' + id + '-bar" style="flex:1;height:4px;background:var(--border);border-radius:2px;position:relative;cursor:pointer;" onclick="seekCoachVoice(event,\'' + id + '\')">'
            + '<div id="' + id + '-progress" style="width:0%;height:100%;background:var(--primary);border-radius:2px;transition:width 0.2s;"></div>'
            + '</div>'
            + '<span id="' + id + '-time" class="text-sm text-muted" style="min-width:36px;text-align:right;font-size:11px;">0:00</span>'
            + '</div>'
            + '<audio id="' + id + '" preload="none" src="' + H.esc(url) + '"></audio>'
            + (provider ? '<div class="text-sm text-muted" style="margin-top:2px;font-size:10px;">\ud83d\udd0a ' + H.esc(provider) + '</div>' : '')
            + '</div>';
    }

    // ═══ Global Player Controls ═══

    window.toggleCoachVoice = function(id, url) {
        var audio = document.getElementById(id);
        if (!audio) return;

        if (audio.paused) {
            // Andere Player stoppen
            document.querySelectorAll('.coaching-voice-player audio').forEach(function(a) {
                if (a.id !== id && !a.paused) { a.pause(); a.currentTime = 0; updatePlayerUI(a.id, false); }
            });
            audio.play().catch(function() {});
            updatePlayerUI(id, true);
            audio.ontimeupdate = function() { updateProgress(id); };
            audio.onended = function() { updatePlayerUI(id, false); audio.currentTime = 0; };
        } else {
            audio.pause();
            updatePlayerUI(id, false);
        }
    };

    window.seekCoachVoice = function(e, id) {
        var audio = document.getElementById(id);
        var bar = document.getElementById(id + '-bar');
        if (!audio || !bar) return;
        var rect = bar.getBoundingClientRect();
        var pct = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
        if (audio.duration) audio.currentTime = pct * audio.duration;
    };

    function updatePlayerUI(id, playing) {
        var btn = document.getElementById(id + '-btn');
        if (btn) btn.textContent = playing ? '\u23f8\ufe0f' : '\u25b6\ufe0f';
    }

    function updateProgress(id) {
        var audio = document.getElementById(id);
        var progress = document.getElementById(id + '-progress');
        var timeEl = document.getElementById(id + '-time');
        if (!audio || !progress) return;
        var pct = audio.duration ? (audio.currentTime / audio.duration * 100) : 0;
        progress.style.width = pct + '%';
        if (timeEl) {
            var t = Math.floor(audio.currentTime);
            timeEl.textContent = Math.floor(t / 60) + ':' + String(t % 60).padStart(2, '0');
        }
    }
})();
