/**
 * bubble-performance-alerts.js v1.0
 * Proaktive Performance-Tipps in der Admin-Bubble.
 *
 * Wenn Admin eine Content-Seite oeffnet (Kurse, Webinare, Funnels...),
 * wird ein leichtgewichtiger API-Call gemacht. Bei Warnungen oder Tipps
 * zeigt die Bubble diese automatisch — ohne dass der Admin fragen muss.
 *
 * Cooldown: Max 1 Alert pro Seite pro Stunde (serverseitig).
 */
(function(){
'use strict';

if(typeof BubbleAgent==='undefined') return;

var API = '/api/v1/admin/bubble/performance-alerts';
var CONTENT_PAGES = {
  '/admin/courses':       'courses',
  '/admin/webinars':      'webinars',
  '/admin/funnels':       'funnels',
  '/admin/vsls':          'vsls',
  '/admin/landing-pages': 'landing-pages',
  '/admin/home':          'home',
};

var _lastCheckedPath = '';
var _checkTimeout = null;

/* ── Route-Wechsel erkennen ────────────────────────── */
function onRouteChange(){
  var path = location.pathname;

  // Nur Admin-Content-Seiten
  var pageKey = null;
  for(var route in CONTENT_PAGES){
    if(path === route || path.startsWith(route + '/')){
      pageKey = CONTENT_PAGES[route];
      break;
    }
  }
  if(!pageKey) return;
  if(path === _lastCheckedPath) return;
  _lastCheckedPath = path;

  // Kurz warten bis Seite geladen ist
  clearTimeout(_checkTimeout);
  _checkTimeout = setTimeout(function(){ checkAlerts(pageKey); }, 2500);
}

/* ── Alerts vom Backend holen ──────────────────────── */
async function checkAlerts(pageKey){
  // Nur fuer Admins
  if(!State?.user?.role || (State.user.role !== 'admin' && State.user.role !== 'superadmin')) return;

  try{
    var token = localStorage.getItem('jwt');
    if(!token) return;

    var res = await fetch(API + '?page=' + pageKey, {
      headers: {'Authorization': 'Bearer ' + token}
    });
    if(!res.ok) return;

    var json = await res.json();
    var data = json.data || json;
    if(data.cooldown) return; // Bereits gezeigt

    var alerts = data.alerts || [];
    var tip = data.tip || null;

    if(alerts.length === 0 && !tip) return;

    // Bubble oeffnen wenn geschlossen
    if(!BubbleAgent.isOpen()){
      showBadge(alerts.length);
    }

    // Alerts anzeigen
    setTimeout(function(){
      var msgs = BubbleAgent._getMsgs();
      if(!msgs) return;

      alerts.forEach(function(alert){
        showAlert(msgs, alert);
      });

      if(tip){
        showTip(msgs, tip);
      }
    }, 500);

  }catch(e){
    // Silent — kein Fehler wenn Endpoint nicht erreichbar
  }
}

/* ── Alert in Bubble anzeigen ──────────────────────── */
function showAlert(msgs, alert){
  var div = document.createElement('div');
  div.className = 'ba-msg ba-msg-ai ba-perf-alert ba-perf-' + (alert.type || 'info');

  var icon = alert.icon || (alert.type === 'warning' ? '\u26a0\ufe0f' : '\ud83d\udca1');
  var actionBtn = '';

  if(alert.action && alert.target){
    actionBtn = '<div class="ba-action-chips ba-perf-chips">' +
      '<button class="ba-action-chip ba-achip-fu ba-perf-action" ' +
        'data-action="' + esc(alert.action) + '" ' +
        'data-target="' + esc(alert.target) + '">' +
        icon + ' Jetzt verbessern</button>' +
      '</div>';
  }

  div.innerHTML =
    '<div class="ba-perf-head">' + icon + ' ' + esc(alert.title || '') + '</div>' +
    '<div class="ba-perf-body">' + esc(alert.message || '') + '</div>' +
    actionBtn;

  msgs.appendChild(div);
  BubbleAgent._scrollToBottom(msgs);

  // Click-Handler fuer Action-Button
  var btn = div.querySelector('.ba-perf-action');
  if(btn){
    btn.addEventListener('click', function(){
      var target = this.getAttribute('data-target');
      if(target && BubbleAgent.send){
        BubbleAgent.send(target);
      }
      this.textContent = '\u2713 Gesendet';
      this.disabled = true;
    });
  }
}

/* ── Tipp in Bubble anzeigen ───────────────────────── */
function showTip(msgs, tip){
  var div = document.createElement('div');
  div.className = 'ba-msg ba-msg-ai ba-perf-tip';

  var icon = tip.icon || '\ud83d\udca1';
  var actionBtn = '';

  if(tip.action && tip.target){
    actionBtn = '<div class="ba-action-chips ba-perf-chips">' +
      '<button class="ba-action-chip ba-achip-fu ba-perf-action" ' +
        'data-action="' + esc(tip.action) + '" ' +
        'data-target="' + esc(tip.target) + '">' +
        icon + ' Umsetzen</button>' +
      '</div>';
  }

  div.innerHTML =
    '<div class="ba-perf-head">' + icon + ' Datenbasierter Tipp</div>' +
    '<div class="ba-perf-body">' + esc(tip.message || '') + '</div>' +
    actionBtn;

  msgs.appendChild(div);
  BubbleAgent._scrollToBottom(msgs);

  var btn = div.querySelector('.ba-perf-action');
  if(btn){
    btn.addEventListener('click', function(){
      var target = this.getAttribute('data-target');
      if(target && BubbleAgent.send) BubbleAgent.send(target);
      this.textContent = '\u2713 Gesendet';
      this.disabled = true;
    });
  }
}

/* ── Badge an Bubble-Button zeigen ─────────────────── */
function showBadge(count){
  if(count < 1) return;
  var bubble = document.querySelector('#gl-agent-bubble, .ba-bubble-btn, .gl-bubble-trigger');
  if(!bubble) return;

  var existing = bubble.querySelector('.ba-perf-badge');
  if(existing) existing.remove();

  var badge = document.createElement('span');
  badge.className = 'ba-perf-badge';
  badge.textContent = count;
  bubble.style.position = 'relative';
  bubble.appendChild(badge);

  // Badge entfernen nach Klick
  bubble.addEventListener('click', function(){
    var b = bubble.querySelector('.ba-perf-badge');
    if(b) b.remove();
  }, {once: true});
}

/* ── Helpers ───────────────────────────────────────── */
function esc(s){
  var d = document.createElement('div');
  d.textContent = s;
  return d.innerHTML;
}

/* ── Router-Hook ───────────────────────────────────── */
if(typeof Router !== 'undefined'){
  var _origResolve = Router.resolve;
  if(_origResolve && !Router._perfAlertPatched){
    Router._perfAlertPatched = true;
    var _realResolve = _origResolve;
    Router.resolve = async function(){
      var result = await _realResolve.call(this);
      onRouteChange();
      return result;
    };
  }
}

// Initial check
setTimeout(onRouteChange, 3000);

/* ── CSS ───────────────────────────────────────────── */
var css = document.createElement('style');
css.id = 'ba-perf-alerts-css';
css.textContent = [
  '.ba-perf-alert{border-left:3px solid rgba(251,191,36,.6)!important;animation:ba-perf-in .4s ease}',
  '.ba-perf-warning{border-left-color:rgba(239,68,68,.6)!important}',
  '.ba-perf-tip{border-left:3px solid rgba(16,185,129,.5)!important;animation:ba-perf-in .4s ease}',
  '.ba-perf-head{font-size:12px;font-weight:700;margin-bottom:4px}',
  '.dark .ba-perf-head{color:rgba(251,191,36,.9)}',
  'body:not(.dark) .ba-perf-head{color:#b45309}',
  '.ba-perf-tip .ba-perf-head{color:rgba(16,185,129,.9)!important}',
  '.ba-perf-body{font-size:13px;line-height:1.4}',
  '.ba-perf-chips{margin-top:8px}',
  '.ba-perf-action{background:linear-gradient(135deg,#f59e0b,#d97706)!important;color:#fff!important;font-weight:600!important}',
  '.ba-perf-tip .ba-perf-action{background:linear-gradient(135deg,#10b981,#059669)!important}',
  '.ba-perf-badge{position:absolute;top:-4px;right:-4px;width:18px;height:18px;border-radius:50%;background:#ef4444;color:#fff;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center;animation:ba-badge-pop .3s ease;z-index:10}',
  '@keyframes ba-perf-in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}',
  '@keyframes ba-badge-pop{from{transform:scale(0)}to{transform:scale(1)}}',
].join('\n');
if(document.getElementById('ba-perf-alerts-css')) document.getElementById('ba-perf-alerts-css').remove();
document.head.appendChild(css);

console.log('[Perf] Performance Alerts v1.0 geladen');
})();
