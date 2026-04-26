/**
 * admin-group-coaching-v2.js
 * v2.1: + Media-Felder (thumbnail/evergreen_video) zuverlässig im POST/PATCH
 *       — eliminiert Race-Condition mit admin-gc-media-delete.js
 * v2.0: Credit-Tier-Auswahl, Pre-Questions, Warteliste, Agenda
 */

(function() {
    var creditTiers = null;

    var origShowCreateForm = window.showCreateForm;
    window.showCreateForm = async function() {
        if (!creditTiers) {
            try {
                var res = await API.get('/admin/group-coaching/credit-preview');
                creditTiers = res.tiers;
            } catch(e) { creditTiers = null; }
        }
        origShowCreateForm();
        setTimeout(injectCreditTierUI, 50);
    };

    function injectCreditTierUI() {
        var body = document.querySelector('.modal-body');
        if (!body) return;
        var hrs = body.querySelectorAll('hr');
        if (hrs.length < 3) return;

        var tierHtml = '<hr style="margin:16px 0;border-color:var(--border,#E5E7EB)">';
        tierHtml += '<h3 style="margin-bottom:8px">💎 Credit-Tier</h3>';
        tierHtml += '<p class="text-sm text-muted mb-3">Bestimmt welche KI-Features bei dieser Session aktiv sind.</p>';
        tierHtml += '<div id="gc-tier-cards" style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px">';

        var tiers = [
            { key: 'basic', label: 'Basic', icon: '📋', credits: 0, desc: 'Manuell einladen, kein Voice, kein KI' },
            { key: 'smart', label: 'Smart', icon: '⚡', credits: creditTiers?.smart?.credits || 5, desc: 'Google TTS, KI-Agenda, Reminder, Summary' },
            { key: 'premium', label: 'Premium', icon: '👑', credits: creditTiers?.premium?.credits || 48, desc: 'Voice Clone, Personalisiert, KI-Live, Transkription' }
        ];

        tiers.forEach(function(t) {
            var sel = t.key === 'basic' ? ' gc-tier-active' : '';
            tierHtml += '<div class="card gc-tier-card' + sel + '" data-tier="' + t.key + '" '
                + 'onclick="selectTier(\'' + t.key + '\')" '
                + 'style="cursor:pointer;padding:12px;text-align:center;border:2px solid '
                + (t.key === 'basic' ? 'var(--primary,#6366F1)' : 'var(--border,#E5E7EB)') + ';border-radius:8px">'
                + '<div style="font-size:24px">' + t.icon + '</div>'
                + '<div class="font-semibold" style="margin:4px 0">' + t.label + '</div>'
                + '<div class="text-sm text-muted">' + t.desc + '</div>'
                + '<div style="margin-top:8px;font-weight:600;color:var(--primary,#6366F1)">'
                + (t.credits > 0 ? t.credits + ' Credits' : 'Kostenlos') + '</div></div>';
        });

        tierHtml += '</div><input type="hidden" id="gc-credit-tier" value="basic">';

        if (creditTiers?.premium?.noshow_per_member) {
            tierHtml += '<p id="gc-noshow-info" class="text-sm text-muted mt-2" style="display:none">'
                + '⚠️ No-Show Follow-Up: ' + creditTiers.premium.noshow_per_member
                + ' Credits/Member (wird on-demand abgerechnet)</p>';
        }

        tierHtml += '<div class="mt-3" id="gc-v2-options" style="display:none">';
        tierHtml += '<label class="text-sm"><input type="checkbox" id="gc-waitlist" checked> Warteliste bei vollem Raum</label><br>';
        tierHtml += '<label class="text-sm"><input type="checkbox" id="gc-pre-questions" checked> Fragen-Vorregistrierung</label><br>';
        tierHtml += '<label class="text-sm"><input type="checkbox" id="gc-reminders" checked> Reminder-Kaskade (24h/1h/5min)</label><br>';
        tierHtml += '<label class="text-sm"><input type="checkbox" id="gc-noshow" checked> No-Show Follow-Up</label></div>';

        hrs[2].insertAdjacentHTML('beforebegin', tierHtml);
    }

    window.selectTier = function(tier) {
        document.getElementById('gc-credit-tier').value = tier;
        document.querySelectorAll('.gc-tier-card').forEach(function(c) {
            var isSel = c.getAttribute('data-tier') === tier;
            c.style.borderColor = isSel ? 'var(--primary,#6366F1)' : 'var(--border,#E5E7EB)';
            c.className = 'card gc-tier-card' + (isSel ? ' gc-tier-active' : '');
        });
        var opts = document.getElementById('gc-v2-options');
        var noshowInfo = document.getElementById('gc-noshow-info');
        if (opts) opts.style.display = tier !== 'basic' ? 'block' : 'none';
        if (noshowInfo) noshowInfo.style.display = tier === 'premium' ? 'block' : 'none';
    };

    // ★ v2.1: saveRoom mit Media-Feldern (zuverlässig, ohne Race-Condition)
    window.saveRoom = async function(existingId) {
        var tierEl = document.getElementById('gc-credit-tier');
        var tier = tierEl ? tierEl.value : 'basic';

        // Media-Felder aus admin-gc-media-delete.js Hidden-Inputs
        var thumbnailUrl = document.getElementById('gc-thumbnail-url')?.value || null;
        var evergreenVideoUrl = document.getElementById('gc-evergreen-video-url')?.value || null;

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
            moderation_mode: document.getElementById('gc-moderation-mode').value,
            credit_tier: tier,
            waitlist_enabled: document.getElementById('gc-waitlist')?.checked ?? true,
            pre_questions_enabled: document.getElementById('gc-pre-questions')?.checked ?? true,
            reminder_enabled: document.getElementById('gc-reminders')?.checked ?? true,
            noshow_followup_enabled: document.getElementById('gc-noshow')?.checked ?? true,
            // ★ v2.1: thumbnail_url ist im Backend-INSERT bereits enthalten
            thumbnail_url: thumbnailUrl
        };

        if (!data.title) { Toast.error('Titel ist erforderlich'); return; }

        try {
            var roomId = existingId;
            if (existingId) {
                // PATCH: alle Felder inkl. evergreen direkt
                data.evergreen_video_url = evergreenVideoUrl;
                data.evergreen_enabled = evergreenVideoUrl ? 1 : 0;
                await API.patch('/admin/group-coaching/' + existingId, data);
                Toast.success('Raum aktualisiert');
            } else {
                // POST: Backend-INSERT akzeptiert thumbnail_url, aber NICHT evergreen_*
                var res = await API.post('/admin/group-coaching', data);
                roomId = res?.id || res?.data?.id;

                // ★ Nachgelagerter PATCH für evergreen_video (Backend-INSERT-Limitation)
                if (roomId && evergreenVideoUrl) {
                    try {
                        await API.patch('/admin/group-coaching/' + roomId, {
                            evergreen_video_url: evergreenVideoUrl,
                            evergreen_enabled: 1
                        });
                    } catch (e) { /* nicht-fatal */ }
                }

                var msg = 'Coaching-Raum erstellt';
                if (res.notifications && res.notifications.voice > 0) {
                    msg += ' — ' + res.notifications.voice + ' Voice-Einladungen geplant';
                }
                Toast.success(msg);
            }
            closeModal();
            if (typeof loadRooms === 'function') loadRooms();
            else location.reload();
        } catch (err) {
            Toast.error(err.message || 'Fehler beim Speichern');
        }
    };

    window.showPreQuestions = async function(roomId) {
        try {
            var res = await API.get('/admin/group-coaching/' + roomId + '/pre-questions');
            var questions = res.questions || [];
            var modal = document.getElementById('gc-modal');
            if (!modal) return;

            var html = '<div class="modal-content" style="max-width:600px;max-height:80vh;overflow-y:auto">';
            html += '<div class="modal-header"><h3>📝 Vorab-Fragen</h3>';
            html += '<button class="btn btn-ghost btn-sm" onclick="closeModal()">✕</button></div>';
            html += '<div class="modal-body">';

            if (questions.length === 0) {
                html += '<p class="text-muted">Noch keine Fragen eingereicht.</p>';
            } else {
                questions.forEach(function(q) {
                    html += '<div class="mb-3 pb-3" style="border-bottom:1px solid var(--border,#E5E7EB)">';
                    html += '<div class="flex justify-between">';
                    html += '<strong>' + escHtml(q.name) + '</strong>';
                    html += '<span class="badge badge-neutral">👍 ' + q.upvotes + '</span></div>';
                    html += '<p class="mt-1">' + escHtml(q.question) + '</p></div>';
                });
            }

            html += '<button class="btn btn-primary mt-3" onclick="generateAgenda(' + roomId + ')">🤖 KI-Agenda generieren</button>';
            html += '<div id="gc-agenda-result" class="mt-3"></div>';
            html += '</div></div>';

            modal.innerHTML = html;
            modal.className = 'modal-backdrop';
        } catch(e) { Toast.error(e.message); }
    };

    window.generateAgenda = async function(roomId) {
        var el = document.getElementById('gc-agenda-result');
        if (el) el.innerHTML = '<div class="skeleton" style="height:100px"></div>';
        try {
            var res = await API.post('/admin/group-coaching/' + roomId + '/generate-agenda');
            if (el) el.innerHTML = '<div class="card"><div class="card-body"><pre style="white-space:pre-wrap">'
                + escHtml(res.agenda || 'Keine Agenda generiert') + '</pre></div></div>';
        } catch(e) { if (el) el.innerHTML = '<p class="text-danger">' + escHtml(e.message) + '</p>'; }
    };

    function escHtml(s) {
        if (!s) return '';
        return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
})();
