/**
 * glulando — SuperAdmin Features v1.2
 * v1.2: SuperAdmin sieht ALLE Features (auch zukünftige) im Akkordeon
 *       + Future-Badge für noch-nicht-gelaunchte Features
 *       + präziserer Header-Text
 * v1.1: Defensiv - Router.add nur wenn Router existiert, kein Top-Level Crash
 */

(function() {
    try {
        if (typeof window.FEAT_CAT === 'undefined') {
            window.FEAT_CAT = {
                basis:         { label: 'Basis',                  color: '#BA7517', icon: '🧱' },
                builder:       { label: 'Builder',                color: '#534AB7', icon: '🎨' },
                sales:         { label: 'Sales & CRM',            color: '#0F6E56', icon: '💼' },
                coaching:      { label: 'Coaching',               color: '#D4537E', icon: '🎓' },
                ai_automation: { label: 'KI & Automation',        color: '#185FA5', icon: '🤖' },
                knowledge:     { label: 'Wissen & Marketing',     color: '#993C1D', icon: '📚' },
                engagement:    { label: 'Engagement & Premium',   color: '#3B6D11', icon: '🎮' },
                scaling:       { label: 'Skalierung & Lifetime',  color: '#72243E', icon: '📈' },
            };
        }
        const FEAT_CAT = window.FEAT_CAT;

        function _today() { return new Date().toISOString().slice(0,10); }
        function _isFuture(f) { return f && f.available_from && String(f.available_from).slice(0,10) > _today(); }

        function _featSrcBadge(src) {
            const map = {
                default:   ['badge-success',  'Basis'],
                manual:    ['badge-info',     'Manuell'],
                digistore: ['badge-warning',  'Digistore'],
                lifetime:  ['badge-premium',  'Lifetime'],
            };
            const pair = map[src] || ['badge-neutral', '—'];
            return '<span class="badge ' + pair[0] + '" style="font-size:10px;">' + pair[1] + '</span>';
        }

        function _featToggle(enabled, feature, tenantId, webappId, isCore) {
            const bg = enabled ? '#1D9E75' : 'var(--border)';
            const left = enabled ? '22px' : '2px';
            return '<label style="position:relative;width:44px;height:24px;cursor:pointer;display:inline-block;flex-shrink:0;" data-toggle="' + feature + '" data-tenant="' + tenantId + '" data-webapp="' + webappId + '" data-core="' + (isCore?1:0) + '">'
                 + '<input type="checkbox" ' + (enabled?'checked':'') + ' style="opacity:0;width:0;height:0;">'
                 + '<span class="toggle-track" style="position:absolute;inset:0;background:' + bg + ';border-radius:12px;transition:.3s;">'
                 + '<span class="toggle-knob" style="position:absolute;top:2px;left:' + left + ';width:20px;height:20px;background:#fff;border-radius:50%;transition:.3s;"></span>'
                 + '</span></label>';
        }

        async function PageSAFeatures(_, el) {
            if (typeof Layout !== 'undefined') Layout.setTitle('Features');
            el.innerHTML = '<div style="max-width:960px;margin:0 auto;padding:16px;">'
                + '<h1 class="page-title" style="margin:0 0 4px;">🎛️ Features</h1>'
                + '<p class="text-sm text-muted" style="margin:0 0 16px;">Steuerung aller Plattform-Features · 30 Features · 8 Kategorien</p>'
                + '<div class="tabs mb-4" id="feat-tabs">'
                + '<button class="tab active" data-tab="assign">👥 Zuweisung</button>'
                + '<button class="tab" data-tab="catalog">📋 Katalog</button>'
                + '<button class="tab" data-tab="launches">🚀 Launches</button>'
                + '</div>'
                + '<div id="feat-content"><div class="skeleton" style="height:400px;"></div></div>'
                + '</div>';

            const [tenantsRes, catalogRes] = await Promise.all([
                API.get('/superadmin/features/matrix'),
                API.get('/superadmin/features/catalog'),
            ]);

            const tenants = (tenantsRes && tenantsRes.tenants) ? tenantsRes.tenants : [];
            const catalog = (catalogRes && catalogRes.features) ? catalogRes.features : [];

            function renderAssignTab() {
                const c = document.getElementById('feat-content');
                if (!c) return;
                const publicCount = catalog.filter(f => !_isFuture(f)).length;
                const futureCount = catalog.length - publicCount;

                c.innerHTML = '<div class="card mb-3" style="padding:12px 16px;border-left:4px solid #534AB7;">'
                    + '<div style="font-size:13px;color:var(--text-secondary);line-height:1.5;">'
                    + '<strong>' + tenants.length + '</strong> aktive Kunden · <strong>' + catalog.length + '</strong> Features im Katalog · '
                    + '<strong>' + publicCount + '</strong> bereits öffentlich · '
                    + '<strong>' + futureCount + '</strong> bei zukünftigen Launches<br>'
                    + '<span style="color:var(--text-tertiary);font-size:12px;">Als SuperAdmin kannst du auch zukünftige Features schon zuweisen (z.B. für Tests oder Geschenke). Lifetime-Tenants bekommen alles automatisch.</span>'
                    + '</div></div>'
                    + '<input type="text" class="form-input mb-3" id="feat-search" placeholder="🔍 Kunde suchen (Name oder Subdomain)..." style="width:100%;">'
                    + '<div id="tenants-list">' + tenants.map(t => _renderTenantCard(t)).join('') + '</div>';

                const searchInp = document.getElementById('feat-search');
                if (searchInp) {
                    searchInp.addEventListener('input', (e) => {
                        const q = e.target.value.toLowerCase();
                        document.querySelectorAll('.tenant-card').forEach(card => {
                            const name = (card.dataset.name || '').toLowerCase();
                            const sub = (card.dataset.sub || '').toLowerCase();
                            card.style.display = (!q || name.includes(q) || sub.includes(q)) ? '' : 'none';
                        });
                    });
                }

                el.querySelectorAll('.tenant-card-header').forEach(h => {
                    h.addEventListener('click', async () => {
                        const card = h.closest('.tenant-card');
                        const body = card.querySelector('.tenant-card-body');
                        const arrow = h.querySelector('.tenant-arrow');
                        if (body.dataset.loaded === '1') {
                            const open = body.style.display !== 'none';
                            body.style.display = open ? 'none' : 'block';
                            arrow.textContent = open ? '+' : '−';
                            return;
                        }
                        body.innerHTML = '<div class="skeleton" style="height:200px;margin:12px 0;"></div>';
                        body.style.display = 'block';
                        arrow.textContent = '−';
                        const tid = card.dataset.tid;
                        const res = await API.get('/superadmin/features/matrix?tenant_id=' + tid);
                        const matrix = (res && res.matrix) ? res.matrix : [];
                        const wid = res && res.webapp_id;
                        body.innerHTML = _renderMatrix(matrix, tid, wid);
                        body.dataset.loaded = '1';
                        _bindToggles(body);
                        _bindBulk(body, tid, wid);
                    });
                });
            }

            function _renderTenantCard(t) {
                const initials = (t.name || t.subdomain || '?').substring(0,2).toUpperCase();
                const isLifetime = Number(t.lifetime_upgrades) === 1;
                const lifetimeBadge = isLifetime ? '<span class="badge badge-premium" style="font-size:10px;margin-left:6px;">♾️ Lifetime</span>' : '';
                const esc = (typeof H !== 'undefined' && H.esc) ? H.esc : function(s){return String(s||'').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');};
                return '<div class="card tenant-card mb-2" data-tid="' + t.id + '" data-name="' + esc(t.name||'') + '" data-sub="' + esc(t.subdomain||'') + '" style="overflow:hidden;">'
                    + '<div class="tenant-card-header" style="padding:12px 14px;display:flex;align-items:center;gap:12px;cursor:pointer;">'
                    + '<div style="width:36px;height:36px;border-radius:50%;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:500;color:var(--text-secondary);flex-shrink:0;">' + initials + '</div>'
                    + '<div style="flex:1;min-width:0;">'
                    + '<div style="font-size:14px;font-weight:500;">' + esc(t.name||'—') + lifetimeBadge + '</div>'
                    + '<div style="font-size:12px;color:var(--text-secondary);">' + esc(t.subdomain||'') + ' · <strong>' + (t.active_count||0) + '</strong> aktive Features</div>'
                    + '</div>'
                    + '<span class="tenant-arrow" style="font-size:18px;color:var(--text-tertiary);width:16px;text-align:center;flex-shrink:0;">+</span>'
                    + '</div>'
                    + '<div class="tenant-card-body" style="display:none;border-top:1px solid var(--border);padding:0 14px 14px;"></div>'
                    + '</div>';
            }

            // v1.2: ALLE Features zeigen (inkl. zukünftige) - SuperAdmin hat Vollzugriff
            function _renderMatrix(matrix, tid, wid) {
                const byCat = {};
                matrix.forEach(m => { (byCat[m.category] = byCat[m.category] || []).push(m); });

                let html = '<div style="display:flex;gap:6px;margin:12px 0;">'
                    + '<button class="btn btn-secondary btn-sm feat-bulk" data-mode="on" style="flex:1;font-size:12px;">⚡ Alle an (nicht-Basis)</button>'
                    + '<button class="btn btn-secondary btn-sm feat-bulk" data-mode="off" style="flex:1;font-size:12px;">⏸️ Alle aus (nicht-Basis)</button>'
                    + '</div>';

                Object.keys(FEAT_CAT).forEach(function(catKey) {
                    const catMeta = FEAT_CAT[catKey];
                    const items = byCat[catKey];
                    if (!items || !items.length) return;
                    const activeInCat = items.filter(i => Number(i.enabled) === 1).length;
                    html += '<div style="margin-bottom:12px;">'
                        + '<div style="display:flex;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid var(--border);margin-bottom:4px;">'
                        + '<span style="width:8px;height:8px;border-radius:50%;background:' + catMeta.color + ';"></span>'
                        + '<span style="font-size:13px;font-weight:500;">' + catMeta.icon + ' ' + catMeta.label + '</span>'
                        + '<span style="margin-left:auto;font-size:11px;color:var(--text-tertiary);">' + activeInCat + '/' + items.length + '</span>'
                        + '</div>'
                        + items.map(m => _renderFeatureRow(m, tid, wid)).join('')
                        + '</div>';
                });
                return html;
            }

            // v1.2: Future-Badge für Features mit available_from in der Zukunft
            function _renderFeatureRow(m, tid, wid) {
                const isCore = Number(m.is_core) === 1;
                const enabled = Number(m.enabled) === 1;
                const purchased = Number(m.purchase_count || 0) > 0;
                const future = _isFuture(m);
                const srcBadge = enabled ? _featSrcBadge(m.source) : '';
                const purchBadge = purchased ? '<span class="badge badge-success" style="font-size:10px;margin-left:4px;">💳 gekauft</span>' : '';
                const dateShort = future ? String(m.available_from).slice(0,10) : '';
                const futureBadge = future ? '<span class="badge badge-info" style="font-size:10px;margin-left:4px;" title="Öffentlicher Launch am ' + dateShort + '">📅 ' + dateShort + '</span>' : '';
                const esc = (typeof H !== 'undefined' && H.esc) ? H.esc : function(s){return String(s||'').replace(/</g,'&lt;').replace(/>/g,'&gt;');};
                const rowOpacity = future && !enabled ? 'opacity:0.65;' : '';
                return '<div style="display:flex;align-items:center;gap:10px;padding:8px 4px;font-size:13px;' + rowOpacity + '">'
                    + '<span style="flex:1;">' + (m.icon||'') + ' ' + esc(m.label) + ' ' + srcBadge + ' ' + purchBadge + ' ' + futureBadge + '</span>'
                    + _featToggle(enabled, m.feature_key, tid, wid, isCore)
                    + '</div>';
            }

            function _bindToggles(scope) {
                scope.querySelectorAll('[data-toggle]').forEach(lbl => {
                    lbl.addEventListener('click', async (e) => {
                        e.preventDefault();
                        const feature = lbl.dataset.toggle;
                        const wid = parseInt(lbl.dataset.webapp);
                        const isCore = lbl.dataset.core === '1';
                        const inp = lbl.querySelector('input');
                        const newVal = !inp.checked;

                        if (isCore && !newVal) {
                            if (!confirm('⚠️ Das ist ein Basis-Feature. Kunde verliert sofort den Zugang.\n\nWirklich deaktivieren?')) return;
                            if (!confirm('Letzte Warnung — das kann den Kunden aus seiner Community aussperren. Sicher?')) return;
                        }

                        const res = await API.patch('/superadmin/features/toggle', {
                            webapp_id: wid, feature_key: feature, enabled: newVal,
                        });

                        if (res === null && newVal) {
                            if (confirm('Kunde hat dieses Feature nicht gekauft.\n\nTrotzdem freischalten? (Geschenk / Test)')) {
                                const res2 = await API.patch('/superadmin/features/toggle', {
                                    webapp_id: wid, feature_key: feature, enabled: true, confirm_ungekauft: true,
                                });
                                if (res2) { _flipToggle(lbl, true); if (typeof Toast !== 'undefined') Toast.success('Freigeschaltet (Geschenk)'); }
                            }
                            return;
                        }
                        if (res) { _flipToggle(lbl, newVal); if (typeof Toast !== 'undefined') Toast.success(newVal?'Aktiviert':'Deaktiviert'); }
                    });
                });
            }

            function _flipToggle(lbl, on) {
                const inp = lbl.querySelector('input');
                const track = lbl.querySelector('.toggle-track');
                const knob = lbl.querySelector('.toggle-knob');
                inp.checked = on;
                track.style.background = on ? '#1D9E75' : 'var(--border)';
                knob.style.left = on ? '22px' : '2px';
            }

            function _bindBulk(scope, tid, wid) {
                scope.querySelectorAll('.feat-bulk').forEach(btn => {
                    btn.addEventListener('click', async () => {
                        const mode = btn.dataset.mode;
                        if (!confirm('Alle nicht-Basis Features ' + (mode==='on'?'aktivieren':'deaktivieren') + '?')) return;
                        btn.disabled = true; btn.textContent = '⏳...';
                        const res = await API.patch('/superadmin/features/toggle', { webapp_id: wid, bulk: mode });
                        btn.disabled = false;
                        if (res) {
                            if (typeof Toast !== 'undefined') Toast.success((res.affected||'?') + ' Features ' + (mode==='on'?'aktiviert':'deaktiviert'));
                            const card = btn.closest('.tenant-card');
                            const body = card.querySelector('.tenant-card-body');
                            body.dataset.loaded = '0';
                            card.querySelector('.tenant-card-header').click();
                            card.querySelector('.tenant-card-header').click();
                        }
                        btn.textContent = mode==='on'?'⚡ Alle an (nicht-Basis)':'⏸️ Alle aus (nicht-Basis)';
                    });
                });
            }

            const tabsEl = document.getElementById('feat-tabs');
            if (tabsEl) {
                tabsEl.addEventListener('click', (e) => {
                    if (!e.target.classList.contains('tab')) return;
                    document.querySelectorAll('#feat-tabs .tab').forEach(t => t.classList.remove('active'));
                    e.target.classList.add('active');
                    const tab = e.target.dataset.tab;
                    if (tab === 'assign') renderAssignTab();
                    else if (tab === 'catalog' && typeof window.renderCatalogTab === 'function') window.renderCatalogTab(catalog);
                    else if (tab === 'launches' && typeof window.renderLaunchesTab === 'function') window.renderLaunchesTab();
                });
            }

            renderAssignTab();
        }

        function registerRoute() {
            if (typeof Router !== 'undefined' && Router.add) {
                Router.add('/superadmin/features', PageSAFeatures, { auth: true, superadmin: true });
            } else {
                setTimeout(registerRoute, 100);
            }
        }
        registerRoute();
    } catch (e) {
        console.warn('[feat-main] toplevel fehler:', e);
    }
})();
