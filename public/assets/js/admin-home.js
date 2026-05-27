/**
 * glulando — Admin Home v4.4 — Skool/Facebook Box Layout
 * v4.4: PERF FIX — /admin/home rendert ~2s zu spaet (Navigation "folgt dem
 *       Link" verzoegert). Ursache: blockierendes `await BubbleAgent.loadCoach()`
 *       VOR el.innerHTML. In Lite ist das Bubble-System raus -> Call haengt/
 *       laeuft ins Timeout. Loesung: sofort mit Default/Cache-Name rendern,
 *       Coach-Name asynchron (nicht blockierend) nachziehen.
 * v4.3: FIX — Communities-Sidebar zeigt logo_url als <img> statt nur Initialen-Buchstabe
 * v4.2: FIX BUG-F Cleanup-Interval 300→1000ms (3x weniger CPU)
 * v4.1: BUG-1 Umsatz, BUG-2 SpeechRecognition, BUG-4 CustomEvent
 * BACKWARD COMPAT: #ah-wrap, #ah-msgs, #ah-bar, #ah-input, #ah-send, .ah-msg, .ah-bub, .ah-chip
 */
(function(){
if(typeof Router==='undefined')return;

var HOME_CTX='AKTUELLE SEITE: Admin-Startseite (KI-Home Dashboard) unter /admin/home. '
 +'Dies ist die zentrale Steuerung der glulando-Plattform. '
 +'Verfuegbare Bereiche: Kurse, Landing Pages, Branding, Funnels, Members, Analytics, ContentFlow, Wissen (RAG). '
 +'Von hier kann der Admin alle Features steuern, Inhalte erstellen und die Plattform verwalten.';

Router.add('/admin/home',async function(_,el){
 Layout.setTitle('Admin Dashboard');
 // v4.4: NICHT mehr blockierend auf loadCoach() warten (blockierte Render ~2s).
 // Sofort mit Default- oder bereits gecachtem Coach-Namen rendern.
 var cn=(typeof BubbleAgent!=='undefined'&&BubbleAgent.coach&&BubbleAgent.coach.name)?BubbleAgent.coach.name:'KI-Assistent';
 var chips=[{l:'Starten',m:'Was kann ich alles machen?'},{l:'Kurs erstellen',m:'Kurs erstellen'},{l:'Member einladen',m:'Member einladen'},{l:'Funnel bauen',m:'Funnel erstellen'},{l:'Analytics',m:'Analytics anzeigen'}];
 el.style.cssText='padding:0!important;margin:0!important;overflow-y:auto!important;background:#f0f2f5!important;';

 el.innerHTML='<div id="ah-wrap">'+
  '<div class="ask-feed">'+
   '<div class="ask-stats" id="ask-stats">'+
    '<div class="ask-sb" id="as-credits"><div class="ask-sv" style="color:#6366f1">--</div><div class="ask-sl">Credits</div><div class="ask-ss">Lade...</div></div>'+
    '<div class="ask-sb" id="as-members"><div class="ask-sv" style="color:#0ea5e9">--</div><div class="ask-sl">Members</div><div class="ask-ss">Lade...</div></div>'+
    '<div class="ask-sb" id="as-revenue"><div class="ask-sv" style="color:#22c55e">--</div><div class="ask-sl">Umsatz</div><div class="ask-ss">30 Tage</div></div>'+
    '<div class="ask-sb" id="as-online"><div class="ask-sv" style="color:#14b8a6">--</div><div class="ask-sl">Online</div><div class="ask-ss">aktiv</div></div>'+
   '</div>'+
   '<div class="ask-box ask-chat-box">'+
    '<div id="ah-bar"><div class="ask-cdot"></div><div style="flex:1;min-width:0"><div id="ah-title" style="font-weight:700;font-size:14px">'+H.esc(cn)+'</div><div style="font-size:11px;color:#00a884">&#9679; Online</div></div><span id="ah-status" style="display:none">Online</span></div>'+
    '<div id="ah-msgs">'+
     '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub"><span class="ah-skel ah-skel-l"></span><span class="ah-skel ah-skel-m"></span><span class="ah-skel ah-skel-s"></span></div></div>'+
    '</div>'+
    '<div id="ah-chips" class="ask-chips">'+chips.map(function(c){return'<button class="ah-chip" data-msg="'+c.m+'">'+c.l+'</button>';}).join('')+'</div>'+
    '<div id="ah-bottom">'+
     '<input id="ah-input" placeholder="Nachricht oder Sprachbefehl..." autocomplete="off">'+
     '<button id="ah-send" class="ask-snd" title="Senden">'+
      '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="ask-ico-send"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>'+
      '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="ask-ico-mic" style="display:none"><rect x="9" y="1" width="6" height="12" rx="3"/><path d="M19 10v2a7 7 0 01-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>'+
     '</button>'+
    '</div>'+
   '</div>'+
   '<div class="ask-box" id="ask-autopost"><div class="ask-bh"><span>&#128221; Community AutoPost</span><span class="ask-pill" id="ask-ap-status">Lade...</span></div><div class="ask-bp" id="ask-ap-body"></div></div>'+
  '</div>'+
  '<div class="ask-side">'+
   '<div class="ask-box" id="ask-coms"><div class="ask-bh"><span>Communities</span></div><div class="ask-bp" id="ask-com-list"></div></div>'+
   '<div class="ask-box" id="ask-health"><div class="ask-bh"><span>Community Health</span><span id="ask-hv" style="font-weight:800;font-size:16px">--%</span></div><div class="ask-bp"><div class="ask-hbar"><div id="ask-hfill"></div></div></div></div>'+
   '<div class="ask-box" id="ask-quick"><div class="ask-bh"><span>&#9889; Schnellaktionen</span></div><div class="ask-bp ask-qa">'+
    '<button class="ask-qab" data-nav="/admin/courses">Kurs erstellen</button>'+
    '<button class="ask-qab" data-nav="/admin/members">Member einladen</button>'+
    '<button class="ask-qab" data-nav="/admin/funnels">Funnel starten</button>'+
    '<button class="ask-qab" data-nav="/admin/contentflow">Content planen</button>'+
   '</div></div>'+
   '<div class="ask-box ask-cr-box"><div class="ask-cr-label">CREDIT-GUTHABEN</div><div class="ask-cr-val" id="ask-crv">--</div><div class="ask-cr-sub" id="ask-crs">Lade...</div><button class="ask-cr-btn" id="ask-cr-buy">Credits kaufen</button></div>'+
  '</div>'+
 '</div>';

 injectCSS();bindEvents();hideBubble();loadDashData();loadCommunities();

 // v4.4: Coach-Name asynchron nachziehen, OHNE das Rendering zu blockieren.
 if(typeof BubbleAgent!=='undefined'&&!BubbleAgent.initialized&&BubbleAgent.loadCoach){
  Promise.resolve().then(function(){return BubbleAgent.loadCoach();}).then(function(){
   BubbleAgent.initialized=true;
   var t=document.getElementById('ah-title');
   if(t&&BubbleAgent.coach&&BubbleAgent.coach.name)t.textContent=BubbleAgent.coach.name;
  }).catch(function(){});
 }
},{auth:true,admin:true});

function injectCSS(){
 if(document.getElementById('ah-css'))document.getElementById('ah-css').remove();
 var s=document.createElement('style');s.id='ah-css';
 s.textContent=[
  '#ah-wrap{display:flex;gap:20px;padding:20px;max-width:1200px;margin:0 auto;min-height:calc(100vh - 56px)}',
  '.ask-feed{flex:1;min-width:0;display:flex;flex-direction:column;gap:16px}',
  '.ask-side{width:280px;flex-shrink:0;display:flex;flex-direction:column;gap:16px}',
  '.ask-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}',
  '.ask-sb{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:14px 10px;text-align:center;transition:all .2s;cursor:default}',
  '.ask-sb:hover{transform:translateY(-2px);box-shadow:0 4px 12px rgba(0,0,0,.06)}',
  '.ask-sv{font-size:22px;font-weight:800;line-height:1.1}',
  '.ask-sl{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#64748b;margin-top:2px}',
  '.ask-ss{font-size:10px;color:#94a3b8}',
  '.ask-box{background:#fff;border-radius:12px;border:1px solid #e2e8f0;overflow:hidden;transition:box-shadow .2s}',
  '.ask-box:hover{box-shadow:0 2px 12px rgba(0,0,0,.06)}',
  '.ask-bh{display:flex;align-items:center;justify-content:space-between;padding:14px 16px;border-bottom:1px solid #f1f5f9;font-weight:700;font-size:14px}',
  '.ask-bp{padding:14px 16px}',
  '.ask-pill{font-size:10px;background:#e7fce9;color:#16a34a;padding:2px 8px;border-radius:8px;font-weight:700}',
  '.ask-chat-box{display:flex;flex-direction:column}',
  '.ask-cdot{width:34px;height:34px;border-radius:50%;background:radial-gradient(circle at 35% 35%,#c7d2fe,#4f46e5);flex-shrink:0;margin-right:8px}',
  '#ah-bar{display:flex;align-items:center;padding:12px 16px;border-bottom:1px solid #f1f5f9}',
  '#ah-msgs{max-height:320px;overflow-y:auto;padding:14px 16px}',
  '.ah-msg{display:flex;gap:10px;margin-bottom:12px;animation:ahIn .3s ease}',
  '.ah-msg-u{justify-content:flex-end}',
  '.ah-dot{width:28px;height:28px;border-radius:50%;flex-shrink:0;background:radial-gradient(circle at 35% 35%,#c7d2fe,#4f46e5)}',
  '.ah-bub{border-radius:14px;padding:10px 14px;max-width:75%;font-size:13px;line-height:1.6}',
  '.ah-msg-ai .ah-bub{border-top-left-radius:4px;background:#f8fafc;border:1px solid #e2e8f0;color:#334155}',
  '.ah-msg-u .ah-bub{border-top-right-radius:4px;background:linear-gradient(135deg,#1E40AF,#4f46e5);color:#fff}',
  '.ah-actions{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}',
  '.ah-act{padding:6px 14px;border-radius:20px;font-size:12px;cursor:pointer;border:none;transition:all .2s;touch-action:manipulation}',
  '.ah-act-p{background:#1E40AF;color:#fff}.ah-act:not(.ah-act-p){background:#f1f5f9;color:#475569;border:1px solid #e2e8f0}',
  '.ah-typing span{display:inline-block;width:6px;height:6px;border-radius:50%;background:#818cf8;margin:0 2px;animation:ahBnc 1.2s ease-in-out infinite}',
  '.ah-typing span:nth-child(2){animation-delay:.15s}.ah-typing span:nth-child(3){animation-delay:.3s}',
  '@keyframes ahBnc{0%,60%,100%{transform:translateY(0)}30%{transform:translateY(-5px)}}',
  '@keyframes ahIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}',
  '.ah-skel{display:block;border-radius:6px;margin:5px 0;background:rgba(0,0,0,.07);animation:ahSk 1.4s ease-in-out infinite}',
  '.ah-skel-l{height:14px;width:92%}.ah-skel-m{height:14px;width:75%}.ah-skel-s{height:14px;width:55%}',
  '@keyframes ahSk{0%,100%{opacity:.5}50%{opacity:1}}',
  '.ask-chips{display:flex;gap:5px;padding:8px 16px;overflow-x:auto;border-top:1px solid #f1f5f9}',
  '.ask-chips::-webkit-scrollbar{display:none}',
  '.ah-chip{padding:4px 10px;border-radius:12px;border:1px solid #e2e8f0;background:#fff;color:#64748b;font-size:11px;cursor:pointer;white-space:nowrap;flex-shrink:0;transition:all .15s}',
  '.ah-chip:hover{border-color:#00a884;color:#00a884}',
  '#ah-bottom{display:flex;align-items:center;gap:8px;padding:10px 16px;border-top:1px solid #f1f5f9}',
  '#ah-input{flex:1;padding:9px 14px;border-radius:20px;border:1.5px solid #e2e8f0;font-size:13px;outline:none;background:#f8fafc;color:#1e293b}',
  '#ah-input:focus{border-color:#00a884;box-shadow:0 0 0 3px rgba(0,168,132,.1);background:#fff}',
  '.ask-snd{width:38px;height:38px;border-radius:50%;border:none;cursor:pointer;flex-shrink:0;display:flex;align-items:center;justify-content:center;transition:all .15s;background:linear-gradient(135deg,#1E40AF,#4f46e5);color:#fff}',
  '.ask-snd:hover{transform:scale(1.06)}',
  '.ask-snd svg{width:16px;height:16px;stroke:#fff}',
  '.ask-snd.mic-mode{background:linear-gradient(135deg,#00a884,#059669)}',
  '.ask-snd.recording{background:#ef4444;animation:recP 1s infinite;width:52px;border-radius:24px}',
  '@keyframes recP{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 8px rgba(239,68,68,0)}}',
  '.ask-rec-time{font-size:11px;font-weight:700;color:#fff;margin-left:4px}',
  '.ask-com{display:flex;align-items:center;gap:10px;padding:8px 0;cursor:pointer;border-left:3px solid transparent;transition:all .15s;margin:0 -4px;padding-left:4px;border-radius:0 8px 8px 0}',
  '.ask-com:hover{background:#f5f5f5}.ask-com.on{background:#f0fdf4}',
  /* v4.3: overflow:hidden + img-Styles damit Logos korrekt geclippt werden */
  '.ask-com-av{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:15px;font-weight:700;flex-shrink:0;overflow:hidden}',
  '.ask-com-av img{width:100%;height:100%;object-fit:cover;display:block}',
  '.ask-hbar{height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden}',
  '#ask-hfill{height:6px;border-radius:3px;transition:width .5s}',
  '.ask-qa{display:grid;grid-template-columns:1fr 1fr;gap:6px}',
  '.ask-qab{padding:8px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;font-size:12px;font-weight:600;cursor:pointer;color:#4f46e5;transition:all .15s}',
  '.ask-qab:hover{background:#eef2ff;border-color:#818cf8}',
  '.ask-cr-box{text-align:center;padding:16px}',
  '.ask-cr-label{font-size:10px;font-weight:700;text-transform:uppercase;color:#64748b;letter-spacing:.5px}',
  '.ask-cr-val{font-size:28px;font-weight:800;color:#6366f1;margin:4px 0}',
  '.ask-cr-sub{font-size:11px;color:#94a3b8;margin-bottom:10px}',
  '.ask-cr-btn{width:100%;padding:8px;border-radius:10px;border:none;background:#00a884;color:#fff;font-size:12px;font-weight:600;cursor:pointer}',
  '.ask-cr-btn:hover{background:#009975}',
  '@media(max-width:768px){',
  ' #ah-wrap{flex-direction:column;padding:12px;gap:12px}',
  ' .ask-side{width:100%}.ask-stats{grid-template-columns:1fr 1fr;gap:6px}',
  ' .ask-sb{padding:10px 8px}.ask-sv{font-size:16px}',
  ' .ah-bub{max-width:85%}#ah-msgs{max-height:280px}',
  '}'
 ].join('\n');
 document.head.appendChild(s);
}

var _sending=false,_recording=false,_recTimer=null,_recSec=0,_recognition=null;

function bindEvents(){
 var sendMsg=async function(text){
  if(!text?.trim()||_sending)return;
  _sending=true;
  var input=document.getElementById('ah-input');if(input)input.value='';
  updateSendBtn();
  var msgs=document.getElementById('ah-msgs');
  msgs.innerHTML+='<div class="ah-msg ah-msg-u"><div class="ah-bub">'+H.esc(text)+'</div></div>';
  msgs.innerHTML+='<div class="ah-msg ah-msg-ai" id="ah-typ"><div class="ah-dot"></div><div class="ah-bub"><span class="ah-typing"><span></span><span></span><span></span></span></div></div>';
  msgs.scrollTop=msgs.scrollHeight;
  if(typeof IntentRouter!=='undefined'){
   var intent=IntentRouter.detect(text);
   if(intent){
    var handled=await IntentRouter.execute(intent,text);
    if(handled){document.getElementById('ah-typ')?.remove();_sending=false;return;}
    if(intent.type==='route'&&intent.to){document.getElementById('ah-typ')?.remove();setTimeout(function(){Router.navigate(intent.to);},300);_sending=false;return;}
    if(intent.type==='wizard'&&intent.fn){document.getElementById('ah-typ')?.remove();setTimeout(function(){if(window[intent.fn])window[intent.fn].open();},400);_sending=false;return;}
   }
  }
  try{
   var ctx={type:'admin_dashboard',page:'/admin/home',page_title:'Admin Dashboard',page_content:HOME_CTX};
   var res=await API.post('/bubble/message',{message:text,context:ctx});
   document.getElementById('ah-typ')?.remove();
   if(res?.message){
    var html=typeof renderMarkdown==='function'?renderMarkdown(res.message):H.esc(res.message);
    if(typeof window.parseAndRenderActions==='function')html=window.parseAndRenderActions(html);
    var d=document.createElement('div');d.className='ah-msg ah-msg-ai';
    d.innerHTML='<div class="ah-dot"></div><div class="ah-bub">'+html+'</div>';
    msgs.appendChild(d);
    if(res.credits?.used>0){var ce=document.createElement('div');ce.className='ba-credit-cost';ce.innerHTML='-'+res.credits.used+' &#128142;';d.querySelector('.ah-bub')?.appendChild(ce);}
   }else{msgs.innerHTML+='<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub" style="opacity:.5">Keine Antwort.</div></div>';}
  }catch(e){
   document.getElementById('ah-typ')?.remove();
   if(e?.status===402)msgs.innerHTML+='<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub">&#9888; Nicht genug Credits. <a href="#" onclick="Router.navigate(\'/admin/credits\');return false;">Aufladen</a></div></div>';
   else msgs.innerHTML+='<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub" style="opacity:.5">Fehler.</div></div>';
  }
  msgs.scrollTop=msgs.scrollHeight;_sending=false;
 };
 var inp=document.getElementById('ah-input'),snd=document.getElementById('ah-send');
 inp?.addEventListener('input',updateSendBtn);
 inp?.addEventListener('keydown',function(e){if(e.key==='Enter')sendMsg(e.target.value);});
 snd?.addEventListener('click',function(){
  if(_recording){stopRec(sendMsg);return;}
  var v=inp?.value?.trim();
  if(v)sendMsg(v);else startRec(sendMsg);
 });
 document.querySelectorAll('.ah-chip').forEach(function(c){c.addEventListener('click',function(){sendMsg(c.dataset.msg);});});
 document.querySelectorAll('.ask-qab[data-nav]').forEach(function(b){b.addEventListener('click',function(){Router.navigate(b.dataset.nav);});});
 document.getElementById('ask-cr-buy')?.addEventListener('click',function(){Router.navigate('/admin/credits');});
 updateSendBtn();
}

function updateSendBtn(){
 var inp=document.getElementById('ah-input'),snd=document.getElementById('ah-send');
 if(!inp||!snd)return;
 var has=inp.value.trim().length>0;
 snd.querySelector('.ask-ico-send').style.display=has?'block':'none';
 snd.querySelector('.ask-ico-mic').style.display=has?'none':'block';
 snd.classList.toggle('mic-mode',!has);
 snd.title=has?'Senden':'Sprachaufnahme';
}

function startRec(sendMsg){
 var SR=window.SpeechRecognition||window.webkitSpeechRecognition;
 if(!SR){var inp=document.getElementById('ah-input');if(inp){inp.placeholder='Spracheingabe nicht verf\u00fcgbar';setTimeout(function(){inp.placeholder='Nachricht oder Sprachbefehl...';},2000);}return;}
 _recording=true;_recSec=0;
 var snd=document.getElementById('ah-send');if(!snd)return;
 snd.classList.add('recording');snd.classList.remove('mic-mode');
 snd.innerHTML='<span style="width:8px;height:8px;border-radius:50%;background:#fff;flex-shrink:0"></span><span class="ask-rec-time">0s</span>';
 _recTimer=setInterval(function(){_recSec++;var t=snd.querySelector('.ask-rec-time');if(t)t.textContent=_recSec+'s';},1000);
 _recognition=new SR();_recognition.lang='de-DE';_recognition.interimResults=false;_recognition.maxAlternatives=1;
 _recognition.onresult=function(ev){var text=ev.results[0][0].transcript;resetRecUI();if(text&&text.trim()&&sendMsg)sendMsg(text.trim());};
 _recognition.onerror=function(){resetRecUI();};
 _recognition.onend=function(){if(_recording)resetRecUI();};
 try{_recognition.start();}catch(e){resetRecUI();}
}
function stopRec(){if(_recognition){try{_recognition.stop();}catch(e){}}resetRecUI();}
function resetRecUI(){
 _recording=false;clearInterval(_recTimer);_recognition=null;
 var snd=document.getElementById('ah-send');if(!snd)return;
 snd.classList.remove('recording');
 snd.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="ask-ico-send"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="ask-ico-mic" style="display:none"><rect x="9" y="1" width="6" height="12" rx="3"/><path d="M19 10v2a7 7 0 01-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>';
 updateSendBtn();_recSec=0;
}

function hideBubble(){
 var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='none';
 var bt=document.querySelector('.bubble-toggle');if(bt)bt.style.display='none';
}

async function loadDashData(){
 try{
  var d=await API.get('/admin/dashboard');if(!d)return;
  var cr=d.credits||{},m=d.members||{};
  var s1=document.querySelector('#as-credits .ask-sv');if(s1)s1.textContent=(cr.balance??0).toLocaleString('de-DE');
  var s1s=document.querySelector('#as-credits .ask-ss');if(s1s)s1s.textContent=(cr.usage_30d??0)+' verbr.';
  var s2=document.querySelector('#as-members .ask-sv');if(s2)s2.textContent=m.total??0;
  var s2s=document.querySelector('#as-members .ask-ss');if(s2s)s2s.textContent='+'+(m.new_today??0)+' heute';
  var rev=((cr.purchase_30d??0)*0.09).toFixed(2);
  var s3=document.querySelector('#as-revenue .ask-sv');if(s3)s3.textContent=rev+'\u20AC';
  var s4=document.querySelector('#as-online .ask-sv');if(s4)s4.textContent=m.active_today??0;
  var cv=document.getElementById('ask-crv');if(cv)cv.textContent=(cr.balance??0).toLocaleString('de-DE');
  var cs=document.getElementById('ask-crs');if(cs)cs.textContent=(cr.usage_30d??0)+' verbraucht (30 Tage)';
  var total=m.total??0,active=m.active_7d??0;
  var hp=total>0?Math.min(100,Math.round(active/total*100)):0;
  var hc=hp>70?'#22c55e':hp>40?'#f59e0b':'#ef4444';
  var hv=document.getElementById('ask-hv');if(hv){hv.textContent=hp+'%';hv.style.color=hc;}
  var hf=document.getElementById('ask-hfill');if(hf){hf.style.width=hp+'%';hf.style.background=hc;}
  var ap=document.getElementById('ask-ap-body'),aps=document.getElementById('ask-ap-status');
  if(aps)aps.textContent='Aktiv';aps?.classList.add('ask-pill');
  if(ap)ap.innerHTML='<div style="font-size:13px;color:#64748b">Automatische Posts aktiv. Letzter Post: heute.</div><div style="margin-top:8px"><button class="ask-qab" onclick="Router.navigate(\'/admin/community-autopost\')" style="width:auto">Einstellungen</button></div>';
 }catch(e){}
}

async function loadCommunities(){
 var el=document.getElementById('ask-com-list');if(!el)return;
 try{
  var d=await API.get('/admin/communities');var coms=d?.communities||[];
  if(!coms.length){el.innerHTML='<div style="text-align:center;padding:12px;opacity:.5;font-size:13px">Keine Communities</div>';return;}
  var activeId=(typeof State!=='undefined'&&State.webapp)?State.webapp.id:null;
  el.innerHTML=coms.map(function(c){
   var on=c.id==activeId,col=c.primary_color||'#6b7280',ini=(c.name||'?')[0].toUpperCase();
   /* v4.3: Logo statt Buchstabe wenn logo_url vorhanden */
   var av=c.logo_url?'<img src="'+H.esc(c.logo_url)+'" alt="" loading="lazy">':ini;
   return '<div class="ask-com'+(on?' on':'')+'" data-wid="'+c.id+'" style="'+(on?'border-left-color:'+col:'')+'"><div class="ask-com-av" style="background:'+col+'18;color:'+col+'">'+av+'</div><div style="flex:1;min-width:0"><div style="font-weight:600;font-size:13px">'+H.esc(c.name)+'</div><div style="font-size:11px;color:#94a3b8">'+(c.member_count||0)+' Members</div></div></div>';
  }).join('');
  el.querySelectorAll('.ask-com').forEach(function(c){
   c.addEventListener('click',function(){
    var com=coms.find(function(x){return x.id==parseInt(c.dataset.wid);});
    if(!com)return;
    if(typeof window.__ahcSwitch==='function')window.__ahcSwitch(com);
    window.dispatchEvent(new CustomEvent('community-switch',{detail:{webapp_id:com.id,community:com}}));
   });
  });
 }catch(e){el.innerHTML='<div style="opacity:.5;font-size:12px;padding:8px">Fehler beim Laden</div>';}
}

/* BUG-F FIX: 300ms → 1000ms (3x weniger CPU, Cleanup ist nicht zeitkritisch) */
var _was=false;
setInterval(function(){
 var on=location.pathname==='/admin/home';
 if(!on&&_was){
  var pc=document.getElementById('page-content');if(pc)pc.style.cssText='';
  var f=document.getElementById('ba-feature-wrap');if(f)f.style.display='';
  var b=document.querySelector('.bubble-toggle');if(b)b.style.display='';
 }
 _was=on;
},1000);

var _p=setInterval(function(){
 if(typeof BubbleAgent==='undefined')return;clearInterval(_p);
 var _o=BubbleAgent.isHomePage.bind(BubbleAgent);
 BubbleAgent.isHomePage=function(){return location.pathname==='/admin/home'||_o();};
},50);
})();
