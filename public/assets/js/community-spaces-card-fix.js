/**
 * community-spaces-card-fix.js v1.0
 * Fix für Channels-Liste im WA-Dashboard ohne Layout-Umbau:
 *  - Lucide-Icon-Namen ('users','calendar','robot') -> echte SVGs
 *  - Karten-Meta: Member-Count, Post-Count, Beschreibung
 *  - Lock-Badge bei nicht zugänglichen Spaces
 *  - Bessere Empty-State
 *  - Mobile-Strip Icons werden mitgefixt
 * Non-invasiv: arbeitet via MutationObserver, kein Eingriff in Original-Render.
 */
(function(){
'use strict';
if(typeof API === 'undefined') return;

var SA = 'width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';

var ICONS = {
 'users':'<svg '+SA+'><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
 'user-plus':'<svg '+SA+'><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>',
 'calendar':'<svg '+SA+'><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
 'megaphone':'<svg '+SA+'><path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>',
 'message-circle':'<svg '+SA+'><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>',
 'help-circle':'<svg '+SA+'><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
 'trophy':'<svg '+SA+'><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg>',
 'bot':'<svg '+SA+'><path d="M12 8V4H8"/><rect width="16" height="12" x="4" y="8" rx="2"/><path d="M2 14h2"/><path d="M20 14h2"/><path d="M15 13v2"/><path d="M9 13v2"/></svg>',
 'sparkles':'<svg '+SA+'><path d="M12 3l1.9 5.8a2 2 0 0 0 1.3 1.3L21 12l-5.8 1.9a2 2 0 0 0-1.3 1.3L12 21l-1.9-5.8a2 2 0 0 0-1.3-1.3L3 12l5.8-1.9a2 2 0 0 0 1.3-1.3L12 3z"/></svg>',
 'book-marked':'<svg '+SA+'><path d="M19 21l-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>',
 'star':'<svg '+SA+'><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
 'flame':'<svg '+SA+'><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/></svg>',
 'heart':'<svg '+SA+'><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>',
 'graduation-cap':'<svg '+SA+'><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>',
 'image':'<svg '+SA+'><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
 'shopping-bag':'<svg '+SA+'><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>',
 'bar-chart':'<svg '+SA+'><line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/></svg>'
};
ICONS['robot'] = ICONS['bot']; /* alias */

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

function renderSpaceIcon(space){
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

window.GlSpaceIcon = { render: renderSpaceIcon, has: function(k){ return !!ICONS[k]; } };

/* ── Cache ───────────────────────────────────────────── */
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

/* ── Channels-Liste enhancen ─────────────────────────── */
function isChannelsActive(){
 return !!document.querySelector('.wa-rb[data-s="channels"].active');
}

function enhanceItem(el, space){
 if(!space || el.dataset.glFixed === '1') return;
 el.dataset.glFixed = '1';

 var av = el.querySelector('.wa-it-av');
 if(av){
  av.innerHTML = renderSpaceIcon(space);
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
  var nameEl = el.querySelector('.wa-it-name');
  if(nameEl && !nameEl.querySelector('.gl-lock')){
   var lock = document.createElement('span');
   lock.className = 'gl-lock';
   lock.style.cssText = 'display:inline-block;font-size:10px;background:#f0f2f5;color:#54656f;padding:1px 6px;border-radius:8px;margin-left:6px;vertical-align:middle';
   lock.textContent = '\uD83D\uDD12';
   nameEl.appendChild(lock);
  }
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

function enhanceEmpty(){
 if(!isChannelsActive()) return;
 var box = document.getElementById('wa-items');
 if(!box) return;
 var empty = box.querySelector('.wa-empty');
 if(!empty || empty.dataset.glFixed === '1') return;
 if(!/Keine Kan/i.test(empty.textContent || '')) return;
 empty.dataset.glFixed = '1';
 empty.innerHTML = '<div style="padding:32px 16px;text-align:center;color:#8696a0">'
  +'<div style="font-size:36px;margin-bottom:8px;opacity:.5">\uD83D\uDCAC</div>'
  +'<div style="font-weight:600;font-size:14px;color:#3b4a54;margin-bottom:4px">Noch keine Kan\u00E4le</div>'
  +'<div style="font-size:12px">Hier erscheinen Themenkan\u00E4le deiner Community</div>'
  +'</div>';
}

/* ── Mobile-Strip Icons fixen ────────────────────────── */
function enhanceMobileStrip(){
 var strip = document.getElementById('wa-spaces-strip');
 if(!strip) return;
 var items = strip.querySelectorAll('.wa-strip-it[data-sid]');
 if(!items.length) return;
 var list = _cache || window._waSpacesCache || [];
 if(!list.length) return;
 items.forEach(function(el){
  if(el.dataset.glFixed === '1') return;
  var sid = el.dataset.sid;
  var sp = list.find(function(s){ return ''+s.id === sid; });
  if(!sp) return;
  var av = el.querySelector('.wa-strip-av');
  if(!av) return;
  if(!sp.image_url && isLucideName(sp.icon) && ICONS[sp.icon]){
   var col = sp.color || '#6366F1';
   av.innerHTML = '<span style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;color:'+col+'">'+ICONS[sp.icon]+'</span>';
   el.dataset.glFixed = '1';
  }
 });
}

/* ── Observer + Boot ─────────────────────────────────── */
var _t;
function schedule(){
 if(_t) clearTimeout(_t);
 _t = setTimeout(function(){
  enhanceEmpty();
  enhanceList();
  enhanceMobileStrip();
 }, 80);
}

var obs = new MutationObserver(schedule);
obs.observe(document.body, {childList:true, subtree:true});

window.refreshGlSpaces = function(){ _lastFetch = 0; schedule(); };

})();
