/**
 * glulando — Admin Bulk Community Enhance v1.4
 * v1.4: Nur lukrative Nischen, Fake-Member-Slider (5-1000), passend zur Community
 * v1.3: Fix — Nische-Keyword + Slider-Count an API senden
 * Loads after: admin-bulk-community.js
 */
(function(){
'use strict';

var _enh = { seedFake:true, fakePer:50, nicheData:null, createdIds:[] };

var _origOpen = window.__ahcOpenBulk;
if(!_origOpen) return;

window.__ahcOpenBulk = function(){
    _enh.createdIds = [];
    _enh.nicheData = null;
    _origOpen();
    pollInject();
};

function pollInject(){
    if(!document.getElementById('ahcb-modal')) return;
    var tid = setInterval(function(){
        if(!document.getElementById('ahcb-modal')){ clearInterval(tid); return; }
        injectStep1();
        injectStep3();
        hookStep4();
    }, 250);
    setTimeout(function(){ clearInterval(tid); }, 300000);
}

function injectStep1(){
    var goBtn = document.getElementById('ahcb-go');
    if(!goBtn || document.getElementById('ahcbe-niche-btn')) return;

    var nb = document.createElement('button');
    nb.id = 'ahcbe-niche-btn';
    nb.className = 'btn btn-secondary';
    nb.style.cssText = 'width:100%;margin-bottom:8px;border:1.5px solid #8b5cf6;color:#8b5cf6;font-weight:600;min-height:44px;font-size:14px';
    nb.innerHTML = '\uD83D\uDD0D Lukrativste Nischen finden';
    goBtn.parentElement.insertBefore(nb, goBtn);
    nb.addEventListener('click', doNicheResearch);

    var rc = document.createElement('div');
    rc.id = 'ahcbe-niche-results';
    rc.style.cssText = 'display:none;margin-bottom:12px';
    goBtn.parentElement.insertBefore(rc, goBtn);

    /* Fake Member Slider */
    var fmWrap = document.createElement('div');
    fmWrap.id = 'ahcbe-fake-wrap';
    fmWrap.style.cssText = 'padding:10px 12px;border-radius:10px;border:1px solid var(--border,#e2e8f0);margin-bottom:12px';
    fmWrap.innerHTML = '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;margin-bottom:8px">'
        + '<input type="checkbox" id="ahcbe-fake"' + (_enh.seedFake ? ' checked' : '') + ' style="accent-color:#8b5cf6;width:16px;height:16px">'
        + '<div><span style="font-weight:600;font-size:13px">\uD83D\uDC65 Fake Members erstellen</span></div></label>'
        + '<div id="ahcbe-fake-slider-wrap">'
        + '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px">'
        + '<span style="font-size:12px;color:var(--text-muted)">Anzahl pro Community:</span>'
        + '<strong id="ahcbe-fake-lbl" style="font-size:13px;color:#8b5cf6">' + _enh.fakePer + '</strong></div>'
        + '<input type="range" id="ahcbe-fake-range" min="5" max="1000" step="5" value="' + _enh.fakePer + '" style="width:100%;accent-color:#8b5cf6">'
        + '<div style="display:flex;justify-content:space-between;font-size:10px;color:var(--text-muted)">'
        + '<span>5</span><span>250</span><span>500</span><span>750</span><span>1000</span></div>'
        + '</div>';
    var infoBox = goBtn.parentElement.querySelector('[style*="8b5cf608"]');
    if(infoBox) goBtn.parentElement.insertBefore(fmWrap, infoBox);
    else goBtn.parentElement.insertBefore(fmWrap, goBtn);

    document.getElementById('ahcbe-fake')?.addEventListener('change', function(e){
        _enh.seedFake = e.target.checked;
        var sw = document.getElementById('ahcbe-fake-slider-wrap');
        if(sw) sw.style.opacity = e.target.checked ? '1' : '0.4';
    });
    document.getElementById('ahcbe-fake-range')?.addEventListener('input', function(e){
        _enh.fakePer = parseInt(e.target.value);
        var lbl = document.getElementById('ahcbe-fake-lbl');
        if(lbl) lbl.textContent = _enh.fakePer;
    });

    if(_enh.nicheData && _enh.nicheData.length){
        var lang = document.querySelector('input[name="ahcb-lang"]:checked')?.value || 'de';
        renderNicheResults(_enh.nicheData, lang);
    }
}

function showSkeleton(cnt){
    var c = document.getElementById('ahcbe-niche-results');
    if(!c) return;
    c.style.display = 'block';
    var num = Math.min(cnt || 5, 8);
    var skels = '';
    for(var i = 0; i < num; i++){
        skels += '<div style="padding:10px;border-radius:8px;border:1px solid var(--border,#e2e8f0);animation:ahcbe-pulse 1.2s ease-in-out infinite">'
            + '<div style="height:13px;width:'+(50+Math.random()*30)+'%;background:var(--border,#e2e8f0);border-radius:4px;margin-bottom:6px"></div>'
            + '<div style="display:flex;gap:6px;align-items:center">'
            + '<div style="flex:1;height:4px;background:var(--border,#e2e8f0);border-radius:2px"></div>'
            + '<div style="width:24px;height:10px;background:var(--border,#e2e8f0);border-radius:3px"></div></div>'
            + '<div style="height:10px;width:'+(60+Math.random()*30)+'%;background:var(--border,#e2e8f0);border-radius:3px;margin-top:4px"></div></div>';
    }
    c.innerHTML = '<div style="font-weight:700;font-size:13px;margin-bottom:8px">\u23F3 KI analysiert M\u00e4rkte...</div>'
        + '<div style="display:flex;flex-direction:column;gap:4px">' + skels + '</div>'
        + '<style>@keyframes ahcbe-pulse{0%,100%{opacity:1}50%{opacity:.4}}</style>';
    scrollToResults();
}

function scrollToResults(){
    var c = document.getElementById('ahcbe-niche-results');
    if(!c) return;
    setTimeout(function(){ c.scrollIntoView({behavior:'smooth', block:'nearest'}); }, 100);
}

async function doNicheResearch(){
    var btn = document.getElementById('ahcbe-niche-btn');
    if(!btn || btn.disabled) return;
    var lang = document.querySelector('input[name="ahcb-lang"]:checked')?.value || 'de';
    var nicheVal = (document.getElementById('ahcb-niche')?.value || '').trim();
    var countVal = parseInt(document.getElementById('ahcb-range')?.value || '10');
    btn.disabled = true;
    btn.style.opacity = '0.6';
    btn.innerHTML = '\u23F3 Wird geladen...';
    showSkeleton(countVal);

    try {
        var payload = {count: countVal, language: lang};
        if(nicheVal) payload.niche = nicheVal;
        var r = await API.post('/admin/communities/niche-research', payload);
        _enh.nicheData = r?.niches || [];
        if(_enh.nicheData.length){
            renderNicheResults(_enh.nicheData, lang);
            Toast.success(_enh.nicheData.length + ' lukrative Nischen gefunden!');
        } else {
            var c = document.getElementById('ahcbe-niche-results');
            if(c){ c.style.display = 'block'; c.innerHTML = '<div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">\u26A0\uFE0F Keine Nischen gefunden.</div>'; }
        }
    } catch(e) {
        Toast.error(e?.message || 'Recherche fehlgeschlagen');
        var c = document.getElementById('ahcbe-niche-results');
        if(c) c.style.display = 'none';
    }
    btn.disabled = false;
    btn.style.opacity = '1';
    btn.innerHTML = '\uD83D\uDD0D Nischen neu laden';
}

function renderNicheResults(niches, lang){
    var c = document.getElementById('ahcbe-niche-results');
    if(!c || !niches.length) return;
    c.style.display = 'block';

    var trendIco = {growing:'\uD83D\uDCC8', stable:'\u2796', declining:'\uD83D\uDCC9'};
    var compCol = {low:'#22c55e', medium:'#f59e0b', high:'#ef4444'};

    c.innerHTML = '<div style="font-weight:700;font-size:13px;margin-bottom:8px">\uD83D\uDCB0 Top-Nischen \u2014 antippen zum \u00dcbernehmen</div>'
        + '<div style="max-height:320px;overflow-y:auto;-webkit-overflow-scrolling:touch;display:flex;flex-direction:column;gap:5px">'
        + niches.map(function(n, i){
            var score = n.profitability_score || 0;
            var barW = Math.max(10, score) + '%';
            var barCol = score >= 80 ? '#22c55e' : '#f59e0b';
            var comp = n.competition || 'medium';
            return '<div class="ahcbe-niche" data-i="'+i+'" style="padding:10px 12px;border-radius:10px;border:1px solid var(--border,#e2e8f0);cursor:pointer;transition:all .15s;-webkit-tap-highlight-color:transparent">'
                + '<div style="display:flex;align-items:center;justify-content:space-between;gap:6px">'
                + '<div style="font-weight:600;font-size:13px;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+ H.esc(n.niche) +'</div>'
                + '<div style="font-size:10px;color:var(--text-muted);flex-shrink:0">'+(trendIco[n.demand_trend]||'')+'</div></div>'
                + '<div style="display:flex;align-items:center;gap:6px;margin-top:5px">'
                + '<div style="flex:1;height:5px;border-radius:3px;background:var(--border,#e2e8f0)"><div style="height:100%;width:'+barW+';border-radius:3px;background:'+barCol+';transition:width .3s"></div></div>'
                + '<span style="font-size:11px;font-weight:700;color:'+barCol+';min-width:22px;text-align:right">'+score+'</span></div>'
                + '<div style="display:flex;align-items:center;gap:6px;margin-top:4px;flex-wrap:wrap">'
                + '<span style="font-size:10px;padding:2px 6px;border-radius:4px;background:'+compCol[comp]+'18;color:'+compCol[comp]+';font-weight:600">'+H.esc(comp)+'</span>'
                + '<span style="font-size:10px;color:var(--text-muted)">\u00D8 \u20AC'+(n.avg_price_eur||0)+'</span>'
                + (n.revenue_model?'<span style="font-size:9px;padding:1px 4px;border-radius:3px;background:#8b5cf618;color:#8b5cf6">'+H.esc(n.revenue_model)+'</span>':'')
                + '</div>'
                + '<div style="font-size:11px;color:var(--text-muted);margin-top:3px;line-height:1.3">'+H.esc(n.audience||'')+'</div>'
                + (n.quick_win?'<div style="font-size:10px;color:#22c55e;margin-top:2px">\u26A1 '+H.esc(n.quick_win)+'</div>':'')
                + '</div>';
        }).join('') + '</div>';

    c.querySelectorAll('.ahcbe-niche').forEach(function(el){
        el.addEventListener('click', function(){
            var i = parseInt(el.dataset.i);
            var n = niches[i]; if(!n) return;
            var inp = document.getElementById('ahcb-niche');
            if(inp){ inp.value = n.niche; inp.focus(); }
            c.querySelectorAll('.ahcbe-niche').forEach(function(r){
                r.style.border = '1px solid var(--border,#e2e8f0)';
                r.style.background = 'transparent';
            });
            el.style.border = '2px solid #8b5cf6';
            el.style.background = '#8b5cf608';
            Toast.success('\u2705 "' + n.niche + '" \u00fcbernommen');
        });
    });
    scrollToResults();
}

function injectStep3(){
    var createBtn = document.getElementById('ahcb-create');
    if(!createBtn || createBtn.parentElement.querySelector('.ahcbe-seo-badge')) return;
    document.querySelectorAll('.ahcb-row').forEach(function(row){
        var els = row.querySelectorAll('[style*="text-muted"]');
        var subdomainEl = els.length > 1 ? els[1] : els[0];
        if(!subdomainEl) return;
        var slug = (subdomainEl.textContent||'').replace('.glulando.de','').trim();
        if(slug.length > 10 && slug.indexOf('-') > -1){
            var badge = document.createElement('span');
            badge.className = 'ahcbe-seo-badge';
            badge.style.cssText = 'font-size:8px;padding:1px 3px;border-radius:3px;background:#22c55e22;color:#22c55e;margin-left:3px;font-weight:600';
            badge.textContent = 'SEO';
            subdomainEl.appendChild(badge);
        }
    });
}

var _s4Done = false;
function hookStep4(){
    var doneBtn = document.getElementById('ahcb-done');
    if(!doneBtn || _s4Done) return;
    if(!_enh.seedFake || !_enh.createdIds.length) return;
    _s4Done = true;
    triggerFakeMemberSeed();
}

async function triggerFakeMemberSeed(){
    if(!_enh.createdIds.length) return;
    var lang = 'de';
    try { lang = document.querySelector('input[name="ahcb-lang"]:checked')?.value || 'de'; } catch(e){}
    var doneBtn = document.getElementById('ahcb-done');
    if(!doneBtn) return;
    var el = document.createElement('div');
    el.id = 'ahcbe-seed-status';
    el.style.cssText = 'padding:8px 10px;border-radius:8px;background:#eff6ff;border:1px solid #bfdbfe;font-size:12px;color:#1e40af;margin-bottom:10px;text-align:center';
    el.textContent = '\uD83D\uDC65 ' + _enh.fakePer + ' Fake Members werden erstellt...';
    doneBtn.parentElement.insertBefore(el, doneBtn);
    try {
        var r = await API.post('/admin/communities/seed-fake-members', {
            webapp_ids: _enh.createdIds, language: lang, count_per_community: _enh.fakePer
        });
        el.style.background = '#f0fdf4'; el.style.borderColor = '#bbf7d0'; el.style.color = '#15803d';
        el.innerHTML = '\u2705 <strong>'+(r?.total_fake_members||0)+' Fake Members</strong> erstellt';
    } catch(e) {
        el.style.background = '#fef2f2'; el.style.borderColor = '#fecaca'; el.style.color = '#b91c1c';
        el.textContent = '\u26A0\uFE0F Fake Members fehlgeschlagen';
    }
}

var _origPost = window.API?.post;
if(_origPost){
    window.API.post = async function(url){
        var result = await _origPost.apply(this, arguments);
        if(url === '/admin/communities/bulk-create' && result?.results){
            _enh.createdIds = result.results.map(function(r){ return r.webapp_id; }).filter(Boolean);
        }
        return result;
    };
}

})();
