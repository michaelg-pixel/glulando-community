/**
 * glulando.de — Page Builder Templates v4.0
 * 15 Branchen-Templates mit Counter, Icon-Grid, Divider etc.
 */
(function(){
var T=[
{id:'fitness',ic:'fas fa-dumbbell',lb:'Fitness-Coach',cl:'#f97316',sc:['hero','stats','problem','video','benefits','testimonials','price_box','faq','cta'],
 hl:'Dein K\u00f6rper. Dein Ziel. Dein Plan.',sb:'Individuelles Coaching f\u00fcr nachhaltige Ergebnisse.',ct:'Transformation starten',
 hL:'2-col',hB:'linear-gradient(135deg,#fff7ed,#fed7aa)',aB:'#fff7ed',cB:'#ea580c',
 pr:'Warum scheitern 90% aller Fitness-Pl\u00e4ne?',pt:'Generische Pl\u00e4ne ignorieren deinen K\u00f6rpertyp und Alltag.',
 bn:['\u2705 Individueller Trainingsplan','\u2705 Ern\u00e4hrung ohne Verzicht','\u2705 W\u00f6chentliche Anpassungen','\u2705 Community-Zugang'],
 pi:'\u20ac97/Monat',pn:'Fitness-Coaching',pf:['Individueller Plan','Ern\u00e4hrungsguide','Check-ins','Community'],
 st:[{v:'500+',l:'Kunden'},{v:'98%',l:'Zufrieden'},{v:'12',l:'Wochen'}],ig:[],
 q1:'Brauche ich ein Fitnessstudio?',a1:'Nein \u2014 alle \u00dcbungen funktionieren zuhause.',q2:'Wie schnell sehe ich Ergebnisse?',a2:'Nach 2-3 Wochen erste Ver\u00e4nderungen.'},
{id:'business',ic:'fas fa-briefcase',lb:'Business-Coach',cl:'#6366f1',sc:['hero','stats','problem','benefits','chapters','testimonials','price_box','guarantee','faq','cta'],
 hl:'Skaliere dein Business. Systematisch.',sb:'Von der Selbst\u00e4ndigkeit zum skalierbaren Unternehmen.',ct:'Business-Strategie starten',
 hL:'centered',hB:'linear-gradient(135deg,#eef2ff,#c7d2fe)',aB:'#f5f3ff',cB:'#4f46e5',
 pr:'Du arbeitest IM Business statt AM Business',pt:'Zu viele Aufgaben, zu wenig System.',
 bn:['\uD83D\uDCCA Skalierungs-Roadmap','\u2699\uFE0F Automatisierte Prozesse','\uD83D\uDC65 Team-Aufbau','\uD83C\uDF10 Unternehmer-Netzwerk'],
 pi:'\u20ac297/Monat',pn:'Business-Coaching',pf:['1:1 Sessions','Frameworks','Prozesse','Mastermind'],
 st:[{v:'200+',l:'Coachees'},{v:'3x',l:'Umsatzwachstum'},{v:'12',l:'Monate Begleitung'}],ig:[],
 q1:'F\u00fcr welche Branche?',a1:'Branchen\u00fcbergreifend.',q2:'Wieviel Zeit?',a2:'3-5 Stunden pro Woche.'},
{id:'webinar',ic:'fas fa-broadcast-tower',lb:'Webinar/Event',cl:'#0ea5e9',sc:['hero','countdown','icon_grid','benefits','testimonials','cta','faq'],
 hl:'Sichere dir jetzt deinen Platz.',sb:'Das Live-Webinar f\u00fcr Coaches und Unternehmer.',ct:'Jetzt kostenlos anmelden',
 hL:'centered',hB:'linear-gradient(135deg,#f0f9ff,#bae6fd)',aB:'#ecfeff',cB:'#0284c7',
 pr:'',pt:'',bn:['\uD83C\uDFAF Live-Strategie','\uD83D\uDCD6 Frameworks','\u2753 Q&A Runde','\uD83C\uDFAC Replay'],
 pi:'Kostenlos',pn:'Webinar-Ticket',pf:['Live-Teilnahme','Workbook','Replay','Bonus'],
 st:[],ig:[{i:'\uD83C\uDFAF',t:'Live-Session'},{i:'\uD83D\uDCD6',t:'Workbook'},{i:'\uD83C\uDFAC',t:'Replay'}],
 q1:'Ist das kostenlos?',a1:'Ja, 100%.',q2:'Was wenn ich verhindert bin?',a2:'Replay-Link per E-Mail.'},
{id:'therapie',ic:'fas fa-brain',lb:'Therapeut/Coach',cl:'#8b5cf6',sc:['hero','icon_grid','about','benefits','testimonials','booking','faq'],
 hl:'Finde zur\u00fcck zu dir selbst.',sb:'Professionelle Begleitung auf deinem Weg.',ct:'Erstgespr\u00e4ch buchen',
 hL:'2-col',hB:'linear-gradient(135deg,#faf5ff,#e9d5ff)',aB:'#faf5ff',cB:'#7c3aed',
 pr:'',pt:'',bn:['\uD83D\uDEE1\uFE0F Gesch\u00fctzter Raum','\uD83E\uDDE0 Wissenschaftlich','\uD83D\uDCC5 Flexibel','\u2764\uFE0F Nachhaltig'],
 pi:'\u20ac120/Session',pn:'Coaching-Paket',pf:['50 Min.','Individuelle \u00dcbungen','E-Mail-Support'],
 st:[],ig:[{i:'\uD83E\uDDE0',t:'Mentale St\u00e4rke'},{i:'\u2764\uFE0F',t:'Selbstliebe'},{i:'\uD83C\uDF1F',t:'Klarheit'}],
 q1:'Ist das Therapie?',a1:'Coaching, keine Therapie.',q2:'Online oder Vor-Ort?',a2:'Beides m\u00f6glich.'},
{id:'ecommerce',ic:'fas fa-shopping-bag',lb:'E-Commerce',cl:'#ec4899',sc:['hero','stats','products','benefits','testimonials','price_box','cta'],
 hl:'Dein Shop. Deine Marke. Dein Erfolg.',sb:'Von der Idee zum profitablen Online-Shop.',ct:'Shop-Strategie starten',
 hL:'2-col',hB:'linear-gradient(135deg,#fdf2f8,#fce7f3)',aB:'#fdf2f8',cB:'#db2777',
 pr:'',pt:'',bn:['\uD83D\uDD0D Optimierte Listings','\uD83D\uDCB0 Preisstrategie','\uD83D\uDCE6 Fulfillment','\uD83D\uDE80 Skalierung'],
 pi:'\u20ac197',pn:'E-Commerce Kurs',pf:['12 Module','Templates','Optimierung','Community'],
 st:[{v:'200+',l:'Shops betreut'},{v:'3x',l:'Umsatzwachstum'},{v:'15',l:'Plattformen'}],ig:[],
 q1:'Welche Plattform?',a1:'Gemeinsam die richtige finden.',q2:'Startkapital?',a2:'Unter \u20ac100 m\u00f6glich.'},
{id:'creator',ic:'fas fa-palette',lb:'Content Creator',cl:'#14b8a6',sc:['hero','portfolio','icon_grid','about','testimonials','cta'],
 hl:'Content der begeistert.',sb:'Community aufbauen und monetarisieren.',ct:'Creator-Journey starten',
 hL:'centered',hB:'linear-gradient(135deg,#f0fdfa,#ccfbf1)',aB:'#f0fdfa',cB:'#0d9488',
 pr:'',pt:'',bn:['\uD83C\uDFAF Strategie','\uD83D\uDCB5 Monetarisierung','\uD83D\uDC65 Community','\uD83D\uDCA4 Passive Einnahmen'],
 pi:'\u20ac147',pn:'Creator Academy',pf:['8 Module','Blueprints','Templates'],
 st:[],ig:[{i:'\uD83C\uDFA8',t:'Content'},{i:'\uD83D\uDCB5',t:'Monetarisierung'},{i:'\uD83D\uDC65',t:'Community'}],
 q1:'Ab wieviel Followern?',a1:'Ab 1.000 echten Fans.',q2:'Welche Plattform?',a2:'Plattform-unabh\u00e4ngig.'},
{id:'berater',ic:'fas fa-handshake',lb:'Berater/Agentur',cl:'#f59e0b',sc:['hero','stats','services','cases','testimonials','faq','contact'],
 hl:'Ergebnisse statt Theorie.',sb:'Datengetriebene Strategien f\u00fcr messbares Wachstum.',ct:'Erstberatung anfragen',
 hL:'2-col',hB:'linear-gradient(135deg,#fffbeb,#fde68a)',aB:'#fffbeb',cB:'#d97706',
 pr:'',pt:'',bn:['\uD83D\uDCC8 Analyse','\uD83D\uDEE0\uFE0F Frameworks','\uD83E\uDD1D Begleitung','\uD83D\uDCCA KPIs'],
 pi:'Auf Anfrage',pn:'Beratungspaket',pf:['Audit','Workshop','Umsetzung','Reporting'],
 st:[{v:'150+',l:'Projekte'},{v:'12',l:'Jahre'},{v:'97%',l:'Empfehlungsrate'}],ig:[],
 q1:'Wie lange?',a1:'4-12 Wochen.',q2:'Auch Startups?',a2:'Ja, spezielle Pakete.'},
{id:'ernaehrung',ic:'fas fa-apple-whole',lb:'Ern\u00e4hrungsberater',cl:'#22c55e',sc:['hero','icon_grid','stats','benefits','testimonials','price_box','faq','cta'],
 hl:'Iss dich gl\u00fccklich. Ohne Verzicht.',sb:'Dein individueller Ern\u00e4hrungsplan f\u00fcr mehr Energie.',ct:'Erstberatung buchen',
 hL:'2-col',hB:'linear-gradient(135deg,#f0fdf4,#bbf7d0)',aB:'#f0fdf4',cB:'#16a34a',
 pr:'',pt:'',bn:['\uD83C\uDF4E Individuelle Pl\u00e4ne','\uD83D\uDCCA Tracking','\uD83E\uDD57 Alltagsrezepte','\uD83D\uDCAA Nachhaltig'],
 pi:'\u20ac79/Monat',pn:'Ern\u00e4hrungs-Coaching',pf:['Individueller Plan','Rezepte','W\u00f6chentliche Calls','App'],
 st:[{v:'800+',l:'Kunden'},{v:'95%',l:'Zufrieden'},{v:'-5kg',l:'im Schnitt'}],ig:[{i:'\uD83C\uDF4E',t:'Ern\u00e4hrung'},{i:'\uD83E\uDD57',t:'Rezepte'},{i:'\uD83D\uDCCA',t:'Tracking'},{i:'\uD83D\uDCAA',t:'Ergebnisse'}],
 q1:'Muss ich verzichten?',a1:'Nein, wir passen alles an deinen Lebensstil an.',q2:'Wie funktioniert Tracking?',a2:'\u00dcber unsere App inkl. Barcode-Scanner.'},
{id:'yoga',ic:'fas fa-spa',lb:'Yoga & Meditation',cl:'#a855f7',sc:['hero','divider_accent','icon_grid','about','testimonials','booking'],
 hl:'Atme. Sp\u00fcre. Lebe.',sb:'Finde deine innere Balance mit gef\u00fchrten Sessions.',ct:'Probestunde buchen',
 hL:'centered',hB:'linear-gradient(135deg,#faf5ff,#e9d5ff)',aB:'#fdf4ff',cB:'#9333ea',
 pr:'',pt:'',bn:[],pi:'\u20ac59/Monat',pn:'Yoga-Membership',pf:['Live-Klassen','On-Demand','Meditations-Guide'],
 st:[],ig:[{i:'\uD83E\uDDD8',t:'Yoga'},{i:'\uD83E\uDDE0',t:'Meditation'},{i:'\uD83C\uDF1C',t:'Breathwork'},{i:'\uD83C\uDF1F',t:'Achtsamkeit'}],
 q1:'Brauche ich Erfahrung?',a1:'Nein, alle Level willkommen.',q2:'Was brauche ich?',a2:'Nur Matte und bequeme Kleidung.'},
{id:'immobilien',ic:'fas fa-house-chimney',lb:'Immobilien',cl:'#0369a1',sc:['hero','stats','icon_grid','services','testimonials','faq','contact'],
 hl:'Dein Traumhaus wartet.',sb:'Professionelle Immobilienberatung in deiner Region.',ct:'Kostenlos beraten lassen',
 hL:'2-col',hB:'linear-gradient(135deg,#f0f9ff,#bae6fd)',aB:'#f0f9ff',cB:'#0284c7',
 pr:'',pt:'',bn:[],pi:'Auf Anfrage',pn:'Beratung',pf:['Erstgespr\u00e4ch','Marktanalyse','Begleitung'],
 st:[{v:'300+',l:'Objekte'},{v:'15',l:'Jahre'},{v:'4.9\u2605',l:'Bewertung'}],
 ig:[{i:'\uD83C\uDFE0',t:'Kauf'},{i:'\uD83D\uDCB0',t:'Verkauf'},{i:'\uD83D\uDD11',t:'Finanzierung'},{i:'\uD83D\uDCCA',t:'Bewertung'}],
 q1:'Kosten f\u00fcr K\u00e4ufer?',a1:'Erstberatung immer kostenlos.',q2:'Welche Region?',a2:'Region XY und Umgebung.'},
{id:'fotograf',ic:'fas fa-camera',lb:'Fotograf/Kreativ',cl:'#171717',sc:['hero','divider_accent','portfolio','about','testimonials','cta'],
 hl:'Momente. Festgehalten. F\u00fcr immer.',sb:'Professionelle Fotografie f\u00fcr Events, Portraits und Brands.',ct:'Shooting anfragen',
 hL:'centered',hB:'linear-gradient(135deg,#18181b,#3f3f46)',aB:'#fafafa',cB:'#18181b',
 pr:'',pt:'',bn:[],pi:'Ab \u20ac299',pn:'Fotoshooting',pf:['2h Shooting','20 Fotos','Online-Galerie'],
 st:[],ig:[],q1:'Was kostet ein Shooting?',a1:'Ab \u20ac299.',q2:'Wie viele Bilder?',a2:'Mind. 20 bearbeitete Fotos.'},
{id:'onlinekurs',ic:'fas fa-graduation-cap',lb:'Online-Kurs',cl:'#7c3aed',sc:['hero','video','chapters','stats','countdown','price_box','guarantee','faq','cta'],
 hl:'Lerne. Wachse. Erreiche dein Ziel.',sb:'Der Kurs der dein Wissen aufs n\u00e4chste Level bringt.',ct:'Jetzt Zugang sichern',
 hL:'2-col',hB:'linear-gradient(135deg,#faf5ff,#ddd6fe)',aB:'#faf5ff',cB:'#6d28d9',
 pr:'',pt:'',bn:['\uD83C\uDF93 8 Video-Module','\uD83D\uDCD6 Workbooks','\uD83D\uDC65 Community','\uD83C\uDFC6 Zertifikat'],
 pi:'\u20ac497',pn:'Komplett-Zugang',pf:['Sofort-Zugang','Updates','Community','Zertifikat'],
 st:[{v:'1.200+',l:'Teilnehmer'},{v:'4.9\u2605',l:'Bewertung'},{v:'8',l:'Module'}],ig:[],
 q1:'Wie lange Zugang?',a1:'Lebenslang.',q2:'Gibt es Garantie?',a2:'14-Tage Geld-zur\u00fcck.'},
{id:'saas',ic:'fas fa-rocket',lb:'SaaS / App',cl:'#2563eb',sc:['hero','icon_grid','stats','benefits','price_box','faq','cta'],
 hl:'Dein Workflow. Automatisiert.',sb:'Die All-in-One L\u00f6sung f\u00fcr moderne Teams.',ct:'Kostenlos testen',
 hL:'centered',hB:'linear-gradient(135deg,#eff6ff,#bfdbfe)',aB:'#eff6ff',cB:'#1d4ed8',
 pr:'',pt:'',bn:['\u26a1 Blitzschnell','\uD83D\uDD12 DSGVO-konform','\uD83D\uDD04 Auto-Sync','\uD83D\uDCF1 Mobile App'],
 pi:'\u20ac29/Monat',pn:'Pro-Plan',pf:['Alle Features','API','Priority Support','Branding'],
 st:[{v:'10k+',l:'Nutzer'},{v:'99.9%',l:'Uptime'},{v:'50+',l:'Integrationen'}],
 ig:[{i:'\u26a1',t:'Performance'},{i:'\uD83D\uDD12',t:'Sicherheit'},{i:'\uD83D\uDD04',t:'Sync'},{i:'\uD83D\uDCF1',t:'Mobile'}],
 q1:'Free-Plan?',a1:'14 Tage kostenlos.',q2:'K\u00fcndigung?',a2:'Monatlich k\u00fcndbar.'},
{id:'restaurant',ic:'fas fa-utensils',lb:'Restaurant/Gastro',cl:'#dc2626',sc:['hero','divider_accent','icon_grid','about','testimonials','contact'],
 hl:'Genuss der begeistert.',sb:'Frische Zutaten, meisterhafte K\u00fcche \u2014 seit 2010.',ct:'Tisch reservieren',
 hL:'2-col',hB:'linear-gradient(135deg,#fef2f2,#fecaca)',aB:'#fef2f2',cB:'#b91c1c',
 pr:'',pt:'',bn:[],pi:'',pn:'',pf:[],st:[],
 ig:[{i:'\uD83C\uDF7D\uFE0F',t:'Fine Dining'},{i:'\uD83C\uDF77',t:'Weinkarte'},{i:'\uD83C\uDF70',t:'Patisserie'},{i:'\uD83C\uDF3F',t:'Saisonal'}],
 q1:'',a1:'',q2:'',a2:''},
{id:'handwerker',ic:'fas fa-wrench',lb:'Handwerker/Lokal',cl:'#ea580c',sc:['hero','stats','services','testimonials','faq','cta'],
 hl:'Zuverl\u00e4ssig. Professionell. Fair.',sb:'Ihr Handwerker-Betrieb f\u00fcr alle Projekte.',ct:'Angebot anfordern',
 hL:'2-col',hB:'linear-gradient(135deg,#fff7ed,#fed7aa)',aB:'#fff7ed',cB:'#c2410c',
 pr:'',pt:'',bn:['\uD83D\uDD27 Reparatur','\uD83C\uDFE0 Renovierung','\u26a1 Notdienst 24/7','\uD83D\uDCCB Kostenvoranschlag'],
 pi:'',pn:'',pf:[],st:[{v:'2.000+',l:'Auftr\u00e4ge'},{v:'20',l:'Jahre'},{v:'4.8\u2605',l:'Google'}],ig:[],
 q1:'Notdienst?',a1:'Ja, 24/7 erreichbar.',q2:'Kostenvoranschlag?',a2:'Ja, kostenlos und unverbindlich.'}
];

function build(bpId, colors) {
    var p=colors.primary,b=colors.bg,t=colors.text;
    var d=null; for(var i=0;i<T.length;i++){if(T[i].id===bpId){d=T[i];break;}} if(!d)d=T[0];
    var dark=b==='#0f172a';var heroBg=dark?'#1e293b':d.hB;var altBg=dark?'#1e293b':d.aB;var ctaC=d.cB;
    var r=function(){return Math.random().toString(36).substr(2,6);};
    var el=function(type,content,styles){return{id:'e_'+r(),type:type,content:content||{},styles:styles||{}};};
    var col=function(w,els){return{id:'c_'+r(),width:w,elements:els};};
    var sec=function(bg_,padOrCols,cols){var pad,columns;if(Array.isArray(padOrCols)){columns=padOrCols;pad=typeof cols==='string'?cols:'60px 0';}else{pad=padOrCols||'60px 0';columns=Array.isArray(cols)?cols:[];}return{id:'s_'+r(),bg:bg_,padding:pad,bgImage:'',columns:columns};};
    var h2=function(tx){return el('headline',{text:tx,tag:'h2'},{fontSize:'30px',fontWeight:'700',textAlign:'center',color:t,margin:'0 0 24px'});};
    var tx_=function(tx,mg){return el('text',{text:tx},{fontSize:'16px',textAlign:'center',color:t+'bb',maxWidth:'640px',margin:mg||'12px auto'});};
    var btn=function(tx,bg2,co2){return el('button',{text:tx,url:'#'},{bgColor:bg2||p,color:co2||'#fff',padding:'16px 36px',borderRadius:'12px',fontSize:'17px'});};
    var makeHero=function(){
        if(d.hL==='centered')return sec(heroBg,[col('1',[el('headline',{text:d.hl,tag:'h1'},{fontSize:'48px',fontWeight:'800',color:d.cl==='#171717'&&!dark?'#fff':t,lineHeight:'1.1',textAlign:'center',maxWidth:'720px',margin:'0 auto 16px'}),tx_(d.sb,'0 auto 28px'),btn(d.ct,ctaC)])],'100px 0');
        return sec(heroBg,[col('1/2',[el('headline',{text:d.hl,tag:'h1'},{fontSize:'42px',fontWeight:'800',color:t,lineHeight:'1.15'}),tx_(d.sb,'16px 0 24px'),btn(d.ct,ctaC)]),col('1/2',[el('image',{src:'',alt:'Hero',borderRadius:'16px'},{maxWidth:'100%'})])],'80px 0');
    };
    var secMap={
        hero:makeHero,
        stats:function(){if(!d.st||!d.st.length)return null;return sec(altBg,[col('1/3',[el('counter',{target:d.st[0].v,label:d.st[0].l,prefix:'',suffix:'',separator:'.',duration:2000},{textAlign:'center'})]),col('1/3',[el('counter',{target:d.st[1].v,label:d.st[1].l,prefix:'',suffix:'',separator:'.',duration:2000},{textAlign:'center'})]),col('1/3',[el('counter',{target:d.st[2].v,label:d.st[2].l,prefix:'',suffix:'',separator:'.',duration:2000},{textAlign:'center'})])],'48px 0');},
        icon_grid:function(){if(!d.ig||!d.ig.length)return null;var cols=d.ig.map(function(x){return col(d.ig.length<=3?'1/3':'1/4',[el('icon',{icon:x.i,text:x.t,size:'42px'},{textAlign:'center',fontSize:'42px',color:d.cl})]);});return sec(altBg,cols,'48px 0');},
        divider_accent:function(){return sec(b,[col('1',[el('divider',{},{thickness:'2',color:d.cl+'40',margin:'0 auto'}),el('spacer',{height:'8px'},{})])],'20px 0');},
        problem:function(){if(!d.pr)return null;return sec(b,[col('1',[h2(d.pr),tx_(d.pt)])]);},
        benefits:function(){if(!d.bn||!d.bn.length)return null;return sec(altBg,[col('1',[h2('Das bekommst du'),el('list',{items:d.bn,icon:'\u2713'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})])]);},
        testimonials:function(){return sec(b,[col('1',[h2('Das sagen unsere Kunden'),el('testimonial',{quote:'Absolut empfehlenswert \u2014 super Ergebnisse!',author:'Laura M.',rating:5},{maxWidth:'620px',margin:'0 auto'})])]);},
        price_box:function(){if(!d.pi)return null;return sec(altBg,[col('1',[el('price_box',{title:d.pn,price:d.pi,features:d.pf,buttonText:d.ct,buttonUrl:'#'},{maxWidth:'420px',margin:'0 auto'})])]);},
        faq:function(){if(!d.q1)return null;return sec(b,[col('1',[h2('H\u00e4ufige Fragen'),el('faq',{items:[{q:d.q1,a:d.a1},{q:d.q2,a:d.a2}]},{maxWidth:'700px',margin:'0 auto'})])]);},
        cta:function(){return sec(ctaC,[col('1',[el('headline',{text:'Bereit loszulegen?',tag:'h2'},{fontSize:'32px',fontWeight:'800',textAlign:'center',color:'#ffffff',margin:'0 0 24px'}),btn(d.ct,'#ffffff',ctaC)])],'60px 0');},
        video:function(){return sec(b,[col('1',[h2('Sieh selbst'),el('video',{embedUrl:''},{maxWidth:'800px',margin:'0 auto'})])]);},
        about:function(){return sec(altBg,[col('1/2',[el('image',{src:'',alt:'\u00dcber mich',borderRadius:'16px'},{maxWidth:'100%'})]),col('1/2',[h2('\u00dcber mich'),tx_('Stell dich vor.','12px 0')])]);},
        chapters:function(){return sec(altBg,[col('1',[h2('Kurs-Inhalte'),el('list',{items:['Modul 1 \u2014 Grundlagen','Modul 2 \u2014 Strategie','Modul 3 \u2014 Umsetzung','Modul 4 \u2014 Skalierung'],icon:'\uD83D\uDCD6'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})])]);},
        guarantee:function(){return sec(b,[col('1',[el('icon',{icon:'\uD83D\uDEE1\uFE0F'},{fontSize:'48px',textAlign:'center'}),h2('100% Zufriedenheitsgarantie'),tx_('14 Tage risikofrei. Nicht zufrieden? Geld zur\u00fcck.')])],'48px 0');},
        countdown:function(){return sec(altBg,[col('1',[el('countdown',{label:'Angebot endet in:',mode:'evergreen',duration_hours:48,duration_minutes:0},{})])],'48px 0');},
        booking:function(){return sec(altBg,[col('1',[h2('Termin buchen'),el('spacer',{height:'16px'},{}),btn('Kostenloses Erstgespr\u00e4ch',ctaC)])]);},
        services:function(){var items=d.bn&&d.bn.length?d.bn:['\u2699\uFE0F Leistung 1','\u2699\uFE0F Leistung 2','\u2699\uFE0F Leistung 3'];return sec(altBg,[col('1',[h2('Unsere Leistungen'),el('list',{items:items,icon:'\u26a1'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})])]);},
        cases:function(){return sec(b,[col('1',[h2('Erfolgsgeschichten'),el('testimonial',{quote:'Umsatz in 3 Monaten verdoppelt.',author:'Firma GmbH',rating:5},{maxWidth:'620px',margin:'0 auto'})])]);},
        products:function(){return sec(altBg,[col('1',[h2('Unsere Produkte'),el('list',{items:['Bestseller-Produkt','Premium-Bundle','Digital-Download'],icon:'\uD83D\uDECD\uFE0F'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})])]);},
        portfolio:function(){return sec(b,[col('1',[h2('Meine Arbeiten'),el('image',{src:'',alt:'Portfolio',borderRadius:'12px'},{maxWidth:'800px',margin:'0 auto'})])]);},
        contact:function(){return sec(altBg,[col('1',[h2('Kontakt aufnehmen'),el('spacer',{height:'16px'},{}),btn(d.ct||'Jetzt Kontakt aufnehmen',ctaC)])]);},
    };
    var footerCfg={layout:'inline',bgColor:'transparent',textColor:'#6B7280',borderTop:'1px solid #E5E7EB',fontSize:12,padding:12,columns:1,showPowered:true,copyrightText:'\u00a9 {year}',links:[{label:'Impressum',url:'/legal/impressum'},{label:'Datenschutz',url:'/legal/datenschutz'},{label:'AGB',url:'/legal/agb'}],social:{},about:{}};
    var sections=d.sc.map(function(n){var fn=secMap[n];if(!fn)return null;var s=fn();return s;}).filter(Boolean);
    return{sections:sections,globalStyles:{primaryColor:p,bgColor:b,textColor:t,fontFamily:'Inter',footer:footerCfg}};
}

window.PBTemplates={
    list:T.map(function(x){return{id:x.id,icon:x.ic,label:x.lb,color:x.cl,sections:x.sc,headline:x.hl,sub:x.sb};}),
    styles:T.reduce(function(o,x){o[x.id]={heroBg:x.hB,altBg:x.aB,ctaBg:x.cB,heroLayout:x.hL};return o;},{}),
    build:build
};
})();
