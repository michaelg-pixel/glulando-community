/**
 * admin-home-bugfix-patch.js v2.1 — Unified Fix
 * Replaces v1.0 — clean, non-conflicting fixes for all admin-home issues.
 *
 * FIX-1: Revenue = purchase_30d via API intercept (no extra API call)
 * FIX-2: Unified voice (single SpeechRecognition, replaces fake recording)
 * FIX-3: body.ah-active via Router/popstate (replaces setInterval 100ms)
 * FIX-4: Community-Switch double-dispatch removed (was capture handler)
 * FIX-5: Stats + sidebar credits refresh after community switch
 * FIX-6: AutoPost real status from /admin/community-autopost/config
 * FIX-7: Interval cleanup
 * 20260328-v003
 */
(function(){
'use strict';

/* ══════════════════════════════════════════
   FIX-3: body.ah-active via Router + popstate
   Ersetzt setInterval(100ms) aus fix-patch
   ══════════════════════════════════════════ */
function syncAhActive(){
    document.body.classList.toggle('ah-active', location.pathname === '/admin/home');
}
window.addEventListener('popstate', syncAhActive);
if(typeof Router !== 'undefined' && Router.navigate){
    var _origNav = Router.navigate.bind(Router);
    Router.navigate = function(path, replace){
        var result = _origNav(path, replace);
        if(result && typeof result.then === 'function') result.then(syncAhActive);
        else syncAhActive();
        return result;
    };
}
syncAhActive();

/* ══════════════════════════════════════════
   FIX-1: Revenue = purchase_30d
   Interceptet API.get('/admin/dashboard') — kein zweiter Request
   ══════════════════════════════════════════ */
(function(){
    if(typeof API === 'undefined') return;
    var _origGet = API.get.bind(API);

    API.get = function(url){
        return _origGet(url).then(function(data){
            if(url === '/admin/dashboard' && data && location.pathname === '/admin/home'){
                setTimeout(function(){ fixRevenueDisplay(data); }, 50);
            }
            return data;
        });
    };

    function fixRevenueDisplay(data){
        var cr = data.credits || {};
        var purchase = cr.purchase_30d;
        var estimated = (typeof purchase === 'undefined' || purchase === null);
        if(estimated) purchase = cr.usage_30d || 0;
        var rev = (purchase * 0.09).toFixed(2);
        var el = document.querySelector('#as-revenue .ask-sv');
        if(el) el.textContent = rev + '\u20AC';
        var sub = document.querySelector('#as-revenue .ask-ss');
        if(sub) sub.textContent = estimated ? '~gesch\u00e4tzt' : '30 Tage';
    }

    /* HomeWidgets.renderValue patchen (wartet bis geladen) */
    var _hw = setInterval(function(){
        if(typeof HomeWidgets === 'undefined') return;
        clearInterval(_hw);
        var _origRV = HomeWidgets.renderValue.bind(HomeWidgets);
        HomeWidgets.renderValue = function(type, data){
            if(type === 'revenue' && data){
                var cr = data.credits || {};
                var p = cr.purchase_30d;
                var est = (typeof p === 'undefined' || p === null);
                if(est) p = cr.usage_30d || 0;
                return {val: (p * 0.09).toFixed(2) + '&euro;', sub: est ? '~gesch\u00e4tzt' : '30 Tage'};
            }
            return _origRV(type, data);
        };
    }, 200);
    setTimeout(function(){ clearInterval(_hw); }, 5000);
})();

/* ══════════════════════════════════════════
   FIX-2: Unified Voice Recording
   Ersetzt fake startRec/stopRec + bugfix-patch v1 cloneNode
   Ein sauberes SpeechRecognition-System
   ══════════════════════════════════════════ */
(function(){
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    var activeRec = null, recSec = 0, recTimer = null;

    function patchSendButton(){
        if(location.pathname !== '/admin/home') return;
        var snd = document.getElementById('ah-send');
        var inp = document.getElementById('ah-input');
        if(!snd || !inp || snd._unifiedVoice) return;
        snd._unifiedVoice = true;

        var newSnd = snd.cloneNode(true);
        snd.parentNode.replaceChild(newSnd, snd);

        inp.addEventListener('input', function(){ toggleIcon(newSnd, inp); });
        inp.addEventListener('keydown', function(e){
            if(e.key === 'Enter'){
                var v = inp.value.trim();
                if(v) doSend(v, inp);
            }
        });

        newSnd.addEventListener('click', function(e){
            e.preventDefault(); e.stopPropagation();
            if(activeRec){ stopVoice(); return; }
            var v = inp.value.trim();
            if(v){ doSend(v, inp); toggleIcon(newSnd, inp); return; }
            if(!SR){
                if(typeof Toast !== 'undefined') Toast.error('Spracherkennung nicht verf\u00fcgbar');
                return;
            }
            startVoice(newSnd, inp);
        });
        toggleIcon(newSnd, inp);
    }

    function doSend(text, inp){
        if(!inp) return;
        inp.value = text;
        inp.dispatchEvent(new KeyboardEvent('keydown', {key:'Enter', bubbles:true}));
    }

    function toggleIcon(btn, inp){
        if(!btn || !inp) return;
        var has = inp.value.trim().length > 0;
        var si = btn.querySelector('.ask-ico-send');
        var mi = btn.querySelector('.ask-ico-mic');
        if(si) si.style.display = has ? 'block' : 'none';
        if(mi) mi.style.display = has ? 'none' : 'block';
        btn.classList.toggle('mic-mode', !has);
    }

    function startVoice(btn, inp){
        activeRec = new SR();
        activeRec.lang = 'de-DE';
        activeRec.continuous = false;
        activeRec.interimResults = true;
        recSec = 0;
        btn.classList.add('recording'); btn.classList.remove('mic-mode');
        btn.innerHTML = '<span style="width:8px;height:8px;border-radius:50%;background:#fff;flex-shrink:0"></span><span class="ask-rec-time">0s</span>';
        recTimer = setInterval(function(){
            recSec++;
            var t = btn.querySelector('.ask-rec-time');
            if(t) t.textContent = recSec + 's';
        }, 1000);
        if(inp) inp.placeholder = 'Sprich jetzt...';
        var finalText = '';
        activeRec.onresult = function(e){
            var last = e.results[e.results.length - 1];
            if(last.isFinal) finalText += last[0].transcript + ' ';
            if(inp) inp.value = (finalText + (last.isFinal ? '' : last[0].transcript)).trim();
        };
        activeRec.onend = function(){
            var text = (finalText || (inp ? inp.value : '')).trim();
            resetBtn(btn, inp);
            if(text) doSend(text, inp);
        };
        activeRec.onerror = function(e){
            resetBtn(btn, inp);
            if(e.error === 'not-allowed' && typeof Toast !== 'undefined')
                Toast.error('Mikrofon-Zugriff verweigert');
        };
        try{ activeRec.start(); } catch(_){ resetBtn(btn, inp); }
    }

    function stopVoice(){ if(activeRec) try{ activeRec.stop(); } catch(_){} }

    function resetBtn(btn, inp){
        clearInterval(recTimer); activeRec = null; recSec = 0;
        if(!btn) return;
        btn.classList.remove('recording');
        btn.innerHTML =
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="ask-ico-send"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>'
          + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="ask-ico-mic" style="display:none"><rect x="9" y="1" width="6" height="12" rx="3"/><path d="M19 10v2a7 7 0 01-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>';
        if(inp) inp.placeholder = 'Nachricht oder Sprachbefehl...';
        toggleIcon(btn, inp);
    }

    /* DOM-Watch: einmalig patchen wenn Send-Button erscheint */
    var _vObs = new MutationObserver(function(){
        if(location.pathname === '/admin/home') patchSendButton();
    });
    _vObs.observe(document.body, {childList:true, subtree:true});
})();

/* ══════════════════════════════════════════
   FIX-4: KEIN capture-phase Click-Handler mehr
   admin-home-communities.js dispatched community-switch
   bereits korrekt ueber __ahcSwitch/switchCommunity.
   Capture-Handler aus v1.0 entfernt = kein Double-Dispatch.
   ══════════════════════════════════════════ */

/* ══════════════════════════════════════════
   FIX-5: Stats + Credits nach Community-Switch aktualisieren
   ══════════════════════════════════════════ */
window.addEventListener('community-switch', function(e){
    if(location.pathname !== '/admin/home') return;
    var wid = (e.detail || {}).webapp_id;
    if(!wid) return;
    /* Dashboard-Daten neu laden — API-Intercept aus FIX-1 fixt Revenue automatisch */
    setTimeout(function(){
        if(typeof API !== 'undefined') API.get('/admin/dashboard').catch(function(){});
    }, 300);
});

/* ══════════════════════════════════════════
   FIX-6: AutoPost — echten Status laden statt hardcoded
   Endpoint: /admin/community-autopost/config
   Response: { config: { autopost_enabled, autopost_last_run, ... } }
   ══════════════════════════════════════════ */
(function(){
    function loadAutoPostStatus(){
        if(location.pathname !== '/admin/home') return;
        var body = document.getElementById('ask-ap-body');
        var pill = document.getElementById('ask-ap-status');
        if(!body || body._apLoaded) return;
        body._apLoaded = true;

        if(typeof API === 'undefined') return;
        API.get('/admin/community-autopost/config').then(function(d){
            var cfg = d && d.config ? d.config : d;
            if(!cfg) return;
            var active = !!(cfg.autopost_enabled == 1);
            var lastRun = cfg.autopost_last_run || null;
            if(pill){
                pill.textContent = active ? 'Aktiv' : 'Inaktiv';
                pill.style.background = active ? '#e7fce9' : '#fef2f2';
                pill.style.color = active ? '#16a34a' : '#dc2626';
            }
            var lastStr = 'Kein Post';
            if(lastRun){
                var dp = new Date(lastRun), today = new Date();
                if(dp.toDateString() === today.toDateString()) lastStr = 'heute';
                else{
                    var y = new Date(today); y.setDate(today.getDate()-1);
                    lastStr = dp.toDateString() === y.toDateString() ? 'gestern' : dp.toLocaleDateString('de-DE');
                }
            }
            body.innerHTML = '<div style="font-size:13px;color:#64748b">'
                + (active ? 'Automatische Posts aktiv.' : 'AutoPost ist deaktiviert.')
                + ' Letzter Post: ' + lastStr + '.</div>'
                + '<div style="margin-top:8px"><button class="ask-qab" onclick="Router.navigate(\'/admin/community-autopost\')" style="width:auto">Einstellungen</button></div>';
        }).catch(function(){/* Fallback: bestehendes UI bleibt */});
    }

    var _apObs = new MutationObserver(function(){
        if(location.pathname === '/admin/home') loadAutoPostStatus();
    });
    _apObs.observe(document.body, {childList:true, subtree:true});
})();

})();
