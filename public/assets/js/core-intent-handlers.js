/**
 * glulando — Intent Handlers v2.2
 * v2.2: FIX — Navigation ueberspringen wenn User BEREITS auf Zielseite ist.
 *       Analyse-Nachrichten ("Analysiere meine Members") fallen jetzt an KI durch.
 * v2.1: Navigation-Fix: V_SHOW-Verben ueberschreiben isQ-Sperre
 *       "Kannst du mir die Push-Seite oeffnen" → navigiert jetzt korrekt
 * v2.0: Komplett auf IU (IntentUtils) umgestellt.
 */
(function(){
if(typeof IntentRouter==='undefined'||typeof BubbleAgent==='undefined'||typeof IU==='undefined') return;

// ══════════════════════════════════════════
// PRIO 100: Admin Plattform-Actions
// ══════════════════════════════════════════
IntentRouter.register('admin_actions', 100,
    function(text, role){
        if(role !== 'admin' && role !== 'superadmin') return null;
        var n = IU.norm(text), toks = IU.tok(text);

        if(IU.hasAny(toks, IU.V_CREATE) && IU.hasAny(toks, IU.O_POST))
            return {type:'admin_action', fn:'createPost'};
        if(IU.hasAny(toks, IU.V_DELETE) && IU.hasAny(toks, IU.O_POST))
            return {type:'admin_action', fn:'deletePost'};
        if(IU.hasAny(toks, IU.V_DELETE) && IU.hasAny(toks, IU.O_COMMENT))
            return {type:'admin_action', fn:'deleteComment'};
        if(IU.hasAny(toks, IU.O_UNPIN) && IU.hasAny(toks, IU.O_POST))
            return {type:'admin_action', fn:'unpinPost'};
        if(IU.hasAny(toks, IU.O_PIN) && IU.hasAny(toks, IU.O_POST))
            return {type:'admin_action', fn:'pinPost'};
        if(IU.hasAny(toks, ['zeig','list','show','welche','alle']) && IU.hasAny(toks, IU.O_POST))
            return {type:'admin_action', fn:'listPosts'};
        return null;
    },
    async function(){ return false; }
);

// ══════════════════════════════════════════
// PRIO 90: Member eigene Posts loeschen
// ══════════════════════════════════════════
IntentRouter.register('member_actions', 90,
    function(text, role){
        if(role === 'admin' || role === 'superadmin') return null;
        var toks = IU.tok(text);
        var hasMein = IU.hasAny(toks, ['mein','meinen','meine','von mir','ich hab']);
        if(!IU.hasAny(toks, IU.V_DELETE)) return null;
        if(IU.hasAny(toks, IU.O_POST) && hasMein)    return {type:'member_action', fn:'deleteOwnPost'};
        if(IU.hasAny(toks, IU.O_COMMENT) && hasMein) return {type:'member_action', fn:'deleteOwnComment'};
        return null;
    },
    async function(){ return false; }
);

// ══════════════════════════════════════════
// PRIO 80: Commands (Dark/Light, Farbe, Name)
// ══════════════════════════════════════════
IntentRouter.register('commands', 80,
    function(text, role){
        var toks = IU.tok(text), n = IU.norm(text);

        if(IU.hasAny(toks, ['dark','dunkel','nachtmodus','nacht']))
            return {type:'command', fn:'toggleDarkMode', data:{mode:'dark'}};
        if(IU.hasAny(toks, ['light','hell','tagmodus','tag modus','helles']))
            return {type:'command', fn:'toggleDarkMode', data:{mode:'light'}};

        if(role !== 'admin' && role !== 'superadmin') return null;

        if(IU.hasAny(toks, ['farbe','color','akzent'])){
            var hex = text.match(/#([0-9a-fA-F]{3,6})\b/);
            var COLORS = {rot:'#EF4444',blau:'#3B82F6',gruen:'#22C55E',lila:'#8B5CF6',
                orange:'#F97316',pink:'#EC4899',gold:'#D4A017',indigo:'#6366F1',
                teal:'#14B8A6',cyan:'#06B6D4',gelb:'#EAB308'};
            var c = hex ? hex[0] : null;
            if(!c){ for(var k in COLORS){ if(n.indexOf(k)!==-1){c=COLORS[k];break;} } }
            if(c) return {type:'command', fn:'changeColor', data:{hex:c}};
        }
        var nameMatch = text.match(/(?:nenn|hei[sß]e?)\s+(?:dich|die bubble|du)\s+(.+)/i)
            || text.match(/(?:bubble.?name|coach.?name|dein name)\s+(?:ist|soll|zu|auf|jetzt)?\s*(.+)/i);
        if(nameMatch){
            var nm = (nameMatch[1]||'').trim().replace(/[.!?"']+$/,'');
            if(nm.length>1 && nm.length<50) return {type:'command', fn:'changeName', data:{name:nm}};
        }
        return null;
    },
    async function(){ return false; }
);

// ══════════════════════════════════════════
// PRIO 40: Navigation — Admin + Member
// v2.2: Wenn User bereits auf Zielseite → skip (an KI weiterleiten)
// v2.1: V_SHOW-Verben ueberschreiben isQ + Token-Laenge-Sperre
// ══════════════════════════════════════════
IntentRouter.register('navigation', 40,
    function(text, role){
        var n = IU.norm(text), toks = IU.tok(text);

        // Actions/Wizards nicht als Navigation matchen
        if(IU.hasAny(toks, IU.V_DELETE.concat(IU.O_PIN, IU.O_UNPIN))) return null;
        // V_CREATE nur blockieren wenn KEIN V_SHOW dabei
        if(IU.hasAny(toks, IU.V_CREATE) && !IU.hasAny(toks, IU.V_SHOW)) return null;

        // v2.1: Wenn V_SHOW-Verb vorhanden → Navigation hat Vorrang
        var hasNavVerb = IU.hasAny(toks, IU.V_SHOW) || IU.hasAny(toks, ['seite','bereich','menue','panel']);
        if(!hasNavVerb){
            if(IU.isQ(text)) return null;
            if(toks.length >= 5) return null;
        }

        var isAdmin = role === 'admin' || role === 'superadmin';
        var routes = isAdmin ? ADMIN_ROUTES.concat(SHARED_ROUTES) : MEMBER_ROUTES.concat(SHARED_ROUTES);
        var curPath = location.pathname;

        for(var i=0;i<routes.length;i++){
            var r = routes[i];
            for(var j=0;j<r[0].length;j++){
                var kw = r[0][j];
                var matched = false;
                if(kw.length < 5){
                    matched = new RegExp('\\b'+kw.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')+'\\b').test(n);
                } else {
                    matched = n.indexOf(kw) !== -1;
                }
                if(matched){
                    // v2.2: Nicht navigieren wenn User bereits auf dieser Seite ist
                    if(curPath === r[1] || curPath.startsWith(r[1] + '/')) break;
                    return {type:'route', to:r[1]};
                }
            }
        }
        return null;
    },
    async function(intent){
        if(!intent.to || typeof Router==='undefined') return false;
        BubbleAgent.setState('acting');
        var msgs = BubbleAgent._getMsgs();
        if(msgs){var d=document.createElement('div');d.className='ba-msg ba-msg-ai';d.innerHTML='\u00d6ffne Seite\u2026 &#128640;';msgs.appendChild(d);BubbleAgent._scrollToBottom(msgs);}
        setTimeout(function(){Router.navigate(intent.to);},400);
        return true;
    }
);

// ── Route-Definitionen: [keywords[], route] ──
var ADMIN_ROUTES = [
    [['mitglieder','members','memberuebersicht','nutzer','kundenliste'],'/admin/members'],
    [['analytics','statistik','auswertung','zahlen','reports','kpi','kennzahlen','performance'],'/admin/analytics'],
    [['kurse','courses','videokurse','kursuebersicht'],'/admin/courses'],
    [['webinare','webinars','webinaruebersicht'],'/admin/webinars'],
    [['vsls','vsluebersicht','video sales','verkaufsvideo'],'/admin/vsls'],
    [['funnels','funnel','trichter','sales funnel','marketing funnel'],'/admin/funnels'],
    [['landing pages','landingpages','verkaufsseite','optin'],'/admin/landing-pages'],
    [['einstellungen','settings','konfiguration'],'/admin/settings'],
    [['wissensdatenbank','rag','knowledge base','ki wissen'],'/admin/rag'],
    [['contentflow','content plan','content kalender','redaktionsplan'],'/admin/content'],
    [['credits','guthaben','credits kaufen','credits aufladen'],'/admin/credits'],
    [['support','tickets','supportanfragen','helpdesk'],'/admin/support'],
    [['branding','design','logo','farben','erscheinungsbild'],'/admin/branding'],
    [['gamification','badges','belohnungen','abzeichen','achievement'],'/admin/gamification'],
    [['spaces','gruppen','channels','community gruppen'],'/admin/spaces'],
    [['booking','termin','termine','kalender','buchungen'],'/admin/booking'],
    [['referral','affiliate','partner programm','provisionen','empfehlungslink'],'/admin/referral'],
    [['telefonie','anrufe','calls','ki anruf','telefonieren'],'/admin/telephony'],
    [['integrationen','integrations','schnittstellen','api keys','digistore','stripe'],'/admin/integrations'],
    [['email settings','autoresponder','mail einstellungen','smtp','mailjet'],'/admin/email-settings'],
    [['ki-bubble','bubble settings','bubble farbe','ki einstellungen'],'/admin/bubble-settings'],
    [['push','push nachrichten','benachrichtigungen','benachrichtigung senden','notification'],'/admin/push'],
    [['crm','leads','kontakte','pipeline','kundenmanagement'],'/admin/crm'],
    [['produkte','produktkatalog','shop','angebote verwalten'],'/admin/products'],
    [['quizze','quiz','quizzes'],'/admin/quizzes'],
    [['coaching','1:1 coaching'],'/admin/coaching'],
    [['gruppen coaching','group coaching'],'/admin/group-coaching'],
    [['community','feed','beitraege'],'/feed'],
    [['dashboard','admin panel','admin dashboard'],'/admin'],
];

var MEMBER_ROUTES = [
    [['kurse','meine kurse','lernen','videokurse','kurs ansehen'],'/courses'],
    [['community','feed','neuigkeiten','neue beitraege','timeline','pinnwand'],'/feed'],
    [['webinare','webinar ansehen','live events'],'/webinars'],
    [['chat','chatraum','nachrichten','direktnachricht'],'/chat'],
    [['credits','guthaben','meine credits','credits kaufen'],'/credits'],
    [['punkte','xp','achievements','badges','rangliste','praemien'],'/gamification'],
    [['support','hilfe','problem melden','ticket erstellen'],'/support'],
    [['profil','mein profil','account','passwort aendern'],'/profile'],
    [['spaces','gruppen','channels','bereiche'],'/spaces'],
    [['termine','meine termine','buchungen','coaching termin'],'/booking'],
    [['referral','empfehlungslink','affiliate','freunde einladen'],'/referral'],
];

var SHARED_ROUTES = [
    [['dashboard','startseite','home','hauptseite','zurueck zum start'],'/dashboard'],
];

// ══════════════════════════════════════════
// PRIO 30: Erstellen-Choices (Webinar, Kurs, etc)
// ══════════════════════════════════════════
IntentRouter.register('wizards', 30,
    function(text, role){
        if(role !== 'admin' && role !== 'superadmin') return null;
        if(IU.isQ(text)) return null;
        var toks = IU.tok(text), n = IU.norm(text);
        var isKi = IU.hasAny(toks, ['mit ki','ki generiert','automatisch','ki wizard','ki erstellen']);
        var CHOICES = BubbleAgent.CHOICES || {};
        if(IU.hasAny(toks, IU.V_CREATE) || isKi){
            for(var k in CHOICES){
                if(n.indexOf(k)!==-1){
                    if(isKi) return CHOICES[k].ki;
                    return {type:'choice', key:k, choice:CHOICES[k]};
                }
            }
        }
        return null;
    },
    async function(){ return false; }
);

console.log('[IntentHandlers] v2.2 — Already-on-page fix, '+IntentRouter.getHandlers().length+' Handler');
})();
