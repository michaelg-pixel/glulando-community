/**
 * admin-gc-autopilot.js v1.0
 * KI-Autopilot UI für Gruppencoaching — zeigt Toggle, Vorschläge, Reasoning
 * Wird in die bestehende Group-Coaching-Seite injiziert.
 */
(function() {
    'use strict';

    var _origPage = window.PageAdminGroupCoaching;
    if (!_origPage) return;

    window.PageAdminGroupCoaching = function(params, el) {
        _origPage(params, el);
        setTimeout(function() { injectAutopilotSection(); }, 300);
    };
    // Route nochmal registrieren damit Patch greift
    Router.add('/admin/group-coaching', window.PageAdminGroupCoaching, { auth: true, admin: true });

    async function injectAutopilotSection() {
        var target = document.querySelector('.admin-gc');
        if (!target) return;
        var section = document.createElement('div');
        section.id = 'gc-autopilot-section';
        section.className = 'card mb-4';
        section.innerHTML = '<div class="card-body"><div class="skeleton" style="height:60px"></div></div>';
        // Nach dem Header einfügen
        var header = target.querySelector('.flex.justify-between');
        if (header && header.nextSibling) {
            target.insertBefore(section, header.nextSibling);
        } else {
            target.prepend(section);
        }
        await loadAutopilotData(section);
    }

    async function loadAutopilotData(section) {
        try {
            var res = await API.get('/admin/gc-autopilot');
            renderAutopilot(section, res);
        } catch (e) {
            section.innerHTML = '<div class="card-body text-muted text-sm">Autopilot nicht verf\u00fcgbar</div>';
        }
    }

    function renderAutopilot(section, data) {
        var enabled = data.enabled;
        var proposals = data.proposals || [];
        var pending = proposals.filter(function(p) { return p.status === 'pending'; });
        var recent = proposals.filter(function(p) { return p.status !== 'pending'; }).slice(0, 3);

        var h = '<div class="card-body" style="padding:16px">';
        // Header mit Toggle
        h += '<div class="flex justify-between items-center mb-3">';
        h += '<div class="flex items-center gap-2"><span style="font-size:20px">\uD83E\uDD16</span><h3 style="margin:0">KI-Autopilot</h3>';
        h += '<span class="badge ' + (enabled ? 'badge-success' : 'badge-neutral') + '">' + (enabled ? 'Aktiv' : 'Aus') + '</span></div>';
        h += '<label class="toggle-switch" style="cursor:pointer"><input type="checkbox" id="gca-toggle"' + (enabled ? ' checked' : '') + '><span class="toggle-slider"></span></label>';
        h += '</div>';

        if (enabled) {
            // Einstellungen
            h += '<div class="flex gap-3 mb-3 text-sm" style="flex-wrap:wrap">';
            h += '<label class="flex items-center gap-1"><input type="checkbox" id="gca-auto-approve"' + (data.auto_approve ? ' checked' : '') + '> Auto-Genehmigen</label>';
            h += '<label class="flex items-center gap-1">Max/Woche: <input type="number" id="gca-max-week" class="form-input" style="width:60px;padding:4px 8px" value="' + (data.max_per_week || 2) + '" min="1" max="7"></label>';
            h += '<span class="text-muted">Diese Woche: ' + (data.created_this_week || 0) + '/' + (data.max_per_week || 2) + '</span>';
            h += '<button class="btn btn-ghost btn-sm" id="gca-save-settings">\u2714 Speichern</button>';
            h += '</div>';

            // Generate-Button
            h += '<button class="btn btn-primary btn-sm mb-3" id="gca-generate">';
            h += '\u2728 KI-Vorschlag generieren</button>';

            // Offene Vorschläge
            if (pending.length > 0) {
                h += '<h4 class="mb-2">Offene Vorschl\u00e4ge</h4>';
                pending.forEach(function(p) { h += renderProposalCard(p); });
            }

            // Letzte Aktionen
            if (recent.length > 0) {
                h += '<details class="mt-3"><summary class="text-sm text-muted" style="cursor:pointer">Letzte Aktionen (' + recent.length + ')</summary>';
                recent.forEach(function(p) { h += renderProposalCard(p, true); });
                h += '</details>';
            }

            if (data.last_run) {
                h += '<p class="text-muted text-sm mt-2">Letzter Check: ' + new Date(data.last_run).toLocaleString('de-DE') + '</p>';
            }
        } else {
            h += '<p class="text-muted text-sm mb-0">Aktiviere den Autopilot und die KI erstellt selbstst\u00e4ndig Gruppencoaching-Sessions basierend auf Community-Aktivit\u00e4t, Trends und offenen Fragen.</p>';
        }
        h += '</div>';
        section.innerHTML = h;

        // Events binden
        var toggle = document.getElementById('gca-toggle');
        if (toggle) toggle.addEventListener('change', function() { toggleAutopilot(this.checked, section); });

        var genBtn = document.getElementById('gca-generate');
        if (genBtn) genBtn.addEventListener('click', function() { generateProposal(section); });

        var saveBtn = document.getElementById('gca-save-settings');
        if (saveBtn) saveBtn.addEventListener('click', function() { saveSettings(section); });

        // Approve/Reject Buttons
        section.querySelectorAll('[data-gca-approve]').forEach(function(btn) {
            btn.addEventListener('click', function() { approveProposal(+this.dataset.gcaApprove, section); });
        });
        section.querySelectorAll('[data-gca-reject]').forEach(function(btn) {
            btn.addEventListener('click', function() { rejectProposal(+this.dataset.gcaReject, section); });
        });
    }

    function renderProposalCard(p, readonly) {
        var statusColors = { pending: '#F59E0B', approved: '#10B981', rejected: '#EF4444', expired: '#9CA3AF' };
        var statusLabels = { pending: 'Offen', approved: 'Genehmigt', rejected: 'Abgelehnt', expired: 'Abgelaufen' };
        var c = '<div class="card mb-2" style="border-left:3px solid ' + (statusColors[p.status] || '#ccc') + '">';
        c += '<div class="card-body" style="padding:12px">';
        c += '<div class="flex justify-between items-center mb-1">';
        c += '<strong>' + esc(p.title) + '</strong>';
        c += '<span class="badge" style="background:' + (statusColors[p.status] || '#ccc') + ';color:#fff;font-size:11px">' + (statusLabels[p.status] || p.status) + '</span>';
        c += '</div>';
        if (p.description) c += '<p class="text-sm text-muted mb-1" style="margin:0">' + esc(p.description).substring(0, 150) + '</p>';
        c += '<div class="flex gap-3 text-sm text-muted mb-1">';
        c += '<span>\uD83D\uDC65 max ' + (p.suggested_max_participants || '?') + '</span>';
        c += '<span>\u23F1 ' + (p.suggested_duration_minutes || 60) + ' Min</span>';
        if (p.suggested_scheduled_at) c += '<span>\uD83D\uDCC5 ' + new Date(p.suggested_scheduled_at).toLocaleString('de-DE') + '</span>';
        c += '</div>';
        if (p.reasoning) {
            c += '<details class="mb-1"><summary class="text-sm" style="cursor:pointer;color:var(--primary,#6366F1)">\uD83E\uDDE0 KI-Reasoning</summary>';
            c += '<p class="text-sm text-muted mt-1" style="margin-bottom:0">' + esc(p.reasoning) + '</p></details>';
        }
        if (p.push_text) {
            c += '<div class="text-sm" style="background:var(--bg-secondary,#F3F4F6);padding:6px 10px;border-radius:6px;margin-top:4px">';
            c += '\uD83D\uDCE3 <em>' + esc(p.push_text) + '</em></div>';
        }
        if (!readonly && p.status === 'pending') {
            c += '<div class="flex gap-2 mt-2">';
            c += '<button class="btn btn-primary btn-sm" data-gca-approve="' + p.id + '">\u2705 Genehmigen & Erstellen</button>';
            c += '<button class="btn btn-ghost btn-sm" data-gca-reject="' + p.id + '">\u274C Ablehnen</button>';
            c += '</div>';
        }
        if (p.room_id) c += '<p class="text-sm text-muted mt-1" style="margin:0">Raum #' + p.room_id + ' erstellt</p>';
        c += '</div></div>';
        return c;
    }

    async function toggleAutopilot(on, section) {
        try {
            await API.post('/admin/gc-autopilot/toggle', { enabled: on, auto_approve: false, max_per_week: 2 });
            Toast.success(on ? 'Autopilot aktiviert' : 'Autopilot deaktiviert');
            await loadAutopilotData(section);
        } catch (e) { Toast.error(e.message || 'Fehler'); }
    }

    async function saveSettings(section) {
        var autoApprove = document.getElementById('gca-auto-approve');
        var maxWeek = document.getElementById('gca-max-week');
        try {
            await API.post('/admin/gc-autopilot/toggle', {
                enabled: true,
                auto_approve: autoApprove ? autoApprove.checked : false,
                max_per_week: maxWeek ? parseInt(maxWeek.value) || 2 : 2
            });
            Toast.success('Einstellungen gespeichert');
        } catch (e) { Toast.error(e.message || 'Fehler'); }
    }

    async function generateProposal(section) {
        var btn = document.getElementById('gca-generate');
        if (btn) { btn.disabled = true; btn.textContent = '\u23F3 KI analysiert Community...'; }
        try {
            var res = await API.post('/admin/gc-autopilot/generate');
            Toast.success('Vorschlag generiert!');
            await loadAutopilotData(section);
        } catch (e) {
            Toast.error(e.message || 'KI konnte keinen Vorschlag erstellen');
            if (btn) { btn.disabled = false; btn.textContent = '\u2728 KI-Vorschlag generieren'; }
        }
    }

    async function approveProposal(id, section) {
        if (!confirm('Session erstellen und Members benachrichtigen?')) return;
        try {
            var res = await API.post('/admin/gc-autopilot/proposals/' + id + '/approve');
            Toast.success('Session #' + (res.room_id || '') + ' erstellt!');
            await loadAutopilotData(section);
            // Raumliste auch neu laden
            if (typeof window.loadRooms === 'function') window.loadRooms();
        } catch (e) { Toast.error(e.message || 'Fehler'); }
    }

    async function rejectProposal(id, section) {
        try {
            await API.post('/admin/gc-autopilot/proposals/' + id + '/reject');
            Toast.info('Vorschlag abgelehnt');
            await loadAutopilotData(section);
        } catch (e) { Toast.error(e.message || 'Fehler'); }
    }

    function esc(s) { if (!s) return ''; return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
})();
