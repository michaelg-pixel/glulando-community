/**
 * glulando — Admin Home (Chat-First) v3.4
 * v3.4: page_content mit Seitenbeschreibung — KI weiss jetzt wo sie sich befindet
 * v3.3: Skeleton statt statischer Willkommensnachricht (kein Flash mehr)
 * v3.2: parseAndRenderActions + Credit-Feedback + IntentRouter
 */
(function() {
if (typeof Router === 'undefined') return;

/* v3.4: Seitenbeschreibung fuer KI-Kontext */
var HOME_PAGE_CONTEXT = 'AKTUELLE SEITE: Admin-Startseite (KI-Home Dashboard) unter /admin/home. '
    + 'Dies ist die zentrale Steuerung der glulando-Plattform. '
    + 'Verfuegbare Bereiche in der Sidebar: Kurse, Landing Pages, Branding, Funnels, Members, Analytics, ContentFlow, Wissen (RAG). '
    + 'Von hier kann der Admin alle Features steuern, Inhalte erstellen und die Plattform verwalten. '
    + 'Dies ist NICHT die Members-Seite, NICHT die Analytics-Seite, sondern das Admin-Dashboard/Home.';

Router.add('/admin/home', async function(params, el) {
    Layout.setTitle('KI-Home');
    var coach = {name:'KI-Assistent',avatar:null,initials:'KI'};
    if (typeof BubbleAgent !== 'undefined') {
        if (!BubbleAgent.initialized) { await BubbleAgent.loadCoach(); BubbleAgent.initialized = true; }
        if (BubbleAgent.coach.name) coach.name = BubbleAgent.coach.name;
        if (BubbleAgent.coach.avatar) coach.avatar = BubbleAgent.coach.avatar;
        if (BubbleAgent.coach.initials) coach.initials = BubbleAgent.coach.initials;
    }
    var role = State.user?.role;
    var chips = (role==='admin'||role==='superadmin')
        ? [{l:'Starten',m:'Was kann ich alles machen?'},{l:'Kurs erstellen',m:'Kurs erstellen'},{l:'Member einladen',m:'Member einladen'},{l:'Funnel bauen',m:'Funnel erstellen'},{l:'Analytics',m:'Analytics anzeigen'}]
        : [{l:'Meine Kurse',m:'Zeig mir meine Kurse'},{l:'Community',m:'Community oeffnen'},{l:'Fortschritt',m:'Wie ist mein Fortschritt?'}];

    el.style.cssText = 'padding:0!important;margin:0!important;height:calc(100vh - 56px)!important;height:calc(100dvh - 56px)!important;overflow:hidden!important;display:flex!important;flex-direction:column!important;';

    /* v3.3: Skeleton statt statischer Text — greeting-patch füllt dynamisch */
    el.innerHTML =
        '<div id="ah-wrap">' +
            '<div id="ah-bar"><span id="ah-title">' + H.esc(coach.name) + '</span><span id="ah-status">Online</span></div>' +
            '<div id="ah-msgs">' +
                '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub">' +
                '<span class="ah-skel ah-skel-l"></span>' +
                '<span class="ah-skel ah-skel-m"></span>' +
                '<span class="ah-skel ah-skel-s"></span>' +
                '</div></div>' +
            '</div>' +
            '<div id="ah-bottom">' +
                '<canvas id="ah-wave" width="80" height="80"></canvas>' +
                '<div id="ah-chips">' + chips.map(function(c){ return '<button class="ah-chip" data-msg="'+c.m+'">'+c.l+'</button>'; }).join('') + '</div>' +
                '<input id="ah-input" placeholder="Was soll ich tun?" autocomplete="off">' +
                '<button id="ah-send">&#10148;</button>' +
            '</div>' +
        '</div>';

    injectCSS();
    startWave();
    bindEvents();
    hideBubble();
    document.getElementById('ah-input')?.focus();
}, { auth: true, admin: true });

function injectCSS() {
    if (document.getElementById('ah-css')) return;
    var s = document.createElement('style'); s.id = 'ah-css';
    s.textContent = [
        '#ah-wrap{display:flex;flex-direction:column;flex:1;overflow:hidden}',
        '#ah-bar{display:flex;align-items:center;gap:10px;padding:10px 20px;flex-shrink:0}',
        '.dark #ah-bar{border-bottom:1px solid rgba(255,255,255,0.06)}',
        'body:not(.dark) #ah-bar{border-bottom:1px solid #e2e8f0}',
        '#ah-title{font-size:15px;font-weight:600;flex:1}',
        '.dark #ah-title{color:#fff}body:not(.dark) #ah-title{color:#1e293b}',
        '#ah-status{font-size:11px;padding:3px 10px;border-radius:10px}',
        '.dark #ah-status{background:rgba(34,197,94,0.12);color:#4ade80}',
        'body:not(.dark) #ah-status{background:rgba(22,163,74,0.08);color:#16a34a}',
        '#ah-msgs{flex:1;overflow-y:auto;padding:16px 20px}',
        '.ah-msg{display:flex;gap:10px;margin-bottom:16px;animation:ahIn .3s ease}',
        '.ah-msg-u{justify-content:flex-end}',
        '.ah-dot{width:32px;height:32px;border-radius:50%;flex-shrink:0}',
        '.dark .ah-dot{background:radial-gradient(circle at 35% 35%,#c084fc,#7c3aed)}',
        'body:not(.dark) .ah-dot{background:radial-gradient(circle at 35% 35%,#818cf8,#4f46e5)}',
        '.ah-bub{border-radius:16px;padding:12px 16px;max-width:70%;font-size:13px;line-height:1.6}',
        '.ah-msg-ai .ah-bub{border-top-left-radius:4px}',
        '.dark .ah-msg-ai .ah-bub{background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.08);color:#e0e0e0}',
        'body:not(.dark) .ah-msg-ai .ah-bub{background:#fff;border:1px solid #e2e8f0;color:#334155}',
        '.ah-msg-u .ah-bub{border-top-right-radius:4px;color:#fff}',
        '.dark .ah-msg-u .ah-bub{background:#f97316}',
        'body:not(.dark) .ah-msg-u .ah-bub{background:#1E40AF}',
        '.ah-actions{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}',
        '.ah-act{padding:6px 14px;border-radius:20px;font-size:12px;cursor:pointer;border:none;transition:all .2s;touch-action:manipulation}',
        '.ah-act-p{color:#fff}.dark .ah-act-p{background:#f97316}body:not(.dark) .ah-act-p{background:#1E40AF}',
        '.dark .ah-act:not(.ah-act-p){background:rgba(255,255,255,0.08);color:#ccc;border:1px solid rgba(255,255,255,0.12)}',
        'body:not(.dark) .ah-act:not(.ah-act-p){background:#f1f5f9;color:#475569;border:1px solid #e2e8f0}',
        '.ah-act:hover{transform:scale(1.03)}',
        '.ah-typing span{display:inline-block;width:6px;height:6px;border-radius:50%;margin:0 2px;animation:ahBnc 1.2s ease-in-out infinite}',
        '.dark .ah-typing span{background:#a78bfa}body:not(.dark) .ah-typing span{background:#818cf8}',
        '.ah-typing span:nth-child(2){animation-delay:.15s}.ah-typing span:nth-child(3){animation-delay:.3s}',
        '@keyframes ahBnc{0%,60%,100%{transform:translateY(0)}30%{transform:translateY(-5px)}}',
        '@keyframes ahIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}',
        '#ah-bottom{display:flex;align-items:center;gap:10px;padding:10px 16px;flex-shrink:0}',
        '.dark #ah-bottom{border-top:1px solid rgba(255,255,255,0.06);background:rgba(10,12,24,0.5)}',
        'body:not(.dark) #ah-bottom{border-top:1px solid #e2e8f0;background:#f8fafc}',
        '#ah-wave{width:40px;height:40px;border-radius:50%;flex-shrink:0;cursor:pointer}',
        '#ah-chips{display:flex;gap:6px;flex-shrink:0;overflow-x:auto}',
        '#ah-chips::-webkit-scrollbar{display:none}',
        '.ah-chip{padding:5px 12px;border-radius:14px;font-size:11px;cursor:pointer;border:none;white-space:nowrap;transition:all .2s;touch-action:manipulation}',
        '.dark .ah-chip{background:rgba(255,255,255,0.06);color:#999;border:1px solid rgba(255,255,255,0.1)}',
        'body:not(.dark) .ah-chip{background:#fff;color:#64748b;border:1px solid #e2e8f0}',
        '.ah-chip:hover{border-color:#f97316;color:#f97316}',
        '#ah-input{flex:1;border-radius:22px;padding:10px 16px;font-size:13px;outline:none;border:none;min-width:0}',
        '.dark #ah-input{background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.1);color:#fff}',
        'body:not(.dark) #ah-input{background:#fff;border:1px solid #e2e8f0;color:#1e293b}',
        '#ah-input:focus{border-color:#f97316}',
        '#ah-send{width:38px;height:38px;border-radius:50%;border:none;cursor:pointer;font-size:16px;color:#fff;flex-shrink:0;touch-action:manipulation}',
        '.dark #ah-send{background:#f97316}body:not(.dark) #ah-send{background:#1E40AF}',
        '#ah-send:hover{transform:scale(1.05)}',
        '.ah-skel{display:block;border-radius:6px;margin:5px 0;animation:ahSk 1.4s ease-in-out infinite}',
        '.dark .ah-skel{background:rgba(255,255,255,0.07)}',
        'body:not(.dark) .ah-skel{background:rgba(0,0,0,0.07)}',
        '.ah-skel-l{height:14px;width:92%}.ah-skel-m{height:14px;width:75%}.ah-skel-s{height:14px;width:55%}',
        '@keyframes ahSk{0%,100%{opacity:.5}50%{opacity:1}}',
        '@media(max-width:768px){.ah-bub{max-width:85%}#ah-chips{max-width:40%}}'
    ].join('\n');
    document.head.appendChild(s);
}

var _waveT = 0, _waveRaf = null;
function startWave() {
    if (_waveRaf) cancelAnimationFrame(_waveRaf);
    var cv = document.getElementById('ah-wave');
    if (!cv) return;
    var ctx = cv.getContext('2d');
    var isDark = document.body.classList.contains('dark');
    (function draw() {
        ctx.clearRect(0,0,80,80);ctx.save();ctx.beginPath();ctx.arc(40,40,38,0,Math.PI*2);ctx.clip();
        var g = ctx.createRadialGradient(30,30,5,40,40,40);
        if (isDark){g.addColorStop(0,'#c084fc');g.addColorStop(.5,'#7c3aed');g.addColorStop(1,'#4c1d95')}
        else{g.addColorStop(0,'#e0e7ff');g.addColorStop(.5,'#a5b4fc');g.addColorStop(1,'#4f46e5')}
        ctx.fillStyle=g;ctx.fillRect(0,0,80,80);
        for(var i=0;i<3;i++){ctx.beginPath();ctx.strokeStyle='rgba(255,255,255,'+(0.1+i*0.05)+')';ctx.lineWidth=1.5;
        for(var x=0;x<80;x++){var y=40+Math.sin(x*0.08+_waveT+i*1.2)*5+Math.cos(x*0.05+_waveT*0.7+i)*2.5;ctx.lineTo(x,y)}ctx.stroke()}
        ctx.restore();
        var a=0.3+Math.sin(_waveT)*0.12;
        ctx.beginPath();ctx.arc(40,40,39+Math.sin(_waveT*0.8),0,Math.PI*2);
        ctx.strokeStyle='rgba(124,92,255,'+a+')';ctx.lineWidth=1.5;ctx.stroke();
        _waveT+=0.03;_waveRaf=requestAnimationFrame(draw);
    })();
}

function hideBubble() {
    var fw = document.getElementById('ba-feature-wrap'); if (fw) fw.style.display='none';
    var bt = document.querySelector('.bubble-toggle'); if (bt) bt.style.display='none';
}

var _sending = false;
function bindEvents() {
    var sendMsg = async function(text) {
        if (!text?.trim() || _sending) return;
        _sending = true;
        var input = document.getElementById('ah-input'); if (input) input.value = '';
        var msgs = document.getElementById('ah-msgs');
        msgs.innerHTML += '<div class="ah-msg ah-msg-u"><div class="ah-bub">'+H.esc(text)+'</div></div>';
        msgs.innerHTML += '<div class="ah-msg ah-msg-ai" id="ah-typ"><div class="ah-dot"></div><div class="ah-bub"><span class="ah-typing"><span></span><span></span><span></span></span></div></div>';
        msgs.scrollTop = msgs.scrollHeight;

        if (typeof IntentRouter !== 'undefined') {
            var intent = IntentRouter.detect(text);
            if (intent) {
                var handled = await IntentRouter.execute(intent, text);
                if (handled) { document.getElementById('ah-typ')?.remove(); _sending = false; return; }
                if (intent.type === 'route' && intent.to) {
                    document.getElementById('ah-typ')?.remove();
                    msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub">&Ouml;ffne Seite... &#128640;</div></div>';
                    msgs.scrollTop = msgs.scrollHeight;
                    setTimeout(function(){ Router.navigate(intent.to); }, 350);
                    _sending = false; return;
                }
                if (intent.type === 'wizard' && intent.fn) {
                    document.getElementById('ah-typ')?.remove();
                    msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub">KI-Wizard &ouml;ffnet... &#9889;</div></div>';
                    msgs.scrollTop = msgs.scrollHeight;
                    setTimeout(function(){ if(window[intent.fn]) window[intent.fn].open(); }, 400);
                    _sending = false; return;
                }
                if (intent.type === 'choice' && intent.choice) {
                    document.getElementById('ah-typ')?.remove();
                    var cd = intent.choice;
                    msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub">Wie m&ouml;chtest du <strong>'+cd.label+'</strong> erstellen?<div class="ah-actions"><button class="ah-act ah-act-p ah-ch" data-a="ki">&#9889; Mit KI</button><button class="ah-act ah-ch" data-a="manual">&#9998; Manuell</button></div></div></div>';
                    msgs.scrollTop = msgs.scrollHeight;
                    msgs.querySelectorAll('.ah-ch').forEach(function(b){
                        b.addEventListener('click', function(){
                            var a = b.dataset.a === 'ki' ? cd.ki : cd.manual;
                            if(a.type==='wizard'&&window[a.fn]) window[a.fn].open();
                            else if(a.type==='route') Router.navigate(a.to);
                        });
                    });
                    _sending = false; return;
                }
            }
        }

        try {
            /* v3.4: Seitenbeschreibung statt leerem String */
            var ctx = {type:'admin_dashboard', page:'/admin/home', page_title:'KI-Home Dashboard', page_content: HOME_PAGE_CONTEXT};
            var res = await API.post('/bubble/message', {message:text, context:ctx});
            document.getElementById('ah-typ')?.remove();
            if (res?.message) {
                var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                if (typeof window.parseAndRenderActions === 'function') html = window.parseAndRenderActions(html);
                var aiDiv = document.createElement('div');
                aiDiv.className = 'ah-msg ah-msg-ai';
                aiDiv.innerHTML = '<div class="ah-dot"></div><div class="ah-bub">'+html+'</div>';
                msgs.appendChild(aiDiv);
                if (res.credits && typeof res.credits.used === 'number' && res.credits.used > 0) {
                    var costEl = document.createElement('div');
                    costEl.className = 'ba-credit-cost';
                    costEl.innerHTML = '-'+res.credits.used+' &#128142;';
                    aiDiv.querySelector('.ah-bub')?.appendChild(costEl);
                }
            } else {
                msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub" style="opacity:.5">Keine Antwort.</div></div>';
            }
        } catch(e) {
            document.getElementById('ah-typ')?.remove();
            if(e && e.status === 402) {
                msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub ba-credit-warn">&#9888; Nicht genug Credits. <a href="#" onclick="Router.navigate(\'/admin/credits\');return false;">Jetzt aufladen</a></div></div>';
            } else {
                msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub" style="opacity:.5">Fehler.</div></div>';
            }
        }
        msgs.scrollTop = msgs.scrollHeight;
        _sending = false;
    };

    document.getElementById('ah-send')?.addEventListener('click', function(){ sendMsg(document.getElementById('ah-input')?.value); });
    document.getElementById('ah-input')?.addEventListener('keydown', function(e){ if(e.key==='Enter') sendMsg(e.target.value); });
}

var _was = false;
setInterval(function(){
    var on = location.pathname === '/admin/home';
    if(!on && _was){
        var pc = document.getElementById('page-content'); if(pc) pc.style.cssText = '';
        var f = document.getElementById('ba-feature-wrap'); if(f) f.style.display = '';
        var b = document.querySelector('.bubble-toggle'); if(b) b.style.display = '';
        if(_waveRaf){ cancelAnimationFrame(_waveRaf); _waveRaf = null; }
    }
    _was = on;
}, 300);

var _p = setInterval(function(){
    if(typeof BubbleAgent === 'undefined') return;
    clearInterval(_p);
    var _o = BubbleAgent.isHomePage.bind(BubbleAgent);
    BubbleAgent.isHomePage = function(){ return location.pathname === '/admin/home' || _o(); };
}, 50);
})();
