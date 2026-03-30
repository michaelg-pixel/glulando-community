/**
 * glulando.de — Page Builder KI Features v2.3
 * v2.3: Fix — Spinner bleibt nach Textänderung hängen (alte Bar vor Refresh entfernen)
 * v2.2: Fix — KI-Updates setzen content.html UND content.text (Renderer priorisiert html)
 * v2.1: Text-Updates refreshen sofort Settings-Panel + Canvas (showElement nach updateElement)
 * v2.0: Copilot entfernt — pickVariant Bug fix (Index statt JSON.stringify)
 * v1.0: Section befüllen, Text verbessern, Conversion-Analyse, Copilot
 */
(function() {
var _ready = setInterval(function() {
    if (typeof LPBuilder === 'undefined') return;
    clearInterval(_ready); initKI();
}, 300);

var _curEl = null, _curSi = 0, _curCi = 0, _curEi = 0;
var _variants = [];

function initKI() {
    var orig = LPBuilder.render;
    LPBuilder.render = function() { orig.apply(this, arguments); injectSecBtns(); hookToolbar(); };
    injectStyles();
    setInterval(function() { if (window.LPBuilderSettings && !LPBuilderSettings._kiHooked) hookSettings(); }, 400);
}

/* v2.2: Build content update mit html + text je nach Element-Typ */
function buildContentUpdate(newText) {
    if (!_curEl) return { text: newText };
    if (_curEl.type === 'headline') return { text: newText, html: newText };
    if (_curEl.type === 'text') return { text: newText, html: '<p>' + newText + '</p>' };
    return { text: newText };
}

/* v2.3: Alte KI-Bar entfernen damit injectTextBar frisch erstellt */
function removeTextBar() {
    var b = document.querySelector('.lpki-text-bar'); if (b) b.remove();
}

/* v2.1: Refresh Settings-Panel + _curEl nach KI-Update */
function refreshAfterKiUpdate() {
    removeTextBar();
    var d = LPBuilder.getData();
    var el = d.sections[_curSi] && d.sections[_curSi].columns[_curCi] && d.sections[_curSi].columns[_curCi].elements[_curEi];
    if (!el) return;
    _curEl = el;
    if (window.LPBuilderSettings) LPBuilderSettings.showElement(el, _curSi, _curCi, _curEi);
}

// ─── Feature 1: Section befüllen ────────────────────────────────────────────
function injectSecBtns() {
    document.querySelectorAll('.b-section').forEach(function(sec) {
        var bar = sec.querySelector('.b-sec-actions');
        if (!bar || bar.querySelector('.b-ki-sec')) return;
        var si = +sec.dataset.idx;
        var btn = document.createElement('button');
        btn.className = 'b-ki-sec'; btn.title = 'Mit KI bef\u00fcllen';
        btn.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i>';
        btn.onclick = function(e) { e.stopPropagation(); fillSection(si, btn); };
        bar.insertBefore(btn, bar.firstChild);
    });
}

async function fillSection(si, btn) {
    var d = LPBuilder.getData(), sec = d.sections[si]; if (!sec) return;
    var types = (sec.columns || []).flatMap(function(c) { return (c.elements || []).map(function(e) { return e.type; }); });
    var secType = types[0] || 'hero';
    var gs = d.globalStyles || {};
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>'; }
    try {
        var r = await API.post('/admin/lp-builder/ki-fill-section', {
            sectionType: secType, sectionIndex: si,
            colors: { primary: gs.primaryColor || '#8b5cf6', bg: gs.bgColor || '#ffffff', text: gs.textColor || '#1f2937' }
        });
        if (r && r.section && r.section.columns) {
            d.sections[si] = Object.assign({}, d.sections[si], { columns: r.section.columns });
            LPBuilder.setData(d); Toast.success('Section bef\u00fcllt!');
        }
    } catch(e) { Toast.error('KI-Fehler beim Bef\u00fcllen'); }
    if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i>'; }
}

// ─── Feature 2: Text verbessern ─────────────────────────────────────────────
function hookSettings() {
    if (!window.LPBuilderSettings || LPBuilderSettings._kiHooked) return;
    LPBuilderSettings._kiHooked = true;
    var orig = LPBuilderSettings.showElement;
    LPBuilderSettings.showElement = function(el, si, ci, ei) {
        orig.apply(this, arguments);
        _curEl = el; _curSi = si; _curCi = ci; _curEi = ei;
        if (el.type === 'headline' || el.type === 'text') setTimeout(injectTextBar, 60);
    };
}

function injectTextBar() {
    var panel = document.getElementById('builder-settings'); if (!panel) return;
    if (panel.querySelector('.lpki-text-bar')) return;
    var bar = document.createElement('div'); bar.className = 'lpki-text-bar';
    bar.innerHTML = '<div class="lpki-label"><i class="fas fa-wand-magic-sparkles"></i> KI-Assistent</div>'
        + '<div class="lpki-btns">'
        + '<button onclick="LPKI.improveText(\'shorter\')">K\u00fcrzer</button>'
        + '<button onclick="LPKI.improveText(\'stronger\')">St\u00e4rker</button>'
        + '<button class="lpki-pri" onclick="LPKI.improveText(\'variants\')">3 Varianten</button>'
        + '</div>';
    var body = panel.querySelector('.b-settings-body') || panel.querySelector('.b-settings-inner') || panel.firstChild;
    if (body) panel.insertBefore(bar, body); else panel.prepend(bar);
}

async function improveText(action) {
    if (!_curEl) return;
    var text = (_curEl.content.text || _curEl.content.html || '').replace(/<[^>]+>/g,'').trim();
    if (!text) { Toast.info('Kein Text vorhanden'); return; }
    var btns = document.querySelector('.lpki-btns'); if (btns) btns.innerHTML = '<i class="fas fa-spinner fa-spin" style="color:#8b5cf6"></i>';
    try {
        var r = await API.post('/admin/lp-builder/ki-improve-text', { text: text, action: action });
        if (action === 'variants' && r.variants) { showVariants(r.variants); return; }
        if (r.text) {
            LPBuilder.updateElement(_curSi, _curCi, _curEi, { content: buildContentUpdate(r.text) });
            refreshAfterKiUpdate();
            Toast.success('Text aktualisiert!');
            return;
        }
    } catch(e) { Toast.error('KI-Fehler'); }
    removeTextBar();
    setTimeout(injectTextBar, 60);
}

function showVariants(variants) {
    _variants = variants;
    removeTextBar();
    var old = document.getElementById('lpki-modal'); if (old) old.remove();
    var m = document.createElement('div'); m.id = 'lpki-modal';
    var cards = variants.map(function(v, i) {
        return '<button class="lpki-variant" onclick="LPKI.pickVariant(' + i + ')">' + esc(v) + '</button>';
    }).join('');
    m.innerHTML = '<div class="lpki-overlay" onclick="LPKI.closeVariants()"></div>'
        + '<div class="lpki-box">'
        + '<div class="lpki-box-title"><i class="fas fa-wand-magic-sparkles"></i> Variante w\u00e4hlen</div>'
        + cards
        + '<button class="lpki-cancel" onclick="LPKI.closeVariants()">Abbrechen</button>'
        + '</div>';
    document.body.appendChild(m);
}

function closeVariants() {
    var m = document.getElementById('lpki-modal'); if (m) m.remove();
    setTimeout(injectTextBar, 60);
}

function pickVariant(idx) {
    var text = _variants[idx];
    var m = document.getElementById('lpki-modal'); if (m) m.remove();
    if (_curEl && text !== undefined) {
        LPBuilder.updateElement(_curSi, _curCi, _curEi, { content: buildContentUpdate(text) });
        refreshAfterKiUpdate();
        Toast.success('Variante \u00fcbernommen!');
    }
}

// ─── Feature 3: Conversion-Analyse ─────────────────────────────────────────
function hookToolbar() {
    var tb = document.querySelector('.b-toolbar-right') || document.querySelector('.b-actions');
    if (!tb || tb.querySelector('#lpki-analyze-btn')) return;
    var btn = document.createElement('button');
    btn.id = 'lpki-analyze-btn'; btn.className = 'btn btn-sm btn-ghost'; btn.title = 'KI Conversion-Analyse';
    btn.innerHTML = '<i class="fas fa-chart-line"></i>';
    btn.onclick = runAnalysis;
    tb.insertBefore(btn, tb.firstChild);
}

async function runAnalysis() {
    var panel = getAnalysisPanel();
    panel.classList.add('open');
    panel.querySelector('.lpki-analysis-body').innerHTML = '<div class="lpki-loading"><i class="fas fa-spinner fa-spin"></i><p>KI analysiert...</p></div>';
    try {
        var r = await API.post('/admin/lp-builder/ki-analyze', { pageData: LPBuilder.getData() });
        if (r && r.analysis) renderAnalysis(r.analysis, panel);
        else panel.querySelector('.lpki-analysis-body').innerHTML = '<p style="padding:16px;color:#9ca3af">Analyse fehlgeschlagen</p>';
    } catch(e) { panel.querySelector('.lpki-analysis-body').innerHTML = '<p style="padding:16px;color:#e53e3e">Fehler</p>'; }
}

function getAnalysisPanel() {
    var p = document.getElementById('lpki-analysis-panel'); if (p) return p;
    p = document.createElement('div'); p.id = 'lpki-analysis-panel';
    p.innerHTML = '<div class="lpki-panel-head"><span><i class="fas fa-chart-line"></i> Conversion-Analyse</span>'
        + '<button onclick="document.getElementById(\'lpki-analysis-panel\').classList.remove(\'open\')"><i class="fas fa-times"></i></button></div>'
        + '<div class="lpki-analysis-body"></div>';
    document.body.appendChild(p); return p;
}

function renderAnalysis(a, panel) {
    var c = a.score >= 75 ? '#16a34a' : a.score >= 50 ? '#d97706' : '#dc2626';
    var sev = { high: '\ud83d\udd34', medium: '\ud83d\udfe1', low: '\ud83d\udfe2' };
    var h = '<div class="lpki-score"><span style="font-size:48px;font-weight:800;color:' + c + '">' + (a.score || '\u2013') + '</span><span style="font-size:13px;color:#9ca3af;margin-left:4px">/ 100</span></div>'
        + '<p class="lpki-summary">' + (a.summary || '') + '</p>';
    if (a.strengths && a.strengths.length) { h += '<div class="lpki-cat">St\u00e4rken</div>'; a.strengths.forEach(function(s) { h += '<div class="lpki-item lpki-good">\u2713 ' + s + '</div>'; }); }
    if (a.issues && a.issues.length) { h += '<div class="lpki-cat">Verbesserungen</div>'; a.issues.forEach(function(i) { h += '<div class="lpki-item lpki-issue"><span>' + (sev[i.severity] || '\u26aa') + '</span><div><strong>' + i.title + '</strong><p>' + i.fix + '</p></div></div>'; }); }
    if (a.missing_sections && a.missing_sections.length) { h += '<div class="lpki-cat">Fehlende Sections</div>'; a.missing_sections.forEach(function(s) { h += '<div class="lpki-item lpki-miss">+ ' + s + ' hinzuf\u00fcgen</div>'; }); }
    panel.querySelector('.lpki-analysis-body').innerHTML = h;
}

// ─── Helper ─────────────────────────────────────────────────────────────────
function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

// ─── CSS ─────────────────────────────────────────────────────────────────────
function injectStyles() {
    if (document.getElementById('lpki-css')) return;
    var s = document.createElement('style'); s.id = 'lpki-css';
    s.textContent = '.b-ki-sec{background:linear-gradient(135deg,#8b5cf6,#6d28d9);color:#fff;border:none;border-radius:6px;padding:4px 8px;cursor:pointer;font-size:12px;transition:opacity .15s}.b-ki-sec:hover:not(:disabled){opacity:.82}.b-ki-sec:disabled{opacity:.5}'
        + '.lpki-text-bar{padding:10px 14px 8px;background:color-mix(in srgb,#8b5cf6 7%,transparent);border-bottom:1px solid color-mix(in srgb,#8b5cf6 18%,transparent)}'
        + '.lpki-label{font-size:11px;font-weight:600;color:#8b5cf6;margin-bottom:8px}.lpki-btns{display:flex;gap:6px;min-height:30px;align-items:center}.lpki-btns button{flex:1;padding:6px 4px;border:1px solid var(--border,#e2e8f0);border-radius:8px;background:var(--bg-card,#fff);font-size:12px;cursor:pointer;transition:all .15s}.lpki-btns button:hover{border-color:#8b5cf6;color:#8b5cf6}.lpki-pri{background:linear-gradient(135deg,#8b5cf6,#6d28d9)!important;color:#fff!important;border-color:transparent!important}'
        + '.lpki-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9998}'
        + '.lpki-box{position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:var(--bg-card,#fff);border-radius:16px;padding:20px;z-index:9999;width:90%;max-width:420px;box-shadow:0 20px 60px rgba(0,0,0,.18)}'
        + '.lpki-box-title{font-weight:700;margin-bottom:14px;color:#8b5cf6;font-size:15px}.lpki-variant{display:block;width:100%;text-align:left;padding:10px 14px;margin-bottom:8px;border:1px solid var(--border,#e2e8f0);border-radius:10px;background:var(--bg-card,#fff);cursor:pointer;font-size:14px;line-height:1.5;transition:all .15s}.lpki-variant:hover{border-color:#8b5cf6;background:color-mix(in srgb,#8b5cf6 6%,transparent)}.lpki-cancel{width:100%;padding:8px;border:none;background:transparent;color:#9ca3af;cursor:pointer;font-size:13px}'
        + '#lpki-analysis-panel{position:fixed;right:0;top:0;bottom:0;width:320px;background:var(--bg-card,#fff);box-shadow:-4px 0 24px rgba(0,0,0,.12);z-index:900;transform:translateX(100%);transition:transform .3s;display:flex;flex-direction:column;border-left:1px solid var(--border,#e2e8f0)}'
        + '#lpki-analysis-panel.open{transform:none}.lpki-panel-head{display:flex;justify-content:space-between;align-items:center;padding:14px 16px;border-bottom:1px solid var(--border,#e2e8f0);font-weight:700;font-size:14px;flex-shrink:0}.lpki-analysis-body{flex:1;overflow-y:auto;padding:16px}'
        + '.lpki-score{display:flex;align-items:baseline;margin-bottom:10px}.lpki-summary{font-size:13px;color:#64748b;margin-bottom:14px;line-height:1.6}.lpki-cat{font-size:10px;font-weight:700;color:#9ca3af;letter-spacing:.06em;text-transform:uppercase;margin:12px 0 6px}.lpki-item{font-size:13px;padding:8px 10px;border-radius:8px;margin-bottom:5px;line-height:1.5}.lpki-good{background:#f0fdf4;color:#166534}.lpki-issue{background:#fff7ed;display:flex;gap:8px;align-items:flex-start}.lpki-issue p{font-size:12px;color:#92400e;margin-top:2px}.lpki-miss{background:#faf5ff;color:#6d28d9}.lpki-loading{text-align:center;padding:40px;color:#9ca3af;font-size:14px}.lpki-loading i{display:block;margin-bottom:10px;font-size:20px}'
        + '@media(max-width:640px){#lpki-analysis-panel{width:100%;z-index:950}}';
    document.head.appendChild(s);
}

window.LPKI = { improveText: improveText, pickVariant: pickVariant, closeVariants: closeVariants };
})();
