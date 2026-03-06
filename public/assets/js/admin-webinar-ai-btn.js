/**
 * admin-webinar-ai-btn.js — Injiziert "Mit KI erstellen" Button auf /admin/webinars
 * v3.0 — Oeffnet jetzt den interaktiven WebinarWizard statt den alten Dialog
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
            if (typeof WebinarWizard === 'undefined') {
                Toast.error('Webinar-Wizard nicht geladen. Bitte Seite neu laden.');
                return;
            }
            WebinarWizard.open();
        });
    }

    Router.add('/admin/webinars', window.PageAdminWebinars, { auth: true, admin: true });
})();
