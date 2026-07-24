/**
 * member-feed-takeover.js v1.0
 * Feed-Takeover UI: Top-Belohnung (5.000 P) — eigener Post steht 7 Tage oben.
 *
 * Bewusst getrennt von member-post-boost.js, obwohl beide auf boost_until
 * arbeiten: der Takeover hat eine eigene Bestaetigung (7 Tage sind eine
 * groessere Entscheidung als 24h), einen eigenen Slot-Check und ein eigenes
 * Badge. Ein gemeinsames Script haette beide Flows verschraenkt.
 *
 * Der Takeover-Rahmen wird NICHT zusaetzlich zum Boost-Rahmen gerendert:
 * ist .m-ft-active gesetzt, entfernen wir .m-pb-active, damit nicht zwei
 * Rahmen uebereinanderliegen.
 *
 * Flow:
 *  1. Member loest Feed-Takeover ein (5.000 P) -> feed_takeover_voucher
 *  2. /me/takeover-status: Voucher da? Slot frei?
 *  3. Im eigenen Post: "Nach oben" Button (Stern-Icon)
 *  4. Klick -> /posts/{id}/takeover -> 7 Tage Pin
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var hasVoucher = false;
var slotFree   = true;
var runningId  = 0;
var runningUntil = null;
var lastFetch  = 0;
var booted     = false;

function getMyId(){
    return (typeof State!=='undefined' && State.user) ? parseInt(State.user.id||0,10) : 0;
}
function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function injectCSS(){
    if(document.getElementById('m-ft-css')) return;
    var s = document.createElement('style');
    s.id = 'm-ft-css';
    s.textContent = [
        // Takeover-Button
        '.m-ft-btn{display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:14px;',
        'background:linear-gradient(135deg,#7c3aed,#c026d3);color:#fff;border:none;cursor:pointer;',
        'font-size:12px;font-weight:700;line-height:1;box-shadow:0 1px 3px rgba(124,58,237,.4);',
        'transition:transform .15s ease}',
        '.m-ft-btn:hover{transform:translateY(-1px);box-shadow:0 2px 6px rgba(124,58,237,.5)}',
        '.m-ft-btn:active{transform:scale(.95)}',
        '.m-ft-btn .m-ft-ico{font-size:14px}',
        // Aktiver Takeover: violetter Rahmen (deutlich vom goldenen Boost getrennt)
        '.m-ft-active{position:relative;border:2px solid transparent !important;',
        'background-image:linear-gradient(#fff,#fff),linear-gradient(135deg,#7c3aed,#c026d3);',
        'background-origin:border-box;background-clip:padding-box,border-box;',
        'box-shadow:0 0 20px rgba(124,58,237,.28)}',
        '.m-ft-star{position:absolute;top:-10px;right:14px;background:linear-gradient(135deg,#7c3aed,#c026d3);',
        'color:#fff;padding:3px 9px;border-radius:11px;font-size:11px;font-weight:700;',
        'display:flex;align-items:center;gap:4px;box-shadow:0 2px 6px rgba(124,58,237,.45);z-index:2}',
        '.m-ft-star .m-ft-ico{font-size:12px}',
        // Modal
        '.m-ft-modal{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;',
        'display:flex;align-items:center;justify-content:center;padding:20px}',
        '.m-ft-modal-inner{background:#fff;border-radius:16px;padding:24px;max-width:380px;width:100%;',
        'box-shadow:0 12px 40px rgba(0,0,0,.3);text-align:center}',
        '.m-ft-modal h3{margin:0 0 8px;font-size:18px;font-weight:700}',
        '.m-ft-modal p{margin:0 0 16px;color:#667781;font-size:14px;line-height:1.5}',
        '.m-ft-hint{background:#f5f3ff;border-radius:10px;padding:10px 12px;margin:0 0 16px;',
        'font-size:13px;color:#5b21b6;line-height:1.45}',
        '.m-ft-modal .m-ft-actions{display:flex;gap:8px}',
        '.m-ft-modal button{flex:1;padding:12px;border-radius:10px;border:none;cursor:pointer;',
        'font-size:14px;font-weight:600;font-family:inherit}',
        '.m-ft-cancel{background:#f0f2f5;color:#3b4a54}',
        '.m-ft-confirm{background:linear-gradient(135deg,#7c3aed,#c026d3);color:#fff}',
        // Mobile
        '@media(max-width:480px){.m-ft-modal-inner{padding:20px}.m-ft-star{right:8px;font-size:10px}}',
    ].join('');
    document.head.appendChild(s);
}

// ─── Status (Cache 60s) ────────────────────────────────────
async function refreshStatus(force){
    var now = Date.now();
    if(!force && now - lastFetch < 60000) return;
    lastFetch = now;
    try{
        var d = await API.get('/me/takeover-status');
        hasVoucher = ((d && d.available_vouchers) || 0) > 0;
        slotFree   = !!(d && d.slot_free);
        if(d && d.running){
            runningId    = parseInt(d.running.post_id||0,10);
            runningUntil = d.running.until || null;
        } else {
            runningId = 0; runningUntil = null;
        }
    } catch(e){
        hasVoucher = false;
    }
}

function fmtUntil(iso){
    try{
        var d = new Date(iso);
        return d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit'}) + ', ' +
               d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'}) + ' Uhr';
    } catch(e){ return ''; }
}

// ─── Bestaetigung ──────────────────────────────────────────
function showConfirm(postId, postEl){
    var blocked = !slotFree;
    var modal = document.createElement('div');
    modal.className = 'm-ft-modal';

    var body = blocked
        ? '<div class="m-ft-hint">Gerade laeuft schon ein Takeover' +
          (runningUntil ? ' (noch bis ' + fmtUntil(runningUntil) + ')' : '') +
          '. Dein Gutschein bleibt erhalten — versuche es danach erneut.</div>'
        : '<p>Dein Post steht <strong>7 Tage</strong> ganz oben im Feed — mit eigenem Rahmen und Hinweis an alle Mitglieder.</p>' +
          '<div class="m-ft-hint">Es kann immer nur <strong>ein</strong> Takeover gleichzeitig laufen. ' +
          'Waehle den Beitrag also mit Bedacht.</div>';

    var actions = blocked
        ? '<div class="m-ft-actions"><button class="m-ft-cancel">Verstanden</button></div>'
        : '<div class="m-ft-actions">' +
          '<button class="m-ft-cancel">Abbrechen</button>' +
          '<button class="m-ft-confirm">Nach oben holen</button></div>';

    modal.innerHTML =
        '<div class="m-ft-modal-inner">' +
        '<div style="font-size:42px;margin-bottom:8px">\u{2B50}</div>' +
        '<h3>' + (blocked ? 'Slot belegt' : 'Beitrag der Woche?') + '</h3>' +
        body + actions + '</div>';

    document.body.appendChild(modal);

    modal.querySelector('.m-ft-cancel').addEventListener('click', function(){ modal.remove(); });
    modal.addEventListener('click', function(e){ if(e.target===modal) modal.remove(); });

    var confirmBtn = modal.querySelector('.m-ft-confirm');
    if(!confirmBtn) return;

    confirmBtn.addEventListener('click', async function(){
        var btn = this;
        btn.disabled = true;
        btn.textContent = '...';
        try{
            var res = await API.post('/posts/' + postId + '/takeover');
            modal.remove();
            if(res){
                if(typeof Toast !== 'undefined') Toast.success(res.message || 'Dein Post steht jetzt oben!');
                hasVoucher = false;
                slotFree = false;
                runningId = postId;
                runningUntil = res.until || null;
                markPost(postEl, true);
                if(postEl) postEl.querySelectorAll('.m-ft-btn').forEach(function(b){ b.remove(); });
                try{ window.dispatchEvent(new CustomEvent('gulu:points-changed')); } catch(e){}
                setTimeout(function(){ refreshStatus(true); }, 500);
            }
        } catch(e){
            modal.remove();
            var msg = (e && e.message) ? e.message : 'Takeover fehlgeschlagen';
            if(typeof Toast !== 'undefined') Toast.error(msg);
            // Slot koennte inzwischen belegt sein -> Status neu holen
            setTimeout(function(){ refreshStatus(true); }, 300);
        }
    });
}

// ─── Button in eigene Posts ────────────────────────────────
function injectButtons(){
    if(!hasVoucher) return;
    var myId = getMyId();
    if(!myId) return;
    document.querySelectorAll('[data-post-id]:not([data-ft-checked])').forEach(function(p){
        p.setAttribute('data-ft-checked','1');
        var ownerId = parseInt(p.getAttribute('data-user-id') || '0', 10);
        if(!ownerId || ownerId !== myId) return;
        var postId = parseInt(p.getAttribute('data-post-id'),10);
        if(!postId) return;
        if(postId === runningId) return; // laeuft bereits
        var slot = p.querySelector('[data-post-actions]') ||
                   p.querySelector('.post-actions') ||
                   p.querySelector('.wa-msg-actions');
        if(!slot) return;
        if(slot.querySelector('.m-ft-btn')) return;
        var btn = document.createElement('button');
        btn.className = 'm-ft-btn';
        btn.type = 'button';
        btn.title = 'Feed-Takeover einloesen (7 Tage oben)';
        btn.innerHTML = '<span class="m-ft-ico">\u{2B50}</span>Nach oben';
        btn.addEventListener('click', function(e){
            e.stopPropagation();
            showConfirm(postId, p);
        });
        slot.appendChild(btn);
    });
}

// ─── Highlight ─────────────────────────────────────────────
function markPost(el, on){
    if(!el) return;
    if(on){
        el.classList.add('m-ft-active');
        // Doppelrahmen vermeiden: Boost-Styling weicht dem Takeover
        el.classList.remove('m-pb-active');
        var oldCrown = el.querySelector('.m-pb-crown');
        if(oldCrown) oldCrown.remove();
        if(!el.querySelector('.m-ft-star')){
            var star = document.createElement('div');
            star.className = 'm-ft-star';
            star.innerHTML = '<span class="m-ft-ico">\u{2B50}</span>Beitrag der Woche';
            el.appendChild(star);
        }
    } else {
        el.classList.remove('m-ft-active');
        var s = el.querySelector('.m-ft-star');
        if(s) s.remove();
    }
}

function applyHighlight(){
    if(!runningId) return;
    var active = !!(runningUntil && new Date(runningUntil).getTime() > Date.now());
    document.querySelectorAll('[data-post-id]').forEach(function(p){
        var id = parseInt(p.getAttribute('data-post-id'),10);
        if(id !== runningId) return;
        markPost(p, active);
    });
    if(!active){ runningId = 0; runningUntil = null; slotFree = true; }
}

// ─── Init ──────────────────────────────────────────────────
function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    refreshStatus(true);

    setInterval(function(){
        injectButtons();
        applyHighlight();
    }, 1500);

    // Nach einer Reward-Einloesung Status auffrischen
    if(typeof window.API !== 'undefined' && window.API.post){
        var origPost = window.API.post;
        window.API.post = function(){
            var args = arguments;
            var p = origPost.apply(this, args);
            try{
                var url = String(args[0]||'');
                if(url.indexOf('/gamification/redeem') !== -1){
                    Promise.resolve(p).then(function(){
                        setTimeout(function(){ refreshStatus(true); }, 500);
                    });
                }
            } catch(e){}
            return p;
        };
    }
}

var bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user && State.user.role){
        init();
        if(booted) clearInterval(bootInt);
    }
}, 500);

})();
