/**
 * community-spaces-card-fix.js v1.1
 * v1.1: Populiert globale Icons-Map damit community-spaces-sidebar-icons.js
 *       Lucide-Namen ('users','calendar','dollar','comment'...) korrekt rendert.
 *       Plus DOM-Enhancement fuer .wa-it Channels-Liste (Defense in Depth).
 * v1.0: DOM-Observer fuer .wa-it Items
 *
 * Non-invasiv: kein Eingriff in Original-Files.
 */
(function(){
'use strict';

var SA = 'width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';

/* ── Lucide-Icon Map (kompakt) ──────────────────────────── */
var ICONS = {
 'users':'<svg '+SA+'><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
 'user':'<svg '+SA+'><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
 'user-plus':'<svg '+SA+'><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>',
 'calendar':'<svg '+SA+'><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
 'megaphone':'<svg '+SA+'><path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>',
 'message-circle':'<svg '+SA+'><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>',
 'message-square':'<svg '+SA+'><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
 'comment':'<svg '+SA+'><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
 'comments':'<svg '+SA+'><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>',
 'help-circle':'<svg '+SA+'><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
 'trophy':'<svg '+SA+'><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg>',
 'bot':'<svg '+SA+'><path d="M12 8V4H8"/><rect width="16" height="12" x="4" y="8" rx="2"/><path d="M2 14h2"/><path d="M20 14h2"/><path d="M15 13v2"/><path d="M9 13v2"/></svg>',
 'sparkles':'<svg '+SA+'><path d="M12 3l1.9 5.8a2 2 0 0 0 1.3 1.3L21 12l-5.8 1.9a2 2 0 0 0-1.3 1.3L12 21l-1.9-5.8a2 2 0 0 0-1.3-1.3L3 12l5.8-1.9a2 2 0 0 0 1.3-1.3L12 3z"/></svg>',
 'book-marked':'<svg '+SA+'><path d="M19 21l-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>',
 'book':'<svg '+SA+'><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
 'star':'<svg '+SA+'><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
 'flame':'<svg '+SA+'><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/></svg>',
 'heart':'<svg '+SA+'><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>',
 'graduation-cap':'<svg '+SA+'><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>',
 'image':'<svg '+SA+'><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
 'shopping-bag':'<svg '+SA+'><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>',
 'bar-chart':'<svg '+SA+'><line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/></svg>',
 'dollar':'<svg '+SA+'><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
 'dollar-sign':'<svg '+SA+'><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
 'gift':'<svg '+SA+'><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>',
 'target':'<svg '+SA+'><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>',
 'zap':'<svg '+SA+'><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
 'rocket':'<svg '+SA+'><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="M12 15l-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/></svg>',
 'lightbulb':'<svg '+SA+'><path d="M9 18h6"/><path d="M10 22h4"/><path d="M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"/></svg>',
 'check-circle':'<svg '+SA+'><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
 'home':'<svg '+SA+'><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>',
 'folder':'<svg '+SA+'><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>',
 'video':'<svg '+SA+'><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg>'
};
ICONS['robot'] = ICONS['bot'];
ICONS['chat'] = ICONS['message-circle'];
ICONS['euro'] = ICONS['dollar'];

/* ── Globale Icons-Map befuellen (zentraler Fix) ────────── */
window.Icons = window.Icons || {};
Object.keys(ICONS).forEach(function(k){
 if(!window.Icons[k]) window.Icons[k] = ICONS[k];
});

/* Bestehende Renderer triggern damit sie neu zeichnen */
function triggerExistingRenderers(){
 try{ if(typeof window.refreshSpacesSidebarIcons === 'function') window.refreshSpacesSidebarIcons(); }catch(e){}
 try{ if(typeof window.refreshSpacesStrip === 'function') window.refreshSpacesStrip(); }catch(e){}
}

if(document.readyState === 'loading'){
 document.addEventListener('DOMContentLoaded', triggerExistingRenderers);
} else {
 setTimeout(triggerExistingRenderers, 100);
}

/* ── Optionale DOM-Aufwertung fuer .wa-it Channels-Liste ─ */
function isLucideName(s){ return typeof s==='string' && /^[a-z][a-z0-9\-]*$/.test(s); }

function escAttr(s){
 return String(s||'').replace(/[&<>"']/g, function(c){
  return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
 });
}

function decodeFallback(raw){
 var d=document.createElement('div');
 d.innerHTML=String(raw||'&#128172;');
 return d.textContent || '\uD83D\uDCAC';
}

window.GlSpaceIcon = {
 render: function(space){
  if(!space) return decodeFallback(null);
  if(space.image_url){
   return '<img src="'+escAttr(space.image_url)+'" alt="" style="width:100%;height:100%;border-radius:12px;object-fit:cover">';
  }
  var col = space.color || '#6366F1';
  if(isLucideName(space.icon) && ICONS[space.icon]){
   return '<span style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;color:'+col+'">'+ICONS[space.icon]+'</span>';
  }
  return '<span style="font-size:22px">'+decodeFallback(space.icon)+'</span>';
 }
};

if(typeof API === 'undefined') return;

var _cache = null, _fetching = false, _lastFetch = 0;
var TTL = 30000;

async function getSpaces(force){
 var now = Date.now();
 if(!force && _cache && now - _lastFetch < TTL) return _cache;
 if(_fetching) return _cache || [];
 _fetching = true;
 try{
  var r = await API.get('/spaces');
  _cache = (r && r.spaces) ? r.spaces : (Array.isArray(r) ? r : []);
  _lastFetch = now;
  window._waSpacesCache = _cache;
 }catch(e){ _cache = _cache || []; }
 _fetching = false;
 return _cache;
}

function isChannelsActive(){
 return !!document.querySelector('.wa-rb[data-s="channels"].active');
}

function enhanceItem(el, space){
 if(!space || el.dataset.glFixed === '1') return;
 el.dataset.glFixed = '1';
 var av = el.querySelector('.wa-it-av');
 if(av){
  av.innerHTML = window.GlSpaceIcon.render(space);
  av.style.background = (space.color || '#6366F1') + '14';
  av.style.borderRadius = '12px';
 }
 var msg = el.querySelector('.wa-it-msg');
 if(msg){
  var bits = [];
  if(space.member_count) bits.push(space.member_count + ' Mitgl.');
  if(space.post_count) bits.push(space.post_count + ' Posts');
  var meta = bits.join(' \u00B7 ');
  if(space.description){
   var d = space.description.length > 38 ? space.description.substring(0,38)+'\u2026' : space.description;
   msg.innerHTML = '<span>'+escAttr(d)+'</span>'+(meta?'<div style="font-size:11px;opacity:.65;margin-top:2px">'+meta+'</div>':'');
  } else if(meta){
   msg.textContent = meta;
  } else {
   msg.innerHTML = '<span style="opacity:.55">Noch keine Beitr\u00E4ge</span>';
  }
 }
 if(!space.has_access && space.access_type !== 'free' && space.access_type){
  el.style.opacity = '.65';
 }
}

async function enhanceList(){
 if(!isChannelsActive()) return;
 var box = document.getElementById('wa-items');
 if(!box) return;
 var items = box.querySelectorAll('.wa-it[data-id^="sp-"]');
 if(!items.length) return;
 var spaces = await getSpaces(false);
 if(!spaces.length) return;
 var byId = {};
 spaces.forEach(function(s){ byId['sp-'+s.id] = s; });
 items.forEach(function(el){ var sp = byId[el.dataset.id]; if(sp) enhanceItem(el, sp); });
}

var _t;
function schedule(){
 if(_t) clearTimeout(_t);
 _t = setTimeout(enhanceList, 80);
}

var obs = new MutationObserver(schedule);
obs.observe(document.body, {childList:true, subtree:true});

window.refreshGlSpaces = function(){ _lastFetch = 0; schedule(); triggerExistingRenderers(); };

})();
