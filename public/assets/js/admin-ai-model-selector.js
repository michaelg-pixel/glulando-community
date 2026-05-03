/**
 * glulando SPA — Admin KI-Model-Selector v1.1
 * v1.1 (20260503): DSGVO-konforme Provider-Reihenfolge — Anthropic, OpenAI, Gemini.
 *                  DeepSeek/Mistral/Groq aus Provider-Mapping entfernt
 *                  (Provider sind deaktiviert).
 * v1.0: Haengt eine Model-Auswahl-Karte oben an den "Meine KI-Provider"-Tab.
 *
 * GET   /admin/ai-models      -> listet verfuegbare Models
 * PATCH /admin/settings/ai    -> speichert { model_coaching, model_content }
 */
(function() {
    'use strict';

    function init() {
        if (typeof window.renderActiveIntegrations !== 'function') {
            hookRoute();
            return;
        }
        hookRoute();
    }

    function hookRoute() {
        const origLoadIntTab = window.loadIntTab;
        if (typeof origLoadIntTab === 'function' && !window._amsPatched) {
            window._amsPatched = true;
            window.loadIntTab = async function(tab) {
                const res = await origLoadIntTab(tab);
                if (tab === 'active') setTimeout(injectSelector, 150);
                return res;
            };
        }

        if (location.hash.includes('admin/integrations') || document.querySelector('#int-tab-content')) {
            setTimeout(() => {
                const tabBtn = document.querySelector('#int-tabs .tab.active');
                if (tabBtn?.dataset.tab === 'active') injectSelector();
            }, 500);
        }
    }

    async function injectSelector() {
        const area = document.getElementById('int-tab-content');
        if (!area || area.querySelector('#ams-card')) return;

        const data = await API.get('/admin/ai-models');
        if (!data) return;

        const card = document.createElement('div');
        card.id = 'ams-card';
        card.className = 'card mb-4';
        card.style.cssText = 'border-left:3px solid #6366f1;';

        if (!data.has_any_key) {
            card.innerHTML = `
                <div class="card-body">
                    <div class="flex items-center gap-2 mb-2">
                        <span style="font-size:20px;">🤖</span>
                        <div class="font-semibold">KI-Model fuer deine Community</div>
                    </div>
                    <p class="text-sm text-muted" style="margin:0;">
                        Aktiviere unten einen KI-Provider (z.B. <strong>🟠 Anthropic Claude</strong> oder <strong>🟣 OpenAI</strong>),
                        dann kannst du hier das Model fuer Briefings und Coaching waehlen.
                    </p>
                </div>`;
            area.insertBefore(card, area.firstChild);
            return;
        }

        const buildOptions = (current) => data.models.map(m => {
            const lbl = (data.provider_labels[m.provider]?.emoji || '') + ' ' + m.name;
            return `<option value="${H.esc(m.id)}" ${m.id === current ? 'selected' : ''}>${H.esc(lbl)}</option>`;
        }).join('');

        card.innerHTML = `
            <div class="card-body">
                <div class="flex items-center gap-2 mb-3 flex-wrap">
                    <span style="font-size:20px;">🤖</span>
                    <div style="flex:1;min-width:180px;">
                        <div class="font-semibold">KI-Model fuer Briefings &amp; Coaching</div>
                        <div class="text-xs text-muted">Wird fuer Morgen/Mittag/Abend-Briefings und den KI-Coach genutzt.</div>
                    </div>
                </div>
                <div class="ams-grid" style="display:grid;grid-template-columns:1fr;gap:12px;">
                    <div>
                        <label class="form-label text-sm" style="font-weight:600;">💬 Coaching &amp; Briefings</label>
                        <select class="form-select" id="ams-coaching" style="width:100%;">
                            ${buildOptions(data.current_coaching)}
                        </select>
                    </div>
                    <div>
                        <label class="form-label text-sm" style="font-weight:600;">📝 Content-Generierung</label>
                        <select class="form-select" id="ams-content" style="width:100%;">
                            ${buildOptions(data.current_content)}
                        </select>
                    </div>
                </div>
                <div class="flex gap-2 mt-3 flex-wrap">
                    <button class="btn btn-primary btn-sm" id="ams-save">💾 Speichern</button>
                    <span class="text-xs text-muted" style="align-self:center;">
                        ${data.models.length} Model${data.models.length !== 1 ? 's' : ''} verfuegbar
                    </span>
                </div>
            </div>`;

        const style = document.createElement('style');
        style.textContent = '@media (min-width:640px){#ams-card .ams-grid{grid-template-columns:1fr 1fr !important;}}';
        if (!document.getElementById('ams-style')) { style.id = 'ams-style'; document.head.appendChild(style); }

        area.insertBefore(card, area.firstChild);

        document.getElementById('ams-save').addEventListener('click', async () => {
            const btn = document.getElementById('ams-save');
            const coaching = document.getElementById('ams-coaching').value;
            const content = document.getElementById('ams-content').value;

            // v1.1: Provider-Mapping nur fuer aktive DSGVO-konforme Provider
            const modelToProvider = (id) => {
                if (id.startsWith('claude')) return 'anthropic';
                if (id.startsWith('gpt') || id.startsWith('o1') || id.startsWith('o3')) return 'openai';
                if (id.startsWith('gemini')) return 'gemini';
                return 'anthropic';
            };

            btn.disabled = true; btn.textContent = '⏳...';
            const res = await API.patch('/admin/settings/ai', {
                model_coaching: coaching,
                model_content: content,
                provider_coaching: modelToProvider(coaching),
                provider_content: modelToProvider(content),
            });
            btn.disabled = false; btn.textContent = '💾 Speichern';
            if (res !== null) Toast.success('Model gespeichert! Wird ab naechstem Briefing genutzt.');
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(init, 300));
    } else {
        setTimeout(init, 300);
    }
})();
