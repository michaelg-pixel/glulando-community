/**
 * admin-community-calendar-counter-patch.js v1.1
 * v1.1: BUGFIX — Hook nur aktiv bei offenem Modal & vorhandenem body.content.
 *        Verhindert ueberschreiben des Contents bei Drag&Drop (movePost) und
 *        anderen PATCH-Calls die nur Teilfelder mitschicken.
 * v1.0: UI-Block fuer Live-Counter im Community-Calendar-Modal.
 *
 * Beim Save wird Token [live-counter:TOTAL:SOLD] an body.content angehaengt.
 * Beim Edit wird der Token aus dem content extrahiert + Felder vorbefuellt.
 *
 * Renderer (community-counter-render.js) liest Token im Feed,
 * entfernt ihn aus der Anzeige und rendert das Counter-Widget unter dem CTA.
 * Sync mit Countdown-Post: Sichtbar nur countdown_target -> countdown_cta_expires.
 */
(function(){
'use strict';

if (document.getElementById('accc-css')) return;

/* ------------------------------- CSS ------------------------------- */
var st = document.createElement('style'); st.id = 'accc-css';
st.textContent =
 '#accc-wrap{margin-top:10px;padding:12px 14px;border-radius:12px;border:1px dashed;background:linear-gradient(135deg,rgba(16,185,129,.05),rgba(59,130,246,.07));border-color:rgba(16,185,129,.3)}' +
 '#accc-wrap label{display:block;font-size:11px;color:var(--text-muted);margin-bottom:3px}' +
 '#accc-wrap .accc-row{display:flex;gap:8px;margin-top:8px;flex-wrap:wrap}' +
 '#accc-wrap .accc-row>div{flex:1;min-width:120px}' +
 '#accc-wrap .accc-head{display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600}' +
 '#accc-wrap .accc-switch{margin-left:auto;font-size:11px;color:var(--text-muted);cursor:pointer;user-select:none}' +
 '#accc-wrap input.form-input{border-radius:10px}' +
 '#accc-wrap .accc-hint{font-size:11px;color:var(--text-muted);margin-top:6px;line-height:1.4}' +
 '#accc-wrap .accc-hint b{color:#0d6b52}' +
 '@media(max-width:480px){#accc-wrap .accc-row>div{flex:1 1 100%;min-width:0}}';
document.head.appendChild(st);

/* ----------------------------- Token --------------------------------- */
var TOKEN_RX = /\s*\[live-counter:(\d+):(\d+)\]\s*/;
var TOKEN_RX_G = /\s*\[live-counter(?::\d+:\d+)?\]\s*/g;

function extractToken(text){
    if (!text) return null;
    var m = String(text).match(TOKEN_RX);
    if (!m) return null;
    return { total: parseInt(m[1],10), sold: parseInt(m[2],10) };
}
function stripToken(text){
    if (!text) return '';
    return String(text).replace(TOKEN_RX_G, '').replace(/\s+$/, '');
}

/* ---------------------------- Template ------------------------------- */
function tpl(){
    return '<div class="accc-head">\u23f3 Plaetze-Counter <span class="accc-switch" id="accc-toggle">+ hinzuf\u00fcgen</span></div>' +
      '<div class="accc-body" style="display:none">' +
        '<div class="accc-row">' +
          '<div><label>Plaetze gesamt</label><input class="form-input" id="accc-total" type="number" min="2" max="99999" placeholder="100"></div>' +
          '<div><label>Schon vergeben (Start)</label><input class="form-input" id="accc-sold" type="number" min="0" max="99998" placeholder="0"></div>' +
        '</div>' +
        '<div class="accc-hint">Counter erscheint im Post unter dem Button. Bei aktivem Countdown auf dem Post zaehlt er <b>synchron</b> herunter und springt am Ende automatisch auf <b>Ausverkauft</b>.</div>' +
      '</div>';
}

/* ---------------------- Modal-Body finden ---------------------------- */
function modalBodyContainer(){
    /* Nach Externer Link / vor Verknappung; faellt zurueck auf linked-badge */
    return document.getElementById('accs-cta')
        || document.getElementById('linked-badge');
}

function inject(){
    var modal = document.getElementById('cal-modal-overlay');
    if (!modal || modal.dataset.acccInjected) return;
    var anchor = modalBodyContainer();
    if (!anchor) return;
    modal.dataset.acccInjected = '1';

    var box = document.createElement('div');
    box.id = 'accc-wrap';
    box.innerHTML = tpl();
    /* Nach Externer Link einsortieren — vor Verknappung wenn vorhanden */
    anchor.parentNode.insertBefore(box, anchor.nextSibling);

    box.querySelector('#accc-toggle').addEventListener('click', function(){
        toggleBody(box, this);
    });

    hookOpen(modal, box);
    hookSave();
}

function toggleBody(root, btn){
    var body = root.querySelector('.accc-body');
    var hidden = body.style.display === 'none';
    body.style.display = hidden ? 'block' : 'none';
    btn.textContent = hidden ? '\u2212 ausblenden' : '+ hinzuf\u00fcgen';
    if (!hidden){
        root.querySelector('#accc-total').value = '';
        root.querySelector('#accc-sold').value = '';
    }
}

/* ------------------- Open-Hook (Edit vorbefuellen) ------------------- */
function hookOpen(modal, box){
    new MutationObserver(function(){
        if (modal.style.display !== 'flex') return;
        setTimeout(function(){
            var ta = document.getElementById('modal-content');
            if (!ta) return;
            var tok = extractToken(ta.value);
            var bodyEl = box.querySelector('.accc-body');
            var btn = box.querySelector('#accc-toggle');
            if (tok && tok.total > 0){
                ta.value = stripToken(ta.value);
                box.querySelector('#accc-total').value = tok.total;
                box.querySelector('#accc-sold').value = tok.sold;
                bodyEl.style.display = 'block';
                btn.textContent = '\u2212 ausblenden';
            } else {
                box.querySelector('#accc-total').value = '';
                box.querySelector('#accc-sold').value = '';
                bodyEl.style.display = 'none';
                btn.textContent = '+ hinzuf\u00fcgen';
            }
        }, 60); /* nach scarcity-Open-Hook (50ms) */
    }).observe(modal, { attributes: true, attributeFilter: ['style'] });
}

/* ------------------- Save-Hook (Token anhaengen) --------------------- */
function buildToken(){
    var bodyEl = document.querySelector('#accc-wrap .accc-body');
    if (!bodyEl || bodyEl.style.display === 'none') return null;
    var total = parseInt((document.getElementById('accc-total') || {}).value, 10);
    var sold = parseInt((document.getElementById('accc-sold') || {}).value, 10) || 0;
    if (!total || total < 2) return null;
    if (sold < 0) sold = 0;
    if (sold >= total) sold = total - 1;
    return '[live-counter:' + total + ':' + sold + ']';
}

/**
 * Hook nur aktiv wenn:
 *  - Modal geoeffnet ist (Drag&Drop / movePost laufen ohne offenes Modal)
 *  - body.content vorhanden ist (PATCH mit nur scheduled_at darf nicht angefasst werden)
 */
function isModalOpen(){
    var ov = document.getElementById('cal-modal-overlay');
    return !!(ov && ov.style.display === 'flex');
}

function injectIntoBody(body){
    body = body || {};
    if (!isModalOpen()) return body;
    if (typeof body.content !== 'string') return body;
    var raw = stripToken(body.content);
    var tk = buildToken();
    body.content = tk ? (raw ? (raw + '\n\n' + tk) : tk) : raw;
    return body;
}

function isPostsRoute(path){
    return typeof path === 'string'
        && (path.indexOf('/admin/scheduled-posts') === 0
            || path === '/posts' || path === 'posts');
}

function hookSave(){
    if (typeof API === 'undefined' || !API.post || !API.patch){
        setTimeout(hookSave, 200); return;
    }
    if (API._acccHooked) return; API._acccHooked = true;

    var realPost = API.post.bind(API);
    API.post = function(path, body){
        if (isPostsRoute(path)) body = injectIntoBody(body || {});
        return realPost(path, body);
    };
    var realPatch = API.patch.bind(API);
    API.patch = function(path, body){
        if (isPostsRoute(path)) body = injectIntoBody(body || {});
        return realPatch(path, body);
    };
}

/* -------------------------- Polling-Boot ----------------------------- */
setInterval(function(){
    if (location.pathname === '/admin/community-calendar') inject();
}, 600);

})();
