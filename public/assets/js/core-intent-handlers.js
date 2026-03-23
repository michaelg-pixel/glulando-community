/**
 * glulando — Intent Handlers Registration v1.1
 * v1.1: FIX — Navigation blockiert bei Fragen (warum, wieso, wie, was, wer, wann etc.)
 *       "Warum soll ich Mitglieder ansprechen?" darf NICHT navigieren.
 *       Nur explizite Navigate-Verben oder alleinstehendes Keyword loesen Navigation aus.
 */
(function(){
if(typeof IntentRouter==='undefined'||typeof BubbleAgent==='undefined') return;

// ══════════════════════════════════════════
// HILFSFUNKTION: Ist die Nachricht eine Frage oder erklaerend?
// ══════════════════════════════════════════
function isQuestion(lower){
    // Fragewort am Anfang oder nach "aber/und/weil"
    return /^(warum|wieso|weshalb|wie|was|wer|wann|welche[rs]?|wo|wozu|woher|inwiefern|erklaer|erklaere|sag mir|kannst du|koennt|bitte erklaer|was bedeutet|was ist|was sind|was macht|was bringt|wie kommt|wie meinst|was genau|was heisst)/.test(lower)
        || /\b(warum|wieso|weshalb|inwiefern|erklaer|erklaere|was bringt|was nuetzt|wie hilft|wieso soll|warum soll|sollte ich|soll ich das)\b/.test(lower)
        || lower.endsWith('?');
}

// ══════════════════════════════════════════
// PRIO 100: Admin Plattform-Actions (Posts loeschen, pinnen)
// ══════════════════════════════════════════
IntentRouter.register('admin_actions', 100,
    function(text, role){
        if(role !== 'admin' && role !== 'superadmin') return null;
        var lower = text.toLowerCase().replace(/[?!.,]/g,'').trim();
        var hasDelete = /\b(loesch|l[oö]sch|entfern|delete|remove)\b/.test(lower);
        var hasPin = /\b(pin|pinne|anpinn|anhefte|fixier)\b/.test(lower);
        var hasUnpin = /\b(unpin|entpin|abhefte|abpinn)\b/.test(lower);
        var hasList = /\b(zeig|list|show|welche)\b/.test(lower);
        var hasPost = /\b(beitrag|beitr[aä]ge|post|posts|community.?beitrag)\b/.test(lower);
        var hasComment = /\b(kommentar|comment)\b/.test(lower);
        if(hasDelete && hasPost) return {type:'admin_action', fn:'deletePost'};
        if(hasDelete && hasComment) return {type:'admin_action', fn:'deleteComment'};
        if(hasUnpin && hasPost) return {type:'admin_action', fn:'unpinPost'};
        if(hasPin && hasPost) return {type:'admin_action', fn:'pinPost'};
        if(hasList && hasPost) return {type:'admin_action', fn:'listPosts'};
        return null;
    },
    async function(intent){ return false; }
);

// ══════════════════════════════════════════
// PRIO 90: Member eigene Posts/Kommentare loeschen
// ══════════════════════════════════════════
IntentRouter.register('member_actions', 90,
    function(text, role){
        if(role === 'admin' || role === 'superadmin') return null;
        var lower = text.toLowerCase().replace(/[?!.,]/g,'').trim();
        var hasDelete = /\b(loesch|l[oö]sch|entfern|delete)\b/.test(lower);
        var hasPost = /\b(beitrag|post|community.?beitrag)\b/.test(lower);
        var hasComment = /\b(kommentar|comment)\b/.test(lower);
        var hasMein = /\b(meinen?|mein)\b/.test(lower);
        if(hasDelete && hasPost && hasMein) return {type:'member_action', fn:'deleteOwnPost'};
        if(hasDelete && hasComment && hasMein) return {type:'member_action', fn:'deleteOwnComment'};
        return null;
    },
    async function(intent){ return false; }
);

// ══════════════════════════════════════════
// PRIO 80: Commands (Farbe, Name, DarkMode, Chat loeschen)
// ══════════════════════════════════════════
IntentRouter.register('commands', 80,
    function(text, role){
        var lower = text.toLowerCase().replace(/[?!.,]/g,'').trim();
        var chatClear = [/chat\s*(loeschen|l[oö]schen|leeren|clear|reset)/,/(loesch|l[oö]sch|leer|clear)\s*(den\s+)?chat/,/neuer?\s*chat/,/nachrichten\s*(loeschen|l[oö]schen|leeren)/];
        if(chatClear.some(function(p){return p.test(lower);})) return {type:'command', fn:'clearChat'};
        if(/\b(dark\s*mode|dunkel|nachtmodus)\b/.test(lower)) return {type:'command', fn:'toggleDarkMode', data:{mode:'dark'}};
        if(/\b(light\s*mode|hell|tagmodus)\b/.test(lower)) return {type:'command', fn:'toggleDarkMode', data:{mode:'light'}};
        if(role !== 'admin' && role !== 'superadmin') return null;
        if(/\b(farbe|color|bubble.?farbe|chat.?farbe)\b/.test(lower)){
            var hex = text.match(/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/);
            var COLORS={rot:'#EF4444',blau:'#3B82F6',gruen:'#22C55E',lila:'#8B5CF6',orange:'#F97316',pink:'#EC4899',gold:'#D4A017',indigo:'#6366F1',teal:'#14B8A6'};
            var c = hex ? hex[0] : null;
            if(!c){ for(var n in COLORS){ if(lower.indexOf(n)!==-1){c=COLORS[n];break;} } }
            if(c) return {type:'command', fn:'changeColor', data:{hex:c}};
        }
        var namePatterns = [/(?:nenn|nenne)\s+(?:dich|die bubble)\s+(.+)/i,/(?:bubble.?name|coach.?name|dein name)\s+(?:ist|soll|zu|auf)?\s*(.+)/i];
        for(var i=0;i<namePatterns.length;i++){var m=text.match(namePatterns[i]);if(m){var nm=(m[1]||m[2]).trim().replace(/[.!?"']+$/,'');if(nm.length>1&&nm.length<50)return{type:'command',fn:'changeName',data:{name:nm}};}}
        return null;
    },
    async function(intent){ return false; }
);

// ══════════════════════════════════════════
// PRIO 40: Navigation (Seiten oeffnen)
// v1.1: BLOCK wenn Nachricht eine Frage ist — KI soll antworten, nicht navigieren.
//       Navigation nur bei explizitem Navigations-Verb ODER alleinstehendem Keyword (1-3 Woerter).
// ══════════════════════════════════════════
IntentRouter.register('navigation', 40,
    function(text, role){
        var lower = text.toLowerCase().trim();

        // BLOCK 1: Aktions-Verben die keine Navigation sind
        if(/\b(loesch|l[oö]sch|entfern|delete|pin|erstell|anlegen|schreib)\b/.test(lower)) return null;

        // BLOCK 2: Fragen → KI soll erklaeren, nicht navigieren
        // "Warum soll ich Mitglieder ansprechen?" → KI-Antwort
        if(isQuestion(lower)) return null;

        // BLOCK 3: Zu kurze Nachricht ohne Navigate-Signal und zu lang fuer reines Keyword
        // Nachrichten mit 5+ Woertern brauchen explizites Navigate-Verb
        var wordCount = lower.split(/\s+/).filter(Boolean).length;
        var hasNavVerb = /\b(oeffne?|zeig|geh zu|navigier|oeffnen|zeigen|gehe?|go to|open|show me|take me|bring mich|wechsel zu)\b/.test(lower);

        if(wordCount >= 5 && !hasNavVerb) return null;

        var isAdmin = role === 'admin' || role === 'superadmin';
        var routes = [
            {kw:['mitglieder','members'], to:'/admin/members', admin:true},
            {kw:['analytics','statistik','statistiken'], to:'/admin/analytics', admin:true},
            {kw:['kurse','courses','videokurse'], to: isAdmin?'/admin/courses':'/courses'},
            {kw:['webinare','webinars'], to:'/admin/webinars', admin:true},
            {kw:['funnels','funnel','trichter'], to:'/admin/funnels', admin:true},
            {kw:['landing pages','landingpages'], to:'/admin/landing-pages', admin:true},
            {kw:['einstellungen','settings'], to:'/admin/settings', admin:true},
            {kw:['community','feed','beitraege'], to:'/feed'},
            {kw:['wissensdatenbank','rag system','knowledge base'], to:'/admin/rag', admin:true},
            {kw:['contentflow','content plan','content kalender'], to:'/admin/content', admin:true},
            {kw:['credits','guthaben'], to: isAdmin?'/admin/credits':'/credits'},
            {kw:['support','tickets'], to: isAdmin?'/admin/support':'/support'},
            {kw:['branding','design','logo'], to:'/admin/branding', admin:true},
            {kw:['gamification','punkte','badges'], to:'/admin/gamification', admin:true},
            {kw:['spaces','gruppen','channels'], to:'/admin/spaces', admin:true},
            {kw:['booking','termin','termine'], to:'/admin/booking', admin:true},
            {kw:['referral','affiliate','partner'], to:'/admin/referral', admin:true},
            {kw:['telefonie','anrufe','calls'], to:'/admin/telephony', admin:true},
            {kw:['integrationen','integrations','schnittstellen'], to:'/admin/integrations', admin:true},
            {kw:['e-mail','email','autoresponder'], to:'/admin/email-settings', admin:true},
            {kw:['dashboard','startseite','home'], to: isAdmin?'/admin':'/dashboard'},
            {kw:['ki-bubble','bubble settings','bubble farbe'], to:'/admin/bubble-settings', admin:true},
            {kw:['chat','chatraum','chatroom'], to:'/chat'},
        ];

        for(var i=0;i<routes.length;i++){
            var r=routes[i];
            if(r.admin && !isAdmin) continue;
            for(var j=0;j<r.kw.length;j++){
                if(r.kw[j].length < 5){
                    var re = new RegExp('\\b'+r.kw[j].replace(/[.*+?^${}()|[\]\\]/g,'\\$&')+'\\b','i');
                    if(re.test(lower)) return {type:'route', to:r.to};
                } else {
                    if(lower.indexOf(r.kw[j])!==-1) return {type:'route', to:r.to};
                }
            }
        }
        return null;
    },
    async function(intent){
        if(intent.to && typeof Router!=='undefined'){
            BubbleAgent.setState('acting');
            var msgs=BubbleAgent._getMsgs();
            if(msgs) msgs.innerHTML+='<div class="ba-msg ba-msg-ai">Oeffne Seite... &#128640;</div>';
            BubbleAgent._scrollToBottom(msgs);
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
        var isKi = lower.indexOf('mit ki')!==-1;
        var CHOICES = BubbleAgent.CHOICES || {};
        var createWords = ['erstellen','anlegen','machen','bauen','create','neu'];
        if(createWords.some(function(w){return lower.indexOf(w)!==-1;})){
            for(var k in CHOICES){
                if(lower.indexOf(k)!==-1){
                    if(isKi) return CHOICES[k].ki;
                    return {type:'choice', key:k, choice:CHOICES[k]};
                }
            }
        }
        if(isKi){
            for(var k in CHOICES){if(lower.indexOf(k)!==-1) return CHOICES[k].ki;}
        }
        return null;
    },
    async function(intent){ return false; }
);

console.log('[IntentHandlers] v1.1 — '+IntentRouter.getHandlers().length+' Handler registriert');
})();
