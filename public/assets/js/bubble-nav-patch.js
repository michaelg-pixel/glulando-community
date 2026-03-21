/**
 * glulando — Smart Keyword Engine v2.0
 * Fuzzy-Matching + Backend-Gedaechtnis + riesige Synonym-Map
 * Lernt automatisch neue Keywords aus erfolgreichen Navigationen
 */
(function(){
if(typeof BubbleAgent==='undefined')return;

// ═══ KEYWORD-MAP: Route -> Synonyme (DE+EN, Slang, Varianten) ═══
var KW_MAP={
    '/admin/landing-pages':{label:'Landing Pages',icon:'&#128196;',kw:['landing page','landingpage','landing pages','seite','seiten','salespage','verkaufsseite','sales page','optinseite','opt-in seite','optin','dankeseite','danke seite','thankyou','squeeze page','leadpage','lead page','page builder','pagebuilder','seitenbuilder','seiten builder','seiten-editor','seiteneditor','editor','lp builder','website','webseite','homepage'],create:true,choice:'landing page'},
    '/admin/funnels':{label:'Funnels',icon:'&#128279;',kw:['funnel','funnels','trichter','verkaufstrichter','sales funnel','salesfunnel','marketing funnel','conversion funnel','funnel builder','funnelbuilder','automatisierter funnel','verkaufsprozess','kundenreise','customer journey'],create:true,choice:'funnel'},
    '/admin/courses':{label:'Kurse',icon:'&#128218;',kw:['kurs','kurse','videokurs','videokurse','online kurs','onlinekurs','course','courses','lektionen','lektion','kapitel','schulung','training','lernplattform','e-learning','elearning','kurseditor','kurs editor'],create:true,choice:'kurs'},
    '/admin/webinars':{label:'Webinare',icon:'&#127916;',kw:['webinar','webinare','webinars','live webinar','evergreen webinar','webinar erstellen','live session','live coaching','livestream','live stream','webinar aufzeichnung','replay'],create:true,choice:'webinar'},
    '/admin/vsls':{label:'VSLs',icon:'&#127910;',kw:['vsl','vsls','video sales letter','videoletter','video letter','vsl seite','vsl page','verkaufsvideo','pitch video'],create:true,choice:'vsl'},
    '/admin/members':{label:'Members',icon:'&#128101;',kw:['mitglieder','members','member','kunden','teilnehmer','nutzer','user','users','kundenliste','mitgliederliste','kontakte','leads']},
    '/admin/analytics':{label:'Analytics',icon:'&#128202;',kw:['analytics','statistik','statistiken','auswertung','zahlen','daten','dashboard daten','berichte','reports','report','umsatz','revenue','kennzahlen','kpi','metriken','conversion rate']},
    '/admin/credits':{label:'Credits',icon:'&#128142;',kw:['credits','guthaben','credit','kredit','verbrauch','credit verbrauch','aufladen','credits kaufen','credit pakete']},
    '/admin/rag':{label:'Wissensdatenbank',icon:'&#129504;',kw:['wissensdatenbank','rag','wissen','knowledge','knowledge base','datenbank','ki wissen','ai knowledge','quellen','dokumente importieren','pdf hochladen','youtube import']},
    '/admin/settings':{label:'Einstellungen',icon:'&#9881;',kw:['einstellungen','settings','konfiguration','config','setup','einrichten','anpassen','personalisieren']},
    '/admin/branding':{label:'Branding',icon:'&#127912;',kw:['branding','design','logo','farben','corporate design','corporate identity','ci','marke','aussehen','look','theme','styling']},
    '/admin/integrations':{label:'Integrationen',icon:'&#128268;',kw:['integrationen','integrations','api','apis','schnittstellen','verbindungen','anbindung','zapier','webhook','webhooks','drittanbieter']},
    '/admin/email-settings':{label:'E-Mail',icon:'&#128232;',kw:['e-mail','email','mail','autoresponder','newsletter','mailjet','smtp','e-mail einstellungen','email settings','mailing']},
    '/admin/push':{label:'Push',icon:'&#128276;',kw:['push','benachrichtigungen','notifications','push notifications','pushnachricht','push nachricht','mitteilung']},
    '/admin/quizzes':{label:'Quiz',icon:'&#128290;',kw:['quiz','quizze','quizzes','umfrage','test','fragebogen','survey','assessment']},
    '/admin/gamification':{label:'Gamification',icon:'&#127942;',kw:['gamification','punkte','badges','level','belohnung','rewards','achievements','rangliste','leaderboard']},
    '/admin/referral':{label:'Referral',icon:'&#129309;',kw:['referral','empfehlung','affiliate','partner','partnerprogramm','empfehlungsprogramm','weiterempfehlung','provision']},
    '/admin/telephony':{label:'Telefonie',icon:'&#128222;',kw:['telefonie','anrufe','calls','telephony','telefon','retell','vapi','bland','ki anruf','ai call','anruf automatisierung']},
    '/admin/booking':{label:'Booking',icon:'&#128197;',kw:['booking','termin','termine','kalender','terminbuchung','calendar','buchung','terminplaner']},
    '/admin/spaces':{label:'Spaces',icon:'&#128172;',kw:['spaces','gruppen','channels','raeume','space','gruppe','kanal','diskussion']},
    '/admin/products':{label:'Produkte',icon:'&#128722;',kw:['produkte','products','produktkatalog','catalog','shop','angebot','angebote','preise','pricing']},
    '/admin/bubble-settings':{label:'Bubble Settings',icon:'&#128172;',kw:['bubble settings','bubble einstellungen','ki-bubble','ki bubble','bubble farbe','bubble avatar','coach avatar','profilbild','bubble bild']},
    '/admin/content':{label:'ContentFlow',icon:'&#128197;',kw:['contentflow','content plan','content kalender','content-plan','contentplan','redaktionsplan','social media plan','posting plan']},
    '/admin/coaching':{label:'Coaching',icon:'&#129302;',kw:['coaching','coach','ki-agent','agent','coaching agent','ki coaching','1zu1','1:1','einzelcoaching']},
    '/admin/support':{label:'Support',icon:'&#128591;',kw:['support','tickets','hilfe','help','ticket','anfrage','problem','bug','fehler']},
    '/admin/autopilot':{label:'Autopilot',icon:'&#9889;',kw:['autopilot','auto pilot','automatisierung','automation','automatisch','ki autopilot']},
    '/admin/tools':{label:'Tools',icon:'&#128295;',kw:['tools','ki-tools','ki tools','meine tools','werkzeuge']},
    '/admin/plan':{label:'Plan',icon:'&#128179;',kw:['plan','abo','subscription','mein plan','tarif','upgrade']},
    '/admin/certificates':{label:'Zertifikate',icon:'&#127891;',kw:['zertifikate','certificate','zertifikat','urkunde','nachweis','abschluss']},
    '/feed':{label:'Community',icon:'&#128101;',kw:['community','feed','beitraege','posts','pinnwand','neuigkeiten','timeline']},
    '/admin':{label:'Dashboard',icon:'&#127968;',kw:['dashboard','startseite','start','home','zurueck','uebersicht','hauptseite']},
    '/chat':{label:'Chatrooms',icon:'&#128488;',kw:['chatrooms','chat rooms','chatraum','chat','nachrichten','messages','direktnachricht','dm']},
};

// ═══ STATE ═══
var _learned={};   // keyword -> {route, label, hits}
var _loaded=false;

// ═══ FUZZY MATCH ═══
function similarity(a,b){
    if(a===b)return 1;
    if(a.length<2||b.length<2)return 0;
    // Bigram similarity (Dice coefficient)
    var bg=function(s){var r=[];for(var i=0;i<s.length-1;i++)r.push(s.substring(i,i+2));return r};
    var ba=bg(a),bb=bg(b),set=new Set(bb),match=0;
    ba.forEach(function(g){if(set.has(g)){match++;set.delete(g)}});
    return(2*match)/(ba.length+bb.length);
}

function bestMatch(input){
    var lower=input.toLowerCase().trim();
    if(lower.length<2)return null;
    var best=null,bestScore=0;
    var words=lower.split(/\s+/);

    // 1. Exakter Substring-Match in Base-Map
    for(var route in KW_MAP){
        var entry=KW_MAP[route];
        for(var i=0;i<entry.kw.length;i++){
            if(lower.indexOf(entry.kw[i])!==-1){
                var score=entry.kw[i].length/lower.length;
                if(score>bestScore){bestScore=Math.max(score,0.8);best={route:route,label:entry.label,icon:entry.icon,create:entry.create,choice:entry.choice,score:bestScore}}
            }
        }
    }

    // 2. Exakter Match in Learned-Map
    for(var kw in _learned){
        if(lower.indexOf(kw)!==-1){
            var lm=_learned[kw];
            var sc=kw.length/lower.length;
            if(sc>bestScore){bestScore=Math.max(sc,0.8);best={route:lm.route,label:lm.label,score:bestScore}}
        }
    }

    // 3. Fuzzy Match (wenn kein exakter Treffer > 0.7)
    if(bestScore<0.7){
        for(var route in KW_MAP){
            var entry=KW_MAP[route];
            for(var i=0;i<entry.kw.length;i++){
                // Jedes Wort des Inputs gegen jedes Keyword pruefen
                for(var w=0;w<words.length;w++){
                    if(words[w].length<3)continue;
                    var sim=similarity(words[w],entry.kw[i]);
                    // Auch Teilstring-Fuzzy
                    if(entry.kw[i].indexOf(' ')===-1&&sim<0.6){
                        sim=Math.max(sim,similarity(words[w],entry.kw[i].replace(/\s/g,'')));
                    }
                    if(sim>bestScore&&sim>=0.6){
                        bestScore=sim;best={route:route,label:entry.label,icon:entry.icon,create:entry.create,choice:entry.choice,score:sim};
                    }
                }
            }
        }
    }
    return bestScore>=0.55?best:null;
}

// ═══ LOAD LEARNED KEYWORDS ═══
async function loadLearned(){
    if(_loaded)return;
    try{
        var r=await API.get('/bubble/keywords');
        if(r?.keywords){
            r.keywords.forEach(function(k){_learned[k.keyword]={route:k.route,label:k.label,hits:k.hits}});
        }
    }catch(_){}
    _loaded=true;
}

// ═══ LEARN NEW KEYWORD ═══
function learnKeyword(keyword,route,label){
    var kw=keyword.toLowerCase().trim();
    if(kw.length<2||kw.length>100)return;
    // Nicht lernen wenn schon in Base-Map
    for(var r in KW_MAP){if(KW_MAP[r].kw.indexOf(kw)!==-1)return}
    _learned[kw]={route:route,label:label,hits:(_learned[kw]?.hits||0)+1};
    try{API.post('/bubble/keywords/learn',{keyword:kw,route:route,label:label})}catch(_){}
}

// ═══ CREATE PICKER ═══
function showCreatePicker(msgs){
    var cats=[];
    for(var route in KW_MAP){
        var e=KW_MAP[route];
        if(!e.create)continue;
        cats.push({icon:e.icon,label:e.label,msg:e.label+' erstellen',desc:e.kw.slice(0,3).join(', ')});
    }
    var html='<div class="ba-msg ba-msg-ai"><div style="margin-bottom:10px;font-weight:600">Was m&ouml;chtest du erstellen?</div><div class="ba-create-grid">';
    cats.forEach(function(c){
        html+='<button class="ba-create-card" data-msg="'+H.esc(c.msg)+'"><span class="ba-cc-icon">'+c.icon+'</span><span class="ba-cc-label">'+H.esc(c.label)+'</span><span class="ba-cc-desc">'+H.esc(c.desc)+'</span></button>';
    });
    html+='</div></div>';
    if(msgs){msgs.innerHTML+=html;BubbleAgent._scrollToBottom(msgs)}
    setTimeout(function(){
        msgs?.querySelectorAll('.ba-create-card').forEach(function(btn){
            btn.addEventListener('click',function(){
                var w=btn.closest('.ba-msg');
                if(w){var g=w.querySelector('.ba-create-grid');if(g)g.innerHTML='<span style="opacity:.5;font-size:13px">&#10004; '+btn.querySelector('.ba-cc-label')?.textContent+'</span>'}
                BubbleAgent.send(btn.dataset.msg);
            });
        });
    },50);
}

// ═══ CSS ═══
var sty=document.createElement('style');sty.id='ba-nav-patch-css';
sty.textContent='.ba-create-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}.ba-create-card{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:10px;padding:10px;text-align:left;cursor:pointer;transition:all .2s;display:flex;flex-direction:column;gap:3px}.ba-create-card:hover,.ba-create-card:active{background:rgba(255,255,255,.12);border-color:var(--ba-accent,#6366f1);transform:scale(1.02)}.ba-cc-icon{font-size:20px;line-height:1}.ba-cc-label{font-size:13px;font-weight:600;color:#fff}.ba-cc-desc{font-size:11px;opacity:.55;line-height:1.3}@media(max-width:400px){.ba-create-grid{gap:6px}.ba-create-card{padding:8px}}body:not(.dark) .ba-create-card{background:rgba(0,0,0,.04);border-color:rgba(0,0,0,.1)}body:not(.dark) .ba-create-card:hover{background:rgba(0,0,0,.08)}body:not(.dark) .ba-cc-label{color:#1a1a2e}';
document.head.appendChild(sty);

// ═══ HOOK detectIntent ═══
var _origDetect=BubbleAgent.detectIntent.bind(BubbleAgent);
BubbleAgent.detectIntent=function(text){
    var lower=(text||'').toLowerCase().trim();
    if(lower.length<2)return _origDetect(text);

    // Generisches "erstellen" ohne Ziel -> Picker
    var createWords=['erstellen','anlegen','bauen','erzeugen','generieren','create','etwas erstellen','neues erstellen','ich will erstellen','was soll ich erstellen','was kann ich erstellen','was bauen'];
    var hasCreate=createWords.some(function(w){return lower.indexOf(w)!==-1});
    if(hasCreate){
        var targets=[];for(var r in KW_MAP)KW_MAP[r].kw.forEach(function(k){if(k.length>3)targets.push(k)});
        var hasTarget=targets.some(function(t){return lower.indexOf(t)!==-1});
        if(!hasTarget)return{type:'choice_create'};
    }

    // Smart Match
    var match=bestMatch(lower);
    if(match){
        // Erstellen-Intent?
        var isCreate=hasCreate||['neu','neue','neuen','neues'].some(function(w){return lower.indexOf(w)!==-1});
        if(isCreate&&match.choice&&BubbleAgent.CHOICES[match.choice]){
            return{type:'choice',key:match.choice,choice:BubbleAgent.CHOICES[match.choice]};
        }
        // Navigation
        learnKeyword(lower,match.route,match.label);
        return{type:'route',to:match.route};
    }

    return _origDetect(text);
};

// ═══ HOOK send ═══
var _origSend=BubbleAgent.send;
BubbleAgent.send=async function(text){
    if(!text?.trim()||this._sending)return;
    var intent=this.detectIntent(text);
    if(intent&&intent.type==='choice_create'){
        var msgs=this._getMsgs();
        var top=document.querySelector('.ba-home-top');
        if(top&&this.mode==='home')top.classList.add('ba-top-compact');
        if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
        this._scrollToBottom(msgs);
        showCreatePicker(msgs);
        return;
    }
    return _origSend.call(this,text);
};

// ═══ HOOK loadCoach — Keywords beim Init laden ═══
var _origLoad=BubbleAgent.loadCoach.bind(BubbleAgent);
BubbleAgent.loadCoach=async function(){await _origLoad();await loadLearned()};

})();
