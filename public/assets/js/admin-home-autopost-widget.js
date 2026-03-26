/**
 * admin-home-autopost-widget.js v1.0
 * AutoPost Status-Widget auf Admin-Home + Engagement-Analyse
 */
(function(){
'use strict';

function inject(){
 if(location.pathname !== '/admin/home') return;
 if(document.getElementById('ap-home-widget')) return;
 var wrap = document.getElementById('ah-wrap');
 if(!wrap) return;

 var w = document.createElement('div');
 w.id = 'ap-home-widget';
 w.style.cssText = 'margin:16px 0;';
 w.innerHTML = '<div style="background:linear-gradient(135deg,rgba(0,168,132,.06),rgba(59,130,246,.06));border:1px solid rgba(0,168,132,.2);border-radius:14px;padding:16px;cursor:pointer" id="ap-widget-card">'+
  '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">'+
   '<div style="display:flex;align-items:center;gap:8px"><span style="font-size:20px">&#129302;</span><strong style="font-size:14px">Community AutoPost</strong></div>'+
   '<span id="ap-w-status" style="font-size:12px;padding:2px 8px;border-radius:8px;background:#ccc;color:#fff">...</span>'+
  '</div>'+
  '<div id="ap-w-body" style="font-size:13px;color:var(--text-muted)">Lade...</div>'+
  '<div id="ap-w-analytics" style="margin-top:10px;display:none"></div>'+
  '<div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap">'+
   '<button class="btn btn-primary btn-sm" id="ap-w-test" style="font-size:12px;padding:4px 12px;border-radius:8px">Jetzt posten</button>'+
   '<button class="btn btn-ghost btn-sm" id="ap-w-settings" style="font-size:12px;padding:4px 12px">Einstellungen</button>'+
  '</div>'+
 '</div>';

 // Nach dem Chat-Bereich einfuegen
 var msgs = document.getElementById('ah-msgs');
 if(msgs && msgs.parentElement) {
  msgs.parentElement.insertBefore(w, msgs);
 } else {
  wrap.insertBefore(w, wrap.firstChild);
 }

 loadWidget();
 document.getElementById('ap-w-settings')?.addEventListener('click', function(){ Router.navigate('/admin/community-autopost'); });
 document.getElementById('ap-w-test')?.addEventListener('click', testPost);
 document.getElementById('ap-widget-card')?.addEventListener('click', function(e){
  if(e.target.closest('button')) return;
  var a = document.getElementById('ap-w-analytics');
  if(a) a.style.display = a.style.display === 'none' ? 'block' : 'none';
 });
}

async function loadWidget(){
 try {
  var cfg = await API.get('/admin/community-autopost/config');
  var c = cfg?.config || {};
  var status = document.getElementById('ap-w-status');
  var body = document.getElementById('ap-w-body');
  if(!status || !body) return;

  if(c.autopost_enabled){
   status.textContent = 'Aktiv';
   status.style.background = '#00a884';
   var dayMap = {1:'Mo',2:'Di',3:'Mi',4:'Do',5:'Fr',6:'Sa',7:'So'};
   var days = (c.autopost_days||'').split(',').map(function(d){return dayMap[d]||d;}).join(', ');
   body.innerHTML = c.autopost_frequency + 'x/Woche &middot; ' + days + ' um ' + (c.autopost_time||'09:00') + ' Uhr' +
    (c.autopost_last_run ? '<br>Letzter Post: ' + H.ago(c.autopost_last_run) : '<br>Noch kein AutoPost');
  } else {
   status.textContent = 'Inaktiv';
   status.style.background = '#9ca3af';
   body.innerHTML = 'AutoPost ist deaktiviert. <a href="/admin/community-autopost" data-link style="color:var(--primary)">Jetzt einrichten</a>';
   document.getElementById('ap-w-test').style.display = 'none';
  }

  // Analytics laden
  var analytics = await API.get('/admin/community-autopost/analytics');
  if(analytics && analytics.total > 0){
   var a = document.getElementById('ap-w-analytics');
   if(!a) return;
   var trendColor = analytics.trend.includes('steigend') ? '#22c55e' : analytics.trend.includes('fallend') ? '#ef4444' : '#9ca3af';
   a.innerHTML = '<div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:8px">'+
    '<div style="text-align:center;flex:1;min-width:60px"><div style="font-size:18px;font-weight:700">'+analytics.avg_reactions+'</div><div style="font-size:10px;opacity:.6">Reaktionen/Post</div></div>'+
    '<div style="text-align:center;flex:1;min-width:60px"><div style="font-size:18px;font-weight:700">'+analytics.avg_comments+'</div><div style="font-size:10px;opacity:.6">Kommentare/Post</div></div>'+
    '<div style="text-align:center;flex:1;min-width:60px"><div style="font-size:18px;font-weight:700;color:'+trendColor+'">'+H.esc(analytics.trend)+'</div><div style="font-size:10px;opacity:.6">Trend</div></div>'+
   '</div>'+
   (analytics.recommendations?.length ? '<div style="font-size:12px;padding:8px 10px;background:rgba(59,130,246,.06);border-radius:8px;line-height:1.5">' +
    analytics.recommendations.map(function(r){return '&#128161; '+H.esc(r);}).join('<br>') + '</div>' : '');
  }
 } catch(e){}
}

async function testPost(){
 var btn = document.getElementById('ap-w-test');
 if(!btn) return;
 btn.disabled = true; btn.textContent = 'KI generiert...';
 var res = await API.post('/admin/community-autopost/test-now');
 btn.disabled = false; btn.textContent = 'Jetzt posten';
 if(res?.content){
  Toast.success('KI-Post ver\u00f6ffentlicht!');
  loadWidget();
 }
}

// Inject bei Route-Wechsel + DOM-Mutation
var _lastP = '';
setInterval(function(){
 if(location.pathname === _lastP) return;
 _lastP = location.pathname;
 if(_lastP === '/admin/home') setTimeout(inject, 500);
},300);

var _obs = new MutationObserver(function(){
 if(location.pathname !== '/admin/home') return;
 if(document.getElementById('ap-home-widget')) return;
 if(document.getElementById('ah-wrap')) inject();
});
_obs.observe(document.body, {childList:true, subtree:true});

})();
