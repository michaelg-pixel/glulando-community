/**
 * glulando.de Lite — SuperAdmin Mail-Stats Widget v1.1
 * 03.05.2026 — Mail-Verbrauch + Bot-Schutz-Status fuer SuperAdmin.
 * 05.05.2026 v1.1 — UI-Fix: Widget rendert NICHT mehr auf /superadmin/settings
 *                   und /superadmin/system (verursachte Overlap mit Sidebar
 *                   weil Layout-Container dort kein page-content Wrapper hat).
 *                   Fallback auf body.appendChild entfernt — wenn kein sauberer
 *                   Content-Container gefunden wird, rendert das Widget gar nicht.
 *
 * Aktiv NUR im SuperAdmin-Bereich (body.sa-active).
 * Rendert ein Card-Widget nur auf /superadmin Dashboard.
 *
 * Endpoint: GET /api/v1/superadmin/mail-stats
 * Refresh: 60 Sekunden Auto-Reload solange Widget sichtbar.
 */
(function () {
    'use strict';

    var WIDGET_ID = 'gl-mail-stats-widget';
    var REFRESH_MS = 60000;
    var refreshTimer = null;
    var lastPath = '';

    function shouldRender() {
        if (!document.body.classList.contains('sa-active')) return false;
        var p = location.pathname;
        // Nur auf Dashboard — nicht auf Settings/System (UI-Overlap-Problem)
        return p === '/superadmin' ||
               p === '/superadmin/' ||
               p === '/superadmin/dashboard';
    }

    function api() {
        return (window.API && window.API.base) || '/api/v1';
    }

    function token() {
        try { return localStorage.getItem('gl_token') || ''; } catch (e) { return ''; }
    }

    async function fetchStats() {
        try {
            var res = await fetch(api() + '/superadmin/mail-stats', {
                headers: { 'Authorization': 'Bearer ' + token(), 'Accept': 'application/json' },
                credentials: 'include'
            });
            if (!res.ok) return null;
            var json = await res.json();
            return json && json.data ? json.data : null;
        } catch (e) {
            console.warn('[MailStats] fetch failed:', e);
            return null;
        }
    }

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    }); }

    function findContentContainer() {
        // Nur SAUBERE Content-Container — kein body-Fallback mehr,
        // sonst rendert das Widget oben links absolute und ueberlappt Sidebar.
        return document.querySelector('.page-content') ||
               document.querySelector('.main-content') ||
               null;
    }

    function renderWidget(data) {
        var existing = document.getElementById(WIDGET_ID);
        if (!data) {
            if (existing) existing.remove();
            return;
        }

        var t = data.today || {};
        var prot = data.protection_status || {};
        var top = data.top_tenants_today || [];
        var susp = data.suspicious_ips_today || [];

        var protBadges = [
            { k: 'honeypot',   l: 'Honeypot',   on: !!prot.honeypot },
            { k: 'rate_limit', l: 'Rate-Limit', on: !!prot.rate_limit },
            { k: 'turnstile',  l: 'Turnstile',  on: !!prot.turnstile }
        ].map(function (b) {
            var color = b.on ? '#10B981' : '#94A3B8';
            var icon = b.on ? '&#10003;' : '&#9675;';
            return '<span style="display:inline-flex;align-items:center;gap:4px;padding:3px 8px;border-radius:12px;background:' + color + '22;color:' + color + ';font-size:11px;font-weight:600;">' + icon + ' ' + esc(b.l) + '</span>';
        }).join(' ');

        var topRows = top.length === 0
            ? '<tr><td colspan="2" style="padding:8px;color:#94A3B8;font-size:12px;text-align:center;">Heute noch keine Anmeldungen</td></tr>'
            : top.map(function (t) {
                return '<tr>'
                    + '<td style="padding:6px 4px;font-size:12px;color:#E2E8F0;">' + esc(t.subdomain) + '</td>'
                    + '<td style="padding:6px 4px;font-size:12px;color:#3B82F6;font-weight:600;text-align:right;">' + t.count + '</td>'
                    + '</tr>';
            }).join('');

        var alert = (susp.length > 0)
            ? '<div style="background:#7F1D1D;color:#FECACA;padding:8px 10px;border-radius:6px;font-size:12px;margin-top:10px;">'
              + '&#9888; <strong>' + susp.length + ' verd&auml;chtige IP' + (susp.length > 1 ? 's' : '') + '</strong> heute (>5 Versuche)'
              + '</div>'
            : '';

        var html = ''
            + '<div style="background:#1E293B;border:1px solid #334155;border-radius:12px;padding:14px;margin:12px 0;color:#E2E8F0;font-family:Inter,-apple-system,sans-serif;">'
            + '  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;flex-wrap:wrap;gap:8px;">'
            + '    <div style="font-size:14px;font-weight:700;">&#128231; Mail-Verbrauch heute</div>'
            + '    <div style="display:flex;gap:4px;flex-wrap:wrap;">' + protBadges + '</div>'
            + '  </div>'
            + '  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(80px,1fr));gap:8px;margin-bottom:10px;">'
            + '    <div style="background:#0F172A;padding:8px;border-radius:6px;text-align:center;">'
            + '      <div style="font-size:20px;font-weight:700;color:#10B981;">' + (t.register_success || 0) + '</div>'
            + '      <div style="font-size:10px;color:#94A3B8;text-transform:uppercase;">Erfolgreich</div>'
            + '    </div>'
            + '    <div style="background:#0F172A;padding:8px;border-radius:6px;text-align:center;">'
            + '      <div style="font-size:20px;font-weight:700;color:#EF4444;">' + (t.blocked_total || 0) + '</div>'
            + '      <div style="font-size:10px;color:#94A3B8;text-transform:uppercase;">Geblockt</div>'
            + '    </div>'
            + '    <div style="background:#0F172A;padding:8px;border-radius:6px;text-align:center;">'
            + '      <div style="font-size:20px;font-weight:700;color:#F59E0B;">' + (t.honeypot || 0) + '</div>'
            + '      <div style="font-size:10px;color:#94A3B8;text-transform:uppercase;">Honeypot</div>'
            + '    </div>'
            + '    <div style="background:#0F172A;padding:8px;border-radius:6px;text-align:center;">'
            + '      <div style="font-size:20px;font-weight:700;color:#8B5CF6;">' + (t.rate_limited || 0) + '</div>'
            + '      <div style="font-size:10px;color:#94A3B8;text-transform:uppercase;">Rate-Limit</div>'
            + '    </div>'
            + '  </div>'
            + '  <details style="margin-top:8px;">'
            + '    <summary style="cursor:pointer;font-size:12px;color:#94A3B8;">Top-Tenants heute</summary>'
            + '    <table style="width:100%;margin-top:6px;border-collapse:collapse;">' + topRows + '</table>'
            + '  </details>'
            + alert
            + '</div>';

        if (existing) {
            existing.innerHTML = html;
            return;
        }

        var content = findContentContainer();
        if (!content) {
            // Kein sauberer Container — Widget wird beim naechsten refresh
            // erneut versucht. Niemals an body haengen (Overlap-Risiko).
            return;
        }

        var wrap = document.createElement('div');
        wrap.id = WIDGET_ID;
        wrap.innerHTML = html;
        if (content.firstChild) {
            content.insertBefore(wrap, content.firstChild);
        } else {
            content.appendChild(wrap);
        }
    }

    async function refresh() {
        if (!shouldRender()) {
            var existing = document.getElementById(WIDGET_ID);
            if (existing) existing.remove();
            return;
        }
        var data = await fetchStats();
        renderWidget(data);
    }

    function startTimer() {
        if (refreshTimer) return;
        refreshTimer = setInterval(refresh, REFRESH_MS);
    }

    function stopTimer() {
        if (refreshTimer) { clearInterval(refreshTimer); refreshTimer = null; }
    }

    function watchPath() {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            refresh();
        }
    }

    function boot() {
        refresh();
        startTimer();
        setInterval(watchPath, 1000);
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) { stopTimer(); }
            else { refresh(); startTimer(); }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
