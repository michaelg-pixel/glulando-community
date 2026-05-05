/**
 * glulando — SuperAdmin Tenant Slot-Manager Patch v1.0
 * 05.05.2026
 *
 * Ergaenzt das Tenant-Detail-Panel um einen Slot-Manager:
 *  - Zeigt aktuelle addon_communities_available / addon_communities_purchased
 *    (aus /superadmin/tenants/{id}/panel Response v1.1)
 *  - Eingabefeld + Button "+N Slots vergeben" → POST /grant-slots
 *
 * Patch-Strategie: MutationObserver auf #satd-panel, injiziert Section
 * sobald Body sichtbar. Keine Aenderung an superadmin-tenants-detail-panel.js.
 */
(function(){
'use strict';

if (window.__sa_slot_patch_v1) return;
window.__sa_slot_patch_v1 = true;

var SECTION_ID = 'sa-slot-manager';

function esc(s){ return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]); }

function getTenantIdFromPanel(){
    /* superadmin-tenants-detail-panel.js setzt currentTenantId nicht global,
       aber Header-Subdomain-Link hat die ID nicht. Workaround: aus letztem
       API-Aufruf sniffen via apiCall ist zu invasiv. Einfacher: aus
       /panel-Daten den t.id auslesen — wir laden selbst nach. */
    var link = document.querySelector('#satd-panel .satd-head a[href*=".glulando.de"]');
    if (!link) return null;
    /* Subdomain extrahieren */
    var m = link.href.match(/^https:\/\/([^.]+)\.glulando\.de/);
    return m ? m[1] : null;
}

async function fetchTenantId(subdomain){
    try {
        var token = localStorage.getItem('gl_token') || '';
        var apiBase = (window.API && window.API.base) || '/api/v1';
        var res = await fetch(apiBase + '/superadmin/tenants?q=' + encodeURIComponent(subdomain), {
            headers: { 'Authorization': 'Bearer ' + token }
        });
        var json = await res.json();
        var list = (json && json.data && json.data.tenants) || (json && json.tenants) || [];
        var hit = list.find(function(t){ return t.subdomain === subdomain; });
        return hit ? hit.id : null;
    } catch(_) { return null; }
}

async function loadSlotData(tenantId){
    var token = localStorage.getItem('gl_token') || '';
    var apiBase = (window.API && window.API.base) || '/api/v1';
    var res = await fetch(apiBase + '/superadmin/tenants/' + tenantId + '/panel', {
        headers: { 'Authorization': 'Bearer ' + token }
    });
    var json = await res.json();
    return (json && json.data && json.data.tenant) || (json && json.tenant) || null;
}

function renderSection(t, tenantId){
    var avail = parseInt(t.addon_communities_available || 0);
    var purch = parseInt(t.addon_communities_purchased || 0);
    var used  = parseInt(t.addon_used || 0);
    var isPrimary = (t.tenant_type === 'primary');

    if (!isPrimary) {
        return '<div style="padding:8px 10px;border-radius:6px;background:#f8fafc;font-size:12px;color:#64748b">Slots werden nur am Primary-Tenant verwaltet.</div>';
    }

    return ''
        + '<div class="satd-grid" style="margin-bottom:10px">'
        +   '<div class="satd-stat"><div class="v">' + avail + '</div><div class="l">Verf\u00fcgbar</div></div>'
        +   '<div class="satd-stat"><div class="v">' + purch + '</div><div class="l">Gekauft (gesamt)</div></div>'
        + '</div>'
        + '<div class="satd-row"><span class="k">Communities genutzt</span><span class="v">' + used + '</span></div>'
        + '<div style="display:flex;gap:6px;align-items:center;margin-top:12px">'
        +   '<input type="number" id="sa-slot-count" min="1" max="100" value="3" '
        +     'style="width:70px;padding:8px 10px;border:1px solid #e2e8f0;border-radius:6px;font-size:14px">'
        +   '<button id="sa-slot-grant" data-tid="' + tenantId + '" '
        +     'style="flex:1;padding:8px 12px;border:none;background:#16a34a;color:#fff;border-radius:6px;cursor:pointer;font-size:13px;font-weight:600">'
        +     '+ Slots manuell vergeben</button>'
        + '</div>'
        + '<div style="font-size:11px;color:#64748b;margin-top:6px">Erh\u00f6ht Slots ohne DS24-Kauf. Wird im Audit-Log protokolliert.</div>';
}

async function injectSection(panel){
    if (!panel || panel.querySelector('#' + SECTION_ID)) return;
    var body = panel.querySelector('.satd-body');
    if (!body) return;

    /* Skeleton sofort */
    var section = document.createElement('div');
    section.className = 'satd-section';
    section.id = SECTION_ID;
    section.innerHTML = '<h3>Community-Slots</h3><div class="satd-empty">L\u00e4dt\u2026</div>';
    body.appendChild(section);

    /* Tenant-ID ermitteln */
    var sub = getTenantIdFromPanel();
    if (!sub) { section.querySelector('.satd-empty').textContent = '\u2014'; return; }

    var tenantId = await fetchTenantId(sub);
    if (!tenantId) { section.querySelector('.satd-empty').textContent = 'Tenant-ID nicht gefunden'; return; }

    var t = await loadSlotData(tenantId);
    if (!t) { section.querySelector('.satd-empty').textContent = 'Daten nicht verf\u00fcgbar'; return; }

    section.innerHTML = '<h3>Community-Slots</h3>' + renderSection(t, tenantId);

    var btn = section.querySelector('#sa-slot-grant');
    if (btn) btn.addEventListener('click', async function(){
        var count = parseInt(document.getElementById('sa-slot-count').value || '0');
        if (count < 1 || count > 100) {
            if (window.Toast) Toast.error('Anzahl 1\u2013100'); else alert('Anzahl 1\u2013100');
            return;
        }
        if (!confirm('+' + count + ' Slots an "' + esc(sub) + '" manuell vergeben?')) return;
        btn.disabled = true; btn.textContent = '\u2026';
        try {
            var token = localStorage.getItem('gl_token') || '';
            var apiBase = (window.API && window.API.base) || '/api/v1';
            var res = await fetch(apiBase + '/superadmin/tenants/' + tenantId + '/grant-slots', {
                method: 'POST',
                headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' },
                body: JSON.stringify({ count: count })
            });
            var json = await res.json();
            if (!res.ok) throw new Error((json && json.message) || 'Fehler');
            if (window.Toast) Toast.success('+' + count + ' Slots vergeben'); else alert('OK');
            /* Re-render */
            var fresh = await loadSlotData(tenantId);
            if (fresh) section.innerHTML = '<h3>Community-Slots</h3>' + renderSection(fresh, tenantId);
            /* Re-bind */
            var nb = section.querySelector('#sa-slot-grant');
            if (nb) nb.addEventListener('click', arguments.callee);
        } catch (e) {
            if (window.Toast) Toast.error(e.message); else alert(e.message);
            btn.disabled = false; btn.textContent = '+ Slots manuell vergeben';
        }
    });
}

/* Polling: wenn Panel auftaucht, Section injizieren */
setInterval(function(){
    var panel = document.getElementById('satd-panel');
    if (panel && panel.classList.contains('open')) {
        injectSection(panel);
    }
}, 500);

console.log('[sa-slot-patch v1] loaded');
})();
