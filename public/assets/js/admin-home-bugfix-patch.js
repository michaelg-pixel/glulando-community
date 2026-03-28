/**
 * admin-home-bugfix-patch.js — Fixes aus ADMIN_HOME_BUGAUDIT_20260327
 * BUG-1: Umsatz-Berechnung (purchase statt usage)
 * BUG-2+5: Echte Spracherkennung statt Fake-Recording
 * BUG-4: Community-Switch CustomEvent dispatchen
 * BUG-6: setInterval 100ms → popstate/navigate
 * 20260328-v001
 */
(function(){
'use strict';

// ═══════════════════════════════════════════
// BUG-6 FIX: body.ah-active per Router statt 100ms Interval
// ═══════════════════════════════════════════
function syncAhActive(){
  document.body.classList.toggle('ah-active', location.pathname === '/admin/home');
}
window.addEventListener('popstate', syncAhActive);
var _origNav = typeof Router !== 'undefined' && Router.navigate ? Router.navigate.bind(Router) : null;
if(_origNav){
  Router.navigate = async function(path, replace){
    var result = await _origNav(path, replace);
    syncAhActive();
    return result;
  };
}
syncAhActive();

// ═══════════════════════════════════════════
// BUG-1 FIX: Umsatz = purchase_30d statt usage_30d
// Patcht loadDashData Stats-Rendering + HomeWidgets.renderValue
// ═══════════════════════════════════════════
(function(){
  // Warte auf Stats-DOM und patche die Werte nach dem originalen loadDashData
  var obs = new MutationObserver(function(){
    if(location.pathname !== '/admin/home') return;
    var revEl = document.querySelector('#as-revenue .ask-sv');
    if(!revEl || revEl._revFixed) return;

    // Dashboard-Daten nochmal holen (cached durch Browser)
    API.get('/admin/dashboard').then(function(d){
      if(!d) return;
      var cr = d.credits || {};
      // purchase_30d bevorzugen, sonst Fallback auf balance-basiert
      var purchaseCredits = cr.purchase_30d;
      if(typeof purchaseCredits === 'undefined' || purchaseCredits === null){
        // Fallback: usage ist NICHT korrekt f\u00fcr Umsatz
        // Markiere als "gesch\u00e4tzt" bis Backend purchase_30d liefert
        purchaseCredits = cr.usage_30d ?? 0;
        var sub = document.querySelector('#as-revenue .ask-ss');
        if(sub) sub.textContent = '~gesch\u00e4tzt';
      }
      var rev = (purchaseCredits * 0.09).toFixed(2);
      revEl.textContent = rev + '\u20AC';
      revEl._revFixed = true;
    }).catch(function(){});
  });

  var app = document.getElementById('app');
  if(app) obs.observe(app, {childList: true, subtree: true});

  // HomeWidgets.renderValue patchen
  if(typeof HomeWidgets !== 'undefined'){
    var origRV = HomeWidgets.renderValue.bind(HomeWidgets);
    HomeWidgets.renderValue = function(type, data){
      if(type === 'revenue' && data){
        var cr = data.credits || {};
        var purchaseCredits = cr.purchase_30d;
        var estimated = false;
        if(typeof purchaseCredits === 'undefined' || purchaseCredits === null){
          purchaseCredits = cr.usage_30d ?? 0;
          estimated = true;
        }
        var rev = (purchaseCredits * 0.09).toFixed(2);
        return {val: rev + '&euro;', sub: estimated ? '~gesch\u00e4tzt' : '30 Tage'};
      }
      return origRV(type, data);
    };
  }
})();

// ═══════════════════════════════════════════
// BUG-4 FIX: Community-Switch Event dispatchen
// Patcht den Click-Handler auf .ask-com Elemente
// ═══════════════════════════════════════════
(function(){
  document.addEventListener('click', function(e){
    var com = e.target.closest('.ask-com');
    if(!com) return;
    if(location.pathname !== '/admin/home') return;

    var wid = parseInt(com.dataset.wid);
    if(!wid) return;

    // Event dispatchen (admin-home-community-switch.js lauscht darauf)
    // Community-Daten aus DOM extrahieren
    var nameEl = com.querySelector('div[style*="font-weight:600"]');
    var countEl = com.querySelector('div[style*="color:#94a3b8"]');
    var detail = {
      webapp_id: wid,
      community: {
        id: wid,
        name: nameEl ? nameEl.textContent : '',
        member_count: countEl ? parseInt(countEl.textContent) || 0 : 0
      }
    };

    window.dispatchEvent(new CustomEvent('community-switch', {detail: detail}));
  }, true); // capture phase = vor dem originalen Handler
})();

// ═══════════════════════════════════════════
// BUG-2+5 FIX: Echte Spracherkennung statt Fake-Recording
// \u00dcberschreibt startRec/stopRec mit SpeechRecognition API
// ═══════════════════════════════════════════
(function(){
  var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  var activeRec = null;
  var recSec = 0;
  var recTimer = null;

  // Warte bis admin-home.js geladen hat
  var checkInterval = setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var snd = document.getElementById('ah-send');
    if(!snd || snd._voicePatched) return;
    snd._voicePatched = true;
    clearInterval(checkInterval);

    // Click-Handler \u00fcberschreiben
    var newSnd = snd.cloneNode(true);
    snd.parentNode.replaceChild(newSnd, snd);

    var inp = document.getElementById('ah-input');

    // Input-Events neu binden
    inp?.addEventListener('input', function(){
      toggleIcon(newSnd, inp);
    });
    inp?.addEventListener('keydown', function(e){
      if(e.key === 'Enter'){
        var v = inp.value.trim();
        if(v){
          inp.value = '';
          // Original sendMsg triggern via Chip-Trick
          triggerSend(v);
        }
      }
    });

    newSnd.addEventListener('click', function(e){
      e.preventDefault();
      e.stopPropagation();

      // Wenn gerade aufnimmt → stoppen
      if(activeRec){
        stopReal();
        return;
      }

      // Wenn Input Text hat → senden
      var v = inp?.value?.trim();
      if(v){
        inp.value = '';
        triggerSend(v);
        toggleIcon(newSnd, inp);
        return;
      }

      // Kein Text → echte Spracherkennung starten
      if(!SR){
        if(typeof Toast !== 'undefined') Toast.error('Spracherkennung nicht verf\u00fcgbar');
        return;
      }
      startReal(newSnd, inp);
    });

    toggleIcon(newSnd, inp);
  }, 200);

  // Beim Seitenwechsel weg von /admin/home erneut patchen
  window.addEventListener('popstate', function(){
    if(location.pathname === '/admin/home'){
      checkInterval = setInterval(arguments.callee, 200);
    }
  });

  function triggerSend(text){
    // Tempor\u00e4ren Chip erstellen und klicken
    var inp = document.getElementById('ah-input');
    if(inp) inp.value = text;
    // Simulate Enter
    var evt = new KeyboardEvent('keydown', {key: 'Enter', bubbles: true});
    inp?.dispatchEvent(evt);
  }

  function toggleIcon(btn, inp){
    if(!btn || !inp) return;
    var has = inp.value.trim().length > 0;
    var sendIco = btn.querySelector('.ask-ico-send');
    var micIco = btn.querySelector('.ask-ico-mic');
    if(sendIco) sendIco.style.display = has ? 'block' : 'none';
    if(micIco) micIco.style.display = has ? 'none' : 'block';
    btn.classList.toggle('mic-mode', !has);
    btn.title = has ? 'Senden' : 'Spracheingabe';
  }

  function startReal(btn, inp){
    activeRec = new SR();
    activeRec.lang = 'de-DE';
    activeRec.continuous = false;
    activeRec.interimResults = true;
    recSec = 0;

    // Button-UI: Recording-Anzeige
    btn.classList.add('recording');
    btn.classList.remove('mic-mode');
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
      if(last.isFinal){
        finalText += last[0].transcript + ' ';
      }
      if(inp) inp.value = (finalText + (last.isFinal ? '' : last[0].transcript)).trim();
    };

    activeRec.onend = function(){
      var text = (finalText || (inp ? inp.value : '')).trim();
      resetBtn(btn, inp);
      if(text){
        if(inp) inp.value = '';
        triggerSend(text);
      }
    };

    activeRec.onerror = function(e){
      console.warn('[Voice] Error:', e.error);
      resetBtn(btn, inp);
      if(e.error === 'not-allowed'){
        if(typeof Toast !== 'undefined') Toast.error('Mikrofon-Zugriff verweigert');
      }
    };

    try{ activeRec.start(); }
    catch(e){ resetBtn(btn, inp); }
  }

  function stopReal(){
    if(activeRec){
      try{ activeRec.stop(); } catch(_){}
    }
  }

  function resetBtn(btn, inp){
    clearInterval(recTimer);
    activeRec = null;
    recSec = 0;
    if(!btn) return;
    btn.classList.remove('recording');
    btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="ask-ico-send"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>'
      + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="ask-ico-mic" style="display:none"><rect x="9" y="1" width="6" height="12" rx="3"/><path d="M19 10v2a7 7 0 01-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>';
    if(inp) inp.placeholder = 'Nachricht oder Sprachbefehl...';
    toggleIcon(btn, inp);
  }
})();

})();
