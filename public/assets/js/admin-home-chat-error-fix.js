/**
 * admin-home-chat-error-fix.js v1.0 — 30.04.2026
 *
 * Fixt das "Fehler."-Symptom im /admin/home Chat ohne admin-home.js
 * anzufassen. Hintergrund: Im Lite-Branch fehlen die Bubble-Globals
 * (BubbleAgent, parseAndRenderActions, renderMarkdown). Irgendwo im
 * Render-Pfad wirft eine Exception → outer catch in sendMsg malt
 * "Fehler." in den Chat — obwohl die KI-Antwort sauber zurueckkam.
 *
 * Strategie:
 *  1. Safe-Defaults fuer parseAndRenderActions/renderMarkdown definieren
 *     (no-op bzw. H.esc-Fallback) — fuer den Fall dass admin-home.js
 *     sie spaeter aufruft.
 *  2. /bubble/message Response in einer Queue cachen.
 *  3. MutationObserver auf #ah-msgs: erscheint eine ah-msg-ai mit
 *     reinem Text "Fehler." UND es liegt eine ungenutzte Response in
 *     der Queue — ersetze die Bubble durch die echte Antwort.
 */
(function(){
'use strict';

if (typeof API === 'undefined') return;

/* ══ 1. Safe-Globals (idempotent) ══ */
if (typeof window.parseAndRenderActions !== 'function') {
    window.parseAndRenderActions = function(html){ return html; };
}
if (typeof window.renderMarkdown !== 'function') {
    window.renderMarkdown = function(text){
        if (typeof H !== 'undefined' && H.esc) return H.esc(text);
        var d = document.createElement('div'); d.textContent = text || ''; return d.innerHTML;
    };
}

/* ══ 2. Response-Queue ══ */
var _pending = []; // FIFO der unverbrauchten /bubble/message Antworten

var _origPost = API.post.bind(API);
API.post = function(url, data){
    var p = _origPost(url, data);
    if (url === '/bubble/message' && location.pathname === '/admin/home') {
        Promise.resolve(p).then(function(res){
            if (res && typeof res.message === 'string' && res.message.trim()) {
                _pending.push({ msg: res.message, ts: Date.now() });
                /* nach 30 Sek verfaellt der Cache */
                setTimeout(function(){
                    _pending = _pending.filter(function(x){ return Date.now() - x.ts < 30000; });
                }, 30000);
            }
        }).catch(function(){});
    }
    return p;
};

/* ══ 3. Error-Bubble-Replacement ══ */
function tryReplaceError(node){
    if (!node || node.nodeType !== 1) return;
    if (!node.classList || !node.classList.contains('ah-msg-ai')) return;
    var bub = node.querySelector('.ah-bub');
    if (!bub) return;
    /* nur exakt "Fehler." (Text-Only, nichts geschachteltes) */
    if (bub.textContent.trim() !== 'Fehler.') return;
    if (bub.dataset.gltReplaced === '1') return;

    /* aelteste pending response nehmen, max 30s alt */
    while (_pending.length && Date.now() - _pending[0].ts > 30000) _pending.shift();
    if (!_pending.length) return;

    var entry = _pending.shift();
    var safe;
    if (typeof H !== 'undefined' && H.esc) safe = H.esc(entry.msg);
    else { var t = document.createElement('div'); t.textContent = entry.msg; safe = t.innerHTML; }

    bub.style.opacity = '';
    bub.innerHTML = safe.replace(/\n/g, '<br>');
    bub.dataset.gltReplaced = '1';
}

function attachObserver(){
    var msgs = document.getElementById('ah-msgs');
    if (!msgs || msgs._gltObs) return;
    msgs._gltObs = new MutationObserver(function(muts){
        muts.forEach(function(m){
            m.addedNodes.forEach(tryReplaceError);
        });
    });
    msgs._gltObs.observe(msgs, { childList: true, subtree: false });
}

/* Polling bis #ah-msgs existiert (Route /admin/home wird async gerendert) */
var _attachTries = 0;
var _attachInt = setInterval(function(){
    if (location.pathname === '/admin/home') {
        attachObserver();
        if (document.getElementById('ah-msgs') && document.getElementById('ah-msgs')._gltObs) {
            clearInterval(_attachInt);
        }
    }
    if (++_attachTries > 120) clearInterval(_attachInt); /* 60s timeout */
}, 500);

/* Re-attach bei Route-Wechsel zurueck auf /admin/home */
window.addEventListener('popstate', function(){
    setTimeout(attachObserver, 500);
});

console.log('[admin-home-chat-error-fix] v1.0 — Error bubble interceptor active');
})();
