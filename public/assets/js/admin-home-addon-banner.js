/**
 * glulando — Admin Home Addon-Community Banner v5
 * v5 28.05.2026: CTA-Button "Jetzt anlegen" aus Banner entfernt. Neue
 *      Communities werden ausschlie\u00dflich \u00fcber das Plus-Symbol in der
 *      Communities-Card angelegt. Banner zeigt nur noch Info + Dismiss.
 *      openModal/glAddonBanner.openCreate bleiben (Plus-Symbol nutzt sie).
 * v4 05.05.2026: Kein Confirm-Dialog nach Anlegen. Stattdessen Liste
 *      auf /admin/home neu laden via window.__ahcReload (admin-home-
 *      communities.js). Neue Community erscheint direkt in der \u00dcbersicht.
 *      Toast als Feedback, kein "Wechseln zu Subdomain"-Prompt mehr.
 * v3 05.05.2026: Bei unlimited:true (SuperAdmin) → Banner NICHT zeigen.
 * v2: + window.glAddonBanner-Bridge.
 * v1: Initial.
 */
(function () {
    if (window.__gl_addon_banner_v2) return; window.__gl_addon_banner_v2 = true;

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
    const sanitizeSub = (v) => String(v||'').toLowerCase().replace(/[^a-z0-9-]/g,'-').replace(/-+/g,'-').replace(/^-|-$/g,'').slice(0,32);

    const BANNER_ID = 'gl-addon-banner';
    const BANNER_HEIGHT = 44;
    let lastQuota = null;
    let pollHandle = null;

    function isAdminRoute() {
        const p = location.pathname;
        if (!p.startsWith('/admin')) return false;
        return !/\/admin\/(login|signup|logout|reset|verify|setup)/i.test(p);
    }

    async function fetchQuota() {
        try {
            const res = await API.get('/admin/community/additional/quota');
            lastQuota = (res && typeof res.available !== 'undefined') ? res : null;
        } catch (e) {
            lastQuota = null;
        }
        renderBanner();
        return lastQuota;
    }

    function renderBanner() {
        const available = lastQuota ? (parseInt(lastQuota.available) || 0) : 0;
        const isUnlimited = lastQuota && lastQuota.unlimited === true;
        const host = document.getElementById(BANNER_ID);

        if (available <= 0 || isUnlimited) {
            if (host) host.remove();
            document.body.style.paddingTop = '';
            return;
        }

        const text = available === 1
            ? `Du hast 1 freien Community-Slot! Neue Community \u00fcber das + Symbol anlegen.`
            : `Du hast ${available} freie Community-Slots! Neue Community \u00fcber das + Symbol anlegen.`;

        if (host) {
            const tEl = host.querySelector('[data-addon-text]');
            if (tEl) tEl.textContent = text;
            return;
        }

        const div = document.createElement('div');
        div.id = BANNER_ID;
        div.setAttribute('role', 'status');
        div.style.cssText = `
            position:fixed;top:0;left:0;right:0;z-index:9999;
            background:linear-gradient(90deg,#fef3c7 0%,#fde68a 100%);
            border-bottom:1px solid #f59e0b;
            padding:8px 14px;
            display:flex;align-items:center;justify-content:center;gap:14px;
            font-size:13px;color:#78350f;font-weight:500;
            line-height:1.3;flex-wrap:wrap;
            min-height:${BANNER_HEIGHT}px;box-sizing:border-box;
        `;
        div.innerHTML = `
            <span style="display:flex;align-items:center;gap:6px;">
                <span style="font-size:18px;">\u2795</span>
                <span data-addon-text>${text}</span>
            </span>
            <button id="gl-addon-dismiss" type="button" title="Vorerst ausblenden" style="background:none;border:none;color:#78350f;cursor:pointer;font-size:18px;line-height:1;padding:0 4px;opacity:.6;">\u2715</button>
        `;
        document.body.insertBefore(div, document.body.firstChild);
        document.body.style.paddingTop = BANNER_HEIGHT + 'px';

        document.getElementById('gl-addon-dismiss').addEventListener('click', () => {
            sessionStorage.setItem('gl_addon_banner_dismissed', '1');
            div.remove();
            document.body.style.paddingTop = '';
        });

        if (sessionStorage.getItem('gl_addon_banner_dismissed') === '1') {
            div.remove();
            document.body.style.paddingTop = '';
        }
    }

    function openModal() {
        const parentName = lastQuota?.parent_name || '';
        const parentSub  = lastQuota?.parent_subdomain || '';
        const remaining  = parseInt(lastQuota?.available) || 0;
        const isUnlimited = lastQuota?.unlimited === true;

        const modal = document.createElement('div');
        modal.className = 'modal-overlay';
        modal.innerHTML = `
        <div class="modal" style="max-width:480px;">
            <div class="modal-header">
                <h3>\u2795 Neue Community anlegen</h3>
                <button class="btn btn-ghost btn-sm" id="gladd-close">\u2715</button>
            </div>
            <div class="modal-body">
                <div style="background:#fef3c7;color:#92400e;padding:10px 12px;border-radius:8px;margin-bottom:14px;font-size:13px;line-height:1.5;">
                    ${isUnlimited
                        ? `\u{1F451} <strong>Plattform-Owner</strong> \u2014 unbegrenzte Communities${parentSub ? `<br><span style="opacity:.8;">Hauptaccount: ${esc(parentSub)}.glulando.de</span>` : ''}`
                        : `Verf\u00fcgbare Slots: <strong>${remaining}</strong>${parentSub ? `<br><span style="opacity:.8;">Hauptaccount: ${esc(parentSub)}.glulando.de</span>` : ''}`
                    }
                </div>
                <div class="form-group">
                    <label class="form-label">Name der Community *</label>
                    <input class="form-input" id="gladd-name" placeholder="z.B. Yoga-Anf\u00e4nger">
                </div>
                <div class="form-group">
                    <label class="form-label">Subdomain *</label>
                    <div style="display:flex;align-items:center;gap:4px;">
                        <input class="form-input" id="gladd-sub" style="flex:1;" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" placeholder="z.B. yoga-anfaenger" maxlength="32">
                        <span class="text-sm text-muted">.glulando.de</span>
                    </div>
                    <div class="text-xs text-muted" style="margin-top:4px;">3\u201332 Zeichen, nur a\u2013z, 0\u20139 und Bindestrich</div>
                </div>
                <div style="font-size:11px;color:var(--text-muted);background:#eff6ff;border:1px solid #bfdbfe;padding:8px 10px;border-radius:6px;line-height:1.5">
                    \u2728 KI-Experten werden im Hintergrund erstellt (~1 Min). Die Community erscheint sofort in deiner \u00dcbersicht.
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" id="gladd-cancel">Abbrechen</button>
                <button class="btn btn-primary" id="gladd-submit">Community anlegen</button>
            </div>
        </div>`;
        document.body.appendChild(modal);

        const nameEl = document.getElementById('gladd-name');
        const subEl  = document.getElementById('gladd-sub');

        nameEl.addEventListener('blur', () => {
            if (nameEl.value && !subEl.value) subEl.value = sanitizeSub(nameEl.value);
        });
        const liveClean = () => {
            const c = subEl.selectionStart; const before = subEl.value; const after = sanitizeSub(before);
            if (before !== after) { subEl.value = after; try { subEl.setSelectionRange(c, c); } catch(_){} }
        };
        subEl.addEventListener('input', liveClean);
        subEl.addEventListener('change', liveClean);

        const close = () => { try { document.body.removeChild(modal); } catch(_){} };
        document.getElementById('gladd-close').addEventListener('click', close);
        document.getElementById('gladd-cancel').addEventListener('click', close);
        modal.addEventListener('click', (e) => { if (e.target === modal) close(); });

        setTimeout(() => nameEl.focus(), 50);

        document.getElementById('gladd-submit').addEventListener('click', async () => {
            const name = nameEl.value.trim();
            const sub = sanitizeSub(subEl.value.trim()); subEl.value = sub;
            if (!name || !sub) { if (window.Toast) Toast.error('Pflichtfelder ausf\u00fcllen'); return; }
            if (!/^[a-z0-9][a-z0-9-]{1,30}[a-z0-9]$/.test(sub)) { if (window.Toast) Toast.error('Subdomain ung\u00fcltig (3\u201332 Zeichen)'); subEl.focus(); return; }

            const btn = document.getElementById('gladd-submit');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird angelegt...';
            try {
                const res = await API.post('/admin/community/additional', { name, subdomain: sub });
                if (res && res.tenant_id) {
                    if (window.Toast) Toast.success(`Community "${name}" angelegt!`);
                    close();
                    await fetchQuota();
                    /* v4: Liste in der \u00dcbersicht neu laden, KEIN Confirm-Dialog mehr.
                       Mehrere Versuche, da Liste evtl. asynchron mounted ist. */
                    var tryReload = function(attempt){
                        if (typeof window.__ahcReload === 'function') {
                            window.__ahcReload();
                            return true;
                        }
                        if (attempt < 5) setTimeout(function(){ tryReload(attempt + 1); }, 300);
                        return false;
                    };
                    tryReload(0);
                } else {
                    btn.disabled = false; btn.textContent = 'Community anlegen';
                }
            } catch (e) {
                if (window.Toast) Toast.error('Anlegen fehlgeschlagen: ' + (e?.message || 'Unbekannt'));
                btn.disabled = false; btn.textContent = 'Community anlegen';
            }
        });
    }

    function ensurePolling() {
        if (pollHandle) return;
        fetchQuota();
        pollHandle = setInterval(() => {
            if (!isAdminRoute()) {
                clearInterval(pollHandle); pollHandle = null;
                const h = document.getElementById(BANNER_ID); if (h) h.remove();
                document.body.style.paddingTop = '';
                return;
            }
            fetchQuota();
        }, 60000);
    }

    function boot() {
        if (isAdminRoute()) ensurePolling();
        window.addEventListener('popstate', () => setTimeout(() => {
            if (isAdminRoute()) {
                sessionStorage.removeItem('gl_addon_banner_dismissed');
                ensurePolling(); fetchQuota();
            } else {
                if (pollHandle) { clearInterval(pollHandle); pollHandle = null; }
                const h = document.getElementById(BANNER_ID); if (h) h.remove();
                document.body.style.paddingTop = '';
            }
        }, 250));
    }

    window.glAddonBanner = {
        openCreate: openModal,
        fetchQuota: fetchQuota,
        getQuota: () => lastQuota,
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();

    console.log('[gl-addon-banner v5] Loaded');
})();
