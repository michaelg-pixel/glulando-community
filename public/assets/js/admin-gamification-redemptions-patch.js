/**
 * admin-gamification-redemptions-patch.js v1.0 — 2026-08-31
 *
 * Ergaenzt /admin/gamification um den Tab "📜 Einlösungen":
 * Welches Mitglied hat welche Praemie eingeloest, zu welchen Punkte-Kosten
 * und mit welchem AKTUELLEN Punktestand.
 *
 * Additiv — admin-gamification.js bleibt unveraendert.
 * Backend: GET /api/v1/admin/gamification/redemptions
 *
 * Technik-Hinweise:
 *  - Kein MutationObserver auf body (CPU) -> setInterval mit Guard.
 *  - Render laeuft im setTimeout(0), damit der ORIGINALE Tab-Handler
 *    (der zuerst ein Skeleton setzt) unsere Ausgabe nicht ueberschreibt.
 *  - Mobile-first: Karten-Liste statt Tabelle.
 */
(function () {
    'use strict';

    var TAB_KEY = 'redeems';
    var state = { q: '', rewardId: '', loading: false };
    var timer = null;

    function isPage() {
        var p = (location.hash || location.pathname || '').toString();
        return p.indexOf('/admin/gamification') !== -1;
    }

    function esc(s) {
        if (window.H && typeof H.esc === 'function') return H.esc(s);
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function fmtNum(n) { return (parseInt(n, 10) || 0).toLocaleString('de-DE'); }

    function fmtDate(s) {
        if (!s) return '–';
        var d = new Date(String(s).replace(' ', 'T'));
        if (isNaN(d.getTime())) return esc(s);
        return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' })
             + ' · ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
    }

    function memberName(r) {
        if (r.is_orphan) return 'Gelöschtes Mitglied';
        return (r.user_name || r.user_email || ('User #' + r.user_id));
    }

    // ─── Tab einhaengen ─────────────────────────────────────
    function ensureTab() {
        if (!isPage()) return;
        var tabs = document.getElementById('gami-tabs');
        if (!tabs) return;
        if (tabs.querySelector('[data-tab="' + TAB_KEY + '"]')) return;

        var btn = document.createElement('button');
        btn.className = 'tab';
        btn.dataset.tab = TAB_KEY;
        btn.textContent = '📜 Einlösungen';
        btn.addEventListener('click', function () {
            // Original-Handler setzt danach ein Skeleton -> wir rendern verzoegert.
            setTimeout(function () { render(true); }, 0);
        });
        tabs.appendChild(btn);
    }

    // ─── Rendern ────────────────────────────────────────────
    async function render(reset) {
        var area = document.getElementById('gami-content');
        if (!area) return;
        if (reset) { state.q = ''; state.rewardId = ''; }
        if (state.loading) return;
        state.loading = true;

        area.innerHTML = '<div class="skeleton" style="height:220px"></div>';

        var qs = [];
        if (state.q) qs.push('q=' + encodeURIComponent(state.q));
        if (state.rewardId) qs.push('reward_id=' + encodeURIComponent(state.rewardId));
        var url = '/admin/gamification/redemptions' + (qs.length ? '?' + qs.join('&') : '');

        var data = null;
        try { data = await API.get(url); } catch (e) { data = null; }
        state.loading = false;

        // Tab-Wechsel waehrend des Ladens -> nichts ueberschreiben
        var activeTab = document.querySelector('#gami-tabs .tab.active');
        if (activeTab && activeTab.dataset.tab !== TAB_KEY) return;

        if (!data) {
            area.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div>'
                + '<h3>Konnte nicht geladen werden</h3>'
                + '<p class="text-muted">Bitte Seite neu laden.</p></div>';
            return;
        }

        var rows = data.redemptions || [];
        var filters = data.filters || [];

        var filterOpts = '<option value="">Alle Prämien</option>' + filters.map(function (f) {
            return '<option value="' + f.id + '"' + (String(state.rewardId) === String(f.id) ? ' selected' : '') + '>'
                 + esc(f.title) + ' (' + f.cnt + ')</option>';
        }).join('');

        var head = '<div class="card mb-3"><div class="card-body" style="padding:12px 14px;">'
            + '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">'
            + '<input type="search" class="form-input" id="gr-q" placeholder="Mitglied oder Prämie suchen…" '
            + 'value="' + esc(state.q) + '" style="flex:1;min-width:180px;">'
            + '<select class="form-select" id="gr-filter" style="flex:0 1 220px;min-width:160px;">' + filterOpts + '</select>'
            + '</div>'
            + '<p class="text-xs text-muted" style="margin:8px 0 0;">'
            + fmtNum(data.total) + ' Einlösung(en) gesamt · „Punktestand" ist der heutige Kontostand des Mitglieds.</p>'
            + '</div></div>';

        if (!rows.length) {
            area.innerHTML = head + '<div class="empty-state"><div class="icon">📜</div>'
                + '<h3>Keine Einlösungen gefunden</h3>'
                + '<p class="text-muted">Sobald Mitglieder Punkte gegen Prämien eintauschen, erscheinen sie hier.</p></div>';
            bind(area);
            return;
        }

        var cards = rows.map(function (r) {
            var name = esc(memberName(r));
            var mail = r.is_orphan ? ('User-ID ' + r.user_id) : esc(r.user_email || ('ID ' + r.user_id));
            var dim = r.is_orphan ? 'opacity:.6;' : '';
            return '<div class="card mb-2" style="' + dim + '"><div class="card-body" style="padding:12px 14px;">'
                + '<div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:flex-start;">'
                + '<div style="flex:1;min-width:170px;">'
                +   '<div class="font-semibold" style="font-size:14px;">' + name + '</div>'
                +   '<div class="text-xs text-muted" style="word-break:break-all;">' + mail + '</div>'
                +   '<div style="margin-top:6px;font-size:14px;">🎁 ' + esc(r.reward_title || 'Gelöschte Prämie') + '</div>'
                +   '<div class="text-xs text-muted" style="margin-top:2px;">' + fmtDate(r.redeemed_at) + '</div>'
                + '</div>'
                + '<div style="display:flex;flex-direction:column;gap:4px;align-items:flex-end;flex-shrink:0;">'
                +   '<span class="badge badge-warning" title="Kosten der Prämie">−' + fmtNum(r.points_spent) + ' P</span>'
                +   '<span class="badge badge-info" title="Aktueller Punktestand">🪙 ' + fmtNum(r.balance) + '</span>'
                + '</div>'
                + '</div></div></div>';
        }).join('');

        area.innerHTML = head + '<div id="gr-list">' + cards + '</div>';
        bind(area);
    }

    function bind(area) {
        var q = area.querySelector('#gr-q');
        var f = area.querySelector('#gr-filter');
        if (q) {
            var t = null;
            q.addEventListener('input', function () {
                clearTimeout(t);
                var v = q.value.trim();
                t = setTimeout(function () {
                    if (v === state.q) return;
                    state.q = v;
                    render(false);
                }, 300);
            });
        }
        if (f) {
            f.addEventListener('change', function () {
                state.rewardId = f.value;
                render(false);
            });
        }
    }

    // ─── Boot: Guard-Interval statt MutationObserver ────────
    function tick() { try { ensureTab(); } catch (e) {} }

    function start() {
        if (timer) return;
        timer = setInterval(tick, 700);
        tick();
    }

    document.addEventListener('DOMContentLoaded', start);
    window.addEventListener('hashchange', function () { setTimeout(tick, 80); });
    window.addEventListener('popstate', function () { setTimeout(tick, 80); });
    start();
})();
