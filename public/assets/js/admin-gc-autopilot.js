/**
 * admin-gc-autopilot.js v4.0 — Kurs-Katalog-aware Workshop-Autopilot
 * Zeigt Kurs-Coverage, Target-Course pro Workshop, Video-Queue Status
 */
(function() {
    'use strict';
    var _origPage = window.PageAdminGroupCoaching;
    if (!_origPage) return;

    window.PageAdminGroupCoaching = function(params, el) {
        _origPage(params, el);
        setTimeout(function() { injectSection(); }, 300);
    };
    Router.add('/admin/group-coaching', window.PageAdminGroupCoaching, { auth: true, admin: true });

    async function injectSection() {
        var target = document.querySelector('.admin-gc');
        if (!target) return;
        var s = document.createElement('div');
        s.id = 'gc-autopilot-section'; s.className = 'card mb-4';
        s.innerHTML = '<div class="card-body"><div class="skeleton" style="height:60px"></div></div>';
        var header = target.querySelector('.flex.justify-between');
        if (header && header.nextSibling) target.insertBefore(s, header.nextSibling);
        else target.prepend(s);
        await load(s);
    }

    async function load(s) {
        try { render(s, await API.get('/admin/gc-autopilot')); }
        catch (e) { s.innerHTML = '<div class="card-body text-muted text-sm">Nicht verf\u00fcgbar</div>'; }
    }

    function render(s, d) {
        var on = d.enabled, active = d.active_sessions||[], vq = d.video_queue||[];
        var pending = (d.proposals||[]).filter(function(p){return p.status==='pending';});
        var recent = (d.proposals||[]).filter(function(p){return p.status!=='pending';}).slice(0,5);

        var h = '<div class="card-body" style="padding:16px">';
        h += '<div class="flex justify-between items-center mb-3">';
        h += '<div class="flex items-center gap-2"><span style="font-size:20px">\uD83C\uDFAC</span><h3 style="margin:0">KI Workshop-Autopilot</h3>';
        h += '<span class="badge '+(on?'badge-success':'badge-neutral')+'">'+(on?'Aktiv':'Aus')+'</span></div>';
        h += '<label class="toggle-switch" style="cursor:pointer"><input type="checkbox" id="gca-toggle"'+(on?' checked':'')+'><span class="toggle-slider"></span></label></div>';

        if (on) {
            // Kurs-Coverage
            h += '<div class="flex gap-3 mb-3 text-sm" style="flex-wrap:wrap;align-items:center">';
            h += '<span class="text-muted">Kurse mit Workshop: <strong>'+(d.covered_courses||0)+'/'+(d.total_courses||0)+'</strong></span>';
            h += '<span class="text-muted">Max/Woche:</span> <input type="number" id="gca-max" class="form-input" style="width:55px;padding:4px 8px" value="'+(d.max_per_week||3)+'" min="1" max="7">';
            h += '<span class="text-muted">'+(d.created_this_week||0)+'/'+(d.max_per_week||3)+' diese Woche</span>';
            h += '<button class="btn btn-ghost btn-sm" id="gca-save">\u2714</button></div>';

            // Progress-Bar für Kurs-Coverage
            if (d.total_courses > 0) {
                var pct = Math.round((d.covered_courses||0)/(d.total_courses)*100);
                h += '<div style="background:var(--bg-secondary,#F3F4F6);border-radius:8px;height:8px;margin-bottom:12px;overflow:hidden">';
                h += '<div style="background:var(--primary,#6366F1);height:100%;width:'+pct+'%;border-radius:8px;transition:width 0.3s"></div></div>';
            }

            // Video-Queue
            if (vq.length > 0) {
                h += '<div class="mb-3" style="background:#FEF3C7;padding:8px 12px;border-radius:8px">';
                h += '<span class="text-sm">\u23F3 <strong>'+vq.length+' Video(s)</strong> werden generiert...</span></div>';
            }

            // Aktive Workshops
            if (active.length > 0) {
                h += '<div class="mb-3">';
                active.forEach(function(a) {
                    var hasVid = !!a.evergreen_video_url;
                    var badge = a.status==='live'?'<span class="badge badge-success">\u25CF LIVE</span>'
                        :hasVid?'<span class="badge badge-info">\u2705 Video</span>'
                        :'<span class="badge badge-neutral">\u23F3 Rendering</span>';
                    h += '<div class="flex justify-between items-center" style="padding:6px 0;border-bottom:1px solid var(--border,#E5E7EB)">';
                    h += '<div><strong>'+esc(a.title)+'</strong> '+badge;
                    if (a.course_title) h += ' <span class="text-sm text-muted">\u2192 '+esc(a.course_title)+'</span>';
                    h += '</div>';
                    if (a.scheduled_at) h += '<span class="text-sm text-muted">'+fmtDate(a.scheduled_at)+'</span>';
                    h += '</div>';
                });
                h += '</div>';
            }

            h += '<button class="btn btn-primary btn-sm mb-3" id="gca-gen">\uD83C\uDFAC N\u00e4chsten Workshop erstellen</button>';

            // Pending
            pending.forEach(function(p) { h += card(p,false); });

            // Historie
            if (recent.length > 0) {
                h += '<details class="mt-2"><summary class="text-sm text-muted" style="cursor:pointer">Historie ('+recent.length+')</summary><div class="mt-2">';
                recent.forEach(function(p) { h += card(p,true); });
                h += '</div></details>';
            }

            h += '<p class="text-muted text-sm mt-2" style="margin:0">Die KI kennt alle '+(d.total_courses||0)+' Kurse und erstellt f\u00fcr jeden einen passenden Workshop (30-60 Min) mit Kurs-Pitch am Ende.</p>';
        } else {
            h += '<p class="text-muted text-sm mb-0">Aktiviere den Autopilot \u2014 die KI erstellt automatisch Workshop-Videos f\u00fcr jeden deiner Kurse. Members schauen, lernen, und kaufen.</p>';
        }
        h += '</div>';
        s.innerHTML = h;

        bind('gca-toggle','change',function(){toggleAP(this.checked,s);});
        bind('gca-gen','click',function(){gen(s);});
        bind('gca-save','click',function(){save();});
        s.querySelectorAll('[data-a]').forEach(function(b){b.onclick=function(){approve(+this.dataset.a,s);};});
        s.querySelectorAll('[data-r]').forEach(function(b){b.onclick=function(){reject(+this.dataset.r,s);};});
    }

    function card(p, ro) {
        var cols={pending:'#F59E0B',approved:'#10B981',rejected:'#EF4444',expired:'#9CA3AF'};
        var labs={pending:'Offen',approved:'\u2705 Erstellt',rejected:'Abgelehnt',expired:'Abgelaufen'};
        var c='<div class="card mb-2" style="border-left:3px solid '+(cols[p.status]||'#ccc')+'">';
        c+='<div class="card-body" style="padding:10px">';
        c+='<div class="flex justify-between items-center"><div><strong>\uD83C\uDFAC '+esc(p.title)+'</strong>';
        if(p.course_title) c+=' <span class="text-sm text-muted">\u2192 '+esc(p.course_title)+'</span>';
        c+='</div><span class="badge" style="background:'+(cols[p.status]||'#ccc')+';color:#fff;font-size:10px">'+(labs[p.status]||p.status)+'</span></div>';
        if(p.reasoning){c+='<details class="mt-1"><summary class="text-sm" style="cursor:pointer;color:var(--primary,#6366F1)">\uD83E\uDDE0 Reasoning</summary>';c+='<p class="text-sm text-muted mt-1" style="margin:0">'+esc(p.reasoning)+'</p></details>';}
        if(p.push_text)c+='<div class="text-sm mt-1" style="background:var(--bg-secondary,#F3F4F6);padding:4px 8px;border-radius:4px">\uD83D\uDCE3 <em>'+esc(p.push_text)+'</em></div>';
        if(!ro&&p.status==='pending'){c+='<div class="flex gap-2 mt-2"><button class="btn btn-primary btn-sm" data-a="'+p.id+'">\u2705</button><button class="btn btn-ghost btn-sm" data-r="'+p.id+'">\u274C</button></div>';}
        if(p.room_id){c+='<p class="text-sm text-muted mt-1" style="margin:0">'+(p.evergreen_video_url?'\uD83C\uDFAC Video fertig':'\u23F3 Video wird erstellt')+' \u2014 Raum #'+p.room_id+'</p>';}
        c+='</div></div>';return c;
    }

    function bind(id,ev,fn){var el=document.getElementById(id);if(el)el.addEventListener(ev,fn);}
    function fmtDate(d){return new Date(d).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'});}
    async function toggleAP(on,s){try{await API.post('/admin/gc-autopilot/toggle',{enabled:on,max_per_week:3});Toast.success(on?'Autopilot aktiviert!':'Deaktiviert');await load(s);}catch(e){Toast.error(e.message);}}
    async function save(){var m=document.getElementById('gca-max');try{await API.post('/admin/gc-autopilot/toggle',{enabled:true,max_per_week:m?parseInt(m.value)||3:3});Toast.success('Gespeichert');}catch(e){Toast.error(e.message);}}
    async function gen(s){var b=document.getElementById('gca-gen');if(b){b.disabled=true;b.textContent='\u23F3 KI w\u00e4hlt Kurs...';}try{var r=await API.post('/admin/gc-autopilot/generate');Toast.success('Workshop f\u00fcr "'+(r.target_course||'Kurs')+'" wird erstellt!');await load(s);}catch(e){Toast.error(e.message);if(b){b.disabled=false;b.textContent='\uD83C\uDFAC N\u00e4chsten Workshop erstellen';}}}
    async function approve(id,s){try{await API.post('/admin/gc-autopilot/proposals/'+id+'/approve');Toast.success('Erstellt!');await load(s);}catch(e){Toast.error(e.message);}}
    async function reject(id,s){try{await API.post('/admin/gc-autopilot/proposals/'+id+'/reject');await load(s);}catch(e){Toast.error(e.message);}}
    function esc(s){if(!s)return'';return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
})();
