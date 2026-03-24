/**
 * bubble-va-context.js v1.0
 * Universal page awareness — KI Bubble weiss auf JEDER Seite was los ist.
 * Erweitert Admin-Bubble (BubbleAgent) und Member-Bubble (AgentBubble).
 * Liefert: Deep-Scan, kontextuelle Chips, proaktive VA-Vorschlaege.
 */
(function(){
'use strict';

/* ── Route-Map: Was kann die KI auf welcher Seite? ── */
var VA_PAGES = {
  /* ─── MEMBER ─── */
  '/dashboard':       { role:'member', icon:'&#127968;', label:'Dashboard',
    scan: scanDashboard, chips: [
      {l:'&#128200; Fortschritt',m:'Zeig mir meinen Gesamtfortschritt und was ich als naechstes machen sollte'},
      {l:'&#128170; Motivier mich',m:'Gib mir einen Motivations-Boost basierend auf meinem aktuellen Stand'},
    ], canDo:['navigate','suggest_course'] },
  '/courses':         { role:'member', icon:'&#128218;', label:'Kurse',
    scan: scanCourseList, chips: [
      {l:'&#127919; Empfehlung',m:'Welchen Kurs sollte ich als naechstes machen?'},
      {l:'&#128203; Zusammenfassung',m:'Fasse meinen bisherigen Kursfortschritt zusammen'},
    ], canDo:['navigate','enroll'] },
  '/courses/':        { role:'member', icon:'&#128218;', label:'Kurs-Lektion',
    scan: scanCourseLesson, chips: [
      {l:'&#10067; Erklaere das',m:'Erklaere mir den aktuellen Lektions-Inhalt einfach und verstaendlich'},
      {l:'&#128221; Aufgabe',m:'Gib mir eine praktische Uebungsaufgabe zu dieser Lektion'},
      {l:'&#128203; Zusammenfassung',m:'Fasse diese Lektion kurz zusammen'},
    ], canDo:['summarize','quiz','note'] },
  '/feed':            { role:'member', icon:'&#128101;', label:'Community',
    scan: scanFeed, chips: [
      {l:'&#9997;&#65039; Post schreiben',m:'Hilf mir einen Community-Post zu schreiben'},
      {l:'&#128172; Kommentar',m:'Schreib einen hilfreichen Kommentar zum letzten Beitrag'},
    ], canDo:['create_post','create_comment','improve_text'] },
  '/webinars':        { role:'member', icon:'&#127909;', label:'Webinare',
    scan: scanGeneric, chips: [
      {l:'&#128197; Naechstes Webinar',m:'Wann ist das naechste Webinar und worum geht es?'},
    ], canDo:['navigate'] },
  '/credits':         { role:'member', icon:'&#128142;', label:'Credits',
    scan: scanCredits, chips: [
      {l:'&#129518; Was kann ich?',m:'Was kann ich alles mit meinen Credits machen? Zeig mir die besten Optionen.'},
    ], canDo:[] },
  '/affiliate':       { role:'member', icon:'&#129309;', label:'Affiliate',
    scan: scanGeneric, chips: [
      {l:'&#128279; Link teilen',m:'Wie kann ich meinen Affiliate-Link am besten teilen?'},
    ], canDo:['copy_link'] },
  '/p/':              { role:'member', icon:'&#128196;', label:'Landing Page',
    scan: scanLandingPage, chips: [
      {l:'&#128270; Seite analysieren',m:'Analysiere diese Landing Page: Texte, CTAs, Struktur. Gib konkrete Verbesserungen.'},
      {l:'&#9997;&#65039; Texte verbessern',m:'Verbessere alle Texte auf dieser Seite fuer mehr Conversions'},
      {l:'&#127919; CTA-Check',m:'Wie stark ist der Call-to-Action? Was fehlt?'},
    ], canDo:['analyze','improve_text'] },

  /* ─── ADMIN ─── */
  '/admin/members':   { role:'admin', icon:'&#128101;', label:'Members',
    scan: scanAdminTable, chips: [
      {l:'&#128308; Churn-Risiken',m:'Welche Nutzer sind churn-gefaehrdet? Nenne konkrete Namen und Inaktivitaetsdauer.'},
      {l:'&#128242; Push senden',m:'Erstelle eine KI-Push-Nachricht fuer inaktive Nutzer.'},
      {l:'&#127942; Top-Members',m:'Wer sind meine aktivsten Nutzer der letzten 7 Tage?'},
    ], canDo:['send_push','export','analyze'] },
  '/admin/analytics': { role:'admin', icon:'&#128200;', label:'Analytics',
    scan: scanAdminAnalytics, chips: [
      {l:'&#128200; Trends',m:'Zeig mir Wachstums-Trends und Vergleich zur Vorwoche mit konkreten Zahlen.'},
      {l:'&#128293; Top-Content',m:'Welcher Content performt am besten? Kurse, Posts, Webinare.'},
      {l:'&#128201; Schwachstellen',m:'Was laeuft schlecht? Wo verliere ich Nutzer?'},
    ], canDo:['analyze','suggest_action'] },
  '/admin/funnels':   { role:'admin', icon:'&#127919;', label:'Funnels',
    scan: scanAdminTable, chips: [
      {l:'&#9888;&#65039; Drop-offs',m:'Wo gehen Leads in meinen Funnels verloren?'},
      {l:'&#129302; Optimieren',m:'Analysiere meinen besten Funnel und gib Optimierungstipps.'},
      {l:'&#10024; Neuer Funnel',m:'Erstelle mir einen neuen Funnel fuer mein Angebot.'},
    ], canDo:['create_funnel','analyze','navigate'] },
  '/admin/courses':   { role:'admin', icon:'&#127979;', label:'Kurse',
    scan: scanAdminTable, chips: [
      {l:'&#128564; Abbrecher',m:'Wer hat aufgehoert Kurse zu belegen? Zeig mir Drop-off-Raten.'},
      {l:'&#11088; Top-Kurse',m:'Welche Kurse werden am haeufigsten abgeschlossen?'},
      {l:'&#10024; Lektion erstellen',m:'Hilf mir eine neue Lektion fuer meinen Kurs zu erstellen.'},
    ], canDo:['create_lesson','analyze'] },
  '/admin/community': { role:'admin', icon:'&#127963;', label:'Community',
    scan: scanAdminTable, chips: [
      {l:'&#128566; Stille Nutzer',m:'Wer hat noch nie gepostet? Wie kann ich sie aktivieren?'},
      {l:'&#9997;&#65039; Post schreiben',m:'Schreibe einen motivierenden Community-Beitrag in meinem Stil.'},
    ], canDo:['create_post','send_push','analyze'] },
  '/admin/landing-pages': { role:'admin', icon:'&#128196;', label:'Landing Pages',
    scan: scanAdminTable, chips: [
      {l:'&#10024; Neue Seite',m:'Erstelle mir eine neue Landing Page fuer mein Angebot.'},
      {l:'&#128200; Conversion-Analyse',m:'Welche Landing Page hat die beste Conversion-Rate?'},
    ], canDo:['create_page','analyze'] },
  '/admin/page-builder/': { role:'admin', icon:'&#128295;', label:'Page Builder',
    scan: scanPageBuilder, chips: [
      {l:'&#128270; Seite analysieren',m:'Analysiere die aktuelle Seite und gib Verbesserungsvorschlaege.'},
      {l:'&#9997;&#65039; Texte optimieren',m:'Optimiere alle Texte auf dieser Seite fuer mehr Conversions.'},
      {l:'&#10024; Sektion einfuegen',m:'Fuege eine passende neue Sektion mit KI-generierten Inhalten ein.'},
    ], canDo:['edit_page','insert_section','improve_text','analyze'] },
  '/admin/branding':  { role:'admin', icon:'&#127912;', label:'Branding',
    scan: scanGeneric, chips: [
      {l:'&#127912; Vorschlaege',m:'Analysiere mein Branding und gib Vorschlaege zur Verbesserung.'},
    ], canDo:['analyze'] },
  '/admin/push':      { role:'admin', icon:'&#128276;', label:'Push',
    scan: scanGeneric, chips: [
      {l:'&#128276; Push erstellen',m:'Erstelle eine effektive Push-Nachricht fuer meine Community.'},
    ], canDo:['create_push'] },
  '/admin/email-templates': { role:'admin', icon:'&#128231;', label:'E-Mails',
    scan: scanGeneric, chips: [
      {l:'&#128231; E-Mail erstellen',m:'Erstelle eine Marketing-E-Mail fuer mein Angebot.'},
    ], canDo:['create_email'] },
};

/* ── Scanner: Liest Seiten-Inhalte aus ─────────────── */
function scanDashboard(){
  var parts = ['=== DASHBOARD ==='];
  el('.stat-value,.dashboard-stat,.gl-stat-number', function(e){ parts.push('STAT: '+e.textContent.trim()); });
  el('.progress-bar,[role="progressbar"]', function(e){ parts.push('FORTSCHRITT: '+(e.getAttribute('aria-valuenow')||e.style.width||'')); });
  el('.dashboard-card h3,.widget-title', function(e){ parts.push('WIDGET: '+e.textContent.trim()); });
  return parts.join('\n');
}
function scanCourseList(){
  var parts = ['=== KURS-UEBERSICHT ==='];
  el('.course-card,.gl-course-item', function(e){
    var t = qs(e,'h3,.course-title')?.textContent?.trim()||'';
    var p = qs(e,'.progress-text,.progress-percent')?.textContent?.trim()||'';
    if(t) parts.push('KURS: '+t+(p?' ('+p+')':''));
  });
  return parts.join('\n');
}
function scanCourseLesson(){
  var parts = ['=== KURS-LEKTION ==='];
  var title = document.querySelector('.gl-lesson-title,.lesson-title,h1')?.textContent?.trim();
  if(title) parts.push('LEKTION: '+title);
  var desc = document.querySelector('.lesson-description,.gl-lesson-content')?.textContent?.trim();
  if(desc) parts.push('INHALT: '+desc.substring(0,800));
  var vid = document.querySelector('video');
  if(vid) parts.push('VIDEO: '+(vid.duration?Math.round(vid.duration/60)+'min':'vorhanden')+', Position: '+Math.round(vid.currentTime||0)+'s');
  el('.quiz-question,.gl-quiz', function(e){ parts.push('QUIZ: '+e.textContent.trim().substring(0,150)); });
  return parts.join('\n');
}
function scanFeed(){
  var parts = ['=== COMMUNITY FEED ==='];
  var posts = document.querySelectorAll('.post-card,.gl-post,.community-post');
  posts.forEach(function(p,i){
    if(i>4) return;
    var author = qs(p,'.post-author,.author-name')?.textContent?.trim()||'';
    var text = qs(p,'.post-text,.post-content,p')?.textContent?.trim()||'';
    var likes = qs(p,'.like-count,.post-likes')?.textContent?.trim()||'0';
    parts.push('POST '+(i+1)+': ['+author+'] '+text.substring(0,120)+' ('+likes+' Likes)');
  });
  parts.push('Gesamt sichtbar: '+posts.length+' Posts');
  return parts.join('\n');
}
function scanCredits(){
  var parts = ['=== CREDITS ==='];
  el('.credit-balance,.balance-value,.gl-credit-amount', function(e){ parts.push('GUTHABEN: '+e.textContent.trim()); });
  el('.credit-package,.package-card', function(e){ parts.push('PAKET: '+e.textContent.trim().substring(0,100)); });
  return parts.join('\n');
}
function scanLandingPage(){
  var parts = ['=== LANDING PAGE ==='];
  el('#lp-wrap section,#lp-body section,.lp-section', function(sec,i){
    parts.push('--- Sektion '+(i+1)+' ---');
    el.call(sec,'h1,h2,h3,h4', function(h){ parts.push(h.tagName+': '+h.textContent.trim().substring(0,150)); });
    el.call(sec,'p,li,.text-block', function(t){
      var txt = t.textContent.trim();
      if(txt.length>10) parts.push('TEXT: '+txt.substring(0,200));
    });
    el.call(sec,'a.btn,button,.cta-button,[class*="cta"]', function(b){
      var txt = b.textContent.trim();
      if(txt.length>1&&txt.length<80) parts.push('CTA: '+txt);
    });
  });
  return parts.join('\n').substring(0,3000);
}
function scanPageBuilder(){
  if(typeof LPBuilder!=='undefined'&&LPBuilder.getData){
    var d=LPBuilder.getData(); if(!d?.sections) return scanGeneric();
    var parts=['=== PAGE BUILDER ===','Sektionen: '+d.sections.length];
    d.sections.forEach(function(sec,i){
      parts.push('--- Sektion '+(i+1)+' ---');
      (sec.columns||[]).forEach(function(col){
        (col.elements||[]).forEach(function(el){
          var c=el.content||{};
          var v=c.text||c.html||c.quote||'';
          if(v) parts.push('['+el.id+'] '+el.type+': '+v.substring(0,120));
        });
      });
    });
    return parts.join('\n').substring(0,3000);
  }
  return scanGeneric();
}
function scanAdminTable(){
  var parts=['=== '+document.title+' ==='];
  el('table thead th,.table-header,.gl-table th', function(h){ parts.push('SPALTE: '+h.textContent.trim()); });
  var rows=document.querySelectorAll('table tbody tr,.gl-table-row');
  parts.push('Zeilen sichtbar: '+rows.length);
  rows.forEach(function(r,i){
    if(i>5) return;
    var cells=[]; r.querySelectorAll('td').forEach(function(c){ var t=c.textContent.trim(); if(t) cells.push(t.substring(0,50)); });
    if(cells.length) parts.push('ROW: '+cells.join(' | '));
  });
  return parts.join('\n');
}
function scanAdminAnalytics(){
  var parts=['=== ANALYTICS ==='];
  el('.stat-card,.analytics-stat,.kpi-card', function(c){
    var label=qs(c,'.stat-label,.kpi-label,small,span:first-child')?.textContent?.trim()||'';
    var val=qs(c,'.stat-value,.kpi-value,strong,.number')?.textContent?.trim()||'';
    if(val) parts.push(label+': '+val);
  });
  el('canvas[id]', function(c){ parts.push('CHART: '+c.id); });
  return parts.join('\n');
}
function scanGeneric(){
  var parts=['=== '+document.title+' ==='];
  el('h1,h2,h3', function(h){ if(!h.closest('#gl-agent-bubble-wrap,.ba-panel')) parts.push(h.tagName+': '+h.textContent.trim().substring(0,120)); });
  el('.stat-value,.badge,.count', function(s){ parts.push('WERT: '+s.textContent.trim()); });
  return parts.join('\n');
}

/* ── Helpers ───────────────────────────────────────── */
function el(sel,fn){ var scope=this instanceof Element?this:document; scope.querySelectorAll(sel).forEach(fn); }
function qs(parent,sel){ return parent.querySelector(sel); }

/* ── Match: Welcher VA-Eintrag passt zur Route? ───── */
function matchRoute(path){
  if(VA_PAGES[path]) return VA_PAGES[path];
  for(var k in VA_PAGES){ if(k.endsWith('/')&&path.startsWith(k)) return VA_PAGES[k]; }
  return null;
}

/* ── Expose: Globale Funktionen fuer andere Scripts ── */
window.BubbleVA = {
  getContext: function(){
    var path = location.pathname;
    var entry = matchRoute(path);
    if(!entry) return null;
    var content = '';
    try { content = entry.scan ? entry.scan() : scanGeneric(); } catch(e){}
    return { path:path, role:entry.role, icon:entry.icon, label:entry.label,
      content:content, chips:entry.chips||[], canDo:entry.canDo||[] };
  },
  getChips: function(){ var c=this.getContext(); return c?c.chips:[]; },
  canDo: function(action){ var c=this.getContext(); return c?c.canDo.indexOf(action)!==-1:false; },
  getPageContent: function(){ var c=this.getContext(); return c?c.content:''; },
  matchRoute: matchRoute,
  VA_PAGES: VA_PAGES,
};

/* ── Auto-Inject: Chips in bestehende Bubbles ──────── */
var _lastVApath='';
setInterval(function(){
  var path=location.pathname;
  if(path===_lastVApath) return;
  _lastVApath=path;
  var ctx=window.BubbleVA.getContext();
  if(!ctx||!ctx.chips.length) return;

  /* Member-Bubble: Quick Actions ersetzen */
  if(typeof AgentBubble!=='undefined'&&AgentBubble.initialized){
    var actEl=document.getElementById('gl-bubble-actions');
    if(actEl){
      actEl.innerHTML=ctx.chips.map(function(c){
        return '<button class="gl-quick-chip" data-msg="'+H.esc(c.m)+'">'+c.l+'</button>';
      }).join('');
    }
  }
}, 500);

/* ── Override: Besserer page_content in Bubble-Sends ─ */
if(typeof AgentBubble!=='undefined'){
  var _origGetPC=AgentBubble.getPageContent;
  AgentBubble.getPageContent=function(){
    var vaContent=window.BubbleVA.getPageContent();
    if(vaContent&&vaContent.length>20) return vaContent;
    return _origGetPC.call(this);
  };
  var _origGetCtx=AgentBubble.getPageContext;
  AgentBubble.getPageContext=function(){
    var vaCtx=window.BubbleVA.getContext();
    if(vaCtx) return {type:vaCtx.label.toLowerCase().replace(/\s/g,'_'), label:vaCtx.label, icon:vaCtx.icon, canDo:vaCtx.canDo};
    return _origGetCtx.call(this);
  };
}

console.log('[VA] BubbleVA Context v1.0 geladen');
})();
