/**
 * glulando — Intent Handlers Registration v1.3
 * v1.3: Massiv erweiterte Trigger-Woerter fuer Admin + Member
 *       Navigation: 40+ neue Keywords, auch natuerliche Umgangssprache
 *       Admin: Post erstellen, loeschen, pinnen, Statistiken
 *       Member: Kurse, Fortschritt, Punkte, Support, Bookmarks, Termine
 * v1.2: createPost-Intent
 * v1.1: Fragen-Block
 */
(function(){
if(typeof IntentRouter==='undefined'||typeof BubbleAgent==='undefined') return;

function isQuestion(lower){
    return /^(warum|wieso|weshalb|wie|was|wer|wann|welche[rs]?|wo|wozu|woher|inwiefern|erklaer|erklaere|sag mir|kannst du|koennt|bitte erklaer|was bedeutet|was ist|was sind|was macht|was bringt|wie kommt|wie meinst|was genau|was heisst)/.test(lower)
        || /\b(warum|wieso|weshalb|inwiefern|erklaer|erklaere|was bringt|was nuetzt|wie hilft|wieso soll|warum soll|sollte ich|soll ich das)\b/.test(lower)
        || lower.endsWith('?');
}

// ══════════════════════════════════════════
// PRIO 100: Admin Plattform-Actions
// ══════════════════════════════════════════
IntentRouter.register('admin_actions', 100,
    function(text, role){
        if(role !== 'admin' && role !== 'superadmin') return null;
        var lower = text.toLowerCase().replace(/[?!.,]/g,'').trim();
        var hasCreate  = /\b(erstell|poste?|schreib|ver\u00f6ffentlich|publizier|teile?|share|mach|setz ab|send)\b/.test(lower);
        var hasPost    = /\b(beitrag|beitr[a\u00e4]ge|post|posts|nachricht|ankuend|ankuendigung|news|update|meldung|community.?beitrag|inhalt)\b/.test(lower);
        if(hasCreate && hasPost) return {type:'admin_action', fn:'createPost'};
        var hasDelete  = /\b(loesch|l[o\u00f6]sch|entfern|delete|remove|weg)\b/.test(lower);
        var hasPin     = /\b(pin|pinne|anpinn|anhefte|fixier|oben halten|nach oben)\b/.test(lower);
        var hasUnpin   = /\b(unpin|entpin|abhefte|abpinn|nicht mehr oben)\b/.test(lower);
        var hasList    = /\b(zeig|list|show|welche|alle)\b/.test(lower);
        var hasComment = /\b(kommentar|comment|antwort)\b/.test(lower);
        if(hasDelete && hasPost)    return {type:'admin_action', fn:'deletePost'};
        if(hasDelete && hasComment) return {type:'admin_action', fn:'deleteComment'};
        if(hasUnpin  && hasPost)    return {type:'admin_action', fn:'unpinPost'};
        if(hasPin    && hasPost)    return {type:'admin_action', fn:'pinPost'};
        if(hasList   && hasPost)    return {type:'admin_action', fn:'listPosts'};
        return null;
    },
    async function(intent){ return false; }
);

// ══════════════════════════════════════════
// PRIO 90: Member eigene Posts loeschen
// ══════════════════════════════════════════
IntentRouter.register('member_actions', 90,
    function(text, role){
        if(role === 'admin' || role === 'superadmin') return null;
        var lower = text.toLowerCase().replace(/[?!.,]/g,'').trim();
        var hasDelete  = /\b(loesch|l[o\u00f6]sch|entfern|delete|weg|r\u00fcckg\u00e4ngig|r\u00fcckgaengig)\b/.test(lower);
        var hasPost    = /\b(beitrag|post|community.?beitrag|was ich geschrieben|mein beitrag)\b/.test(lower);
        var hasComment = /\b(kommentar|comment|antwort)\b/.test(lower);
        var hasMein    = /\b(meinen?|mein|meine|von mir|ich hab)\b/.test(lower);
        if(hasDelete && hasPost && hasMein)    return {type:'member_action', fn:'deleteOwnPost'};
        if(hasDelete && hasComment && hasMein) return {type:'member_action', fn:'deleteOwnComment'};
        return null;
    },
    async function(intent){ return false; }
);

// ══════════════════════════════════════════
// PRIO 80: Commands
// ══════════════════════════════════════════
IntentRouter.register('commands', 80,
    function(text, role){
        var lower = text.toLowerCase().replace(/[?!.,]/g,'').trim();
        var chatClear = [
            /chat\s*(loeschen|l[o\u00f6]schen|leeren|clear|reset|neu|neustarten)/,
            /(loesch|l[o\u00f6]sch|leer|clear)\s*(den\s+)?chat/,
            /neuer?\s*chat/, /nachrichten\s*(loeschen|l[o\u00f6]schen|leeren)/,
            /konversation\s*(loeschen|l[o\u00f6]schen|zur\u00fccksetzen|reset)/,
            /verlauf\s*(loeschen|l[o\u00f6]schen|leeren)/,
            /alles\s*l[o\u00f6]schen/, /nochmal\s*von\s*vorn/
        ];
        if(chatClear.some(function(p){return p.test(lower);})) return {type:'command', fn:'clearChat'};
        if(/\b(dark\s*mode|dunkel(modus)?|nachtmodus|nacht\s*modus)\b/.test(lower)) return {type:'command', fn:'toggleDarkMode', data:{mode:'dark'}};
        if(/\b(light\s*mode|hell(modus)?|tagmodus|tag\s*modus|helles?\s*design)\b/.test(lower)) return {type:'command', fn:'toggleDarkMode', data:{mode:'light'}};
        if(role !== 'admin' && role !== 'superadmin') return null;
        if(/\b(farbe|color|bubble.?farbe|chat.?farbe|akzent)\b/.test(lower)){
            var hex = text.match(/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/);
            var COLORS={rot:'#EF4444',blau:'#3B82F6',gruen:'#22C55E',lila:'#8B5CF6',orange:'#F97316',pink:'#EC4899',gold:'#D4A017',indigo:'#6366F1',teal:'#14B8A6',cyan:'#06B6D4',gelb:'#EAB308'};
            var c = hex ? hex[0] : null;
            if(!c){ for(var n in COLORS){ if(lower.indexOf(n)!==-1){c=COLORS[n];break;} } }
            if(c) return {type:'command', fn:'changeColor', data:{hex:c}};
        }
        var namePatterns=[/(?:nenn|nenne|hei[sß]e?)\s+(?:dich|die bubble|du)\s+(.+)/i,/(?:bubble.?name|coach.?name|dein name|nenn dich)\s+(?:ist|soll|zu|auf|jetzt)?\s*(.+)/i];
        for(var i=0;i<namePatterns.length;i++){var m=text.match(namePatterns[i]);if(m){var nm=(m[1]||'').trim().replace(/[.!?"']+$/,'');if(nm.length>1&&nm.length<50)return{type:'command',fn:'changeName',data:{name:nm}};}}
        return null;
    },
    async function(intent){ return false; }
);

// ══════════════════════════════════════════
// PRIO 40: Navigation — Admin + Member
// Massiv erweiterte Trigger-Woerter v1.3
// ══════════════════════════════════════════
IntentRouter.register('navigation', 40,
    function(text, role){
        var lower = text.toLowerCase().trim();
        if(/\b(loesch|l[o\u00f6]sch|entfern|delete|pin|erstell|anlegen|schreib|poste?|ver\u00f6ffentlich)\b/.test(lower)) return null;
        if(isQuestion(lower)) return null;
        var wordCount  = lower.split(/\s+/).filter(Boolean).length;
        var hasNavVerb = /\b(oeffne?|zeig(e|st)?|geh(e)?\s+zu|navigier|go\s+to|open|show|take\s+me|bring\s+mich|wechsel\s+zu|ich\s+m\u00f6chte|ich\s+will|ich\s+brauche|bring\s+mich\s+zu)\b/.test(lower);
        if(wordCount >= 5 && !hasNavVerb) return null;
        var isAdmin = role === 'admin' || role === 'superadmin';

        // ── Admin-Routen ──
        var adminRoutes = [
            // Mitglieder
            {kw:['mitglieder','members','member\u00fcbersicht','meine nutzer','alle nutzer','user\u00fcbersicht','kundenliste','kunden liste','member liste'], to:'/admin/members'},
            // Analytics
            {kw:['analytics','statistik','statistiken','auswertung','zahlen','daten','reports','reporting','kpi','kennzahlen','performance','wie l\u00e4uft','wie lauft'], to:'/admin/analytics'},
            // Kurse
            {kw:['kurse','courses','videokurse','kurs\u00fcbersicht','alle kurse','meine kurse verwalten'], to:'/admin/courses'},
            // Webinare
            {kw:['webinare','webinars','webinar\u00fcbersicht','alle webinare','meine webinare'], to:'/admin/webinars'},
            // VSL
            {kw:['vsls','vsl\u00fcbersicht','video sales','verkaufsvideo'], to:'/admin/vsls'},
            // Funnels
            {kw:['funnels','funnel','trichter','automatisierung','sales funnel','marketing funnel'], to:'/admin/funnels'},
            // Landing Pages
            {kw:['landing pages','landingpages','landing page','verkaufsseite','optin','opt-in seite'], to:'/admin/landing-pages'},
            // Einstellungen
            {kw:['einstellungen','settings','konfiguration','plattform einstellungen','account einstellungen'], to:'/admin/settings'},
            // RAG
            {kw:['wissensdatenbank','rag','rag system','knowledge base','wissen','dokumente hochladen','ki wissen'], to:'/admin/rag'},
            // ContentFlow
            {kw:['contentflow','content flow','content plan','content kalender','redaktionsplan','content strategie'], to:'/admin/content'},
            // Credits
            {kw:['credits','guthaben','credits kaufen','credits aufladen','meine credits','credits\u00fcbersicht'], to:'/admin/credits'},
            // Support
            {kw:['support','tickets','supportanfragen','anfragen','helpdesk','kundensupport'], to:'/admin/support'},
            // Branding
            {kw:['branding','design','logo','farben','erscheinungsbild','marke','corporate','aussehen anpassen'], to:'/admin/branding'},
            // Gamification
            {kw:['gamification','punkte','badges','belohnungen','abzeichen','achievement','xp punkte'], to:'/admin/gamification'},
            // Spaces
            {kw:['spaces','gruppen','channels','community gruppen','r\u00e4ume','bereiche'], to:'/admin/spaces'},
            // Booking
            {kw:['booking','termin','termine','kalender','buchungen','appointments','slots'], to:'/admin/booking'},
            // Referral/Affiliate
            {kw:['referral','affiliate','partner','partner programm','provisionen','empfehlungen','empfehlungslinks'], to:'/admin/referral'},
            // Telefonie
            {kw:['telefonie','anrufe','calls','ki anruf','phone','telefonieren','retell','vapi'], to:'/admin/telephony'},
            // Integrationen
            {kw:['integrationen','integrations','schnittstellen','api','api keys','tools verbinden','digistore','stripe'], to:'/admin/integrations'},
            // E-Mail
            {kw:['e-mail settings','email settings','autoresponder','mail einstellungen','newsletter','smtp','mailjet'], to:'/admin/email-settings'},
            // Bubble-Settings
            {kw:['ki-bubble','bubble settings','bubble farbe','bubble design','chat einstellungen','ki einstellungen','assistent einstellungen'], to:'/admin/bubble-settings'},
            // Push
            {kw:['push','push nachrichten','push notifications','benachrichtigungen senden','push senden'], to:'/admin/push'},
            // CRM
            {kw:['crm','leads','kontakte','pipeline','kundenmanagement','interessenten'], to:'/admin/crm'},
            // Produkte
            {kw:['produkte','produktkatalog','shop','angebote verwalten'], to:'/admin/products'},
        ];

        // ── Member-Routen ──
        var memberRoutes = [
            // Dashboard
            {kw:['dashboard','startseite','home','hauptseite','zur\u00fcck zur startseite','zur\u00fcck zum start'], to:'/dashboard'},
            // Kurse
            {kw:['kurse','meine kurse','kurs\u00fcbersicht','alle kurse','lerninhalt','lernen','videokurse','kurs ansehen'], to:'/courses'},
            // Community/Feed
            {kw:['community','feed','beitr\u00e4ge','community feed','neuigkeiten','was gibt es neues','neue beitr\u00e4ge','timeline','pinnwand'], to:'/feed'},
            // Webinare
            {kw:['webinare','webinars','webinar ansehen','kommende webinare','live events'], to:'/webinars'},
            // Chat
            {kw:['chat','chatraum','chatroom','nachrichten','direktnachricht','mit jemandem schreiben'], to:'/chat'},
            // Credits
            {kw:['credits','guthaben','meine credits','credits kaufen','credits aufladen'], to:'/credits'},
            // Gamification
            {kw:['punkte','meine punkte','xp','achievements','abzeichen','badges','belohnungen','pr\u00e4mien','rangliste'], to:'/gamification'},
            // Support
            {kw:['support','hilfe','problem melden','ticket erstellen','frage stellen','anfrage','helpdesk'], to:'/support'},
            // Profil
            {kw:['profil','mein profil','account','einstellungen','passwort \u00e4ndern','daten \u00e4ndern','name \u00e4ndern'], to:'/profile'},
            // Spaces
            {kw:['spaces','gruppen','channels','bereiche','r\u00e4ume'], to:'/spaces'},
            // Termine
            {kw:['termine','meine termine','buchungen','appointments','coaching termin','gebuchte termine'], to:'/booking'},
            // Affiliate/Referral
            {kw:['referral','empfehlungslink','affiliate','partner link','freunde einladen','empfehlen'], to:'/referral'},
        ];

        var routes = isAdmin
            ? adminRoutes.concat([{kw:['community','feed','beitraege','community oeffnen'], to:'/feed'}, {kw:['dashboard','home','startseite'], to:'/admin'}])
            : memberRoutes;

        for(var i=0;i<routes.length;i++){
            var r=routes[i];
            for(var j=0;j<r.kw.length;j++){
                var kw=r.kw[j];
                if(kw.length < 5){
                    var re=new RegExp('\\b'+kw.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')+'\\b','i');
                    if(re.test(lower)) return {type:'route', to:r.to};
                } else {
                    if(lower.indexOf(kw)!==-1) return {type:'route', to:r.to};
                }
            }
        }
        return null;
    },
    async function(intent){
        if(intent.to && typeof Router!=='undefined'){
            BubbleAgent.setState('acting');
            var msgs=BubbleAgent._getMsgs();
            if(msgs){var d=document.createElement('div');d.className='ba-msg ba-msg-ai';d.innerHTML='Oeffne Seite... &#128640;';msgs.appendChild(d);BubbleAgent._scrollToBottom(msgs);}
            setTimeout(function(){Router.navigate(intent.to);},400);
            return true;
        }
        return false;
    }
);

// ══════════════════════════════════════════
// PRIO 30: Erstellen-Choices (Webinar, Kurs, LP, VSL)
// ══════════════════════════════════════════
IntentRouter.register('wizards', 30,
    function(text, role){
        if(role !== 'admin' && role !== 'superadmin') return null;
        var lower = text.toLowerCase().trim();
        if(isQuestion(lower)) return null;
        var isKi = /\b(mit ki|ki.?generiert|automatisch|ki wizard|ki erstellen)\b/.test(lower);
        var CHOICES = BubbleAgent.CHOICES || {};
        var createWords = ['erstellen','anlegen','machen','bauen','create','neu','starten','aufbauen','generieren','produzieren'];
        if(createWords.some(function(w){return lower.indexOf(w)!==-1;})){
            for(var k in CHOICES){
                if(lower.indexOf(k)!==-1){
                    if(isKi) return CHOICES[k].ki;
                    return {type:'choice', key:k, choice:CHOICES[k]};
                }
            }
        }
        if(isKi){ for(var k in CHOICES){if(lower.indexOf(k)!==-1) return CHOICES[k].ki;} }
        return null;
    },
    async function(intent){ return false; }
);

console.log('[IntentHandlers] v1.3 — '+IntentRouter.getHandlers().length+' Handler, erweiterte Trigger');
})();
