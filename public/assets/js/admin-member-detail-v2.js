/**
 * admin-member-detail-v2.js v3.1
 * v3.1: + Affiliate-K\u00e4ufe-Sektion (DS24-Sales pro Member, Lite-Hauptfeature)
 * v3.0: KONSOLIDIERT - ersetzt admin-member-insight + admin-member-insight-v2
 *       Status-Badge im Header, 4-Wochen-Chart, KI-Autopilot-Liste, Action-Buttons
 */
(function(){

var CSS_ID='amd2-css';
function injectCSS(){
    if(document.getElementById(CSS_ID))return;
    var s=document.createElement('style');s.id=CSS_ID;
    s.textContent=[
        '#amd2{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.6);padding:12px;animation:amd2f .2s}',
        '@keyframes amd2f{from{opacity:0}to{opacity:1}}',
        '#amd2-box{width:100%;max-width:620px;max-height:90vh;overflow-y:auto;border-radius:14px;scrollbar-width:thin}',
        'body:not(.dark) #amd2-box{background:#fff;border:1px solid #e2e8f0;color:#1e293b;box-shadow:0 16px 48px rgba(0,0,0,.2)}',
        '.dark #amd2-box{background:#131625;border:1px solid rgba(255,255,255,.08);color:#e2e8f0}',
        '.amd2-hd{padding:16px 20px;display:flex;justify-content:space-between;align-items:flex-start;position:sticky;top:0;z-index:2;border-radius:14px 14px 0 0;gap:8px}',
        'body:not(.dark) .amd2-hd{background:#fff;border-bottom:1px solid #f1f5f9}',
        '.dark .amd2-hd{background:#131625;border-bottom:1px solid rgba(255,255,255,.06)}',
        '.amd2-bd{padding:16px 20px 24px}',
        '.amd2-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:14px}',
        '.amd2-st{border-radius:10px;padding:10px;text-align:center}',
        'body:not(.dark) .amd2-st{background:#f8fafc;border:1px solid #e2e8f0}',
        '.dark .amd2-st{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.07)}',
        '.amd2-sv{font-size:20px;font-weight:700;line-height:1}.amd2-sl{font-size:9px;text-transform:uppercase;letter-spacing:.5px;margin-top:3px;opacity:.5}',
        '.amd2-sec{margin-bottom:14px}.amd2-sh{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;margin:0 0 8px;opacity:.5}',
        '.amd2-card{border-radius:10px;padding:12px 14px;margin-bottom:8px}',
        'body:not(.dark) .amd2-card{background:#f8fafc;border:1px solid #e2e8f0}',
        '.dark .amd2-card{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.07)}',
        '.amd2-ai{border-radius:10px;padding:12px 14px}',
        'body:not(.dark) .amd2-ai{background:#eff6ff;border:1px solid #bfdbfe}',
        '.dark .amd2-ai{background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.15)}',
        '.amd2-ai p{margin:0;font-size:13px;line-height:1.6}',
        '.amd2-tag{display:inline-block;padding:3px 10px;border-radius:10px;font-size:11px;font-weight:600;margin:2px}',
        '.amd2-tg{background:rgba(34,197,94,.12);color:#16a34a}.dark .amd2-tg{color:#4ade80}',
        '.amd2-tr{background:rgba(239,68,68,.1);color:#dc2626}.dark .amd2-tr{color:#fca5a5}',
        '.amd2-stat-badge{display:inline-block;padding:3px 10px;border-radius:10px;font-size:11px;font-weight:700}',
        '.amd2-sb-g{background:rgba(34,197,94,.14);color:#16a34a}.dark .amd2-sb-g{color:#4ade80}',
        '.amd2-sb-y{background:rgba(234,179,8,.14);color:#ca8a04}.dark .amd2-sb-y{color:#facc15}',
        '.amd2-sb-r{background:rgba(239,68,68,.14);color:#dc2626}.dark .amd2-sb-r{color:#fca5a5}',
        '.amd2-sb-b{background:rgba(59,130,246,.14);color:#2563eb}.dark .amd2-sb-b{color:#93c5fd}',
        '.amd2-badge{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:700;margin:3px;letter-spacing:.3px}',
        'body:not(.dark) .amd2-badge{background:linear-gradient(135deg,#fef3c7,#fde68a);border:1px solid #f59e0b;color:#78350f}',
        '.dark .amd2-badge{background:linear-gradient(135deg,rgba(251,191,36,.15),rgba(245,158,11,.1));border:1px solid rgba(251,191,36,.3);color:#fbbf24}',
        '.amd2-btn{padding:8px 14px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;border:none;transition:all .15s}',
        'body:not(.dark) .amd2-btn{background:#f1f5f9;color:#475569;border:1px solid #e2e8f0}',
        '.dark .amd2-btn{background:rgba(255,255,255,.07);color:#e2e8f0;border:1px solid rgba(255,255,255,.1)}',
        '.amd2-btn:hover{transform:translateY(-1px);opacity:.85}',
        '.amd2-btn-p{background:linear-gradient(135deg,#6366f1,#8b5cf6)!important;color:#fff!important;border:none!important}',
        '.amd2-prog{height:6px;border-radius:3px;overflow:hidden;margin-top:3px}',
        'body:not(.dark) .amd2-prog{background:#e2e8f0}.dark .amd2-prog{background:rgba(255,255,255,.08)}',
        '.amd2-pf{height:100%;border-radius:3px;transition:width .4s}',
        '.amd2-x{background:none;border:none;font-size:20px;cursor:pointer;color:inherit;opacity:.5;padding:4px 8px;border-radius:6px}',
        '.amd2-x:hover{opacity:1;background:rgba(128,128,128,.12)}',
        '.amd2-meta{display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:14px}',
        '.amd2-mi{font-size:12px;padding:6px 10px;border-radius:6px}',
        'body:not(.dark) .amd2-mi{background:#f8fafc;border:1px solid #e2e8f0}',
        '.dark .amd2-mi{background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.06)}',
        '.amd2-mi span{display:block;font-size:10px;text-transform:uppercase;opacity:.5;margin-bottom:2px}',
        '.amd2-bars{display:flex;align-items:flex-end;gap:6px;height:48px;margin-top:6px}',
        '.amd2-bc{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px}',
        '.amd2-bar{width:100%;border-radius:3px 3px 0 0;min-height:3px;transition:height .4s}',
        '.amd2-bl{font-size:9px;opacity:.5}',
        '.amd2-auto{border-radius:10px;padding:12px 14px}',
        'body:not(.dark) .amd2-auto{background:#f0fdf4;border:1px solid #bbf7d0}',
        '.dark .amd2-auto{background:rgba(34,197,94,.06);border:1px solid rgba(34,197,94,.18)}',
        '.amd2-al{padding:6px 0;border-bottom:1px solid rgba(128,128,128,.1);display:flex;gap:8px;align-items:flex-start;font-size:12px}',
        '.amd2-al:last-child{border-bottom:none}',
        '.amd2-al-icon{width:24px;height:24px;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:12px;flex-shrink:0;background:rgba(99,102,241,.12)}',
        '.amd2-al-title{font-weight:600;font-size:12px}',
        '.amd2-al-body{font-size:11px;opacity:.6;margin-top:1px}',
        '.amd2-al-date{font-size:10px;opacity:.4;margin-left:auto;white-space:nowrap;align-self:center}',
        '.amd2-acts{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}',
        '.amd2-acts .amd2-btn{flex:1;min-width:90px;text-align:center}',
        '.amd2-pi{width:100%;padding:7px 10px;border-radius:6px;font-size:13px;box-sizing:border-box;outline:none;margin-top:4px}',
        'body:not(.dark) .amd2-pi{background:#fff;border:1px solid #e2e8f0;color:#1e293b}',
        '.dark .amd2-pi{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);color:#e2e8f0}',
        '.amd2-pl{font-size:10px;font-weight:600;text-transform:uppercase;margin-top:8px;opacity:.55}',
        '.amd2-sale-row{display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid rgba(128,128,128,.08);font-size:12px;gap:8px}',
        '.amd2-sale-row:last-child{border-bottom:none}',
        '.amd2-sale-empty{text-align:center;font-size:12px;opacity:.55;padding:14px 0}',
        '.amd2-dsgvo-row{display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid rgba(128,128,128,.1);font-size:12px}',
        '.amd2-dsgvo-row:last-child{border-bottom:none}',
        '.amd2-dsgvo-ok{color:#16a34a;font-weight:700}.dark .amd2-dsgvo-ok{color:#4ade80}',
        '.amd2-dsgvo-no{color:#dc2626;font-weight:700}.dark .amd2-dsgvo-no{color:#fca5a5}',
        '.amd2-dsgvo-sub{font-size:11px;opacity:.55;padding:2px 0 6px 12px;border-bottom:1px solid rgba(128,128,128,.06)}',
        '.amd2-skel{border-radius:8px;animation:amd2p 1.2s infinite}',
        'body:not(.dark) .amd2-skel{background:#f1f5f9}.dark .amd2-skel{background:rgba(255,255,255,.05)}',
        '@keyframes amd2p{0%,100%{opacity:1}50%{opacity:.4}}',
        '@media(max-width:520px){.amd2-grid{grid-template-columns:repeat(2,1fr)}.amd2-meta{grid-template-columns:1fr}.amd2-acts .amd2-btn{flex:1 1 100%}}'
    ].join('');
    document.head.appendChild(s);
}

var BADGES=[
    {id:'gruender',icon:'\uD83E\uDD47',label:'Gr\u00fcnder'},{id:'experte',icon:'\uD83C\uDF93',label:'Experte'},
    {id:'einsteiger',icon:'\uD83C\uDF31',label:'Einsteiger'},{id:'vip',icon:'\u2B50',label:'VIP'},
    {id:'top_learner',icon:'\uD83C\uDFC6',label:'Top Learner'},{id:'premium',icon:'\uD83D\uDC8E',label:'Premium'},
    {id:'mentor',icon:'\uD83E\uDDD1\u200D\uD83C\uDFEB',label:'Mentor'},{id:'pioneer',icon:'\uD83D\uDE80',label:'Pioneer'}
];
var SALE_STATUS={pending:{c:'#f59e0b',l:'Ausstehend'},approved:{c:'#22c55e',l:'Genehmigt'},paid:{c:'#16a34a',l:'Ausgezahlt'},refunded:{c:'#ef4444',l:'Erstattet'},reversed:{c:'#ef4444',l:'Storniert'},chargeback:{c:'#dc2626',l:'Chargeback'}};

function esc(s){return H?.esc?H.esc(s):String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')}
function toUTC(d){if(!d)return null;var s=String(d).trim();if(s.indexOf('Z')>-1||s.indexOf('+')>-1||/\-\d{2}:\d{2}$/.test(s))return s;return s.replace(' ','T')+'Z'}
function fmtDate(d){return d?new Date(toUTC(d)).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit',second:'2-digit'}):'\u2013'}
function fmtShort(d){return d?new Date(toUTC(d)).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}):'\u2013'}
function fmtRel(d){if(!d)return'';try{var dt=new Date(toUTC(d));return dt.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})}catch(e){return''}}
function daysSince(d){return d?Math.floor((Date.now()-new Date(toUTC(d)))/864e5):999}
function calcScore(t,v14){return Math.min(100,Math.min((t.total_posts||0)*5,30)+Math.min((t.total_chats||0)*2,20)+Math.min((t.total_comments||0)*3,15)+Math.min((t.webinars||0)*10,20)+Math.min((v14||0)*3,15))}
function getStatus(score,ds){if(ds>=999)return{c:'r',l:'Nie eingeloggt'};if(score>=70)return{c:'g',l:'Sehr aktiv'};if(score>=35)return{c:'g',l:'Aktiv'};if(ds<=3)return{c:'b',l:'Online'};if(ds<=7)return{c:'y',l:'Wenig aktiv'};if(ds<=14)return{c:'y',l:'Abnehmend'};return{c:'r',l:'Inaktiv ('+ds+'d)'}}
function eur(v){return (parseFloat(v)||0).toFixed(2).replace('.',',')+' \u20ac'}

window.showMemberDetailV2=async function(memberId){
    document.getElementById('amd2')?.remove();
    injectCSS();
    var ov=document.createElement('div');ov.id='amd2';
    ov.innerHTML='<div id="amd2-box"><div class="amd2-hd"><div class="amd2-skel" style="height:20px;width:180px"></div><button class="amd2-x">\u2715</button></div><div class="amd2-bd"><div class="amd2-skel" style="height:300px"></div></div></div>';
    document.body.appendChild(ov);
    ov.querySelector('.amd2-x').onclick=function(){ov.remove()};
    ov.onclick=function(e){if(e.target===ov)ov.remove()};
    document.addEventListener('keydown',function onE(e){if(e.key==='Escape'){ov.remove();document.removeEventListener('keydown',onE)}});
    var [detail,insight]=await Promise.all([
        API.get('/admin/members/'+memberId+'/detail'),
        API.get('/admin/members/'+memberId+'/insight').catch(function(){return null})
    ]);
    if(!detail?.member){ov.querySelector('.amd2-bd').innerHTML='<p style="color:#f87171">Nicht gefunden.</p>';return}
    renderDetail(detail,insight,ov,memberId);
};

function renderDetail(d,ins,ov,mid){
    var m=d.member,g=d.gamification||{},act=d.activity||{},dsgvo=d.dsgvo||{};
    var ai=ins?.analysis||{},beh=ins?.behavior||{},auto=ins?.auto_actions||[];
    var t=beh.totals||{};
    var name=((m.first_name||'')+' '+(m.last_name||'')).trim()||m.name||m.email;
    var score=calcScore(t,beh.videos_14d||0);
    var ds=daysSince(m.last_login_at);
    var status=getStatus(score,ds);

    ov.querySelector('.amd2-hd').innerHTML=
        '<div style="min-width:0;flex:1"><h3 style="margin:0;font-size:17px;overflow:hidden;text-overflow:ellipsis">'+esc(name)+'</h3>'+
        '<p style="margin:2px 0 0;font-size:12px;opacity:.6;overflow:hidden;text-overflow:ellipsis">'+esc(m.email)+'</p></div>'+
        '<div style="display:flex;align-items:center;gap:6px;flex-shrink:0">'+
        '<span class="amd2-stat-badge amd2-sb-'+status.c+'">'+esc(status.l)+'</span>'+
        '<button class="amd2-x">\u2715</button></div>';
    ov.querySelector('.amd2-x').onclick=function(){ov.remove()};

    var bd=ov.querySelector('.amd2-bd'),html='';
    html+='<div class="amd2-meta">'+mi('Registriert',fmtShort(m.created_at))+mi('Letzter Login',fmtShort(m.last_login_at))+
        mi('IP-Adresse',m.registration_ip||'\u2013')+mi('Level',(m.access_level||'free').toUpperCase())+'</div>';
    html+='<div class="amd2-grid">'+st(score+'%','Engagement')+st(act.posts_count||0,'Posts')+
        st(act.comments_count||0,'Kommentare')+st(ds<999?ds+'d':'\u2013','Letzter Login')+'</div>';

    html+=renderChart(beh.act_weekly||[]);

    if(ai.profile){
        html+='<div class="amd2-sec"><p class="amd2-sh">\uD83E\uDD16 KI-Analyse</p><div class="amd2-ai"><p>'+esc(ai.profile)+'</p>';
        var tags='';
        (ai.strengths||[]).forEach(function(s){tags+='<span class="amd2-tag amd2-tg">\u2713 '+esc(s)+'</span>'});
        (ai.risks||[]).forEach(function(s){tags+='<span class="amd2-tag amd2-tr">\u26A0 '+esc(s)+'</span>'});
        if(tags)html+='<div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:4px">'+tags+'</div>';
        html+='</div></div>';
    }

    // v3.1: Affiliate-Käufe-Sektion (Lite-Hauptfeature)
    html+=renderAffiliateSales(d.affiliate_sales||[],d.affiliate_summary||{});

    html+=renderAutopilot(auto);

    html+='<div class="amd2-sec"><p class="amd2-sh">\u26A1 Aktionen</p><div class="amd2-acts">'+
        '<button class="amd2-btn amd2-btn-p" data-act="push">\uD83D\uDD14 Push senden</button>'+
        '<button class="amd2-btn" data-act="mail">\u2709\uFE0F E-Mail</button>'+
        '<button class="amd2-btn" data-act="login">\uD83D\uDD11 Einloggen als</button>'+
        '</div><div id="amd2-action-area"></div></div>';

    if(d.courses&&d.courses.length){
        html+='<div class="amd2-sec"><p class="amd2-sh">\uD83D\uDCDA Kurs-Fortschritt</p>';
        d.courses.slice(0,5).forEach(function(c){
            var p=Math.min(100,parseInt(c.progress_percent)||0),col=c.completed?'#22c55e':p>50?'#6366f1':'#f97316';
            html+='<div style="margin-bottom:6px"><div style="display:flex;justify-content:space-between;font-size:13px"><span>'+esc(c.title)+'</span><span style="font-weight:600">'+p+'%'+(c.completed?' \u2713':'')+'</span></div>'+
                '<div class="amd2-prog"><div class="amd2-pf" style="width:'+p+'%;background:'+col+'"></div></div></div>';
        });
        html+='</div>';
    }

    html+='<div class="amd2-sec"><p class="amd2-sh">\uD83C\uDFC6 Gamification & Badges</p><div class="amd2-card">'+
        '<div style="display:flex;gap:16px;flex-wrap:wrap;font-size:13px;margin-bottom:10px">'+
        gm('\uD83C\uDF1F','XP',g.xp_total)+gm('\uD83D\uDCC8','Level',g.level)+gm('\uD83D\uDD25','Streak',g.streak_days+'d')+gm('\uD83C\uDFC5','Punkte',g.points)+'</div>';
    var badges=g.badges||[];
    html+='<div id="amd2-badges" style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:10px">';
    if(badges.length){badges.forEach(function(b){
        var bObj=typeof b==='string'?{id:b}:b;
        var def=BADGES.find(function(x){return x.id===bObj.id})||{icon:'\uD83C\uDFC5',label:bObj.name||bObj.id||'Badge'};
        html+='<span class="amd2-badge">'+def.icon+' '+esc(def.label)+' <button style="background:none;border:none;cursor:pointer;font-size:10px;opacity:.5;padding:0 0 0 4px" class="amd2-badge-rm" data-bid="'+esc(bObj.id)+'">\u2715</button></span>';
    })}else{html+='<span style="font-size:12px;opacity:.5">Keine Badges</span>'}
    html+='</div><div style="display:flex;gap:6px;flex-wrap:wrap"><select class="form-input" id="amd2-badge-sel" style="flex:1;min-width:120px;font-size:12px;padding:6px 10px">';
    BADGES.forEach(function(b){html+='<option value="'+b.id+'">'+b.icon+' '+b.label+'</option>'});
    html+='</select><button class="amd2-btn amd2-btn-p" id="amd2-badge-add" style="font-size:11px">\uD83C\uDFC5 Vergeben</button></div></div></div>';

    html+='<div class="amd2-sec"><p class="amd2-sh">\uD83C\uDF81 Punkte schenken</p><div class="amd2-card">'+
        '<div style="display:flex;gap:8px;flex-wrap:wrap">'+
        '<input class="form-input" id="amd2-pts-amt" type="number" placeholder="z.B. 50" style="width:80px;flex:none;font-size:12px;padding:6px 10px">'+
        '<input class="form-input" id="amd2-pts-reason" placeholder="Grund (z.B. Willkommensbonus)" style="flex:1;min-width:120px;font-size:12px;padding:6px 10px">'+
        '<button class="amd2-btn amd2-btn-p" id="amd2-pts-send" style="font-size:11px">\uD83C\uDF81 Vergeben</button></div></div></div>';

    var login=dsgvo.login||{},consents=dsgvo.consents||[];
    var regIp=login.registration_ip||'\u2013';
    var tosC=consents.find(function(c){return c.consent_type==='tos'&&c.action==='accepted'});
    var dsC=consents.find(function(c){return c.consent_type==='datenschutz'&&c.action==='accepted'});
    var consentDate=tosC?tosC.created_at:(dsC?dsC.created_at:(login.tos_accepted_at||login.registered_at));
    var consentIp=tosC?tosC.ip_address:(dsC?dsC.ip_address:regIp);
    var consentVer=tosC?tosC.version:(dsC?dsC.version:'bei Registrierung');
    var pushC=consents.find(function(c){return c.consent_type==='push'&&c.action==='accepted'});
    var pushOb=dsgvo.push;
    var isPushU=m.email&&m.email.indexOf('push_')===0&&m.email.indexOf('@subscriber.')>0;
    var pushDate=pushC?pushC.created_at:(pushOb?pushOb.subscribed_at:(isPushU?login.registered_at:null));
    var pushIp=pushC?pushC.ip_address:(isPushU?regIp:null);
    var aiC=consents.find(function(c){return c.consent_type==='ai_profiling'&&c.action==='accepted'});

    html+='<div class="amd2-sec"><p class="amd2-sh">\uD83D\uDD12 DSGVO-Dokumentation</p><div class="amd2-card">';
    html+='<div class="amd2-dsgvo-row"><span>Registrierung</span><span>'+fmtDate(login.registered_at)+'</span></div>';
    html+='<div class="amd2-dsgvo-row"><span>Registrierungs-IP</span><span style="font-family:monospace;font-size:11px">'+esc(regIp)+'</span></div>';
    html+='<div class="amd2-dsgvo-row"><span>Name bei Registrierung</span><span>'+esc(name)+'</span></div>';
    if(consentDate){html+='<div class="amd2-dsgvo-row"><span>AGB & Datenschutz akzeptiert</span><span class="amd2-dsgvo-ok">\u2713 '+fmtDate(consentDate)+'</span></div>';
        html+='<div class="amd2-dsgvo-sub">IP: '+esc(consentIp)+' \u00b7 Version: '+esc(consentVer)+'</div>';
    }else{html+='<div class="amd2-dsgvo-row"><span>AGB & Datenschutz akzeptiert</span><span class="amd2-dsgvo-no">\u2717 Kein Nachweis</span></div>'}
    if(aiC){html+='<div class="amd2-dsgvo-row"><span>KI-Tracking akzeptiert</span><span class="amd2-dsgvo-ok">\u2713 '+fmtDate(aiC.created_at)+'</span></div>';
        html+='<div class="amd2-dsgvo-sub">IP: '+esc(aiC.ip_address)+' \u00b7 Version: '+esc(aiC.version)+'</div>';
    }else{html+='<div class="amd2-dsgvo-row"><span>KI-Tracking akzeptiert</span><span class="amd2-dsgvo-no">\u2717 Nicht akzeptiert</span></div>'}
    if(pushDate){html+='<div class="amd2-dsgvo-row"><span>Push-Benachrichtigungen</span><span class="amd2-dsgvo-ok">\u2713 '+fmtDate(pushDate)+'</span></div>';
        if(pushIp)html+='<div class="amd2-dsgvo-sub">IP: '+esc(pushIp)+'</div>';
    }else{html+='<div class="amd2-dsgvo-row"><span>Push-Benachrichtigungen</span><span class="amd2-dsgvo-no">\u2717 Nicht abonniert</span></div>'}
    html+='<div class="amd2-dsgvo-row"><span>Letzter Login</span><span>'+fmtDate(login.last_login_at)+'</span></div>';
    html+='</div></div>';

    bd.innerHTML=html;
    bindActions(mid,name,badges,ov);
}

function renderAffiliateSales(sales,sum){
    var hd='\uD83D\uDCB0 K\u00e4ufe';
    var cnt=(sum&&sum.count)||0;
    if(cnt){hd+=' \u00b7 '+cnt+' \u00b7 <span style="color:#16a34a">'+eur(sum.total_commission)+' Provision</span>'}
    if(!sales||!sales.length){
        return '<div class="amd2-sec"><p class="amd2-sh">'+hd+'</p><div class="amd2-card"><div class="amd2-sale-empty">Noch keine K\u00e4ufe \u00fcber Affiliate-Links.</div></div></div>';
    }
    var rows=sales.slice(0,10).map(function(s){
        var stat=SALE_STATUS[s.status]||{c:'#94a3b8',l:s.status};
        return '<div class="amd2-sale-row">'+
            '<div style="flex:1;min-width:0"><div style="font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+esc(s.product_name||s.product_id||'\u2013')+'</div>'+
            '<div style="opacity:.55;font-size:11px;margin-top:2px">'+fmtRel(s.created_at)+' \u00b7 '+eur(s.sale_amount)+' \u00b7 <span style="color:'+stat.c+';font-weight:600">'+esc(stat.l)+'</span></div></div>'+
            '<div style="font-weight:700;color:#16a34a;white-space:nowrap">'+eur(s.commission_amount)+'</div></div>';
    }).join('');
    return '<div class="amd2-sec"><p class="amd2-sh">'+hd+'</p><div class="amd2-card" style="padding:6px 14px">'+rows+'</div></div>';
}

function renderChart(w){
    if(!w||!w.length)return '';
    var max=1,weeks=[0,0,0,0];
    w.forEach(function(r){var i=3-parseInt(r.week_ago||0);if(i>=0&&i<4){weeks[i]=(parseInt(r.posts)||0)+(parseInt(r.chats)||0)+(parseInt(r.comments)||0);if(weeks[i]>max)max=weeks[i]}});
    var labels=['W-3','W-2','W-1','Aktuell'];
    var bars=weeks.map(function(v,i){var h=Math.round(v/max*40)+4;return '<div class="amd2-bc"><div class="amd2-bar" style="height:'+h+'px;background:'+(i===3?'#6366f1':'rgba(99,102,241,.3)')+'"></div><div class="amd2-bl">'+labels[i]+'</div></div>'}).join('');
    return '<div class="amd2-sec"><p class="amd2-sh">\uD83D\uDCC8 Aktivit\u00e4t (4 Wochen)</p><div class="amd2-bars">'+bars+'</div></div>';
}

function renderAutopilot(auto){
    var icons={push:'\uD83D\uDD14',chat:'\uD83D\uDCAC',email:'\u2709\uFE0F'};
    if(!auto||!auto.length){
        return '<div class="amd2-sec"><p class="amd2-sh">\u26A1 KI-Autopilot</p>'+
        '<div class="amd2-auto"><div style="display:flex;align-items:center;gap:8px;margin-bottom:6px"><span>\u26A1</span><b style="font-size:13px">Automatisch aktiv</b></div>'+
        '<p style="font-size:12px;opacity:.6;margin:0">Die KI \u00fcberwacht dieses Mitglied und sendet bei Bedarf automatisch Push, Chat oder E-Mail. Bisher keine Aktionen n\u00f6tig.</p></div></div>';
    }
    var items=auto.slice(0,5).map(function(a){
        return '<div class="amd2-al"><div class="amd2-al-icon">'+(icons[a.action_type]||'\uD83D\uDCE8')+'</div>'+
        '<div style="flex:1;min-width:0"><div class="amd2-al-title">'+esc(a.title)+'</div>'+
        (a.body?'<div class="amd2-al-body">'+esc(String(a.body).substring(0,80))+'</div>':'')+
        '</div><div class="amd2-al-date">'+fmtRel(a.created_at)+'</div></div>';
    }).join('');
    return '<div class="amd2-sec"><p class="amd2-sh">\u26A1 KI-Autopilot</p>'+
        '<div class="amd2-auto"><div style="display:flex;align-items:center;gap:8px;margin-bottom:8px"><span>\u26A1</span><b style="font-size:13px">'+auto.length+' automatische Aktionen</b></div>'+items+'</div></div>';
}

function bindActions(mid,name,currentBadges,ov){
    document.getElementById('amd2-badge-add')?.addEventListener('click',async function(){
        var sel=document.getElementById('amd2-badge-sel');if(!sel)return;
        var bid=sel.value;
        if(currentBadges.some(function(b){return(typeof b==='string'?b:b.id)===bid})){Toast.error('Badge bereits vergeben');return}
        var nb=currentBadges.slice();nb.push({id:bid,given_at:new Date().toISOString(),given_by:'admin'});
        var res=await API.patch('/admin/members/'+mid+'/gamification',{badges_earned:JSON.stringify(nb)});
        if(res){Toast.success('Badge vergeben!');showMemberDetailV2(mid)}
    });
    ov.querySelectorAll('.amd2-badge-rm').forEach(function(btn){btn.addEventListener('click',async function(e){
        e.stopPropagation();var bid=btn.dataset.bid;
        var nb=currentBadges.filter(function(b){return(typeof b==='string'?b:b.id)!==bid});
        var res=await API.patch('/admin/members/'+mid+'/gamification',{badges_earned:JSON.stringify(nb)});
        if(res){Toast.success('Badge entfernt');showMemberDetailV2(mid)}
    })});
    document.getElementById('amd2-pts-send')?.addEventListener('click',async function(){
        var pts=parseInt(document.getElementById('amd2-pts-amt')?.value);
        var reason=(document.getElementById('amd2-pts-reason')?.value||'').trim();
        if(!pts||pts<1){Toast.error('Punkte eingeben');return}
        if(!reason){Toast.error('Grund eingeben');return}
        var res=await API.post('/admin/gamification/award-points',{user_id:parseInt(mid),points:pts,reason:reason});
        if(res){Toast.success(pts+' Punkte vergeben!');document.getElementById('amd2-pts-amt').value='';document.getElementById('amd2-pts-reason').value=''}
    });
    ov.querySelectorAll('.amd2-acts .amd2-btn').forEach(function(btn){btn.addEventListener('click',function(){
        var a=btn.dataset.act;
        if(a==='push')startPush(mid);
        else if(a==='mail'){
            var subj=prompt('Betreff?','Hallo '+name+'!');if(!subj)return;
            var msg=prompt('Nachricht?');if(!msg)return;
            API.post('/admin/members/'+mid+'/mail',{subject:subj,message:msg}).then(function(){Toast.success('E-Mail gesendet!')}).catch(function(){Toast.error('Fehler')});
        }else if(a==='login'){
            API.post('/admin/members/'+mid+'/login-as').then(function(r){if(r&&r.token)window.open(r.url+'?imp_token='+encodeURIComponent(r.token),'_blank')}).catch(function(){Toast.error('Login fehlgeschlagen')});
        }
    })});
}

async function startPush(mid){
    var area=document.getElementById('amd2-action-area');if(!area||document.getElementById('amd2-push'))return;
    var wrap=document.createElement('div');wrap.id='amd2-push';wrap.className='amd2-card';wrap.style.marginTop='10px';
    wrap.innerHTML='<p style="font-size:12px;font-weight:600;margin:0">\u26A1 KI generiert Vorschlag...</p>';
    area.appendChild(wrap);
    var s;try{s=await API.post('/admin/members/'+mid+'/ai-push',{send:false})}catch(e){wrap.innerHTML='<p style="color:#f87171;font-size:12px;margin:0">Fehler.</p>';return}
    wrap.innerHTML='<p class="amd2-pl">Titel</p><input class="amd2-pi" id="amd2-pt" maxlength="50" value="'+esc(s.title||'')+'">'+
        '<p class="amd2-pl">Nachricht</p><input class="amd2-pi" id="amd2-pb2" maxlength="100" value="'+esc(s.body||'')+'">'+
        '<div style="display:flex;gap:8px;margin-top:10px"><button class="amd2-btn amd2-btn-p" id="amd2-ps" style="flex:1">\uD83D\uDE80 Senden</button>'+
        '<button class="amd2-btn" id="amd2-pc">Abbrechen</button></div>';
    document.getElementById('amd2-pc').onclick=function(){wrap.remove()};
    document.getElementById('amd2-ps').onclick=async function(){
        var ti=(document.getElementById('amd2-pt').value||'').trim();
        var bo=(document.getElementById('amd2-pb2').value||'').trim();
        if(!ti||!bo){Toast.error('Titel und Text erforderlich.');return}
        this.disabled=true;this.textContent='Sende...';
        try{await API.post('/admin/members/'+mid+'/ai-push',{send:true,title:ti,body:bo,url:s.url||'/community'});
            wrap.innerHTML='<p style="color:#22c55e;font-weight:600;font-size:13px;margin:0;text-align:center;padding:10px 0">\u2713 Push gesendet!</p>';
            Toast.success('Push gesendet!')
        }catch(e){Toast.error('Fehler.');this.disabled=false;this.innerHTML='\uD83D\uDE80 Senden'}
    };
}

function st(v,l){return '<div class="amd2-st"><div class="amd2-sv">'+esc(String(v))+'</div><div class="amd2-sl">'+esc(l)+'</div></div>'}
function mi(l,v){return '<div class="amd2-mi"><span>'+esc(l)+'</span><strong>'+esc(String(v))+'</strong></div>'}
function gm(icon,l,v){return '<div>'+icon+' <span style="opacity:.6">'+esc(l)+'</span> <strong>'+esc(String(v))+'</strong></div>'}

})();
