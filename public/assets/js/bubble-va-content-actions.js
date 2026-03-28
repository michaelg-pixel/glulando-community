/**
 * bubble-va-content-actions.js v1.0
 * Patch: Registriert Content-Aktionen im VA-System.
 * Kurs/Webinar/Funnel/VSL/Page direkt aus der Bubble aendern.
 *
 * Erweitert: BubbleVAActions.ACTIONS + BubbleVA.VA_PAGES canDo-Arrays
 * Endpoint: POST /api/v1/admin/bubble/content-actions/execute
 */
(function(){
'use strict';

if(typeof BubbleVAActions==='undefined') return;
var API_URL = '/api/v1/admin/bubble/content-actions/execute';

/* ── Generischer Content-Action Executor ─────────── */
async function execContentAction(actionName, data, msgs){
  try{
    var token = localStorage.getItem('jwt');
    var res = await fetch(API_URL, {
      method:'POST',
      headers:{'Content-Type':'application/json','Authorization':'Bearer '+token},
      body:JSON.stringify({action:actionName, data:data})
    });
    var json = await res.json();
    if(json?.data?.success){
      BubbleVAActions.showResult(msgs, true, json.data.message||'Erfolgreich!');
      setTimeout(function(){ if(typeof Router!=='undefined') Router.resolve(); }, 800);
    } else {
      BubbleVAActions.showResult(msgs, false, json?.data?.error||json?.error||'Aktion fehlgeschlagen.');
    }
  }catch(e){
    BubbleVAActions.showResult(msgs, false, 'Fehler: '+(e.message||'Unbekannt'));
  }
}

/* ── Content-Aktionen registrieren ─────────────────── */
var CONTENT_ACTIONS = {
  // Kurse
  course_add_module:  {label:'Modul hinzuf\u00fcgen', icon:'&#128218;', cost:0, hint:'Ich f\u00fcge ein neues Modul zum Kurs hinzu.',
    execute: function(d,m){ execContentAction('course_add_module',d,m); }},
  course_add_lesson:  {label:'Lektion hinzuf\u00fcgen', icon:'&#127909;', cost:0, hint:'Ich erstelle eine neue Lektion.',
    execute: function(d,m){ execContentAction('course_add_lesson',d,m); }},
  course_edit_title:  {label:'Kurstitel \u00e4ndern', icon:'&#9997;', cost:0, hint:'Ich \u00e4ndere den Kurstitel.',
    execute: function(d,m){ execContentAction('course_edit_title',d,m); }},
  // Webinare
  webinar_edit_script:{label:'Skript \u00fcberarbeiten', icon:'&#128221;', cost:2, hint:'Ich \u00fcberarbeite einen Skript-Abschnitt.',
    execute: function(d,m){ execContentAction('webinar_edit_script',d,m); }},
  webinar_edit_cta:   {label:'CTA \u00e4ndern', icon:'&#127919;', cost:0, hint:'Ich passe den CTA-Zeitpunkt oder Text an.',
    execute: function(d,m){ execContentAction('webinar_edit_cta',d,m); }},
  webinar_edit_title: {label:'Webinar-Titel \u00e4ndern', icon:'&#9997;', cost:0, hint:'Ich \u00e4ndere den Webinar-Titel.',
    execute: function(d,m){ execContentAction('webinar_edit_title',d,m); }},
  // Funnels
  funnel_edit_headline:{label:'Headline \u00e4ndern', icon:'&#128196;', cost:0, hint:'Ich \u00e4ndere die Funnel-Headline.',
    execute: function(d,m){ execContentAction('funnel_edit_headline',d,m); }},
  funnel_add_email:    {label:'Email hinzuf\u00fcgen', icon:'&#128231;', cost:1, hint:'Ich f\u00fcge eine Follow-up Email hinzu.',
    execute: function(d,m){ execContentAction('funnel_add_email',d,m); }},
  funnel_edit_cta:     {label:'CTA-Text \u00e4ndern', icon:'&#127919;', cost:0, hint:'Ich optimiere den CTA-Button-Text.',
    execute: function(d,m){ execContentAction('funnel_edit_cta',d,m); }},
  // Landing Pages
  page_edit_headline:  {label:'Headline \u00e4ndern', icon:'&#128196;', cost:0, hint:'Ich \u00e4ndere die Seiten-Headline.',
    execute: function(d,m){ execContentAction('page_edit_headline',d,m); }},
  page_edit_text:      {label:'Text \u00e4ndern', icon:'&#9997;', cost:0, hint:'Ich \u00e4ndere einen Text-Block.',
    execute: function(d,m){ execContentAction('page_edit_text',d,m); }},
  page_add_section:    {label:'Sektion einf\u00fcgen', icon:'&#10133;', cost:2, hint:'Ich f\u00fcge eine neue Sektion hinzu.',
    execute: function(d,m){ execContentAction('page_add_section',d,m); }},
  // VSL
  vsl_edit_headline:   {label:'VSL-Headline \u00e4ndern', icon:'&#128196;', cost:0, hint:'Ich \u00e4ndere die VSL-Headline.',
    execute: function(d,m){ execContentAction('vsl_edit_headline',d,m); }},
  vsl_edit_cta:        {label:'VSL-CTA \u00e4ndern', icon:'&#127919;', cost:0, hint:'Ich passe den VSL-CTA an.',
    execute: function(d,m){ execContentAction('vsl_edit_cta',d,m); }},
  // KI-Optimierung
  ai_optimize_text:    {label:'Text KI-optimieren', icon:'&#129302;', cost:2, hint:'Ich optimiere den Text per KI.',
    execute: function(d,m){ execContentAction('ai_optimize_text',d,m); }},
};

/* ── In globale Registry einfuegen ─────────────────── */
Object.keys(CONTENT_ACTIONS).forEach(function(key){
  BubbleVAActions.ACTIONS[key] = CONTENT_ACTIONS[key];
});

/* ── canDo-Arrays fuer Admin-Seiten erweitern ──────── */
if(typeof BubbleVA!=='undefined' && BubbleVA.VA_PAGES){
  var P = BubbleVA.VA_PAGES;

  // Kurse
  if(P['/admin/courses']){
    P['/admin/courses'].canDo = ['course_add_module','course_add_lesson','course_edit_title','ai_optimize_text','analyze'];
  }
  // Webinare
  if(!P['/admin/webinars']){
    P['/admin/webinars'] = {role:'admin', icon:'&#128250;', label:'Webinare',
      scan:function(){ return scanTable(); }, chips:[
        {l:'&#128200; Performance',m:'Wie performen meine Webinare? Zeig Watch-Raten und Conversion.'},
        {l:'&#9997; Skript optimieren',m:'Optimiere das Skript meines besten Webinars fuer hoehere Conversion.'},
        {l:'&#127919; CTA-Timing',m:'Ist mein CTA-Zeitpunkt optimal? Was sagen die Daten?'},
      ], canDo:['webinar_edit_script','webinar_edit_cta','webinar_edit_title','ai_optimize_text','analyze']};
  } else {
    P['/admin/webinars'].canDo = ['webinar_edit_script','webinar_edit_cta','webinar_edit_title','ai_optimize_text','analyze'];
  }
  // Funnels
  if(P['/admin/funnels']){
    P['/admin/funnels'].canDo = ['funnel_edit_headline','funnel_add_email','funnel_edit_cta','create_funnel','ai_optimize_text','analyze','navigate'];
  }
  // Landing Pages
  if(P['/admin/landing-pages']){
    P['/admin/landing-pages'].canDo = ['page_edit_headline','page_add_section','create_page','ai_optimize_text','analyze'];
  }
  // Page Builder
  if(P['/admin/page-builder/']){
    P['/admin/page-builder/'].canDo = ['page_edit_headline','page_edit_text','page_add_section','ai_optimize_text','analyze'];
  }
}

function scanTable(){
  var parts=['=== '+document.title+' ==='];
  document.querySelectorAll('table tbody tr,.gl-table-row').forEach(function(r,i){
    if(i>5) return;
    var cells=[]; r.querySelectorAll('td').forEach(function(c){ var t=c.textContent.trim(); if(t) cells.push(t.substring(0,50)); });
    if(cells.length) parts.push('ROW: '+cells.join(' | '));
  });
  return parts.join('\n');
}

console.log('[VA] Content Actions v1.0 — '+Object.keys(CONTENT_ACTIONS).length+' Aktionen registriert');
})();
