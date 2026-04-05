/**
 * glulando — Admin Bulk Community Enhance v1.0
 * Patch: Nischen-Recherche + Auto Fake-Member-Seed
 * Loads after: admin-bulk-community.js
 */
(function(){
'use strict';

var _enh = { seedFake:true, fakePer:5, nicheData:null, createdIds:[] };
var _injected = {};

// Wrap original open function
var _origOpen = window.__ahcOpenBulk;
if(!_origOpen) return;

window.__ahcOpenBulk = function(){
    _enh.createdIds = [];
    _enh.nicheData = null;
    _injected = {};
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
    }, 200);
    // Auto-clear after 5min
    setTimeout(function(){ clearInterval(tid); }, 300000);
}

/* ─── STEP 1: Nische finden + Fake Member Toggle ─── */
function injectStep1(){
    var goBtn = document.getElementById('ahcb-go');
    if(!goBtn || _injected.s1) return;
    _injected.s1 = true;

    // Nische-finden Button
    var nb = document.createElement('button');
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
    fmWrap.style.cssText = 'display:flex;align-items:center;gap:8px;padding:10px 12px;border-radius:10px;border:1px solid var(--border,#e2e8f0);cursor:pointer;margin-bottom:12px';
    fmWrap.innerHTML = '<input type="checkbox" id="ahcbe-fake" checked style="accent-color:#8b5cf6;width:16px;height:16px">'
        + '<div><span style="font-weight:600;font-size:13px">\uD83D\uDC65 Fake Members automatisch erstellen</span>'
        + '<div style="font-size:11px;color:var(--text-muted)">5 realistische Members pro Community (Wave-Onboarding, 0 Credits)</div></div>';
    // Insert before the info box
    var infoBox = goBtn.parentElement.querySelector('[style*="8b5cf608"]');
    if(infoBox) goBtn.parentElement.insertBefore(fmWrap, infoBox);
    else goBtn.parentElement.insertBefore(fmWrap, goBtn);

    fmWrap.querySelector('#ahcbe-fake').addEventListener('change', function(e){
        _enh.seedFake = e.target.checked;
    });
}

async function doNicheResearch(){
    var btn = document.querySelector('#ahcb-modal .btn-secondary');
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
                + '<div style="font-size:10px;color:var(--text-muted)">'+(trendIcon[n.demand_trend]||'')+' '+ H.esc(n.demand_trend) +'</div></div>'
                + '<div style="display:flex;align-items:center;gap:6px;margin-top:4px">'
                + '<div style="flex:1;height:4px;border-radius:2px;background:var(--border,#e2e8f0)"><div style="height:100%;width:'+barW+';border-radius:2px;background:'+barCol+'"></div></div>'
                + '<span style="font-size:10px;font-weight:700;color:'+barCol+'">'+score+'</span>'
                + '<span style="font-size:9px;padding:1px 4px;border-radius:4px;background:'+compColor[n.competition||'medium']+'22;color:'+compColor[n.competition||'medium']+'">'+H.esc(n.competition||'?')+'</span>'
                + '<span style="font-size:10px;color:var(--text-muted)">\u00F8 \u20AC'+n.avg_price_eur+'</span>'
                + '</div>'
                + '<div style="font-size:10px;color:var(--text-muted);margin-top:2px">'+H.esc(n.audience||'')+'</div>'
                + '</div>';
        }).join('') + '</div>';

    // Click handler — fill niche input
    c.querySelectorAll('.ahcbe-niche').forEach(function(el){
        el.addEventListener('click', function(){
            var i = parseInt(el.dataset.i);
            var n = niches[i]; if(!n) return;
            var inp = document.getElementById('ahcb-niche');
            if(inp) inp.value = n.niche;
            // Highlight selected
            c.querySelectorAll('.ahcbe-niche').forEach(function(r){
                r.style.border = '1px solid var(--border,#e2e8f0)';
                r.style.background = 'transparent';
            });
            el.style.border = '2px solid #8b5cf6';
            el.style.background = '#8b5cf608';
        });
        el.addEventListener('mouseenter', function(){ el.style.background = '#8b5cf606'; });
        el.addEventListener('mouseleave', function(){
            if(el.style.border.indexOf('2px') === -1) el.style.background = 'transparent';
        });
    });
}

/* ─── STEP 3: SEO-Subdomain Badges ─── */
function injectStep3(){
    var createBtn = document.getElementById('ahcb-create');
    if(!createBtn || _injected.s3) return;
    _injected.s3 = true;

    // Add SEO-quality badges to subdomain displays
    var rows = document.querySelectorAll('.ahcb-row');
    rows.forEach(function(row){
        var subdomainEl = row.querySelector('[style*="text-muted"]');
        if(!subdomainEl) return;
        var slug = subdomainEl.textContent.replace('.glulando.de','').trim();
        if(slug.length > 10 && slug.indexOf('-') > -1){
            var badge = document.createElement('span');
            badge.style.cssText = 'font-size:8px;padding:1px 3px;border-radius:3px;background:#22c55e22;color:#22c55e;margin-left:3px;font-weight:600';
            badge.textContent = 'SEO';
            subdomainEl.appendChild(badge);
        }
    });
}

/* ─── STEP 4: Auto Fake-Member Seed ─── */
function hookStep4(){
    var doneBtn = document.getElementById('ahcb-done');
    if(!doneBtn || _injected.s4) return;
    _injected.s4 = true;

    if(!_enh.seedFake) return;

    // Find created webapp IDs from the result
    // Parse from the modal's success state
    triggerFakeMemberSeed();
}

async function triggerFakeMemberSeed(){
    // Collect webapp_ids from the bulk-create response
    // The original flow stores results — we hook into the API response
    var lang = document.querySelector('input[name="ahcb-lang"]:checked')?.value || 'de';

    // Grab IDs from the success display
    if(!_enh.createdIds.length) return;

    var statusEl = document.getElementById('ahcbe-seed-status');
    if(!statusEl){
        var doneBtn = document.getElementById('ahcb-done');
        if(!doneBtn) return;
        statusEl = document.createElement('div');
        statusEl.id = 'ahcbe-seed-status';
        statusEl.style.cssText = 'padding:8px 10px;border-radius:8px;background:#eff6ff;border:1px solid #bfdbfe;font-size:12px;color:#1e40af;margin-bottom:10px;text-align:center';
        statusEl.textContent = '\uD83D\uDC65 Fake Members werden erstellt...';
        doneBtn.parentElement.insertBefore(statusEl, doneBtn);
    }

    try {
        var nicheInput = document.getElementById('ahcb-niche');
        var niche = nicheInput?.value || 'General';
        var r = await API.post('/admin/communities/seed-fake-members', {
            webapp_ids: _enh.createdIds,
            niche: niche,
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

/* ─── Hook into bulk-create API to capture webapp_ids ─── */
var _origPost = window.API?.post;
if(_origPost){
    window.API.post = async function(url, data){
        var result = await _origPost.apply(this, arguments);
        if(url === '/admin/communities/bulk-create' && result?.results){
            _enh.createdIds = result.results.map(function(r){ return r.webapp_id; }).filter(Boolean);
        }
        return result;
    };
}

})();
