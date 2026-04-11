/**
 * member-learning-paths.js v1.0
 * 1) "F\u00fcr dich" Tab auf der Kurse-Seite
 * 2) Dashboard-Widget "Dein n\u00e4chster Schritt"
 * 3) Lernpfad-Detail-Player (nutzt vorhandenen Immersive Player)
 */
(function(){
'use strict';
if(typeof Router==='undefined'||typeof API==='undefined')return;

/* ════════════════════════════════════════════
   CSS
   ════════════════════════════════════════════ */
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
`;
document.head.appendChild(sty);

/* ════════════════════════════════════════════
   1) KURSE-SEITE: Tabs "Alle Kurse" | "F\u00fcr dich"
   ════════════════════════════════════════════ */
function patchCoursesPage(){
    var orig=window.PageCoursesList;
    if(!orig||window._lpCoursesPatched)return;
    window._lpCoursesPatched=true;

    window.PageCoursesList=async function(params,el){
        // Tabs rendern
        el.innerHTML=`
            <h1 class="page-title">\ud83d\udcda Kurse</h1>
            <div class="lp-tabs">
                <div class="lp-tab active" data-tab="courses">Alle Kurse</div>
                <div class="lp-tab" data-tab="foryou">F\u00fcr dich</div>
            </div>
            <div id="lp-tab-content"></div>`;

        var tabs=el.querySelectorAll('.lp-tab');
        var content=document.getElementById('lp-tab-content');

        tabs.forEach(function(t){
            t.addEventListener('click',function(){
                tabs.forEach(function(x){x.classList.remove('active')});
                t.classList.add('active');
                if(t.dataset.tab==='courses') renderAllCourses(content);
                else renderForYou(content);
            });
        });

        renderAllCourses(content);
    };

    async function renderAllCourses(container){
        container.innerHTML='<div class="skeleton" style="height:200px"></div>';
        // Original-Logik aufrufen via API
        var data=await API.get('/courses');
        if(!data||!data.courses){container.innerHTML='<div class="lp-empty"><div class="lp-empty-icon">\ud83d\udcda</div><p>Keine Kurse verf\u00fcgbar</p></div>';return;}
        var html='';
        data.courses.forEach(function(c){
            var locked=!c.has_access;
            var pct=c.progress_pct||0;
            html+=`<div class="lp-card" onclick="Router.navigate('/courses/${c.id}')">
                <div class="lp-card-head">
                    <div class="lp-card-title">${H.esc(c.title)}</div>
                    ${locked?'<span class="lp-card-badge proposed">\ud83d\udd12 Gesperrt</span>':''}
                </div>
                <div class="lp-card-meta">${c.video_count||0} Videos \u00b7 ${pct}% abgeschlossen</div>
                <div class="lp-card-bar"><div class="lp-card-fill" style="width:${pct}%"></div></div>
                ${locked&&c.price?'<div class="lp-card-price">'+H.formatEur(c.price)+'</div>':''}
            </div>`;
        });
        container.innerHTML=html;
    }

    async function renderForYou(container){
        container.innerHTML='<div class="skeleton" style="height:200px"></div>';
        var data=await API.get('/learning-paths');
        if(!data||!data.paths||data.paths.length===0){
            container.innerHTML='<div class="lp-empty"><div class="lp-empty-icon">\ud83c\udfaf</div><h3>Noch keine Lernpfade</h3><p>Dein KI-Coach erstellt personalisierte Lernpfade,<br>wenn er merkt, dass du Hilfe brauchst.</p></div>';
            return;
        }
        var html='';
        data.paths.forEach(function(p){
            var isPurchased=p.status==='purchased';
            var pct=p.progress_pct||0;
            var priceLabel=p.price_cents>0?(p.price_cents/100).toFixed(2).replace('.',',')+' \u20ac':'Kostenlos';
            html+=`<div class="lp-card" onclick="Router.navigate('/learning-path/${p.id}')">
                <div class="lp-card-head">
                    <div class="lp-card-title">${H.esc(p.title)}</div>
                    <span class="lp-card-badge ${p.status}">${isPurchased?'\u2705 Aktiv':'\ud83d\udca1 Vorschlag'}</span>
                </div>
                <div class="lp-card-meta">${p.video_count} Videos${isPurchased?' \u00b7 '+pct+'% abgeschlossen':''}</div>
                ${isPurchased?'<div class="lp-card-bar"><div class="lp-card-fill" style="width:'+pct+'%"></div></div>':''}
                ${!isPurchased?'<div class="lp-card-price">'+priceLabel+'</div><button class="lp-card-btn" onclick="event.stopPropagation();lpPurchase('+p.id+',this)">Freischalten</button>':''}
            </div>`;
        });
        container.innerHTML=html;
    }
}

/* Purchase helper */
window.lpPurchase=async function(id,btn){
    if(btn)btn.disabled=true;
    var res=await API.post('/learning-paths/'+id+'/purchase');
    if(res&&res.purchased){
        Toast.success('Lernpfad freigeschaltet! \ud83c\udf89');
        Router.navigate('/learning-path/'+id);
    } else if(res&&res.requires_payment){
        Toast.info('Weiterleitung zur Zahlung...');
        // TODO: Stripe Checkout redirect
    } else {
        Toast.error('Fehler beim Freischalten.');
        if(btn)btn.disabled=false;
    }
};

/* ════════════════════════════════════════════
   2) LERNPFAD DETAIL — eigene Route
   ════════════════════════════════════════════ */
async function PageLearningPathDetail(params,el){
    Layout.setTitle('Lernpfad');
    Layout.hideShell();
    document.body.classList.add('gl-immersive');

    var id=params.id;
    var data=await API.get('/learning-paths/'+id);
    if(!data||!data.path){
        document.body.classList.remove('gl-immersive');
        el.innerHTML='<div class="empty-state"><div class="icon">\ud83c\udfaf</div><h3>Lernpfad nicht gefunden</h3><a href="/courses" data-link class="btn btn-secondary mt-4">Zur\u00fcck</a></div>';
        Layout.showShell();
        return;
    }
    if(data.path.status==='proposed'){
        document.body.classList.remove('gl-immersive');
        Layout.showShell();
        renderProposedPath(el,data);
        return;
    }

    var p=data.path, videos=data.videos||[];
    var first=videos[0]||{};

    var sidebar=videos.map(function(v,i){
        return '<div class="gl-sidebar-item '+(i===0?'active':'')+'" data-idx="'+i+'" data-url="'+H.esc(v.video_url||'')+'" data-id="'+v.video_id+'" data-title="'+H.esc(v.title)+'">'
            +(i===0?'<span class="dot"></span>':'')
            +'<span style="flex:1">'+H.esc(v.title)+'</span>'
            +'<span style="font-size:10px;color:var(--text-muted)">'+H.esc(v.course_title)+'</span>'
            +(v.completed?'<span style="font-size:10px;color:#22c55e">\u2713</span>':'')
            +'</div>';
    }).join('');

    el.innerHTML=`
    <div class="gl-player-layout" id="gl-course-player" data-path-id="${id}" data-video-id="${first.video_id||''}" data-video-url="${H.esc(first.video_url||'')}" data-title="${H.esc(first.title||'')}">
      <aside class="gl-player-sidebar">
        <div class="sidebar-logo">
          <a href="/courses" data-link style="font-size:11px;opacity:.4;display:block;margin-bottom:5px">\u2190 Kurse</a>
          ${H.esc(p.title)}
        </div>
        <div style="padding:8px 16px 4px;font-size:10px;color:rgba(255,255,255,.28);text-transform:uppercase;letter-spacing:.9px">Lektionen</div>
        ${sidebar}
        <div class="gl-sidebar-footer">
          <div>Fortschritt</div>
          <div class="gl-progress-bar"><div class="gl-progress-fill" style="width:${p.progress_pct}%"></div></div>
          <div>${p.completed} / ${p.video_count} abgeschlossen</div>
        </div>
      </aside>
      <main class="gl-player-main">
        <div class="gl-video-wrap">${glVideoEmbed(first.video_url||'')}<div class="gl-video-topbar"><span id="glLessonTitle">${H.esc(first.title||'')}</span><button class="gl-next-btn" id="glNextBtn">Weiter \u203a</button></div></div>
        <div class="gl-subtitle-bar" id="glSubtitle"></div>
        <div class="gl-agent-box">
          <div class="gl-messages" id="glMessages"><div class="gl-msg gl-msg-agent">Dein pers\u00f6nlicher Lernpfad \u2014 ich begleite dich! \ud83c\udfaf</div></div>
          <div class="gl-input-row"><button class="gl-mic-btn" id="glMicBtn">\ud83c\udfa4</button><input id="glAgentInput" placeholder="Frag zum Video\u2026" /><button class="gl-send-btn" id="glSendBtn">Senden</button></div>
        </div>
      </main>
    </div>`;

    // Sidebar click -> switch video
    el.querySelectorAll('.gl-sidebar-item').forEach(function(item){
        item.addEventListener('click',function(){
            el.querySelectorAll('.gl-sidebar-item').forEach(function(s){s.classList.remove('active');var d=s.querySelector('.dot');if(d)d.remove();});
            item.classList.add('active');
            item.insertAdjacentHTML('afterbegin','<span class="dot"></span>');
            var wrap=el.querySelector('.gl-video-wrap');
            var cur=wrap?.querySelector('video,iframe');
            if(cur){var t=document.createElement('div');t.innerHTML=glVideoEmbed(item.dataset.url);cur.replaceWith(t.firstElementChild);}
            var tEl=document.getElementById('glLessonTitle');
            var root=document.getElementById('gl-course-player');
            if(tEl)tEl.textContent=item.dataset.title;
            if(root){root.dataset.videoId=item.dataset.id;root.dataset.videoUrl=item.dataset.url;root.dataset.title=item.dataset.title;}
        });
    });

    document.getElementById('glNextBtn')?.addEventListener('click',function(){
        var active=el.querySelector('.gl-sidebar-item.active');
        var next=active?.nextElementSibling;
        if(next?.classList.contains('gl-sidebar-item'))next.click();
    });

    // Cleanup
    document.addEventListener('click',function h(e){if(e.target.closest('a[data-link]')){document.body.classList.remove('gl-immersive');document.removeEventListener('click',h);}});
}

function renderProposedPath(el,data){
    var p=data.path,videos=data.videos||[];
    var price=p.price_cents>0?(p.price_cents/100).toFixed(2).replace('.',',')+' \u20ac':'Kostenlos';
    el.innerHTML=`
    <a href="/courses" data-link class="btn btn-ghost btn-sm mb-4">\u2190 Zur\u00fcck zu Kursen</a>
    <div class="card" style="max-width:600px;margin:0 auto">
      <div class="card-body" style="padding:24px;text-align:center">
        <div style="font-size:48px;margin-bottom:12px">\ud83c\udfaf</div>
        <h2 style="margin-bottom:4px">${H.esc(p.title)}</h2>
        <p class="text-muted mb-4">${H.esc(p.description||'')}</p>
        <div style="text-align:left;margin-bottom:16px">
          ${videos.map(function(v){return '<div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--border)"><span style="font-size:18px">\ud83c\udfac</span><div><div style="font-size:13px;font-weight:600">'+H.esc(v.title)+'</div><div style="font-size:11px;color:var(--text-muted)">aus '+H.esc(v.course_title)+'</div></div></div>';}).join('')}
        </div>
        <div style="font-size:24px;font-weight:800;margin-bottom:16px">${price}</div>
        <button class="btn btn-primary btn-lg btn-block" onclick="lpPurchase(${p.id},this)">Lernpfad freischalten</button>
      </div>
    </div>`;
}

Router.add('/learning-path/:id',PageLearningPathDetail,{auth:true});

/* ════════════════════════════════════════════
   3) DASHBOARD WIDGET: "Dein n\u00e4chster Schritt"
   ════════════════════════════════════════════ */
function injectDashboardWidget(){
    var dash=document.querySelector('.dashboard-widgets, #dashboard-content, [data-dashboard]');
    if(!dash||document.getElementById('lp-next-widget'))return;

    var w=document.createElement('div');
    w.id='lp-next-widget';
    dash.prepend(w);

    API.get('/learning-paths/next-step').then(function(data){
        if(!data||!data.type){w.remove();return;}

        if(data.type==='learning_path'){
            w.innerHTML=`<div class="lp-widget" onclick="Router.navigate('/learning-path/${data.path_id}')">
              <div class="lp-widget-label">\ud83c\udfaf Dein n\u00e4chster Schritt</div>
              <div class="lp-widget-row">
                ${data.thumbnail_url?'<img class="lp-widget-thumb" src="'+H.esc(data.thumbnail_url)+'" alt="">':''}
                <div><div class="lp-widget-title">${H.esc(data.video_title)}</div>
                <div class="lp-widget-sub">${H.esc(data.path_title)} \u00b7 ${H.esc(data.course_title||'')}</div></div>
              </div></div>`;
        } else if(data.type==='proposed_path'){
            var price=data.price_cents>0?(data.price_cents/100).toFixed(2).replace('.',',')+' \u20ac':'Kostenlos';
            w.innerHTML=`<div class="lp-widget" onclick="Router.navigate('/learning-path/${data.path_id}')">
              <div class="lp-widget-label">\ud83d\udca1 Empfohlen f\u00fcr dich</div>
              <div class="lp-widget-title">${H.esc(data.path_title)}</div>
              <div class="lp-widget-sub">${H.esc(data.description||'')}</div>
              <div class="lp-card-price">${price}</div></div>`;
        } else if(data.type==='continue'||data.type==='course_step'){
            w.innerHTML=`<div class="lp-widget" onclick="Router.navigate('/courses/${data.course_id}')">
              <div class="lp-widget-label">\u25b6\ufe0f Weitermachen</div>
              <div class="lp-widget-title">${H.esc(data.lesson_title||data.course_title)}</div>
              <div class="lp-widget-sub">${H.esc(data.reason||data.course_title||'')}</div></div>`;
        } else { w.remove(); }
    }).catch(function(){w.remove();});
}

/* ════════════════════════════════════════════
   INIT
   ════════════════════════════════════════════ */
var _ready=setInterval(function(){
    if(typeof Router==='undefined')return;
    clearInterval(_ready);
    patchCoursesPage();
    // Dashboard-Widget bei Navigation injizieren
    if(typeof Router.afterEach==='function'){
        Router.afterEach(function(path){
            if(path==='/dashboard'||path==='/') setTimeout(injectDashboardWidget,300);
        });
    }
    // Initial check
    if(location.pathname==='/dashboard'||location.pathname==='/') setTimeout(injectDashboardWidget,500);
},200);

})();
