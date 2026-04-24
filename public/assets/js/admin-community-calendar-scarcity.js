/**
 * admin-community-calendar-scarcity.js v1.0
 * Patcht das Post-Kalender-Modal um Verknappungs-Felder (Text + Dauer in Stunden).
 * Nicht-invasiv: wird per MutationObserver injiziert + hookt modal-save/modal-post-now.
 * Felder werden nur eingeblendet wenn ein Inhalt verknuepft ist.
 */
(function(){
'use strict';
if (document.getElementById('accs-css')) return;
var s = document.createElement('style'); s.id='accs-css';
s.textContent =
 '#accs-wrap{display:none;margin-top:10px;padding:12px 14px;border-radius:12px;background:linear-gradient(135deg,rgba(239,68,68,.04),rgba(245,158,11,.06));border:1px dashed rgba(239,68,68,.3)}' +
 '#accs-wrap.active{display:block;animation:accs-in .2s}' +
 '@keyframes accs-in{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}' +
 '#accs-wrap label{display:block;font-size:11px;color:var(--text-muted);margin-bottom:3px}' +
 '#accs-wrap .accs-row{display:flex;gap:8px;margin-top:8px;flex-wrap:wrap}' +
 '#accs-wrap .accs-row>div:first-child{flex:2;min-width:160px}' +
 '#accs-wrap .accs-row>div:last-child{flex:1;min-width:110px}' +
 '#accs-wrap .accs-head{display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600}' +
 '#accs-wrap .accs-switch{margin-left:auto;font-size:11px;color:var(--text-muted);cursor:pointer;user-select:none}' +
 '#accs-wrap input.form-input{border-radius:10px}' +
 '#accs-wrap.collapsed .accs-body{display:none}';
document.head.appendChild(s);

var STATE = { id: null, text: '', hours: 0, enabled: false };

function template() {
    return '<div class="accs-head">\u26A1 Verknappung <span class="accs-switch" id="accs-toggle">+ hinzuf\u00FCgen</span></div>' +
           '<div class="accs-body" style="display:none">' +
             '<div class="accs-row">' +
               '<div><label>Hinweis-Text</label><input class="form-input" id="accs-text" placeholder="z.B. Nur heute verf\u00FCgbar \u2014 50% Rabatt" maxlength="120"></div>' +
               '<div><label>Dauer (Stunden)</label><input class="form-input" id="accs-hours" type="number" min="1" max="720" placeholder="24"></div>' +
             '</div>' +
             '<div style="font-size:11px;color:var(--text-muted);margin-top:6px">Button glow \u00fcber die Dauer, danach automatisch deaktiviert.</div>' +
           '</div>';
}

function inject() {
    var modal = document.getElementById('cal-modal-overlay');
    if (!modal || modal.dataset.accsInjected) return;
    var badge = document.getElementById('linked-badge');
    if (!badge) return;
    modal.dataset.accsInjected = '1';

    var wrap = document.createElement('div');
    wrap.id = 'accs-wrap';
    wrap.className = 'collapsed';
    wrap.innerHTML = template();
    badge.parentNode.insertBefore(wrap, badge.nextSibling);

    wrap.querySelector('#accs-toggle').onclick = function(){
        var body = wrap.querySelector('.accs-body');
        var hidden = body.style.display === 'none';
        body.style.display = hidden ? 'block' : 'none';
        this.textContent = hidden ? '\u2212 ausblenden' : '+ hinzuf\u00FCgen';
        if (!hidden) { STATE.enabled = false; wrap.querySelector('#accs-text').value=''; wrap.querySelector('#accs-hours').value=''; }
        else STATE.enabled = true;
    };

    // Scarcity nur sinnvoll mit verkn\u00fcpftem Inhalt
    function refreshVisibility() {
        var hasLinked = badge.style.display !== 'none';
        wrap.classList.toggle('active', hasLinked);
    }
    refreshVisibility();
    new MutationObserver(refreshVisibility).observe(badge, {attributes:true, attributeFilter:['style']});

    // Modal-Open Hook: bestehende Werte laden wenn Post aus API.get(/admin/scheduled-posts) scarcity_text/scarcity_hours hat
    hookOpen(modal, wrap);
    // Speichern-Hook: Werte in den Request-Body injizieren
    hookSave();
}

function hookOpen(modal, wrap) {
    // Beim Open (display:flex) Werte aus API-Calendar cachen
    new MutationObserver(function(){
        if (modal.style.display !== 'flex') return;
        // Scarcity aus letzter cal-API abgreifen
        setTimeout(function(){
            var title = document.getElementById('modal-title');
            if (!title) return;
            if (title.textContent.indexOf('bearbeiten') === -1) {
                // Neuer Post: reset
                STATE = { id: null, text:'', hours:0, enabled:false };
                wrap.querySelector('#accs-text').value = '';
                wrap.querySelector('#accs-hours').value = '';
                wrap.querySelector('.accs-body').style.display = 'none';
                wrap.querySelector('#accs-toggle').textContent = '+ hinzuf\u00FCgen';
                return;
            }
            // Bearbeiten: Werte aus globaler Cache ziehen (siehe cachePosts)
            var postDate = document.getElementById('modal-date').value;
            var postId = _currentEditId();
            var cached = _posts[postId];
            if (cached && cached.scarcity_text) {
                STATE = { id: postId, text: cached.scarcity_text, hours: cached.scarcity_hours || 0, enabled: true };
                wrap.querySelector('#accs-text').value = cached.scarcity_text;
                wrap.querySelector('#accs-hours').value = cached.scarcity_hours || '';
                wrap.querySelector('.accs-body').style.display = 'block';
                wrap.querySelector('#accs-toggle').textContent = '\u2212 ausblenden';
            }
        }, 50);
    }).observe(modal, {attributes:true, attributeFilter:['style']});
}

// ID des aktuellen Posts aus modal-delete Button ableiten (bereits gesetzt)
function _currentEditId() {
    var del = document.getElementById('modal-delete');
    return del && del.style.display !== 'none' ? (del.dataset.id || null) : null;
}

// Posts cachen aus /admin/scheduled-posts Response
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

function hookSave() {
    // Wir hoeren auf modal-save UND modal-post-now Klicks und injizieren vor dem API-Call per fetch-Interceptor
    // Einfachster Weg: beim Klick Felder in ein verstecktes Data-Attribut auf dem Modal speichern, dann Request intercepten
    var realPost = API.post.bind(API), realPatch = API.patch.bind(API);
    API.post = function(path, body){
        if (typeof path === 'string' && (path.indexOf('/admin/scheduled-posts') === 0)) {
            body = body || {};
            var t = document.getElementById('accs-text'), h = document.getElementById('accs-hours');
            var wrap = document.getElementById('accs-wrap');
            if (t && h && wrap && wrap.querySelector('.accs-body').style.display !== 'none') {
                body.scarcity_text = (t.value||'').trim();
                body.scarcity_hours = parseInt(h.value, 10) || 0;
            } else { body.scarcity_text = ''; body.scarcity_hours = 0; }
        }
        return realPost(path, body);
    };
    API.patch = function(path, body){
        if (typeof path === 'string' && /^\/admin\/scheduled-posts\/\d+/.test(path)) {
            body = body || {};
            var t = document.getElementById('accs-text'), h = document.getElementById('accs-hours');
            var wrap = document.getElementById('accs-wrap');
            if (t && h && wrap && wrap.querySelector('.accs-body').style.display !== 'none') {
                body.scarcity_text = (t.value||'').trim();
                body.scarcity_hours = parseInt(h.value, 10) || 0;
            }
        }
        return realPatch(path, body);
    };
}

// Init beim Seitenwechsel auf /admin/community-calendar
var _lastPath = '';
setInterval(function(){
    if (location.pathname !== '/admin/community-calendar') { _lastPath = location.pathname; return; }
    if (_lastPath !== location.pathname) { _lastPath = location.pathname; }
    inject();
}, 600);
})();
