/**
 * glulando.de Lite — SuperAdmin Sale-Page Stats Widget v1.0
 * 27.05.2026 — Aufrufe der /sale-Marketing-Seite (anonym getrackt).
 *
 * Aktiv NUR im SuperAdmin-Bereich (body.sa-active), rendert eine Card
 * oben im SuperAdmin-Dashboard. Muster: superadmin-mail-stats.js.
 *
 * Endpoint: GET /api/v1/superadmin/sale-stats
 * Refresh: 60 s solange das Widget sichtbar ist.
 */
(function () {
    'use strict';

    var WIDGET_ID = 'gl-sale-stats-widget';
    var REFRESH_MS = 60000;
    var refreshTimer = null;
    var lastPath = '';

    function shouldRender() {
        if (!document.body.classList.contains('sa-active')) return false;
        var p = location.pathname;
        return p === '/superadmin' || p === '/superadmin/' || p === '/superadmin/dashboard';
    }

    function api() { return (window.API && window.API.base) || '/api/v1'; }
    function token() { try { return localStorage.getItem('gl_token') || ''; } catch (e) { return ''; } }

    async function fetchStats() {
        try {
            var res = await fetch(api() + '/superadmin/sale-stats', {
                headers: { 'Authorization': 'Bearer ' + token(), 'Accept': 'application/json' },
                credentials: 'include'
            });
            if (!res.ok) return null;
            var json = await res.json();
            return json && json.data ? json.data : null;
        } catch (e) {
            console.warn('[SaleStats] fetch failed:', e);
            return null;
        }
    }

    function findContentContainer() {
        return document.querySelector('.page-content') ||
               document.querySelector('.main-content') ||
               null;
    }

    function statCell(value, label, color) {
        return '<div style="background:#0F172A;padding:10px;border-radius:6px;text-align:center;">'
            + '<div style="font-size:22px;font-weight:700;color:' + color + ';">' + value + '</div>'
            + '<div style="font-size:10px;color:#94A3B8;text-transform:uppercase;letter-spacing:.5px;">' + label + '</div>'
            + '</div>';
    }

    function bars(last7) {
        if (!last7 || !last7.length) {
            return '<div style="font-size:12px;color:#94A3B8;text-align:center;padding:8px;">Noch keine Aufrufe in den letzten 7 Tagen</div>';
        }
        var max = 1;
        last7.forEach(function (d) { if (d.views > max) max = d.views; });
        var cells = last7.map(function (d) {
            var h = Math.max(4, Math.round((d.views / max) * 56));
            var lbl = (d.day || '').slice(5); // MM-DD
            return '<div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:4px;">'
                + '<div style="font-size:10px;color:#E2E8F0;font-weight:600;">' + d.views + '</div>'
                + '<div style="width:100%;max-width:26px;height:' + h + 'px;background:#3B82F6;border-radius:4px 4px 0 0;"></div>'
                + '<div style="font-size:9px;color:#64748B;">' + lbl + '</div>'
                + '</div>';
        }).join('');
        return '<div style="display:flex;align-items:flex-end;gap:6px;height:84px;margin-top:6px;">' + cells + '</div>';
    }

    function renderWidget(data) {
        var existing = document.getElementById(WIDGET_ID);
        if (!data) { if (existing) existing.remove(); return; }

        var html = ''
            + '<div style="background:#1E293B;border:1px solid #334155;border-radius:12px;padding:14px;margin:12px 0;color:#E2E8F0;font-family:Inter,-apple-system,sans-serif;">'
            + '  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;flex-wrap:wrap;gap:8px;">'
            + '    <div style="font-size:14px;font-weight:700;">&#128184; Sale-Seite &middot; Aufrufe</div>'
            + '    <a href="/sale" target="_blank" rel="noopener" style="font-size:11px;color:#3B82F6;text-decoration:none;">/sale &#8599;</a>'
            + '  </div>'
            + '  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(90px,1fr));gap:8px;margin-bottom:10px;">'
            + statCell(data.today || 0, 'Heute', '#10B981')
            + statCell(data.week || 0, '7 Tage', '#3B82F6')
            + statCell(data.total || 0, 'Gesamt', '#F59E0B')
            + '  </div>'
            + bars(data.last7)
            + '</div>';

        if (existing) { existing.innerHTML = html; return; }

        var content = findContentContainer();
        if (!content) return;

        var wrap = document.createElement('div');
        wrap.id = WIDGET_ID;
        wrap.innerHTML = html;
        if (content.firstChild) content.insertBefore(wrap, content.firstChild);
        else content.appendChild(wrap);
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

    function startTimer() { if (!refreshTimer) refreshTimer = setInterval(refresh, REFRESH_MS); }
    function stopTimer() { if (refreshTimer) { clearInterval(refreshTimer); refreshTimer = null; } }
    function watchPath() { if (location.pathname !== lastPath) { lastPath = location.pathname; refresh(); } }

    function boot() {
        refresh();
        startTimer();
        setInterval(watchPath, 1000);
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) stopTimer();
            else { refresh(); startTimer(); }
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
