/**
 * glulando — Booking Page Design v1.0
 * Erweitert Admin-Modal um Design-Felder (Video, Texte, Logo, Template, Legal, Cookie)
 * Erweitert Public-Buchungsseite um alle Design-Elemente
 */
(function(){

const TEMPLATES = {
    classic:  {label:'Klassisch',  bg:'#FFFFFF', text:'#1e293b', accent:'#1E40AF', card:'#fff',    border:'#e2e8f0'},
    modern:   {label:'Modern',     bg:'#F8FAFC', text:'#0f172a', accent:'#6366f1', card:'#fff',    border:'#e2e8f0'},
    minimal:  {label:'Minimal',    bg:'#FAFAFA', text:'#1a1a1a', accent:'#000000', card:'#fff',    border:'#f0f0f0'},
    dark:     {label:'Dunkel',     bg:'#0f172a', text:'#f1f5f9', accent:'#818cf8', card:'#1e293b', border:'#334155'},
    warm:     {label:'Warm',       bg:'#FFFBEB', text:'#78350f', accent:'#D97706', card:'#fff',    border:'#fde68a'},
    ocean:    {label:'Ozean',      bg:'#F0FDFA', text:'#134e4a', accent:'#0d9488', card:'#fff',    border:'#99f6e4'}
};

/* ═══ 1. Admin Modal: Design-Sektion einf\u00fcgen ═══ */
var _mObs = new MutationObserver(function(muts){
    for(var m of muts) for(var n of m.addedNodes){
        if(n.nodeType!==1) continue;
        var modal = n.classList?.contains('modal-overlay') ? n.querySelector('.modal') : null;
        if(!modal) continue;
        var header = modal.querySelector('.modal-header h3');
        if(!header || (header.textContent!=='Neuer Buchungsslot' && header.textContent!=='Slot bearbeiten')) continue;
        setTimeout(function(){ injectDesignFields(modal); }, 50);
    }
});
_mObs.observe(document.body, {childList:true});

function injectDesignFields(modal){
    if(modal.querySelector('#bkd-section')) return;
    var body = modal.querySelector('.modal-body');
    if(!body) return;

    // Slot-ID finden f\u00fcr Pre-fill
    var saveBtn = modal.querySelector('#ms');
    var slotId = null;
    var editBtn = document.querySelector('.se.btn-editing');

    var sec = document.createElement('div');
    sec.id = 'bkd-section';
    sec.style.cssText = 'border:1px solid var(--border);border-radius:10px;padding:12px;margin-top:4px';
    sec.innerHTML =
        '<div style="display:flex;align-items:center;gap:6px;margin-bottom:10px;cursor:pointer" id="bkd-toggle">' +
            '<span style="font-size:15px">&#127912;</span>' +
            '<span style="font-size:13px;font-weight:600;color:var(--text)">Seiten-Design &amp; Branding</span>' +
            '<span id="bkd-arrow" style="margin-left:auto;font-size:12px;color:var(--text-muted);transition:transform .2s">&#9660;</span>' +
        '</div>' +
        '<div id="bkd-fields" style="display:flex;flex-direction:column;gap:8px">' +
            /* Template */
            '<div><label class="bkd-l">Template</label>' +
            '<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:6px" id="bkd-tpl">' +
                Object.entries(TEMPLATES).map(function(e){
                    return '<button type="button" class="bkd-tpl-btn" data-tpl="' + e[0] + '" style="padding:8px;border:2px solid var(--border);border-radius:8px;cursor:pointer;text-align:center;font-size:11px;font-weight:600;background:' + e[1].bg + ';color:' + e[1].text + ';transition:all .15s">' + e[1].label + '</button>';
                }).join('') +
            '</div></div>' +
            /* Logo */
            '<div><label class="bkd-l">Logo-URL</label><input id="bkd-logo" class="form-input" placeholder="https://... (optional)"></div>' +
            /* Video */
            '<div><label class="bkd-l">Video-URL (YouTube/Vimeo/MP4)</label><input id="bkd-video" class="form-input" placeholder="https://youtube.com/watch?v=..."></div>' +
            /* Text oben */
            '<div><label class="bkd-l">Text oberhalb (Headline/Intro)</label><textarea id="bkd-above" class="form-textarea" rows="2" placeholder="z.B. Buche jetzt dein kostenloses Erstgespr\u00e4ch!"></textarea></div>' +
            /* Text unten */
            '<div><label class="bkd-l">Text unterhalb (CTA/Hinweis)</label><textarea id="bkd-below" class="form-textarea" rows="2" placeholder="z.B. Limitierte Pl\u00e4tze verf\u00fcgbar..."></textarea></div>' +
            /* Legal */
            '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">' +
                '<div><label class="bkd-l">Impressum-URL</label><input id="bkd-impr" class="form-input" placeholder="https://..."></div>' +
                '<div><label class="bkd-l">Datenschutz-URL</label><input id="bkd-dsgvo" class="form-input" placeholder="https://..."></div>' +
            '</div>' +
            /* Cookie */
            '<div style="display:flex;align-items:center;gap:8px"><input type="checkbox" id="bkd-cookie" checked><label style="font-size:12px;color:var(--text)">Cookie-Banner anzeigen (DSGVO)</label></div>' +
        '</div>';
    body.appendChild(sec);

    // Toggle
    var open = true;
    sec.querySelector('#bkd-toggle').addEventListener('click', function(){
        open = !open;
        sec.querySelector('#bkd-fields').style.display = open ? 'flex' : 'none';
        sec.querySelector('#bkd-arrow').style.transform = open ? '' : 'rotate(-90deg)';
    });

    // Template buttons
    var selTpl = 'classic';
    sec.querySelectorAll('.bkd-tpl-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
            selTpl = btn.dataset.tpl;
            sec.querySelectorAll('.bkd-tpl-btn').forEach(function(b){ b.style.borderColor = 'var(--border)'; b.style.boxShadow = 'none'; });
            btn.style.borderColor = TEMPLATES[selTpl].accent;
            btn.style.boxShadow = '0 0 0 2px ' + TEMPLATES[selTpl].accent + '40';
        });
    });

    // Label styling
    if(!document.getElementById('bkd-css')){
        var st = document.createElement('style'); st.id = 'bkd-css';
        st.textContent = '.bkd-l{font-size:12px;font-weight:500;display:block;margin-bottom:3px;color:var(--text)}';
        document.head.appendChild(st);
    }

    // Patch save button
    if(saveBtn){
        var origClick = saveBtn.onclick;
        saveBtn.onclick = async function(){
            // Inject design fields into the body before save
            var mBody = modal.querySelector('.modal-body');
            // Add hidden inputs that the original save reads
            ['bkd-logo','bkd-video','bkd-above','bkd-below','bkd-impr','bkd-dsgvo'].forEach(function(id){
                var existing = mBody.querySelector('#' + id + '-h');
                if(existing) existing.remove();
            });

            // We need to intercept the API call — override API.post/patch temporarily
            var _origPost = API.post, _origPatch = API.patch;
            var designData = {
                logo_url: sec.querySelector('#bkd-logo').value || null,
                video_url: sec.querySelector('#bkd-video').value || null,
                text_above: sec.querySelector('#bkd-above').value || null,
                text_below: sec.querySelector('#bkd-below').value || null,
                template: selTpl,
                legal_impressum_url: sec.querySelector('#bkd-impr').value || null,
                legal_datenschutz_url: sec.querySelector('#bkd-dsgvo').value || null,
                cookie_banner: sec.querySelector('#bkd-cookie').checked ? 1 : 0
            };

            API.post = function(url, body){
                if(url === '/admin/booking/slots') Object.assign(body, designData);
                return _origPost.call(API, url, body);
            };
            API.patch = function(url, body){
                if(url.startsWith('/admin/booking/slots/')) Object.assign(body, designData);
                return _origPatch.call(API, url, body);
            };

            if(origClick) await origClick();

            API.post = _origPost;
            API.patch = _origPatch;
        };
    }
}

/* ═══ 2. Public Booking Page: Design-Elemente rendern ═══ */
var _pubInt = setInterval(function(){
    if(!location.pathname.startsWith('/booking/')) return;
    var wrap = document.getElementById('bk-wrap');
    if(!wrap || wrap.dataset.designed) return;
    wrap.dataset.designed = '1';

    // Slot-Info aus globalem Kontext holen (API-Response)
    var slug = location.pathname.split('/booking/')[1];
    if(!slug) return;

    API.get('/booking/' + slug + '/available').then(function(r){
        if(!r?.slot_info) return;
        var info = r.slot_info;
        var tpl = TEMPLATES[info.template] || TEMPLATES.classic;
        var page = wrap.closest('[style*="max-width"]') || wrap.parentElement;

        // Template-Farben anwenden
        if(info.template && info.template !== 'classic'){
            page.style.background = tpl.bg;
            page.style.minHeight = '100vh';
            wrap.style.background = tpl.card;
            wrap.style.borderColor = tpl.border;
            wrap.querySelectorAll('h1,h2,h3').forEach(function(h){ h.style.color = tpl.text; });
        }

        // Logo oberhalb
        if(info.logo_url){
            var logo = document.createElement('div');
            logo.style.cssText = 'text-align:center;margin-bottom:16px';
            logo.innerHTML = '<img src="' + H.esc(info.logo_url) + '" style="max-height:48px;max-width:180px;object-fit:contain" alt="Logo">';
            wrap.parentElement.insertBefore(logo, wrap);
        }

        // Text oberhalb
        if(info.text_above){
            var above = document.createElement('div');
            above.style.cssText = 'text-align:center;margin-bottom:14px;font-size:18px;font-weight:700;line-height:1.4;color:' + tpl.text;
            above.textContent = info.text_above;
            wrap.parentElement.insertBefore(above, wrap);
        }

        // Video
        if(info.video_url){
            var vidWrap = document.createElement('div');
            vidWrap.style.cssText = 'margin-bottom:16px;border-radius:12px;overflow:hidden;aspect-ratio:16/9;background:#000';
            var src = info.video_url;
            if(src.includes('youtube.com/watch')){
                var vid = new URL(src).searchParams.get('v');
                vidWrap.innerHTML = '<iframe src="https://www.youtube-nocookie.com/embed/' + vid + '" style="width:100%;height:100%;border:none" allowfullscreen></iframe>';
            } else if(src.includes('youtu.be/')){
                vidWrap.innerHTML = '<iframe src="https://www.youtube-nocookie.com/embed/' + src.split('youtu.be/')[1].split('?')[0] + '" style="width:100%;height:100%;border:none" allowfullscreen></iframe>';
            } else if(src.includes('vimeo.com')){
                var vId = src.match(/vimeo\.com\/(\d+)/)?.[1];
                if(vId) vidWrap.innerHTML = '<iframe src="https://player.vimeo.com/video/' + vId + '" style="width:100%;height:100%;border:none" allowfullscreen></iframe>';
            } else {
                vidWrap.innerHTML = '<video src="' + H.esc(src) + '" controls style="width:100%;height:100%;object-fit:cover"></video>';
            }
            wrap.parentElement.insertBefore(vidWrap, wrap);
        }

        // Text unterhalb
        if(info.text_below){
            var below = document.createElement('div');
            below.style.cssText = 'text-align:center;margin-top:14px;font-size:14px;line-height:1.5;color:' + tpl.text + ';opacity:.8';
            below.textContent = info.text_below;
            wrap.parentElement.appendChild(below);
        }

        // Legal Footer
        if(info.legal_impressum_url || info.legal_datenschutz_url){
            var footer = document.createElement('div');
            footer.style.cssText = 'text-align:center;margin-top:16px;padding:12px 0;font-size:11px;color:#94a3b8;border-top:1px solid ' + tpl.border;
            var links = [];
            if(info.legal_impressum_url) links.push('<a href="' + H.esc(info.legal_impressum_url) + '" target="_blank" style="color:#94a3b8;text-decoration:underline">Impressum</a>');
            if(info.legal_datenschutz_url) links.push('<a href="' + H.esc(info.legal_datenschutz_url) + '" target="_blank" style="color:#94a3b8;text-decoration:underline">Datenschutz</a>');
            footer.innerHTML = links.join(' &middot; ');
            wrap.parentElement.appendChild(footer);
        }

        // Cookie Banner (Cal.com / Boolabs Style)
        if(info.cookie_banner && !sessionStorage.getItem('bk_cookie_ok')){
            var cookie = document.createElement('div');
            cookie.id = 'bkd-cookie-banner';
            cookie.style.cssText = 'position:fixed;bottom:0;left:0;right:0;z-index:9999;padding:0;animation:bkdSlideUp .4s ease';
            cookie.innerHTML =
                '<div style="max-width:520px;margin:0 auto 16px;padding:16px 20px;border-radius:14px;background:#fff;border:1px solid #e2e8f0;box-shadow:0 -4px 24px rgba(0,0,0,.1);display:flex;align-items:center;gap:14px">' +
                    '<div style="flex-shrink:0;font-size:22px">&#127850;</div>' +
                    '<div style="flex:1;min-width:0">' +
                        '<div style="font-size:13px;font-weight:600;color:#1e293b;margin-bottom:2px">Wir nutzen Cookies</div>' +
                        '<div style="font-size:11px;color:#64748b;line-height:1.4">Diese Seite verwendet Cookies f\u00fcr die Terminbuchung. ' +
                        (info.legal_datenschutz_url ? '<a href="' + H.esc(info.legal_datenschutz_url) + '" target="_blank" style="color:#6366f1;text-decoration:underline">Mehr erfahren</a>' : '') +
                        '</div>' +
                    '</div>' +
                    '<div style="display:flex;gap:6px;flex-shrink:0">' +
                        '<button id="bkd-ck-ok" style="padding:7px 16px;border-radius:8px;border:none;background:#1e293b;color:#fff;font-size:12px;font-weight:600;cursor:pointer;transition:background .15s">OK</button>' +
                        '<button id="bkd-ck-no" style="padding:7px 12px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;color:#64748b;font-size:12px;cursor:pointer;transition:all .15s">Ablehnen</button>' +
                    '</div>' +
                '</div>';
            document.body.appendChild(cookie);

            cookie.querySelector('#bkd-ck-ok').addEventListener('click', function(){
                sessionStorage.setItem('bk_cookie_ok', '1');
                cookie.style.animation = 'bkdSlideDown .3s ease forwards';
                setTimeout(function(){ cookie.remove(); }, 350);
            });
            cookie.querySelector('#bkd-ck-no').addEventListener('click', function(){
                sessionStorage.setItem('bk_cookie_ok', '0');
                cookie.style.animation = 'bkdSlideDown .3s ease forwards';
                setTimeout(function(){ cookie.remove(); }, 350);
            });
        }
    }).catch(function(){});
}, 600);

/* ═══ 3. CSS Animations ═══ */
if(!document.getElementById('bkd-anim-css')){
    var st = document.createElement('style'); st.id = 'bkd-anim-css';
    st.textContent = [
        '@keyframes bkdSlideUp{from{transform:translateY(100%);opacity:0}to{transform:translateY(0);opacity:1}}',
        '@keyframes bkdSlideDown{from{transform:translateY(0);opacity:1}to{transform:translateY(100%);opacity:0}}',
        '@media(max-width:640px){',
        '  #bkd-cookie-banner>div{margin:0 8px 8px!important;padding:14px 16px!important;flex-direction:column;text-align:center;gap:10px!important}',
        '  #bkd-cookie-banner>div>div:last-child{width:100%;justify-content:center}',
        '}'
    ].join('\n');
    document.head.appendChild(st);
}

/* ═══ 4. Cleanup bei Navigation ═══ */
var _lastP = '';
setInterval(function(){
    var p = location.pathname;
    if(p !== _lastP && !p.startsWith('/booking/')){
        var ck = document.getElementById('bkd-cookie-banner');
        if(ck) ck.remove();
    }
    _lastP = p;
}, 500);

})();
