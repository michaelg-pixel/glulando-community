/**
 * glulando - SuperAdmin Features Backfill Patch v1.0
 *
 * Erweitert den existierenden Launches-Tab um einen SuperAdmin-Bereich:
 *  - Banner oben zeigt alle eigenen Webapps (tenant_id=1)
 *  - Button "Vergangene Launches nachholen" pro Webapp
 *  - Ergaenzt Preview-Stats um 'superadmin_count' und Rollout-Toast um SA-Zahl
 *
 * Lauft als Wrapper um window.renderLaunchesTab - wenn das Original
 * nicht existiert, macht dieses Patch nichts.
 */

(function() {
    'use strict';

    try {
        var ORIGINAL_LAUNCHES = null;

        function _esc(s) {
            if (typeof H !== 'undefined' && H.esc) return H.esc(s);
            return String(s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function _toast(msg, ok) {
            if (typeof Toast !== 'undefined') {
                (ok ? Toast.success : Toast.error)(msg);
            }
        }

        async function _fetchSuperAdminWebapps() {
            try {
                var res = await API.get('/superadmin/webapps');
                var list = (res && res.webapps) ? res.webapps : [];
                // Nur SuperAdmin-Webapps (tenant_id = 1) und aktive
                return list.filter(function(w) {
                    return Number(w.tenant_id) === 1 && w.status === 'active';
                });
            } catch (e) {
                console.warn('[sa-backfill] fetch webapps fehler:', e);
                return [];
            }
        }

        function _renderSABanner(saWebapps) {
            if (!saWebapps.length) return '';
            var rows = saWebapps.map(function(w) {
                return '<div class="sa-row" data-wid="' + w.id + '" '
                    + 'style="display:flex;align-items:center;gap:10px;padding:10px 12px;'
                    + 'background:var(--bg-secondary);border-radius:8px;margin-bottom:6px;flex-wrap:wrap;">'
                    + '<div style="flex:1;min-width:160px;">'
                    + '<div style="font-size:13px;font-weight:500;">' + _esc(w.name || '-') + '</div>'
                    + '<div style="font-size:11px;color:var(--text-tertiary);font-family:monospace;">'
                    + _esc(w.subdomain || '') + '.glulando.de</div>'
                    + '</div>'
                    + '<button class="btn btn-secondary btn-sm sa-backfill-btn" '
                    + 'data-wid="' + w.id + '" '
                    + 'data-name="' + _esc(w.name || '') + '" '
                    + 'style="font-size:12px;padding:6px 12px;white-space:nowrap;">'
                    + '&#x21BB; Launches nachholen</button>'
                    + '</div>';
            }).join('');

            return '<div class="card mb-3" style="padding:14px 16px;border-left:4px solid #72243E;">'
                + '<div style="display:flex;align-items:center;gap:8px;margin-bottom:10px;">'
                + '<span style="font-size:16px;">&#x1F451;</span>'
                + '<strong style="font-size:14px;">Deine eigenen Communitys</strong>'
                + '<span class="badge badge-premium" style="font-size:10px;">SuperAdmin</span>'
                + '</div>'
                + '<div style="font-size:12px;color:var(--text-secondary);margin-bottom:10px;line-height:1.5;">'
                + 'Beim Rollout eines Launches bekommen deine Webapps automatisch die '
                + 'jeweiligen Features. Fuer nachtraeglich angelegte Communitys kannst '
                + 'du hier alle bereits gelaunchten Features auf einmal nachziehen.'
                + '</div>'
                + rows
                + '</div>';
        }

        function _bindBackfillButtons(container) {
            container.querySelectorAll('.sa-backfill-btn').forEach(function(btn) {
                btn.addEventListener('click', async function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var wid = parseInt(btn.dataset.wid, 10);
                    var name = btn.dataset.name || ('WebApp #' + wid);
                    if (!wid) return;

                    var msg = 'Alle bereits gelaunchten Features fuer "' + name + '" nachziehen?'
                            + '\n\nFeatures zukuenftiger Launches werden NICHT aktiviert - die '
                            + 'kommen beim naechsten Rollout automatisch hinzu.';
                    if (!confirm(msg)) return;

                    var original = btn.textContent;
                    btn.disabled = true;
                    btn.textContent = 'Nachholen...';

                    try {
                        var res = await API.post(
                            '/superadmin/features/webapp/' + wid + '/backfill', {}
                        );
                        if (res) {
                            var total = res.total_features || 0;
                            var cohortCount = (res.cohorts || []).length;
                            _toast(total + ' Features aus ' + cohortCount
                                + ' Launches nachgeholt', true);
                        }
                    } catch (err) {
                        console.warn('[sa-backfill] fehler:', err);
                        _toast('Fehler beim Nachholen', false);
                    } finally {
                        btn.disabled = false;
                        btn.textContent = original;
                    }
                });
            });
        }

        async function _injectBanner() {
            var content = document.getElementById('feat-content');
            if (!content) return;
            // Verhindere doppelte Injection
            if (content.querySelector('.sa-row')) return;

            var saWebapps = await _fetchSuperAdminWebapps();
            var bannerHtml = _renderSABanner(saWebapps);
            if (!bannerHtml) return;

            // Banner ganz oben einfuegen (vor dem existierenden Info-Card)
            var firstChild = content.firstElementChild;
            var wrapper = document.createElement('div');
            wrapper.innerHTML = bannerHtml;
            var banner = wrapper.firstElementChild;
            if (firstChild) {
                content.insertBefore(banner, firstChild);
            } else {
                content.appendChild(banner);
            }
            _bindBackfillButtons(content);
        }

        function _patchLaunchesTab() {
            if (typeof window.renderLaunchesTab !== 'function') {
                // Original ist noch nicht da - spaeter nochmal versuchen
                setTimeout(_patchLaunchesTab, 200);
                return;
            }
            if (window.renderLaunchesTab._saBackfillPatched) return;

            ORIGINAL_LAUNCHES = window.renderLaunchesTab;
            window.renderLaunchesTab = async function() {
                var result = await ORIGINAL_LAUNCHES.apply(this, arguments);
                // Nach Render - Banner nachtraeglich einfuegen
                setTimeout(_injectBanner, 50);
                return result;
            };
            window.renderLaunchesTab._saBackfillPatched = true;
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', _patchLaunchesTab);
        } else {
            setTimeout(_patchLaunchesTab, 300);
        }
    } catch (e) {
        console.warn('[sa-backfill] toplevel fehler:', e);
    }
})();
