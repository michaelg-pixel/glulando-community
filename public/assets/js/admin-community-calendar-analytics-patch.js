/**
 * glulando — Calendar Analytics Patch v1.2
 * v1.2: FIX - API/Toast Globals direkt (nicht ueber window.API)
 * v1.1: DOM-basierte Erkennung statt hash-Check
 * Fuegt einen Tab "Analyse" oberhalb des Post-Kalenders ein.
 * Top-Posts der Woche/des Monats nach Engagement (Kommentare x2 + Likes).
 * Button "Mit KI wiederholen" -> AI generiert Variation + plant in 7 Tagen.
 */
(function () {
    'use strict';
    console.log('[CalAnalytics] v1.2 boot');

    function injectStyle() {
        if (document.getElementById('cal-analytics-style')) return;
        const st = document.createElement('style'); st.id = 'cal-analytics-style';
        st.textContent = `
.cal-tabs{display:flex;gap:6px;margin-bottom:12px;border-bottom:1px solid var(--border);padding-bottom:0}
.cal-tab{padding:8px 14px;border:none;background:none;cursor:pointer;font-size:14px;font-weight:600;color:var(--text-muted);border-bottom:2px solid transparent;margin-bottom:-1px;transition:color .15s,border-color .15s}
.cal-tab.active{color:var(--primary);border-bottom-color:var(--primary)}
.cal-tab:hover:not(.active){color:var(--text)}
.an-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px}
.an-pills{display:inline-flex;background:var(--bg-hover,#f3f4f6);border-radius:10px;padding:3px;gap:2px}
.an-pill{padding:6px 12px;border:none;background:none;border-radius:8px;font-size:12px;font-weight:600;color:var(--text-muted);cursor:pointer}
.an-pill.active{background:var(--bg-card,#fff);color:var(--text);box-shadow:0 1px 2px rgba(0,0,0,.06)}
.an-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:8px;margin-bottom:14px}
.an-stat{background:var(--bg-card,#fff);border:1px solid var(--border);border-radius:10px;padding:10px 12px}
.an-stat-num{font-size:18px;font-weight:700;color:var(--text)}
.an-stat-lbl{font-size:11px;color:var(--text-muted);margin-top:2px}
.an-hours{font-size:12px;color:var(--text-muted);margin-bottom:14px}
.an-hours strong{color:var(--text)}
.an-list{display:flex;flex-direction:column;gap:8px}
.an-card{background:var(--bg-card,#fff);border:1px solid var(--border);border-radius:12px;padding:12px;transition:box-shadow .15s}
.an-card:hover{box-shadow:0 2px 8px rgba(0,0,0,.06)}
.an-card-head{display:flex;align-items:center;gap:8px;margin-bottom:6px}
.an-rank{width:24px;height:24px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0}
.an-rank.r1{background:#fbbf24}.an-rank.r2{background:#9ca3af}.an-rank.r3{background:#cd7c2f}
.an-author{font-size:13px;font-weight:600;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.an-badge{font-size:10px;padding:2px 6px;border-radius:6px;background:rgba(139,92,246,.12);color:#8b5cf6;font-weight:600;flex-shrink:0}
.an-text{font-size:13px;line-height:1.45;color:var(--text);white-space:pre-wrap;word-break:break-word;margin:6px 0 8px;max-height:80px;overflow:hidden;position:relative}
.an-text.expanded{max-height:none}
.an-text.collapsed::after{content:'';position:absolute;bottom:0;left:0;right:0;height:24px;background:linear-gradient(transparent,var(--bg-card,#fff))}
.an-text-toggle{font-size:11px;color:var(--primary);cursor:pointer;font-weight:600;display:inline-block;margin-top:-4px}
.an-meta{display:flex;gap:10px;flex-wrap:wrap;font-size:12px;color:var(--text-muted);margin-bottom:8px}
.an-meta-i{display:inline-flex;align-items:center;gap:3px}
.an-actions{display:flex;gap:6px;flex-wrap:wrap}
.an-btn{padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid var(--border);background:var(--bg-card,#fff);color:var(--text)}
.an-btn:hover{background:var(--bg-hover,#f3f4f6)}
.an-btn-primary{background:var(--primary);color:#fff;border-color:var(--primary)}
.an-btn-primary:hover{filter:brightness(1.08);background:var(--primary)}
.an-btn:disabled{opacity:.6;cursor:wait}
.an-empty{text-align:center;padding:36px 16px;color:var(--text-muted);font-size:13px}
.an-loading{text-align:center;padding:24px;color:var(--text-muted);font-size:13px}
@media(max-width:768px){
  .an-stat-num{font-size:16px}.an-stat-lbl{font-size:10px}
  .an-card{padding:10px}.an-text{font-size:12px}.an-meta{font-size:11px;gap:8px}
  .an-btn{font-size:11px;padding:5px 10px}
  .cal-tab{padding:7px 10px;font-size:13px}
}`;
        document.head.appendChild(st);
    }

    // Defensive Globals-Resolver (Toast/API koennen ueber window. ODER direkt verfuegbar sein)
    const $api = () => (typeof API !== 'undefined' ? API : (window.API || null));
    const $toast = () => (typeof Toast !== 'undefined' ? Toast : (window.Toast || null));

    async function loadAnalytics(panel) {
        const period = panel.querySelector('#an-period .an-pill.active')?.dataset.p || '7d';
        const type   = panel.querySelector('#an-type .an-pill.active')?.dataset.t || 'auto';
        const list   = panel.querySelector('#an-list-wrap');
        list.innerHTML = '<div class="an-loading">Lade Top-Posts...</div>';

        const api = $api();
        if (!api) { list.innerHTML = '<div class="an-empty">API nicht bereit. Seite neu laden.</div>'; return; }

        let data;
        try {
            data = await api.get(`/admin/post-analytics?period=${period}&type=${type}`);
        } catch (e) {
            console.error('[CalAnalytics] API-Fehler', e);
            list.innerHTML = '<div class="an-empty">Fehler beim Laden. Bitte erneut versuchen.</div>';
            return;
        }
        if (!data) { list.innerHTML = '<div class="an-empty">Keine Daten.</div>'; return; }

        const s = data.stats || {};
        panel.querySelector('#an-stats-wrap').innerHTML = `
<div class="an-stats">
  <div class="an-stat"><div class="an-stat-num">${s.total_posts||0}</div><div class="an-stat-lbl">Posts gesamt</div></div>
  <div class="an-stat"><div class="an-stat-num">${s.auto_posts||0}</div><div class="an-stat-lbl">davon Auto-Posts</div></div>
  <div class="an-stat"><div class="an-stat-num">${s.avg_comments||0}</div><div class="an-stat-lbl">⌀ Kommentare</div></div>
  <div class="an-stat"><div class="an-stat-num">${s.avg_likes||0}</div><div class="an-stat-lbl">⌀ Reactions</div></div>
</div>`;

        const hours = data.best_hours || [];
        panel.querySelector('#an-hours-wrap').innerHTML = hours.length
            ? `⏰ Beste Uhrzeiten: ${hours.map(h => `<strong>${h.hour}</strong>`).join(' · ')}`
            : '';

        const posts = data.top_posts || [];
        if (!posts.length) {
            list.innerHTML = `<div class="an-empty">Noch nicht genug Daten in diesem Zeitraum.<br>Sobald Posts veröffentlicht und kommentiert werden, erscheinen sie hier.</div>`;
            return;
        }

        const esc = s => String(s||'').replace(/[<>&]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;'}[c]));
        list.innerHTML = posts.map((p, i) => {
            const rank = i + 1;
            const rankCls = rank <= 3 ? `r${rank}` : '';
            const aiBadge = p.is_ai ? '<span class="an-badge">🤖 KI</span>' : '';
            const long = (p.full_content || '').length > 280;
            return `
<div class="an-card" data-id="${p.id}">
  <div class="an-card-head">
    <div class="an-rank ${rankCls}">${rank}</div>
    <div class="an-author">${esc(p.author_name || 'Coach')}</div>
    ${aiBadge}
  </div>
  <div class="an-text collapsed">${esc(p.content)}${long?'…':''}</div>
  ${long ? '<span class="an-text-toggle" data-toggle="1">Mehr anzeigen</span>' : ''}
  <div class="an-meta">
    <span class="an-meta-i">💬 ${p.comments_count} Kommentare</span>
    <span class="an-meta-i">❤️ ${p.likes_count} Reactions</span>
    <span class="an-meta-i">⭐ ${p.engagement} Score</span>
  </div>
  <div class="an-actions">
    <button class="an-btn an-btn-primary" data-action="repeat-ai">🔁 Mit KI wiederholen</button>
    <button class="an-btn" data-action="repeat-plain">📋 Original wiederholen</button>
  </div>
</div>`;
        }).join('');

        list.querySelectorAll('[data-toggle]').forEach(t => t.addEventListener('click', () => {
            const txt = t.previousElementSibling;
            const expanded = txt.classList.toggle('expanded');
            txt.classList.toggle('collapsed', !expanded);
            t.textContent = expanded ? 'Weniger anzeigen' : 'Mehr anzeigen';
        }));

        list.querySelectorAll('[data-action]').forEach(btn => btn.addEventListener('click', async () => {
            const card = btn.closest('.an-card');
            const id = card?.dataset.id;
            if (!id) return;
            const useAi = btn.dataset.action === 'repeat-ai';
            const defaultDate = new Date(Date.now() + 7*24*3600*1000);
            const datePart = defaultDate.toISOString().substring(0, 10);
            const when = prompt(`Für wann planen? (Format: YYYY-MM-DD HH:MM)\nDefault: in 7 Tagen, 09:00 Uhr`, `${datePart} 09:00`);
            if (!when) return;
            const scheduled_at = when.length === 16 ? when + ':00' : when;

            const api2 = $api();
            const t = $toast();
            if (!api2) { alert('API nicht bereit.'); return; }

            const orig = btn.textContent;
            btn.disabled = true; btn.textContent = useAi ? '⏳ KI schreibt...' : '⏳ Plane...';
            try {
                const res = await api2.post(`/admin/post-analytics/${id}/repeat`, { scheduled_at, use_ai: useAi });
                if (res?.scheduled_post_id) {
                    t?.success?.(useAi ? '✅ KI-Variation geplant!' : '✅ Wiederholung geplant!');
                } else {
                    t?.error?.('Konnte nicht planen.');
                }
            } catch (e) {
                t?.error?.(e?.message || 'Fehler beim Planen.');
            } finally {
                btn.disabled = false; btn.textContent = orig;
            }
        }));
    }

    function injectTabs(header) {
        if (header.parentNode.querySelector('.cal-tabs')) return false;
        const calCard = header.parentNode.querySelector('.card');
        if (!calCard) return false;

        const tabs = document.createElement('div');
        tabs.className = 'cal-tabs';
        tabs.innerHTML = `
<button class="cal-tab active" data-tab="cal">📅 Kalender</button>
<button class="cal-tab" data-tab="an">📊 Analyse</button>`;
        header.parentNode.insertBefore(tabs, header);

        const panel = document.createElement('div');
        panel.id = 'an-panel';
        panel.style.display = 'none';
        panel.innerHTML = `
<div class="an-bar">
  <div class="an-pills" id="an-period">
    <button class="an-pill active" data-p="7d">Diese Woche</button>
    <button class="an-pill" data-p="30d">Dieser Monat</button>
  </div>
  <div class="an-pills" id="an-type">
    <button class="an-pill active" data-t="auto">Nur Auto-Posts</button>
    <button class="an-pill" data-t="all">Alle Posts</button>
  </div>
</div>
<div id="an-stats-wrap"></div>
<div id="an-hours-wrap" class="an-hours"></div>
<div id="an-list-wrap" class="an-list"><div class="an-loading">Lade...</div></div>`;
        calCard.parentNode.insertBefore(panel, calCard.nextSibling);

        let loaded = false;
        tabs.querySelectorAll('.cal-tab').forEach(t => t.addEventListener('click', () => {
            tabs.querySelectorAll('.cal-tab').forEach(x => x.classList.toggle('active', x === t));
            const isAn = t.dataset.tab === 'an';
            calCard.style.display = isAn ? 'none' : '';
            header.style.display = isAn ? 'none' : '';
            panel.style.display = isAn ? 'block' : 'none';
            const legend = calCard.querySelector('.cal-legend');
            if (legend) legend.style.display = isAn ? 'none' : '';
            if (isAn && !loaded) { loaded = true; loadAnalytics(panel); }
        }));

        panel.querySelectorAll('.an-pills').forEach(group => {
            group.querySelectorAll('.an-pill').forEach(pill => pill.addEventListener('click', () => {
                group.querySelectorAll('.an-pill').forEach(p => p.classList.toggle('active', p === pill));
                if (loaded) loadAnalytics(panel);
            }));
        });
        console.log('[CalAnalytics] Tabs injected');
        return true;
    }

    function tryInject() {
        const header = document.querySelector('.cal-header-bar');
        if (!header) return;
        if (header.parentNode.querySelector('.cal-tabs')) return;
        injectStyle();
        injectTabs(header);
    }

    const observer = new MutationObserver(() => tryInject());
    function startObserver() {
        const target = document.body;
        if (!target) { setTimeout(startObserver, 50); return; }
        observer.observe(target, { childList: true, subtree: true });
        tryInject();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startObserver);
    } else {
        startObserver();
    }
})();
