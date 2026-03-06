/**
 * admin-webinar-ai-btn.js — Injiziert "Mit KI erstellen" Button auf /admin/webinars
 * Mappt KI-generierte Daten direkt in openWebinarEditor
 * v1.0 — 2026-03-06
 */
(function() {
    const _orig = window.PageAdminWebinars;
    if (!_orig) return;

    window.PageAdminWebinars = async function(params, el) {
        await _orig(params, el);
        _injectAiButton();
    };

    function _injectAiButton() {
        const addBtn = document.getElementById('add-webinar-btn');
        if (!addBtn || document.getElementById('ai-webinar-btn')) return;

        // Wrap bestehenden Button + neuen KI-Button in flex-Container
        const parent = addBtn.parentNode;
        const wrapper = document.createElement('div');
        wrapper.className = 'flex gap-2 flex-wrap';
        wrapper.style.cssText = 'justify-content:flex-end;';

        const aiBtn = document.createElement('button');
        aiBtn.id = 'ai-webinar-btn';
        aiBtn.className = 'btn btn-secondary';
        aiBtn.innerHTML = '\u26A1 Mit KI erstellen';
        aiBtn.style.cssText = 'background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;border:none;';

        parent.replaceChild(wrapper, addBtn);
        wrapper.appendChild(aiBtn);
        wrapper.appendChild(addBtn);

        aiBtn.addEventListener('click', () => {
            if (typeof AdminAI === 'undefined') {
                Toast.error('KI-Generator nicht geladen.');
                return;
            }
            AdminAI.generateWebinar((aiData) => {
                if (!aiData) return;
                const mapped = {
                    title:              aiData.title || '',
                    description:        aiData.description || '',
                    type:               aiData.type || 'evergreen',
                    duration_minutes:   aiData.duration_minutes || 60,
                    status:             'upcoming',
                    // CTA
                    cta_text:           aiData.cta_text || 'Jetzt Platz sichern!',
                    cta_button_text:    aiData.cta_button_text || 'Jetzt kaufen',
                    cta_url:            aiData.cta_url || '',
                    cta_timestamp:      aiData.cta_timestamp || 120,
                    // Angebot
                    offer_title:        aiData.offer_title || '',
                    offer_price:        aiData.offer_price || '',
                    offer_timestamp:    aiData.offer_timestamp || 300,
                    offer_url:          aiData.offer_url || '',
                    // Chat & Viewer
                    chat_enabled:       true,
                    fake_viewer_count:  aiData.fake_viewer_count || 87,
                    // Exit Popup
                    exit_popup_enabled: !!aiData.exit_popup_text,
                    exit_popup_text:    aiData.exit_popup_text || '',
                    // Defaults
                    replay_available:   true,
                    registration_required: false,
                };
                // Editor oeffnen mit vorausgefuellten KI-Daten
                openWebinarEditor(null, mapped, () => {
                    Router.navigate('/admin/webinars');
                });
                Toast.success('KI-Daten in Editor geladen — bitte pruefen & speichern!');
            });
        });
    }

    // Route neu registrieren damit Patch greift
    Router.add('/admin/webinars', window.PageAdminWebinars, { auth: true, admin: true });
})();
