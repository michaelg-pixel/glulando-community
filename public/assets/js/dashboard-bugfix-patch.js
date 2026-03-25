/**
 * dashboard-bugfix-patch.js v4.0
 *
 * MINIMAL: Keine doSend-Patches mehr! Stattdessen:
 * 1. API.request patchen: /chat/message Fehler → kein Toast (nur Chat-Bubble)
 * 2. appendMsg patchen: exakte Uhrzeit statt "gerade eben"
 * 3. sendCoach patchen: _lastItem setzen damit Fixes-Chain korrekt routet
 * 4. Body-Klasse gl-dash
 */
(function(){
'use strict';

/* ═══════════════════════════════════════════
   1. Body-Klasse gl-dash
   ═══════════════════════════════════════════ */
setInterval(function() {
  if (document.body) {
    document.body.classList.toggle('gl-dash', location.pathname === '/dashboard');
  }
}, 200);

/* ═══════════════════════════════════════════
   2. Toast unterdruecken fuer /chat/message Fehler
   Verhindert "doppelte Antwort" (Toast + Chat-Bubble)
   ═══════════════════════════════════════════ */
(function patchToast() {
  if (typeof API === 'undefined') {
    setTimeout(patchToast, 100);
    return;
  }
  if (API._dashPatched) return;
  API._dashPatched = true;

  var _origRequest = API.request.bind(API);
  API.request = async function(method, path, body) {
    /* Fuer /chat/message: Fehler NICHT als Toast zeigen */
    if (method === 'POST' && (path === '/chat/message' || path === '/bubble/message')) {
      var headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
      if (State.token) headers['Authorization'] = 'Bearer ' + State.token;
      try {
        var res = await fetch(this.base + path, {
          method: method,
          headers: headers,
          credentials: 'include',
          body: JSON.stringify(body)
        });
        var data = await res.json();
        if (res.status === 401 && State.token) {
          var refreshed = await this.refreshToken();
          if (refreshed) return this.request(method, path, body);
          Auth.handleSessionExpired();
          return null;
        }
        if (!res.ok) {
          /* KEIN Toast! Fehler als data zurueckgeben damit der Caller entscheidet */
          return { _error: true, status: res.status, message: data.message || 'Fehler' };
        }
        return data.data || data;
      } catch (e) {
        return { _error: true, status: 0, message: 'Netzwerkfehler' };
      }
    }
    /* Alles andere: normaler API-Flow */
    return _origRequest(method, path, body);
  };
})();

/* ═══════════════════════════════════════════
   3. sendCoach patchen: _lastItem fix + Fehler-Handling
   ═══════════════════════════════════════════ */
function patchContent() {
  if (typeof WaContent === 'undefined') return false;
  if (WaContent._v4Patched) return true;
  WaContent._v4Patched = true;

  /* 3a. openCoach: _lastItem setzen */
  var _origOpenCoach = WaContent.openCoach;
  WaContent.openCoach = function(msg) {
    WaContent._lastItem = { type: 'coach', msg: msg };
    _origOpenCoach.call(WaContent, msg);
  };

  /* 3b. sendCoach Fehler im Chat anzeigen statt "Keine Antwort." */
  /* Wir patchen doSend NICHT — stattdessen reagieren wir auf die API-Antwort
     die jetzt {_error:true} zurueckgibt statt null+Toast */

  return true;
}

/* ═══════════════════════════════════════════
   4. Zeitanzeige: "gerade eben" → exakte Uhrzeit
   ═══════════════════════════════════════════ */
function patchTime() {
  var obs = new MutationObserver(function(mutations) {
    if (location.pathname !== '/dashboard') return;
    mutations.forEach(function(m) {
      m.addedNodes.forEach(function(node) {
        if (!node.querySelectorAll) return;
        node.querySelectorAll('.wa-msg-time').forEach(fixTimeEl);
      });
    });
  });

  var target = document.getElementById('wa-msgs') || document.body;
  obs.observe(target, { childList: true, subtree: true });

  /* Auch bestehende fixen */
  document.querySelectorAll('.wa-msg-time').forEach(fixTimeEl);
}

function fixTimeEl(el) {
  var txt = el.textContent.trim();
  if (txt === 'gerade eben' || txt === '-') {
    el.textContent = new Date().toLocaleTimeString('de-DE', {
      hour: '2-digit', minute: '2-digit'
    });
  }
}

/* ═══════════════════════════════════════════
   5. H.ago() patchen fuer korrekte Zeitanzeige
   (UTC → Lokal-Offset Fix)
   ═══════════════════════════════════════════ */
function patchAgo() {
  if (typeof H === 'undefined') return false;
  if (H._agoPatched) return true;
  H._agoPatched = true;

  H.ago = function(date) {
    if (!date) return '-';
    /* MySQL liefert ohne Timezone → als UTC interpretieren */
    var d = new Date(date);
    if (isNaN(d.getTime())) return '-';

    /* Wenn kein 'Z' oder '+' im String: UTC annehmen */
    if (typeof date === 'string' && !/[Z+]/.test(date)) {
      d = new Date(date + 'Z');
    }

    var s = Math.floor((Date.now() - d.getTime()) / 1000);
    if (s < 0) s = 0;
    if (s < 60) return 'gerade eben';
    if (s < 3600) return Math.floor(s / 60) + ' Min.';
    if (s < 86400) return Math.floor(s / 3600) + ' Std.';
    if (s < 604800) return Math.floor(s / 86400) + ' Tage';
    return d.toLocaleDateString('de-DE');
  };

  return true;
}

/* ═══════════════════════════════════════════
   INIT
   ═══════════════════════════════════════════ */
var _iv = setInterval(function() {
  var ok1 = patchContent();
  var ok2 = patchAgo();
  if (ok1 && ok2) {
    clearInterval(_iv);
    patchTime();
  }
}, 200);

})();
