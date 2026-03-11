/**
 * glulando.de — Video Element FX v2.0
 * v2.0: Thumbnail fallback hqdefault + onerror handler
 * v1.9: Base64-Encoding fuer gating_html (Cloudflare WAF bypass)
 */
(function() {
    var E = window.LPBuilderElements, S = window.LPBuilderSettings;
    if (!E || !S) return;

    var ORIGIN = location.origin || 'https://glulando.de';

    function b64enc(str){try{return btoa(unescape(encodeURIComponent(str||'')));}catch(e){return '';}}
    function b64dec(str){if(!str)return '';try{return decodeURIComponent(escape(atob(str)));}catch(e){return str;}}
    function isB64(str){if(!str||str.length<4)return false;return /^[A-Za-z0-9+/=]+$/.test(str)&&str.indexOf('<')===-1;}
    function getGatingHtml(c){var v=c.gating_html||'';return isB64(v)?b64dec(v):v;}
    function setGatingHtml(c,raw){c.gating_html=b64enc(raw);c.gating_html_raw=raw;}

    function parseVideoUrl(url) {
        if (!url) return { embedUrl:'',video_id:'',video_type:'youtube',thumb:'' };
        var m,type='youtube',id='',embed=url,thumb='';
        if ((m = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/|youtube-nocookie\.com\/embed\/)([a-zA-Z0-9_-]{11})/))) {
            id=m[1]; type='youtube';
            embed='https://www.youtube-nocookie.com/embed/'+id+'?rel=0&modestbranding=1&playsinline=1&enablejsapi=1&origin='+encodeURIComponent(ORIGIN);
            thumb='https://img.youtube.com/vi/'+id+'/hqdefault.jpg';
        } else if ((m = url.match(/vimeo\.com\/(?:video\/)?(\d+)/))) {
            id=m[1]; type='vimeo'; embed='https://player.vimeo.com/video/'+id;
        } else if (url.indexOf('mediadelivery.net')>-1||url.indexOf('bunny')>-1) { type='bunny'; }
        else if (url.match(/\.mp4(\?|$)/i)) { type='mp4'; }
        return { embedUrl:embed, video_id:id, video_type:type, thumb:thumb };
    }

    function secToTime(s){s=parseInt(s)||0;var m=Math.floor(s/60),ss=s%60;return String(m).padStart(2,'0')+':'+String(ss).padStart(2,'0');}
    function timeToSec(t){var p=(t||'0:00').split(':');return(parseInt(p[0])||0)*60+(parseInt(p[1])||0);}

    function migrate(c) {
        var defs={video_type:'youtube',embedUrl:'',video_id:'',video_url:'',
            thumbnail:'',autoplay_thumb:true,autoplay_muted:false,
            gating:false,gating_sec:30,gating_type:'optin',
            gating_headline:'Weiter schauen?',gating_btn:'Jetzt freischalten',gating_btn_url:'#',gating_html:'',gating_redirect:'',
            sticky:false,sticky_position:'bottom-right',
            timed_cta:false,timed_cta_sec:180,timed_cta_text:'Jetzt sichern',timed_cta_url:'#',timed_cta_color:'#8b5cf6',
            progress:false,progress_color:'#8b5cf6',chapters:[]};
        for(var k in defs){if(c[k]===undefined)c[k]=defs[k];}
        if(c.video_type==='youtube'&&c.video_id&&!c.thumbnail)
            c.thumbnail='https://img.youtube.com/vi/'+c.video_id+'/hqdefault.jpg';
        // Fix maxresdefault → hqdefault if stored
        if(c.thumbnail&&c.thumbnail.indexOf('/maxresdefault.')>-1)
            c.thumbnail=c.thumbnail.replace('/maxresdefault.','/hqdefault.');
        if(c.video_type==='youtube'&&c.video_id&&!c.autoplay_thumb)
            c.autoplay_thumb=true;
        if(c.video_type==='youtube'&&c.embedUrl&&c.embedUrl.indexOf('enablejsapi')===-1)
            c.embedUrl=c.embedUrl+(c.embedUrl.indexOf('?')>-1?'&':'?')+'enablejsapi=1';
        return c;
    }

    function getThumb(c) {
        if (c.thumbnail) return c.thumbnail;
        if (c.video_type==='youtube'&&c.video_id) return 'https://img.youtube.com/vi/'+c.video_id+'/hqdefault.jpg';
        return '';
    }

    /** onerror fallback chain for YT thumbnails */
    function thumbErr(vid){return vid?'this.onerror=null;this.src="https://img.youtube.com/vi/'+vid+'/0.jpg"':''; }

    var _create = E.create;
    E.create = function(type) {
        if (type!=='video') return _create(type);
        return {id:'e_'+Math.random().toString(36).substr(2,6),type:'video',content:migrate({}),styles:{borderRadius:'12px'}};
    };

    var _render = E.render;
    E.render = function(el) {
        if (el.type!=='video') return _render(el);
        var c=migrate(el.content||{}), s=el.styles||{}, br=s.borderRadius||'12px';
        var hasUrl=c.embedUrl||c.video_id||c.video_url;
        if (!hasUrl) return emptyState();
        var thumb = getThumb(c);
        var html = '<div class="lp-video-fx" style="border-radius:'+br+';overflow:hidden;background:#000;position:relative">';
        if (c.autoplay_thumb && thumb) {
            html += '<div style="position:relative;cursor:pointer"><img src="'+esc(thumb)+'" style="width:100%;display:block;aspect-ratio:16/9;object-fit:cover" onerror="'+thumbErr(c.video_id)+'"><div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.3)"><div class="lp-vfx-play-btn"><div class="lp-vfx-play-icon"></div></div></div></div>';
        } else if (c.autoplay_muted && (c.video_type==='mp4'||c.video_type==='bunny')) {
            html += '<video src="'+esc(c.embedUrl)+'" style="width:100%;aspect-ratio:16/9;display:block" muted autoplay loop playsinline></video><div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;pointer-events:none"><div class="lp-vfx-play-btn" style="opacity:.7"><div class="lp-vfx-play-icon"></div></div><div style="position:absolute;bottom:12px;left:50%;transform:translateX(-50%);background:rgba(0,0,0,.6);color:#fff;padding:4px 12px;border-radius:20px;font-size:11px">🔇 Klicke fuer Ton</div></div>';
        } else { html += videoEmbed(c); }
        var badges=[], tb={youtube:'YouTube',vimeo:'Vimeo',bunny:'Bunny.net',mp4:'MP4'}[c.video_type||'youtube'];
        badges.push(bdg('#475569',tb));
        if(c.gating) badges.push(bdg('#ef4444','🔒 '+secToTime(c.gating_sec)));
        if(c.sticky){var posLbl={'bottom-right':'↘','bottom-left':'↙','top-right':'↗','top-left':'↖'}[c.sticky_position||'bottom-right']||'↘';badges.push(bdg('#3b82f6','📌 PiP '+posLbl));}
        if(c.timed_cta) badges.push(bdg('#8b5cf6','🎯 '+secToTime(c.timed_cta_sec)));
        if(c.progress) badges.push(bdg('#10b981','📊'));
        if(c.chapters&&c.chapters.length) badges.push(bdg('#f59e0b','📑 '+c.chapters.length));
        html += '<div style="display:flex;flex-wrap:wrap;gap:4px;padding:6px 8px;background:#0f172a">'+badges.join('')+'</div>';
        if(c.progress) html += '<div style="height:4px;background:#334155"><div style="width:35%;height:100%;background:'+(c.progress_color||'#8b5cf6')+'"></div></div>';
        html += '</div>';
        if(c.gating) {
            var rawHtml = getGatingHtml(c);
            html += '<div style="margin-top:8px;position:relative;border-radius:12px;overflow:hidden">';
            if(thumb) html += '<img src="'+esc(thumb)+'" style="width:100%;display:block;aspect-ratio:16/9;object-fit:cover;filter:blur(6px) brightness(0.4)" onerror="'+thumbErr(c.video_id)+'">';
            else html += '<div style="aspect-ratio:16/9;background:#1e293b"></div>';
            html += '<div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;color:#fff;text-align:center;padding:20px"><div style="font-size:28px;margin-bottom:6px">🔒</div><div style="font-size:16px;font-weight:700;margin-bottom:4px">'+esc(c.gating_headline||'')+'</div><div style="font-size:11px;opacity:.6;margin-bottom:8px">nach '+secToTime(c.gating_sec)+' · '+({optin:'Opt-in',cta:'CTA',blur:'Blur',html:'HTML'}[c.gating_type]||'')+'</div>';
            if(rawHtml) html += '<div style="background:rgba(255,255,255,.12);backdrop-filter:blur(10px);border:1px solid rgba(255,255,255,.2);border-radius:12px;padding:14px;max-width:360px;width:100%;font-size:12px;color:#e2e8f0">📝 Formular eingebettet</div>';
            html += '</div></div>';
        }
        if(c.chapters&&c.chapters.length) { html += '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">'; c.chapters.forEach(function(ch){html+='<span style="background:#f1f5f9;padding:4px 10px;border-radius:6px;font-size:12px;cursor:pointer"><strong style="color:var(--primary,#8b5cf6)">'+esc(ch.time||'0:00')+'</strong> '+esc(ch.label||'')+'</span>';}); html += '</div>'; }
        if(c.timed_cta) html += '<div style="margin-top:8px;padding:10px;background:linear-gradient(135deg,'+(c.timed_cta_color||'#8b5cf6')+',#6d28d9);border-radius:10px;text-align:center;opacity:.7"><div style="font-size:11px;color:rgba(255,255,255,.7)">nach '+secToTime(c.timed_cta_sec)+'</div><span style="background:#fff;color:#1f2937;padding:8px 20px;border-radius:8px;font-weight:700;font-size:14px;display:inline-block;margin-top:4px">'+esc(c.timed_cta_text||'CTA')+'</span></div>';
        return html;
    };

    function bdg(bg,t){return '<span class="lp-vfx-badge" style="background:'+bg+'">'+t+'</span>';}
    function videoEmbed(c) {
        var src=c.embedUrl||'',type=c.video_type||'youtube';
        if(type==='youtube'&&c.video_id) {
            src='https://www.youtube-nocookie.com/embed/'+c.video_id+'?rel=0&modestbranding=1&playsinline=1&enablejsapi=1&origin='+encodeURIComponent(ORIGIN);
            c.embedUrl=src;
        }
        if(type==='bunny'||type==='mp4') return '<video src="'+esc(src)+'" style="width:100%;aspect-ratio:16/9;display:block" controls playsinline></video>';
        return '<div style="position:relative;padding-bottom:56.25%"><iframe src="'+esc(src)+'" style="position:absolute;inset:0;width:100%;height:100%" frameborder="0" referrerpolicy="strict-origin-when-cross-origin" allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture;web-share" allowfullscreen></iframe></div>';
    }
    function emptyState(){return '<div style="border:2px dashed #cbd5e1;border-radius:12px;padding:40px 20px;text-align:center;color:#94a3b8"><i class="fas fa-film" style="font-size:36px;margin-bottom:8px;display:block"></i><div style="font-weight:600;margin-bottom:4px">Video hinzufuegen</div><div style="font-size:12px">YouTube · Vimeo · Bunny.net · MP4</div></div>';}

    var _showEl = S.showElement;
    S.showElement = function(el,si,ci,ei) {
        _showEl(el,si,ci,ei); if(el.type!=='video') return;
        migrate(el.content||{}); S._cur={si:si,ci:ci,ei:ei,el:el};
        var panel=document.querySelector('#builder-settings .b-set-body'), h=document.querySelector('#builder-settings .b-set-header');
        if(h) h.innerHTML='<i class="fas fa-film"></i> Video Pro <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if(panel) panel.innerHTML=videoPanel(el.content,el.styles||{});
    };

    function videoPanel(c,s) {
        var rawHtml = getGatingHtml(c);
        var h='';
        h+='<div class="b-set-label">📹 Video-Quelle</div>';
        h+=sel('Typ',c.video_type||'youtube',[['youtube','YouTube'],['vimeo','Vimeo'],['bunny','Bunny.net'],['mp4','MP4 / Upload']],'video_type');
        h+='<div class="b-set-group"><label>Video URL</label><input type="text" value="'+esc(c.video_url||c.embedUrl||'')+'" placeholder="youtube.com/watch?v=..." onchange="VideoFX.setUrl(this.value)"></div>';
        h+='<div class="b-set-group"><label>Video hochladen (MP4)</label><input type="file" accept="video/mp4,video/webm" onchange="VideoFX.uploadVideo(this)"></div>';
        if(c.embedUrl) h+='<div class="b-set-group"><p class="b-set-hint" style="color:#10b981">✓ '+esc(c.embedUrl).substring(0,55)+'</p></div>';
        h+='<div class="b-set-label">🖼️ Darstellung</div>';
        h+=cb('Thumbnail + Play-Button',c.autoplay_thumb,'autoplay_thumb');
        if(c.video_type==='mp4'||c.video_type==='bunny') h+=cb('Stumm abspielen',c.autoplay_muted,'autoplay_muted');
        if(c.autoplay_thumb){var th=getThumb(c);if(th) h+='<div class="b-set-group"><img src="'+esc(th)+'" style="width:100%;border-radius:8px;max-height:100px;object-fit:cover" onerror="'+thumbErr(c.video_id)+'"></div>';h+='<div class="b-set-group"><label>Eigenes Thumbnail</label><input type="text" value="'+esc(c.thumbnail||'')+'" onchange="VideoFX.setField(\'thumbnail\',this.value)"></div><div class="b-set-group"><input type="file" accept="image/*" onchange="VideoFX.uploadThumb(this)"></div>';}
        h+='<div class="b-set-label">📊 Fortschrittsbalken</div>'+cb('Farbbalken',c.progress,'progress');
        if(c.progress) h+=colf('Farbe',c.progress_color||'#8b5cf6','progress_color');
        h+='<div class="b-set-label">📌 Sticky Video</div>'+cb('Mini-Player beim Scrollen',c.sticky,'sticky');
        if(c.sticky){
            h+=sel('Position',c.sticky_position||'bottom-right',[['bottom-right','↘ Unten rechts'],['bottom-left','↙ Unten links'],['top-right','↗ Oben rechts'],['top-left','↖ Oben links']],'sticky_position');
            h+='<div class="b-set-group"><p class="b-set-hint" style="background:#eff6ff;padding:8px 10px;border-radius:8px;color:#1d4ed8;font-size:11px">📌 Video spielt im Mini-Player weiter wenn der Besucher runterscrollt</p></div>';
        }
        h+='<div class="b-set-label">🔒 Video-Gating</div>'+cb('Video sperren + pausieren',c.gating,'gating');
        if(c.gating){
            h+='<div class="b-set-group"><p class="b-set-hint" style="background:#eff6ff;padding:8px 10px;border-radius:8px;color:#1d4ed8;font-size:11px">⏸️ Video wird <strong>pausiert</strong> wenn das Overlay erscheint</p></div>';
            h+=timeField('Sperren bei',c.gating_sec||30,'gating_sec');
            h+=sel('Overlay-Typ',c.gating_type||'optin',[['optin','Opt-in Formular'],['cta','CTA Button'],['blur','Blur + Text'],['html','Raw HTML']],'gating_type');
            h+='<div class="b-set-group"><label>Headline</label><input type="text" value="'+esc(c.gating_headline||'')+'" onchange="VideoFX.setField(\'gating_headline\',this.value)"></div>';
            if(c.gating_type==='cta'){h+='<div class="b-set-group"><label>Button</label><input type="text" value="'+esc(c.gating_btn||'')+'" onchange="VideoFX.setField(\'gating_btn\',this.value)"></div><div class="b-set-group"><label>Button-URL</label><input type="text" value="'+esc(c.gating_btn_url||'')+'" onchange="VideoFX.setField(\'gating_btn_url\',this.value)"></div>';}
            if(c.gating_type==='optin'||c.gating_type==='html'){h+='<div class="b-set-group"><label>Autoresponder / Raw HTML</label><textarea id="vfx-gating-html" rows="6" style="font-family:monospace;font-size:11px" placeholder="Quentn, KlickTipp, Mailchimp...">'+esc(rawHtml)+'</textarea><p class="b-set-hint">Formular ueber Video-Standbild (Blur). Wird Base64-codiert gespeichert (Cloudflare-kompatibel).</p></div>';
                setTimeout(function(){var ta=document.getElementById('vfx-gating-html');if(ta)ta.addEventListener('change',function(){VideoFX.setGatingHtml(this.value);});},50);
            }
            h+='<div class="b-set-group"><label>Redirect nach Eintrag</label><input type="text" value="'+esc(c.gating_redirect||'')+'" placeholder="https://seite.de/danke" onchange="VideoFX.setField(\'gating_redirect\',this.value)"><p class="b-set-hint">Leer = Video weiter · URL = Danke-Seite</p></div>';
        }
        h+='<div class="b-set-label">🎯 Timed CTA</div>'+cb('CTA nach Zeitpunkt',c.timed_cta,'timed_cta');
        if(c.timed_cta){h+=timeField('Nach',c.timed_cta_sec||180,'timed_cta_sec');h+='<div class="b-set-group"><label>Text</label><input type="text" value="'+esc(c.timed_cta_text||'')+'" onchange="VideoFX.setField(\'timed_cta_text\',this.value)"></div><div class="b-set-group"><label>URL</label><input type="text" value="'+esc(c.timed_cta_url||'')+'" onchange="VideoFX.setField(\'timed_cta_url\',this.value)"></div>';h+=colf('Farbe',c.timed_cta_color||'#8b5cf6','timed_cta_color');}
        h+='<div class="b-set-label">📑 Kapitel</div>';
        (c.chapters||[]).forEach(function(ch,i){h+='<div style="display:flex;gap:4px;margin-bottom:4px"><input type="text" value="'+esc(ch.time||'')+'" placeholder="2:30" style="width:56px" onchange="VideoFX.updateChapter('+i+',\'time\',this.value)"><input type="text" value="'+esc(ch.label||'')+'" placeholder="Kapitel" style="flex:1" onchange="VideoFX.updateChapter('+i+',\'label\',this.value)"><button onclick="VideoFX.removeChapter('+i+')" style="color:#ef4444;background:none;border:none;cursor:pointer"><i class="fas fa-times"></i></button></div>';});
        h+='<button class="b-set-btn-sm" onclick="VideoFX.addChapter()"><i class="fas fa-plus"></i> Kapitel</button>';
        h+='<div class="b-set-label">🎨 Stil</div><div class="b-set-group"><label>Rundung: <strong id="vfx-br">'+(parseInt(s.borderRadius)||12)+'px</strong></label><input type="range" min="0" max="24" value="'+(parseInt(s.borderRadius)||12)+'" class="b-slider" oninput="document.getElementById(\'vfx-br\').textContent=this.value+\'px\';LPBuilderSettings.updateEl(\'styles\',\'borderRadius\',this.value+\'px\')"></div>';
        return h;
    }
    function timeField(l,sec,k){var t=secToTime(sec);return '<div class="b-set-group"><label>'+l+' <strong>'+t+'</strong> ('+sec+'s)</label><div style="display:flex;gap:6px;align-items:center"><input type="text" value="'+t+'" placeholder="mm:ss" style="width:70px;text-align:center;font-family:monospace" onchange="VideoFX.setTime(\''+k+'\',this.value)"><input type="range" min="0" max="1800" value="'+sec+'" style="flex:1" oninput="var v=+this.value;this.previousElementSibling.value=VideoFX.secToTime(v);VideoFX.setField(\''+k+'\',v)"></div></div>';}
    function sel(l,v,opts,k){return '<div class="b-set-group"><label>'+l+'</label><select onchange="VideoFX.setField(\''+k+'\',this.value);VideoFX.refresh()">'+opts.map(function(o){return '<option value="'+o[0]+'"'+(o[0]===v?' selected':'')+'>'+o[1]+'</option>';}).join('')+'</select></div>';}
    function cb(l,v,k){return '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer"><input type="checkbox" '+(v?'checked':'')+' onchange="VideoFX.toggle(\''+k+'\',this.checked)"> '+l+'</label></div>';}
    function colf(l,v,k){var cv=(v||'#8b5cf6');if(cv.length>7)cv=cv.substring(0,7);return '<div class="b-set-group"><label>'+l+'</label><div style="display:flex;gap:6px"><input type="color" value="'+cv+'" style="width:44px;height:36px" onchange="VideoFX.setField(\''+k+'\',this.value)"><input type="text" value="'+esc(v)+'" style="flex:1" onchange="VideoFX.setField(\''+k+'\',this.value)"></div></div>';}
    function esc(s){return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
    function getEl(){var d=LPBuilder.getData(),c=S._cur||{};return d.sections[c.si]&&d.sections[c.si].columns[c.ci]&&d.sections[c.si].columns[c.ci].elements[c.ei];}

    window.VideoFX = {
        secToTime:secToTime,
        b64dec:b64dec,
        getGatingHtml:getGatingHtml,
        refresh:function(){var el=getEl(),c=S._cur;if(el&&c){LPBuilder.render();S.showElement(el,c.si,c.ci,c.ei);}},
        toggle:function(k,v){var el=getEl();if(el){el.content[k]=v;this.refresh();}},
        setField:function(k,v){var el=getEl();if(el){el.content[k]=v;LPBuilder.render();}},
        setGatingHtml:function(raw){var el=getEl();if(el){setGatingHtml(el.content,raw);LPBuilder.render();}},
        setTime:function(k,v){var el=getEl();if(el){el.content[k]=timeToSec(v);this.refresh();}},
        setUrl:function(url){var el=getEl();if(!el)return;var p=parseVideoUrl(url);el.content.video_url=url;el.content.embedUrl=p.embedUrl;el.content.video_id=p.video_id;el.content.video_type=p.video_type;if(p.thumb)el.content.thumbnail=p.thumb;if(p.video_type==='youtube'||p.video_type==='vimeo')el.content.autoplay_thumb=true;this.refresh();},
        autoThumb:function(){var el=getEl();if(!el||!el.content.video_id)return;el.content.thumbnail='https://img.youtube.com/vi/'+el.content.video_id+'/hqdefault.jpg';this.refresh();},
        updateChapter:function(i,k,v){var el=getEl();if(el&&el.content.chapters[i]){el.content.chapters[i][k]=v;this.refresh();}},
        addChapter:function(){var el=getEl();if(el){(el.content.chapters=el.content.chapters||[]).push({time:'0:00',label:'Kapitel'});this.refresh();}},
        removeChapter:function(i){var el=getEl();if(el){el.content.chapters.splice(i,1);this.refresh();}},
        uploadThumb:async function(inp){var f=inp.files[0];if(!f)return;var u=await this._upload(f,'landing_page');if(u){var el=getEl();if(el)el.content.thumbnail=u;this.refresh();}},
        uploadVideo:async function(inp){var f=inp.files[0];if(!f)return;if(f.size>200*1024*1024){Toast.error('Max 200 MB');return;}Toast.info('Uploading...');var u=await this._upload(f,'video');if(u){var el=getEl();if(el){el.content.video_url=u;el.content.embedUrl=u;el.content.video_type='mp4';}Toast.success('Hochgeladen!');this.refresh();}},
        _upload:async function(file,purpose){var fd=new FormData();fd.append('file',file);fd.append('purpose',purpose);try{var h={};if(window.State&&State.token)h['Authorization']='Bearer '+State.token;var r=await fetch('/api/v1/admin/upload/image',{method:'POST',headers:h,body:fd,credentials:'include'});if(r.status===401&&window.API&&API.refreshToken){if(await API.refreshToken())return this._upload(file,purpose);return null;}var j=await r.json();return(j.data&&j.data.url)||j.url||null;}catch(e){Toast.error('Upload-Fehler');return null;}}
    };

    var sty=document.createElement('style');
    sty.textContent='.lp-vfx-badge{display:inline-block;color:#fff;font-size:10px;font-weight:600;padding:2px 8px;border-radius:4px;white-space:nowrap}.b-set-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:#8b5cf6;padding:12px 0 4px;border-top:1px solid #e2e8f0;margin-top:8px}.b-set-label:first-child{border-top:none;margin-top:0}.lp-vfx-play-btn{width:80px;height:80px;background:rgba(255,255,255,.95);border-radius:50%;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 25px rgba(0,0,0,.4);animation:lp-vfx-pulse 2s ease-in-out infinite;position:relative}.lp-vfx-play-btn::before{content:"";position:absolute;inset:-8px;border-radius:50%;border:3px solid rgba(255,255,255,.5);animation:lp-vfx-ring 2s ease-out infinite}.lp-vfx-play-icon{width:0;height:0;border-left:28px solid #1f2937;border-top:16px solid transparent;border-bottom:16px solid transparent;margin-left:6px}@keyframes lp-vfx-pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.08)}}@keyframes lp-vfx-ring{0%{transform:scale(1);opacity:.6}100%{transform:scale(1.4);opacity:0}}';
    document.head.appendChild(sty);
})();
