/**
 * superadmin-ai-compliance-audit-patch.js v1.0
 *
 * Erweitert das SuperAdmin-Tenant-Detail-Panel (#satd-panel) um einen
 * Bereich "EU-KI-VO Art. 5 Compliance" mit:
 *  - aktuellem Status (KI-Verkauf an/aus)
 *  - vollstaendigem Audit-Trail aller Toggle-Aktionen mit IP, User, Zeit
 *
 * Greift NICHT in superadmin-tenants-detail-panel.js ein. Nutzt
 * MutationObserver, erkennt Panel-Open via .satd-actions im DOM.
 */
(function(){
'use strict';

var INJECTED_ID = 'sa-compliance-audit';
var PANEL_ID    = 'satd-panel';
var BASE        = (window.API && window.API.base) || '/api/v1';

function esc(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function fmtDateTime(s){
    if(!s) return '\u2014';
    try {
        var d = new Date(String(s).replace(' ', 'T'));
        return d.toLocaleDateString('de-DE')
             + ' ' + d.toLocaleTimeString('de-DE', {hour:'2-digit', minute:'2-digit'});
    } catch(e){ return s; }
}

function getTenantId(){
    var btn = document.querySelector('#satd-panel .satd-actions button[data-action]');
    if(!btn) return null;
    var deleteBtn = document.querySelector('.satc-imp[data-id]');
    var url = window.location.pathname;
    var m = url.match(/\/tenants\/(\d+)/);
    if(m) return parseInt(m[1], 10);
    // Fallback: aus dem Detail-Link der Card
    var detailLink = document.querySelector('button[data-detail-id]');
    return detailLink ? parseInt(detailLink.dataset.detailId, 10) : null;
}

async function fetchAudit(tenantId){
    var token = localStorage.getItem('gl_token') || '';
    var res = await fetch(BASE + '/superadmin/tenants/' + tenantId + '/compliance/ai-selling', {
        headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' },
        credentials: 'include'
    });
    var json = await res.json().catch(function(){ return {}; });
    if(!res.ok) throw new Error(json.message || ('HTTP ' + res.status));
    return json.data || json;
}

function renderSection(data){
    var st = data.current_status || {};
    var en = !!st.enabled;
    var events = data.audit_events || [];

    var pillStyle = en
        ? 'background:#fee2e2;color:#991b1b'
        : 'background:#dcfce7;color:#15803d';
    var pillText = en
        ? 'KI-VERKAUF AKTIV'
        : 'COMPLIANT (Default)';

    var eventsHtml = events.length
        ? events.map(function(e){
              var actClr = e.action === 'accepted' ? '#991b1b' : '#15803d';
              var actTxt = e.action === 'accepted' ? 'AKTIVIERT' : 'DEAKTIVIERT';
              return '<div style="padding:8px 10px;background:#f8fafc;border-left:3px solid '
                   + actClr + ';border-radius:4px;margin-bottom:6px;font-size:12px;line-height:1.5">'
                   + '<div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:4px">'
                   + '<strong style="color:' + actClr + '">' + actTxt + '</strong>'
                   + '<span style="color:#64748b">' + fmtDateTime(e.created_at) + '</span>'
                   + '</div>'
                   + '<div style="color:#475569"><strong>User:</strong> '
                   + esc(e.actor_email || ('#' + e.user_id)) + ' '
                   + '<strong style="margin-left:8px">IP:</strong> '
                   + esc(e.ip_address || '\u2014') + '</div>'
                   + (e.version ? '<div style="color:#94a3b8;font-size:11px;margin-top:2px">'
                                + 'Version: ' + esc(e.version) + '</div>' : '')
                   + '</div>';
          }).join('')
        : '<div style="color:#94a3b8;font-style:italic;font-size:12px;text-align:center;padding:12px;">'
        + 'Noch keine Toggle-Aktionen dokumentiert. Tenant nutzt Default (compliant).</div>';

    return '<div class="satd-section" id="' + INJECTED_ID + '">'
         + '<h3 style="display:flex;align-items:center;gap:8px;justify-content:space-between;flex-wrap:wrap">'
         + '<span>EU-KI-VO Art. 5 Compliance</span>'
         + '<span style="font-size:10px;font-weight:700;letter-spacing:.5px;padding:3px 8px;border-radius:10px;'
         + pillStyle + '">' + pillText + '</span>'
         + '</h3>'
         + '<details><summary style="cursor:pointer;font-size:12px;color:#475569;padding:6px 0">'
         + 'Audit-Trail (' + events.length + ' Eintrag' + (events.length === 1 ? '' : 'e') + ')</summary>'
         + '<div style="margin-top:8px">' + eventsHtml + '</div></details>'
         + '</div>';
}

async function injectIfNeeded(){
    var panel = document.getElementById(PANEL_ID);
    if(!panel) return;
    if(panel.querySelector('#' + INJECTED_ID)) return; // schon injiziert
    var body = panel.querySelector('.satd-body');
    if(!body) return;

    var tid = getTenantId();
    if(!tid) return;

    // Placeholder einfuegen damit wir nicht doppelt fetchen
    var ph = document.createElement('div');
    ph.id = INJECTED_ID;
    ph.className = 'satd-section';
    ph.innerHTML = '<h3>EU-KI-VO Art. 5 Compliance</h3>'
                 + '<div style="font-size:12px;color:#94a3b8">Lade Audit-Trail...</div>';
    body.appendChild(ph);

    try {
        var data = await fetchAudit(tid);
        ph.outerHTML = renderSection(data);
    } catch(e){
        var existing = document.getElementById(INJECTED_ID);
        if(existing){
            existing.innerHTML = '<h3>EU-KI-VO Art. 5 Compliance</h3>'
                              + '<div style="color:#ef4444;font-size:12px">Fehler: ' + esc(e.message) + '</div>';
        }
    }
}

function isSuperadmin(){
    return typeof State !== 'undefined' && State.user && State.user.role === 'superadmin';
}

function tick(){
    if(!isSuperadmin()) return;
    injectIfNeeded();
}

// Beobachtet die DOM-Aenderungen, erkennt Panel-Open
function startObserver(){
    var target = document.body;
    var obs = new MutationObserver(function(){ tick(); });
    obs.observe(target, { childList: true, subtree: true });
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', startObserver);
} else {
    startObserver();
}
})();
