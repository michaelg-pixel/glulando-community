/**
 * glulando — SuperAdmin Integrations Market Tab v1.0
 * F\u00fcgt "Markt & Preise" Tab in /superadmin/integrations ein.
 * Zeigt DACH vs EN Tauglichkeit, DSGVO-Status, Preise, Marge.
 */

const MARKET_DATA = {
    gemini:    { de: 5, en: 5, dsgvo: false, region: 'US', tip: 'Preis-Tipp', note: 'Prim\u00e4r-Provider, extrem g\u00fcnstig' },
    deepseek:  { de: 3, en: 5, dsgvo: false, region: 'CN', tip: 'EN Preis-Tipp', note: 'Billigster Frontier, Deutsch okay' },
    openai:    { de: 5, en: 5, dsgvo: false, region: 'US', tip: '', note: 'Top-Qualit\u00e4t Deutsch + Englisch' },
    anthropic: { de: 5, en: 5, dsgvo: false, region: 'US', tip: '', note: 'Premium-Reasoning, teuer' },
    mistral:   { de: 4, en: 4, dsgvo: true,  region: 'EU', tip: 'DSGVO-Tipp', note: 'Server Paris, EU-konform' },
    groq:      { de: 3, en: 4, dsgvo: false, region: 'US', tip: 'Speed-King', note: 'Schnellste Inferenz, Open-Source' },
    openrouter:{ de: 4, en: 5, dsgvo: false, region: 'US', tip: '', note: '300+ Modelle, variabel' },
    together:  { de: 3, en: 4, dsgvo: false, region: 'US', tip: '', note: 'Hosted Open-Source (Llama, Qwen)' },
    elevenlabs:{ de: 5, en: 5, dsgvo: false, region: 'US', tip: '', note: 'Beste Voice-Qualit\u00e4t DE + EN' },
    cartesia:  { de: 3, en: 5, dsgvo: false, region: 'US', tip: '', note: 'Ultraschnelles TTS, Deutsch begrenzt' },
    openai_tts:{ de: 4, en: 5, dsgvo: false, region: 'US', tip: '', note: '6 Stimmen, solides Deutsch' },
    google_tts:{ de: 5, en: 5, dsgvo: false, region: 'US', tip: '', note: 'Beste DE-Stimmen (WaveNet)' },
    fal:       { de: 5, en: 5, dsgvo: false, region: 'US', tip: '', note: 'Bildgen sprachunabh\u00e4ngig' },
    stability: { de: 5, en: 5, dsgvo: false, region: 'UK', tip: '', note: 'Bildgen sprachunabh\u00e4ngig' },
    heygen:    { de: 4, en: 5, dsgvo: false, region: 'US', tip: '', note: 'Avatar-Videos, DE-Stimmen verf\u00fcgbar' },
    synthesia: { de: 5, en: 5, dsgvo: true,  region: 'EU', tip: '', note: 'EU-Firma (UK/DK), DE-Avatare' },
    did:       { de: 3, en: 5, dsgvo: false, region: 'IL', tip: '', note: 'Talking Photo, begrenzt Deutsch' },
    runway:    { de: 5, en: 5, dsgvo: false, region: 'US', tip: '', note: 'Video-Gen sprachunabh\u00e4ngig' },
    retell:    { de: 3, en: 5, dsgvo: false, region: 'US', tip: '', note: 'Telefonie prim\u00e4r EN' },
    qdrant:    { de: 5, en: 5, dsgvo: true,  region: 'DE', tip: '', note: 'Vektor-DB, Berlin, DSGVO' },
    bunny:     { de: 5, en: 5, dsgvo: true,  region: 'EU', tip: '', note: 'CDN/Video, EU-Rechenzentren' },
};

const COST_LABELS = {
    chat_flash: 'Flash', chat_flash_lite: 'Flash-Lite', chat_pro: 'Pro',
    chat_v3: 'V3.2', chat_v3_cached: 'V3.2 Cache',
    chat_4o: 'GPT-4o', chat_4o_mini: '4o-Mini',
    chat_sonnet: 'Sonnet 4', chat_haiku: 'Haiku 4.5',
    chat_large: 'Large', chat_small: 'Small',
    chat_llama70b: 'Llama 70B', chat_llama8b: 'Llama 8B',
    chat_llama4_scout: 'Llama 4 Scout',
    chat_qwen32b: 'Qwen 32B', chat_router: 'Best Price',
    tts_standard: 'TTS', tts_5min: '5 Min', tts_10min: '10 Min',
    image_gen: 'Bild', dalle3: 'DALL-E 3',
};

function stars(n) {
    return '<span style="color:#EF9F27;letter-spacing:-1px;">'
        + '\u2605'.repeat(n) + '</span>'
        + '<span style="color:var(--border);letter-spacing:-1px;">'
        + '\u2606'.repeat(5 - n) + '</span>';
}

function marginPct(costEur) {
    const credit = 0.09;
    if (!costEur || costEur <= 0) return '—';
    const avgTokens = 2;
    const cost = costEur * avgTokens;
    if (cost >= credit) return '<span style="color:var(--danger);">0%</span>';
    const m = Math.round(((credit - cost) / credit) * 100);
    const c = m >= 90 ? 'var(--success)' : m >= 60 ? 'var(--warning)' : 'var(--danger)';
    return `<span style="color:${c};font-weight:600;">${m}%</span>`;
}

async function renderMarketTab(area) {
    const [catData, costData] = await Promise.all([
        API.get('/admin/integrations/catalog'),
        API.get('/superadmin/provider-costs').catch(() => null),
    ]);
    const catalog = catData?.catalog || [];
    const costs = costData?.costs || costData || [];
    const costMap = {};
    (Array.isArray(costs) ? costs : []).forEach(c => {
        if (!costMap[c.provider]) costMap[c.provider] = [];
        costMap[c.provider].push(c);
    });

    const textProviders = catalog.filter(p => p.category === 'text');
    const voiceProviders = catalog.filter(p => p.category === 'voice');
    const otherProviders = catalog.filter(p =>
        p.category !== 'text' && p.category !== 'voice'
    );

    let filterRegion = '';

    area.innerHTML = `
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
        <button class="btn btn-sm mkt-filter active" data-f="">Alle</button>
        <button class="btn btn-sm mkt-filter" data-f="dach">🇩🇪 DACH</button>
        <button class="btn btn-sm mkt-filter" data-f="en">🇬🇧 Englisch</button>
        <button class="btn btn-sm mkt-filter" data-f="dsgvo">🔒 DSGVO</button>
    </div>
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Text/Chat</div>
            <div class="kpi-value">${textProviders.length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Voice/TTS</div>
            <div class="kpi-value">${voiceProviders.length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">DSGVO-konform</div>
            <div class="kpi-value" style="color:var(--success);">
                ${catalog.filter(p => MARKET_DATA[p.slug]?.dsgvo).length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">DACH-tauglich</div>
            <div class="kpi-value">
                ${catalog.filter(p => (MARKET_DATA[p.slug]?.de || 0) >= 4).length}</div></div>
    </div>
    <div id="mkt-list"></div>
    <div class="card mt-4" style="border-left:3px solid var(--primary);">
        <div class="card-body" style="padding:12px 16px;">
            <div class="text-sm">
                <strong>Legende:</strong>
                \u2605 = Sprachqualit\u00e4t (1-5) &nbsp;|&nbsp;
                <span style="background:#d4edda;color:#155724;padding:1px 6px;border-radius:4px;font-size:10px;">DACH</span> gutes Deutsch &nbsp;
                <span style="background:#cce5ff;color:#004085;padding:1px 6px;border-radius:4px;font-size:10px;">EN</span> Englisch &nbsp;
                <span style="background:#e8daef;color:#4a235a;padding:1px 6px;border-radius:4px;font-size:10px;">EU/DSGVO</span> EU-Server &nbsp;
                Marge = bei 1 Credit (\u20ac0,09)
            </div>
        </div>
    </div>`;

    area.querySelectorAll('.mkt-filter').forEach(btn => {
        btn.addEventListener('click', () => {
            area.querySelectorAll('.mkt-filter').forEach(b =>
                b.classList.remove('active'));
            btn.classList.add('active');
            filterRegion = btn.dataset.f;
            renderRows(catalog, costMap, filterRegion);
        });
    });
    renderRows(catalog, costMap, '');
}

function renderRows(catalog, costMap, filter) {
    const list = document.getElementById('mkt-list');
    if (!list) return;

    const groups = { text: [], voice: [], other: [] };
    catalog.forEach(p => {
        const m = MARKET_DATA[p.slug];
        if (!m) { groups.other.push(p); return; }
        if (filter === 'dach' && m.de < 4) return;
        if (filter === 'en' && m.en < 3) return;
        if (filter === 'dsgvo' && !m.dsgvo) return;
        if (p.category === 'text') groups.text.push(p);
        else if (p.category === 'voice') groups.voice.push(p);
        else groups.other.push(p);
    });

    const renderGroup = (title, items) => {
        if (!items.length) return '';
        return `<h3 style="font-size:14px;margin:16px 0 8px;">${title}</h3>` +
            items.map(p => renderProviderCard(p, costMap)).join('');
    };

    list.innerHTML =
        renderGroup('\uD83D\uDCAC Text / Chat KI', groups.text) +
        renderGroup('\uD83C\uDF99\uFE0F Voice / TTS', groups.voice) +
        renderGroup('\uD83D\uDD0C Weitere', groups.other);

    if (!list.innerHTML.trim()) {
        list.innerHTML = '<div class="text-center text-muted" style="padding:40px;">' +
            'Keine Provider f\u00fcr diesen Filter.</div>';
    }
}

function renderProviderCard(p, costMap) {
    const m = MARKET_DATA[p.slug] || { de: 3, en: 3, dsgvo: false, region: '?', tip: '', note: '' };
    const provCosts = costMap[p.slug] || [];
    const chatCost = provCosts.find(c =>
        c.action_key?.startsWith('chat_') && !c.action_key?.includes('cached')
    );

    const badges = [];
    if (m.de >= 4) badges.push('<span style="background:#d4edda;color:#155724;padding:1px 6px;border-radius:4px;font-size:10px;">DACH</span>');
    if (m.en >= 4) badges.push('<span style="background:#cce5ff;color:#004085;padding:1px 6px;border-radius:4px;font-size:10px;">EN</span>');
    if (m.dsgvo) badges.push('<span style="background:#e8daef;color:#4a235a;padding:1px 6px;border-radius:4px;font-size:10px;">EU/DSGVO</span>');
    if (m.tip) badges.push(`<span style="background:#d4edda;color:#155724;padding:1px 6px;border-radius:4px;font-size:10px;border:1px solid #28a745;">\u2B50 ${m.tip}</span>`);

    const costLines = provCosts.slice(0, 4).map(c => {
        const label = COST_LABELS[c.action_key] || c.action_key;
        const price = parseFloat(c.cost_eur);
        const unit = c.cost_unit === 'per_1k_tokens' ? '/1k tok'
            : c.cost_unit === 'per_image' ? '/Bild'
            : c.cost_unit === 'per_char' ? '/Zeichen'
            : c.cost_unit === 'per_minute' ? '/Min'
            : c.cost_unit === 'per_1k_chars' ? '/1k chars'
            : '/Aufruf';
        return `<div style="display:flex;justify-content:space-between;font-size:12px;padding:2px 0;">
            <span style="color:var(--text-muted);">${label}</span>
            <span style="font-weight:600;">\u20ac${price < 0.001 ? price.toFixed(6) : price < 1 ? price.toFixed(4) : price.toFixed(2)}${unit}</span>
        </div>`;
    }).join('');

    const borderColor = m.dsgvo ? '#7D3C98' : m.tip ? 'var(--success)' : 'var(--border)';

    return `<div class="card mb-3" style="border-left:3px solid ${borderColor};">
        <div class="card-body" style="padding:12px 16px;">
            <div class="int-card-row">
                <div class="int-card-info" style="flex:1;min-width:0;">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
                        <span style="font-size:22px;">${p.logo || '\uD83D\uDD0C'}</span>
                        <div style="font-weight:600;font-size:15px;">${H.esc(p.name)}</div>
                        <span style="font-size:11px;color:var(--text-muted);">${m.region}</span>
                    </div>
                    <div style="display:flex;gap:4px;flex-wrap:wrap;margin-bottom:6px;">
                        ${badges.join('')}
                    </div>
                    <div style="display:flex;gap:16px;flex-wrap:wrap;font-size:12px;margin-bottom:4px;">
                        <span>DE ${stars(m.de)}</span>
                        <span>EN ${stars(m.en)}</span>
                        ${chatCost ? `<span>Marge: ${marginPct(parseFloat(chatCost.cost_eur))}</span>` : ''}
                    </div>
                    <div class="text-xs text-muted">${m.note}</div>
                </div>
                <div style="min-width:140px;max-width:180px;flex-shrink:0;">
                    ${costLines || '<span class="text-xs text-muted">Keine Preisdaten</span>'}
                </div>
            </div>
        </div>
    </div>`;
}

(function patchMarketTab() {
    const _origPage = typeof PageAdminIntegrations === 'function'
        ? PageAdminIntegrations : null;
    const _origLoad = typeof loadIntTab === 'function'
        ? loadIntTab : null;
    if (!_origPage || !_origLoad) return;

    window.PageAdminIntegrations = async function(params, el) {
        await _origPage(params, el);
        const tabs = document.getElementById('int-tabs');
        if (!tabs) return;
        const exists = tabs.querySelector('[data-tab="market"]');
        if (!exists) {
            const btn = document.createElement('button');
            btn.className = 'tab';
            btn.dataset.tab = 'market';
            btn.textContent = '\uD83C\uDF0D Markt & Preise';
            tabs.appendChild(btn);
        }
    };

    window.loadIntTab = async function(tab) {
        if (tab === 'market') {
            const area = document.getElementById('int-tab-content');
            if (area) {
                area.innerHTML = '<div class="skeleton" style="height:300px"></div>';
                await renderMarketTab(area);
            }
            return;
        }
        return _origLoad(tab);
    };
})();
