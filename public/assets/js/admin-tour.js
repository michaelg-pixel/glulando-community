/**
 * glulando — Admin Onboarding Tour v1.2
 * v1.2: DEAKTIVIERT per default (Banner wird nicht mehr angezeigt).
 *        Via window.__glTourRestart() in der Browser-Console reaktivierbar.
 * v1.1: FIX $GLOBALS ReferenceError — use State.user instead
 */
(function(){
'use strict';
if (typeof Router === 'undefined') return;

var TOUR = [
  {nav:'#nav-home',title:'Dein KI-Assistent',text:'Hier chattest du mit deinem Business-KI. Er kennt deine Daten und hilft bei allem.',chips:['KI-Chat','Briefing','Tasks'],color:'#8b5cf6'},
  {nav:'#nav-members',title:'Mitglieder verwalten',text:'Alle Members deiner Community. Einladen, Level \u00e4ndern, Insights sehen.',chips:['Members','Einladen','Export'],color:'#3b82f6'},
  {nav:'#nav-courses',title:'Videokurse',text:'Erstelle Kurse mit KI-Unterst\u00fctzung. Skript, Slides, Voice \u2014 alles automatisch.',chips:['Kurse','KI-Wizard','Quiz'],color:'#f59e0b'},
  {nav:'#nav-webinars',title:'Webinare',text:'Evergreen-Webinare mit Fake-Chat, CTA-Reveal und automatischen Reminder-Mails.',chips:['Webinar','Evergreen','Replay'],color:'#f59e0b'},
  {nav:'#nav-funnels',title:'Funnels',text:'Verkaufsfunnels mit Canvas-Editor. KI-Wizard baut komplette Funnels in Minuten.',chips:['Canvas','Wizard','Templates'],color:'#ec4899'},
  {nav:'#nav-pages',title:'Landing Pages',text:'Page Builder mit KI. Texte, Bilder, Conversion-Analyse \u2014 alles eingebaut.',chips:['Builder','KI-Texte','Analyse'],color:'#ec4899'},
  {nav:'#nav-community',title:'Community Feed',text:'Posts, Kommentare, AutoPost. Die KI kann automatisch posten und antworten.',chips:['Feed','AutoPost','KI-Antworten'],color:'#06b6d4'},
  {nav:'#nav-coaching',title:'Gruppen-Coaching',text:'Live-Sessions mit KI-Moderation, Protokoll und automatischer Zusammenfassung.',chips:['Live','Protokoll','Buchung'],color:'#06b6d4'},
  {nav:'#nav-crm',title:'SmartCRM',text:'KI-gest\u00fctztes CRM mit Lead-Scoring, Follow-ups und Pipeline.',chips:['Leads','Pipeline','KI-Score'],color:'#22c55e'},
  {nav:'#nav-integrations',title:'Integrationen',text:'API-Keys f\u00fcr KI, Zahlungen, Voice, E-Mail. Alles verschl\u00fcsselt.',chips:['OpenAI','Stripe','ElevenLabs'],color:'#6366f1'},
  {nav:'#nav-settings',title:'Einstellungen',text:'Branding, E-Mail, Domain, DSGVO. Alles an einem Ort.',chips:['Logo','Farben','E-Mail','Domain'],color:'#6366f1'}
];

var QS = [
  {nav:'#nav-settings',title:'Branding einrichten',text:'Lade dein Logo hoch und w\u00e4hle deine Farben.',cta:'Zu den Einstellungen \u2192',route:'/admin/branding',color:'#6c63ff'},
  {nav:'#nav-integrations',title:'KI-API-Keys verbinden',text:'Hinterlege deinen Gemini- oder OpenAI-Key f\u00fcr den KI-Coach.',cta:'Zu den Integrationen \u2192',route:'/admin/integrations',color:'#6c63ff'},
  {nav:'#nav-settings',title:'E-Mail konfigurieren',text:'Absender-Name und Mailjet-Key eintragen.',cta:'E-Mail einrichten \u2192',route:'/admin/email-settings',color:'#6c63ff'},
  {nav:'#nav-courses',title:'Ersten Kurs erstellen',text:'Lege einen Kurs an. Der KI-Wizard hilft dir dabei.',cta:'Kurs erstellen \u2192',route:'/admin/courses',color:'#f59e0b'},
  {nav:'#nav-pages',title:'Landing Page bauen',text:'Erstelle deine erste Salespage mit dem KI Page Builder.',cta:'Page Builder \u2192',route:'/admin/landing-pages',color:'#f59e0b',skip:true},
  {nav:'#nav-members',title:'Ersten Member einladen',text:'F\u00fcge einen Testnutzer hinzu oder teile deinen Join-Link.',cta:'Member hinzuf\u00fcgen \u2192',route:'/admin/members',color:'#06b6d4'},
  {nav:'#nav-coaching',title:'Coaching vorbereiten',text:'Erstelle eine Test-Session f\u00fcr Gruppen-Coaching.',cta:'Session erstellen \u2192',route:'/admin/group-coaching',color:'#06b6d4',skip:true},
  {nav:'#nav-integrations',title:'Zahlung aktivieren',text:'Stripe oder Digistore24 verbinden f\u00fcr Verk\u00e4ufe.',cta:'Zahlungen einrichten \u2192',route:'/admin/settings/payment',color:'#22c55e'}
];

var phase='tour',step=0,box=null;
function lsGet(k,d){try{return JSON.parse(localStorage.getItem(k))||d}catch(_){return d}}
function lsSet(k,v){localStorage.setItem(k,JSON.stringify(v))}

function shouldShow(){
  // v1.2: Tour deaktiviert per default. Aktivierbar via window.__glTourRestart() in Browser-Console.
  if(!lsGet('gl_tour_enabled',false)) return false;
  if(lsGet('gl_tour_dismissed',false)) return false;
  return !lsGet('gl_qs_done',false);
}

function init(){
  if(!shouldShow()) return;
  phase=lsGet('gl_tour_phase','tour');
  step=lsGet('gl_tour_step',0);
  if(phase==='done') return;
  createBox(); render();
}

function createBox(){
  if(box) return;
  box=document.createElement('div');box.id='gl-tour-box';
  box.innerHTML='<div class="gtb-top"></div><div class="gtb-head"><span class="gtb-badge"></span><button class="gtb-close">\u00d7</button></div><div class="gtb-body"></div><div class="gtb-chips"></div><div class="gtb-foot"><button class="gtb-prev">\u2190</button><div class="gtb-dots"></div><button class="gtb-next">Weiter \u2192</button></div>';
  document.body.appendChild(box);injectCSS();
  box.querySelector('.gtb-close').onclick=dismiss;
  box.querySelector('.gtb-prev').onclick=function(){go(-1)};
  box.querySelector('.gtb-next').onclick=function(){go(1)};
}

function render(){
  if(!box) return;
  var steps=phase==='tour'?TOUR:QS,s=steps[step];if(!s) return;
  var total=steps.length;
  box.querySelector('.gtb-top').style.background=s.color;
  box.querySelector('.gtb-badge').textContent=(phase==='tour'?'Tour':'Quick-Start')+' '+(step+1)+'/'+total;
  box.querySelector('.gtb-badge').style.background=s.color+'22';box.querySelector('.gtb-badge').style.color=s.color;
  box.querySelector('.gtb-body').innerHTML='<h3>'+s.title+'</h3><p>'+s.text+'</p>'+(s.cta?'<a class="gtb-cta" style="color:'+s.color+'" data-route="'+(s.route||'')+'">'+s.cta+'</a>':'');
  box.querySelector('.gtb-chips').innerHTML=(s.chips||[]).map(function(c){return '<span class="gtb-chip" style="border-color:'+s.color+'44;color:'+s.color+'">'+c+'</span>'}).join('');
  var dots='';for(var i=0;i<total;i++) dots+='<span class="gtb-dot'+(i===step?' on':'')+'" style="'+(i===step?'background:'+s.color:'')+'" data-i="'+i+'"></span>';
  box.querySelector('.gtb-dots').innerHTML=dots;
  box.querySelectorAll('.gtb-dot').forEach(function(d){d.onclick=function(){step=+d.dataset.i;render()}});
  box.querySelector('.gtb-prev').style.visibility=step>0?'visible':'hidden';
  box.querySelector('.gtb-next').textContent=step===total-1?(phase==='tour'?'Quick-Start starten \u2192':'Fertig! \ud83c\udf89'):'Weiter \u2192';
  var cta=box.querySelector('.gtb-cta');
  if(cta) cta.onclick=function(e){e.preventDefault();if(cta.dataset.route&&typeof Router!=='undefined') Router.navigate(cta.dataset.route)};
  if(s.skip){var sk=document.createElement('button');sk.className='gtb-skip';sk.textContent='\u00dcberspringen';sk.onclick=function(){go(1)};box.querySelector('.gtb-body').appendChild(sk)}
  positionBox(s.nav);lsSet('gl_tour_step',step);lsSet('gl_tour_phase',phase);
}

function positionBox(navId){
  var el=document.querySelector(navId);
  if(!el||window.innerWidth<=768){box.style.cssText='position:fixed;bottom:0;left:0;right:0;border-radius:20px 20px 0 0;z-index:9000;max-height:60vh;overflow-y:auto';return}
  var r=el.getBoundingClientRect();
  var top=Math.max(60,Math.min(r.top+r.height/2-120,window.innerHeight-300));
  box.style.cssText='position:fixed;left:'+(r.right+16)+'px;top:'+top+'px;width:310px;z-index:9000;transition:top .4s cubic-bezier(.68,-.15,.32,1.15),left .4s cubic-bezier(.68,-.15,.32,1.15)';
}

function go(dir){
  var steps=phase==='tour'?TOUR:QS;step+=dir;
  if(step>=steps.length){
    if(phase==='tour'){phase='qs';step=0;render();return}
    lsSet('gl_qs_done',true);phase='done';lsSet('gl_tour_phase','done');
    if(box){box.remove();box=null}
    if(typeof Toast!=='undefined') Toast.success('Du bist startklar! \ud83c\udf89');
    return;
  }
  if(step<0) step=0;render();
}

function dismiss(){lsSet('gl_tour_dismissed',true);if(box){box.remove();box=null}}

function injectCSS(){
  if(document.getElementById('gl-tour-css')) return;
  var s=document.createElement('style');s.id='gl-tour-css';
  s.textContent='#gl-tour-box{background:var(--bg-card,#1E293B);border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,.3);border:1px solid rgba(255,255,255,.1);overflow:hidden;animation:gtbIn .3s ease}@keyframes gtbIn{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}.gtb-top{height:3px}.gtb-head{display:flex;justify-content:space-between;align-items:center;padding:10px 16px 0}.gtb-badge{font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px}.gtb-close{background:none;border:none;color:#64748b;font-size:20px;cursor:pointer;padding:4px 8px;border-radius:8px}.gtb-close:hover{background:rgba(255,255,255,.1)}.gtb-body{padding:12px 16px 8px}.gtb-body h3{font-size:16px;font-weight:700;margin-bottom:6px;color:var(--text,#E2E8F0)}.gtb-body p{font-size:13px;color:#94A3B8;line-height:1.6}.gtb-cta{display:inline-block;margin-top:8px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none}.gtb-cta:hover{text-decoration:underline}.gtb-skip{background:none;border:none;color:#64748b;font-size:12px;cursor:pointer;margin-top:6px}.gtb-chips{display:flex;flex-wrap:wrap;gap:6px;padding:0 16px 10px}.gtb-chip{font-size:11px;padding:3px 10px;border-radius:20px;border:1px solid}.gtb-foot{display:flex;align-items:center;justify-content:space-between;padding:10px 16px;border-top:1px solid rgba(255,255,255,.08)}.gtb-dots{display:flex;gap:5px}.gtb-dot{width:7px;height:7px;border-radius:50%;background:rgba(255,255,255,.15);cursor:pointer;transition:all .2s}.gtb-dot.on{transform:scale(1.3)}.gtb-prev,.gtb-next{background:none;border:none;color:#94A3B8;font-size:13px;font-weight:600;cursor:pointer;padding:6px 12px;border-radius:8px}.gtb-prev:hover,.gtb-next:hover{background:rgba(255,255,255,.08);color:#E2E8F0}@media(max-width:768px){#gl-tour-box{border-radius:20px 20px 0 0!important;left:0!important;right:0!important;bottom:0!important;top:auto!important;width:auto!important}.gtb-dots{display:none}}';
  document.head.appendChild(s);
}

// v1.2: Beim Restart auch gl_tour_enabled setzen, damit shouldShow() durchgeht
window.__glTourRestart=function(){
  lsSet('gl_tour_enabled',true);
  lsSet('gl_tour_dismissed',false);
  lsSet('gl_qs_done',false);
  lsSet('gl_tour_phase','tour');
  lsSet('gl_tour_step',0);
  phase='tour';step=0;init();
};

// v1.2: Vorhandenen Banner von einer fru\u0308heren Session hart entfernen
(function removeLegacyBanner(){
  var existing=document.getElementById('gl-tour-box');
  if(existing) existing.remove();
})();

var _ti=setInterval(function(){
  if(typeof State==='undefined'||!State.user) return;
  if(State.user.role!=='admin'&&State.user.role!=='superadmin'){clearInterval(_ti);return}
  clearInterval(_ti);setTimeout(init,1500);
},500);
})();
