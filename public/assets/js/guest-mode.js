/**
 * glulando — Guest Mode v1.0
 * Ermöglicht Besuchern, den Memberbereich read-only zu erkunden.
 * /guest → holt Guest-Token → navigiert zum Dashboard
 */

(function () {
    // ─── Guest Guard: blockiert Aktionen im Gastmodus ────────
    window.GuestGuard = function (action) {
        if (!State.isGuest) return false; // kein Gast → erlaubt
        showGuestHint(action);
        return true; // blockiert
    };

    function showGuestHint(action) {
        // Overlay erstellen
        const existing = document.getElementById('guest-hint-overlay');
        if (existing) existing.remove();

        const overlay = document.createElement('div');
        overlay.id = 'guest-hint-overlay';
        overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:10000;display:flex;align-items:center;justify-content:center;padding:1rem;';
        overlay.innerHTML = `
        <div style="background:#fff;border-radius:16px;max-width:400px;width:100%;padding:2rem;text-align:center;animation:guestFadeIn .2s ease;">
            <div style="font-size:2.5rem;margin-bottom:.75rem;">🔒</div>
            <h3 style="margin:0 0 .5rem;font-size:1.2rem;">Registriere dich um mitzumachen</h3>
            <p style="color:#6b7280;font-size:.9rem;margin:0 0 1.5rem;">
                ${action ? 'Um <strong>' + action + '</strong> zu können, ' : ''}brauchst du ein kostenloses Konto.
            </p>
            <div style="display:flex;gap:.75rem;flex-direction:column;">
                <a href="/register" data-link onclick="document.getElementById('guest-hint-overlay')?.remove()"
                   style="padding:.75rem;background:#1E40AF;color:#fff;border-radius:10px;text-decoration:none;font-weight:600;font-size:.95rem;">
                    Kostenlos registrieren
                </a>
                <a href="/login" data-link onclick="document.getElementById('guest-hint-overlay')?.remove()"
                   style="padding:.6rem;color:#1E40AF;text-decoration:none;font-size:.9rem;">
                    Bereits ein Konto? Anmelden
                </a>
                <button onclick="this.closest('#guest-hint-overlay').remove()"
                   style="padding:.5rem;background:none;border:none;color:#9ca3af;cursor:pointer;font-size:.85rem;">
                    Weiter als Gast
                </button>
            </div>
        </div>`;
        document.body.appendChild(overlay);
        overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
    }

    // ─── Guest-Banner im Topbar ──────────────────────────────
    function injectGuestBanner() {
        if (!State.isGuest) return;
        const topbar = document.querySelector('.topbar');
        if (!topbar || topbar.querySelector('.guest-banner')) return;

        const banner = document.createElement('div');
        banner.className = 'guest-banner';
        banner.style.cssText = 'background:linear-gradient(135deg,#1E40AF,#3B82F6);color:#fff;padding:8px 16px;display:flex;justify-content:space-between;align-items:center;font-size:13px;border-radius:8px;margin:0 16px 0 0;flex:1;gap:8px;';
        banner.innerHTML = `
            <span>👀 Du schaust als Gast — alles read-only</span>
            <a href="/register" data-link style="background:#fff;color:#1E40AF;padding:4px 12px;border-radius:6px;font-weight:600;text-decoration:none;white-space:nowrap;font-size:12px;">
                Jetzt registrieren
            </a>`;
        topbar.insertBefore(banner, topbar.firstChild.nextSibling);
    }

    // ─── API Interceptor: Write-Requests blockieren ──────────
    const _origApiRequest = API.request.bind(API);
    API.request = async function (method, path, body) {
        if (State.isGuest && method !== 'GET') {
            const actionMap = {
                '/chat/message': 'mit dem KI-Coach chatten',
                '/posts': 'Beiträge schreiben',
                '/credits/purchase': 'Credits kaufen',
                '/support/tickets': 'Support kontaktieren',
            };
            const action = Object.entries(actionMap).find(([p]) => path.includes(p));
            showGuestHint(action ? action[1] : null);
            return null;
        }
        return _origApiRequest(method, path, body);
    };

    // ─── /guest Route ────────────────────────────────────────
    Router.add('/guest', async (_, el) => {
        el.innerHTML = `
        <div class="auth-page">
            <div class="auth-card" style="text-align:center;">
                <div class="logo"><span>glu</span>lando</div>
                <div style="font-size:2rem;margin:1rem 0;">👀</div>
                <h2 style="margin:0 0 .5rem;">Gastmodus wird geladen...</h2>
                <p class="text-muted">Du bekommst gleich Zugang zum Memberbereich.</p>
                <div class="spinner" style="margin:1.5rem auto;width:32px;height:32px;border:3px solid #DBEAFE;border-top-color:#1E40AF;border-radius:50%;animation:spin .8s linear infinite;"></div>
            </div>
        </div>`;

        try {
            const res = await fetch(API.base + '/auth/guest', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
            });
            const data = await res.json();

            if (!res.ok || !data.data?.access_token) {
                el.innerHTML = `
                <div class="auth-page">
                    <div class="auth-card" style="text-align:center;">
                        <div style="font-size:2rem;">⚠️</div>
                        <h2>Gastmodus nicht verfügbar</h2>
                        <p class="text-muted">${data.message || 'Bitte versuche es später.'}</p>
                        <a href="/login" data-link class="btn btn-primary" style="margin-top:1rem;">Zum Login</a>
                    </div>
                </div>`;
                return;
            }

            // State setzen
            State.token = data.data.access_token;
            State.user = data.data.user;
            State.isGuest = true;
            State.webapp = data.data.webapp;
            localStorage.setItem('gl_token', State.token);
            localStorage.setItem('gl_guest', '1');

            // Zum Dashboard navigieren
            await Router.navigate('/dashboard', true);

            // Banner nach Render injizieren
            setTimeout(injectGuestBanner, 300);

        } catch (e) {
            el.innerHTML = `
            <div class="auth-page">
                <div class="auth-card" style="text-align:center;">
                    <div style="font-size:2rem;">❌</div>
                    <h2>Verbindungsfehler</h2>
                    <a href="/login" data-link class="btn btn-primary" style="margin-top:1rem;">Zum Login</a>
                </div>
            </div>`;
        }
    }, { auth: false });

    // ─── Boot: Guest-State wiederherstellen ───────────────────
    const _origAuthInit = Auth.init.bind(Auth);
    Auth.init = async function () {
        const result = await _origAuthInit();
        if (result && localStorage.getItem('gl_guest') === '1') {
            State.isGuest = true;
            setTimeout(injectGuestBanner, 500);
        }
        return result;
    };

    // ─── Logout: Guest-Flag cleanen ──────────────────────────
    const _origLogout = Auth.logout.bind(Auth);
    Auth.logout = function () {
        localStorage.removeItem('gl_guest');
        State.isGuest = false;
        _origLogout();
    };

    // ─── Sidebar: Logout-Button anpassen im Gastmodus ────────
    const _origBindEvents = Layout.bindEvents.bind(Layout);
    Layout.bindEvents = function () {
        _origBindEvents();
        if (State.isGuest) {
            const logoutBtn = document.getElementById('logout-btn');
            if (logoutBtn) {
                logoutBtn.innerHTML = icon('logout') + ' <span>Registrieren</span>';
                logoutBtn.removeEventListener('click', Auth.logout);
                logoutBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    localStorage.removeItem('gl_guest');
                    localStorage.removeItem('gl_token');
                    State.isGuest = false;
                    State.token = null;
                    Router.navigate('/register', true);
                });
            }
        }
        setTimeout(injectGuestBanner, 200);
    };

    // CSS Animation
    const style = document.createElement('style');
    style.textContent = '@keyframes guestFadeIn{from{opacity:0;transform:scale(.95)}to{opacity:1;transform:none}}';
    document.head.appendChild(style);

    // publicPaths erweitern
    // (wird im Boot-Prozess in app.js geprüft — /guest muss als public gelten)
})();
