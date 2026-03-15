/**
 * glulando — Member Dashboard Widgets v1.2
 * V1.2: + my_plan Widget (Verbesserung 6 — Strategie-Plan persistent)
 */

const WidgetCatalog = {
    my_plan:          { icon: '🗺️', label: 'Dein Plan',          desc: 'Dein persönlicher 7-Tage-Strategie-Plan', link: '/chat' },
    course_continue:  { icon: '📚', label: 'Kurs fortsetzen',    desc: 'Zeigt deinen aktuellen Kurs-Fortschritt', link: '/courses' },
    community_feed:   { icon: '💬', label: 'Community Feed',     desc: 'Letzte Beiträge aus der Community',       link: '/feed' },
    webinar_next:     { icon: '🎤', label: 'Nächstes Webinar',   desc: 'Dein nächstes anstehendes Webinar',       link: '/webinars' },
    progress:         { icon: '📈', label: 'Mein Fortschritt',   desc: 'Kurs- und Lernfortschritt im Überblick',  link: '/courses' },
    support:          { icon: '🛠️', label: 'Support',            desc: 'Offene Support-Tickets',                  link: '/support' },
    credits:          { icon: '💎', label: 'Meine Credits',      desc: 'Aktueller Credit-Stand und Verbrauch',    link: '/credits' },
    coach:            { icon: '🤖', label: 'KI-Coach',           desc: 'Schnellzugriff auf deinen Coach',         link: '/chat' },
    streak:           { icon: '🔥', label: 'Streak',             desc: 'Deine aktuelle Login-Serie',              link: '/dashboard' },
    group_coaching:   { icon: '👥', label: 'Gruppen-Coaching',   desc: 'Nächste Live-Sessions',                   link: '/group-coaching' },
    content_planner:  { icon: '📅', label: 'Content Planer',     desc: 'Deine geplanten Inhalte',                 link: '/content' },
    bookmarks:        { icon: '🔖', label: 'Lesezeichen',        desc: 'Gespeicherte Community-Posts',            link: '/feed' },
    daily_quote:      { icon: '💡', label: 'Tages-Impuls',       desc: 'Motivierendes Zitat zum Start',           link: '/chat' },
};

async function _renderWidget(key) {
    const cat = WidgetCatalog[key];
    if (!cat) return '';
    const id = `gl-widget-${key}`;
    let content = '<div class="text-muted text-sm" style="padding:8px 0">Wird geladen...</div>';

    // V1.2: Verbesserung 6 — Strategie-Plan Widget
    if (key === 'my_plan') {
        const plan = await API.get('/onboarding/plan').catch(() => null);
        if (plan?.plan_summary) {
            const lines = plan.plan_summary.split('\n').filter(l => l.trim()).slice(0, 3);
            content = `<div class="gl-plan-preview">
                ${lines.map(l => `<div class="gl-plan-line text-sm">${H.esc(l.replace(/^\d+[\.\)]\s*/, '').replace(/\*\*/g, '').trim())}</div>`).join('')}
                ${plan.total_days ? `<div class="text-sm text-muted" style="margin-top:6px">${plan.completed_days || 0}/${plan.total_days} Tage erledigt</div>` : ''}
                <span class="gl-w-link-hint" style="margin-top:6px;display:inline-block">Plan öffnen →</span>
            </div>`;
        } else {
            content = '<div class="text-sm text-muted">Starte das Onboarding für deinen Plan!</div>';
        }
    } else if (key === 'credits') {
        const b = await API.get('/credits/balance').catch(() => null);
        content = `<div class="gl-w-value">${b?.balance ?? 0}</div><div class="text-sm text-muted">Credits verfügbar</div>`;
    } else if (key === 'coach') {
        content = `<div class="text-sm text-muted" style="margin-bottom:8px">Starte eine Chat-Session</div><span class="gl-w-link-hint">Coach öffnen →</span>`;
    } else if (key === 'streak') {
        content = `<div class="gl-w-value">🔥 1</div><div class="text-sm text-muted">Tag in Folge aktiv</div>`;
    } else if (key === 'daily_quote') {
        const quotes = ['Der beste Zeitpunkt anzufangen war gestern. Der zweitbeste ist jetzt.', 'Erfolg ist die Summe kleiner Anstrengungen.', 'Jeder Experte war einmal ein Anfänger.', 'Mach den ersten Schritt — der Weg zeigt sich von selbst.'];
        content = `<div style="font-style:italic;color:var(--text-secondary);line-height:1.5;font-size:13px;">„${quotes[Math.floor(Math.random() * quotes.length)]}"</div>`;
    } else if (key === 'bookmarks') {
        const bk = await API.get('/bookmarks?limit=3').catch(() => null);
        const posts = bk?.posts || [];
        content = posts.length
            ? posts.map(p => `<div class="text-sm truncate" style="padding:4px 0;border-bottom:1px solid var(--border);">${H.esc(p.content?.slice(0, 60) || '...')}</div>`).join('')
            : '<div class="text-sm text-muted">Noch keine Lesezeichen</div>';
    } else if (key === 'support') {
        const t = await API.get('/support/tickets?limit=3').catch(() => null);
        const tickets = t?.tickets || [];
        content = tickets.length
            ? tickets.slice(0, 2).map(tk => `<div class="text-sm truncate" style="padding:4px 0;">${H.esc(tk.subject)} <span class="badge badge-${tk.status === 'open' ? 'warning' : 'success'}" style="font-size:10px;">${tk.status}</span></div>`).join('')
            : '<div class="text-sm text-muted">Keine offenen Tickets</div>';
    } else if (key === 'course_continue' || key === 'progress') {
        const c = await API.get('/courses/my/progress').catch(() => null);
        const items = c?.progress || c?.courses || [];
        content = items.length
            ? items.slice(0, 2).map(cr => `<div style="margin-bottom:8px;"><div class="text-sm font-semibold truncate">${H.esc(cr.title)}</div><div style="height:4px;background:var(--border);border-radius:2px;margin-top:4px;"><div style="height:100%;width:${cr.progress_percent || 0}%;background:var(--primary-light);border-radius:2px;"></div></div></div>`).join('')
            : '<div class="text-sm text-muted">Starte deinen ersten Kurs!</div>';
    } else {
        content = `<div class="text-sm text-muted">${cat.desc}</div>`;
    }

    const link = cat.link || '/dashboard';
    return `<div class="gl-dash-widget" id="${id}" data-widget="${key}">
        <a href="${link}" data-link class="gl-w-body" onclick="event.stopPropagation()">
            <button class="gl-widget-remove" onclick="event.preventDefault();event.stopPropagation();_removeWidget('${key}')" title="Entfernen">&times;</button>
            <div class="gl-w-icon">${cat.icon}</div>
            <div class="gl-w-label">${cat.label}</div>
            ${content}
        </a>
    </div>`;
}

function _showAddWidgetModal(existingKeys) {
    const available = Object.entries(WidgetCatalog).filter(([k]) => !existingKeys.includes(k));
    if (!available.length) { Toast.info('Alle Widgets bereits hinzugefügt!'); return; }

    const overlay = document.createElement('div');
    overlay.id = 'gl-widget-modal';
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `<div class="modal" style="max-width:420px;">
        <div class="modal-header">
            <h3 style="margin:0;">Widget hinzufügen</h3>
            <button onclick="document.getElementById('gl-widget-modal')?.remove()" class="btn btn-ghost btn-icon" style="font-size:20px;">&times;</button>
        </div>
        <div class="modal-body" style="display:flex;flex-direction:column;gap:8px;">
            ${available.map(([k, v]) => `
                <button class="gl-widget-option" onclick="_addWidget('${k}')">
                    <span class="gl-wo-icon">${v.icon}</span>
                    <div style="flex:1;min-width:0;"><div class="font-semibold text-sm">${v.label}</div><div class="text-sm text-muted">${v.desc}</div></div>
                    <span class="gl-wo-arrow">→</span>
                </button>
            `).join('')}
        </div>
    </div>`;
    overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });
    document.body.appendChild(overlay);
}

async function _addWidget(key) {
    document.getElementById('gl-widget-modal')?.remove();
    const res = await API.post('/dashboard/widgets', { widget_key: key });
    if (res) { Toast.success('Widget hinzugefügt!'); _reloadWidgetZone(); }
}

async function _removeWidget(key) {
    const res = await API.del('/dashboard/widgets?widget_key=' + key);
    if (!res) await fetch(API.base + '/dashboard/widgets', {
        method: 'DELETE', headers: { 'Content-Type': 'application/json', 'Authorization': `Bearer ${State.token}` },
        credentials: 'include', body: JSON.stringify({ widget_key: key })
    });
    const el = document.getElementById(`gl-widget-${key}`);
    if (el) { el.style.transition = 'opacity .3s'; el.style.opacity = '0'; setTimeout(() => el.remove(), 300); }
    Toast.success('Widget entfernt');
}

async function _reloadWidgetZone() {
    const zone = document.getElementById('gl-widget-zone');
    if (!zone) return;
    const data = await API.get('/dashboard/widgets');
    const keys = (data?.widgets || []).map(w => w.widget_key);
    let html = '';
    for (const k of keys) html += await _renderWidget(k);
    html += `<div class="gl-dash-widget gl-widget-add" onclick="_showAddWidgetModal(${JSON.stringify(keys).replace(/"/g, '&quot;')})">
        <div class="gl-w-body" style="display:flex;align-items:center;justify-content:center;min-height:120px;cursor:pointer;">
            <div style="text-align:center;opacity:.5;"><div style="font-size:28px;">➕</div><div class="text-sm text-muted" style="margin-top:4px;">Widget hinzufügen</div></div>
        </div>
    </div>`;
    zone.innerHTML = html;
}

const _widgetInjectInterval = setInterval(() => {
    if (location.pathname !== '/dashboard') return;
    const quick = document.getElementById('gl-quick-section');
    if (!quick || document.getElementById('gl-widget-zone')) return;
    const zone = document.createElement('div');
    zone.id = 'gl-widget-zone';
    zone.className = 'kpi-grid';
    zone.style.cssText = 'margin-top:24px;margin-bottom:24px;';
    zone.innerHTML = '<div class="skeleton" style="height:120px;grid-column:1/-1;"></div>';
    quick.parentNode.insertBefore(zone, quick);
    _reloadWidgetZone();
}, 800);

const _widgetStyle = document.createElement('style');
_widgetStyle.textContent = `
.gl-dash-widget{min-height:120px;border-radius:var(--radius-lg);background:var(--bg-card);border:1px solid var(--border);box-shadow:var(--shadow-sm);transition:transform .2s,box-shadow .2s,border-color .2s;overflow:hidden;}
.gl-dash-widget:hover{transform:translateY(-2px);box-shadow:var(--shadow-md);border-color:var(--primary-light);}
.gl-w-body{display:block;position:relative;padding:16px;text-decoration:none!important;color:var(--text);cursor:pointer;min-height:120px;}
.gl-w-body:hover{text-decoration:none!important;}
.gl-w-icon{font-size:20px;margin-bottom:6px;width:36px;height:36px;display:flex;align-items:center;justify-content:center;border-radius:var(--radius);background:var(--primary-50);}
body.dark .gl-w-icon{background:rgba(59,130,246,.12);}
.gl-w-label{font-size:13px;font-weight:600;margin-bottom:6px;color:var(--text);}
.gl-w-value{font-size:28px;font-weight:700;color:var(--text);line-height:1.2;margin-bottom:2px;}
.gl-w-link-hint{font-size:12px;color:var(--primary-light);font-weight:500;}
.gl-widget-remove{position:absolute;top:8px;right:8px;background:none;border:none;font-size:18px;cursor:pointer;color:var(--text-muted);opacity:0;transition:opacity .2s;line-height:1;padding:2px 6px;border-radius:4px;z-index:2;}
.gl-widget-remove:hover{color:var(--danger);background:var(--bg-input);}
.gl-dash-widget:hover .gl-widget-remove{opacity:1;}
.gl-widget-add{border:2px dashed var(--border);background:transparent;}
.gl-widget-add:hover{border-color:var(--primary-light);background:var(--bg-card);}
.gl-widget-option{display:flex;align-items:center;gap:12px;padding:12px;border:1px solid var(--border);border-radius:var(--radius);background:var(--bg-card);cursor:pointer;text-align:left;transition:all .2s;width:100%;color:var(--text);}
.gl-widget-option:hover{border-color:var(--primary-light);background:var(--primary-50);}
body.dark .gl-widget-option:hover{background:rgba(59,130,246,.08);}
.gl-wo-icon{font-size:24px;flex-shrink:0;width:40px;height:40px;display:flex;align-items:center;justify-content:center;background:var(--primary-50);border-radius:var(--radius);}
body.dark .gl-wo-icon{background:rgba(59,130,246,.12);}
.gl-wo-arrow{color:var(--text-muted);font-size:16px;flex-shrink:0;transition:transform .2s;}
.gl-widget-option:hover .gl-wo-arrow{transform:translateX(3px);color:var(--primary-light);}
.gl-plan-preview{padding:4px 0}
.gl-plan-line{padding:3px 0;line-height:1.4;color:var(--text-secondary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
`;
document.head.appendChild(_widgetStyle);
