/**
 * admin-community-calendar-scarcity.js v1.1
 * v1.1: + externer CTA-Link (z.B. Digistore) mit Button-Text (Vorrang vor Verknuepfung)
 * v1.0: Verknappungs-Felder (Text + Dauer in Stunden)
 * Patcht das Post-Kalender-Modal, nicht-invasiv via MutationObserver.
 */
(function(){
'use strict';
if (document.getElementById('accs-css')) return;
var s = document.createElement('style'); s.id='accs-css';
s.textContent =
 '#accs-cta,#accs-wrap{margin-top:10px;padding:12px 14px;border-radius:12px;border:1px dashed}' +
 '#accs-cta{background:linear-gradient(135deg,rgba(59,130,246,.05),rgba(139,92,246,.07));border-color:rgba(139,92,246,.3)}' +
 '#accs-wrap{background:linear-gradient(135deg,rgba(239,68,68,.04),rgba(245,158,11,.06));border-color:rgba(239,68,68,.3);display:none}' +
 '#accs-wrap.active{display:block;animation:accs-in .2s}' +
 '@keyframes accs-in{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}' +
 '#accs-cta label,#accs-wrap label{display:block;font-size:11px;color:var(--text-muted);margin-bottom:3px}' +
 '#accs-cta .accs-row,#accs-wrap .accs-row{display:flex;gap:8px;margin-top:8px;flex-wrap:wrap}' +
 '#accs-cta .accs-row>div:first-child,#accs-wrap .accs-row>div:first-child{flex:2;min-width:160px}' +
 '#accs-cta .accs-row>div:last-child,#accs-wrap .accs-row>div:last-child{flex:1;min-width:120px}' +
 '#accs-cta .accs-head,#accs-wrap .accs-head{display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600}' +
 '#accs-cta .accs-switch,#accs-wrap .accs-switch{margin-left:auto;font-size:11px;color:var(--text-muted);cursor:pointer;user-select:none}' +
 '#accs-cta input.form-input,#accs-wrap input.form-input{border-radius:10px}' +
 '#accs-cta .accs-hint,#accs-wrap .accs-hint{font-size:11px;color:var(--text-muted);margin-top:6px}';
document.head.appendChild(s);

function ctaTemplate(){
    return '<div class="accs-head">\uD83D\uDD17 Externer Link (z.B. Digistore) <span class="accs-switch" id="accs-cta-toggle">+ hinzuf\u00FCgen</span></div>' +
      '<div class="accs-cta-body" style="display:none">' +
        '<div class="accs-row">' +
          '<div><label>Link (URL)</label><input class="form-input" id="accs-cta-url" placeholder="https://www.digistore24.com/product/685858" maxlength="500"></div>' +
          '<div><label>Button-Text</label><input class="form-input" id="accs-cta-text" placeholder="Jetzt kaufen" maxlength="80"></div>' +
        '</div>' +
        '<div class="accs-hint">Wenn gesetzt, hat dieser Link Vorrang vor der Inhalt-Verkn\u00FCpfung \u2014 der Button f\u00FChrt zum externen Checkout.</div>' +
      '</div>';
}
function scTemplate(){
    return '<div class="accs-head">\u26A1 Verknappung <span class="accs-switch" id="accs-toggle">+ hinzuf\u00FCgen</span></div>' +
      '<div class="accs-body" style="display:none">' +
        '<div class="accs-row">' +
          '<div><label>Hinweis-Text</label><input class="form-input" id="accs-text" placeholder="z.B. Nur heute verf\u00FCgbar \u2014 50% Rabatt" maxlength="120"></div>' +
          '<div><label>Dauer (Stunden)</label><input class="form-input" id="accs-hours" type="number" min="1" max="720" placeholder="24"></div>' +
        '</div>' +
        '<div class="accs-hint">Button glow \u00FCber die Dauer \u2014 danach automatisch deaktiviert.</div>' +
      '</div>';
}

function inject() {
    var modal = document.getElementById('cal-modal-overlay');
    if (!modal || modal.dataset.accsInjected) return;
    var badge = document.getElementById('linked-badge');
    if (!badge) return;
    modal.dataset.accsInjected = '1';

    // CTA-Sektion (immer sichtbar) direkt unter Verknuepfung
    var cta = document.createElement('div'); cta.id='accs-cta'; cta.innerHTML = ctaTemplate();
    badge.parentNode.insertBefore(cta, badge.nextSibling);
    // Scarcity-Sektion darunter
    var sc = document.createElement('div'); sc.id='accs-wrap'; sc.innerHTML = scTemplate();
    cta.parentNode.insertBefore(sc, cta.nextSibling);

    // Toggles
    cta.querySelector('#accs-cta-toggle').onclick = function(){ toggleBody(cta, '.accs-cta-body', this); };
    sc.querySelector('#accs-toggle').onclick = function(){ toggleBody(sc, '.accs-body', this); };

    // Scarcity nur sinnvoll wenn etwas verknuepft ODER CTA-URL gesetzt
    function refreshVisibility() {
        var hasLinked = badge.style.display !== 'none';
        var hasCta = (cta.querySelector('#accs-cta-url').value || '').trim() !== '';
        sc.classList.toggle('active', hasLinked || hasCta);
    }
    refreshVisibility();
    new MutationObserver(refreshVisibility).observe(badge, {attributes:true, attributeFilter:['style']});
    cta.querySelector('#accs-cta-url').addEventListener('input', refreshVisibility);

    hookOpen(modal, sc, cta);
    hookSave();
}

function toggleBody(root, selector, btn) {
    var body = root.querySelector(selector);
    var hidden = body.style.display === 'none';
    body.style.display = hidden ? 'block' : 'none';
    btn.textContent = hidden ? '\u2212 ausblenden' : '+ hinzuf\u00FCgen';
    if (hidden === false) {
        // zuklappen -> Felder leeren
        root.querySelectorAll('input').forEach(function(i){ i.value=''; });
    }
}

function hookOpen(modal, sc, cta) {
    new MutationObserver(function(){
        if (modal.style.display !== 'flex') return;
        setTimeout(function(){
            var title = document.getElementById('modal-title');
            if (!title) return;
            var isEdit = title.textContent.indexOf('bearbeiten') !== -1;
            if (!isEdit) {
                ['#accs-text','#accs-hours','#accs-cta-url','#accs-cta-text'].forEach(function(sel){
                    var el = document.querySelector(sel); if (el) el.value = '';
                });
                sc.querySelector('.accs-body').style.display = 'none';
                sc.querySelector('#accs-toggle').textContent = '+ hinzuf\u00FCgen';
                cta.querySelector('.accs-cta-body').style.display = 'none';
                cta.querySelector('#accs-cta-toggle').textContent = '+ hinzuf\u00FCgen';
                return;
            }
            var postId = _currentEditId();
            var cached = _posts[postId];
            if (!cached) return;
            if (cached.scarcity_text) {
                sc.querySelector('#accs-text').value = cached.scarcity_text;
                sc.querySelector('#accs-hours').value = cached.scarcity_hours || '';
                sc.querySelector('.accs-body').style.display = 'block';
                sc.querySelector('#accs-toggle').textContent = '\u2212 ausblenden';
            }
            if (cached.cta_url) {
                cta.querySelector('#accs-cta-url').value = cached.cta_url;
                cta.querySelector('#accs-cta-text').value = cached.cta_text || '';
                cta.querySelector('.accs-cta-body').style.display = 'block';
                cta.querySelector('#accs-cta-toggle').textContent = '\u2212 ausblenden';
            }
        }, 50);
    }).observe(modal, {attributes:true, attributeFilter:['style']});
}

function _currentEditId() {
    var del = document.getElementById('modal-delete');
    return del && del.style.display !== 'none' ? (del.dataset.id || null) : null;
}

var _posts = {};
(function hookApi(){
    if (typeof API === 'undefined' || !API.get) { setTimeout(hookApi, 200); return; }
    if (API._accsHooked) return; API._accsHooked = true;
    var _o = API.get.bind(API);
    API.get = function(path){
        var p = _o.apply(null, arguments);
        if (typeof path === 'string' && path.indexOf('/admin/scheduled-posts') === 0) {
            Promise.resolve(p).then(function(r){
                var cal = r && r.calendar || {};
                Object.keys(cal).forEach(function(day){
                    (cal[day]||[]).forEach(function(p){ if (p && p.id) _posts[p.id] = p; });
                });
            }).catch(function(){});
        }
        return p;
    };
})();

function pullFields(body) {
    var t = document.getElementById('accs-text'), h = document.getElementById('accs-hours');
    var wrap = document.getElementById('accs-wrap');
    if (t && h && wrap && wrap.querySelector('.accs-body').style.display !== 'none') {
        body.scarcity_text = (t.value||'').trim();
        body.scarcity_hours = parseInt(h.value, 10) || 0;
    } else { body.scarcity_text = ''; body.scarcity_hours = 0; }
    var cu = document.getElementById('accs-cta-url'), ct = document.getElementById('accs-cta-text');
    var ctaWrap = document.getElementById('accs-cta');
    if (cu && ct && ctaWrap && ctaWrap.querySelector('.accs-cta-body').style.display !== 'none') {
        body.cta_url = (cu.value||'').trim();
        body.cta_text = (ct.value||'').trim();
    } else { body.cta_url = ''; body.cta_text = ''; }
    return body;
}

function hookSave() {
    var realPost = API.post.bind(API), realPatch = API.patch.bind(API);
    API.post = function(path, body){
        if (typeof path === 'string' && path.indexOf('/admin/scheduled-posts') === 0) body = pullFields(body || {});
        return realPost(path, body);
    };
    API.patch = function(path, body){
        if (typeof path === 'string' && /^\/admin\/scheduled-posts\/\d+/.test(path)) body = pullFields(body || {});
        return realPatch(path, body);
    };
}

setInterval(function(){ if (location.pathname === '/admin/community-calendar') inject(); }, 600);
})();
