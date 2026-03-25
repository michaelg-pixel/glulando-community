/**
 * dashboard-bugfix-patch.js v3.0
 *
 * Fixes:
 * 1. Coach "doppelte Antwort" — Toast-Unterdrückung bei /chat/message Fehler
 * 2. Exakte Uhrzeit statt "gerade eben"
 * 3. Sinnvolle Fehlermeldung wenn Agent nicht konfiguriert
 * 4. Body-Klasse gl-dash + KI-Kontext
 */
(function(){
'use strict';

/* ═══════════════════════════════════════════
   1. Body-Klasse gl-dash synchronisieren
   ═══════════════════════════════════════════ */
function syncClass() {
  if (!document.body) return;
  document.body.classList.toggle('gl-dash', location.pathname === '/dashboard');
}
setInterval(syncClass, 200);

/* ═══════════════════════════════════════════
   2. sendCoach patchen — Toast unterdruecken + bessere Fehlerbehandlung
   ═══════════════════════════════════════════ */
function patchCoach() {
  if (typeof WaContent === 'undefined') return false;
  if (WaContent._coachPatched) return true;
  WaContent._coachPatched = true;

  /* Referenz auf die Originale */
  var _origOpenCoach = WaContent.openCoach;

  WaContent.openCoach = function(msg) {
    /* Erst Original ausfuehren (baut HTML) */
    _origOpenCoach.call(WaContent, msg);

    /* Dann sendCoach-Funktion im DOM-Kontext ueberschreiben:
       Wir ersetzen doSend intern fuer Coach-Kontext */
  };

  /* doSend patchen um Coach-Fehler abzufangen */
  var _origDoSend = WaContent.doSend;
  WaContent.doSend = function() {
    var inp = document.getElementById('wa-input');
    if (!inp) return;
    var msg = inp.value.trim();
    if (!msg) return;

    /* Pruefen ob wir im Coach-Modus sind */
    var item = WaContent._lastItem;
    var isCoach = (!item || item.type === 'coach');

    if (!isCoach) {
      /* Kein Coach → Original durchlassen */
      _origDoSend.call(WaContent);
      return;
    }

    /* Coach-Modus: Eigene Implementierung mit Fehlerbehandlung */
    inp.value = '';
    inp.dispatchEvent(new Event('input'));

    coachSend(msg);
  };

  return true;
}

var _coachSending = false;

async function coachSend(msg) {
  if (_coachSending) return;
  _coachSending = true;

  var msgs = document.getElementById('wa-msgs');
  if (!msgs) { _coachSending = false; return; }

  /* Leere Hinweise entfernen */
  var empty = msgs.querySelector('.wa-empty');
  if (empty) empty.remove();
  var starter = msgs.querySelector('[style*="text-align:center"]');
  if (starter && starter.textContent.indexOf('Starte') >= 0) starter.remove();

  /* User-Nachricht anhaengen */
  appendBubble(msgs, msg, 'out');

  /* Typing-Indikator */
  var typing = document.createElement('div');
  typing.className = 'wa-msg wa-msg-in wa-typing';
  typing.innerHTML = '<div style="display:flex;gap:4px;padding:4px">' +
    '<span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s infinite alternate"></span>' +
    '<span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s .2s infinite alternate"></span>' +
    '<span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s .4s infinite alternate"></span></div>';
  msgs.appendChild(typing);
  scrollTo(msgs);

  /* CSS fuer Dots */
  if (!document.getElementById('wa-dot-css')) {
    var s = document.createElement('style');
    s.id = 'wa-dot-css';
    s.textContent = '@keyframes wa-dot{from{opacity:.3}to{opacity:.8;transform:translateY(-4px)}}';
    document.head.appendChild(s);
  }

  /* API-Call MIT Toast-Unterdrueckung */
  try {
    var headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
    if (State.token) headers['Authorization'] = 'Bearer ' + State.token;

    var res = await fetch(API.base + '/chat/message', {
      method: 'POST',
      headers: headers,
      credentials: 'include',
      body: JSON.stringify({ message: msg, agent: 'coach' })
    });

    var data = await res.json();
    typing.remove();

    if (!res.ok) {
      /* Fehler OHNE Toast — nur im Chat anzeigen */
      var errMsg = 'Der KI-Coach ist noch nicht eingerichtet.';
      if (res.status === 402) errMsg = 'Nicht genug Credits. Lade Credits nach.';
      else if (res.status === 429) errMsg = 'Tageslimit erreicht. Morgen geht es weiter.';
      else if (res.status === 403) errMsg = 'Der KI-Agent ist aktuell deaktiviert.';
      else if (data.message) errMsg = data.message;

      appendBubble(msgs, errMsg, 'in', true);
    } else {
      var aiText = (data.data && data.data.message) || data.message || 'Keine Antwort.';
      appendBubble(msgs, aiText, 'in');

      /* Credit-Info */
      if (data.data && data.data.credits && data.data.credits.used > 0) {
        var last = msgs.lastElementChild;
        if (last) {
          var badge = document.createElement('div');
          badge.style.cssText = 'font-size:10px;opacity:.4;text-align:right;margin-top:2px';
          badge.textContent = '-' + data.data.credits.used + ' Credits';
          last.appendChild(badge);
        }
      }
    }
  } catch (e) {
    typing.remove();
    appendBubble(msgs, 'Verbindungsfehler. Bitte versuche es erneut.', 'in', true);
  }

  scrollTo(msgs);
  _coachSending = false;

  var inp = document.getElementById('wa-input');
  if (inp) inp.focus();
}

/* ═══════════════════════════════════════════
   3. Bubble mit exakter Uhrzeit
   ═══════════════════════════════════════════ */
function appendBubble(container, text, dir, isError) {
  var el = document.createElement('div');
  el.className = 'wa-msg wa-msg-' + dir;
  if (isError) el.style.opacity = '0.6';

  var now = new Date();
  var timeStr = now.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
  var escaped = H.esc(text).replace(/\n/g, '<br>');

  /* Einfaches Markdown: **bold**, *italic* */
  escaped = escaped
    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
    .replace(/\*(.+?)\*/g, '<em>$1</em>');

  el.innerHTML = escaped + '<div class="wa-msg-time">' + timeStr + '</div>';
  container.appendChild(el);
}

function scrollTo(el) {
  if (el) requestAnimationFrame(function() { el.scrollTop = el.scrollHeight; });
}

/* ═══════════════════════════════════════════
   4. appendMsg global patchen fuer exakte Uhrzeit
   ═══════════════════════════════════════════ */
function patchAppendMsg() {
  if (typeof WaContent === 'undefined') return false;
  if (WaContent._timePatched) return true;
  WaContent._timePatched = true;

  /* MutationObserver: wa-msg-time "gerade eben" → exakte Uhrzeit */
  var obs = new MutationObserver(function(mutations) {
    mutations.forEach(function(m) {
      m.addedNodes.forEach(function(node) {
        if (!node.querySelectorAll) return;
        node.querySelectorAll('.wa-msg-time').forEach(function(t) {
          if (t.textContent === 'gerade eben') {
            var now = new Date();
            t.textContent = now.toLocaleTimeString('de-DE', {
              hour: '2-digit', minute: '2-digit'
            });
          }
        });
      });
    });
  });
  var msgs = document.getElementById('wa-msgs');
  if (msgs) obs.observe(msgs, { childList: true, subtree: true });

  return true;
}

/* ═══════════════════════════════════════════
   5. KI-Seitenkontext fuer /dashboard
   ═══════════════════════════════════════════ */
function injectPageContext() {
  if (typeof BubbleAgent === 'undefined') return;
  if (BubbleAgent._dashCtxPatched) return;
  BubbleAgent._dashCtxPatched = true;

  var _origCtx = BubbleAgent.getPageContext;
  if (!_origCtx) return;

  BubbleAgent.getPageContext = function() {
    if (location.pathname === '/dashboard') {
      return {
        type: 'member_dashboard',
        page: '/dashboard',
        page_title: 'Member Dashboard',
        page_content: 'AKTUELLE SEITE: Member-Dashboard. ' +
          'Sektionen: Community, Chats, Kanaele, Kurse, KI-Coach, Updates, Medien.'
      };
    }
    return _origCtx.call(this);
  };
}

/* ═══════════════════════════════════════════
   INIT — Polling bis WaContent verfuegbar
   ═══════════════════════════════════════════ */
var _iv = setInterval(function() {
  var ok1 = patchCoach();
  var ok2 = patchAppendMsg();
  if (ok1 && ok2) clearInterval(_iv);
}, 300);

var _ivBA = setInterval(function() {
  if (typeof BubbleAgent === 'undefined') return;
  clearInterval(_ivBA);
  injectPageContext();
}, 300);

})();
