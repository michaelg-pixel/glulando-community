/**
 * glulando.de — Admin GC Model Sync v1.1
 * v1.1: + Save-Hook fix — wraps saveRoom AFTER PageAdminGroupCoaching defines it,
 *        sendet thumbnail_url + evergreen_video_url + meeting_type ZUVERLÄSSIG
 * v1.0: Provider/Model Sync + Loom-Hinweis + External-Meeting-Warning
 */

(function() {
    var MODELS = {
        gemini: [
            { v: 'gemini-2.0-flash',  l: '⚡ Gemini 2.0 Flash (günstig)' },
            { v: 'gemini-2.5-flash',  l: '⚡ Gemini 2.5 Flash' },
            { v: 'gemini-1.5-pro',    l: '🧠 Gemini 1.5 Pro' }
        ],
        claude: [
            { v: 'claude-haiku-4-5-20251001', l: '⚡ Claude Haiku 4.5 (günstig)' },
            { v: 'claude-sonnet-4-6',         l: '✨ Claude Sonnet 4.6' },
            { v: 'claude-opus-4-7',           l: '👑 Claude Opus 4.7 (Premium)' }
        ],
        openai: [
            { v: 'gpt-4o-mini', l: '⚡ GPT-4o Mini' },
            { v: 'gpt-4o',      l: '🧠 GPT-4o' }
        ]
    };

    function buildModelSelect(provider, currentModel) {
        var list = MODELS[provider] || MODELS.gemini;
        var found = list.some(function(m) { return m.v === currentModel; });
        var fallback = list[0].v;
        var sel = '<select class="form-input" id="gc-ai-model" data-synced="1">';
        list.forEach(function(m) {
            var isSel = (currentModel && m.v === currentModel) || (!found && m.v === fallback);
            sel += '<option value="' + m.v + '"' + (isSel ? ' selected' : '') + '>' + m.l + '</option>';
        });
        sel += '</select>';
        return { html: sel, value: found ? currentModel : fallback };
    }

    function replaceModelInput(currentModel) {
        var oldInput = document.getElementById('gc-ai-model');
        if (!oldInput || oldInput.dataset.synced === '1') return;
        var providerEl = document.getElementById('gc-ai-provider');
        var provider = providerEl ? providerEl.value : 'gemini';
        var built = buildModelSelect(provider, currentModel || oldInput.value || '');
        var wrap = document.createElement('div'); wrap.innerHTML = built.html;
        oldInput.replaceWith(wrap.firstChild);
    }

    function onProviderChange() {
        var providerEl = document.getElementById('gc-ai-provider');
        var modelEl = document.getElementById('gc-ai-model');
        if (!providerEl || !modelEl) return;
        var built = buildModelSelect(providerEl.value, modelEl.value);
        var wrap = document.createElement('div'); wrap.innerHTML = built.html;
        modelEl.replaceWith(wrap.firstChild);
        attachListeners();
    }

    function attachListeners() {
        var providerEl = document.getElementById('gc-ai-provider');
        if (providerEl && !providerEl.dataset.syncBound) {
            providerEl.dataset.syncBound = '1';
            providerEl.addEventListener('change', onProviderChange);
        }
    }

    function injectHints() {
        var evergreenInput = document.getElementById('gc-evergreen-video-url');
        if (evergreenInput && !document.getElementById('gc-loom-hint')) {
            var hintBox = document.createElement('div');
            hintBox.id = 'gc-loom-hint';
            hintBox.style.cssText = 'background:rgba(99,102,241,.06);padding:6px 10px;border-radius:6px;margin-top:4px;font-size:12px;color:var(--text-muted,#6B7280);';
            hintBox.innerHTML = '\u{1F4A1} Loom/Vimeo/YouTube hier einf\u00FCgen \u2014 KI + RAG laufen parallel im Chat weiter.';
            if (evergreenInput.parentNode) evergreenInput.parentNode.appendChild(hintBox);
        }

        var meetingType = document.getElementById('gc-meeting-type');
        if (meetingType && !meetingType.dataset.warnBound) {
            meetingType.dataset.warnBound = '1';
            var updateWarn = function() {
                var existing = document.getElementById('gc-external-warn');
                var isExternal = ['zoom','google_meet','teams','custom'].includes(meetingType.value);
                if (isExternal && !existing) {
                    var warn = document.createElement('div');
                    warn.id = 'gc-external-warn';
                    warn.style.cssText = 'background:rgba(239,68,68,.08);border-left:3px solid #EF4444;padding:10px 12px;border-radius:6px;margin-top:8px;font-size:13px;';
                    warn.innerHTML = '\u26A0\uFE0F <strong>Achtung:</strong> Bei externem Meeting wird der KI-Agent inkl. RAG/Wissensbasis automatisch deaktiviert. Member verlassen die Plattform.';
                    var grp = meetingType.closest('.form-group'); if (grp) grp.appendChild(warn);
                } else if (!isExternal && existing) { existing.remove(); }
            };
            meetingType.addEventListener('change', updateWarn);
            updateWarn();
        }
    }

    function patchModal() {
        var modelEl = document.getElementById('gc-ai-model');
        if (modelEl && modelEl.tagName === 'INPUT') {
            replaceModelInput(modelEl.value);
            attachListeners();
        }
        injectHints();
    }

    // ═══ ROBUSTER SAVE-HOOK ═══
    // Re-installiert sich nach jedem Render (gegen Race mit PageAdminGroupCoaching)
    function installSaveHook() {
        if (typeof window.saveRoom !== 'function') return false;
        if (window.saveRoom._gcMediaHooked) return true;

        var origSave = window.saveRoom;
        window.saveRoom = async function(existingId) {
            // Snapshot ALLER Modal-Felder VOR dem Save (Hidden-Inputs könnten verschwinden)
            var tu = document.getElementById('gc-thumbnail-url')?.value || null;
            var vu = document.getElementById('gc-evergreen-video-url')?.value || null;
            var mt = document.getElementById('gc-meeting-type')?.value || null;
            var mu = document.getElementById('gc-meeting-url')?.value || null;
            var titleVal = document.getElementById('gc-title')?.value?.trim() || '';

            // Original-Save ausführen
            var result = await origSave.apply(this, arguments);

            // Nach Save: bei NEUEM Raum den frischen Raum finden, dann Media+Meeting patchen
            try {
                var targetId = existingId || null;
                if (!targetId && titleVal) {
                    var list = await API.get('/admin/group-coaching');
                    var match = (list?.rooms || []).find(function(r) { return r.title === titleVal; });
                    if (match) targetId = match.id;
                }
                if (targetId && (tu || vu || mt)) {
                    var patchData = {};
                    if (tu) patchData.thumbnail_url = tu;
                    if (vu) { patchData.evergreen_video_url = vu; patchData.evergreen_enabled = 1; }
                    if (mt) {
                        patchData.meeting_type = mt;
                        if (mu) patchData.meeting_url = mu;
                        patchData.video_enabled = mt === 'video_chat' ? 1 : 0;
                    }
                    if (Object.keys(patchData).length) {
                        await API.patch('/admin/group-coaching/' + targetId, patchData);
                        if (typeof loadRooms === 'function') loadRooms();
                    }
                }
            } catch (e) { /* silent — Hauptsave hat geklappt */ }

            return result;
        };
        window.saveRoom._gcMediaHooked = true;
        return true;
    }

    var obs = new MutationObserver(function() {
        patchModal();
        installSaveHook();
    });
    obs.observe(document.body, { childList: true, subtree: true });

    setTimeout(function() { patchModal(); installSaveHook(); }, 500);

    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(function() {
            if (location.pathname.includes('/admin/group-coaching')) {
                // Mehrfach-Retry weil PageAdminGroupCoaching saveRoom ggf. erst spät setzt
                setTimeout(installSaveHook, 100);
                setTimeout(installSaveHook, 400);
                setTimeout(installSaveHook, 1000);
            }
        });
    }
})();
