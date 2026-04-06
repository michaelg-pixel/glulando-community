/**
 * glulando — Admin Bulk Community Enhance v1.6
 * v1.6: Fake-Member-Sektion entfernt (jetzt in community-autopost)
 * v1.5: Country-Param bei Nischen-Recherche mitsenden
 * Loads after: admin-bulk-community.js
 */
(function(){
'use strict';

var _enh = { nicheData:null };

var _origOpen = window.__ahcOpenBulk;
if(!_origOpen) return;

window.__ahcOpenBulk = function(){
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
    }, 250);
    setTimeout(function(){ clearInterval(tid); }, 300000);
}

function getSelectedCountry(){
    var sel = document.querySelector('.ahcb-country[style*="2px solid"]');
    return sel ? sel.dataset.code : null;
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
}

function showSkeleton(cnt){
    var c = document.getElementById('ahcbe-niche-results');
    if(!c) return;
    c.style.display = 'block';
    var num = Math.min(cnt || 5, 8), skels = '';
    for(var i = 0; i < num; i++){
        skels += '<div style="padding:10px;border-radius:8px;border:1px solid var(--border,#e2e8f0);animation:ahcbe-pulse 1.2s ease-in-out infinite">'
            + '<div style="height:13px;width:'+(50+Math.random()*30)+'%;background:var(--border,#e2e8f0);border-radius:4px;margin-bottom:6px"></div>'
            + '<div style="display:flex;gap:6px"><div style="flex:1;height:4px;background:var(--border,#e2e8f0);border-radius:2px"></div>'
            + '<div style="width:24px;height:10px;background:var(--border,#e2e8f0);border-radius:3px"></div></div></div>';
    }
    c.innerHTML = '<div style="font-weight:700;font-size:13px;margin-bottom:8px">\u23F3 KI analysiert M\u00e4rkte...</div>'
        + '<div style="display:flex;flex-direction:column;gap:4px">' + skels + '</div>'
        + '<style>@keyframes ahcbe-pulse{0%,100%{opacity:1}50%{opacity:.4}}</style>';
    var sc = c; setTimeout(function(){ sc.scrollIntoView({behavior:'smooth',block:'nearest'}); }, 100);
}

async function doNicheResearch(){
    var btn = document.getElementById('ahcbe-niche-btn');
    if(!btn || btn.disabled) return;
    var lang = document.querySelector('input[name="ahcb-lang"]:checked')?.value || 'de';
    var nicheVal = (document.getElementById('ahcb-niche')?.value || '').trim();
    var countVal = parseInt(document.getElementById('ahcb-range')?.value || '10');
    btn.disabled = true; btn.style.opacity = '0.6'; btn.innerHTML = '\u23F3 Wird geladen...';
    showSkeleton(countVal);
    try {
        var payload = {count: countVal, language: lang};
        if(nicheVal) payload.niche = nicheVal;
        if(lang === 'en'){ var cc = getSelectedCountry(); if(cc) payload.country = cc; }
        var r = await API.post('/admin/communities/niche-research', payload);
        _enh.nicheData = r?.niches || [];
        if(_enh.nicheData.length){
            renderNicheResults(_enh.nicheData, lang);
            Toast.success(_enh.nicheData.length + ' lukrative Nischen gefunden!');
        } else {
            var c = document.getElementById('ahcbe-niche-results');
            if(c){ c.style.display='block'; c.innerHTML='<div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">\u26A0\uFE0F Keine Nischen gefunden.</div>'; }
        }
    } catch(e) {
        Toast.error(e?.message || 'Recherche fehlgeschlagen');
        var c = document.getElementById('ahcbe-niche-results'); if(c) c.style.display='none';
    }
    btn.disabled = false; btn.style.opacity = '1'; btn.innerHTML = '\uD83D\uDD0D Nischen neu laden';
}

function renderNicheResults(niches){
    var c = document.getElementById('ahcbe-niche-results');
    if(!c || !niches.length) return;
    c.style.display = 'block';
    var trendIco = {growing:'\uD83D\uDCC8',stable:'\u2796',declining:'\uD83D\uDCC9'};
    var compCol = {low:'#22c55e',medium:'#f59e0b',high:'#ef4444'};
    c.innerHTML = '<div style="font-weight:700;font-size:13px;margin-bottom:8px">\uD83D\uDCB0 Top-Nischen \u2014 antippen</div>'
        + '<div style="max-height:320px;overflow-y:auto;-webkit-overflow-scrolling:touch;display:flex;flex-direction:column;gap:5px">'
        + niches.map(function(n,i){
            var score=n.profitability_score||0,barW=Math.max(10,score)+'%',barCol=score>=80?'#22c55e':'#f59e0b',comp=n.competition||'medium';
            return '<div class="ahcbe-niche" data-i="'+i+'" style="padding:10px 12px;border-radius:10px;border:1px solid var(--border,#e2e8f0);cursor:pointer;-webkit-tap-highlight-color:transparent">'
                + '<div style="display:flex;align-items:center;justify-content:space-between;gap:6px">'
                + '<div style="font-weight:600;font-size:13px;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+H.esc(n.niche)+'</div>'
                + '<span style="font-size:10px">'+(trendIco[n.demand_trend]||'')+'</span></div>'
                + '<div style="display:flex;align-items:center;gap:6px;margin-top:5px">'
                + '<div style="flex:1;height:5px;border-radius:3px;background:var(--border,#e2e8f0)"><div style="height:100%;width:'+barW+';border-radius:3px;background:'+barCol+'"></div></div>'
                + '<span style="font-size:11px;font-weight:700;color:'+barCol+'">'+score+'</span></div>'
                + '<div style="display:flex;align-items:center;gap:6px;margin-top:4px;flex-wrap:wrap">'
                + '<span style="font-size:10px;padding:2px 6px;border-radius:4px;background:'+compCol[comp]+'18;color:'+compCol[comp]+';font-weight:600">'+H.esc(comp)+'</span>'
                + '<span style="font-size:10px;color:var(--text-muted)">\u00D8 \u20AC'+(n.avg_price_eur||0)+'</span>'
                + (n.revenue_model?'<span style="font-size:9px;padding:1px 4px;border-radius:3px;background:#8b5cf618;color:#8b5cf6">'+H.esc(n.revenue_model)+'</span>':'')+'</div>'
                + '<div style="font-size:11px;color:var(--text-muted);margin-top:3px">'+H.esc(n.audience||'')+'</div>'
                + (n.quick_win?'<div style="font-size:10px;color:#22c55e;margin-top:2px">\u26A1 '+H.esc(n.quick_win)+'</div>':'')+'</div>';
        }).join('') + '</div>';
    c.querySelectorAll('.ahcbe-niche').forEach(function(el){
        el.addEventListener('click', function(){
            var n = niches[parseInt(el.dataset.i)]; if(!n) return;
            var inp = document.getElementById('ahcb-niche');
            if(inp){ inp.value = n.niche; inp.focus(); }
            c.querySelectorAll('.ahcbe-niche').forEach(function(r){ r.style.border='1px solid var(--border,#e2e8f0)'; r.style.background='transparent'; });
            el.style.border='2px solid #8b5cf6'; el.style.background='#8b5cf608';
            Toast.success('\u2705 "'+n.niche+'" \u00fcbernommen');
        });
    });
}

function injectStep3(){
    var btn = document.getElementById('ahcb-create');
    if(!btn || btn.parentElement.querySelector('.ahcbe-seo-badge')) return;
    document.querySelectorAll('.ahcb-row').forEach(function(row){
        var els = row.querySelectorAll('[style*="text-muted"]');
        var sub = els.length > 1 ? els[1] : els[0]; if(!sub) return;
        var slug = (sub.textContent||'').replace('.glulando.de','').trim();
        if(slug.length > 10 && slug.indexOf('-') > -1){
            var b = document.createElement('span'); b.className = 'ahcbe-seo-badge';
            b.style.cssText = 'font-size:8px;padding:1px 3px;border-radius:3px;background:#22c55e22;color:#22c55e;margin-left:3px;font-weight:600';
            b.textContent = 'SEO'; sub.appendChild(b);
        }
    });
}

})();
