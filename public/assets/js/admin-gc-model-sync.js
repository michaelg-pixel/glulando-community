/**
 * glulando.de — Admin GC Model Sync v1.0
 * Synchronisiert Modell-Dropdown mit Provider-Wahl, ergänzt Loom-Hinweis
 * + Warning-Banner bei externem Meeting-Link (KI/RAG deaktiviert)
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
        var model = currentModel || oldInput.value || '';
        var built = buildModelSelect(provider, model);
        var wrap = document.createElement('div');
        wrap.innerHTML = built.html;
        oldInput.replaceWith(wrap.firstChild);
    }

    function onProviderChange() {
        var providerEl = document.getElementById('gc-ai-provider');
        var modelEl = document.getElementById('gc-ai-model');
        if (!providerEl || !modelEl) return;
        var built = buildModelSelect(providerEl.value, modelEl.value);
        var wrap = document.createElement('div');
        wrap.innerHTML = built.html;
        var newSel = wrap.firstChild;
        modelEl.replaceWith(newSel);
        attachListeners();
    }

    function attachListeners() {
        var providerEl = document.getElementById('gc-ai-provider');
        if (providerEl && !providerEl.dataset.syncBound) {
            providerEl.dataset.syncBound = '1';
            providerEl.addEventListener('change', onProviderChange);
        }
    }

    // Loom-Hinweis im Promo-Video-Bereich + Warning bei externem Meeting
    function injectHints() {
        // Loom-Hinweis: bei evergreen_video_url Feld
        var evergreenLabel = document.querySelector('label[for="gc-evergreen-video-url"], #gc-evergreen-video-url');
        if (evergreenLabel && !document.getElementById('gc-loom-hint')) {
            var hintBox = document.createElement('div');
            hintBox.id = 'gc-loom-hint';
            hintBox.className = 'text-xs text-muted mt-1';
            hintBox.style.cssText = 'background:rgba(99,102,241,.06);padding:6px 10px;border-radius:6px;margin-top:4px;';
            hintBox.innerHTML = '\u{1F4A1} Tipp: Loom/Vimeo/YouTube hier einf\u00FCgen \u2014 KI + RAG laufen parallel im Chat weiter.';
            var target = document.getElementById('gc-evergreen-video-url');
            if (target && target.parentNode) target.parentNode.appendChild(hintBox);
        }

        // Warning bei externem Meeting-Link (KI deaktiviert)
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
                    meetingType.closest('.form-group').appendChild(warn);
                } else if (!isExternal && existing) {
                    existing.remove();
                }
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

    var obs = new MutationObserver(function() { patchModal(); });
    obs.observe(document.body, { childList: true, subtree: true });

    setTimeout(patchModal, 500);
})();
