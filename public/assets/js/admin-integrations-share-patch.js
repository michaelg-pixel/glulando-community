/**
 * glulando.de — Admin Integrations: Tenant-Share Toggle v1
 * Erweitert /admin/integrations um:
 *   - Badge "🔗 Geteilt" auf Karten mit share_with_tenant=true
 *   - Checkbox "Mit allen meinen Communities teilen" im Edit-Form
 *   - share_with_tenant wird beim Speichern mitgesendet
 *
 * Pattern: MutationObserver — kein Eingriff in admin-integrations.js v11.
 * Voraussetzung: ApiIntegrationController liefert share_with_tenant in /admin/integrations.
 */
(function () {
    'use strict';

    const STATE = { items: {} }; // id -> { share }

    // 1) /admin/integrations Response abfangen, share_with_tenant cachen
    function hookApi() {
        if (!window.API || !window.API.get || window.API._shareHooked) return;
        const _origGet = window.API.get.bind(window.API);
        window.API.get = async function (url, ...args) {
            const res = await _origGet(url, ...args);
            if (url === '/admin/integrations' && res?.integrations) {
                res.integrations.forEach(i => {
                    STATE.items[i.id] = { share: !!i.share_with_tenant };
                });
                queueMicrotask(injectBadges);
            }
            return res;
        };
        window.API._shareHooked = true;
    }
    hookApi();
    setTimeout(hookApi, 500); // Falls API später initialisiert wird

    // 2) Badge "🔗 Geteilt" in jede Karte mit share=true
    function injectBadges() {
        document.querySelectorAll('.card .analyze-int').forEach(btn => {
            const id = btn.dataset.id;
            const item = STATE.items[id];
            if (!item || !item.share) return;
            const card = btn.closest('.card');
            if (!card || card.querySelector('.share-badge')) return;
            const badgeRow = card.querySelector('.flex.gap-2.mt-1.flex-wrap');
            if (!badgeRow) return;
            const badge = document.createElement('span');
            badge.className = 'badge share-badge';
            badge.style.cssText = 'background:#3b82f6;color:#fff;font-size:11px;';
            badge.title = 'Wird mit allen Communities deines Accounts geteilt';
            badge.innerHTML = '\ud83d\udd17 Geteilt';
            badgeRow.appendChild(badge);
        });
    }

    // 3) MutationObserver: Edit-Form aufgeklappt → Toggle einfügen
    const observer = new MutationObserver(() => {
        document.querySelectorAll('.int-inline-form').forEach(formEl => {
            if (formEl.style.display === 'none') return;
            if (formEl.querySelector('.share-toggle-row')) return;
            if (!formEl.querySelector('[id^="upd-save-"]')) return;
            enhanceEditForm(formEl);
        });
        // Sobald neue Karten gerendert sind, Badges einfügen
        if (Object.keys(STATE.items).length) injectBadges();
    });
    observer.observe(document.body, { childList: true, subtree: true });

    function enhanceEditForm(formEl) {
        const id = (formEl.id || '').replace('int-edit-', '');
        if (!id) return;
        const saveBtn = formEl.querySelector('#upd-save-' + id);
        if (!saveBtn) return;

        const item = STATE.items[id] || { share: false };
        const checked = item.share ? 'checked' : '';

        const row = document.createElement('div');
        row.className = 'form-group mb-2 share-toggle-row';
        row.style.cssText = 'background:var(--bg-secondary);padding:10px 12px;border-radius:8px;';
        row.innerHTML = `
            <label class="flex items-start gap-2" style="cursor:pointer;font-size:13px;line-height:1.4;">
                <input type="checkbox" id="upd-share-${id}" ${checked} style="flex-shrink:0;margin-top:2px;width:18px;height:18px;">
                <span style="flex:1;">
                    <strong>\ud83d\udd17 Mit allen meinen Communities teilen</strong>
                    <div class="text-xs text-muted" style="margin-top:2px;">
                        Falls du mehrere Communities betreibst (Multi-Community-Upsell), nutzen alle diesen Key.
                    </div>
                </span>
            </label>`;

        // Vor dem Button-Block einfügen
        const btnRow = saveBtn.closest('.flex');
        if (btnRow && btnRow.parentNode) {
            btnRow.parentNode.insertBefore(row, btnRow);
        } else {
            formEl.appendChild(row);
        }

        // Eigenen Save-Handler in capture-Phase: ersetzt Original
        saveBtn.addEventListener('click', async (e) => {
            const cb = document.getElementById('upd-share-' + id);
            const share = cb ? cb.checked : false;
            const keyVal = document.getElementById('upd-key-' + id)?.value?.trim() || '';

            const payload = {};
            if (keyVal) payload.api_key = keyVal;
            if (cb && share !== item.share) payload.share_with_tenant = share;

            // Verhindert Original-Handler in jedem Fall
            e.stopImmediatePropagation();
            e.preventDefault();

            if (!Object.keys(payload).length) {
                formEl.style.display = 'none';
                return;
            }

            saveBtn.disabled = true;
            saveBtn.textContent = '\u23f3...';
            try {
                await window.API.patch('/admin/integrations/' + id, payload);
                window.Toast?.success?.('Gespeichert!');
                STATE.items[id] = { share };
                if (typeof window.loadIntTab === 'function') {
                    window.loadIntTab('active');
                }
            } catch (err) {
                window.Toast?.error?.('Fehler beim Speichern.');
                saveBtn.disabled = false;
                saveBtn.innerHTML = '\ud83d\udd12 Speichern';
            }
        }, true);
    }
})();
