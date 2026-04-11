/**
 * member-learning-paths.js v1.1
 * v1.1: + Provider-Auswahl (Stripe/Digistore24) + Checkout-Redirect
 * 1) "F\u00fcr dich" Tab auf der Kurse-Seite
 * 2) Dashboard-Widget "Dein n\u00e4chster Schritt"
 * 3) Lernpfad-Detail-Player
 */
(function(){
'use strict';
if(typeof Router==='undefined'||typeof API==='undefined')return;

var sty=document.createElement('style');
sty.textContent=`
.lp-tabs{display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:16px}
.lp-tab{padding:10px 20px;font-size:14px;font-weight:600;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:var(--text-muted);transition:.2s}
.lp-tab.active{color:var(--primary);border-bottom-color:var(--primary)}
.lp-card{background:var(--bg-card,#fff);border-radius:12px;padding:16px;margin-bottom:12px;border:1px solid var(--border);cursor:pointer;transition:transform .15s}
.lp-card:active{transform:scale(.98)}
.lp-card-head{display:flex;align-items:center;gap:12px;margin-bottom:8px}
.lp-card-badge{font-size:10px;padding:2px 8px;border-radius:20px;font-weight:600}
.lp-card-badge.proposed{background:#fef3c7;color:#92400e}
.lp-card-badge.purchased{background:#d1fae5;color:#065f46}
.lp-card-title{font-size:15px;font-weight:700;flex:1}
.lp-card-meta{font-size:12px;color:var(--text-muted);margin-bottom:8px}
.lp-card-bar{height:4px;background:var(--border);border-radius:2px;overflow:hidden}
.lp-card-fill{height:100%;background:var(--primary);border-radius:2px;transition:width .3s}
.lp-card-price{font-size:14px;font-weight:700;color:var(--primary);margin-top:8px}
.lp-card-btn{display:inline-block;margin-top:8px;padding:8px 20px;background:var(--primary);color:#fff;border:0;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer}
.lp-empty{text-align:center;padding:40px 20px;color:var(--text-muted)}
.lp-empty-icon{font-size:48px;margin-bottom:12px}
.lp-widget{background:var(--bg-card,#fff);border-radius:12px;padding:16px;border:1px solid var(--border);margin-bottom:16px;cursor:pointer}
.lp-widget-label{font-size:11px;text-transform:uppercase;letter-spacing:.8px;color:var(--text-muted);margin-bottom:8px;font-weight:600}
.lp-widget-title{font-size:15px;font-weight:700;margin-bottom:4px}
.lp-widget-sub{font-size:12px;color:var(--text-muted)}
.lp-widget-thumb{width:48px;height:48px;border-radius:8px;object-fit:cover;background:#f3f4f6}
.lp-widget-row{display:flex;align-items:center;gap:12px}
.lp-overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-end;justify-content:center;padding:0 0 env(safe-area-inset-bottom)}
.lp-modal{background:var(--bg-card,#fff);border-radius:16px 16px 0 0;width:100%;max-width:420px;padding:24px 20px 32px;animation:lpSlideUp .25s ease}
@keyframes lpSlideUp{from{transform:translateY(100%)}to{transform:translateY(0)}}
.lp-modal h3{font-size:16px;font-weight:700;margin:0 0 4px;text-align:center}
.lp-modal p{font-size:13px;color:var(--text-muted);margin:0 0 16px;text-align:center}
.lp-provider-btn{display:flex;align-items:center;gap:12px;width:100%;padding:14px 16px;border:1px solid var(--border);border-radius:12px;background:var(--bg,#fff);cursor:pointer;margin-bottom:8px;transition:border-color .15s}
.lp-provider-btn:hover{border-color:var(--primary)}
.lp-provider-btn .icon{font-size:24px;width:36px;text-align:center}
.lp-provider-btn .label{font-size:14px;font-weight:600}
.lp-provider-btn .sub{font-size:11px;color:var(--text-muted)}
.lp-modal-close{display:block;width:100%;padding:10px;border:0;background:0;color:var(--text-muted);font-size:13px;cursor:pointer;margin-top:4px}
`;
document.head.appendChild(sty);

/* ════════════════════════════════════════════
   PURCHASE + PROVIDER AUSWAHL
   ════════════════════════════════════════════ */
window.lpPurchase=async function(id,btn,provider){
    if(btn){btn.disabled=true;btn.textContent='\u23f3...';}
    var body=provider?{provider:provider}:{};
    var res=await API.post('/learning-paths/'+id+'/purchase',body);
    if(!res){
        Toast.error('Fehler beim Freischalten.');
        if(btn){btn.disabled=false;btn.textContent='Freischalten';}
        return;
    }
    if(res.purchased){
        Toast.success('Lernpfad freigeschaltet! \ud83c\udf89');
        Router.navigate('/learning-path/'+id);
        return;
    }
    if(res.requires_payment&&res.checkout_url){
        window.location.href=res.checkout_url;
        return;
    }
    if(res.requires_payment&&!res.checkout_url){
        // Provider nicht konfiguriert oder both -> Modal zeigen
        lpShowProviderModal(id,res.price_cents||0);
        if(btn){btn.disabled=false;btn.textContent='Freischalten';}
        return;
    }
    Toast.error('Fehler beim Freischalten.');
    if(btn){btn.disabled=false;btn.textContent='Freischalten';}
};

function lpShowProviderModal(pathId,priceCents){
    // Altes Modal entfernen
    document.getElementById('lp-provider-modal')?.remove();
    var price=priceCents>0?(priceCents/100).toFixed(2).replace('.',',')+' \u20ac':'';
    var overlay=document.createElement('div');
    overlay.className='lp-overlay';
    overlay.id='lp-provider-modal';
    overlay.innerHTML=`<div class="lp-modal">
      <h3>Zahlungsart w\u00e4hlen</h3>
      <p>${price?'Betrag: '+price:''}</p>
      <button class="lp-provider-btn" data-prov="stripe">
        <span class="icon">\ud83d\udcb3</span>
        <div><div class="label">Kreditkarte / Stripe</div>
        <div class="sub">Visa, Mastercard, Apple Pay, Google Pay</div></div>
      </button>
      <button class="lp-provider-btn" data-prov="digistore24">
        <span class="icon">\ud83c\udfea</span>
        <div><div class="label">Digistore24</div>
        <div class="sub">PayPal, Sofort\u00fcberweisung, Lastschrift</div></div>
      </button>
      <button class="lp-modal-close" id="lp-modal-close">Abbrechen</button>
    </div>`;
    document.body.appendChild(overlay);

    // Overlay-Klick schlie\u00dft
    overlay.addEventListener('click',function(e){
        if(e.target===overlay||e.target.id==='lp-modal-close') overlay.remove();
    });

    // Provider-Buttons
    overlay.querySelectorAll('.lp-provider-btn').forEach(function(btn){
        btn.addEventListener('click',function(){
            var prov=btn.dataset.prov;
            overlay.remove();
            lpPurchase(pathId,null,prov);
        });
    });
}

/* ════════════════════════════════════════════
   KURSE-SEITE: Tabs
   ════════════════════════════════════════════ */
function patchCoursesPage(){
    var orig=window.PageCoursesList;
    if(!orig||window._lpCoursesPatched)return;
    window._lpCoursesPatched=true;

    window.PageCoursesList=async function(params,el){
        el.innerHTML=`<h1 class="page-title">\ud83d\udcda Kurse</h1>
            <div class="lp-tabs"><div class="lp-tab active" data-tab="courses">Alle Kurse</div>
            <div class="lp-tab" data-tab="foryou">F\u00fcr dich</div></div>
            <div id="lp-tab-content"></div>`;
        var tabs=el.querySelectorAll('.lp-tab');
        var content=document.getElementById('lp-tab-content');
        tabs.forEach(function(t){t.addEventListener('click',function(){
            tabs.forEach(function(x){x.classList.remove('active')});
            t.classList.add('active');
            if(t.dataset.tab==='courses')renderAllCourses(content);else renderForYou(content);
        });});
        renderAllCourses(content);
    };

    async function renderAllCourses(c){
        c.innerHTML='<div class="skeleton" style="height:200px"></div>';
        var d=await API.get('/courses');
        if(!d||!d.courses){c.innerHTML='<div class="lp-empty"><div class="lp-empty-icon">\ud83d\udcda</div><p>Keine Kurse verf\u00fcgbar</p></div>';return;}
        var h='';d.courses.forEach(function(x){
            var l=!x.has_access,p=x.progress_pct||0;
            h+='<div class="lp-card" onclick="Router.navigate(\'/courses/'+x.id+'\')"><div class="lp-card-head"><div class="lp-card-title">'+H.esc(x.title)+'</div>'+(l?'<span class="lp-card-badge proposed">\ud83d\udd12</span>':'')+'</div><div class="lp-card-meta">'+(x.video_count||0)+' Videos \u00b7 '+p+'%</div><div class="lp-card-bar"><div class="lp-card-fill" style="width:'+p+'%"></div></div>'+(l&&x.price?'<div class="lp-card-price">'+H.formatEur(x.price)+'</div>':'')+'</div>';
        });c.innerHTML=h;
    }
    async function renderForYou(c){
        c.innerHTML='<div class="skeleton" style="height:200px"></div>';
        var d=await API.get('/learning-paths');
        if(!d||!d.paths||!d.paths.length){c.innerHTML='<div class="lp-empty"><div class="lp-empty-icon">\ud83c\udfaf</div><h3>Noch keine Lernpfade</h3><p>Dein KI-Coach erstellt personalisierte Lernpfade,<br>wenn er merkt, dass du Hilfe brauchst.</p></div>';return;}
        var h='';d.paths.forEach(function(p){
            var bought=p.status==='purchased',pct=p.progress_pct||0;
            var pr=p.price_cents>0?(p.price_cents/100).toFixed(2).replace('.',',')+' \u20ac':'Kostenlos';
            h+='<div class="lp-card" onclick="Router.navigate(\'/learning-path/'+p.id+'\')"><div class="lp-card-head"><div class="lp-card-title">'+H.esc(p.title)+'</div><span class="lp-card-badge '+p.status+'">'+(bought?'\u2705 Aktiv':'\ud83d\udca1 Vorschlag')+'</span></div><div class="lp-card-meta">'+p.video_count+' Videos'+(bought?' \u00b7 '+pct+'%':'')+'</div>'+(bought?'<div class="lp-card-bar"><div class="lp-card-fill" style="width:'+pct+'%"></div></div>':'')+(!bought?'<div class="lp-card-price">'+pr+'</div><button class="lp-card-btn" onclick="event.stopPropagation();lpPurchase('+p.id+',this)">Freischalten</button>':'')+'</div>';
        });c.innerHTML=h;
    }
}

/* ════════════════════════════════════════════
   LERNPFAD DETAIL
   ════════════════════════════════════════════ */
async function PageLearningPathDetail(params,el){
    Layout.setTitle('Lernpfad');Layout.hideShell();document.body.classList.add('gl-immersive');
    var id=params.id,data=await API.get('/learning-paths/'+id);
    if(!data||!data.path){document.body.classList.remove('gl-immersive');el.innerHTML='<div class="empty-state"><div class="icon">\ud83c\udfaf</div><h3>Lernpfad nicht gefunden</h3><a href="/courses" data-link class="btn btn-secondary mt-4">Zur\u00fcck</a></div>';Layout.showShell();return;}
    // ?paid=1 -> gerade bezahlt, Pfad aktualisieren
    if(location.search.includes('paid=1')&&data.path.status==='proposed'){
        Toast.info('Zahlung wird verarbeitet...');setTimeout(function(){Router.navigate('/learning-path/'+id);},2000);return;
    }
    if(data.path.status==='proposed'){document.body.classList.remove('gl-immersive');Layout.showShell();renderProposedPath(el,data);return;}
    var p=data.path,vids=data.videos||[],f=vids[0]||{};
    var sb=vids.map(function(v,i){return '<div class="gl-sidebar-item '+(i===0?'active':'')+'" data-idx="'+i+'" data-url="'+H.esc(v.video_url||'')+'" data-id="'+v.video_id+'" data-title="'+H.esc(v.title)+'">'+(i===0?'<span class="dot"></span>':'')+'<span style="flex:1">'+H.esc(v.title)+'</span><span style="font-size:10px;color:var(--text-muted)">'+H.esc(v.course_title)+'</span>'+(v.completed?'<span style="font-size:10px;color:#22c55e">\u2713</span>':'')+'</div>';}).join('');
    el.innerHTML='<div class="gl-player-layout" id="gl-course-player" data-path-id="'+id+'" data-video-id="'+(f.video_id||'')+'" data-video-url="'+H.esc(f.video_url||'')+'" data-title="'+H.esc(f.title||'')+'"><aside class="gl-player-sidebar"><div class="sidebar-logo"><a href="/courses" data-link style="font-size:11px;opacity:.4;display:block;margin-bottom:5px">\u2190 Kurse</a>'+H.esc(p.title)+'</div><div style="padding:8px 16px 4px;font-size:10px;color:rgba(255,255,255,.28);text-transform:uppercase;letter-spacing:.9px">Lektionen</div>'+sb+'<div class="gl-sidebar-footer"><div>Fortschritt</div><div class="gl-progress-bar"><div class="gl-progress-fill" style="width:'+p.progress_pct+'%"></div></div><div>'+p.completed+' / '+p.video_count+' abgeschlossen</div></div></aside><main class="gl-player-main"><div class="gl-video-wrap">'+glVideoEmbed(f.video_url||'')+'<div class="gl-video-topbar"><span id="glLessonTitle">'+H.esc(f.title||'')+'</span><button class="gl-next-btn" id="glNextBtn">Weiter \u203a</button></div></div><div class="gl-subtitle-bar" id="glSubtitle"></div><div class="gl-agent-box"><div class="gl-messages" id="glMessages"><div class="gl-msg gl-msg-agent">Dein pers\u00f6nlicher Lernpfad \u2014 ich begleite dich! \ud83c\udfaf</div></div><div class="gl-input-row"><button class="gl-mic-btn" id="glMicBtn">\ud83c\udfa4</button><input id="glAgentInput" placeholder="Frag zum Video\u2026" /><button class="gl-send-btn" id="glSendBtn">Senden</button></div></div></main></div>';
    el.querySelectorAll('.gl-sidebar-item').forEach(function(item){item.addEventListener('click',function(){el.querySelectorAll('.gl-sidebar-item').forEach(function(s){s.classList.remove('active');var d=s.querySelector('.dot');if(d)d.remove();});item.classList.add('active');item.insertAdjacentHTML('afterbegin','<span class="dot"></span>');var w=el.querySelector('.gl-video-wrap'),c=w?.querySelector('video,iframe');if(c){var t=document.createElement('div');t.innerHTML=glVideoEmbed(item.dataset.url);c.replaceWith(t.firstElementChild);}var tE=document.getElementById('glLessonTitle'),r=document.getElementById('gl-course-player');if(tE)tE.textContent=item.dataset.title;if(r){r.dataset.videoId=item.dataset.id;r.dataset.videoUrl=item.dataset.url;r.dataset.title=item.dataset.title;}});});
    document.getElementById('glNextBtn')?.addEventListener('click',function(){var a=el.querySelector('.gl-sidebar-item.active'),n=a?.nextElementSibling;if(n?.classList.contains('gl-sidebar-item'))n.click();});
    document.addEventListener('click',function h(e){if(e.target.closest('a[data-link]')){document.body.classList.remove('gl-immersive');document.removeEventListener('click',h);}});
}

function renderProposedPath(el,data){
    var p=data.path,vids=data.videos||[];
    var price=p.price_cents>0?(p.price_cents/100).toFixed(2).replace('.',',')+' \u20ac':'Kostenlos';
    el.innerHTML='<a href="/courses" data-link class="btn btn-ghost btn-sm mb-4">\u2190 Zur\u00fcck zu Kursen</a><div class="card" style="max-width:600px;margin:0 auto"><div class="card-body" style="padding:24px;text-align:center"><div style="font-size:48px;margin-bottom:12px">\ud83c\udfaf</div><h2 style="margin-bottom:4px">'+H.esc(p.title)+'</h2><p class="text-muted mb-4">'+H.esc(p.description||'')+'</p><div style="text-align:left;margin-bottom:16px">'+vids.map(function(v){return '<div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--border)"><span style="font-size:18px">\ud83c\udfac</span><div><div style="font-size:13px;font-weight:600">'+H.esc(v.title)+'</div><div style="font-size:11px;color:var(--text-muted)">aus '+H.esc(v.course_title)+'</div></div></div>';}).join('')+'</div><div style="font-size:24px;font-weight:800;margin-bottom:16px">'+price+'</div><button class="btn btn-primary btn-lg btn-block" id="lp-buy-btn">Lernpfad freischalten</button></div></div>';
    document.getElementById('lp-buy-btn')?.addEventListener('click',function(){lpPurchase(p.id,this);});
}

Router.add('/learning-path/:id',PageLearningPathDetail,{auth:true});

/* ════════════════════════════════════════════
   DASHBOARD WIDGET
   ════════════════════════════════════════════ */
function injectDashboardWidget(){
    var dash=document.querySelector('.dashboard-widgets, #dashboard-content, [data-dashboard]');
    if(!dash||document.getElementById('lp-next-widget'))return;
    var w=document.createElement('div');w.id='lp-next-widget';dash.prepend(w);
    API.get('/learning-paths/next-step').then(function(d){
        if(!d||!d.type){w.remove();return;}
        if(d.type==='learning_path'){w.innerHTML='<div class="lp-widget" onclick="Router.navigate(\'/learning-path/'+d.path_id+'\')"><div class="lp-widget-label">\ud83c\udfaf Dein n\u00e4chster Schritt</div><div class="lp-widget-row">'+(d.thumbnail_url?'<img class="lp-widget-thumb" src="'+H.esc(d.thumbnail_url)+'" alt="">':'')+'<div><div class="lp-widget-title">'+H.esc(d.video_title)+'</div><div class="lp-widget-sub">'+H.esc(d.path_title)+' \u00b7 '+H.esc(d.course_title||'')+'</div></div></div></div>';}
        else if(d.type==='proposed_path'){var pr=d.price_cents>0?(d.price_cents/100).toFixed(2).replace('.',',')+' \u20ac':'Kostenlos';w.innerHTML='<div class="lp-widget" onclick="Router.navigate(\'/learning-path/'+d.path_id+'\')"><div class="lp-widget-label">\ud83d\udca1 Empfohlen</div><div class="lp-widget-title">'+H.esc(d.path_title)+'</div><div class="lp-widget-sub">'+H.esc(d.description||'')+'</div><div class="lp-card-price">'+pr+'</div></div>';}
        else if(d.type==='continue'||d.type==='course_step'){w.innerHTML='<div class="lp-widget" onclick="Router.navigate(\'/courses/'+d.course_id+'\')"><div class="lp-widget-label">\u25b6\ufe0f Weitermachen</div><div class="lp-widget-title">'+H.esc(d.lesson_title||d.course_title)+'</div><div class="lp-widget-sub">'+H.esc(d.reason||d.course_title||'')+'</div></div>';}
        else{w.remove();}
    }).catch(function(){w.remove();});
}

/* INIT */
var _ready=setInterval(function(){
    if(typeof Router==='undefined')return;clearInterval(_ready);patchCoursesPage();
    if(typeof Router.afterEach==='function'){Router.afterEach(function(p){if(p==='/dashboard'||p==='/')setTimeout(injectDashboardWidget,300);});}
    if(location.pathname==='/dashboard'||location.pathname==='/')setTimeout(injectDashboardWidget,500);
},200);
})();
