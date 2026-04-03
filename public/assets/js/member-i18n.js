/**
 * member-i18n.js v1.0
 * Internationalisierung fuer Member-Bereich
 * Laedt Sprache aus WebApp-Config, stellt window.L(key) bereit
 *
 * Usage im Code: L('greeting_morning') → 'Good morning' oder 'Guten Morgen'
 */
(function(){
'use strict';

var STRINGS={
 de:{
  greeting_morning:'Guten Morgen',greeting_day:'Hallo',greeting_evening:'Guten Abend',
  limit_reached:'Tageslimit erreicht',limit_hint:'Morgen kannst du wieder Fragen stellen!',
  members:'Mitglieder',courses:'Kurse',lessons:'Lektionen',bonus_tools:'Bonus-Tools',
  videos:'Videos',online:'Online',send:'Senden',search:'Suchen',
  message_placeholder:'Nachricht eingeben...',settings:'Einstellungen',profile:'Profil',
  logout:'Abmelden',community:'Community',write_post:'Schreib etwas...',
  comment:'Kommentar',like:'Gef\u00e4llt mir',share:'Teilen',reply:'Antworten',
  delete_action:'L\u00f6schen',cancel:'Abbrechen',save:'Speichern',close:'Schlie\u00dfen',
  loading:'Lade...',no_posts:'Keine Beitr\u00e4ge',ask_question:'Frag zum Video...',
  coach_ready:'Bereit? Stell mir gerne Fragen!',video_complete:'Video abgeschlossen!',
  next_lesson:'Weiter',summary:'Zusammenfassung',welcome_back:'Willkommen zur\u00fcck!',
  continue_at:'Du warst bei',from_start:'Von vorn',
  post_success:'Gepostet!',error:'Fehler',tomorrow_again:'Morgen wieder verf\u00fcgbar',
  no_tools:'Keine Bonus-Tools verf\u00fcgbar',clear_chat:'L\u00f6schen',
  clear_confirm:'Chat-Verlauf f\u00fcr diese Lektion l\u00f6schen?',
  start_video:'Starte das Video \u2014 ich beantworte deine Fragen!',
  speech_unavailable:'Spracheingabe nicht verf\u00fcgbar',speak_now:'Spreche jetzt...',
  no_answer:'Keine Antwort.',connection_error:'Verbindungsfehler.',
 },
 en:{
  greeting_morning:'Good morning',greeting_day:'Hello',greeting_evening:'Good evening',
  limit_reached:'Daily limit reached',limit_hint:'You can ask questions again tomorrow!',
  members:'Members',courses:'Courses',lessons:'Lessons',bonus_tools:'Bonus Tools',
  videos:'Videos',online:'Online',send:'Send',search:'Search',
  message_placeholder:'Type a message...',settings:'Settings',profile:'Profile',
  logout:'Log out',community:'Community',write_post:'Write something...',
  comment:'Comment',like:'Like',share:'Share',reply:'Reply',
  delete_action:'Delete',cancel:'Cancel',save:'Save',close:'Close',
  loading:'Loading...',no_posts:'No posts yet',ask_question:'Ask about the video...',
  coach_ready:'Ready? Feel free to ask questions!',video_complete:'Video completed!',
  next_lesson:'Next',summary:'Summary',welcome_back:'Welcome back!',
  continue_at:'You were at',from_start:'Start over',
  post_success:'Posted!',error:'Error',tomorrow_again:'Available again tomorrow',
  no_tools:'No bonus tools available',clear_chat:'Clear',
  clear_confirm:'Clear chat history for this lesson?',
  start_video:'Start the video \u2014 I\'ll answer your questions!',
  speech_unavailable:'Speech input not available',speak_now:'Speak now...',
  no_answer:'No response.',connection_error:'Connection error.',
 }
};

var _lang='de';

function detectLang(){
 // 1. State.webapp.language (aus /me Response)
 if(typeof State!=='undefined'&&State.webapp?.language){
  _lang=State.webapp.language==='en'?'en':'de';
  return;
 }
 // 2. HTML lang Attribut
 var html=document.documentElement.lang||'';
 if(html.startsWith('en')){_lang='en';return;}
 // 3. Default
 _lang='de';
}

/** Uebersetzen: L('greeting_morning') → lokalisierter String */
window.L=function(key,fallback){
 return STRINGS[_lang]?.[key]||STRINGS['de']?.[key]||fallback||key;
};

/** Aktuelle Sprache abfragen */
window.L.lang=function(){return _lang;};
window.L.isEn=function(){return _lang==='en';};

/** Sprache neu erkennen (z.B. nach Community-Switch) */
window.L.refresh=function(){detectLang();};

// Init
detectLang();

// Re-detect nach /me Response
var _origFetch=window.fetch;
if(_origFetch){
 var _patched=false;
 window.fetch=function(url,opts){
  return _origFetch.apply(this,arguments).then(function(resp){
   if(!_patched&&typeof url==='string'&&url.indexOf('/users/me')!==-1){
    var clone=resp.clone();
    clone.json().then(function(json){
     var wa=json?.data?.webapp||json?.webapp;
     if(wa?.language){
      _lang=wa.language==='en'?'en':'de';
      _patched=true;
     }
    }).catch(function(){});
   }
   return resp;
  });
 };
}

})();
