/**
 * glulando.de — Admin Course Niche Finder v1.1
 * v1.1: Zur\u00fcck-Button zu /admin/courses, integriert in Kurs-Seite
 * KI-Nischen-Finder: Admin gibt Nische ein, KI schlaegt Kursthemen vor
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
                        <label class="nf-label-sm">Sprache</label>
                        <div class="nf-toggle" id="nf-lang">
                            <button class="nf-tog-btn nf-tog-active" data-val="de">&#x1F1E9;&#x1F1EA; Deutsch</button>
                            <button class="nf-tog-btn" data-val="en">&#x1F1EC;&#x1F1E7; English</button>
                        </div>
                    </div>
                    <div class="nf-opt-group">
                        <label class="nf-label-sm">Anzahl Vorschl&auml;ge</label>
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
                <button class="nf-btn-more" id="nf-more" onclick="window._nfLoadMore()" style="display:none">+ Mehr Vorschl&auml;ge laden</button>
            </div>
            <div id="nf-bottom-bar" class="nf-bottom-bar" style="display:none">
                <div class="nf-bb-info">
                    <strong id="nf-sel-count">0</strong> ausgew&auml;hlt &middot; ~<strong id="nf-sel-credits">0</strong> Credits
                </div>
                <button class="nf-bb-cta" onclick="window._nfConfirmSelection()">Auswahl best&auml;tigen &#x2192;</button>
            </div>
        </div>`;
        initToggles();
        setTimeout(() => document.getElementById('nf-niche')?.focus(), 200);
    });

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

        isLoading = true;
        suggestions = [];
        selected.clear();
        document.getElementById('nf-input-card').style.display = 'none';
        document.getElementById('nf-loading').style.display = 'flex';
        document.getElementById('nf-results').style.display = 'none';

        try {
            const data = await api('/analyze', { niche, language: lang, count: Math.min(count, 20) });
            researchId = data.research_id;
            suggestions = data.suggestions || [];
            renderResults();
            if (count > 20 && suggestions.length >= 15) {
                const remaining = count - suggestions.length;
                if (remaining > 0) await loadMoreBatch(remaining);
            }
        } catch (e) {
            document.getElementById('nf-loading-text').textContent = '\u274C ' + e.message;
            setTimeout(() => {
                document.getElementById('nf-loading').style.display = 'none';
                document.getElementById('nf-input-card').style.display = '';
            }, 2000);
        }
        isLoading = false;
    };

    async function loadMoreBatch(count) {
        const batchSize = Math.min(count, 20);
        try {
            document.getElementById('nf-loading-text').textContent = 'Lade weitere Vorschl\u00e4ge... (' + suggestions.length + ' bisher)';
            const data = await api('/more', { research_id: researchId, count: batchSize });
            suggestions = suggestions.concat(data.new_suggestions || []);
            renderResults();
            if (count > batchSize && (data.new_suggestions || []).length >= 10) {
                await loadMoreBatch(count - batchSize);
            }
        } catch (e) { console.error('LoadMore:', e); }
    }

    window._nfLoadMore = async function() {
        if (isLoading || !researchId) return;
        isLoading = true;
        document.getElementById('nf-more').textContent = 'Lade...';
        try {
            const data = await api('/more', { research_id: researchId, count: 20 });
            suggestions = suggestions.concat(data.new_suggestions || []);
            renderResults();
        } catch (e) { alert(e.message); }
        isLoading = false;
        document.getElementById('nf-more').textContent = '+ Mehr Vorschl\u00e4ge laden';
    };

    function renderResults() {
        document.getElementById('nf-loading').style.display = 'none';
        document.getElementById('nf-results').style.display = '';
        document.getElementById('nf-count-label').textContent = suggestions.length + ' Vorschl\u00e4ge';
        document.getElementById('nf-more').style.display = suggestions.length >= 10 ? '' : 'none';

        const grid = document.getElementById('nf-grid');
        grid.innerHTML = suggestions.map((s, i) => {
            const sel = selected.has(i);
            const diff = { beginner: 'Einsteiger', intermediate: 'Mittel', advanced: 'Fortgeschritten' };
            return `<div class="nf-card ${sel ? 'nf-card-selected' : ''}" data-idx="${i}" onclick="window._nfToggle(${i})">
                <div class="nf-card-check">${sel ? '&#x2705;' : '&#x2B1C;'}</div>
                <div class="nf-card-body">
                    <div class="nf-card-title">${s.title || ''}</div>
                    <div class="nf-card-sub">${s.subtitle || ''}</div>
                    <div class="nf-card-meta">
                        <span>&#x1F465; ${s.target_audience || ''}</span>
                        <span>&#x1F4DA; ${s.chapters || 5} Lekt.</span>
                        <span>${diff[s.difficulty] || s.difficulty || ''}</span>
                        <span>&#x1F4B0; ${s.price_suggestion || 47}&euro;</span>
                    </div>
                    <div class="nf-card-selling">${s.selling_point || ''}</div>
                </div>
            </div>`;
        }).join('');
        updateBottomBar();
    }

    window._nfToggle = function(idx) {
        if (selected.has(idx)) selected.delete(idx); else selected.add(idx);
        const card = document.querySelector(`.nf-card[data-idx="${idx}"]`);
        if (card) {
            card.classList.toggle('nf-card-selected', selected.has(idx));
            card.querySelector('.nf-card-check').innerHTML = selected.has(idx) ? '&#x2705;' : '&#x2B1C;';
        }
        updateBottomBar();
    };

    window._nfSelectAll = function() {
        suggestions.forEach((_, i) => selected.add(i));
        renderResults();
    };

    window._nfDeselectAll = function() {
        selected.clear();
        renderResults();
    };

    function updateBottomBar() {
        const bar = document.getElementById('nf-bottom-bar');
        const count = selected.size;
        bar.style.display = count > 0 ? 'flex' : 'none';
        document.getElementById('nf-sel-count').textContent = count;
        const avgCredits = 56;
        document.getElementById('nf-sel-credits').textContent = count * avgCredits;
    }

    window._nfConfirmSelection = async function() {
        if (!researchId || selected.size === 0) return;
        try {
            const data = await api('/select', { research_id: researchId, selected: Array.from(selected) });
            const msg = `${data.selected_count} Kurse ausgew\u00e4hlt\n~${data.credits_needed} Credits ben\u00f6tigt\nGuthaben: ${data.credits_balance} Credits`;
            if (data.can_produce) {
                if (confirm(msg + '\n\nProduktion starten?')) {
                    Router.navigate('/admin/course-production/' + researchId);
                }
            } else {
                alert(msg + '\n\n\u26A0\uFE0F Nicht genug Credits! Bitte erst Credits aufladen.');
            }
        } catch (e) { alert(e.message); }
    };
})();
