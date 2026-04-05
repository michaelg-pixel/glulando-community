/**
 * glulando.de — Admin Course Niche Finder v1.3
 * v1.3: Auto-Sprache bei Marktwechsel (DACH→DE, sonst→EN)
 * v1.2: + Zielmarkt-Selector
 * v1.1: Zurueck-Button, integriert in Kurs-Seite
 * Mobile-first, max 300 Zeilen
 */

(function() {
    const API = '/api/v1/admin/niche-research';
    let researchId = null;
    let suggestions = [];
    let selected = new Set();
    let isLoading = false;

    function token() { return localStorage.getItem('gl_token'); }
    function headers() { return { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token() }; }

    async function api(path, body) {
        const method = body ? 'POST' : 'GET';
        const opts = { method, headers: headers() };
        if (body) opts.body = JSON.stringify(body);
        const r = await fetch(API + path, opts);
        const j = await r.json();
        if (!j.success) throw new Error(j.message || 'Fehler');
        return j.data;
    }

    const MARKETS = [
        { code: '', label: '\u{1F30D} Kein Markt (global)', lang: '' },
        { code: 'DE', label: '\u{1F1E9}\u{1F1EA} Deutschland / DACH', lang: 'de' },
        { code: 'US', label: '\u{1F1FA}\u{1F1F8} USA', lang: 'en' },
        { code: 'UK', label: '\u{1F1EC}\u{1F1E7} Gro\u00dfbritannien', lang: 'en' },
        { code: 'IN', label: '\u{1F1EE}\u{1F1F3} Indien', lang: 'en' },
        { code: 'BR', label: '\u{1F1E7}\u{1F1F7} Brasilien', lang: 'en' },
        { code: 'MX', label: '\u{1F1F2}\u{1F1FD} Mexiko', lang: 'en' },
        { code: 'NG', label: '\u{1F1F3}\u{1F1EC} Nigeria', lang: 'en' },
        { code: 'PH', label: '\u{1F1F5}\u{1F1ED} Philippinen', lang: 'en' },
        { code: 'ID', label: '\u{1F1EE}\u{1F1E9} Indonesien', lang: 'en' },
        { code: 'TR', label: '\u{1F1F9}\u{1F1F7} T\u00fcrkei', lang: 'en' },
        { code: 'PL', label: '\u{1F1F5}\u{1F1F1} Polen', lang: 'en' },
        { code: 'ZA', label: '\u{1F1FF}\u{1F1E6} S\u00fcdafrika', lang: 'en' },
        { code: 'AE', label: '\u{1F1E6}\u{1F1EA} VAE / Arabisch', lang: 'en' },
        { code: 'JP', label: '\u{1F1EF}\u{1F1F5} Japan', lang: 'en' },
        { code: 'KR', label: '\u{1F1F0}\u{1F1F7} S\u00fcdkorea', lang: 'en' },
        { code: 'AU', label: '\u{1F1E6}\u{1F1FA} Australien', lang: 'en' },
        { code: 'FR', label: '\u{1F1EB}\u{1F1F7} Frankreich', lang: 'en' },
        { code: 'ES', label: '\u{1F1EA}\u{1F1F8} Spanien / Latam', lang: 'en' }
    ];

    function marketOptions() {
        return MARKETS.map(m => '<option value="' + m.code + '">' + m.label + '</option>').join('');
    }

    // v1.3: Auto-Sprache bei Marktwechsel
    function setLangToggle(val) {
        const wrap = document.getElementById('nf-lang');
        if (!wrap) return;
        wrap.querySelectorAll('.nf-tog-btn').forEach(b => {
            b.classList.toggle('nf-tog-active', b.dataset.val === val);
        });
    }

    function onMarketChange() {
        const code = document.getElementById('nf-market')?.value || '';
        const m = MARKETS.find(x => x.code === code);
        if (m && m.lang) setLangToggle(m.lang);
    }

    Router.add('/admin/course-niche-finder', async () => {
        const app = document.getElementById('app');
        app.innerHTML = `
        <div class="nf-page">
            <div class="nf-header">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px">
                    <button onclick="Router.navigate('/admin/courses')" style="background:none;border:none;font-size:20px;cursor:pointer;padding:4px 8px;opacity:.7">&larr;</button>
                    <h1 style="font-size:20px;margin:0">&#x1F525; Massen-Kursproduktion</h1>
                </div>
                <p class="nf-sub">Gib deine Nische ein &mdash; die KI findet lukrative Kursthemen f&uuml;r dich.</p>
            </div>
            <div class="nf-input-card" id="nf-input-card">
                <label class="nf-label">Deine Nische / Branche</label>
                <input type="text" id="nf-niche" class="nf-input" placeholder="z.B. Fitness, Kochen, Online Marketing...">
                <div class="nf-options">
                    <div class="nf-opt-group">
                        <label class="nf-label-sm">Zielmarkt</label>
                        <select id="nf-market" class="nf-select">${marketOptions()}</select>
                    </div>
                    <div class="nf-opt-group">
                        <label class="nf-label-sm">Sprache</label>
                        <div class="nf-toggle" id="nf-lang">
                            <button class="nf-tog-btn nf-tog-active" data-val="de">&#x1F1E9;&#x1F1EA; DE</button>
                            <button class="nf-tog-btn" data-val="en">&#x1F1EC;&#x1F1E7; EN</button>
                        </div>
                    </div>
                    <div class="nf-opt-group">
                        <label class="nf-label-sm">Anzahl</label>
                        <div class="nf-toggle" id="nf-count">
                            <button class="nf-tog-btn" data-val="10">10</button>
                            <button class="nf-tog-btn nf-tog-active" data-val="20">20</button>
                            <button class="nf-tog-btn" data-val="50">50</button>
                            <button class="nf-tog-btn" data-val="100">100</button>
                        </div>
                    </div>
                </div>
                <button class="nf-cta" id="nf-start" onclick="window._nfStart()">&#x1F680; Nischen analysieren</button>
            </div>
            <div id="nf-loading" class="nf-loading" style="display:none">
                <div class="nf-spinner"></div>
                <p id="nf-loading-text">KI analysiert den Markt...</p>
            </div>
            <div id="nf-results" style="display:none">
                <div class="nf-results-header">
                    <span id="nf-count-label">0 Vorschl&auml;ge</span>
                    <div class="nf-results-actions">
                        <button class="nf-btn-sm" onclick="window._nfSelectAll()">Alle</button>
                        <button class="nf-btn-sm" onclick="window._nfDeselectAll()">Keine</button>
                    </div>
                </div>
                <div id="nf-grid" class="nf-grid"></div>
                <button class="nf-btn-more" id="nf-more" onclick="window._nfLoadMore()" style="display:none">+ Mehr laden</button>
            </div>
            <div id="nf-bottom-bar" class="nf-bottom-bar" style="display:none">
                <div class="nf-bb-info">
                    <strong id="nf-sel-count">0</strong> ausgew&auml;hlt &middot; ~<strong id="nf-sel-credits">0</strong> Credits
                </div>
                <button class="nf-bb-cta" onclick="window._nfConfirmSelection()">Auswahl best&auml;tigen &#x2192;</button>
            </div>
        </div>`;
        initToggles();
        applySelectStyle();
        document.getElementById('nf-market')?.addEventListener('change', onMarketChange);
        setTimeout(() => document.getElementById('nf-niche')?.focus(), 200);
    });

    function applySelectStyle() {
        const sel = document.getElementById('nf-market');
        if (!sel) return;
        Object.assign(sel.style, {
            width: '100%', padding: '10px 12px', borderRadius: '10px',
            border: '1px solid #e0e0e0', fontSize: '14px', background: '#fafafa',
            appearance: 'none', WebkitAppearance: 'none',
            backgroundImage: 'url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'12\' height=\'12\' viewBox=\'0 0 12 12\'%3E%3Cpath d=\'M2 4l4 4 4-4\' fill=\'none\' stroke=\'%23666\' stroke-width=\'1.5\'/%3E%3C/svg%3E")',
            backgroundRepeat: 'no-repeat', backgroundPosition: 'right 12px center'
        });
    }

    function initToggles() {
        document.querySelectorAll('.nf-toggle').forEach(wrap => {
            wrap.querySelectorAll('.nf-tog-btn').forEach(btn => {
                btn.onclick = () => {
                    wrap.querySelectorAll('.nf-tog-btn').forEach(b => b.classList.remove('nf-tog-active'));
                    btn.classList.add('nf-tog-active');
                };
            });
        });
    }

    function getToggleVal(id) {
        return document.querySelector('#' + id + ' .nf-tog-active')?.dataset.val || '';
    }

    window._nfStart = async function() {
        const niche = document.getElementById('nf-niche')?.value?.trim();
        if (!niche) { document.getElementById('nf-niche').focus(); return; }
        if (isLoading) return;
        const lang = getToggleVal('nf-lang');
        const count = parseInt(getToggleVal('nf-count')) || 20;
        const market = document.getElementById('nf-market')?.value || '';

        isLoading = true; suggestions = []; selected.clear();
        document.getElementById('nf-input-card').style.display = 'none';
        document.getElementById('nf-loading').style.display = 'flex';
        document.getElementById('nf-results').style.display = 'none';
        try {
            const data = await api('/analyze', { niche, language: lang, count: Math.min(count, 20), market });
            researchId = data.research_id;
            suggestions = data.suggestions || [];
            renderResults();
            if (count > 20 && suggestions.length >= 15) {
                const remaining = count - suggestions.length;
                if (remaining > 0) await loadMoreBatch(remaining);
            }
        } catch (e) {
            document.getElementById('nf-loading-text').textContent = '\u274C ' + e.message;
            setTimeout(() => { document.getElementById('nf-loading').style.display = 'none'; document.getElementById('nf-input-card').style.display = ''; }, 2000);
        }
        isLoading = false;
    };

    async function loadMoreBatch(count) {
        const batchSize = Math.min(count, 20);
        try {
            document.getElementById('nf-loading-text').textContent = 'Lade weitere... (' + suggestions.length + ' bisher)';
            const data = await api('/more', { research_id: researchId, count: batchSize });
            suggestions = suggestions.concat(data.new_suggestions || []);
            renderResults();
            if (count > batchSize && (data.new_suggestions || []).length >= 10) await loadMoreBatch(count - batchSize);
        } catch (e) { console.error('LoadMore:', e); }
    }

    window._nfLoadMore = async function() {
        if (isLoading || !researchId) return;
        isLoading = true;
        document.getElementById('nf-more').textContent = 'Lade...';
        try { const data = await api('/more', { research_id: researchId, count: 20 }); suggestions = suggestions.concat(data.new_suggestions || []); renderResults(); } catch (e) { alert(e.message); }
        isLoading = false;
        document.getElementById('nf-more').textContent = '+ Mehr laden';
    };

    function renderResults() {
        document.getElementById('nf-loading').style.display = 'none';
        document.getElementById('nf-results').style.display = '';
        document.getElementById('nf-count-label').textContent = suggestions.length + ' Vorschl\u00e4ge';
        document.getElementById('nf-more').style.display = suggestions.length >= 10 ? '' : 'none';
        const grid = document.getElementById('nf-grid');
        const currency = getCurrencySymbol();
        grid.innerHTML = suggestions.map((s, i) => {
            const sel = selected.has(i);
            const diff = { beginner: 'Einsteiger', intermediate: 'Mittel', advanced: 'Fortgeschritten' };
            return '<div class="nf-card ' + (sel ? 'nf-card-selected' : '') + '" data-idx="' + i + '" onclick="window._nfToggle(' + i + ')">'
                + '<div class="nf-card-check">' + (sel ? '&#x2705;' : '&#x2B1C;') + '</div>'
                + '<div class="nf-card-body">'
                + '<div class="nf-card-title">' + (s.title || '') + '</div>'
                + '<div class="nf-card-sub">' + (s.subtitle || '') + '</div>'
                + '<div class="nf-card-meta">'
                + '<span>&#x1F465; ' + (s.target_audience || '') + '</span>'
                + '<span>&#x1F4DA; ' + (s.chapters || 5) + ' Lekt.</span>'
                + '<span>' + (diff[s.difficulty] || s.difficulty || '') + '</span>'
                + '<span>&#x1F4B0; ' + currency + (s.price_suggestion || 47) + '</span>'
                + '</div>'
                + '<div class="nf-card-selling">' + (s.selling_point || '') + '</div>'
                + '</div></div>';
        }).join('');
        updateBottomBar();
    }

    function getCurrencySymbol() {
        const m = document.getElementById('nf-market')?.value || '';
        const map = { US:'$', UK:'\u00A3', IN:'\u20B9', BR:'R$', MX:'$', NG:'\u20A6', PH:'\u20B1', ID:'Rp', TR:'\u20BA', JP:'\u00A5', KR:'\u20A9', AU:'A$', ZA:'R' };
        return map[m] || '\u20AC';
    }

    window._nfToggle = function(idx) {
        if (selected.has(idx)) selected.delete(idx); else selected.add(idx);
        const card = document.querySelector('.nf-card[data-idx="' + idx + '"]');
        if (card) { card.classList.toggle('nf-card-selected', selected.has(idx)); card.querySelector('.nf-card-check').innerHTML = selected.has(idx) ? '&#x2705;' : '&#x2B1C;'; }
        updateBottomBar();
    };
    window._nfSelectAll = function() { suggestions.forEach((_, i) => selected.add(i)); renderResults(); };
    window._nfDeselectAll = function() { selected.clear(); renderResults(); };

    function updateBottomBar() {
        const bar = document.getElementById('nf-bottom-bar');
        bar.style.display = selected.size > 0 ? 'flex' : 'none';
        document.getElementById('nf-sel-count').textContent = selected.size;
        document.getElementById('nf-sel-credits').textContent = selected.size * 56;
    }

    window._nfConfirmSelection = async function() {
        if (!researchId || selected.size === 0) return;
        try {
            const data = await api('/select', { research_id: researchId, selected: Array.from(selected) });
            const msg = data.selected_count + ' Kurse ausgew\u00e4hlt\n~' + data.credits_needed + ' Credits\nGuthaben: ' + data.credits_balance + ' Credits';
            if (data.can_produce) { if (confirm(msg + '\n\nProduktion starten?')) Router.navigate('/admin/course-production/' + researchId); }
            else alert(msg + '\n\n\u26A0\uFE0F Nicht genug Credits!');
        } catch (e) { alert(e.message); }
    };
})();
