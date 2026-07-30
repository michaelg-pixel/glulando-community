/**
 * member-post-boost.js v1.3
 * Post-Boost UI: zeigt Button im eigenen Post + goldenes Highlight bei aktiven Boosts.
 *
 * v1.3 (2026-07-30): Card-Layouts (.wfc-card Dashboard-Feed, .cf-card /feed) werden
 *      hier NICHT mehr angefasst — dafuer ist member-post-boost-cf-patch.js v1.2
 *      zustaendig. Grund: beide Loops liefen im 1,5s-Takt auf denselben Elementen
 *      mit getrennten Caches. Der hier gepflegte Cache wird beim ersten Scan mit
 *      `null` vorbelegt und nie invalidiert -> ein nachtraeglich geboosteter Post
 *      galt dauerhaft als "nicht geboostet", die Krone wurde dem cf-patch wieder
 *      weggenommen (Krone erst nach Page-Refresh sichtbar).
 *      Diese Datei bedient jetzt nur noch Chat-/Bubble-Layouts.
 * v1.2 (2026-07-22): Nach erfolgreichem Boost 'gulu:points-changed' feuern, damit
 *      das Punkte-/Budget-Widget sofort aktualisiert wird (vorher erst nach Refresh).
 * v1.1 (2026-05-26): Boot-Race-Fix - clearInterval erst NACH erfolgreichem init().
 *
 * Flow:
 *  1. Member loest Boost-Reward ein (200 P) → user_perks.post_boost_voucher angelegt
 *  2. /me/boost-status pruefen: hat Voucher?
 *  3. Im eigenen Post: "Boosten" Button (Krone-Icon)
 *  4. Klick → /posts/{id}/boost → Voucher konsumiert + 24h Pin + boost_until gesetzt
 *  5. /posts/boosted?ids=... fuer Highlight-Render
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

// Card-Feeds gehoeren dem cf-patch — hier bewusst ausgeklammert
var POST_SEL = '[data-post-id]:not(.wfc-card):not(.cf-card)';

var hasVoucher = false;
var boostedCache = {}; // postId → boost_until
var lastVoucherFetch = 0;
var booted = false;

function getMyId(){
    return (typeof State!=='undefined' && State.user) ? parseInt(State.user.id||0,10) : 0;
}
function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function injectCSS(){
    if(document.getElementById('m-pb-css')) return;
    var s = document.createElement('style');
    s.id = 'm-pb-css';
    s.textContent = [
        // Boost-Button (im Post-Menue / am eigenen Post)
        '.m-pb-btn{display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:14px;',
        'background:linear-gradient(135deg,#FFD700,#FFA500);color:#5a3a00;border:none;cursor:pointer;',
        'font-size:12px;font-weight:700;line-height:1;box-shadow:0 1px 3px rgba(255,165,0,.4);',
        'transition:transform .15s ease}',
        '.m-pb-btn:hover{transform:translateY(-1px);box-shadow:0 2px 6px rgba(255,165,0,.5)}',
        '.m-pb-btn:active{transform:scale(.95)}',
        '.m-pb-btn .m-pb-ico{font-size:14px}',
        // Aktiver Boost: Krone-Indikator + Highlight am Post
        '.m-pb-active{position:relative;border:2px solid transparent !important;',
        'background-image:linear-gradient(#fff,#fff),linear-gradient(135deg,#FFD700,#FFA500);',
        'background-origin:border-box;background-clip:padding-box,border-box;',
        'box-shadow:0 0 16px rgba(255,215,0,.25)}',
        '.m-pb-crown{position:absolute;top:-10px;right:14px;background:linear-gradient(135deg,#FFD700,#FFA500);',
        'color:#5a3a00;padding:3px 9px;border-radius:11px;font-size:11px;font-weight:700;',
        'display:flex;align-items:center;gap:4px;box-shadow:0 2px 6px rgba(255,165,0,.45);z-index:2}',
        '.m-pb-crown .m-pb-ico{font-size:12px}',
        // Modal fuer Bestaetigung
        '.m-pb-modal{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;',
        'display:flex;align-items:center;justify-content:center;padding:20px}',
        '.m-pb-modal-inner{background:#fff;border-radius:16px;padding:24px;max-width:380px;width:100%;',
        'box-shadow:0 12px 40px rgba(0,0,0,.3);text-align:center}',
        '.m-pb-modal h3{margin:0 0 8px;font-size:18px;font-weight:700}',
        '.m-pb-modal p{margin:0 0 16px;color:#667781;font-size:14px;line-height:1.5}',
        '.m-pb-modal .m-pb-actions{display:flex;gap:8px}',
        '.m-pb-modal button{flex:1;padding:12px;border-radius:10px;border:none;cursor:pointer;',
        'font-size:14px;font-weight:600;font-family:inherit}',
        '.m-pb-cancel{background:#f0f2f5;color:#3b4a54}',
        '.m-pb-confirm{background:linear-gradient(135deg,#FFD700,#FFA500);color:#5a3a00}',
    ].join('');
    document.head.appendChild(s);
}

// ─── Voucher-Status (Cache 60s) ─────────────────────────────
async function refreshVoucher(force){
    var now = Date.now();
    if(!force && now - lastVoucherFetch < 60000) return;
    lastVoucherFetch = now;
    try{
        var data = await API.get('/me/boost-status');
        hasVoucher = ((data && data.available_vouchers) || 0) > 0;
        var boosts = (data && data.active_boosts) || [];
        boosts.forEach(function(b){ boostedCache[b.id] = b.boost_until; });
    } catch(e){ hasVoucher = false; }
}

// ─── Boost-Status fuer Feed-Posts ──────────────────────────
async function fetchBoostStatus(postIds){
    var fresh = postIds.filter(function(id){ return !(id in boostedCache); });
    if(!fresh.length) return;
    fresh.forEach(function(id){ boostedCache[id] = null; }); // pre-fill
    try{
        var data = await API.get('/posts/boosted?ids=' + fresh.join(','));
        var boosted = (data && data.boosted) || [];
        boosted.forEach(function(b){ boostedCache[b.id] = b.boost_until; });
    } catch(e){}
}

// ─── Boost anwenden ────────────────────────────────────────
function showConfirm(postId, postEl){
    var modal = document.createElement('div');
    modal.className = 'm-pb-modal';
    modal.innerHTML =
        '<div class="m-pb-modal-inner">' +
        '<div style="font-size:42px;margin-bottom:8px">\u{1F451}</div>' +
        '<h3>Diesen Post boosten?</h3>' +
        '<p>Der Post wird <strong>24 Stunden</strong> ganz oben im Feed angeheftet und mit goldenem Highlight markiert.</p>' +
        '<div class="m-pb-actions">' +
        '<button class="m-pb-cancel">Abbrechen</button>' +
        '<button class="m-pb-confirm">Jetzt boosten</button>' +
        '</div></div>';
    document.body.appendChild(modal);

    modal.querySelector('.m-pb-cancel').addEventListener('click', function(){ modal.remove(); });
    modal.addEventListener('click', function(e){ if(e.target===modal) modal.remove(); });
    modal.querySelector('.m-pb-confirm').addEventListener('click', async function(){
        var btn = this;
        btn.disabled = true;
        btn.textContent = '...';
        try{
            var res = await API.post('/posts/' + postId + '/boost');
            if(res){
                modal.remove();
                if(typeof Toast !== 'undefined') Toast.success(res.message || 'Boost aktiv!');
                hasVoucher = false; // Voucher verbraucht
                boostedCache[postId] = res.boost_until || new Date(Date.now()+24*3600*1000).toISOString();
                applyHighlights();
                if(postEl) postEl.querySelectorAll('.m-pb-btn').forEach(function(b){ b.remove(); });
                // v1.2: Punkte-/Budget-Widget sofort aktualisieren
                try{ window.dispatchEvent(new CustomEvent('gulu:points-changed')); } catch(e){}
                setTimeout(function(){ refreshVoucher(true); }, 500);
                // v1.3: Feed neu laden -> Post steht sofort oben (is_pinned)
                setTimeout(function(){
                    try{
                        if(typeof WaContent!=='undefined' && typeof WaContent.reloadCurrent==='function'){
                            WaContent.reloadCurrent();
                        }
                    }catch(e){}
                }, 700);
            }
        } catch(e){
            modal.remove();
            if(typeof Toast !== 'undefined') Toast.error('Boost fehlgeschlagen');
        }
    });
}

// ─── Boost-Button in eigene Posts einfuegen ────────────────
function injectBoostButtons(){
    if(!hasVoucher) return;
    var myId = getMyId();
    if(!myId) return;
    var posts = document.querySelectorAll(POST_SEL + ':not([data-boost-checked])');
    posts.forEach(function(p){
        p.setAttribute('data-boost-checked','1');
        var ownerId = parseInt(p.getAttribute('data-user-id') || '0', 10);
        if(!ownerId || ownerId !== myId) return;
        var postId = parseInt(p.getAttribute('data-post-id'),10);
        if(!postId) return;
        if(boostedCache[postId]) return; // schon geboostet
        // Button-Slot suchen: bevorzugt Action-Bar
        var slot = p.querySelector('[data-post-actions]') ||
                   p.querySelector('.post-actions') ||
                   p.querySelector('.wa-msg-actions');
        if(!slot) return;
        if(slot.querySelector('.m-pb-btn')) return;
        var btn = document.createElement('button');
        btn.className = 'm-pb-btn';
        btn.type = 'button';
        btn.title = 'Mit Punkten boosten';
        btn.innerHTML = '<span class="m-pb-ico">\u{1F451}</span>Boost';
        btn.addEventListener('click', function(e){
            e.stopPropagation();
            showConfirm(postId, p);
        });
        slot.appendChild(btn);
    });
}

// ─── Highlight an aktiven Posts ────────────────────────────
function applyHighlights(){
    var posts = document.querySelectorAll(POST_SEL);
    var ids = [];
    posts.forEach(function(p){
        var id = parseInt(p.getAttribute('data-post-id'),10);
        if(id && !(id in boostedCache)) ids.push(id);
    });
    if(ids.length){
        var unique = ids.filter(function(v,i,a){ return a.indexOf(v)===i; }).slice(0,50);
        fetchBoostStatus(unique).then(applyHighlightsNow);
    } else {
        applyHighlightsNow();
    }
}

function applyHighlightsNow(){
    document.querySelectorAll(POST_SEL).forEach(function(p){
        var id = parseInt(p.getAttribute('data-post-id'),10);
        if(!id) return;
        var until = boostedCache[id];
        var active = !!(until && new Date(until).getTime() > Date.now());
        if(active && !p.classList.contains('m-pb-active')){
            p.classList.add('m-pb-active');
            if(!p.querySelector('.m-pb-crown')){
                var crown = document.createElement('div');
                crown.className = 'm-pb-crown';
                crown.innerHTML = '<span class="m-pb-ico">\u{1F451}</span>Geboostet';
                p.appendChild(crown);
            }
        } else if(!active && p.classList.contains('m-pb-active')){
            p.classList.remove('m-pb-active');
            var c = p.querySelector('.m-pb-crown');
            if(c) c.remove();
        }
    });
}

// ─── Init ──────────────────────────────────────────────────
function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    refreshVoucher(true);

    // Periodisch im DOM scannen
    setInterval(function(){
        injectBoostButtons();
        applyHighlights();
    }, 1500);

    // Hook in API.post fuer redeem → Voucher-Status auffrischen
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
                            document.querySelectorAll('[data-boost-checked]').forEach(function(el){
                                el.removeAttribute('data-boost-checked');
                            });
                            refreshVoucher(true);
                        }, 500);
                    });
                }
            } catch(e){}
            return p;
        };
    }
}

// v1.1: erst clearen wenn init() erfolgreich gebootet hat + auf role warten
var bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user && State.user.role){
        init();
        if(booted) clearInterval(bootInt);
    }
}, 500);

})();
