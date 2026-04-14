/**
 * admin-member-detail-v2.js v2.3
 * v2.3: UTC-Timezone-Fix, KI-Tracking (ai_profiling) Nachweis, Push-Status f\u00fcr Push-Subscriber
 * v2.2: AGB+Datenschutz zusammengelegt, Push-Consent-Tracking
 */
(function(){

var CSS_ID = 'amd2-css';
function injectCSS() {
    if (document.getElementById(CSS_ID)) return;
    var s = document.createElement('style'); s.id = CSS_ID;
    s.textContent = [
        '#amd2{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.6);padding:12px;animation:amd2f .2s}',
        '@keyframes amd2f{from{opacity:0}to{opacity:1}}',
        '#amd2-box{width:100%;max-width:620px;max-height:90vh;overflow-y:auto;border-radius:14px;scrollbar-width:thin}',
        'body:not(.dark) #amd2-box{background:#fff;border:1px solid #e2e8f0;color:#1e293b;box-shadow:0 16px 48px rgba(0,0,0,.2)}',
        '.dark #amd2-box{background:#131625;border:1px solid rgba(255,255,255,.08);color:#e2e8f0}',
        '.amd2-hd{padding:16px 20px;display:flex;justify-content:space-between;align-items:flex-start;position:sticky;top:0;z-index:2;border-radius:14px 14px 0 0}',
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
        '.amd2-badge{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:700;margin:3px;letter-spacing:.3px}',
        'body:not(.dark) .amd2-badge{background:linear-gradient(135deg,#fef3c7,#fde68a);border:1px solid #f59e0b;color:#78350f;box-shadow:0 1px 3px rgba(245,158,11,.2)}',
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
        '.amd2-dsgvo-row{display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid rgba(128,128,128,.1);font-size:12px}',
        '.amd2-dsgvo-row:last-child{border-bottom:none}',
        '.amd2-dsgvo-ok{color:#16a34a;font-weight:700}.dark .amd2-dsgvo-ok{color:#4ade80}',
        '.amd2-dsgvo-no{color:#dc2626;font-weight:700}.dark .amd2-dsgvo-no{color:#fca5a5}',
        '.amd2-dsgvo-sub{font-size:11px;opacity:.55;padding:2px 0 6px 12px;border-bottom:1px solid rgba(128,128,128,.06)}',
        '.amd2-skel{border-radius:8px;animation:amd2p 1.2s infinite}',
        'body:not(.dark) .amd2-skel{background:#f1f5f9}.dark .amd2-skel{background:rgba(255,255,255,.05)}',
        '@keyframes amd2p{0%,100%{opacity:1}50%{opacity:.4}}',
        '@media(max-width:520px){.amd2-grid{grid-template-columns:repeat(2,1fr)}.amd2-meta{grid-template-columns:1fr}}'
    ].join('');
    document.head.appendChild(s);
}

var BADGES = [
    {id:'gruender',icon:'\uD83E\uDD47',label:'Gr\u00fcnder'},
    {id:'experte',icon:'\uD83C\uDF93',label:'Experte'},
    {id:'einsteiger',icon:'\uD83C\uDF31',label:'Einsteiger'},
    {id:'vip',icon:'\u2B50',label:'VIP'},
    {id:'top_learner',icon:'\uD83C\uDFC6',label:'Top Learner'},
    {id:'premium',icon:'\uD83D\uDC8E',label:'Premium'},
    {id:'mentor',icon:'\uD83E\uDDD1\u200D\uD83C\uDFEB',label:'Mentor'},
    {id:'pioneer',icon:'\uD83D\uDE80',label:'Pioneer'}
];

function esc(s){return H?.esc?H.esc(s):String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')}

// v2.3: UTC-Fix — MySQL liefert Daten ohne Z-Suffix, JS muss UTC annehmen
function toUTC(d){
    if(!d) return null;
    var s=String(d).trim();
    if(s.indexOf('Z')>-1||s.indexOf('+')>-1||/\-\d{2}:\d{2}$/.test(s)) return s;
    return s.replace(' ','T')+'Z';
}
function fmtDate(d){return d?new Date(toUTC(d)).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit',second:'2-digit'}):'\u2013'}
function fmtShort(d){return d?new Date(toUTC(d)).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}):'\u2013'}

window.showMemberDetailV2 = async function(memberId){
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
    var m=d.member,g=d.gamification||{},cr=d.credits||{},act=d.activity||{},dsgvo=d.dsgvo||{};
    var ai=ins?.analysis||{};
    var name=((m.first_name||'')+' '+(m.last_name||'')).trim()||m.name||m.email;

    ov.querySelector('.amd2-hd').innerHTML=
        '<div><h3 style="margin:0;font-size:17px;">'+esc(name)+'</h3>'+
        '<p style="margin:2px 0 0;font-size:12px;opacity:.6">'+esc(m.email)+'</p></div>'+
        '<div style="display:flex;align-items:center;gap:6px;">'+
        '<span class="badge '+(m.status==='active'?'badge-success':m.status==='banned'?'badge-danger':'badge-warning')+'">'+esc(m.status||'active')+'</span>'+
        '<button class="amd2-x">\u2715</button></div>';
    ov.querySelector('.amd2-x').onclick=function(){ov.remove()};

    var bd=ov.querySelector('.amd2-bd'),html='';
    html+='<div class="amd2-meta">'+mi('Registriert',fmtShort(m.created_at))+mi('Letzter Login',fmtShort(m.last_login_at))+
        mi('IP-Adresse',m.registration_ip||'\u2013')+mi('Level',(m.access_level||'free').toUpperCase())+'</div>';
    html+='<div class="amd2-grid">'+st(act.posts_count||0,'Posts')+st(act.comments_count||0,'Kommentare')+
        st(act.chat_messages||0,'KI-Chats')+st(act.courses_enrolled||0,'Kurse')+'</div>';

    if(ai.profile){
        html+='<div class="amd2-sec"><p class="amd2-sh">\uD83E\uDD16 KI-Analyse</p><div class="amd2-ai"><p>'+esc(ai.profile)+'</p>';
        var tags='';
        (ai.strengths||[]).forEach(function(s){tags+='<span class="amd2-tag amd2-tg">\u2713 '+esc(s)+'</span>'});
        (ai.risks||[]).forEach(function(s){tags+='<span class="amd2-tag amd2-tr">\u26A0 '+esc(s)+'</span>'});
        if(tags)html+='<div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:4px">'+tags+'</div>';
        html+='</div></div>';
    }

    if(d.courses&&d.courses.length){
        html+='<div class="amd2-sec"><p class="amd2-sh">\uD83D\uDCDA Kurs-Fortschritt</p>';
        d.courses.slice(0,5).forEach(function(c){
            var p=Math.min(100,parseInt(c.progress_percent)||0),col=c.completed?'#22c55e':p>50?'#6366f1':'#f97316';
            html+='<div style="margin-bottom:6px"><div style="display:flex;justify-content:space-between;font-size:13px"><span>'+esc(c.title)+'</span><span style="font-weight:600">'+p+'%'+(c.completed?' \u2713':'')+'</span></div>'+
                '<div class="amd2-prog"><div class="amd2-pf" style="width:'+p+'%;background:'+col+'"></div></div></div>';
        });
        html+='</div>';
    }

    // Gamification + Badges
    html+='<div class="amd2-sec"><p class="amd2-sh">\uD83C\uDFC6 Gamification & Badges</p><div class="amd2-card">'+
        '<div style="display:flex;gap:16px;flex-wrap:wrap;font-size:13px;margin-bottom:10px">'+
        gm('\uD83C\uDF1F','XP',g.xp_total)+gm('\uD83D\uDCC8','Level',g.level)+gm('\uD83D\uDD25','Streak',g.streak_days+'d')+gm('\uD83C\uDFC5','Punkte',g.points)+'</div>';
    var badges=g.badges||[];
    html+='<div id="amd2-badges" style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:10px">';
    if(badges.length){badges.forEach(function(b){
        var bObj=typeof b==='string'?{id:b}:b;
        var def=BADGES.find(function(x){return x.id===bObj.id})||{icon:'\uD83C\uDFC5',label:bObj.name||bObj.id||'Badge'};
        html+='<span class="amd2-badge">'+def.icon+' '+esc(def.label)+' <button style="background:none;border:none;cursor:pointer;font-size:10px;opacity:.5;padding:0 0 0 4px" class="amd2-badge-rm" data-bid="'+esc(bObj.id)+'">\u2715</button></span>';
    })}else{html+='<span style="font-size:12px;opacity:.5">Keine Badges</span>';}
    html+='</div><div style="display:flex;gap:6px;flex-wrap:wrap"><select class="form-input" id="amd2-badge-sel" style="flex:1;min-width:120px;font-size:12px;padding:6px 10px">';
    BADGES.forEach(function(b){html+='<option value="'+b.id+'">'+b.icon+' '+b.label+'</option>'});
    html+='</select><button class="amd2-btn amd2-btn-p" id="amd2-badge-add" style="font-size:11px">\uD83C\uDFC5 Vergeben</button></div></div></div>';

    // Punkte
    html+='<div class="amd2-sec"><p class="amd2-sh">\uD83C\uDF81 Punkte schenken</p><div class="amd2-card">'+
        '<div style="display:flex;gap:8px;flex-wrap:wrap">'+
        '<input class="form-input" id="amd2-pts-amt" type="number" placeholder="z.B. 50" style="width:80px;flex:none;font-size:12px;padding:6px 10px">'+
        '<input class="form-input" id="amd2-pts-reason" placeholder="Grund (z.B. Willkommensbonus)" style="flex:1;min-width:120px;font-size:12px;padding:6px 10px">'+
        '<button class="amd2-btn amd2-btn-p" id="amd2-pts-send" style="font-size:11px">\uD83C\uDF81 Vergeben</button></div></div></div>';

    // DSGVO
    var login=dsgvo.login||{}, consents=dsgvo.consents||[];
    var regIp=login.registration_ip||'\u2013';

    var tosConsent=consents.find(function(c){return c.consent_type==='tos'&&c.action==='accepted'});
    var dsConsent=consents.find(function(c){return c.consent_type==='datenschutz'&&c.action==='accepted'});
    var consentDate=tosConsent?tosConsent.created_at:(dsConsent?dsConsent.created_at:(login.tos_accepted_at||login.registered_at));
    var consentIp=tosConsent?tosConsent.ip_address:(dsConsent?dsConsent.ip_address:regIp);
    var consentVersion=tosConsent?tosConsent.version:(dsConsent?dsConsent.version:'bei Registrierung');

    // Push: consent_log > push_subscriptions > push_*@subscriber E-Mail-Erkennung
    var pushConsent=consents.find(function(c){return c.consent_type==='push'&&c.action==='accepted'});
    var push=dsgvo.push;
    var isPushUser=m.email&&m.email.indexOf('push_')===0&&m.email.indexOf('@subscriber.')>0;
    var pushDate=pushConsent?pushConsent.created_at:(push?push.subscribed_at:(isPushUser?login.registered_at:null));
    var pushIp=pushConsent?pushConsent.ip_address:(isPushUser?regIp:null);

    // v2.3: KI-Tracking (ai_profiling)
    var aiConsent=consents.find(function(c){return c.consent_type==='ai_profiling'&&c.action==='accepted'});

    html+='<div class="amd2-sec"><p class="amd2-sh">\uD83D\uDD12 DSGVO-Dokumentation</p><div class="amd2-card">';
    html+='<div class="amd2-dsgvo-row"><span>Registrierung</span><span>'+fmtDate(login.registered_at)+'</span></div>';
    html+='<div class="amd2-dsgvo-row"><span>Registrierungs-IP</span><span style="font-family:monospace;font-size:11px">'+esc(regIp)+'</span></div>';
    html+='<div class="amd2-dsgvo-row"><span>Name bei Registrierung</span><span>'+esc(name)+'</span></div>';

    if(consentDate){
        html+='<div class="amd2-dsgvo-row"><span>AGB & Datenschutz akzeptiert</span><span class="amd2-dsgvo-ok">\u2713 '+fmtDate(consentDate)+'</span></div>';
        html+='<div class="amd2-dsgvo-sub">IP: '+esc(consentIp)+' \u00b7 Version: '+esc(consentVersion)+'</div>';
    }else{
        html+='<div class="amd2-dsgvo-row"><span>AGB & Datenschutz akzeptiert</span><span class="amd2-dsgvo-no">\u2717 Kein Nachweis</span></div>';
    }

    // KI-Tracking Nachweis
    if(aiConsent){
        html+='<div class="amd2-dsgvo-row"><span>KI-Tracking akzeptiert</span><span class="amd2-dsgvo-ok">\u2713 '+fmtDate(aiConsent.created_at)+'</span></div>';
        html+='<div class="amd2-dsgvo-sub">IP: '+esc(aiConsent.ip_address)+' \u00b7 Version: '+esc(aiConsent.version)+'</div>';
    }else{
        html+='<div class="amd2-dsgvo-row"><span>KI-Tracking akzeptiert</span><span class="amd2-dsgvo-no">\u2717 Nicht akzeptiert</span></div>';
    }

    // Push-Benachrichtigungen
    if(pushDate){
        html+='<div class="amd2-dsgvo-row"><span>Push-Benachrichtigungen</span><span class="amd2-dsgvo-ok">\u2713 '+fmtDate(pushDate)+'</span></div>';
        if(pushIp) html+='<div class="amd2-dsgvo-sub">IP: '+esc(pushIp)+'</div>';
    }else{
        html+='<div class="amd2-dsgvo-row"><span>Push-Benachrichtigungen</span><span class="amd2-dsgvo-no">\u2717 Nicht abonniert</span></div>';
    }

    html+='<div class="amd2-dsgvo-row"><span>Letzter Login</span><span>'+fmtDate(login.last_login_at)+'</span></div>';
    html+='</div></div>';

    bd.innerHTML=html;
    bindActions(mid,badges,ov);
}

function bindActions(mid,currentBadges,ov){
    document.getElementById('amd2-badge-add')?.addEventListener('click',async function(){
        var sel=document.getElementById('amd2-badge-sel');if(!sel)return;
        var badgeId=sel.value;
        if(currentBadges.some(function(b){return(typeof b==='string'?b:b.id)===badgeId})){Toast.error('Badge bereits vergeben');return}
        var badges=currentBadges.slice();
        badges.push({id:badgeId,given_at:new Date().toISOString(),given_by:'admin'});
        var res=await API.patch('/admin/members/'+mid+'/gamification',{badges_earned:JSON.stringify(badges)});
        if(res){Toast.success('Badge vergeben!');showMemberDetailV2(mid)}
    });
    ov.querySelectorAll('.amd2-badge-rm').forEach(function(btn){
        btn.addEventListener('click',async function(e){
            e.stopPropagation();
            var bid=btn.dataset.bid;
            var badges=currentBadges.filter(function(b){return(typeof b==='string'?b:b.id)!==bid});
            var res=await API.patch('/admin/members/'+mid+'/gamification',{badges_earned:JSON.stringify(badges)});
            if(res){Toast.success('Badge entfernt');showMemberDetailV2(mid)}
        });
    });
    document.getElementById('amd2-pts-send')?.addEventListener('click',async function(){
        var pts=parseInt(document.getElementById('amd2-pts-amt')?.value);
        var reason=(document.getElementById('amd2-pts-reason')?.value||'').trim();
        if(!pts||pts<1){Toast.error('Punkte eingeben');return}
        if(!reason){Toast.error('Grund eingeben');return}
        var res=await API.post('/admin/gamification/award-points',{user_id:parseInt(mid),points:pts,reason:reason});
        if(res){Toast.success(pts+' Punkte vergeben!');document.getElementById('amd2-pts-amt').value='';document.getElementById('amd2-pts-reason').value=''}
    });
}

function st(v,l){return '<div class="amd2-st"><div class="amd2-sv">'+esc(String(v))+'</div><div class="amd2-sl">'+esc(l)+'</div></div>'}
function mi(l,v){return '<div class="amd2-mi"><span>'+esc(l)+'</span><strong>'+esc(String(v))+'</strong></div>'}
function gm(icon,l,v){return '<div>'+icon+' <span style="opacity:.6">'+esc(l)+'</span> <strong>'+esc(String(v))+'</strong></div>'}

})();
