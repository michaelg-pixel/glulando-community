/**
 * admin-home-chat-error-fix.js v1.2 — 16.05.2026
 * v1.2: Persistenter MutationObserver auf document.body statt setInterval mit
 *       60s-Limit. Fixt Race-Condition wenn User per SPA-Routing (nicht
 *       Refresh) zu /admin/home navigiert -> alter Observer war auf ein
 *       inzwischen entferntes #ah-msgs gerichtet, neuer wurde nie attached.
 * v1.1: console.log entfernt
 * v1.0: Error bubble interceptor
 *
 * Fixt das "Fehler."-Symptom im /admin/home Chat ohne admin-home.js
 * anzufassen. Hintergrund: Im Lite-Branch fehlen die Bubble-Globals
 * (BubbleAgent, parseAndRenderActions, renderMarkdown). Irgendwo im
 * Render-Pfad wirft eine Exception -> outer catch in sendMsg malt
 * "Fehler." in den Chat - obwohl die KI-Antwort sauber zurueckkam.
 *
 * Strategie:
 *  1. Safe-Defaults fuer parseAndRenderActions/renderMarkdown definieren.
 *  2. /bubble/message Response in einer Queue cachen.
 *  3. Permanenter MutationObserver auf document.body: erkennt jede neue
 *     ah-msg-ai-Bubble mit Text "Fehler." und ersetzt sie durch die
 *     gecachte Antwort - unabhaengig davon wie oft #ah-msgs neu erstellt
 *     wurde (Route-Wechsel) oder wie viel Zeit seit Pageload vergangen ist.
 */
(function(){
'use strict';

if (typeof API === 'undefined') return;

/* == 1. Safe-Globals (idempotent) == */
if (typeof window.parseAndRenderActions !== 'function') {
    window.parseAndRenderActions = function(html){ return html; };
}
if (typeof window.renderMarkdown !== 'function') {
    window.renderMarkdown = function(text){
        if (typeof H !== 'undefined' && H.esc) return H.esc(text);
        var d = document.createElement('div'); d.textContent = text || ''; return d.innerHTML;
    };
}

/* == 2. Response-Queue == */
var _pending = [];

/* Idempotenter API.post-Wrap (verhindert Doppel-Wrap bei Hot-Reload o.ae.) */
if (!API.post.__gltErrorFixWrapped) {
    var _origPost = API.post.bind(API);
    API.post = function(url, data){
        var p = _origPost(url, data);
        if (url === '/bubble/message' && location.pathname === '/admin/home') {
            Promise.resolve(p).then(function(res){
                if (res && typeof res.message === 'string' && res.message.trim()) {
                    _pending.push({ msg: res.message, ts: Date.now() });
                    setTimeout(function(){
                        _pending = _pending.filter(function(x){ return Date.now() - x.ts < 30000; });
                    }, 30000);
                }
            }).catch(function(){});
        }
        return p;
    };
    API.post.__gltErrorFixWrapped = true;
}

/* == 3. Error-Bubble-Replacement == */
function tryReplaceError(node){
    if (!node || node.nodeType !== 1) return;
    if (!node.classList || !node.classList.contains('ah-msg-ai')) return;
    /* Nur auf /admin/home aktiv - vermeidet false-positives in Member-Bubble */
    if (location.pathname !== '/admin/home') return;

    var bub = node.querySelector('.ah-bub');
    if (!bub) return;
    if (bub.textContent.trim() !== 'Fehler.') return;
    if (bub.dataset.gltReplaced === '1') return;

    /* Stale Entries aussortieren */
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

/**
 * Permanenter Observer auf document.body.
 * Vorteile gegenueber dem alten setInterval-Ansatz:
 *  - keine 60s-Cutoff-Limitierung
 *  - resistent gegen SPA-Routing (kein erneutes Attach noetig)
 *  - reagiert sofort statt mit 500ms-Delay
 *
 * Performance: childList+subtree auf body klingt teuer, ist aber nur ein
 * sehr leichter Filter-Check pro Mutation. Bei jedem Append in #ah-msgs
 * laufen wir 1-2x durch.
 */
function setupBodyObserver(){
    if (window.__gltErrorFixBodyObs) return;
    if (!document.body) {
        document.addEventListener('DOMContentLoaded', setupBodyObserver, { once: true });
        return;
    }
    var obs = new MutationObserver(function(muts){
        for (var i = 0; i < muts.length; i++) {
            var added = muts[i].addedNodes;
            for (var j = 0; j < added.length; j++) {
                var n = added[j];
                if (n.nodeType !== 1) continue;
                /* Direkt: hinzugefuegter Node ist selbst ah-msg-ai */
                if (n.classList && n.classList.contains('ah-msg-ai')) {
                    tryReplaceError(n);
                    continue;
                }
                /* Indirekt: Container wurde gemounted, der ah-msg-ai enthaelt */
                if (n.querySelectorAll) {
                    var inner = n.querySelectorAll('.ah-msg-ai');
                    for (var k = 0; k < inner.length; k++) tryReplaceError(inner[k]);
                }
            }
        }
    });
    obs.observe(document.body, { childList: true, subtree: true });
    window.__gltErrorFixBodyObs = obs;
}

setupBodyObserver();

})();
