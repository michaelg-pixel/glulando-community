/**
 * glulando — Member Profile Tabs Patch v1.0
 *
 * /profile hat 4 lange Sektionen: Profil + Passwort + Push + Datenschutz.
 * Das ist auf Mobile zu lang → User kann nicht sauber navigieren.
 *
 * Dieses Patch baut eine Tab-Bar am Top der Seite. Klick auf Tab versteckt
 * alle anderen Karten und zeigt nur die ausgewählte → kurze Sektion,
 * Mobile-friendly, kein "Verlieren" in der Liste.
 *
 * Push-Card wird asynchron von member-push-settings.js eingefügt (setTimeout 800ms)
 * → wir beobachten via MutationObserver und ordnen sie dynamisch zu.
 */
(function(){
'use strict';

var TABS = [
  { id: 'profile',  icon: '\uD83D\uDC64', label: 'Profil',         match: ['Mein Profil'] },
  { id: 'security', icon: '\uD83D\uDD12', label: 'Sicherheit',     match: ['Passwort'] },
  { id: 'notif',    icon: '\uD83D\uDD14', label: 'Benachrichtigungen', match: ['Push-Benachrichtigungen'] },
  { id: 'privacy',  icon: '\uD83D\uDEE1\uFE0F', label: 'Datenschutz', match: ['Datenschutz'] }
];

var STATE_KEY = 'gl_profile_tab';

function isProfilePage(){ return location.pathname === '/profile'; }

function addStyles(){
  if(document.getElementById('mpt-style')) return;
  var s = document.createElement('style');
  s.id = 'mpt-style';
  s.textContent =
    '#mpt-tabs{display:flex;gap:4px;overflow-x:auto;-webkit-overflow-scrolling:touch;'+
      'padding:6px;margin:0 0 16px;background:var(--bg-secondary,#f1f5f9);border-radius:12px;'+
      'scrollbar-width:none;}'+
    '#mpt-tabs::-webkit-scrollbar{display:none;}'+
    '.dark #mpt-tabs{background:rgba(255,255,255,.05);}'+
    '.mpt-tab{flex:1;min-width:max-content;padding:10px 14px;border-radius:9px;'+
      'background:transparent;border:none;cursor:pointer;font-size:14px;font-weight:600;'+
      'color:var(--text-muted,#64748b);white-space:nowrap;transition:all .15s;'+
      'display:flex;align-items:center;justify-content:center;gap:6px;font-family:inherit;}'+
    '.mpt-tab:hover{background:rgba(0,0,0,.04);color:var(--text,#1e293b);}'+
    '.dark .mpt-tab:hover{background:rgba(255,255,255,.06);color:#e2e8f0;}'+
    '.mpt-tab.active{background:var(--primary,#3b82f6);color:#fff;box-shadow:0 1px 3px rgba(0,0,0,.1);}'+
    '.mpt-tab.active:hover{background:var(--primary,#3b82f6);color:#fff;}'+
    '.mpt-tab-icon{font-size:16px;line-height:1;}'+
    '@media(max-width:520px){.mpt-tab{padding:9px 12px;font-size:13px;}'+
      '.mpt-tab-label{display:none;}.mpt-tab.active .mpt-tab-label{display:inline;}}'+
    '.mpt-hidden{display:none !important;}';
  document.head.appendChild(s);
}

function findContainer(){
  // Finde den .page-content der die Karten enthält
  return document.getElementById('page-content') || document.querySelector('.page-content');
}

function categorizeCard(card){
  var txt = (card.textContent || '').slice(0, 200);
  // ID-basierte Matches (zuverlässiger)
  if(card.id === 'push-settings-card') return 'notif';
  // Heading-basierte Matches
  for(var i = 0; i < TABS.length; i++){
    var t = TABS[i];
    for(var j = 0; j < t.match.length; j++){
      if(txt.indexOf(t.match[j]) >= 0) return t.id;
    }
  }
  return null;
}

function collectCards(){
  var container = findContainer();
  if(!container) return [];
  // Alle direkten .card Kinder + Karten in der page (außer Modal-Overlays)
  var cards = container.querySelectorAll('.card');
  return Array.prototype.filter.call(cards, function(c){
    // Modals/Overlays ausschließen
    if(c.closest('.mp-overlay, .mpd-overlay')) return false;
    return true;
  });
}

function getActiveTab(){
  return sessionStorage.getItem(STATE_KEY) || 'profile';
}

function setActiveTab(id){
  sessionStorage.setItem(STATE_KEY, id);
  applyVisibility();
}

function applyVisibility(){
  var active = getActiveTab();
  var cards = collectCards();
  cards.forEach(function(c){
    var cat = categorizeCard(c);
    if(!cat) return; // unbekannte Karten unverändert lassen
    if(cat === active) c.classList.remove('mpt-hidden');
    else c.classList.add('mpt-hidden');
  });
  // Tab-Buttons aktiv markieren
  var tabs = document.querySelectorAll('.mpt-tab');
  tabs.forEach(function(b){
    if(b.dataset.tab === active) b.classList.add('active');
    else b.classList.remove('active');
  });
}

function buildTabBar(){
  if(document.getElementById('mpt-tabs')) return;
  var container = findContainer();
  if(!container) return;
  // Tab-Bar nach dem h1.page-title einfügen (oder am Top)
  var pageTitle = container.querySelector('h1.page-title');
  var bar = document.createElement('div');
  bar.id = 'mpt-tabs';
  bar.setAttribute('role', 'tablist');
  bar.innerHTML = TABS.map(function(t){
    return '<button class="mpt-tab" data-tab="'+t.id+'" role="tab" aria-label="'+t.label+'">'+
      '<span class="mpt-tab-icon">'+t.icon+'</span>'+
      '<span class="mpt-tab-label">'+t.label+'</span>'+
    '</button>';
  }).join('');
  if(pageTitle && pageTitle.nextSibling){
    pageTitle.parentNode.insertBefore(bar, pageTitle.nextSibling);
  } else {
    container.insertBefore(bar, container.firstChild);
  }
  // Click-Handler
  bar.addEventListener('click', function(e){
    var btn = e.target.closest('.mpt-tab');
    if(!btn) return;
    setActiveTab(btn.dataset.tab);
    // Smooth scroll to top of content
    var c = findContainer();
    if(c){ try { c.scrollTo({top:0,behavior:'smooth'}); } catch(_){ c.scrollTop = 0; } }
    window.scrollTo({top:0,behavior:'smooth'});
  });
}

function applyAll(){
  if(!isProfilePage()) return;
  if(!findContainer()) return;
  addStyles();
  buildTabBar();
  applyVisibility();
}

function cleanup(){
  var bar = document.getElementById('mpt-tabs');
  if(bar) bar.remove();
  // Alle versteckten Karten wieder zeigen
  document.querySelectorAll('.mpt-hidden').forEach(function(c){
    c.classList.remove('mpt-hidden');
  });
}

// Polling — beobachtet Route-Wechsel + async injizierte Push-Card
setInterval(function(){
  if(isProfilePage()){
    applyAll();
  } else {
    // Andere Seite → Tabs entfernen, Hidden-Klassen aufräumen
    if(document.getElementById('mpt-tabs')) cleanup();
  }
}, 600);

// Initial
if(document.readyState === 'loading'){
  document.addEventListener('DOMContentLoaded', function(){ setTimeout(applyAll, 400); });
} else {
  setTimeout(applyAll, 400);
}
})();
