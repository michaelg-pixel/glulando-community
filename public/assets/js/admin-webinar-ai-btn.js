/**
 * admin-webinar-ai-btn.js — Injiziert "Mit KI erstellen" Button auf /admin/webinars
 * v2.0 — Mappt ALLE KI-Felder (CTA, Scarcity, Viewer, Seats) + speichert Fake-Chats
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

                // Alle KI-Felder mappen — Webinar ist sofort komplett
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
                    offer_timestamp:    aiData.offer_timestamp || aiData.cta_timestamp || 300,
                    offer_url:          aiData.offer_url || '',
                    // Chat & Viewer
                    chat_enabled:       true,
                    fake_viewer_count:  aiData.fake_viewer_count || 120,
                    fake_viewer_growth: aiData.fake_viewer_growth || 0.15,
                    // Scarcity
                    scarcity_text:      aiData.scarcity_text || '',
                    scarcity_at_second: aiData.scarcity_at_second || null,
                    // Seats
                    seats_total:        aiData.seats_total || null,
                    seats_display:      aiData.seats_display || null,
                    // Exit Popup
                    exit_popup_enabled: !!aiData.exit_popup_text,
                    exit_popup_text:    aiData.exit_popup_text || '',
                    // Defaults
                    replay_available:   true,
                    registration_required: false,
                };

                // Chat-Nachrichten fuer spaeteres Speichern merken
                const fakeChats = (aiData.chat_messages || []).map(c => ({
                    name: c.name || '',
                    message: c.message || '',
                    show_at_second: c.show_at_second || (c.minute ? c.minute * 60 : 0),
                })).filter(c => c.name && c.message);

                // Editor oeffnen — nach Save die Fake-Chats speichern
                openWebinarEditor(null, mapped, async () => {
                    // Webinar wurde gespeichert — jetzt Fake-Chats nachschieben
                    if (fakeChats.length > 0) {
                        await _saveFakeChats(fakeChats);
                    }
                    Router.navigate('/admin/webinars');
                });

                const chatInfo = fakeChats.length
                    ? ` + ${fakeChats.length} Chat-Nachrichten`
                    : '';
                Toast.success(`KI-Daten geladen${chatInfo} — bitte pruefen & speichern!`);
            });
        });
    }

    /**
     * Fake-Chats nach Webinar-Erstellung speichern.
     * Holt die neueste Webinar-ID und POSTet die Chats.
     */
    async function _saveFakeChats(chats) {
        try {
            // Neuestes Webinar holen (gerade erstellt)
            const res = await API.get('/admin/webinars');
            if (!res?.data?.webinars?.length) return;

            const newest = res.data.webinars[0];
            if (!newest?.id) return;

            await API.post(`/admin/webinars/${newest.id}/fake-chats`, { chats });
        } catch (e) {
            console.warn('Fake-Chats konnten nicht gespeichert werden:', e);
        }
    }

    Router.add('/admin/webinars', window.PageAdminWebinars, { auth: true, admin: true });
})();
