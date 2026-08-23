/**
 * glulando — Admin Members: Wachstums-Diagramm v1.1
 * v1.1: + fixe Y-Achse (bleibt beim horizontalen Scrollen stehen), Gridlines,
 *       + KPI-Zeile 2 (Bester Tag, Schnitt, Top-Wochentag), + Tap-auf-Balken-Detail.
 * v1.0: Balkendiagramm 30 Tage / 12 Monate ueber /admin/members/export.
 */
(function () {
    'use strict';

    var CACHE = null;
    var MODE = 'd'; // 'd' = Tage, 'm' = Monate
    var WD = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    var MN = ['Januar', 'Februar', 'M\u00e4rz', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    function injectCSS() {
        if (document.getElementById('gl-mg-css')) return;
        var s = document.createElement('style');
        s.id = 'gl-mg-css';
        s.textContent =
            '.gl-mg-card{margin-bottom:16px;}' +
            '.gl-mg-head{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px;}' +
            '.gl-mg-title{margin:0;font-size:15px;font-weight:700;color:#1e293b;}' +
            '.gl-mg-tabs{display:flex;gap:6px;}' +
            '.gl-mg-tab{border:1px solid #e2e8f0;background:#fff;color:#475569;border-radius:999px;padding:7px 14px;font-size:12px;font-weight:600;cursor:pointer;min-height:34px;}' +
            '.gl-mg-tab.is-on{background:linear-gradient(135deg,#6366f1,#8b5cf6);border-color:transparent;color:#fff;}' +
            '.gl-mg-kpis{display:flex;gap:8px;margin-bottom:8px;flex-wrap:wrap;}' +
            '.gl-mg-kpi{flex:1;min-width:88px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px 10px;}' +
            '.gl-mg-kpi b{display:block;font-size:17px;color:#1e293b;line-height:1.2;white-space:nowrap;}' +
            '.gl-mg-kpi span{font-size:11px;color:#94a3b8;}' +
            '.gl-mg-kpi.alt{background:#eef2ff;border-color:#e0e7ff;}' +
            '.gl-mg-kpi.alt b{font-size:14px;color:#4338ca;}' +
            '.gl-mg-plot{display:flex;gap:6px;align-items:flex-start;}' +
            '.gl-mg-yaxis{flex:0 0 26px;height:130px;display:flex;flex-direction:column;justify-content:space-between;' +
                'font-size:9px;color:#94a3b8;text-align:right;line-height:1;}' +
            '.gl-mg-scroll{flex:1;overflow-x:auto;-webkit-overflow-scrolling:touch;min-width:0;}' +
            '.gl-mg-bars{display:flex;align-items:flex-end;gap:3px;height:130px;min-width:100%;' +
                'border-bottom:1px solid #cbd5e1;background-image:linear-gradient(to bottom,#eef2f7 1px,transparent 1px);background-size:100% 65px;}' +
            '.gl-mg-col{flex:1 0 14px;display:flex;flex-direction:column;justify-content:flex-end;height:100%;cursor:pointer;}' +
            '.gl-mg-bar{width:100%;border-radius:4px 4px 0 0;background:linear-gradient(180deg,#818cf8,#6366f1);transition:opacity .15s;}' +
            '.gl-mg-col.is-sel .gl-mg-bar{background:linear-gradient(180deg,#f472b6,#db2777);}' +
            '.gl-mg-bar.is-zero{background:#e2e8f0;}' +
            '.gl-mg-labels{display:flex;gap:3px;min-width:100%;margin-top:6px;}' +
            '.gl-mg-lb{flex:1 0 14px;text-align:center;font-size:9px;color:#94a3b8;white-space:nowrap;overflow:hidden;}' +
            '.gl-mg-pick{margin-top:10px;font-size:12px;color:#475569;background:#f8fafc;border:1px solid #e2e8f0;' +
                'border-radius:8px;padding:8px 10px;text-align:center;}' +
            '.gl-mg-empty{padding:24px;text-align:center;color:#94a3b8;font-size:13px;}';
        document.head.appendChild(s);
    }

    function pad(n) { return n < 10 ? '0' + n : '' + n; }
    function dayKey(v) { return v ? String(v).slice(0, 10) : ''; }
    function monthKey(v) { return v ? String(v).slice(0, 7) : ''; }

    function buildBuckets(members) {
        var now = new Date();
        var out = [], map = {}, i, d, k;

        if (MODE === 'd') {
            for (i = 29; i >= 0; i--) {
                d = new Date(now.getFullYear(), now.getMonth(), now.getDate() - i);
                k = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
                map[k] = 0;
                out.push({
                    key: k,
                    label: pad(d.getDate()) + '.' + pad(d.getMonth() + 1),
                    full: WD[d.getDay()] + ', ' + pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '.' + d.getFullYear(),
                    value: 0
                });
            }
            members.forEach(function (m) { var x = dayKey(m.created_at); if (x in map) map[x]++; });
        } else {
            for (i = 11; i >= 0; i--) {
                d = new Date(now.getFullYear(), now.getMonth() - i, 1);
                k = d.getFullYear() + '-' + pad(d.getMonth() + 1);
                map[k] = 0;
                out.push({
                    key: k,
                    label: pad(d.getMonth() + 1) + '.' + String(d.getFullYear()).slice(2),
                    full: MN[d.getMonth()] + ' ' + d.getFullYear(),
                    value: 0
                });
            }
            members.forEach(function (m) { var x = monthKey(m.created_at); if (x in map) map[x]++; });
        }

        out.forEach(function (b) { b.value = map[b.key]; });
        return out;
    }

    function topWeekday(members) {
        var c = [0, 0, 0, 0, 0, 0, 0], any = false;
        members.forEach(function (m) {
            var s = dayKey(m.created_at);
            if (s.length !== 10) return;
            var d = new Date(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10));
            if (isNaN(d.getTime())) return;
            c[d.getDay()]++; any = true;
        });
        if (!any) return '\u2013';
        var bi = 0;
        for (var i = 1; i < 7; i++) if (c[i] > c[bi]) bi = i;
        return WD[bi] + ' (' + c[bi] + ')';
    }

    function renderChart(box, members) {
        var data = buildBuckets(members);
        var max = 0, sum = 0, best = null;
        data.forEach(function (b) {
            if (b.value > max) max = b.value;
            sum += b.value;
            if (!best || b.value > best.value) best = b;
        });

        var todayK = (function () {
            var n = new Date();
            return n.getFullYear() + '-' + pad(n.getMonth() + 1) + '-' + pad(n.getDate());
        })();
        var today = 0;
        members.forEach(function (m) { if (dayKey(m.created_at) === todayK) today++; });

        var isD = MODE === 'd';
        var avg = (sum / data.length).toFixed(1).replace('.', ',');
        var bestTxt = (best && best.value) ? best.label + ' (' + best.value + ')' : '\u2013';
        var mid = Math.round(max / 2);
        var every = isD ? 5 : 1;

        var bars = data.map(function (b, i) {
            var h = max > 0 ? Math.max(b.value > 0 ? 6 : 2, Math.round(b.value / max * 100)) : 2;
            return '<div class="gl-mg-col" data-i="' + i + '" title="' + b.full + ': ' + b.value + '">' +
                '<div class="gl-mg-bar' + (b.value ? '' : ' is-zero') + '" style="height:' + h + '%"></div></div>';
        }).join('');
        var labs = data.map(function (b, i) {
            return '<div class="gl-mg-lb">' + (i % every === 0 ? b.label : '') + '</div>';
        }).join('');

        box.innerHTML =
            '<div class="gl-mg-head">' +
                '<h3 class="gl-mg-title">\uD83D\uDCC8 Neue Mitglieder</h3>' +
                '<div class="gl-mg-tabs">' +
                    '<button class="gl-mg-tab' + (isD ? ' is-on' : '') + '" data-m="d">30 Tage</button>' +
                    '<button class="gl-mg-tab' + (isD ? '' : ' is-on') + '" data-m="m">12 Monate</button>' +
                '</div></div>' +
            '<div class="gl-mg-kpis">' +
                '<div class="gl-mg-kpi"><b>' + members.length + '</b><span>Gesamt</span></div>' +
                '<div class="gl-mg-kpi"><b>' + sum + '</b><span>' + (isD ? '30 Tage' : '12 Monate') + '</span></div>' +
                '<div class="gl-mg-kpi"><b>' + today + '</b><span>Heute</span></div></div>' +
            '<div class="gl-mg-kpis">' +
                '<div class="gl-mg-kpi alt"><b>' + bestTxt + '</b><span>' + (isD ? 'Bester Tag' : 'Bester Monat') + '</span></div>' +
                '<div class="gl-mg-kpi alt"><b>' + avg + '</b><span>\u00D8 pro ' + (isD ? 'Tag' : 'Monat') + '</span></div>' +
                '<div class="gl-mg-kpi alt"><b>' + topWeekday(members) + '</b><span>Top-Wochentag</span></div></div>' +
            (max === 0
                ? '<div class="gl-mg-empty">Keine Neuanmeldungen in diesem Zeitraum.</div>'
                : '<div class="gl-mg-plot">' +
                      '<div class="gl-mg-yaxis"><span>' + max + '</span><span>' + mid + '</span><span>0</span></div>' +
                      '<div class="gl-mg-scroll"><div class="gl-mg-bars" id="gl-mg-bars">' + bars + '</div>' +
                      '<div class="gl-mg-labels">' + labs + '</div></div></div>' +
                  '<div class="gl-mg-pick" id="gl-mg-pick">Tippe auf einen Balken f\u00fcr das genaue Datum</div>');

        box.querySelectorAll('.gl-mg-tab').forEach(function (t) {
            t.addEventListener('click', function () {
                if (MODE === t.dataset.m) return;
                MODE = t.dataset.m;
                renderChart(box, members);
            });
        });

        var barsEl = document.getElementById('gl-mg-bars');
        if (barsEl) {
            barsEl.addEventListener('click', function (e) {
                var col = e.target.closest ? e.target.closest('.gl-mg-col') : null;
                if (!col) return;
                var b = data[parseInt(col.dataset.i, 10)];
                if (!b) return;
                barsEl.querySelectorAll('.gl-mg-col.is-sel').forEach(function (c) { c.classList.remove('is-sel'); });
                col.classList.add('is-sel');
                var p = document.getElementById('gl-mg-pick');
                if (p) p.innerHTML = '<b>' + b.full + '</b> \u00b7 ' + b.value + ' neue Mitglieder';
            });
        }
    }

    function loadMembers() {
        if (CACHE) return Promise.resolve(CACHE);
        return Promise.resolve(API.get('/admin/members/export')).then(function (res) {
            CACHE = (res && res.members) ? res.members : [];
            return CACHE;
        }).catch(function () { return []; });
    }

    function mount() {
        var list = document.getElementById('members-list');
        if (!list || document.getElementById('gl-mg-box')) return;
        injectCSS();
        var card = document.createElement('div');
        card.className = 'card gl-mg-card';
        card.innerHTML = '<div class="card-body" id="gl-mg-box"><div class="skeleton" style="height:220px"></div></div>';
        list.parentNode.insertBefore(card, list);
        loadMembers().then(function (members) {
            var box = document.getElementById('gl-mg-box');
            if (box) renderChart(box, members);
        });
    }

    function mountWithRetry() {
        var t = 0;
        var iv = setInterval(function () {
            if (document.getElementById('members-list')) { mount(); clearInterval(iv); }
            if (++t > 40) clearInterval(iv);
        }, 200);
    }

    function wrapRoute() {
        if (typeof Router === 'undefined' || !Router.routes) return false;
        var route = Router.routes['/admin/members'];
        if (!route || typeof route.handler !== 'function') return false;
        if (route.handler.__glmgWrapped) return true;
        var orig = route.handler;
        var wrapped = async function () {
            CACHE = null;
            var r = await orig.apply(this, arguments);
            mountWithRetry();
            return r;
        };
        wrapped.__glmgWrapped = true;
        Router.add('/admin/members', wrapped, { auth: true, admin: true });
        if (document.getElementById('members-list')) mountWithRetry();
        return true;
    }

    if (!wrapRoute()) {
        var t = 0;
        var w = setInterval(function () {
            if (wrapRoute() || ++t > 80) clearInterval(w);
        }, 100);
    }
})();
