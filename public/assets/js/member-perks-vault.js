/**
 * member-perks-vault.js v1.2
 * v1.2: FIX leerer Tresor — referral_boost/multiplier zaehlten zu hasAnyVaultItem(),
 *       hatten aber keine Render-Sektion -> Modal blieb leer. Neue Sektion
 *       "Aktive Boosts" + 48h-Hinweis (Referral-Punkte nach Aktivitaets-Pruefung).
 * v1.1: PDF-Download via fetch+Blob (statt window.open) — JWT-Auth via Header
 * v1.0: "Mein Tresor" — Bottom-Sheet mit allen einloesbaren / nutzbaren Perks
 *
 * Trigger:
 *  - window.OpenMyVault() (global, aufrufbar von anderen Patches)
 *  - Floating-Button rechts unten wenn aktive Items
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var perks = [];
var aiCredits = 0;
var pdfs = [];
var lastFetch = 0;
var booted = false;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function injectCSS(){
    if(document.getElementById('m-pv-css')) return;
    var s = document.createElement('style');
    s.id = 'm-pv-css';
    s.textContent = [
        '#m-rew-chip[data-vault="1"]::after{content:"\u{1F381}";position:absolute;top:-6px;left:-6px;',
        'background:#FF6B35;border-radius:50%;width:18px;height:18px;display:flex;',
        'align-items:center;justify-content:center;font-size:10px;',
        'box-shadow:0 2px 4px rgba(0,0,0,.2);animation:m-pv-bounce 2s ease-in-out infinite}',
        '@keyframes m-pv-bounce{0%,100%{transform:scale(1)}50%{transform:scale(1.15)}}',
        '.m-pv-modal{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9999;',
        'display:flex;align-items:flex-end;justify-content:center}',
        '.m-pv-inner{background:#fff;border-radius:20px 20px 0 0;width:100%;max-width:540px;',
        'max-height:88vh;overflow-y:auto;animation:m-pv-slide .3s ease-out}',
        '@keyframes m-pv-slide{from{transform:translateY(100%)}to{transform:translateY(0)}}',
        '@media(min-width:601px){.m-pv-modal{align-items:center;padding:20px}',
        '.m-pv-inner{border-radius:18px}}',
        '.m-pv-head{padding:18px 20px;display:flex;align-items:center;justify-content:space-between;',
        'border-bottom:1px solid #eee;position:sticky;top:0;background:#fff;z-index:1}',
        '.m-pv-head h2{margin:0;font-size:18px;font-weight:700;display:flex;align-items:center;gap:8px}',
        '.m-pv-x{background:none;border:none;font-size:22px;cursor:pointer;color:#667781;line-height:1}',
        '.m-pv-body{padding:14px 20px 20px}',
        '.m-pv-empty{text-align:center;padding:40px 20px;color:#667781}',
        '.m-pv-empty-ico{font-size:48px;margin-bottom:8px}',
        '.m-pv-sec{margin-bottom:20px}',
        '.m-pv-sec h3{margin:0 0 8px;font-size:13px;font-weight:700;text-transform:uppercase;',
        'color:#667781;letter-spacing:.5px}',
        '.m-pv-card{display:flex;gap:12px;padding:12px;border-radius:12px;background:#f7f8fa;',
        'margin-bottom:8px;align-items:center}',
        '.m-pv-card-ico{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;',
        'justify-content:center;font-size:22px;flex-shrink:0;',
        'background:linear-gradient(135deg,#7C3AED,#EC4899);color:#fff}',
        '.m-pv-card-info{flex:1;min-width:0}',
        '.m-pv-card-title{font-size:14px;font-weight:600;margin-bottom:2px}',
        '.m-pv-card-sub{font-size:12px;color:#667781}',
        '.m-pv-note{font-size:12px;color:#667781;background:#f7f8fa;border-radius:8px;',
        'padding:8px 10px;margin:-2px 0 8px;line-height:1.5}',
        '.m-pv-btn{padding:7px 13px;border-radius:8px;border:none;cursor:pointer;',
        'font-size:12px;font-weight:600;font-family:inherit;background:#00a884;color:#fff;',
        'flex-shrink:0}',
        '.m-pv-btn:active{transform:scale(.95)}',
        '.m-pv-btn:disabled{opacity:.6;cursor:wait}',
        '.m-pv-code{font-family:monospace;background:#fff;border:2px dashed #FFD700;',
        'padding:6px 10px;border-radius:8px;font-size:13px;font-weight:700;color:#5a3a00}',
        '.m-pv-ai-textarea{width:100%;min-height:120px;padding:12px;border-radius:10px;',
        'border:1px solid #d1d7db;font-size:14px;font-family:inherit;resize:vertical;box-sizing:border-box}',
        '.m-pv-ai-textarea:focus{outline:none;border-color:#7C3AED}',
        '.m-pv-ai-answer{background:linear-gradient(135deg,#FEF3C7,#FDE68A);padding:14px;',
        'border-radius:10px;font-size:14px;line-height:1.6;color:#3a2700;white-space:pre-wrap;',
        'margin-top:12px;max-height:50vh;overflow-y:auto}',
    ].join('');
    document.head.appendChild(s);
}

async function fetchAll(){
    var now = Date.now();
    if(now - lastFetch < 30000) return;
    lastFetch = now;
    try{
        var pr = await API.get('/gamification/perks');
        perks = (pr && pr.perks) || [];
    } catch(e){ perks = []; }
    try{
        var ai = await API.get('/ai/premium-status');
        aiCredits = (ai && ai.credits) || 0;
    } catch(e){ aiCredits = 0; }
    try{
        var pf = await API.get('/pdf-resources/my');
        pdfs = (pf && pf.pdfs) || [];
    } catch(e){ pdfs = []; }
    updateChipBadge();
}

function hasAnyVaultItem(){
    if(aiCredits > 0) return true;
    if(pdfs.length > 0) return true;
    return perks.some(function(p){
        return ['coaching_discount','multiplier','referral_boost','super_like_voucher','post_boost_voucher','coach_dm_voucher'].indexOf(p.perk_type) !== -1;
    });
}

function updateChipBadge(){
    var chip = document.getElementById('m-rew-chip');
    if(!chip) return;
    if(hasAnyVaultItem()){
        chip.setAttribute('data-vault','1');
    } else {
        chip.removeAttribute('data-vault');
    }
}

function escHtml(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function daysLeftLabel(expiresAt){
    if(!expiresAt) return '';
    var ms = new Date(String(expiresAt).replace(' ','T')) - Date.now();
    if(isNaN(ms)) return '';
    var d = Math.max(0, Math.ceil(ms / 86400000));
    return 'Noch ' + d + ' Tag' + (d===1?'':'e') + ' aktiv';
}

// ─── PDF-Download via fetch+Blob (mit Bearer-Token aus State) ──
async function downloadPdf(pdfId, title, btn){
    var orig = btn ? btn.textContent : '';
    if(btn){ btn.disabled = true; btn.textContent = '\u2026'; }
    try{
        var token = (typeof State!=='undefined' && State.token) ? State.token : '';
        var headers = token ? { 'Authorization': 'Bearer ' + token } : {};
        var resp = await fetch('/api/v1/pdf-resources/' + pdfId + '/download', { headers: headers });
        if(!resp.ok) throw new Error('HTTP ' + resp.status);
        var blob = await resp.blob();
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = (title || 'download') + '.pdf';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function(){ URL.revokeObjectURL(url); }, 1000);
        if(btn){ btn.textContent = '\u2713'; }
    } catch(e){
        if(typeof Toast !== 'undefined') Toast.error('Download fehlgeschlagen');
        if(btn){ btn.textContent = orig; }
    } finally {
        if(btn){
            setTimeout(function(){
                btn.disabled = false;
                if(btn.textContent === '\u2713') btn.textContent = orig;
            }, 1500);
        }
    }
}

function openVault(){ fetchAll().then(render); }

function render(){
    var existing = document.querySelector('.m-pv-modal');
    if(existing) existing.remove();
    var modal = document.createElement('div');
    modal.className = 'm-pv-modal';
    modal.innerHTML =
        '<div class="m-pv-inner">' +
        '<div class="m-pv-head"><h2>\u{1F381} Mein Tresor</h2><button class="m-pv-x" data-x>\u00D7</button></div>' +
        '<div class="m-pv-body" id="m-pv-body"></div>' +
        '</div>';
    document.body.appendChild(modal);
    modal.querySelector('[data-x]').addEventListener('click', function(){ modal.remove(); });
    modal.addEventListener('click', function(e){ if(e.target===modal) modal.remove(); });

    var body = modal.querySelector('#m-pv-body');

    if(!hasAnyVaultItem()){
        body.innerHTML =
            '<div class="m-pv-empty"><div class="m-pv-empty-ico">\u{1F381}</div>' +
            '<div>Hier landen deine Belohnungen sobald du welche eingeloest hast.</div></div>';
        return;
    }

    var html = '';

    if(aiCredits > 0){
        html += '<div class="m-pv-sec"><h3>Premium-KI</h3>' +
                '<div class="m-pv-card">' +
                '<div class="m-pv-card-ico">\u{2728}</div>' +
                '<div class="m-pv-card-info">' +
                '<div class="m-pv-card-title">' + aiCredits + ' Premium-Antwort' + (aiCredits===1?'':'en') + '</div>' +
                '<div class="m-pv-card-sub">Detaillierte Antwort mit Schritt-fuer-Schritt Begruendung</div>' +
                '</div>' +
                '<button class="m-pv-btn" data-ai-ask>Frage stellen</button>' +
                '</div></div>';
    }

    if(pdfs.length){
        html += '<div class="m-pv-sec"><h3>Meine PDFs</h3>';
        pdfs.forEach(function(p){
            html += '<div class="m-pv-card">' +
                    '<div class="m-pv-card-ico" style="background:linear-gradient(135deg,#EF4444,#F59E0B)">\u{1F4C4}</div>' +
                    '<div class="m-pv-card-info">' +
                    '<div class="m-pv-card-title">' + escHtml(p.title) + '</div>' +
                    (p.description ? '<div class="m-pv-card-sub">' + escHtml(String(p.description).slice(0,80)) + '</div>' : '') +
                    '</div>' +
                    '<button class="m-pv-btn" data-pdf-id="' + p.id + '" data-pdf-title="' + escHtml(p.title) + '">Download</button>' +
                    '</div>';
        });
        html += '</div>';
    }

    // v1.2: Aktive Boosts (referral_boost / multiplier) — vorher nicht gerendert
    var boosts = perks.filter(function(p){
        return ['referral_boost','multiplier'].indexOf(p.perk_type) !== -1;
    });
    if(boosts.length){
        html += '<div class="m-pv-sec"><h3>Aktive Boosts</h3>';
        boosts.forEach(function(b){
            var meta = b.meta || {};
            var isRef = b.perk_type === 'referral_boost';
            var factor = b.perk_value || (meta.factor ? meta.factor + 'x' : '2x');
            var title = meta.title || (isRef ? 'Referral-Boost' : 'Punkte-Boost');
            var dl = daysLeftLabel(b.expires_at);
            var base = isRef ? (factor + ' Punkte pro erfolgreicher Einladung') : (factor + ' Punkte auf alle Aktionen');
            var sub = base + (dl ? ' \u00b7 ' + dl : '');
            html += '<div class="m-pv-card">' +
                    '<div class="m-pv-card-ico" style="background:linear-gradient(135deg,#10B981,#059669)">\u{1F680}</div>' +
                    '<div class="m-pv-card-info">' +
                    '<div class="m-pv-card-title">' + escHtml(title) + '</div>' +
                    '<div class="m-pv-card-sub">' + escHtml(sub) + '</div>' +
                    '</div>' +
                    '<span style="font-size:12px;color:#00a884;font-weight:600;white-space:nowrap;padding:0 4px">\u2713 Aktiv</span>' +
                    '</div>';
            if(isRef){
                html += '<div class="m-pv-note">\u23F3 Referral-Punkte werden gutgeschrieben, sobald dein eingeladenes Mitglied aktiv ist \u2014 das kann <strong>bis zu 48 Stunden</strong> dauern.</div>';
            }
        });
        html += '</div>';
    }

    var codes = perks.filter(function(p){ return p.perk_type==='coaching_discount' && p.perk_value; });
    if(codes.length){
        html += '<div class="m-pv-sec"><h3>Rabatt-Codes</h3>';
        codes.forEach(function(p){
            var meta = p.meta || {};
            var pct = meta.percent || '?';
            html += '<div class="m-pv-card">' +
                    '<div class="m-pv-card-ico" style="background:linear-gradient(135deg,#FFD700,#FFA500);color:#5a3a00">\u{1F4B0}</div>' +
                    '<div class="m-pv-card-info">' +
                    '<div class="m-pv-card-title">' + escHtml(pct) + '% Coaching-Rabatt</div>' +
                    '<div class="m-pv-card-sub">Code: <span class="m-pv-code">' + escHtml(p.perk_value) + '</span></div>' +
                    '</div>' +
                    '<button class="m-pv-btn" data-copy="' + escHtml(p.perk_value) + '">Kopieren</button>' +
                    '</div>';
        });
        html += '</div>';
    }

    var vouchers = perks.filter(function(p){
        return ['super_like_voucher','post_boost_voucher','coach_dm_voucher'].indexOf(p.perk_type) !== -1;
    });
    if(vouchers.length){
        html += '<div class="m-pv-sec"><h3>Aktive Gutscheine</h3>';
        vouchers.forEach(function(v){
            var labels = {
                'super_like_voucher': ['\u{2728}', 'Super-Reaktion', 'Aktiviert sich automatisch im Feed'],
                'post_boost_voucher': ['\u{1F451}', 'Post-Boost (24h)', 'Klick auf eigenen Post → Boost-Button'],
                'coach_dm_voucher':   ['\u{1F4DC}', 'Direkter Draht zum Coach', 'Lila Knopf rechts unten']
            };
            var l = labels[v.perk_type] || ['\u{1F381}', v.perk_type, ''];
            html += '<div class="m-pv-card">' +
                    '<div class="m-pv-card-ico">' + l[0] + '</div>' +
                    '<div class="m-pv-card-info">' +
                    '<div class="m-pv-card-title">' + l[1] + '</div>' +
                    '<div class="m-pv-card-sub">' + l[2] + '</div>' +
                    '</div></div>';
        });
        html += '</div>';
    }

    // Fallback: hasAnyVaultItem() true, aber nichts gerendert -> Empty-State zeigen
    if(html === ''){
        body.innerHTML =
            '<div class="m-pv-empty"><div class="m-pv-empty-ico">\u{1F381}</div>' +
            '<div>Hier landen deine Belohnungen sobald du welche eingeloest hast.</div></div>';
        return;
    }

    body.innerHTML = html;

    body.querySelectorAll('[data-pdf-id]').forEach(function(btn){
        btn.addEventListener('click', function(){
            var id = btn.getAttribute('data-pdf-id');
            var title = btn.getAttribute('data-pdf-title') || 'download';
            downloadPdf(id, title, btn);
        });
    });
    body.querySelectorAll('[data-copy]').forEach(function(btn){
        btn.addEventListener('click', function(){
            var code = btn.getAttribute('data-copy');
            try{
                navigator.clipboard.writeText(code);
                btn.textContent = '\u2713 Kopiert';
                setTimeout(function(){ btn.textContent = 'Kopieren'; }, 1500);
            } catch(e){
                if(typeof Toast !== 'undefined') Toast.info('Code: ' + code);
            }
        });
    });
    var aiBtn = body.querySelector('[data-ai-ask]');
    if(aiBtn) aiBtn.addEventListener('click', openAiAsk);
}

function openAiAsk(){
    var modal = document.querySelector('.m-pv-modal');
    if(!modal) return;
    var body = modal.querySelector('#m-pv-body');
    body.innerHTML =
        '<div class="m-pv-sec">' +
        '<h3>\u{2728} Premium-Frage stellen</h3>' +
        '<p style="font-size:13px;color:#667781;margin:0 0 10px;line-height:1.5">' +
        'Stelle eine konkrete Frage. Die KI antwortet ausfuehrlich mit Reasoning, Schritten und Fallen. Verbraucht 1 Credit.</p>' +
        '<textarea class="m-pv-ai-textarea" id="m-pv-ai-q" placeholder="Z.B. Wie baue ich nachhaltig eine treue Community auf?" maxlength="2000"></textarea>' +
        '<div style="display:flex;gap:8px;margin-top:10px">' +
        '<button class="m-pv-btn" style="background:#f0f2f5;color:#3b4a54" data-ai-back>Zurueck</button>' +
        '<button class="m-pv-btn" style="flex:1" id="m-pv-ai-go" disabled>Antwort generieren</button>' +
        '</div>' +
        '<div id="m-pv-ai-result"></div>' +
        '</div>';
    var ta = body.querySelector('#m-pv-ai-q');
    var go = body.querySelector('#m-pv-ai-go');
    ta.addEventListener('input', function(){ go.disabled = ta.value.trim().length < 10; });
    setTimeout(function(){ ta.focus(); }, 100);
    body.querySelector('[data-ai-back]').addEventListener('click', render);
    go.addEventListener('click', async function(){
        var q = ta.value.trim();
        if(q.length < 10) return;
        go.disabled = true;
        go.textContent = 'Generiere\u2026';
        try{
            var res = await API.post('/ai/premium-ask', { question: q });
            if(res){
                aiCredits = res.credits_remaining || 0;
                body.querySelector('#m-pv-ai-result').innerHTML =
                    '<div class="m-pv-ai-answer">' + escHtml(res.answer) + '</div>' +
                    '<div style="margin-top:10px;font-size:12px;color:#667781">' +
                    'Verbleibend: ' + aiCredits + ' Premium-Antwort' + (aiCredits===1?'':'en') + '</div>';
                go.style.display = 'none';
                ta.disabled = true;
            }
        } catch(e){
            if(typeof Toast !== 'undefined') Toast.error('Fehler');
            go.disabled = false;
            go.textContent = 'Antwort generieren';
        }
    });
}

function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    fetchAll();
    setInterval(fetchAll, 60000);

    window.OpenMyVault = openVault;

    if(typeof window.API !== 'undefined' && window.API.post){
        var origPost = window.API.post;
        window.API.post = function(){
            var args = arguments;
            var p = origPost.apply(this, args);
            try{
                var url = String(args[0]||'');
                if(url.indexOf('/gamification/redeem') !== -1){
                    Promise.resolve(p).then(function(){
                        setTimeout(function(){
                            fetchAll().then(function(){
                                if(hasAnyVaultItem() && typeof Toast !== 'undefined'){
                                    setTimeout(function(){
                                        Toast.info('Schau in deinen Tresor: tippe auf das Geschenk-Symbol!');
                                    }, 1200);
                                }
                            });
                        }, 600);
                    });
                }
            } catch(e){}
            return p;
        };
    }

    setInterval(function(){
        if(!hasAnyVaultItem()){
            var f = document.getElementById('m-pv-fab');
            if(f) f.remove();
            return;
        }
        if(document.getElementById('m-pv-fab')) return;
        var fab = document.createElement('button');
        fab.id = 'm-pv-fab';
        fab.type = 'button';
        fab.title = 'Mein Tresor';
        fab.setAttribute('aria-label','Mein Tresor');
        fab.innerHTML = '\u{1F381}';
        fab.style.cssText = 'position:fixed;right:18px;bottom:160px;z-index:996;background:linear-gradient(135deg,#FFD700,#FF6B35);color:#fff;border:none;border-radius:50%;width:50px;height:50px;cursor:pointer;box-shadow:0 6px 18px rgba(255,107,53,.45);font-size:22px;display:flex;align-items:center;justify-content:center';
        document.body.appendChild(fab);
        fab.addEventListener('click', openVault);
    }, 2000);
}

var bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);

})();
