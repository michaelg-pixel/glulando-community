/**
 * glulando — SuperAdmin Tenants: "+ Sub"-Button Patch v1
 * Injiziert bei Hauptkunden-Karten einen Button zum Anlegen einer
 * Zusatz-Community (gleicher Owner, tenant_type='additional').
 * Lädt nach superadmin-tenants.js v11.
 */
(function () {
    if (window.__sa_tenants_add_sub_v1) return; window.__sa_tenants_add_sub_v1 = true;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
    const sanitizeSub = (v) => String(v||'').toLowerCase().replace(/[^a-z0-9-]/g,'-').replace(/-+/g,'-').replace(/^-|-$/g,'').slice(0,32);

    function injectButton(card) {
        if (!card || card.querySelector('.satc-add-sub')) return;
        if (!card.querySelector('.satc-type-prim')) return; // nur bei Hauptkunden
        const actions = card.querySelector('.satc-actions');
        if (!actions) return;
        const imp = actions.querySelector('.satc-imp');
        const id = imp?.dataset?.id; if (!id) return;
        const name = imp?.dataset?.name || '';
        const sub  = imp?.dataset?.sub  || '';

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-ghost btn-sm satc-add-sub';
        btn.title = 'Zusatz-Community fuer diesen Hauptkunden anlegen';
        btn.innerHTML = '➕';
        btn.style.color = '#92400e';
        btn.style.background = '#fef3c7';
        btn.dataset.id = id;
        btn.dataset.name = name.trim();
        btn.dataset.sub = sub;
        btn.addEventListener('click', (e) => { e.preventDefault(); openModal(id, name.trim() || sub, sub); });
        // ganz vorne (links) einsetzen damit auffindbar
        actions.insertBefore(btn, actions.firstChild);
    }

    function processAll() {
        document.querySelectorAll('#satc-list .satc-card').forEach(injectButton);
    }

    function openModal(tenantId, parentName, parentSub) {
        const modal = document.createElement('div');
        modal.className = 'modal-overlay';
        modal.innerHTML = `
        <div class="modal" style="max-width:480px;">
            <div class="modal-header">
                <h3>➕ Zusatz-Community</h3>
                <button class="btn btn-ghost btn-sm" id="sas-close">✕</button>
            </div>
            <div class="modal-body">
                <div style="background:#fef3c7;color:#92400e;padding:10px 12px;border-radius:8px;margin-bottom:14px;font-size:13px;line-height:1.5;">
                    Anhängen an Hauptkunden: <strong>${esc(parentName || 'Hauptkunde')}</strong>${parentSub ? `<br><span style="opacity:.8;">${esc(parentSub)}.glulando.de</span>` : ''}<br>
                    <span style="opacity:.85;">Owner &amp; Subscription bleiben beim Hauptkunden. Kein eigener DS24-Kauf, kein Welcome-Mail.</span>
                </div>
                <div class="form-group">
                    <label class="form-label">Name der Community *</label>
                    <input class="form-input" id="sas-name" placeholder="z.B. Yoga-Anfänger">
                </div>
                <div class="form-group">
                    <label class="form-label">Subdomain *</label>
                    <div style="display:flex;align-items:center;gap:4px;">
                        <input class="form-input" id="sas-sub" style="flex:1;" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" placeholder="z.B. yoga-anfaenger" maxlength="32">
                        <span class="text-sm text-muted">.glulando.de</span>
                    </div>
                    <div class="text-xs text-muted" style="margin-top:4px;">3–32 Zeichen, nur a–z, 0–9 und Bindestrich</div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" id="sas-cancel">Abbrechen</button>
                <button class="btn btn-primary" id="sas-submit">Anlegen</button>
            </div>
        </div>`;
        document.body.appendChild(modal);

        const nameEl = document.getElementById('sas-name');
        const subEl  = document.getElementById('sas-sub');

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
        document.getElementById('sas-close').addEventListener('click', close);
        document.getElementById('sas-cancel').addEventListener('click', close);
        modal.addEventListener('click', (e) => { if (e.target === modal) close(); });

        setTimeout(() => nameEl.focus(), 50);

        document.getElementById('sas-submit').addEventListener('click', async () => {
            const name = nameEl.value.trim();
            const sub  = sanitizeSub(subEl.value.trim()); subEl.value = sub;
            if (!name || !sub) { if (window.Toast) Toast.error('Pflichtfelder ausfüllen'); return; }
            if (!/^[a-z0-9][a-z0-9-]{1,30}[a-z0-9]$/.test(sub)) { if (window.Toast) Toast.error('Subdomain ungültig (3–32 Zeichen)'); subEl.focus(); return; }

            const btn = document.getElementById('sas-submit');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            try {
                const res = await API.post(`/superadmin/tenants/${tenantId}/additional`, { name, subdomain: sub });
                if (res) {
                    if (window.Toast) Toast.success(`Zusatz-Community "${name}" angelegt`);
                    close();
                    // aktiven Tab erneut klicken => Liste neu laden (KPIs + counts)
                    const activeTab = document.querySelector('.satc-tab.is-active');
                    if (activeTab) activeTab.click();
                    else if (typeof Router !== 'undefined') Router.navigate('/superadmin/tenants');
                } else {
                    btn.disabled = false; btn.textContent = 'Anlegen';
                }
            } catch (e) {
                if (window.Toast) Toast.error('Fehler beim Anlegen');
                btn.disabled = false; btn.textContent = 'Anlegen';
            }
        });
    }

    // Polling: läuft nur, wenn auf der Tenants-Seite. Idempotent (prüft per .satc-add-sub).
    let pollTimer = null;
    function ensurePolling() {
        if (pollTimer) return;
        pollTimer = setInterval(() => {
            if (location.pathname.indexOf('/superadmin/tenants') === 0) {
                if (document.getElementById('satc-list')) processAll();
            } else {
                clearInterval(pollTimer); pollTimer = null;
            }
        }, 1000);
    }

    // Boot bei Initial-Load + bei jedem Click auf Tabs (sofortiges Update statt 1s warten)
    function boot() {
        if (location.pathname.indexOf('/superadmin/tenants') === 0) ensurePolling();
        // Click-Delegation für sofortige Reaktion auf Tab-Wechsel/Reload
        document.body.addEventListener('click', (e) => {
            const t = e.target;
            if (t.closest && (t.closest('.satc-tab') || t.closest('#satc-add'))) {
                setTimeout(processAll, 150);
                setTimeout(processAll, 600);
            }
        }, true);
        // Erste Versuche kurz nach Boot
        setTimeout(processAll, 300);
        setTimeout(processAll, 1200);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
    // Auf SPA-Navigation reagieren (popstate)
    window.addEventListener('popstate', () => setTimeout(() => {
        if (location.pathname.indexOf('/superadmin/tenants') === 0) { ensurePolling(); processAll(); }
    }, 200));

    console.log('[sa-tenants-additional v1] Loaded');
})();
