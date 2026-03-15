/**
 * glulando — Member Dashboard Widgets v1.0
 * Personalisierbare Boxen die Member per ➕ hinzufügen/entfernen können
 */

const WidgetCatalog = {
    course_continue:  { icon: '📚', label: 'Kurs fortsetzen',    desc: 'Zeigt deinen aktuellen Kurs-Fortschritt' },
    community_feed:   { icon: '💬', label: 'Community Feed',     desc: 'Letzte Beiträge aus der Community' },
    webinar_next:     { icon: '🎤', label: 'Nächstes Webinar',   desc: 'Dein nächstes anstehendes Webinar' },
    progress:         { icon: '📈', label: 'Mein Fortschritt',   desc: 'Kurs- und Lernfortschritt im Überblick' },
    support:          { icon: '🛠️', label: 'Support',            desc: 'Offene Support-Tickets' },
    credits:          { icon: '💎', label: 'Meine Credits',      desc: 'Aktueller Credit-Stand und Verbrauch' },
    coach:            { icon: '🤖', label: 'KI-Coach',           desc: 'Schnellzugriff auf deinen Coach' },
    streak:           { icon: '🔥', label: 'Streak',             desc: 'Deine aktuelle Login-Serie' },
    group_coaching:   { icon: '👥', label: 'Gruppen-Coaching',   desc: 'Nächste Live-Sessions' },
    content_planner:  { icon: '📅', label: 'Content Planer',     desc: 'Deine geplanten Inhalte' },
    bookmarks:        { icon: '🔖', label: 'Lesezeichen',        desc: 'Gespeicherte Community-Posts' },
    daily_quote:      { icon: '💡', label: 'Tages-Impuls',       desc: 'Motivierendes Zitat zum Start' },
};

// Render einzelnes Widget
async function _renderWidget(key) {
    const cat = WidgetCatalog[key];
    if (!cat) return '';
    const id = `gl-widget-${key}`;

    let content = '<div class="text-muted text-sm" style="padding:8px 0">Wird geladen...</div>';

    // Spezifische Inhalte je Widget
    if (key === 'credits') {
        const b = await API.get('/credits/balance').catch(() => null);
        content = `<div style="font-size:32px;font-weight:700;">${b?.balance ?? 0}</div><div class="text-sm text-muted">Credits verfügbar</div>`;
    } else if (key === 'coach') {
        content = `<a href="/chat" data-link class="btn btn-primary btn-sm btn-block">${cat.icon} Coach starten</a>`;
    } else if (key === 'streak') {
        content = `<div style="font-size:32px;font-weight:700;">🔥 1</div><div class="text-sm text-muted">Tag in Folge aktiv</div>`;
    } else if (key === 'daily_quote') {
        const quotes = ['Der beste Zeitpunkt anzufangen war gestern. Der zweitbeste ist jetzt.', 'Erfolg ist die Summe kleiner Anstrengungen.', 'Jeder Experte war einmal ein Anfänger.', 'Mach den ersten Schritt — der Weg zeigt sich von selbst.'];
        content = `<div style="font-style:italic;color:var(--text-secondary);line-height:1.5;">„${quotes[Math.floor(Math.random() * quotes.length)]}"</div>`;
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
            ? items.slice(0, 2).map(cr => `<div style="margin-bottom:8px;"><div class="text-sm font-semibold truncate">${H.esc(cr.title)}</div><div style="height:4px;background:var(--border);border-radius:2px;margin-top:4px;"><div style="height:100%;width:${cr.progress_percent || 0}%;background:#3B82F6;border-radius:2px;"></div></div></div>`).join('')
            : '<div class="text-sm text-muted">Starte deinen ersten Kurs!</div>';
    } else {
        content = `<div class="text-sm text-muted">${cat.desc}</div>`;
    }

    return `<div class="card gl-dash-widget" id="${id}" data-widget="${key}">
        <div class="card-body" style="position:relative;padding:16px;">
            <button class="gl-widget-remove" onclick="_removeWidget('${key}')" title="Entfernen">&times;</button>
            <div style="font-size:20px;margin-bottom:6px;">${cat.icon}</div>
            <div class="text-sm font-semibold" style="margin-bottom:8px;">${cat.label}</div>
            ${content}
        </div>
    </div>`;
}

// Widget hinzufügen Modal
function _showAddWidgetModal(existingKeys) {
    const available = Object.entries(WidgetCatalog).filter(([k]) => !existingKeys.includes(k));
    if (!available.length) { Toast.info('Alle Widgets bereits hinzugefügt!'); return; }

    const overlay = document.createElement('div');
    overlay.id = 'gl-widget-modal';
    overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;';
    overlay.innerHTML = `<div style="background:var(--bg-primary);border-radius:12px;max-width:420px;width:100%;max-height:80vh;overflow-y:auto;padding:24px;">
        <div class="flex justify-between items-center mb-4">
            <h3 style="margin:0;">Widget hinzufügen</h3>
            <button onclick="document.getElementById('gl-widget-modal')?.remove()" style="background:none;border:none;font-size:24px;cursor:pointer;color:var(--text-secondary);">&times;</button>
        </div>
        <div style="display:flex;flex-direction:column;gap:8px;">
            ${available.map(([k, v]) => `
                <button class="gl-widget-option" onclick="_addWidget('${k}')" style="display:flex;align-items:center;gap:12px;padding:12px;border:1px solid var(--border);border-radius:8px;background:var(--bg-secondary);cursor:pointer;text-align:left;transition:border-color .2s;">
                    <span style="font-size:24px;flex-shrink:0;">${v.icon}</span>
                    <div><div class="font-semibold text-sm">${v.label}</div><div class="text-sm text-muted">${v.desc}</div></div>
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
    // Fallback: Auch per Body versuchen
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
    html += `<div class="card gl-dash-widget gl-widget-add" onclick="_showAddWidgetModal(${JSON.stringify(keys).replace(/"/g, '&quot;')})">
        <div class="card-body" style="display:flex;align-items:center;justify-content:center;min-height:120px;cursor:pointer;opacity:.6;">
            <div style="text-align:center;"><div style="font-size:32px;">➕</div><div class="text-sm text-muted" style="margin-top:4px;">Widget hinzufügen</div></div>
        </div>
    </div>`;
    zone.innerHTML = html;
}

// Inject Widget-Zone ins Dashboard (nach member-dashboard-v2.js)
const _widgetInjectInterval = setInterval(() => {
    if (location.pathname !== '/dashboard') return;
    const quick = document.getElementById('gl-quick-section');
    if (!quick || document.getElementById('gl-widget-zone')) return;

    // Widget-Zone VOR dem Quick-Section einfügen
    const zone = document.createElement('div');
    zone.id = 'gl-widget-zone';
    zone.className = 'kpi-grid';
    zone.style.cssText = 'margin-top:24px;margin-bottom:24px;';
    zone.innerHTML = '<div class="skeleton" style="height:120px;grid-column:1/-1;"></div>';
    quick.parentNode.insertBefore(zone, quick);

    _reloadWidgetZone();
}, 800);

// CSS für Widgets
const _widgetStyle = document.createElement('style');
_widgetStyle.textContent = `
.gl-dash-widget{min-height:120px;transition:transform .2s,box-shadow .2s;}
.gl-dash-widget:hover{transform:translateY(-2px);box-shadow:0 4px 12px rgba(0,0,0,.1);}
.gl-widget-remove{position:absolute;top:8px;right:8px;background:none;border:none;font-size:18px;cursor:pointer;color:var(--text-muted);opacity:0;transition:opacity .2s;line-height:1;padding:2px 6px;border-radius:4px;}
.gl-widget-remove:hover{color:var(--danger);background:var(--bg-secondary);}
.gl-dash-widget:hover .gl-widget-remove{opacity:1;}
.gl-widget-add{border:2px dashed var(--border);}
.gl-widget-add:hover{border-color:var(--primary);opacity:1!important;}
.gl-widget-option:hover{border-color:var(--primary)!important;}
`;
document.head.appendChild(_widgetStyle);
