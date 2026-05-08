/**
 * admin-ai-compliance-toggle.js v1.0
 *
 * Rendert auf /admin/legal eine zusaetzliche Card:
 * "KI-Verkaufsfunktionen (EU-KI-VO Art. 5)" mit Toggle + Audit-Trail.
 *
 * Default: deaktiviert (compliant). Aktivierung erfordert Disclaimer-
 * Bestaetigung — wird mit IP, Timestamp, User-ID dokumentiert.
 *
 * Mobile-optimiert. Idempotent. Pollt sanft via MutationObserver.
 */
(function(){
'use strict';

var CARD_ID = 'ai-compliance-card';
var MODAL_ID = 'ai-compliance-modal';
var INJECTED_CSS = false;

function isLegalRoute(){ return location.pathname.indexOf('/admin/legal') === 0; }
function isAdmin(){ return typeof State!=='undefined' && State.user && State.user.role==='admin'; }

function injectCSS(){
    if(INJECTED_CSS) return;
    var s = document.createElement('style');
    s.id = 'ai-compliance-css';
    s.textContent = [
        '#ai-compliance-card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;',
        'padding:18px;margin:16px 0;box-shadow:0 1px 3px rgba(0,0,0,.04)}',
        '#ai-compliance-card .ac-h{display:flex;align-items:center;gap:10px;margin-bottom:8px;flex-wrap:wrap}',
        '#ai-compliance-card .ac-icon{font-size:22px}',
        '#ai-compliance-card h3{margin:0;font-size:15px;font-weight:700;color:#0f172a;flex:1;min-width:0}',
        '#ai-compliance-card .ac-pill{font-size:10px;font-weight:700;text-transform:uppercase;',
        'letter-spacing:.5px;padding:3px 8px;border-radius:10px}',
        '#ai-compliance-card .ac-pill.on{background:#dcfce7;color:#15803d}',
        '#ai-compliance-card .ac-pill.off{background:#f1f5f9;color:#475569}',
        '#ai-compliance-card .ac-desc{font-size:13px;color:#475569;line-height:1.5;margin-bottom:14px}',
        '#ai-compliance-card .ac-toggle-row{display:flex;align-items:center;gap:12px;',
        'padding:12px;background:#f8fafc;border-radius:10px;margin-bottom:14px;flex-wrap:wrap}',
        '#ai-compliance-card .ac-toggle-row > div{flex:1;min-width:200px}',
        '#ai-compliance-card .ac-toggle-row strong{font-size:13px;color:#0f172a;display:block;margin-bottom:2px}',
        '#ai-compliance-card .ac-toggle-row small{font-size:11px;color:#64748b}',
        '#ai-compliance-card .ac-btn{padding:8px 16px;border-radius:8px;border:none;cursor:pointer;',
        'font-size:13px;font-weight:600;flex-shrink:0}',
        '#ai-compliance-card .ac-btn.activate{background:#0f172a;color:#fff}',
        '#ai-compliance-card .ac-btn.deactivate{background:#fee2e2;color:#991b1b}',
        '#ai-compliance-card .ac-history{margin-top:8px;font-size:11px;color:#64748b}',
        '#ai-compliance-card .ac-history-item{padding:6px 0;border-top:1px solid #f1f5f9;',
        'display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap}',
        '#ai-compliance-card .ac-history-item:first-child{border-top:none}',
        '#ai-compliance-card .ac-action-acc{color:#15803d;font-weight:600}',
        '#ai-compliance-card .ac-action-rev{color:#991b1b;font-weight:600}',
        // Modal
        '#'+MODAL_ID+'{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9999;',
        'display:flex;align-items:center;justify-content:center;padding:16px;overflow-y:auto}',
        '#'+MODAL_ID+' .acm-inner{background:#fff;max-width:560px;width:100%;border-radius:16px;',
        'padding:22px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 50px rgba(0,0,0,.3)}',
        '#'+MODAL_ID+' h2{margin:0 0 6px;font-size:18px;color:#0f172a}',
        '#'+MODAL_ID+' .acm-warn{background:#fef3c7;border:1px solid #fde68a;color:#92400e;',
        'padding:10px 12px;border-radius:8px;font-size:12px;margin:10px 0 14px;line-height:1.5}',
        '#'+MODAL_ID+' .acm-disclaimer{background:#f8fafc;border:1px solid #e2e8f0;',
        'border-radius:10px;padding:14px;font-size:13px;line-height:1.6;color:#1e293b;',
        'white-space:pre-wrap;max-height:280px;overflow-y:auto;margin-bottom:14px}',
        '#'+MODAL_ID+' .acm-check{display:flex;align-items:flex-start;gap:8px;',
        'padding:10px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;',
        'margin-bottom:14px;cursor:pointer;font-size:13px;line-height:1.5}',
        '#'+MODAL_ID+' .acm-check input{margin-top:2px;flex-shrink:0;width:18px;height:18px}',
        '#'+MODAL_ID+' .acm-actions{display:flex;gap:10px;flex-wrap:wrap}',
        '#'+MODAL_ID+' .acm-btn{padding:10px 18px;border-radius:8px;border:none;',
        'cursor:pointer;font-size:14px;font-weight:600;flex:1;min-width:120px}',
        '#'+MODAL_ID+' .acm-btn.confirm{background:#0f172a;color:#fff}',
        '#'+MODAL_ID+' .acm-btn.confirm:disabled{background:#cbd5e1;cursor:not-allowed}',
        '#'+MODAL_ID+' .acm-btn.cancel{background:#f1f5f9;color:#0f172a}',
        '@media(max-width:480px){#ai-compliance-card{padding:14px;margin:12px 0}',
        '#ai-compliance-card h3{font-size:14px}#'+MODAL_ID+' .acm-inner{padding:16px}',
        '#'+MODAL_ID+' .acm-disclaimer{font-size:12px;max-height:200px}',
        '#'+MODAL_ID+' h2{font-size:16px}}',
    ].join('');
    document.head.appendChild(s);
    INJECTED_CSS = true;
}

function fmtDate(s){
    if(!s) return '';
    var d = new Date(s);
    if(isNaN(d)) return s;
    return d.toLocaleDateString('de-DE',{year:'numeric',month:'2-digit',day:'2-digit'})
         + ' ' + d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'});
}

function esc(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

var _state = null;

async function loadStatus(){
    try {
        var r = await API.get('/admin/compliance/ai-selling');
        _state = r || null;
        renderCard();
    } catch(e){
        console.warn('[AI-Compliance] load failed:', e);
    }
}

function renderCard(){
    if(!_state) return;
    var card = document.getElementById(CARD_ID);
    if(!card){
        card = document.createElement('div');
        card.id = CARD_ID;
        var anchor = document.querySelector('.legal-page, .admin-legal, #admin-legal-wizard, main')
                  || document.body;
        anchor.insertBefore(card, anchor.firstChild);
    }

    var en = !!_state.enabled;
    var hist = (_state.history || []).slice(0, 5);
    var histHtml = hist.length
        ? hist.map(function(h){
              var act = h.action === 'accepted'
                  ? '<span class="ac-action-acc">Aktiviert</span>'
                  : '<span class="ac-action-rev">Deaktiviert</span>';
              return '<div class="ac-history-item">'
                   + '<span>' + act + ' \u00b7 ' + fmtDate(h.created_at) + '</span>'
                   + '<span style="opacity:.7">IP: ' + esc(h.ip_address || '-') + '</span>'
                   + '</div>';
          }).join('')
        : '<div class="ac-history-item" style="opacity:.6">Noch keine Aenderungen dokumentiert.</div>';

    card.innerHTML =
        '<div class="ac-h">'
      +   '<span class="ac-icon">\u{2696}\u{FE0F}</span>'
      +   '<h3>KI-Verkaufsfunktionen (EU-KI-VO Art. 5)</h3>'
      +   '<span class="ac-pill ' + (en?'on':'off') + '">'
      +     (en ? 'Aktiv' : 'Standard \u00b7 Compliant') + '</span>'
      + '</div>'
      + '<div class="ac-desc">'
      +   'Standardmaessig geben KI-Coach und KI-Experten <strong>keine direkten Verkaufs- '
      +   'oder Affiliate-Empfehlungen</strong> aus. Affiliate-Empfehlungen erscheinen ausschliesslich '
      +   'im klar als <em>Werbung / Affiliate</em> gekennzeichneten Sidebar-Widget. '
      +   'Aktivierung der KI-Verkaufsfunktionen erfolgt auf eigenes Risiko und wird '
      +   'rechtssicher dokumentiert.'
      + '</div>'
      + '<div class="ac-toggle-row">'
      +   '<div>'
      +     '<strong>' + (en ? 'KI darf Verkaufsempfehlungen aussprechen' : 'Compliance-Modus aktiv') + '</strong>'
      +     '<small>' + (en ? 'KI-Personas geben Empfehlungen, Affiliate-Links koennen injiziert werden.' : 'KI bleibt rein informativ. Kein Verkaufsdruck. Empfohlene Einstellung.') + '</small>'
      +   '</div>'
      +   (en
            ? '<button class="ac-btn deactivate" id="ac-deactivate">Deaktivieren</button>'
            : '<button class="ac-btn activate" id="ac-activate">Auf eigenes Risiko aktivieren</button>'
         )
      + '</div>'
      + '<details>'
      +   '<summary style="cursor:pointer;font-size:12px;color:#64748b;font-weight:600">'
      +   'Audit-Trail (' + (_state.history || []).length + ' Eintraege)</summary>'
      +   '<div class="ac-history">' + histHtml + '</div>'
      + '</details>';

    var btnA = document.getElementById('ac-activate');
    if(btnA) btnA.onclick = openModal;
    var btnD = document.getElementById('ac-deactivate');
    if(btnD) btnD.onclick = function(){ if(confirm('KI-Verkaufsfunktionen wirklich deaktivieren?')) deactivate(); };
}

function openModal(){
    var existing = document.getElementById(MODAL_ID);
    if(existing) existing.remove();

    var modal = document.createElement('div');
    modal.id = MODAL_ID;
    modal.innerHTML =
        '<div class="acm-inner">'
      +   '<h2>\u{26A0}\u{FE0F} KI-Verkaufsfunktionen aktivieren</h2>'
      +   '<div class="acm-warn">Du aktivierst eine rechtlich sensible Funktion. EU-KI-VO Art. 5 verbietet manipulative KI-Praktiken. Du bestaetigst hiermit, dass du eine eigene Rechtspruefung durchgefuehrt hast.</div>'
      +   '<div class="acm-disclaimer">' + esc(_state.disclaimer_text || '') + '</div>'
      +   '<label class="acm-check">'
      +     '<input type="checkbox" id="acm-confirm">'
      +     '<span>Ich habe den vollstaendigen Disclaimer gelesen, verstanden und bestaetige alle Punkte verbindlich.</span>'
      +   '</label>'
      +   '<div class="acm-actions">'
      +     '<button class="acm-btn cancel" id="acm-cancel">Abbrechen</button>'
      +     '<button class="acm-btn confirm" id="acm-go" disabled>Verbindlich aktivieren</button>'
      +   '</div>'
      + '</div>';
    document.body.appendChild(modal);

    var cb = document.getElementById('acm-confirm');
    var go = document.getElementById('acm-go');
    cb.onchange = function(){ go.disabled = !cb.checked; };
    document.getElementById('acm-cancel').onclick = closeModal;
    go.onclick = activate;

    modal.addEventListener('click', function(e){ if(e.target === modal) closeModal(); });
}

function closeModal(){
    var m = document.getElementById(MODAL_ID);
    if(m) m.remove();
}

async function activate(){
    var go = document.getElementById('acm-go');
    if(go) { go.disabled = true; go.textContent = 'Speichern...'; }
    try {
        var r = await API.post('/admin/compliance/ai-selling', {
            enable: true,
            confirmed: true,
            disclaimer_text: _state.disclaimer_text,
            disclaimer_version: _state.disclaimer_version,
        });
        closeModal();
        if(typeof Toast !== 'undefined') Toast.success(r.message || 'Aktiviert');
        await loadStatus();
    } catch(e){
        var msg = (e && e.message) || 'Aktivierung fehlgeschlagen';
        if(typeof Toast !== 'undefined') Toast.error(msg);
        if(go) { go.disabled = false; go.textContent = 'Verbindlich aktivieren'; }
    }
}

async function deactivate(){
    try {
        var r = await API.post('/admin/compliance/ai-selling', { enable: false });
        if(typeof Toast !== 'undefined') Toast.success(r.message || 'Deaktiviert');
        await loadStatus();
    } catch(e){
        if(typeof Toast !== 'undefined') Toast.error('Deaktivierung fehlgeschlagen');
    }
}

function init(){
    if(!isLegalRoute() || !isAdmin()) {
        var c = document.getElementById(CARD_ID); if(c) c.remove();
        return;
    }
    injectCSS();
    if(!_state) loadStatus();
    else renderCard();
}

var _last = '';
setInterval(function(){
    if(typeof State === 'undefined' || !State.user) return;
    if(location.pathname !== _last){
        _last = location.pathname;
        _state = null;
        init();
    } else if(isLegalRoute() && isAdmin() && !document.getElementById(CARD_ID)){
        init();
    }
}, 800);

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
})();
