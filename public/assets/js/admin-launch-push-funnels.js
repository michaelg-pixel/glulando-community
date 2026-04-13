/**
 * glulando — Admin Launch Push-Funnel Builder v1.1
 * v1.1: FIX Router.routes lookup (was Router._routes which doesn't exist)
 * Zweiter Tab auf /admin/launch-content
 * KI generiert Push-Serien im Frank Kern Stil
 */
(function () {
'use strict';

const FUNNEL_TYPES = [
    { value: 'product_launch', label: '\uD83D\uDE80 Product Launch',    desc: '7 Messages \u00b7 Pre-Launch bis Close' },
    { value: 'webinar',        label: '\uD83C\uDFA5 Webinar-Promo',     desc: '5 Messages \u00b7 Registrierung \u2192 Follow-Up' },
    { value: 'challenge',      label: '\uD83D\uDCAA 5-Tage Challenge',   desc: '5 Messages \u00b7 T\u00e4glich ein Hook' },
    { value: 'flash_sale',     label: '\u26A1 Flash Sale',         desc: '4 Messages \u00b7 24h Countdown' },
    { value: 'nurture',        label: '\uD83C\uDF31 Evergreen Nurture',  desc: '7 Messages \u00b7 Story-basierte Serie' },
];

const DAY_LABELS = ['Sofort', 'Tag 1', 'Tag 2', 'Tag 3', 'Tag 4', 'Tag 5', 'Tag 6', 'Tag 7', 'Tag 8', 'Tag 9', 'Tag 10', 'Tag 11', 'Tag 12', 'Tag 13', 'Tag 14'];

// ─── Patch: Tab-Leiste in den Launch-Content einh\u00e4ngen ──────────────────────
let _origPage = null;
let _tabPatchApplied = false;

function patchLaunchPage() {
    if (_tabPatchApplied) return;
    _tabPatchApplied = true;
    if (typeof Router === 'undefined') return;

    // FIX v1.1: Router.routes is an object keyed by path, not an array
    var existing = Router.routes['/admin/launch-content'];
    if (existing) _origPage = existing.handler;

    Router.add('/admin/launch-content', async function(params, el) {
        // Tab-Wrapper rendern
        el.innerHTML = `
        <style>
        .lc-tabs{display:flex;gap:4px;border-bottom:2px solid var(--border);margin-bottom:20px;}
        .lc-tab{padding:9px 18px;font-size:14px;font-weight:600;border:none;background:none;
            cursor:pointer;color:var(--text-muted);border-bottom:2px solid transparent;margin-bottom:-2px;transition:all .2s;}
        .lc-tab.active{color:var(--primary);border-bottom-color:var(--primary);}
        </style>
        <div class="lc-tabs">
            <button class="lc-tab active" data-tab="0">\uD83D\uDCCB Launch-Drafts</button>
            <button class="lc-tab" data-tab="1">\u26A1 Push-Serien Builder</button>
        </div>
        <div id="lc-tab-0"></div>
        <div id="lc-tab-1" style="display:none"></div>`;

        // Tab-0: urspr\u00fcngliche Launch-Content Seite
        var tab0 = el.querySelector('#lc-tab-0');
        if (_origPage) await _origPage(params, tab0);

        // Tab-1: Push-Funnel Builder laden
        await renderFunnelBuilder(el.querySelector('#lc-tab-1'));

        el.querySelectorAll('.lc-tab').forEach(function(btn) {
            btn.addEventListener('click', function() {
                el.querySelectorAll('.lc-tab').forEach(function(b) { b.classList.remove('active'); });
                btn.classList.add('active');
                el.querySelector('#lc-tab-0').style.display = btn.dataset.tab === '0' ? '' : 'none';
                el.querySelector('#lc-tab-1').style.display = btn.dataset.tab === '1' ? '' : 'none';
            });
        });
    }, { auth: true, admin: true });
}

// ─── Push-Funnel Builder ─────────────────────────────────────────────────────
async function renderFunnelBuilder(el) {
    el.innerHTML = `
    <style>
    .pf-card{background:var(--bg-secondary);border:1px solid var(--border);border-radius:14px;padding:20px;margin-bottom:16px;}
    .pf-title{font-size:17px;font-weight:700;margin-bottom:4px;}
    .pf-sub{font-size:13px;color:var(--text-muted);margin-bottom:16px;}
    .pf-types{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:8px;margin-bottom:16px;}
    .pf-type{border:2px solid var(--border);border-radius:10px;padding:10px 12px;cursor:pointer;transition:all .2s;background:var(--bg);}
    .pf-type:hover{border-color:var(--primary);}
    .pf-type.selected{border-color:var(--primary);background:color-mix(in srgb,var(--primary) 10%,transparent);}
    .pf-type-label{font-size:13px;font-weight:700;}
    .pf-type-desc{font-size:11px;color:var(--text-muted);margin-top:2px;}
    .pf-field{margin-bottom:12px;}
    .pf-field label{display:block;font-size:12px;font-weight:600;color:var(--text-muted);margin-bottom:4px;}
    .pf-field input{width:100%;padding:9px 12px;border:1px solid var(--border);border-radius:8px;
        font-size:14px;background:var(--bg);color:var(--text-primary);box-sizing:border-box;}
    .pf-msg{border:1px solid var(--border);border-radius:10px;padding:12px 14px;margin-bottom:8px;background:var(--bg);}
    .pf-msg-head{display:flex;align-items:center;gap:8px;margin-bottom:8px;}
    .pf-msg-day{background:var(--primary);color:#fff;font-size:11px;font-weight:700;
        padding:2px 8px;border-radius:6px;white-space:nowrap;}
    .pf-msg-hour{font-size:11px;color:var(--text-muted);}
    .pf-msg input{width:100%;padding:7px 10px;border:1px solid var(--border);border-radius:7px;
        font-size:13px;background:var(--bg-secondary);color:var(--text-primary);margin-bottom:6px;box-sizing:border-box;}
    .pf-msg input:last-child{margin-bottom:0;}
    .pf-msg-cta{font-size:11px;font-weight:700;color:var(--primary);}
    .pf-saved{border-left:3px solid var(--primary);padding:12px 14px;margin-bottom:8px;
        background:var(--bg-secondary);border-radius:0 10px 10px 0;}
    .pf-saved-name{font-weight:700;font-size:14px;}
    .pf-saved-meta{font-size:12px;color:var(--text-muted);margin-top:2px;}
    @media(max-width:600px){.pf-types{grid-template-columns:1fr 1fr;}.pf-field input{font-size:16px;}}
    </style>

    <div class="pf-card">
        <div class="pf-title">\u26A1 Push-Serien Generator</div>
        <div class="pf-sub">Frank Kern Stil \u00b7 KI erstellt eine komplette Sequenz auf Knopfdruck</div>

        <div class="pf-field" style="margin-bottom:16px;">
            <label>FUNNEL-TYP</label>
            <div class="pf-types" id="pf-types">
            ${FUNNEL_TYPES.map(t => `
                <div class="pf-type${t.value === 'product_launch' ? ' selected' : ''}" data-type="${t.value}">
                    <div class="pf-type-label">${t.label}</div>
                    <div class="pf-type-desc">${t.desc}</div>
                </div>`).join('')}
            </div>
        </div>

        <div class="pf-field">
            <label>PRODUKT / THEMA</label>
            <input id="pf-product" placeholder='z.B. "Glulando Lifetime Deal"' />
        </div>
        <div class="pf-field">
            <label>HAUPTBENEFIT</label>
            <input id="pf-benefit" placeholder='z.B. "Einmalig zahlen, lebenslang nutzen"' />
        </div>
        <div class="pf-field">
            <label>CTA-URL</label>
            <input id="pf-cta" placeholder="https://..." type="url" />
        </div>

        <button class="btn btn-primary" id="pf-generate" style="width:100%;margin-top:4px;">
            \uD83E\uDD16 KI-Sequenz generieren
        </button>
    </div>

    <div id="pf-result" style="display:none;" class="pf-card">
        <div class="pf-title" style="margin-bottom:12px;">\u270F\uFE0F Vorschau &amp; Bearbeiten</div>
        <div id="pf-messages"></div>
        <div class="pf-field" style="margin-top:12px;">
            <label>SERIE BENENNEN</label>
            <input id="pf-name" placeholder="z.B. Launch Juni 2026" />
        </div>
        <div style="display:flex;gap:8px;margin-top:8px;">
            <button class="btn btn-primary" id="pf-save" style="flex:1;">\uD83D\uDCBE Funnel speichern</button>
            <button class="btn btn-secondary" id="pf-regen" style="flex:1;">\uD83D\uDD04 Neu generieren</button>
        </div>
    </div>

    <div id="pf-saved-wrap"></div>`;

    // Type-Auswahl
    var selectedType = 'product_launch';
    el.querySelector('#pf-types').addEventListener('click', function(e) {
        var t = e.target.closest('.pf-type');
        if (!t) return;
        el.querySelectorAll('.pf-type').forEach(function(x) { x.classList.remove('selected'); });
        t.classList.add('selected');
        selectedType = t.dataset.type;
    });

    // Generieren
    el.querySelector('#pf-generate').addEventListener('click', function() { generateSeries(el, selectedType); });
    el.querySelector('#pf-regen')?.addEventListener('click', function() { generateSeries(el, selectedType); });

    // Speichern
    el.querySelector('#pf-save').addEventListener('click', function() { saveSeries(el, selectedType); });

    // Gespeicherte Serien laden
    await loadSavedSeries(el);
}

async function generateSeries(el, type) {
    var product = el.querySelector('#pf-product').value.trim();
    if (!product) { Toast.error('Bitte Produkt/Thema eingeben!'); return; }

    var btn = el.querySelector('#pf-generate');
    btn.disabled = true;
    btn.textContent = '\u23F3 KI generiert...';

    var r = await API.post('/admin/push/funnel/generate', {
        type: type,
        product: product,
        benefit: el.querySelector('#pf-benefit').value.trim(),
        cta_url: el.querySelector('#pf-cta').value.trim(),
    });

    btn.disabled = false;
    btn.textContent = '\uD83E\uDD16 KI-Sequenz generieren';

    var msgs = r?.messages || r?.data?.messages || [];
    if (!msgs.length) { Toast.error('KI hat nichts generiert \u2014 API-Key pr\u00fcfen!'); return; }

    var wrap = el.querySelector('#pf-messages');
    wrap.innerHTML = msgs.map(function(m, i) { return `
        <div class="pf-msg" data-idx="${i}">
            <div class="pf-msg-head">
                <span class="pf-msg-day">${DAY_LABELS[m.day] ?? 'Tag ' + m.day}</span>
                <span class="pf-msg-hour">\u23F0 ${m.hour ?? 10}:00 Uhr</span>
            </div>
            <input class="pf-msg-title" value="${H.esc(m.title || '')}" placeholder="Push-Titel (max 50 Zeichen)" maxlength="60" />
            <input class="pf-msg-body" value="${H.esc(m.body || '')}" placeholder="Push-Body (max 100 Zeichen)" maxlength="120" />
            <div class="pf-msg-cta">\u2192 ${H.esc(m.cta_label || 'Jetzt ansehen')}</div>
        </div>`; }).join('');

    el.querySelector('#pf-result').style.display = '';
    el.querySelector('#pf-name').value = product + ' Serie';
    Toast.success(msgs.length + ' Messages generiert! \u2713');
}

async function saveSeries(el, type) {
    var msgs = [];
    el.querySelectorAll('#pf-messages .pf-msg').forEach(function(card, i) {
        var dayEl = card.querySelector('.pf-msg-day');
        var day = parseInt(dayEl?.textContent?.replace(/\D/g, '') ?? i);
        msgs.push({
            day: day,
            hour: 10,
            title:     card.querySelector('.pf-msg-title').value,
            body:      card.querySelector('.pf-msg-body').value,
            cta_label: card.querySelector('.pf-msg-cta')?.textContent?.replace('\u2192 ', '') || 'Jetzt',
        });
    });

    if (!msgs.length) { Toast.error('Keine Messages vorhanden.'); return; }

    var btn = el.querySelector('#pf-save');
    btn.disabled = true;
    var r = await API.post('/admin/push/funnel/series', {
        name:     el.querySelector('#pf-name').value || 'Push-Funnel',
        type: type,
        cta_url:  el.querySelector('#pf-cta').value,
        messages: msgs,
    });
    btn.disabled = false;
    if (r) {
        Toast.success('Funnel gespeichert!');
        el.querySelector('#pf-result').style.display = 'none';
        await loadSavedSeries(el);
    }
}

async function loadSavedSeries(el) {
    var r = await API.get('/admin/push/funnel/series');
    var series = r?.series || r?.data?.series || [];
    var wrap = el.querySelector('#pf-saved-wrap');
    if (!series.length) { wrap.innerHTML = ''; return; }
    var typeIcon = { product_launch:'\uD83D\uDE80', webinar:'\uD83C\uDFA5', challenge:'\uD83D\uDCAA', flash_sale:'\u26A1', nurture:'\uD83C\uDF31' };
    wrap.innerHTML = `
        <div style="font-size:13px;font-weight:700;color:var(--text-muted);margin:8px 0 10px;">
            GESPEICHERTE SERIEN (${series.length})
        </div>
        ${series.map(function(s) { return `
        <div class="pf-saved">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;">
                <div>
                    <div class="pf-saved-name">${typeIcon[s.type] ?? '\uD83D\uDCCB'} ${H.esc(s.name)}</div>
                    <div class="pf-saved-meta">${s.messages?.length ?? 0} Messages \u00b7 ${s.created_at?.split(' ')[0] ?? ''}</div>
                </div>
                <button class="btn btn-ghost btn-sm pf-del" data-id="${s.id}" style="color:var(--error);font-size:12px;">\uD83D\uDDD1</button>
            </div>
        </div>`; }).join('')}`;

    wrap.querySelectorAll('.pf-del').forEach(function(btn) {
        btn.addEventListener('click', async function() {
            if (!confirm('Funnel l\u00f6schen?')) return;
            btn.disabled = true;
            await API.del('/admin/push/funnel/series/' + btn.dataset.id);
            await loadSavedSeries(el);
        });
    });
}

// ─── Init ────────────────────────────────────────────────────────────────────
function init() {
    if (typeof Router === 'undefined' || typeof API === 'undefined') {
        setTimeout(init, 300); return;
    }
    patchLaunchPage();
}
init();

})();
