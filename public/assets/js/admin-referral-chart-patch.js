/**
 * admin-referral-chart-patch.js v1.0  (24.08.2026)
 *
 * Ergaenzt /admin/referral (Tab "Leaderboard") um ein horizontales
 * Balkendiagramm der Top-Werber. Die reine Tabelle beantwortete die
 * wichtigste Frage nicht auf einen Blick: WER traegt wie viel? Zahlen in
 * Spalten muss man vergleichen, Balken sieht man.
 *
 * Horizontal statt vertikal, weil Namen als X-Achsen-Label auf dem Handy
 * unlesbar werden. Metrik umschaltbar: Einladungen / Klicks / Punkte.
 *
 * Rein additiv: greift NICHT in die Closure von admin-referral.js ein.
 * Kein MutationObserver (Projektregel) — schlankes Interval mit Guard.
 */
(function () {
    'use strict';

    var FLAG = 'gl-rfc-card';
    var METRIC = 'sales';
    var CACHE = null;
    var CACHE_AT = 0;
    var TOP = 8;

    var METRICS = {
        sales: { label: 'Einladungen', get: function (l) { return +l.total_sales || 0; }, grad: 'linear-gradient(90deg,#34d399,#059669)' },
        clicks: { label: 'Klicks', get: function (l) { return +l.total_clicks || 0; }, grad: 'linear-gradient(90deg,#818cf8,#6366f1)' },
        points: { label: 'Punkte', get: function (l) { return +l.credits_earned || 0; }, grad: 'linear-gradient(90deg,#fbbf24,#f59e0b)' }
    };

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function injectCSS() {
        if (document.getElementById('gl-rfc-css')) return;
        var s = document.createElement('style');
        s.id = 'gl-rfc-css';
        s.textContent =
            '.gl-rfc-head{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px;}' +
            '.gl-rfc-title{margin:0;font-size:15px;font-weight:700;color:#1e293b;}' +
            '.gl-rfc-tabs{display:flex;gap:6px;flex-wrap:wrap;}' +
            '.gl-rfc-tab{border:1px solid #e2e8f0;background:#fff;color:#475569;border-radius:999px;' +
                'padding:7px 13px;font-size:12px;font-weight:600;cursor:pointer;min-height:34px;}' +
            '.gl-rfc-tab.is-on{background:linear-gradient(135deg,#6366f1,#8b5cf6);border-color:transparent;color:#fff;}' +
            '.gl-rfc-kpis{display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap;}' +
            '.gl-rfc-kpi{flex:1;min-width:88px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px 10px;}' +
            '.gl-rfc-kpi b{display:block;font-size:17px;color:#1e293b;line-height:1.2;white-space:nowrap;}' +
            '.gl-rfc-kpi span{font-size:11px;color:#94a3b8;}' +
            '.gl-rfc-row{margin-bottom:11px;}' +
            '.gl-rfc-meta{display:flex;justify-content:space-between;align-items:baseline;gap:8px;margin-bottom:4px;}' +
            '.gl-rfc-name{font-size:12.5px;font-weight:600;color:#334155;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0;}' +
            '.gl-rfc-val{font-size:12.5px;font-weight:700;color:#1e293b;flex-shrink:0;}' +
            '.gl-rfc-sub{font-size:11px;color:#94a3b8;font-weight:500;}' +
            '.gl-rfc-track{height:14px;border-radius:7px;background:#eef2f7;overflow:hidden;}' +
            '.gl-rfc-fill{height:100%;border-radius:7px;transition:width .25s ease;}' +
            '.gl-rfc-empty{padding:22px;text-align:center;color:#94a3b8;font-size:13px;}';
        document.head.appendChild(s);
    }

    function load() {
        if (CACHE && Date.now() - CACHE_AT < 60000) return Promise.resolve(CACHE);
        return Promise.resolve(API.get('/admin/referral/leaderboard')).then(function (r) {
            CACHE = (r && r.leaders) ? r.leaders : [];
            CACHE_AT = Date.now();
            return CACHE;
        }).catch(function () { return []; });
    }

    function draw(box, leaders) {
        var m = METRICS[METRIC];

        var sorted = leaders.slice().sort(function (a, b) { return m.get(b) - m.get(a); }).slice(0, TOP);
        var max = 0;
        sorted.forEach(function (l) { if (m.get(l) > max) max = m.get(l); });

        var sumC = 0, sumS = 0, sumP = 0;
        leaders.forEach(function (l) {
            sumC += (+l.total_clicks || 0);
            sumS += (+l.total_sales || 0);
            sumP += (+l.credits_earned || 0);
        });
        var conv = sumC > 0 ? Math.round(sumS / sumC * 100) + '%' : '\u2013';

        var tabs = Object.keys(METRICS).map(function (k) {
            return '<button class="gl-rfc-tab' + (k === METRIC ? ' is-on' : '') + '" data-m="' + k + '">' +
                METRICS[k].label + '</button>';
        }).join('');

        var rows = sorted.map(function (l, i) {
            var v = m.get(l);
            var w = max > 0 ? Math.max(v > 0 ? 3 : 0, Math.round(v / max * 100)) : 0;
            var medal = i === 0 ? '\uD83E\uDD47 ' : i === 1 ? '\uD83E\uDD48 ' : i === 2 ? '\uD83E\uDD49 ' : (i + 1) + '. ';
            var sub = METRIC === 'sales'
                ? (+l.total_clicks || 0) + ' Klicks'
                : METRIC === 'clicks'
                    ? (+l.total_sales || 0) + ' Einladungen'
                    : (+l.total_sales || 0) + ' Einladungen';
            return '<div class="gl-rfc-row">' +
                '<div class="gl-rfc-meta">' +
                    '<span class="gl-rfc-name">' + medal + esc(l.name || '\u2013') + '</span>' +
                    '<span class="gl-rfc-val">' + v + ' <span class="gl-rfc-sub">\u00b7 ' + sub + '</span></span>' +
                '</div>' +
                '<div class="gl-rfc-track"><div class="gl-rfc-fill" style="width:' + w + '%;background:' + m.grad + '"></div></div>' +
            '</div>';
        }).join('');

        box.innerHTML =
            '<div class="gl-rfc-head">' +
                '<h3 class="gl-rfc-title">\uD83D\uDCCA Top-Werber</h3>' +
                '<div class="gl-rfc-tabs">' + tabs + '</div>' +
            '</div>' +
            '<div class="gl-rfc-kpis">' +
                '<div class="gl-rfc-kpi"><b>' + sumC + '</b><span>Klicks gesamt</span></div>' +
                '<div class="gl-rfc-kpi"><b>' + sumS + '</b><span>Einladungen</span></div>' +
                '<div class="gl-rfc-kpi"><b>' + conv + '</b><span>Conversion</span></div>' +
                '<div class="gl-rfc-kpi"><b>\u2B50 ' + sumP + '</b><span>Punkte</span></div>' +
            '</div>' +
            (max === 0
                ? '<div class="gl-rfc-empty">Noch keine ' + m.label + ' erfasst.</div>'
                : rows);

        box.querySelectorAll('.gl-rfc-tab').forEach(function (t) {
            t.addEventListener('click', function () {
                if (METRIC === t.dataset.m) return;
                METRIC = t.dataset.m;
                draw(box, leaders);
            });
        });
    }

    function activeTab() {
        var t = document.querySelector('#ref-tabs .tab.active');
        return t ? t.dataset.tab : null;
    }

    function mount() {
        var area = document.getElementById('ref-content');
        if (!area || activeTab() !== 'leaderboard') return;
        if (area.querySelector('.' + FLAG)) return;

        var table = area.querySelector('table');
        if (!table) return; // Leaderboard noch nicht fertig oder leer

        injectCSS();
        var card = document.createElement('div');
        card.className = 'card ' + FLAG;
        card.style.marginBottom = '16px';
        card.innerHTML = '<div class="card-body" id="gl-rfc-box"><div class="skeleton" style="height:200px"></div></div>';

        var anchor = table.closest ? table.closest('.card') : null;
        if (anchor && anchor.parentNode === area) area.insertBefore(card, anchor);
        else area.appendChild(card);

        load().then(function (leaders) {
            var box = card.querySelector('#gl-rfc-box');
            if (!box) return;
            if (!leaders.length) { card.remove(); return; }
            draw(box, leaders);
        }).catch(function () { card.remove(); });
    }

    // Kein MutationObserver: mount() ist idempotent und kostet im Leerlauf
    // nur zwei getElementById/querySelector-Aufrufe.
    function boot() {
        setInterval(mount, 700);
        document.addEventListener('click', function (e) {
            var t = e.target;
            if (t && t.classList && t.classList.contains('tab') && t.dataset.tab === 'leaderboard') {
                CACHE_AT = 0;
                [250, 700, 1400].forEach(function (ms) { setTimeout(mount, ms); });
            }
        }, true);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
