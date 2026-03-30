/**
 * glulando.de — Page Builder KI Features v1.0
 * Feature 1: Section befüllen (RAG-Kontext)
 * Feature 2: Text verbessern / 3 Varianten
 * Feature 3: Conversion-Analyse Panel
 * Feature 4: KI-Copilot Chat
 */
(function() {
var _ready = setInterval(function() {
    if (typeof LPBuilder === 'undefined') return;
    clearInterval(_ready); initKI();
}, 300);

var _curEl = null, _curSi = 0, _curCi = 0, _curEi = 0;

function initKI() {
    var orig = LPBuilder.render;
    LPBuilder.render = function() { orig.apply(this, arguments); injectSecBtns(); hookToolbar(); };
    injectStyles(); injectCopilot();
    setInterval(function() { if (window.LPBuilderSettings && !LPBuilderSettings._kiHooked) hookSettings(); }, 400);
}

// ─── Feature 1: Section befüllen ────────────────────────────────────────────
function injectSecBtns() {
    document.querySelectorAll('.b-section').forEach(function(sec) {
        var bar = sec.querySelector('.b-sec-actions');
        if (!bar || bar.querySelector('.b-ki-sec')) return;
        var si = +sec.dataset.idx;
        var btn = document.createElement('button');
        btn.className = 'b-ki-sec'; btn.title = 'Mit KI befüllen';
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
            LPBuilder.setData(d); Toast.success('Section befüllt!');
        }
    } catch(e) { Toast.error('KI-Fehler beim Befüllen'); }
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
        + '<button onclick="LPKI.improveText(\'shorter\')">Kürzer</button>'
        + '<button onclick="LPKI.improveText(\'stronger\')">Stärker</button>'
        + '<button class="lpki-pri" onclick="LPKI.improveText(\'variants\')">3 Varianten</button>'
        + '</div>';
    var body = panel.querySelector('.b-settings-body') || panel.querySelector('.b-settings-inner') || panel.firstChild;
    if (body) panel.insertBefore(bar, body); else panel.prepend(bar);
}

async function improveText(action) {
    if (!_curEl) return;
    var text = (_curEl.content.text || _curEl.content.html || '').replace(/<[^>]+>/g,'').trim();
    if (!text) { Toast.info('Kein Text vorhanden'); return; }
    var btns = document.querySelector('.lpki-btns'); if (btns) btns.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    try {
        var r = await API.post('/admin/lp-builder/ki-improve-text', { text: text, action: action });
        if (action === 'variants' && r.variants) { showVariants(r.variants); }
        else if (r.text) {
            LPBuilder.updateElement(_curSi, _curCi, _curEi, { content: { text: r.text } });
            Toast.success('Text aktualisiert!');
        }
    } catch(e) { Toast.error('KI-Fehler'); }
    setTimeout(function() { var b = document.querySelector('.lpki-btns'); if (b && b.innerHTML.includes('spinner')) injectTextBar(); }, 100);
}

function showVariants(variants) {
    var old = document.getElementById('lpki-modal'); if (old) old.remove();
    var m = document.createElement('div'); m.id = 'lpki-modal';
    m.innerHTML = '<div class="lpki-overlay" onclick="document.getElementById(\'lpki-modal\').remove()"></div>'
        + '<div class="lpki-box"><div class="lpki-box-title"><i class="fas fa-wand-magic-sparkles"></i> Variante wählen</div>'
        + variants.map(function(v) {
            return '<button class="lpki-variant" onclick="LPKI.pickVariant(' + JSON.stringify(v) + ')">' + v + '</button>';
        }).join('')
        + '<button class="lpki-cancel" onclick="document.getElementById(\'lpki-modal\').remove()">Abbrechen</button></div>';
    document.body.appendChild(m);
}

function pickVariant(text) {
    if (_curEl) LPBuilder.updateElement(_curSi, _curCi, _curEi, { content: { text: text } });
    var m = document.getElementById('lpki-modal'); if (m) m.remove();
    Toast.success('Variante \u00fcbernommen!');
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
    var sev = { high: '🔴', medium: '🟡', low: '🟢' };
    var h = '<div class="lpki-score"><span style="font-size:48px;font-weight:800;color:' + c + '">' + (a.score || '–') + '</span><span style="font-size:13px;color:#9ca3af;margin-left:4px">/ 100</span></div>'
        + '<p class="lpki-summary">' + (a.summary || '') + '</p>';
    if (a.strengths && a.strengths.length) { h += '<div class="lpki-cat">St\u00e4rken</div>'; a.strengths.forEach(function(s) { h += '<div class="lpki-item lpki-good">\u2713 ' + s + '</div>'; }); }
    if (a.issues && a.issues.length) { h += '<div class="lpki-cat">Verbesserungen</div>'; a.issues.forEach(function(i) { h += '<div class="lpki-item lpki-issue"><span>' + (sev[i.severity] || '\u26aa') + '</span><div><strong>' + i.title + '</strong><p>' + i.fix + '</p></div></div>'; }); }
    if (a.missing_sections && a.missing_sections.length) { h += '<div class="lpki-cat">Fehlende Sections</div>'; a.missing_sections.forEach(function(s) { h += '<div class="lpki-item lpki-miss">+ ' + s + ' hinzuf\u00fcgen</div>'; }); }
    panel.querySelector('.lpki-analysis-body').innerHTML = h;
}

// ─── Feature 4: KI-Copilot ──────────────────────────────────────────────────
function injectCopilot() {
    if (document.getElementById('lpki-copilot')) return;
    var el = document.createElement('div'); el.id = 'lpki-copilot';
    el.innerHTML = '<button class="lpki-fab" onclick="LPKI.toggleCopilot()" title="KI-Copilot"><i class="fas fa-robot"></i></button>'
        + '<div id="lpki-cop-panel">'
        + '<div class="lpki-cop-head"><span><i class="fas fa-robot"></i> KI-Copilot</span><button onclick="LPKI.toggleCopilot()"><i class="fas fa-times"></i></button></div>'
        + '<div id="lpki-cop-msgs"></div>'
        + '<div class="lpki-cop-inp"><textarea id="lpki-cop-txt" placeholder="z.B. Mach die Headline kürzer..." rows="2" onkeydown="if(event.key===\'Enter\'&&!event.shiftKey){event.preventDefault();LPKI.sendCopilot();}"></textarea>'
        + '<button onclick="LPKI.sendCopilot()"><i class="fas fa-paper-plane"></i></button></div></div>';
    document.body.appendChild(el);
}

function toggleCopilot() {
    var p = document.getElementById('lpki-cop-panel'); if (p) p.classList.toggle('open');
}

async function sendCopilot() {
    var inp = document.getElementById('lpki-cop-txt'); if (!inp) return;
    var msg = inp.value.trim(); if (!msg) return; inp.value = '';
    addMsg('user', msg);
    var msgs = document.getElementById('lpki-cop-msgs');
    var ld = document.createElement('div'); ld.className = 'lpki-msg lpki-msg-ai lpki-msg-loading';
    ld.innerHTML = '<i class="fas fa-spinner fa-spin"></i>'; msgs.appendChild(ld); msgs.scrollTop = 9999;
    try {
        var r = await API.post('/admin/lp-builder/ki-copilot', { message: msg, pageData: LPBuilder.getData() });
        ld.remove(); addMsg('ai', r.reply || 'Keine Antwort');
    } catch(e) { ld.remove(); addMsg('ai', 'Fehler beim Anfragen'); }
}

function addMsg(role, text) {
    var msgs = document.getElementById('lpki-cop-msgs'); if (!msgs) return;
    var d = document.createElement('div'); d.className = 'lpki-msg lpki-msg-' + (role === 'user' ? 'user' : 'ai');
    d.textContent = text; msgs.appendChild(d); msgs.scrollTop = 9999;
}

// ─── CSS ────────────────────────────────────────────────────────────────────
function injectStyles() {
    if (document.getElementById('lpki-css')) return;
    var s = document.createElement('style'); s.id = 'lpki-css';
    s.textContent = '.b-ki-sec{background:linear-gradient(135deg,#8b5cf6,#6d28d9);color:#fff;border:none;border-radius:6px;padding:4px 8px;cursor:pointer;font-size:12px;transition:opacity .15s}.b-ki-sec:hover:not(:disabled){opacity:.82}.b-ki-sec:disabled{opacity:.5}'
        + '.lpki-text-bar{padding:10px 14px 8px;background:color-mix(in srgb,#8b5cf6 7%,transparent);border-bottom:1px solid color-mix(in srgb,#8b5cf6 18%,transparent)}'
        + '.lpki-label{font-size:11px;font-weight:600;color:#8b5cf6;margin-bottom:8px}.lpki-btns{display:flex;gap:6px}.lpki-btns button{flex:1;padding:6px 4px;border:1px solid var(--border,#e2e8f0);border-radius:8px;background:var(--bg-card,#fff);font-size:12px;cursor:pointer;transition:all .15s}.lpki-btns button:hover{border-color:#8b5cf6;color:#8b5cf6}.lpki-pri{background:linear-gradient(135deg,#8b5cf6,#6d28d9)!important;color:#fff!important;border-color:transparent!important}'
        + '.lpki-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9998}'
        + '.lpki-box{position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:var(--bg-card,#fff);border-radius:16px;padding:20px;z-index:9999;width:90%;max-width:420px;box-shadow:0 20px 60px rgba(0,0,0,.18)}'
        + '.lpki-box-title{font-weight:700;margin-bottom:14px;color:#8b5cf6;font-size:15px}.lpki-variant{display:block;width:100%;text-align:left;padding:10px 14px;margin-bottom:8px;border:1px solid var(--border,#e2e8f0);border-radius:10px;background:var(--bg-card,#fff);cursor:pointer;font-size:14px;line-height:1.5;transition:all .15s}.lpki-variant:hover{border-color:#8b5cf6;background:color-mix(in srgb,#8b5cf6 6%,transparent)}.lpki-cancel{width:100%;padding:8px;border:none;background:transparent;color:#9ca3af;cursor:pointer;font-size:13px}'
        + '#lpki-analysis-panel{position:fixed;right:0;top:0;bottom:0;width:320px;background:var(--bg-card,#fff);box-shadow:-4px 0 24px rgba(0,0,0,.12);z-index:900;transform:translateX(100%);transition:transform .3s;display:flex;flex-direction:column;border-left:1px solid var(--border,#e2e8f0)}'
        + '#lpki-analysis-panel.open{transform:none}.lpki-panel-head{display:flex;justify-content:space-between;align-items:center;padding:14px 16px;border-bottom:1px solid var(--border,#e2e8f0);font-weight:700;font-size:14px;flex-shrink:0}.lpki-analysis-body{flex:1;overflow-y:auto;padding:16px}'
        + '.lpki-score{display:flex;align-items:baseline;margin-bottom:10px}.lpki-summary{font-size:13px;color:#64748b;margin-bottom:14px;line-height:1.6}.lpki-cat{font-size:10px;font-weight:700;color:#9ca3af;letter-spacing:.06em;text-transform:uppercase;margin:12px 0 6px}.lpki-item{font-size:13px;padding:8px 10px;border-radius:8px;margin-bottom:5px;line-height:1.5}.lpki-good{background:#f0fdf4;color:#166534}.lpki-issue{background:#fff7ed;display:flex;gap:8px;align-items:flex-start}.lpki-issue p{font-size:12px;color:#92400e;margin-top:2px}.lpki-miss{background:#faf5ff;color:#6d28d9}.lpki-loading{text-align:center;padding:40px;color:#9ca3af;font-size:14px}.lpki-loading i{display:block;margin-bottom:10px;font-size:20px}'
        + '#lpki-copilot{position:fixed;bottom:24px;right:294px;z-index:800}'
        + '.lpki-fab{width:44px;height:44px;border-radius:50%;background:linear-gradient(135deg,#8b5cf6,#6d28d9);color:#fff;border:none;cursor:pointer;font-size:18px;box-shadow:0 4px 14px rgba(139,92,246,.4);transition:transform .15s}.lpki-fab:hover{transform:scale(1.08)}'
        + '#lpki-cop-panel{position:absolute;bottom:52px;right:0;width:290px;background:var(--bg-card,#fff);border-radius:14px;box-shadow:0 8px 32px rgba(0,0,0,.14);display:none;flex-direction:column;border:1px solid var(--border,#e2e8f0);overflow:hidden}'
        + '#lpki-cop-panel.open{display:flex}.lpki-cop-head{display:flex;justify-content:space-between;align-items:center;padding:11px 14px;border-bottom:1px solid var(--border,#e2e8f0);font-weight:700;font-size:13px;color:#8b5cf6}'
        + '#lpki-cop-msgs{flex:1;max-height:260px;overflow-y:auto;padding:10px;display:flex;flex-direction:column;gap:7px}'
        + '.lpki-msg{max-width:88%;padding:8px 11px;border-radius:12px;font-size:13px;line-height:1.5;white-space:pre-wrap;word-break:break-word}'
        + '.lpki-msg-user{background:linear-gradient(135deg,#8b5cf6,#6d28d9);color:#fff;align-self:flex-end;border-radius:12px 12px 4px 12px}'
        + '.lpki-msg-ai{background:var(--bg,#f8fafc);color:var(--text,#1f2937);align-self:flex-start;border-radius:12px 12px 12px 4px}'
        + '.lpki-msg-loading{background:var(--bg,#f8fafc);color:#9ca3af}'
        + '.lpki-cop-inp{display:flex;gap:6px;padding:8px 10px;border-top:1px solid var(--border,#e2e8f0)}'
        + '.lpki-cop-inp textarea{flex:1;border:1px solid var(--border,#e2e8f0);border-radius:8px;padding:6px 9px;font-size:13px;resize:none;font-family:inherit;background:var(--bg-input,#fff)}'
        + '.lpki-cop-inp button{background:linear-gradient(135deg,#8b5cf6,#6d28d9);color:#fff;border:none;border-radius:8px;padding:0 10px;cursor:pointer;font-size:14px}'
        + '@media(max-width:640px){#lpki-analysis-panel{width:100%;z-index:950}#lpki-copilot{bottom:72px;right:12px}#lpki-cop-panel{width:calc(100vw - 60px);right:0}}';
    document.head.appendChild(s);
}

window.LPKI = { toggleCopilot: toggleCopilot, sendCopilot: sendCopilot, improveText: improveText, pickVariant: pickVariant };
})();
