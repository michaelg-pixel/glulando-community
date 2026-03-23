/**
 * glulando — Admin Help Center v1.0
 * Dokumentation mit Kategorien, Suche und Artikelansicht.
 * Mobil-optimiert, KI-Bubble greift via RAG automatisch zu.
 */

let _helpView = 'home', _helpCat = null;

async function PageAdminHelp(_, el) {
    Layout.setTitle('Hilfe & Dokumentation');
    el.innerHTML = '<div id="help-root"><div class="skeleton" style="height:400px"></div></div>';
    await initAdminTutorialBanner(el);
    renderHome();
}

async function renderHome() {
    const root = document.getElementById('help-root');
    if (!root) return;
    _helpView = 'home'; _helpCat = null;
    root.innerHTML = '<div class="skeleton" style="height:300px"></div>';

    const [data, pop] = await Promise.all([
        API.get('/admin/help/articles'),
        API.get('/admin/help/popular')
    ]);
    const cats = data?.categories || [];
    const popular = pop?.articles || [];

    root.innerHTML = `
    <div class="help-hero">
        <div class="help-hero-inner">
            <h2>Wie k&ouml;nnen wir dir helfen?</h2>
            <p class="text-muted">Durchsuche unsere Dokumentation oder frag die KI-Bubble</p>
            <div class="help-search-wrap">
                <span class="help-search-icon">${icon('search')}</span>
                <input type="text" class="form-input help-search-input" id="help-q" placeholder="Suche nach Themen, Features..." autocomplete="off">
            </div>
            <div id="help-results" class="help-results"></div>
        </div>
    </div>

    <h3 class="help-section-title">Kategorien</h3>
    <div class="help-cat-grid">
        ${cats.map(c => `
        <div class="help-cat-card" data-cat="${H.esc(c.key)}">
            <div class="help-cat-icon" style="background:${c.color}15;color:${c.color}">${c.icon}</div>
            <div class="help-cat-info">
                <div class="help-cat-name">${H.esc(c.label)}</div>
                <div class="text-muted text-sm">${c.count} Artikel</div>
            </div>
            <span class="help-cat-arrow">${icon('chevron-right')}</span>
        </div>`).join('')}
    </div>

    ${popular.length ? `
    <h3 class="help-section-title">Beliebte Artikel</h3>
    <div class="help-popular-list">
        ${popular.map(a => `
        <a href="#" class="help-popular-item" data-slug="${H.esc(a.slug)}">
            <span class="help-pop-icon">${a.icon || '&#128196;'}</span>
            <span class="help-pop-title">${H.esc(a.title)}</span>
            <span class="text-muted text-sm">${a.views || 0}x gelesen</span>
        </a>`).join('')}
    </div>` : ''}

    <div class="help-bubble-hint card">
        <div class="help-bubble-hint-inner">
            <span style="font-size:28px">&#129302;</span>
            <div>
                <strong>KI-Assistent</strong>
                <p class="text-muted text-sm" style="margin:2px 0 0">Die KI-Bubble kennt alle Docs &mdash; stelle deine Frage einfach dort!</p>
            </div>
        </div>
    </div>`;

    // Events
    let searchTimer;
    document.getElementById('help-q')?.addEventListener('input', e => {
        clearTimeout(searchTimer);
        const q = e.target.value.trim();
        if (q.length < 2) { document.getElementById('help-results').innerHTML = ''; return; }
        searchTimer = setTimeout(() => helpSearch(q), 300);
    });
    root.querySelectorAll('.help-cat-card').forEach(c => c.addEventListener('click', () => renderCategory(c.dataset.cat)));
    root.querySelectorAll('.help-popular-item').forEach(a => { a.addEventListener('click', e => { e.preventDefault(); renderArticle(a.dataset.slug); }); });
}

async function helpSearch(q) {
    const box = document.getElementById('help-results');
    if (!box) return;
    box.innerHTML = '<div class="text-muted text-sm" style="padding:8px">Suche...</div>';
    const data = await API.get('/admin/help/search?q=' + encodeURIComponent(q));
    const arts = data?.articles || [];
    if (!arts.length) { box.innerHTML = '<div class="text-muted text-sm" style="padding:12px">Keine Ergebnisse f&uuml;r &quot;' + H.esc(q) + '&quot;</div>'; return; }
    box.innerHTML = arts.map(a => `
    <a href="#" class="help-result-item" data-slug="${H.esc(a.slug)}">
        <span>${a.icon || '&#128196;'}</span>
        <div>
            <div class="font-semibold">${H.esc(a.title)}</div>
            <div class="text-muted text-sm">${H.esc(a.summary || '')}</div>
        </div>
    </a>`).join('');
    box.querySelectorAll('.help-result-item').forEach(a => a.addEventListener('click', e => { e.preventDefault(); renderArticle(a.dataset.slug); }));
}

async function renderCategory(catKey) {
    const root = document.getElementById('help-root');
    if (!root) return;
    _helpView = 'category'; _helpCat = catKey;
    root.innerHTML = '<div class="skeleton" style="height:300px"></div>';

    const data = await API.get('/admin/help/articles?category=' + encodeURIComponent(catKey));
    const arts = data?.articles || [];
    const cat = (data?.categories || []).find(c => c.key === catKey) || { label: catKey, icon: '&#128196;', color: '#6B7280' };

    root.innerHTML = `
    <a href="#" id="help-back" class="help-back-link">&larr; Zur&uuml;ck zur &Uuml;bersicht</a>
    <div class="help-cat-header" style="border-left:4px solid ${cat.color}">
        <span style="font-size:28px">${cat.icon}</span>
        <div>
            <h2 style="margin:0">${H.esc(cat.label)}</h2>
            <span class="text-muted text-sm">${arts.length} Artikel</span>
        </div>
    </div>
    <div class="help-article-list">
        ${arts.length ? arts.map(a => `
        <a href="#" class="help-article-card" data-slug="${H.esc(a.slug)}">
            <span class="help-art-icon">${a.icon || '&#128196;'}</span>
            <div class="help-art-info">
                <div class="font-semibold">${H.esc(a.title)}</div>
                <div class="text-muted text-sm">${H.esc(a.summary || '')}</div>
            </div>
            <span class="help-art-arrow">${icon('chevron-right')}</span>
        </a>`).join('') : '<div class="empty-state"><div class="icon">&#128196;</div><h3>Keine Artikel</h3></div>'}
    </div>`;

    document.getElementById('help-back')?.addEventListener('click', e => { e.preventDefault(); renderHome(); });
    root.querySelectorAll('.help-article-card').forEach(a => a.addEventListener('click', e => { e.preventDefault(); renderArticle(a.dataset.slug); }));
}

async function renderArticle(slug) {
    const root = document.getElementById('help-root');
    if (!root) return;
    _helpView = 'article';
    root.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    const data = await API.get('/admin/help/articles/' + encodeURIComponent(slug));
    if (!data?.article) { root.innerHTML = '<div class="card" style="padding:24px"><p class="text-muted">Artikel nicht gefunden.</p></div>'; return; }
    const a = data.article, rel = data.related || [], cm = data.category_meta || {};

    // Simple Markdown render (headings, bold, lists, code)
    const md = (txt) => (txt || '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/^### (.+)$/gm, '<h4>$1</h4>')
        .replace(/^## (.+)$/gm, '<h3>$1</h3>')
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(/`([^`]+)`/g, '<code>$1</code>')
        .replace(/^\- (.+)$/gm, '<li>$1</li>')
        .replace(/^(\d+)\. (.+)$/gm, '<li>$2</li>')
        .replace(/(<li>.*<\/li>)/s, '<ul>$1</ul>')
        .replace(/\n{2,}/g, '</p><p>')
        .replace(/\n/g, '<br>');

    root.innerHTML = `
    <a href="#" id="help-art-back" class="help-back-link">&larr; ${_helpCat ? 'Zur&uuml;ck' : '&Uuml;bersicht'}</a>
    <div class="help-article-detail card">
        <div class="help-art-badge" style="background:${cm.color || '#6B7280'}15;color:${cm.color || '#6B7280'}">
            ${cm.icon || '&#128196;'} ${H.esc(cm.label || a.category)}
        </div>
        <h1 class="help-art-title">${a.icon || ''} ${H.esc(a.title)}</h1>
        ${a.summary ? `<p class="help-art-summary">${H.esc(a.summary)}</p>` : ''}
        <div class="help-art-content">${md(a.content)}</div>
        <div class="help-art-meta text-muted text-sm">${a.views || 0}x gelesen &middot; Aktualisiert ${a.updated_at ? new Date(a.updated_at).toLocaleDateString('de-DE') : ''}</div>
    </div>

    ${rel.length ? `
    <h3 class="help-section-title">Verwandte Artikel</h3>
    <div class="help-article-list">
        ${rel.map(r => `
        <a href="#" class="help-article-card" data-slug="${H.esc(r.slug)}">
            <span class="help-art-icon">${r.icon || '&#128196;'}</span>
            <div class="help-art-info">
                <div class="font-semibold">${H.esc(r.title)}</div>
                <div class="text-muted text-sm">${H.esc(r.summary || '')}</div>
            </div>
            <span class="help-art-arrow">${icon('chevron-right')}</span>
        </a>`).join('')}
    </div>` : ''}`;

    document.getElementById('help-art-back')?.addEventListener('click', e => {
        e.preventDefault();
        _helpCat ? renderCategory(_helpCat) : renderHome();
    });
    root.querySelectorAll('.help-article-card').forEach(a => a.addEventListener('click', e => { e.preventDefault(); renderArticle(a.dataset.slug); }));
    root.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

Router.add('/admin/help', PageAdminHelp, { auth: true, admin: true });
