/**
 * member-feed-takeover.js v1.2
 * Feed-Takeover UI: Top-Belohnung (5.000 P) — eigener Post steht 7 Tage oben.
 *
 * v1.2 (24.07.2026): FIX Card-Feeds. v1.0/v1.1 suchten nur
 *      [data-post-id] + [data-user-id] + .post-actions/.wa-msg-actions —
 *      das trifft die Chat-Bubble, aber NICHT die beiden aktiven
 *      Card-Layouts. Dort heisst der Besitzer data-author-id und der
 *      Aktions-Slot .wfc-menu bzw. .cf-menu-actions. Der Button waere im
 *      Feed nie erschienen. Gleiche Lehre wie bei
 *      member-post-boost-cf-patch.js — deshalb hier direkt beide
 *      Layouts + Chat-Bubble in EINEM Script, statt einen Extra-Patch
 *      nachzuschieben.
 *
 * Bewusst getrennt von member-post-boost.js: der Takeover hat eine eigene
 * Bestaetigung (7 Tage sind eine groessere Entscheidung als 24h), einen
 * eigenen Slot-Check und ein eigenes Badge.
 *
 * Der Takeover-Rahmen wird NICHT zusaetzlich zum Boost-Rahmen gerendert:
 * ist .m-ft-active gesetzt, entfernen wir .m-pb-active, damit nicht zwei
 * Rahmen uebereinanderliegen.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var hasVoucher   = false;
var slotFree     = true;
var runningId    = 0;
var runningUntil = null;
var lastFetch    = 0;
var booted       = false;

function getMyId(){
    return (typeof State!=='undefined' && State.user) ? parseInt(State.user.id||0,10) : 0;
}
function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

/** Besitzer einer Karte/Bubble — Card-Feeds nutzen data-author-id */
function ownerOf(el){
    return parseInt(el.getAttribute('data-author-id') || el.getAttribute('data-user-id') || '0', 10);
}

function injectCSS(){
    if(document.getElementById('m-ft-css')) return;
    var s = document.createElement('style');
    s.id = 'm-ft-css';
    s.textContent = [
        '.m-ft-btn{background:none;border:none;cursor:pointer;padding:2px;font-size:14px;',
        'color:#7C3AED;line-height:1}',
        '.m-ft-btn:active{transform:scale(.9)}',
        // Aktiver Takeover: violetter Rahmen (klar getrennt vom goldenen Boost)
        '.m-ft-active{position:relative;border:2px solid transparent !important;',
        'background-image:linear-gradient(#fff,#fff),linear-gradient(135deg,#7c3aed,#c026d3);',
        'background-origin:border-box;background-clip:padding-box,border-box;',
        'box-shadow:0 0 20px rgba(124,58,237,.28)}',
        '.m-ft-star{position:absolute;top:-10px;right:14px;background:linear-gradient(135deg,#7c3aed,#c026d3);',
        'color:#fff;padding:3px 9px;border-radius:11px;font-size:11px;font-weight:700;',
        'display:flex;align-items:center;gap:4px;box-shadow:0 2px 6px rgba(124,58,237,.45);z-index:2}',
        // Modal
        '.m-ft-modal{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;',
        'display:flex;align-items:center;justify-content:center;padding:20px}',
        '.m-ft-modal-inner{background:#fff;border-radius:16px;padding:24px;max-width:380px;width:100%;',
        'box-shadow:0 12px 40px rgba(0,0,0,.3);text-align:center}',
        '.m-ft-modal h3{margin:0 0 8px;font-size:18px;font-weight:700}',
        '.m-ft-modal p{margin:0 0 16px;color:#667781;font-size:14px;line-height:1.5}',
        '.m-ft-hint{background:#f5f3ff;border-radius:10px;padding:10px 12px;margin:0 0 16px;',
        'font-size:13px;color:#5b21b6;line-height:1.45}',
        '.m-ft-actions{display:flex;gap:8px}',
        '.m-ft-modal button.m-ft-cancel,.m-ft-modal button.m-ft-confirm{flex:1;padding:12px;',
        'border-radius:10px;border:none;cursor:pointer;font-size:14px;font-weight:600;font-family:inherit}',
        '.m-ft-cancel{background:#f0f2f5;color:#3b4a54}',
        '.m-ft-confirm{background:linear-gradient(135deg,#7c3aed,#c026d3);color:#fff}',
        '@media(max-width:480px){.m-ft-modal-inner{padding:20px}.m-ft-star{right:8px;font-size:10px}}',
    ].join('');
    document.head.appendChild(s);
}

// ─── Status ────────────────────────────────────────────────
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
        '<div style="font-size:42px;margin-bottom:8px">\u2B50</div>' +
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
        btn.textContent = '\u2026';
        try{
            var res = await API.post('/posts/' + postId + '/takeover');
            modal.remove();
            if(res){
                if(typeof Toast !== 'undefined') Toast.success(res.message || 'Dein Post steht jetzt oben!');
                hasVoucher   = false;
                slotFree     = false;
                runningId    = postId;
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
            setTimeout(function(){ refreshStatus(true); }, 300);
        }
    });
}

// ─── Button einfuegen (Card-Feeds + Chat-Bubble) ───────────
function injectButtons(){
    if(!hasVoucher) return;
    var myId = getMyId();
    if(!myId) return;

    var cards = document.querySelectorAll(
        '.wfc-card[data-post-id]:not([data-ft-cf]),' +
        ' .cf-card[data-post-id]:not([data-ft-cf]),' +
        ' [data-post-id][data-user-id]:not([data-ft-cf])'
    );

    cards.forEach(function(p){
        p.setAttribute('data-ft-cf','1');
        if(ownerOf(p) !== myId) return;
        var postId = parseInt(p.getAttribute('data-post-id'),10);
        if(!postId) return;
        if(postId === runningId){ markPost(p, true); return; }

        var slot = p.querySelector('.wfc-menu') ||
                   p.querySelector('.cf-menu-actions') ||
                   p.querySelector('[data-post-actions]') ||
                   p.querySelector('.post-actions') ||
                   p.querySelector('.wa-msg-actions');
        if(!slot || slot.querySelector('.m-ft-btn')) return;

        var btn = document.createElement('button');
        btn.className = 'm-ft-btn';
        btn.type = 'button';
        btn.title = 'Beitrag der Woche einloesen (7 Tage oben)';
        btn.innerHTML = '\u2B50';
        btn.addEventListener('click', function(e){
            e.stopPropagation();
            showConfirm(postId, p);
        });
        slot.insertBefore(btn, slot.firstChild);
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
            star.innerHTML = '\u2B50 Beitrag der Woche';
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
        if(parseInt(p.getAttribute('data-post-id'),10) !== runningId) return;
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
    setInterval(function(){ refreshStatus(false); }, 60000);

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
                            // Marker loesen, damit Buttons auf bereits
                            // gescannten Karten nachtraeglich erscheinen
                            document.querySelectorAll('[data-ft-cf]').forEach(function(c){
                                c.removeAttribute('data-ft-cf');
                            });
                            refreshStatus(true).then(injectButtons);
                        }, 800);
                    }).catch(function(){});
                }
            } catch(e){}
            return p;
        };
    }
}

var bootInt = setInterval(function(){
    if(isMember()){ clearInterval(bootInt); init(); }
}, 400);
setTimeout(function(){ clearInterval(bootInt); }, 30000);

})();
