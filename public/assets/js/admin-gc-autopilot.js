/**
 * admin-gc-autopilot.js v3.0 — Workshop-Video Autopilot
 * KI erstellt Workshop-Videos: Skript → TTS → Video → Evergreen-Room
 * Members schauen Video + KI-Chat daneben + Kurs-Pitch am Ende
 */
(function() {
    'use strict';
    var _origPage = window.PageAdminGroupCoaching;
    if (!_origPage) return;

    window.PageAdminGroupCoaching = function(params, el) {
        _origPage(params, el);
        setTimeout(function() { injectAutopilotSection(); }, 300);
    };
    Router.add('/admin/group-coaching', window.PageAdminGroupCoaching, { auth: true, admin: true });

    async function injectAutopilotSection() {
        var target = document.querySelector('.admin-gc');
        if (!target) return;
        var section = document.createElement('div');
        section.id = 'gc-autopilot-section';
        section.className = 'card mb-4';
        section.innerHTML = '<div class="card-body"><div class="skeleton" style="height:60px"></div></div>';
        var header = target.querySelector('.flex.justify-between');
        if (header && header.nextSibling) target.insertBefore(section, header.nextSibling);
        else target.prepend(section);
        await loadData(section);
    }

    async function loadData(section) {
        try { render(section, await API.get('/admin/gc-autopilot')); }
        catch (e) { section.innerHTML = '<div class="card-body text-muted text-sm">Autopilot nicht verf\u00fcgbar</div>'; }
    }

    function render(section, data) {
        var on = data.enabled;
        var pending = (data.proposals||[]).filter(function(p) { return p.status === 'pending'; });
        var recent = (data.proposals||[]).filter(function(p) { return p.status !== 'pending'; }).slice(0,5);
        var active = data.active_sessions || [];
        var vQueue = data.video_queue || [];

        var h = '<div class="card-body" style="padding:16px">';
        h += '<div class="flex justify-between items-center mb-3">';
        h += '<div class="flex items-center gap-2"><span style="font-size:20px">\uD83C\uDFAC</span><h3 style="margin:0">KI Workshop-Autopilot</h3>';
        h += '<span class="badge '+(on?'badge-success':'badge-neutral')+'">'+(on?'Aktiv':'Aus')+'</span></div>';
        h += '<label class="toggle-switch" style="cursor:pointer"><input type="checkbox" id="gca-toggle"'+(on?' checked':'')+'><span class="toggle-slider"></span></label></div>';

        if (on) {
            h += '<div class="flex gap-3 mb-3 text-sm" style="flex-wrap:wrap;align-items:center">';
            h += '<span class="text-muted">Max/Woche:</span> <input type="number" id="gca-max-week" class="form-input" style="width:55px;padding:4px 8px" value="'+(data.max_per_week||3)+'" min="1" max="7">';
            h += '<span class="text-muted">Diese Woche: <strong>'+(data.created_this_week||0)+'/'+(data.max_per_week||3)+'</strong></span>';
            h += '<button class="btn btn-ghost btn-sm" id="gca-save">\u2714</button></div>';

            // Video-Queue Status
            if (vQueue.length > 0) {
                h += '<div class="mb-3" style="background:var(--bg-secondary,#F3F4F6);padding:8px 12px;border-radius:8px">';
                h += '<span class="text-sm">\u23F3 <strong>'+vQueue.length+' Workshop-Video(s)</strong> werden generiert...</span></div>';
            }

            // Aktive Workshops
            if (active.length > 0) {
                h += '<div class="mb-3">';
                active.forEach(function(s) {
                    var hasVideo = !!s.evergreen_video_url;
                    var badge = s.status === 'live' ? '<span class="badge badge-success">\u25CF LIVE</span>'
                        : hasVideo ? '<span class="badge badge-info">\u2705 Video fertig</span>'
                        : '<span class="badge badge-neutral">\u23F3 Video wird erstellt</span>';
                    h += '<div class="flex justify-between items-center" style="padding:6px 0;border-bottom:1px solid var(--border,#E5E7EB)">';
                    h += '<div><strong>'+esc(s.title)+'</strong> '+badge+'</div>';
                    if (s.scheduled_at) h += '<span class="text-sm text-muted">'+new Date(s.scheduled_at).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})+'</span>';
                    h += '</div>';
                });
                h += '</div>';
            }

            h += '<button class="btn btn-primary btn-sm mb-3" id="gca-generate">\uD83C\uDFAC Workshop erstellen lassen</button>';

            if (pending.length > 0) {
                h += '<h4 class="mb-2">Offene Vorschl\u00e4ge</h4>';
                pending.forEach(function(p) { h += proposalCard(p, false); });
            }

            if (recent.length > 0) {
                h += '<details class="mt-3"><summary class="text-sm text-muted" style="cursor:pointer">Historie ('+recent.length+')</summary><div class="mt-2">';
                recent.forEach(function(p) { h += proposalCard(p, true); });
                h += '</div></details>';
            }

            h += '<p class="text-muted text-sm mt-2" style="margin:0">Die KI erstellt Workshop-Videos mit echtem Mehrwert + Kurs-Pitch am Ende. Members schauen das Video und k\u00f6nnen per KI-Chat Fragen stellen.</p>';
        } else {
            h += '<p class="text-muted text-sm mb-0">Aktiviere den Autopilot \u2014 die KI erstellt automatisch Workshop-Videos zu Trending-Themen deiner Community. Am Ende jedes Workshops wird der passende Kurs empfohlen.</p>';
        }
        h += '</div>';
        section.innerHTML = h;

        bind('gca-toggle', 'change', function() { toggleAP(this.checked, section); });
        bind('gca-generate', 'click', function() { generate(section); });
        bind('gca-save', 'click', function() { saveSettings(); });
        section.querySelectorAll('[data-approve]').forEach(function(b) { b.onclick = function() { approve(+this.dataset.approve, section); }; });
        section.querySelectorAll('[data-reject]').forEach(function(b) { b.onclick = function() { reject(+this.dataset.reject, section); }; });
    }

    function proposalCard(p, readonly) {
        var colors = {pending:'#F59E0B',approved:'#10B981',rejected:'#EF4444',expired:'#9CA3AF'};
        var labels = {pending:'Offen',approved:'\u2705 Erstellt',rejected:'Abgelehnt',expired:'Abgelaufen'};
        var hasVideo = p.evergreen_video_url;
        var c = '<div class="card mb-2" style="border-left:3px solid '+(colors[p.status]||'#ccc')+'">';
        c += '<div class="card-body" style="padding:10px">';
        c += '<div class="flex justify-between items-center"><strong>\uD83C\uDFAC '+esc(p.title)+'</strong>';
        c += '<span class="badge" style="background:'+(colors[p.status]||'#ccc')+';color:#fff;font-size:10px">'+(labels[p.status]||p.status)+'</span></div>';
        if (p.reasoning) {
            c += '<details class="mt-1"><summary class="text-sm" style="cursor:pointer;color:var(--primary,#6366F1)">\uD83E\uDDE0 Reasoning</summary>';
            c += '<p class="text-sm text-muted mt-1" style="margin:0">'+esc(p.reasoning)+'</p></details>';
        }
        if (p.push_text) c += '<div class="text-sm mt-1" style="background:var(--bg-secondary,#F3F4F6);padding:4px 8px;border-radius:4px">\uD83D\uDCE3 <em>'+esc(p.push_text)+'</em></div>';
        if (!readonly && p.status === 'pending') {
            c += '<div class="flex gap-2 mt-2"><button class="btn btn-primary btn-sm" data-approve="'+p.id+'">\u2705 Genehmigen</button>';
            c += '<button class="btn btn-ghost btn-sm" data-reject="'+p.id+'">\u274C</button></div>';
        }
        if (p.room_id) {
            c += '<p class="text-sm text-muted mt-1" style="margin:0">';
            c += hasVideo ? '\uD83C\uDFAC Video fertig — Raum #'+p.room_id : '\u23F3 Video wird generiert — Raum #'+p.room_id;
            c += '</p>';
        }
        c += '</div></div>';
        return c;
    }

    function bind(id, ev, fn) { var el = document.getElementById(id); if (el) el.addEventListener(ev, fn); }
    async function toggleAP(on, s) { try { await API.post('/admin/gc-autopilot/toggle',{enabled:on,auto_approve:true,max_per_week:3}); Toast.success(on?'Workshop-Autopilot aktiviert!':'Deaktiviert'); await loadData(s); } catch(e) { Toast.error(e.message); } }
    async function saveSettings() { var max = document.getElementById('gca-max-week'); try { await API.post('/admin/gc-autopilot/toggle',{enabled:true,auto_approve:true,max_per_week:max?parseInt(max.value)||3:3}); Toast.success('Gespeichert'); } catch(e) { Toast.error(e.message); } }
    async function generate(s) { var btn = document.getElementById('gca-generate'); if (btn) { btn.disabled = true; btn.textContent = '\u23F3 KI erstellt Workshop...'; } try { await API.post('/admin/gc-autopilot/generate'); Toast.success('Workshop wird erstellt! Video-Generierung l\u00e4uft im Hintergrund.'); await loadData(s); } catch(e) { Toast.error(e.message); if (btn) { btn.disabled = false; btn.textContent = '\uD83C\uDFAC Workshop erstellen lassen'; } } }
    async function approve(id, s) { try { await API.post('/admin/gc-autopilot/proposals/'+id+'/approve'); Toast.success('Workshop wird erstellt!'); await loadData(s); } catch(e) { Toast.error(e.message); } }
    async function reject(id, s) { try { await API.post('/admin/gc-autopilot/proposals/'+id+'/reject'); Toast.info('Abgelehnt'); await loadData(s); } catch(e) { Toast.error(e.message); } }
    function esc(s) { if(!s)return''; return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
})();
