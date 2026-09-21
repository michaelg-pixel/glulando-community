/**
 * glulando — Booking Page Design v2.1
 * v2.1: Meta-Tracking (Pixel-ID + Conversions-API-Token) im Bearbeiten-Dialog (Abschnitt 5)
 * v2.0: Upload-Buttons f\u00fcr Logo/Bild/Video mit Credit-Berechnung
 * v1.0: URL-Felder, Templates, Legal, Cookie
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

const UPLOAD_COSTS = {logo: 1, image: 2, video: 5};

/* ═══ Upload Helper ═══ */
async function uploadFile(file, type){
    var fd = new FormData();
    fd.append('file', file);
    fd.append('type', 'booking_' + type);
    var endpoint = (type === 'video') ? '/upload/media' : '/upload/image';
    try {
        var res = await fetch('/api/v1' + endpoint, {
            method: 'POST', body: fd,
            headers: {'Authorization': 'Bearer ' + (localStorage.getItem('gl_token') || '')}
        });
        var json = await res.json();
        if(json.success || json.data?.url) return json.data?.url || json.url;
        Toast.error(json.message || 'Upload fehlgeschlagen');
        return null;
    } catch(e){ Toast.error('Upload-Fehler'); return null; }
}

function buildUploadRow(id, label, accept, type, costKey){
    var cost = UPLOAD_COSTS[costKey] || 1;
    return '<div style="margin-bottom:2px">' +
        '<label class="bkd-l">' + label + ' <span style="font-size:10px;color:#6366f1;font-weight:600">(' + cost + ' Credit' + (cost>1?'s':'') + ')</span></label>' +
        '<div style="display:flex;gap:6px;align-items:center">' +
            '<input id="' + id + '" class="form-input" style="flex:1;font-size:12px" placeholder="https://... oder hochladen" readonly>' +
            '<label style="padding:7px 12px;border-radius:8px;background:var(--primary,#1E40AF);color:#fff;font-size:11px;font-weight:600;cursor:pointer;white-space:nowrap;display:flex;align-items:center;gap:4px;transition:opacity .15s">' +
                '<span style="font-size:13px">&#128228;</span> Upload' +
                '<input type="file" accept="' + accept + '" data-target="' + id + '" data-type="' + type + '" data-cost="' + costKey + '" class="bkd-file-input" style="display:none">' +
            '</label>' +
            '<button type="button" class="bkd-clear-btn" data-target="' + id + '" style="width:28px;height:28px;border-radius:6px;border:1px solid var(--border);background:var(--bg-input);color:#ef4444;font-size:14px;cursor:pointer;display:none;align-items:center;justify-content:center" title="Entfernen">&times;</button>' +
        '</div>' +
        '<div id="' + id + '-preview" style="margin-top:4px;display:none"></div>' +
    '</div>';
}

/* ═══ 1. Admin Modal: Design-Sektion ═══ */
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
            /* Logo Upload */
            buildUploadRow('bkd-logo', 'Logo', 'image/png,image/jpeg,image/webp,image/svg+xml', 'image', 'logo') +
            /* Cover Image Upload */
            buildUploadRow('bkd-cover', 'Titelbild', 'image/png,image/jpeg,image/webp', 'image', 'image') +
            /* Video Upload */
            buildUploadRow('bkd-video', 'Video', 'video/mp4,video/webm', 'video', 'video') +
            /* Text oben */
            '<div><label class="bkd-l">Text oberhalb (Headline)</label><textarea id="bkd-above" class="form-textarea" rows="2" placeholder="z.B. Buche jetzt dein kostenloses Erstgespr\u00e4ch!"></textarea></div>' +
            /* Text unten */
            '<div><label class="bkd-l">Text unterhalb (CTA)</label><textarea id="bkd-below" class="form-textarea" rows="2" placeholder="z.B. Limitierte Pl\u00e4tze verf\u00fcgbar..."></textarea></div>' +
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

    // File Upload Handlers
    sec.querySelectorAll('.bkd-file-input').forEach(function(inp){
        inp.addEventListener('change', async function(){
            var file = inp.files[0];
            if(!file) return;
            var target = inp.dataset.target;
            var type = inp.dataset.type;
            var costKey = inp.dataset.cost;
            var cost = UPLOAD_COSTS[costKey] || 1;
            var maxSize = type === 'video' ? 100*1024*1024 : 5*1024*1024;

            if(file.size > maxSize){
                Toast.error(type === 'video' ? 'Max 100 MB f\u00fcr Videos' : 'Max 5 MB f\u00fcr Bilder');
                inp.value = ''; return;
            }

            // Upload-Label als Loading
            var label = inp.parentElement;
            var origHtml = label.innerHTML;
            label.innerHTML = '<span class="bkd-spinner"></span> L\u00e4dt...<input type="file" style="display:none">';
            label.style.opacity = '0.6';
            label.style.pointerEvents = 'none';

            var url = await uploadFile(file, type === 'video' ? 'video' : (costKey === 'logo' ? 'logo' : 'image'));

            label.innerHTML = origHtml;
            label.style.opacity = '1';
            label.style.pointerEvents = '';
            // Re-bind change event on new input
            var newInp = label.querySelector('input[type=file]');
            if(newInp){ newInp.dataset.target = target; newInp.dataset.type = type; newInp.dataset.cost = costKey; newInp.addEventListener('change', arguments.callee); }

            if(!url) return;

            // Set URL
            var urlField = document.getElementById(target);
            if(urlField) urlField.value = url;

            // Show preview
            showPreview(target, url, type);

            // Show clear button
            var clearBtn = sec.querySelector('.bkd-clear-btn[data-target="' + target + '"]');
            if(clearBtn) clearBtn.style.display = 'flex';

            Toast.success('Hochgeladen! (-' + cost + ' Credit' + (cost>1?'s':'') + ')');
        });
    });

    // Clear buttons
    sec.querySelectorAll('.bkd-clear-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
            var target = btn.dataset.target;
            var urlField = document.getElementById(target);
            if(urlField) urlField.value = '';
            var preview = document.getElementById(target + '-preview');
            if(preview){ preview.style.display = 'none'; preview.innerHTML = ''; }
            btn.style.display = 'none';
        });
    });

    // Pre-fill from existing cover_image_url in main modal
    var existingImg = modal.querySelector('#sf-img');
    if(existingImg && existingImg.value){
        var cover = document.getElementById('bkd-cover');
        if(cover){ cover.value = existingImg.value; showPreview('bkd-cover', existingImg.value, 'image'); }
        var clearBtn = sec.querySelector('.bkd-clear-btn[data-target="bkd-cover"]');
        if(clearBtn) clearBtn.style.display = 'flex';
    }

    // Patch save button
    var saveBtn = modal.querySelector('#ms');
    if(saveBtn){
        var origClick = saveBtn.onclick;
        saveBtn.onclick = async function(){
            var _origPost = API.post, _origPatch = API.patch;
            var coverUrl = sec.querySelector('#bkd-cover')?.value || null;
            var designData = {
                logo_url: sec.querySelector('#bkd-logo').value || null,
                cover_image_url: coverUrl,
                video_url: sec.querySelector('#bkd-video').value || null,
                text_above: sec.querySelector('#bkd-above').value || null,
                text_below: sec.querySelector('#bkd-below').value || null,
                template: selTpl,
                legal_impressum_url: sec.querySelector('#bkd-impr').value || null,
                legal_datenschutz_url: sec.querySelector('#bkd-dsgvo').value || null,
                cookie_banner: sec.querySelector('#bkd-cookie').checked ? 1 : 0
            };

            API.post = function(url, body){
                if(url === '/admin/booking/slots'){
                    Object.assign(body, designData);
                    if(coverUrl) body.cover_image_url = coverUrl;
                }
                return _origPost.call(API, url, body);
            };
            API.patch = function(url, body){
                if(url.startsWith('/admin/booking/slots/')){
                    Object.assign(body, designData);
                    if(coverUrl) body.cover_image_url = coverUrl;
                }
                return _origPatch.call(API, url, body);
            };

            if(origClick) await origClick();
            API.post = _origPost;
            API.patch = _origPatch;
        };
    }
}

function showPreview(targetId, url, type){
    var preview = document.getElementById(targetId + '-preview');
    if(!preview) return;
    preview.style.display = 'block';
    if(type === 'video'){
        if(url.includes('youtube') || url.includes('youtu.be')){
            preview.innerHTML = '<div style="font-size:11px;color:#22c55e">&#9989; Video-URL gesetzt</div>';
        } else {
            preview.innerHTML = '<video src="' + H.esc(url) + '" style="width:100%;max-height:120px;border-radius:8px;object-fit:cover" controls></video>';
        }
    } else {
        preview.innerHTML = '<img src="' + H.esc(url) + '" style="height:48px;border-radius:8px;object-fit:contain;border:1px solid var(--border)">';
    }
}

/* ═══ 2. Public Booking Page: Design rendern ═══ */
var _pubInt = setInterval(function(){
    if(!location.pathname.startsWith('/booking/')) return;
    var wrap = document.getElementById('bk-wrap');
    if(!wrap || wrap.dataset.designed) return;
    wrap.dataset.designed = '1';

    var slug = location.pathname.split('/booking/')[1];
    if(!slug) return;

    API.get('/booking/' + slug + '/available').then(function(r){
        if(!r?.slot_info) return;
        var info = r.slot_info;
        var tpl = TEMPLATES[info.template] || TEMPLATES.classic;
        var page = wrap.closest('[style*="max-width"]') || wrap.parentElement;

        if(info.template && info.template !== 'classic'){
            page.style.background = tpl.bg;
            page.style.minHeight = '100vh';
            wrap.style.background = tpl.card;
            wrap.style.borderColor = tpl.border;
            wrap.querySelectorAll('h1,h2,h3').forEach(function(h){ h.style.color = tpl.text; });
        }

        if(info.logo_url){
            var logo = document.createElement('div');
            logo.style.cssText = 'text-align:center;margin-bottom:16px';
            logo.innerHTML = '<img src="' + H.esc(info.logo_url) + '" style="max-height:48px;max-width:180px;object-fit:contain" alt="Logo">';
            wrap.parentElement.insertBefore(logo, wrap);
        }

        if(info.text_above){
            var above = document.createElement('div');
            above.style.cssText = 'text-align:center;margin-bottom:14px;font-size:18px;font-weight:700;line-height:1.4;color:' + tpl.text;
            above.textContent = info.text_above;
            wrap.parentElement.insertBefore(above, wrap);
        }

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

        if(info.text_below){
            var below = document.createElement('div');
            below.style.cssText = 'text-align:center;margin-top:14px;font-size:14px;line-height:1.5;color:' + tpl.text + ';opacity:.8';
            below.textContent = info.text_below;
            wrap.parentElement.appendChild(below);
        }

        if(info.legal_impressum_url || info.legal_datenschutz_url){
            var footer = document.createElement('div');
            footer.style.cssText = 'text-align:center;margin-top:16px;padding:12px 0;font-size:11px;color:#94a3b8;border-top:1px solid ' + tpl.border;
            var links = [];
            if(info.legal_impressum_url) links.push('<a href="' + H.esc(info.legal_impressum_url) + '" target="_blank" style="color:#94a3b8;text-decoration:underline">Impressum</a>');
            if(info.legal_datenschutz_url) links.push('<a href="' + H.esc(info.legal_datenschutz_url) + '" target="_blank" style="color:#94a3b8;text-decoration:underline">Datenschutz</a>');
            footer.innerHTML = links.join(' &middot; ');
            wrap.parentElement.appendChild(footer);
        }

        if(info.cookie_banner && !sessionStorage.getItem('bk_cookie_ok')){
            var cookie = document.createElement('div');
            cookie.id = 'bkd-cookie-banner';
            cookie.style.cssText = 'position:fixed;bottom:0;left:0;right:0;z-index:9999;animation:bkdSlideUp .4s ease';
            cookie.innerHTML =
                '<div style="max-width:520px;margin:0 auto 16px;padding:16px 20px;border-radius:14px;background:#fff;border:1px solid #e2e8f0;box-shadow:0 -4px 24px rgba(0,0,0,.1);display:flex;align-items:center;gap:14px">' +
                    '<div style="flex-shrink:0;font-size:22px">&#127850;</div>' +
                    '<div style="flex:1;min-width:0">' +
                        '<div style="font-size:13px;font-weight:600;color:#1e293b;margin-bottom:2px">Wir nutzen Cookies</div>' +
                        '<div style="font-size:11px;color:#64748b;line-height:1.4">F\u00fcr die Terminbuchung. ' +
                        (info.legal_datenschutz_url ? '<a href="' + H.esc(info.legal_datenschutz_url) + '" target="_blank" style="color:#6366f1;text-decoration:underline">Mehr erfahren</a>' : '') +
                        '</div>' +
                    '</div>' +
                    '<div style="display:flex;gap:6px;flex-shrink:0">' +
                        '<button id="bkd-ck-ok" style="padding:7px 16px;border-radius:8px;border:none;background:#1e293b;color:#fff;font-size:12px;font-weight:600;cursor:pointer">OK</button>' +
                        '<button id="bkd-ck-no" style="padding:7px 12px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;color:#64748b;font-size:12px;cursor:pointer">Ablehnen</button>' +
                    '</div>' +
                '</div>';
            document.body.appendChild(cookie);
            cookie.querySelector('#bkd-ck-ok').addEventListener('click', function(){
                sessionStorage.setItem('bk_cookie_ok','1');
                cookie.style.animation='bkdSlideDown .3s ease forwards';
                setTimeout(function(){cookie.remove();},350);
            });
            cookie.querySelector('#bkd-ck-no').addEventListener('click', function(){
                sessionStorage.setItem('bk_cookie_ok','0');
                cookie.style.animation='bkdSlideDown .3s ease forwards';
                setTimeout(function(){cookie.remove();},350);
            });
        }
    }).catch(function(){});
}, 600);

/* ═══ 3. CSS ═══ */
if(!document.getElementById('bkd-anim-css')){
    var st = document.createElement('style'); st.id = 'bkd-anim-css';
    st.textContent = [
        '@keyframes bkdSlideUp{from{transform:translateY(100%);opacity:0}to{transform:translateY(0);opacity:1}}',
        '@keyframes bkdSlideDown{from{transform:translateY(0);opacity:1}to{transform:translateY(100%);opacity:0}}',
        '.bkd-l{font-size:12px;font-weight:500;display:block;margin-bottom:3px;color:var(--text)}',
        '.bkd-spinner{display:inline-block;width:12px;height:12px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:spin .6s linear infinite}',
        '@keyframes spin{to{transform:rotate(360deg)}}',
        '@media(max-width:640px){',
        '  #bkd-cookie-banner>div{margin:0 8px 8px!important;padding:14px 16px!important;flex-direction:column;text-align:center;gap:10px!important}',
        '  #bkd-cookie-banner>div>div:last-child{width:100%;justify-content:center}',
        '  #bkd-tpl{grid-template-columns:repeat(2,1fr)!important}',
        '}'
    ].join('\n');
    document.head.appendChild(st);
}

/* ═══ 4. Cleanup ═══ */
var _lastP = '';
setInterval(function(){
    var p = location.pathname;
    if(p !== _lastP && !p.startsWith('/booking/')){
        var ck = document.getElementById('bkd-cookie-banner');
        if(ck) ck.remove();
    }
    _lastP = p;
}, 500);

/* ═══ 5. Meta-Tracking im Bearbeiten-Dialog ═══
 * Pixel-ID und Conversions-API-Token pro Terminseite. Nur beim Bearbeiten, weil der
 * Server die Felder ueber PATCH speichert. Gesendet wird nur, was geaendert wurde.
 * Der Token wird nie angezeigt, nur ob einer hinterlegt ist.
 */
var _bkMetaPending = null;

function bkmHandleNode(n){
    if(n.nodeType !== 1 || !n.classList || !n.classList.contains('modal-overlay')) return;
    var modal = n.querySelector('.modal');
    var header = modal ? modal.querySelector('.modal-header h3') : null;
    if(!header) return;
    _bkMetaPending = null;
    if(header.textContent === 'Slot bearbeiten') setTimeout(function(){ injectMetaFields(modal); }, 80);
    else if(header.textContent === 'Neuer Buchungsslot') setTimeout(function(){ injectMetaHint(modal); }, 80);
}

new MutationObserver(function(muts){
    for(var m of muts) for(var n of m.addedNodes) bkmHandleNode(n);
}).observe(document.body, {childList:true});

function injectMetaHint(modal){
    var body = modal.querySelector('.modal-body');
    if(!body || modal.querySelector('#bkm-section')) return;
    var hint = document.createElement('div');
    hint.id = 'bkm-section';
    hint.style.cssText = 'border:1px dashed var(--border);border-radius:10px;padding:10px 12px;font-size:12px;color:var(--text-muted)';
    hint.textContent = 'Meta-Tracking (Pixel und Conversions API) richtest du nach dem Erstellen \u00fcber \u201eBearbeiten\u201c ein.';
    body.appendChild(hint);
}

function injectMetaFields(modal){
    var body = modal.querySelector('.modal-body');
    var slugInp = modal.querySelector('#sf-sl');
    if(!body || !slugInp || modal.querySelector('#bkm-section')) return;

    var sec = document.createElement('div');
    sec.id = 'bkm-section';
    sec.style.cssText = 'border:1px solid var(--border);border-radius:10px;padding:12px;margin-top:4px;display:flex;flex-direction:column;gap:8px';
    sec.innerHTML =
        '<div style="font-size:13px;font-weight:600;color:var(--text)">&#128202; Meta-Tracking</div>' +
        '<div><label class="bkd-l">Meta-Pixel-ID</label><input id="bkm-pixel" class="form-input" inputmode="numeric" placeholder="z.B. 1633440674139110"></div>' +
        '<div><label class="bkd-l">Conversions-API-Zugriffsschl\u00fcssel</label><input id="bkm-token" type="password" class="form-input" autocomplete="new-password" placeholder="Kein Schl\u00fcssel hinterlegt"></div>' +
        '<label id="bkm-clear-wrap" style="display:none;align-items:center;gap:8px;font-size:12px;color:var(--text)"><input type="checkbox" id="bkm-clear"> Hinterlegten Schl\u00fcssel entfernen</label>' +
        '<div style="font-size:11px;color:var(--text-muted);line-height:1.5">Der Pixel l\u00e4dt nur, wenn der Cookie-Banner aktiv ist und der Besucher zustimmt. Leere Pixel-ID schaltet das Tracking ab.</div>';
    body.appendChild(sec);

    var initialPixel = '';
    API.get('/admin/booking/slots').then(function(r){
        var s = ((r && r.slots) || []).find(function(x){ return x.booking_page_slug === slugInp.value; });
        if(!s) return;
        initialPixel = s.meta_pixel_id || '';
        sec.querySelector('#bkm-pixel').value = initialPixel;
        if(s.has_meta_capi_token){
            sec.querySelector('#bkm-token').placeholder = 'Schl\u00fcssel hinterlegt \u2013 leer lassen zum Beibehalten';
            sec.querySelector('#bkm-clear-wrap').style.display = 'flex';
        }
    }).catch(function(){});

    // Capture-Phase am Dialog: laeuft vor dem Speichern-Handler des Dialogs
    modal.addEventListener('click', function(e){
        if(!e.target.closest || !e.target.closest('#ms')) return;
        var meta = {};
        var px = sec.querySelector('#bkm-pixel').value.trim();
        if(px !== '' && !/^\d{5,20}$/.test(px)){
            e.preventDefault(); e.stopPropagation();
            Toast.error('Die Meta-Pixel-ID darf nur aus Ziffern bestehen');
            return;
        }
        if(px !== initialPixel) meta.meta_pixel_id = px;
        var tk = sec.querySelector('#bkm-token').value.trim();
        if(tk) meta.meta_capi_token = tk;
        if(sec.querySelector('#bkm-clear').checked) meta.meta_capi_token_clear = true;
        _bkMetaPending = Object.keys(meta).length ? meta : null;
    }, true);
}

function bkmPatchApi(){
    if(typeof API === 'undefined' || API.__bkMetaAdmin) return false;
    API.__bkMetaAdmin = true;
    var _patch = API.patch.bind(API);
    API.patch = function(url, body){
        if(_bkMetaPending && typeof url === 'string' && /^\/admin\/booking\/slots\/\d+$/.test(url)){
            body = Object.assign({}, body || {}, _bkMetaPending);
            _bkMetaPending = null;
        }
        return _patch(url, body);
    };
    return true;
}
if(!bkmPatchApi()){
    var _bkmTry = 0;
    var _bkmInt = setInterval(function(){
        if(bkmPatchApi() || ++_bkmTry > 40 || (typeof API !== 'undefined' && API.__bkMetaAdmin)) clearInterval(_bkmInt);
    }, 250);
}

})();
