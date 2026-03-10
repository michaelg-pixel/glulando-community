/**
 * glulando.de — Video Preview Patch v1.5
 * Sticky PiP: MOVES real video (keeps playing), position from settings
 */
(function() {
    if (typeof LPBuilder === 'undefined') return;
    var _openPreview = LPBuilder.openPreview;
    if (!_openPreview) return;

    LPBuilder.openPreview = function() {
        var d = LPBuilder.getData();
        (d.sections||[]).forEach(function(sec){(sec.columns||[]).forEach(function(col){(col.elements||[]).forEach(function(el){
            if(el.type==='video') migrateUrl(el.content||{});
        });});});
        _openPreview();
        setTimeout(function(){
            var frame=document.getElementById('builder-preview-frame');
            if(!frame)return;
            var doc=frame.contentDocument||frame.contentWindow.document;
            if(doc){injectStyles(doc);injectFx(doc,d);}
        },600);
    };

    function migrateUrl(c) {
        var O=location.origin||'https://glulando.de';
        if(!c.embedUrl&&c.video_url){
            var m;
            if((m=(c.video_url||'').match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/)))
                {c.embedUrl='https://www.youtube-nocookie.com/embed/'+m[1]+'?rel=0&modestbranding=1&playsinline=1&enablejsapi=1&origin='+encodeURIComponent(O);c.video_id=m[1];}
            else c.embedUrl=c.video_url;
        }
        if(c.video_type==='youtube'&&c.embedUrl&&c.embedUrl.indexOf('enablejsapi')===-1)
            c.embedUrl+=(c.embedUrl.indexOf('?')>-1?'&':'?')+'enablejsapi=1';
    }

    function getThumb(c){
        if(c.thumbnail)return c.thumbnail;
        if(c.video_type==='youtube'&&c.video_id)return 'https://img.youtube.com/vi/'+c.video_id+'/maxresdefault.jpg';
        return '';
    }

    function pauseVideo(v) {
        if(!v) return;
        if(v.tagName==='VIDEO'){ v.pause(); return; }
        if(v.tagName==='IFRAME'){
            try{ v.contentWindow.postMessage(JSON.stringify({event:'command',func:'pauseVideo',args:[]}),'*'); }catch(e){}
            try{ v.contentWindow.postMessage(JSON.stringify({method:'pause'}),'*'); }catch(e){}
        }
    }

    function posStyle(pos){
        var s='position:fixed;z-index:9999;width:320px;border-radius:12px;overflow:hidden;box-shadow:0 8px 30px rgba(0,0,0,.5);transition:opacity .3s;';
        switch(pos){
            case 'bottom-left':  return s+'bottom:20px;left:20px;';
            case 'top-right':    return s+'top:20px;right:20px;';
            case 'top-left':     return s+'top:20px;left:20px;';
            default:             return s+'bottom:20px;right:20px;';
        }
    }

    function injectStyles(doc) {
        var s=doc.createElement('style');
        s.textContent=
            '.vfx-play{width:80px;height:80px;background:rgba(255,255,255,.95);border-radius:50%;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 25px rgba(0,0,0,.4);animation:vp 2s ease-in-out infinite;position:relative;cursor:pointer}'
            +'.vfx-play::before{content:"";position:absolute;inset:-8px;border-radius:50%;border:3px solid rgba(255,255,255,.5);animation:vr 2s ease-out infinite}'
            +'.vfx-play-tri{width:0;height:0;border-left:28px solid #1f2937;border-top:16px solid transparent;border-bottom:16px solid transparent;margin-left:6px}'
            +'@keyframes vp{0%,100%{transform:scale(1)}50%{transform:scale(1.08)}}'
            +'@keyframes vr{0%{transform:scale(1);opacity:.6}100%{transform:scale(1.4);opacity:0}}'
            +'.vfx-gate-form{background:rgba(255,255,255,.12);backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);border:1px solid rgba(255,255,255,.2);border-radius:16px;padding:24px;max-width:400px;width:90%}'
            +'.vfx-gate-form input[type="text"],.vfx-gate-form input[type="email"]{width:100%;padding:10px 14px;border:1px solid rgba(255,255,255,.3);border-radius:8px;background:rgba(255,255,255,.1);color:#fff;font-size:14px;margin-bottom:8px;outline:none}'
            +'.vfx-gate-form input::placeholder{color:rgba(255,255,255,.5)}'
            +'.vfx-gate-form button[type="submit"],.vfx-gate-form .btn{width:100%;padding:12px;border:none;border-radius:10px;background:#8b5cf6;color:#fff;font-weight:700;font-size:15px;cursor:pointer}'
            +'.vfx-gate-form label{color:rgba(255,255,255,.8);font-size:13px;display:block;margin-bottom:4px}'
            +'.vfx-pip-close{position:absolute;top:6px;right:6px;z-index:10;width:28px;height:28px;background:rgba(0,0,0,.7);color:#fff;border:none;border-radius:50%;cursor:pointer;font-size:14px;display:flex;align-items:center;justify-content:center}'
            +'@media(max-width:480px){.vfx-pip-wrap{width:200px!important}}';
        doc.head.appendChild(s);
    }

    function injectFx(doc,data) {
        var videos=doc.querySelectorAll('iframe[src*="youtube"],iframe[src*="vimeo"],iframe[src*="nocookie"],video');
        var idx=0;
        var stickyItems=[];
        (data.sections||[]).forEach(function(sec){(sec.columns||[]).forEach(function(col){(col.elements||[]).forEach(function(el){
            if(el.type!=='video')return;
            var c=el.content||{},v=videos[idx];idx++;
            if(!v)return;
            var w=v.closest('.ew')||v.parentElement;
            if(!w)return;
            var thumb=getThumb(c);

            // Thumbnail + Play-Button
            if(c.autoplay_thumb&&thumb){
                var p=v.parentElement;p.style.display='none';
                var t=doc.createElement('div');
                t.style.cssText='position:relative;cursor:pointer;border-radius:12px;overflow:hidden';
                t.innerHTML='<img src="'+esc(thumb)+'" style="width:100%;display:block;aspect-ratio:16/9;object-fit:cover">'
                    +'<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.3)">'
                    +'<div class="vfx-play"><div class="vfx-play-tri"></div></div></div>';
                t.onclick=function(){t.style.display='none';p.style.display='';};
                w.insertBefore(t,p);
            }

            // Progress bar
            if(c.progress){
                var bar=doc.createElement('div');
                bar.style.cssText='height:4px;background:#334155;overflow:hidden';
                bar.innerHTML='<div style="width:0%;height:100%;background:'+(c.progress_color||'#8b5cf6')+';transition:width .3s"></div>';
                w.appendChild(bar);
                if(v.tagName==='VIDEO')v.addEventListener('timeupdate',function(){bar.firstChild.style.width=(v.duration?(v.currentTime/v.duration*100):0)+'%';});
            }

            // Chapters
            if(c.chapters&&c.chapters.length){
                var cd=doc.createElement('div');cd.style.cssText='display:flex;flex-wrap:wrap;gap:6px;margin-top:10px';
                c.chapters.forEach(function(ch){var s2=doc.createElement('span');s2.style.cssText='background:#f1f5f9;padding:6px 14px;border-radius:8px;font-size:13px;cursor:pointer;transition:background .2s';s2.innerHTML='<strong style="color:#8b5cf6">'+esc(ch.time||'')+'</strong> '+esc(ch.label||'');s2.onmouseover=function(){s2.style.background='#e2e8f0'};s2.onmouseout=function(){s2.style.background='#f1f5f9'};cd.appendChild(s2);});
                w.appendChild(cd);
            }

            // Timed CTA
            if(c.timed_cta){
                var ctaSec=parseInt(c.timed_cta_sec)||180;
                var cta=doc.createElement('div');cta.style.cssText='margin-top:12px;text-align:center;display:none';
                cta.innerHTML='<a href="'+esc(c.timed_cta_url||'#')+'" style="display:inline-block;background:'+(c.timed_cta_color||'#8b5cf6')+';color:#fff;padding:16px 40px;border-radius:12px;font-weight:700;font-size:18px;text-decoration:none;box-shadow:0 4px 15px rgba(139,92,246,.4)">'+esc(c.timed_cta_text||'Jetzt sichern')+'</a>';
                w.appendChild(cta);
                setTimeout(function(){cta.style.display='block';},ctaSec*1000);
            }

            // Gating + Pause
            if(c.gating){
                var gateSec=parseInt(c.gating_sec)||30;
                var vp2=v.parentElement;vp2.style.position='relative';
                var g=doc.createElement('div');
                g.style.cssText='display:none;position:absolute;inset:0;z-index:10;border-radius:12px;overflow:hidden';
                var bgImg=thumb?'background-image:url('+esc(thumb)+');background-size:cover;background-position:center;':'background:#1e293b;';
                g.innerHTML='<div style="position:absolute;inset:0;'+bgImg+'filter:blur(8px) brightness(0.35);transform:scale(1.1)"></div>'
                    +'<div style="position:relative;z-index:1;display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;color:#fff;text-align:center;padding:20px">'
                    +'<div style="font-size:32px;margin-bottom:8px">🔒</div>'
                    +'<div style="font-size:18px;font-weight:700;margin-bottom:16px">'+esc(c.gating_headline||'Weiter schauen?')+'</div>'
                    +(c.gating_html?'<div class="vfx-gate-form">'+c.gating_html+'</div>'
                      :c.gating_type==='cta'?'<a href="'+esc(c.gating_btn_url||'#')+'" style="display:inline-block;background:#8b5cf6;color:#fff;padding:14px 32px;border-radius:10px;font-weight:700;font-size:16px;text-decoration:none">'+esc(c.gating_btn||'Freischalten')+'</a>'
                      :'<p style="opacity:.7;font-size:14px">Opt-in Formular</p>')
                    +'</div>';
                vp2.appendChild(g);
                var vRef=v;
                setTimeout(function(){g.style.display='block';pauseVideo(vRef);},gateSec*1000);
            }

            // Sticky PiP — collect for scroll handler
            if(c.sticky){
                stickyItems.push({
                    wrapper: w,
                    videoParent: v.parentElement,
                    video: v,
                    position: c.sticky_position || 'bottom-right',
                    active: false,
                    pip: null,
                    placeholder: null
                });
            }
        });});});

        // ─── Sticky PiP: MOVE real element (video keeps playing) ───
        if(stickyItems.length){
            doc.defaultView.addEventListener('scroll',function(){
                stickyItems.forEach(function(item){
                    var rect=item.wrapper.getBoundingClientRect();
                    var outOfView=rect.bottom<-20;

                    if(outOfView&&!item.active){
                        // Create placeholder to keep layout
                        var ph=doc.createElement('div');
                        ph.style.cssText='aspect-ratio:16/9;background:#0f172a;border-radius:12px;display:flex;align-items:center;justify-content:center;color:#64748b;font-size:13px';
                        ph.innerHTML='<span>📌 Video spielt im Mini-Player</span>';
                        item.videoParent.parentElement.insertBefore(ph, item.videoParent);
                        item.placeholder=ph;

                        // Create PiP container
                        var pip=doc.createElement('div');
                        pip.className='vfx-pip-wrap';
                        pip.style.cssText=posStyle(item.position);
                        var close=doc.createElement('button');
                        close.className='vfx-pip-close';close.innerHTML='✕';
                        close.onclick=function(){
                            // Move video back
                            if(item.placeholder){item.placeholder.parentElement.insertBefore(item.videoParent,item.placeholder);item.placeholder.remove();item.placeholder=null;}
                            pip.remove();item.active=false;item.pip=null;
                        };
                        pip.appendChild(close);

                        // MOVE the real video element (not clone!)
                        item.video.style.cssText='width:100%;display:block;aspect-ratio:16/9';
                        if(item.video.tagName==='IFRAME'){item.video.style.position='static';item.video.style.height='180px';}
                        pip.appendChild(item.videoParent);
                        doc.body.appendChild(pip);
                        item.pip=pip;item.active=true;
                    }
                    else if(!outOfView&&item.active){
                        // Move video back to original spot
                        if(item.placeholder){
                            item.placeholder.parentElement.insertBefore(item.videoParent, item.placeholder);
                            item.placeholder.remove();item.placeholder=null;
                        }
                        // Restore iframe style
                        if(item.video.tagName==='IFRAME'){item.video.style.cssText='position:absolute;inset:0;width:100%;height:100%';}
                        if(item.pip){item.pip.remove();item.pip=null;}
                        item.active=false;
                    }
                });
            },{passive:true});
        }
    }
    function esc(s){return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
})();
