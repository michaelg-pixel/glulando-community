/**
 * glulando.de — Video Preview Patch v1.0
 * Erweitert rEl() in Preview fuer alle Video-Features
 * Laedt NACH admin-lp-builder-preview-v2.js
 */
(function() {
    if (typeof LPBuilder === 'undefined') return;
    var _openPreview = LPBuilder.openPreview;
    if (!_openPreview) return;

    LPBuilder.openPreview = function() {
        var d = LPBuilder.getData();
        (d.sections||[]).forEach(function(sec) {
            (sec.columns||[]).forEach(function(col) {
                (col.elements||[]).forEach(function(el) {
                    if (el.type === 'video') migrateUrl(el.content||{});
                });
            });
        });
        _openPreview();
        setTimeout(function() {
            var frame = document.getElementById('builder-preview-frame');
            if (!frame) return;
            var doc = frame.contentDocument || frame.contentWindow.document;
            if (doc) injectFx(doc, d);
        }, 400);
    };

    function migrateUrl(c) {
        if (!c.embedUrl && c.video_url) {
            var m;
            if ((m = (c.video_url||'').match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/))) {
                c.embedUrl = 'https://www.youtube-nocookie.com/embed/' + m[1] + '?rel=0';
                c.video_id = m[1];
            } else { c.embedUrl = c.video_url; }
        }
    }

    function injectFx(doc, data) {
        var videos = doc.querySelectorAll('iframe[src*="youtube"], iframe[src*="vimeo"], video');
        var idx = 0;
        (data.sections||[]).forEach(function(sec) {
            (sec.columns||[]).forEach(function(col) {
                (col.elements||[]).forEach(function(el) {
                    if (el.type !== 'video') return;
                    var c = el.content||{}, v = videos[idx]; idx++;
                    if (!v) return;
                    var w = v.closest('.ew') || v.parentElement;
                    if (!w) return;

                    // Thumbnail
                    if (c.autoplay_thumb && c.thumbnail) {
                        var p = v.parentElement; p.style.display = 'none';
                        var t = doc.createElement('div');
                        t.style.cssText = 'position:relative;cursor:pointer;border-radius:12px;overflow:hidden';
                        t.innerHTML = '<img src="'+esc(c.thumbnail)+'" style="width:100%;display:block;aspect-ratio:16/9;object-fit:cover"><div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.35)"><div style="width:72px;height:72px;background:rgba(255,255,255,.95);border-radius:50%;display:flex;align-items:center;justify-content:center"><div style="width:0;height:0;border-left:24px solid #1f2937;border-top:14px solid transparent;border-bottom:14px solid transparent;margin-left:4px"></div></div></div>';
                        t.onclick = function(){ t.style.display='none'; p.style.display=''; };
                        w.insertBefore(t, p);
                    }
                    // Progress
                    if (c.progress) {
                        var bar = doc.createElement('div');
                        bar.style.cssText = 'height:4px;background:#334155;overflow:hidden;margin-top:-2px';
                        bar.innerHTML = '<div style="width:0%;height:100%;background:'+(c.progress_color||'#8b5cf6')+';transition:width .3s"></div>';
                        w.appendChild(bar);
                        if (v.tagName === 'VIDEO') v.addEventListener('timeupdate', function(){ bar.firstChild.style.width=(v.duration?(v.currentTime/v.duration*100):0)+'%'; });
                    }
                    // Chapters
                    if (c.chapters && c.chapters.length) {
                        var cd = doc.createElement('div');
                        cd.style.cssText = 'display:flex;flex-wrap:wrap;gap:6px;margin-top:8px';
                        c.chapters.forEach(function(ch){ var s=doc.createElement('span'); s.style.cssText='background:#f1f5f9;padding:5px 12px;border-radius:8px;font-size:13px;cursor:pointer'; s.innerHTML='<strong style="color:#8b5cf6">'+esc(ch.time||'')+'</strong> '+esc(ch.label||''); cd.appendChild(s); });
                        w.appendChild(cd);
                    }
                    // Timed CTA
                    if (c.timed_cta) {
                        var cta = doc.createElement('div');
                        cta.style.cssText = 'margin-top:12px;text-align:center;display:none';
                        cta.innerHTML = '<a href="'+esc(c.timed_cta_url||'#')+'" style="display:inline-block;background:'+(c.timed_cta_color||'#8b5cf6')+';color:#fff;padding:16px 40px;border-radius:12px;font-weight:700;font-size:18px;text-decoration:none">'+esc(c.timed_cta_text||'Jetzt sichern')+'</a>';
                        w.appendChild(cta);
                        setTimeout(function(){ cta.style.display='block'; }, Math.min(c.timed_cta_sec||180,5)*1000);
                    }
                    // Gating
                    if (c.gating) {
                        var g = doc.createElement('div');
                        g.style.cssText = 'display:none;position:absolute;inset:0;background:rgba(0,0,0,.85);z-index:10;flex-direction:column;align-items:center;justify-content:center;border-radius:12px;color:#fff;text-align:center;padding:24px';
                        var gh = '<div style="font-size:32px;margin-bottom:8px">🔒</div><div style="font-size:20px;font-weight:700;margin-bottom:12px">'+esc(c.gating_headline||'Weiter schauen?')+'</div>';
                        if (c.gating_type==='html'||c.gating_type==='optin') gh += c.gating_html||'<p style="opacity:.7">Opt-in Formular</p>';
                        else if (c.gating_type==='cta') gh += '<a href="'+esc(c.gating_btn_url||'#')+'" style="display:inline-block;background:#8b5cf6;color:#fff;padding:14px 32px;border-radius:10px;font-weight:700;text-decoration:none">'+esc(c.gating_btn||'Freischalten')+'</a>';
                        g.innerHTML = gh;
                        var vp = v.parentElement; vp.style.position='relative'; vp.appendChild(g);
                        setTimeout(function(){ g.style.display='flex'; }, Math.min(c.gating_sec||30,5)*1000);
                    }
                });
            });
        });
    }
    function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
})();
