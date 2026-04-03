/**
 * admin-gc-autopilot.js v2.0 — Vollautonomer KI-Autopilot
 * Zeigt Lifecycle-Status, aktive Sessions, Pitch-Ergebnisse.
 * Admin muss nichts tun — kann aber manuell eingreifen.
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
        try {
            var res = await API.get('/admin/gc-autopilot');
            render(section, res);
        } catch (e) { section.innerHTML = '<div class="card-body text-muted text-sm">Autopilot nicht verf\u00fcgbar</div>'; }
    }

    function render(section, data) {
        var on = data.enabled;
        var pending = (data.proposals||[]).filter(function(p) { return p.status === 'pending'; });
        var recent = (data.proposals||[]).filter(function(p) { return p.status !== 'pending'; }).slice(0, 5);
        var active = data.active_sessions || [];

        var h = '<div class="card-body" style="padding:16px">';
        h += '<div class="flex justify-between items-center mb-3">';
        h += '<div class="flex items-center gap-2"><span style="font-size:20px">\uD83E\uDD16</span><h3 style="margin:0">KI-Autopilot</h3>';
        h += '<span class="badge ' + (on ? 'badge-success' : 'badge-neutral') + '">' + (on ? 'Vollautonomer Modus' : 'Aus') + '</span></div>';
        h += '<label class="toggle-switch" style="cursor:pointer"><input type="checkbox" id="gca-toggle"' + (on ? ' checked' : '') + '><span class="toggle-slider"></span></label></div>';

        if (on) {
            // Einstellungen
            h += '<div class="flex gap-3 mb-3 text-sm" style="flex-wrap:wrap;align-items:center">';
            h += '<span class="text-muted">Max/Woche:</span> <input type="number" id="gca-max-week" class="form-input" style="width:55px;padding:4px 8px" value="' + (data.max_per_week||3) + '" min="1" max="7">';
            h += '<span class="text-muted">Diese Woche: <strong>' + (data.created_this_week||0) + '/' + (data.max_per_week||3) + '</strong></span>';
            h += '<button class="btn btn-ghost btn-sm" id="gca-save">\u2714</button></div>';

            // Aktive KI-Sessions
            if (active.length > 0) {
                h += '<div class="mb-3">';
                active.forEach(function(s) {
                    var badge = s.status === 'live' ? '<span class="badge badge-success">\u25CF LIVE</span>' : '<span class="badge badge-info">Geplant</span>';
                    h += '<div class="flex justify-between items-center" style="padding:6px 0;border-bottom:1px solid var(--border,#E5E7EB)">';
                    h += '<div><strong>' + esc(s.title) + '</strong> ' + badge + '</div>';
                    if (s.scheduled_at) h += '<span class="text-sm text-muted">' + new Date(s.scheduled_at).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'}) + '</span>';
                    h += '</div>';
                });
                h += '</div>';
            }

            // Manuell auslösen
            h += '<button class="btn btn-primary btn-sm mb-3" id="gca-generate">\u2728 Jetzt Session erstellen lassen</button>';

            // Offene Vorschläge (Fallback wenn Auto-Approve aus)
            if (pending.length > 0) {
                h += '<h4 class="mb-2">Offene Vorschl\u00e4ge</h4>';
                pending.forEach(function(p) { h += proposalCard(p, false); });
            }

            // Historie
            if (recent.length > 0) {
                h += '<details class="mt-3"><summary class="text-sm text-muted" style="cursor:pointer">Historie (' + recent.length + ')</summary><div class="mt-2">';
                recent.forEach(function(p) { h += proposalCard(p, true); });
                h += '</div></details>';
            }

            h += '<p class="text-muted text-sm mt-2" style="margin:0">Die KI analysiert t\u00e4glich deine Community, erstellt passende Sessions, startet sie automatisch, moderiert per KI-Coach und pitcht am Ende den passenden Kurs.</p>';
        } else {
            h += '<p class="text-muted text-sm mb-0">Aktiviere den Autopilot — die KI \u00fcbernimmt 99% des Gruppencoachings: erstellen, ank\u00fcndigen, durchf\u00fchren, Kurse pitchen. Du verdienst, ohne einzugreifen.</p>';
        }
        h += '</div>';
        section.innerHTML = h;

        var toggle = document.getElementById('gca-toggle');
        if (toggle) toggle.addEventListener('change', function() { toggleAP(this.checked, section); });
        var gen = document.getElementById('gca-generate');
        if (gen) gen.addEventListener('click', function() { generate(section); });
        var save = document.getElementById('gca-save');
        if (save) save.addEventListener('click', function() { saveSettings(section); });
        section.querySelectorAll('[data-approve]').forEach(function(b) { b.addEventListener('click', function() { approve(+this.dataset.approve, section); }); });
        section.querySelectorAll('[data-reject]').forEach(function(b) { b.addEventListener('click', function() { reject(+this.dataset.reject, section); }); });
    }

    function proposalCard(p, readonly) {
        var colors = {pending:'#F59E0B',approved:'#10B981',rejected:'#EF4444',expired:'#9CA3AF'};
        var labels = {pending:'Offen',approved:'Erstellt',rejected:'Abgelehnt',expired:'Abgelaufen'};
        var c = '<div class="card mb-2" style="border-left:3px solid '+(colors[p.status]||'#ccc')+'">';
        c += '<div class="card-body" style="padding:10px">';
        c += '<div class="flex justify-between items-center"><strong>'+esc(p.title)+'</strong>';
        c += '<span class="badge" style="background:'+(colors[p.status]||'#ccc')+';color:#fff;font-size:10px">'+(labels[p.status]||p.status)+'</span></div>';
        c += '<div class="flex gap-3 text-sm text-muted mt-1">';
        c += '<span>\uD83D\uDC65 '+((p.suggested_max_participants||'?'))+'</span>';
        c += '<span>\u23F1 '+(p.suggested_duration_minutes||45)+' Min</span>';
        if (p.suggested_scheduled_at) c += '<span>\uD83D\uDCC5 '+new Date(p.suggested_scheduled_at).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})+'</span>';
        c += '</div>';
        if (p.reasoning) {
            c += '<details class="mt-1"><summary class="text-sm" style="cursor:pointer;color:var(--primary,#6366F1)">\uD83E\uDDE0 Reasoning</summary>';
            c += '<p class="text-sm text-muted mt-1" style="margin:0">'+esc(p.reasoning)+'</p></details>';
        }
        if (p.push_text) c += '<div class="text-sm mt-1" style="background:var(--bg-secondary,#F3F4F6);padding:4px 8px;border-radius:4px">\uD83D\uDCE3 <em>'+esc(p.push_text)+'</em></div>';
        if (!readonly && p.status === 'pending') {
            c += '<div class="flex gap-2 mt-2"><button class="btn btn-primary btn-sm" data-approve="'+p.id+'">\u2705 Genehmigen</button>';
            c += '<button class="btn btn-ghost btn-sm" data-reject="'+p.id+'">\u274C</button></div>';
        }
        if (p.room_id) c += '<p class="text-sm text-muted mt-1" style="margin:0">\u2705 Raum #'+p.room_id+'</p>';
        c += '</div></div>';
        return c;
    }

    async function toggleAP(on, s) {
        try {
            await API.post('/admin/gc-autopilot/toggle',{enabled:on,auto_approve:true,max_per_week:3});
            Toast.success(on?'Autopilot aktiviert \u2014 die KI \u00fcbernimmt!':'Autopilot deaktiviert');
            await loadData(s);
        } catch(e) { Toast.error(e.message||'Fehler'); }
    }
    async function saveSettings(s) {
        var max = document.getElementById('gca-max-week');
        try {
            await API.post('/admin/gc-autopilot/toggle',{enabled:true,auto_approve:true,max_per_week:max?parseInt(max.value)||3:3});
            Toast.success('Gespeichert');
        } catch(e) { Toast.error(e.message||'Fehler'); }
    }
    async function generate(s) {
        var btn = document.getElementById('gca-generate');
        if (btn) { btn.disabled = true; btn.textContent = '\u23F3 KI erstellt Session...'; }
        try {
            var res = await API.post('/admin/gc-autopilot/generate');
            Toast.success('Session #'+(res.room_id||'')+' erstellt!');
            await loadData(s);
            // Raumliste neu laden
            setTimeout(function() { if(typeof Router!=='undefined') Router.navigate('/admin/group-coaching'); }, 500);
        } catch(e) {
            Toast.error(e.message||'Fehler');
            if (btn) { btn.disabled = false; btn.textContent = '\u2728 Jetzt Session erstellen lassen'; }
        }
    }
    async function approve(id, s) {
        try {
            await API.post('/admin/gc-autopilot/proposals/'+id+'/approve');
            Toast.success('Session erstellt!');
            await loadData(s);
        } catch(e) { Toast.error(e.message||'Fehler'); }
    }
    async function reject(id, s) {
        try {
            await API.post('/admin/gc-autopilot/proposals/'+id+'/reject');
            Toast.info('Abgelehnt');
            await loadData(s);
        } catch(e) { Toast.error(e.message||'Fehler'); }
    }
    function esc(s) { if(!s)return''; return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
})();
