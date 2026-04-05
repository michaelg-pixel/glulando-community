/**
 * glulando — Admin Bulk Community Enhance v1.1
 * v1.1: Fix — DOM-basierte Injection statt Boolean-Flags (re-render safe)
 * Patch: Nischen-Recherche + Auto Fake-Member-Seed
 * Loads after: admin-bulk-community.js
 */
(function(){
'use strict';

var _enh = { seedFake:true, fakePer:5, nicheData:null, createdIds:[] };

var _origOpen = window.__ahcOpenBulk;
if(!_origOpen) return;

window.__ahcOpenBulk = function(){
    _enh.createdIds = [];
    _enh.nicheData = null;
    _origOpen();
    pollInject();
};

function pollInject(){
    var modal = document.getElementById('ahcb-modal');
    if(!modal) return;
    var tid = setInterval(function(){
        if(!document.getElementById('ahcb-modal')){ clearInterval(tid); return; }
        injectStep1();
        injectStep3();
        hookStep4();
    }, 250);
    setTimeout(function(){ clearInterval(tid); }, 300000);
}

/* --- STEP 1: Nische finden + Fake Member Toggle --- */
function injectStep1(){
    var goBtn = document.getElementById('ahcb-go');
    if(!goBtn) return;
    // DOM-Check statt Boolean — re-render safe
    if(document.getElementById('ahcbe-niche-btn')) return;

    // Nische-finden Button
    var nb = document.createElement('button');
    nb.id = 'ahcbe-niche-btn';
    nb.className = 'btn btn-secondary';
    nb.style.cssText = 'width:100%;margin-bottom:8px;border:1.5px solid #8b5cf6;color:#8b5cf6;font-weight:600';
    nb.innerHTML = '\uD83D\uDD0D Lukrativste Nischen finden lassen';
    goBtn.parentElement.insertBefore(nb, goBtn);
    nb.addEventListener('click', doNicheResearch);

    // Ergebnis-Container
    var rc = document.createElement('div');
    rc.id = 'ahcbe-niche-results';
    rc.style.cssText = 'display:none;margin-bottom:12px';
    goBtn.parentElement.insertBefore(rc, goBtn);

    // Fake Member Toggle
    var fmWrap = document.createElement('label');
    fmWrap.id = 'ahcbe-fake-wrap';
    fmWrap.style.cssText = 'display:flex;align-items:center;gap:8px;padding:10px 12px;border-radius:10px;border:1px solid var(--border,#e2e8f0);cursor:pointer;margin-bottom:12px';
    fmWrap.innerHTML = '<input type="checkbox" id="ahcbe-fake"' + (_enh.seedFake ? ' checked' : '') + ' style="accent-color:#8b5cf6;width:16px;height:16px">'
        + '<div><span style="font-weight:600;font-size:13px">\uD83D\uDC65 Fake Members automatisch erstellen</span>'
        + '<div style="font-size:11px;color:var(--text-muted)">5 realistische Members pro Community (Wave-Onboarding, 0 Credits)</div></div>';
    var infoBox = goBtn.parentElement.querySelector('[style*="8b5cf608"]');
    if(infoBox) goBtn.parentElement.insertBefore(fmWrap, infoBox);
    else goBtn.parentElement.insertBefore(fmWrap, goBtn);

    fmWrap.querySelector('#ahcbe-fake').addEventListener('change', function(e){
        _enh.seedFake = e.target.checked;
    });

    // Restore niche results if we had them (re-render case)
    if(_enh.nicheData && _enh.nicheData.length){
        var lang = document.querySelector('input[name="ahcb-lang"]:checked')?.value || 'de';
        renderNicheResults(_enh.nicheData, lang);
    }
}

async function doNicheResearch(){
    var btn = document.getElementById('ahcbe-niche-btn');
    if(!btn) return;
    var lang = document.querySelector('input[name="ahcb-lang"]:checked')?.value || 'de';
    btn.disabled = true;
    btn.innerHTML = '\u23F3 KI analysiert M\u00e4rkte...';

    try {
        var r = await API.post('/admin/communities/niche-research', { count:8, language:lang });
        _enh.nicheData = r?.niches || [];
        renderNicheResults(_enh.nicheData, lang);
    } catch(e) {
        Toast.error(e?.message || 'Recherche fehlgeschlagen');
    }
    btn.disabled = false;
    btn.innerHTML = '\uD83D\uDD0D Lukrativste Nischen finden lassen';
}

function renderNicheResults(niches, lang){
    var c = document.getElementById('ahcbe-niche-results');
    if(!c || !niches.length) return;
    c.style.display = 'block';

    var trendIcon = {growing:'\uD83D\uDCC8', stable:'\u2796', declining:'\uD83D\uDCC9'};
    var compColor = {low:'#22c55e', medium:'#f59e0b', high:'#ef4444'};

    c.innerHTML = '<div style="font-weight:700;font-size:13px;margin-bottom:8px">\uD83C\uDFAF Top Nischen (nach Profitabilit\u00e4t)</div>'
        + '<div style="max-height:220px;overflow-y:auto;display:flex;flex-direction:column;gap:4px">'
        + niches.map(function(n, i){
            var score = n.profitability_score || 0;
            var barW = Math.max(10, score) + '%';
            var barCol = score >= 80 ? '#22c55e' : score >= 60 ? '#f59e0b' : '#ef4444';
            return '<div class="ahcbe-niche" data-i="'+i+'" style="padding:8px 10px;border-radius:8px;border:1px solid var(--border,#e2e8f0);cursor:pointer;transition:all .15s">'
                + '<div style="display:flex;align-items:center;justify-content:space-between">'
                + '<div style="font-weight:600;font-size:12px">'+ H.esc(n.niche) +'</div>'
                + '<div style="font-size:10px;color:var(--text-muted)">'+(trendIcon[n.demand_trend]||'')+' '+ H.esc(n.demand_trend||'') +'</div></div>'
                + '<div style="display:flex;align-items:center;gap:6px;margin-top:4px">'
                + '<div style="flex:1;height:4px;border-radius:2px;background:var(--border,#e2e8f0)"><div style="height:100%;width:'+barW+';border-radius:2px;background:'+barCol+'"></div></div>'
                + '<span style="font-size:10px;font-weight:700;color:'+barCol+'">'+score+'</span>'
                + '<span style="font-size:9px;padding:1px 4px;border-radius:4px;background:'+compColor[n.competition||'medium']+'22;color:'+compColor[n.competition||'medium']+'">'+H.esc(n.competition||'?')+'</span>'
                + '<span style="font-size:10px;color:var(--text-muted)">\u00D8 \u20AC'+(n.avg_price_eur||0)+'</span>'
                + '</div>'
                + '<div style="font-size:10px;color:var(--text-muted);margin-top:2px">'+H.esc(n.audience||'')+'</div>'
                + '</div>';
        }).join('') + '</div>';

    c.querySelectorAll('.ahcbe-niche').forEach(function(el){
        el.addEventListener('click', function(){
            var i = parseInt(el.dataset.i);
            var n = niches[i]; if(!n) return;
            var inp = document.getElementById('ahcb-niche');
            if(inp) inp.value = n.niche;
            c.querySelectorAll('.ahcbe-niche').forEach(function(r){
                r.style.border = '1px solid var(--border,#e2e8f0)';
                r.style.background = 'transparent';
            });
            el.style.border = '2px solid #8b5cf6';
            el.style.background = '#8b5cf608';
        });
    });
}

/* --- STEP 3: SEO-Subdomain Badges --- */
function injectStep3(){
    var createBtn = document.getElementById('ahcb-create');
    if(!createBtn) return;
    // DOM-Check: badges already added?
    if(createBtn.parentElement.querySelector('.ahcbe-seo-badge')) return;

    var rows = document.querySelectorAll('.ahcb-row');
    rows.forEach(function(row){
        var els = row.querySelectorAll('[style*="text-muted"]');
        var subdomainEl = els.length > 1 ? els[1] : els[0];
        if(!subdomainEl) return;
        var txt = subdomainEl.textContent || '';
        var slug = txt.replace('.glulando.de','').trim();
        if(slug.length > 10 && slug.indexOf('-') > -1){
            var badge = document.createElement('span');
            badge.className = 'ahcbe-seo-badge';
            badge.style.cssText = 'font-size:8px;padding:1px 3px;border-radius:3px;background:#22c55e22;color:#22c55e;margin-left:3px;font-weight:600';
            badge.textContent = 'SEO';
            subdomainEl.appendChild(badge);
        }
    });
}

/* --- STEP 4: Auto Fake-Member Seed --- */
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
    var statusEl = document.createElement('div');
    statusEl.id = 'ahcbe-seed-status';
    statusEl.style.cssText = 'padding:8px 10px;border-radius:8px;background:#eff6ff;border:1px solid #bfdbfe;font-size:12px;color:#1e40af;margin-bottom:10px;text-align:center';
    statusEl.textContent = '\uD83D\uDC65 Fake Members werden erstellt...';
    doneBtn.parentElement.insertBefore(statusEl, doneBtn);

    try {
        var r = await API.post('/admin/communities/seed-fake-members', {
            webapp_ids: _enh.createdIds,
            niche: 'General',
            language: lang,
            count_per_community: _enh.fakePer
        });
        var total = r?.total_fake_members || 0;
        statusEl.style.background = '#f0fdf4';
        statusEl.style.borderColor = '#bbf7d0';
        statusEl.style.color = '#15803d';
        statusEl.innerHTML = '\u2705 <strong>'+total+' Fake Members</strong> erstellt (Wave-Onboarding aktiv)';
    } catch(e) {
        statusEl.style.background = '#fef2f2';
        statusEl.style.borderColor = '#fecaca';
        statusEl.style.color = '#b91c1c';
        statusEl.textContent = '\u26A0\uFE0F Fake Members konnten nicht erstellt werden';
    }
}

/* --- Hook API.post to capture created webapp_ids --- */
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
