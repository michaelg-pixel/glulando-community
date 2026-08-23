/**
 * glulando — Admin Members: Wachstums-Diagramm v1.0
 * Zeigt oberhalb der Mitgliederliste, wann wie viele User neu dazugekommen sind.
 * - Umschaltbar: letzte 30 Tage / letzte 12 Monate
 * - Reine Frontend-Auswertung ueber /admin/members/export (kein neues Backend noetig)
 * - Mobile-first: horizontal scrollbare Balken, Touch-Targets >= 32px
 */
(function () {
    'use strict';

    var CACHE = null;
    var MODE = 'd'; // 'd' = Tage, 'm' = Monate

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
            '.gl-mg-kpis{display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap;}' +
            '.gl-mg-kpi{flex:1;min-width:88px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px 10px;}' +
            '.gl-mg-kpi b{display:block;font-size:18px;color:#1e293b;line-height:1.2;}' +
            '.gl-mg-kpi span{font-size:11px;color:#94a3b8;}' +
            '.gl-mg-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch;}' +
            '.gl-mg-bars{display:flex;align-items:flex-end;gap:3px;height:130px;min-width:100%;}' +
            '.gl-mg-col{flex:1 0 14px;display:flex;flex-direction:column;justify-content:flex-end;height:100%;cursor:default;}' +
            '.gl-mg-bar{width:100%;border-radius:4px 4px 0 0;background:linear-gradient(180deg,#818cf8,#6366f1);transition:opacity .15s;}' +
            '.gl-mg-col:hover .gl-mg-bar{opacity:.75;}' +
            '.gl-mg-bar.is-zero{background:#e2e8f0;}' +
            '.gl-mg-labels{display:flex;gap:3px;min-width:100%;margin-top:6px;}' +
            '.gl-mg-lb{flex:1 0 14px;text-align:center;font-size:9px;color:#94a3b8;white-space:nowrap;overflow:hidden;}' +
            '.gl-mg-empty{padding:24px;text-align:center;color:#94a3b8;font-size:13px;}';
        document.head.appendChild(s);
    }

    function pad(n) { return n < 10 ? '0' + n : '' + n; }

    // created_at kommt als "YYYY-MM-DD HH:MM:SS" -> String-Slice statt Date-Parsing
    function dayKey(v) { return v ? String(v).slice(0, 10) : ''; }
    function monthKey(v) { return v ? String(v).slice(0, 7) : ''; }

    function buildBuckets(members) {
        var now = new Date();
        var keys = [], labels = [], map = {};
        var i, d;

        if (MODE === 'd') {
            for (i = 29; i >= 0; i--) {
                d = new Date(now.getFullYear(), now.getMonth(), now.getDate() - i);
                var k = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
                keys.push(k);
                labels.push(pad(d.getDate()) + '.' + pad(d.getMonth() + 1));
                map[k] = 0;
            }
            members.forEach(function (m) {
                var k = dayKey(m.created_at);
                if (k in map) map[k]++;
            });
        } else {
            for (i = 11; i >= 0; i--) {
                d = new Date(now.getFullYear(), now.getMonth() - i, 1);
                var mk = d.getFullYear() + '-' + pad(d.getMonth() + 1);
                keys.push(mk);
                labels.push(pad(d.getMonth() + 1) + '.' + String(d.getFullYear()).slice(2));
                map[mk] = 0;
            }
            members.forEach(function (m) {
                var k2 = monthKey(m.created_at);
                if (k2 in map) map[k2]++;
            });
        }

        return keys.map(function (k, idx) {
            return { key: k, label: labels[idx], value: map[k] };
        });
    }

    function renderChart(box, members) {
        var data = buildBuckets(members);
        var max = 0, sum = 0;
        data.forEach(function (b) { if (b.value > max) max = b.value; sum += b.value; });

        var todayK = (function () {
            var n = new Date();
            return n.getFullYear() + '-' + pad(n.getMonth() + 1) + '-' + pad(n.getDate());
        })();
        var today = 0;
        members.forEach(function (m) { if (dayKey(m.created_at) === todayK) today++; });

        var every = MODE === 'd' ? 5 : 1;
        var bars = data.map(function (b) {
            var h = max > 0 ? Math.max(b.value > 0 ? 6 : 2, Math.round(b.value / max * 100)) : 2;
            return '<div class="gl-mg-col" title="' + b.label + ': ' + b.value + ' neu">' +
                '<div class="gl-mg-bar' + (b.value ? '' : ' is-zero') + '" style="height:' + h + '%"></div></div>';
        }).join('');
        var labs = data.map(function (b, i) {
            return '<div class="gl-mg-lb">' + (i % every === 0 ? b.label : '') + '</div>';
        }).join('');

        box.innerHTML =
            '<div class="gl-mg-head">' +
                '<h3 class="gl-mg-title">\uD83D\uDCC8 Neue Mitglieder</h3>' +
                '<div class="gl-mg-tabs">' +
                    '<button class="gl-mg-tab' + (MODE === 'd' ? ' is-on' : '') + '" data-m="d">30 Tage</button>' +
                    '<button class="gl-mg-tab' + (MODE === 'm' ? ' is-on' : '') + '" data-m="m">12 Monate</button>' +
                '</div></div>' +
            '<div class="gl-mg-kpis">' +
                '<div class="gl-mg-kpi"><b>' + members.length + '</b><span>Gesamt</span></div>' +
                '<div class="gl-mg-kpi"><b>' + sum + '</b><span>' + (MODE === 'd' ? '30 Tage' : '12 Monate') + '</span></div>' +
                '<div class="gl-mg-kpi"><b>' + today + '</b><span>Heute</span></div></div>' +
            (max === 0
                ? '<div class="gl-mg-empty">Keine Neuanmeldungen in diesem Zeitraum.</div>'
                : '<div class="gl-mg-scroll"><div class="gl-mg-bars">' + bars + '</div>' +
                  '<div class="gl-mg-labels">' + labs + '</div></div>');

        box.querySelectorAll('.gl-mg-tab').forEach(function (t) {
            t.addEventListener('click', function () {
                if (MODE === t.dataset.m) return;
                MODE = t.dataset.m;
                renderChart(box, members);
            });
        });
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
        card.innerHTML = '<div class="card-body" id="gl-mg-box">' +
            '<div class="skeleton" style="height:180px"></div></div>';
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
            CACHE = null; // bei jedem Seitenaufruf frische Daten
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
