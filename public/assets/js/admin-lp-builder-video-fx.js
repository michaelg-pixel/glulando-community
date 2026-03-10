/**
 * glulando.de — Video Element FX v1.2
 * 7 Features: Gating, Sticky PiP, Timed CTA, Custom Thumbnail,
 * Progress Bar, Bunny/MP4, Kapitelmarker + Video Upload + Optin Raw Code
 */
(function() {
    var E = window.LPBuilderElements, S = window.LPBuilderSettings;
    if (!E || !S) return;

    // ─── URL Parser ───
    function parseVideoUrl(url) {
        if (!url) return { embedUrl:'', video_id:'', video_type:'youtube', thumb:'' };
        var m, type='youtube', id='', embed=url, thumb='';
        if ((m = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/|youtube-nocookie\.com\/embed\/)([a-zA-Z0-9_-]{11})/))) {
            id=m[1]; type='youtube'; embed='https://www.youtube-nocookie.com/embed/'+id+'?rel=0';
            thumb='https://img.youtube.com/vi/'+id+'/maxresdefault.jpg';
        } else if ((m = url.match(/vimeo\.com\/(?:video\/)?(\d+)/))) {
            id=m[1]; type='vimeo'; embed='https://player.vimeo.com/video/'+id;
        } else if (url.indexOf('mediadelivery.net')>-1||url.indexOf('bunny')>-1) {
            type='bunny';
        } else if (url.match(/\.mp4(\?|$)/i)) {
            type='mp4';
        }
        return { embedUrl:embed, video_id:id, video_type:type, thumb:thumb };
    }

    // ─── Seconds ↔ mm:ss ───
    function secToTime(s) { s=parseInt(s)||0; var m=Math.floor(s/60),ss=s%60; return String(m).padStart(2,'0')+':'+String(ss).padStart(2,'0'); }
    function timeToSec(t) { var p=(t||'0:00').split(':'); return (parseInt(p[0])||0)*60+(parseInt(p[1])||0); }

    // ─── Migrate old elements ───
    function migrate(c) {
        if (c._migrated) return c;
        var defs = { video_type:'youtube',embedUrl:'',video_id:'',video_url:'',
            thumbnail:'',autoplay_thumb:false, gating:false,gating_sec:30,gating_type:'optin',
            gating_headline:'Weiter schauen?',gating_btn:'Jetzt freischalten',gating_btn_url:'#',gating_html:'',
            sticky:false, timed_cta:false,timed_cta_sec:180,timed_cta_text:'Jetzt sichern',timed_cta_url:'#',timed_cta_color:'#8b5cf6',
            progress:false,progress_color:'#8b5cf6', chapters:[] };
        for (var k in defs) { if (c[k]===undefined) c[k]=defs[k]; }
        c._migrated=true;
        return c;
    }

    // ─── Override create() ───
    var _create = E.create;
    E.create = function(type) {
        if (type !== 'video') return _create(type);
        return { id:'e_'+Math.random().toString(36).substr(2,6), type:'video',
            content: { video_type:'youtube',embedUrl:'',video_id:'',video_url:'',
                thumbnail:'',autoplay_thumb:false, gating:false,gating_sec:30,gating_type:'optin',
                gating_headline:'Weiter schauen?',gating_btn:'Jetzt freischalten',gating_btn_url:'#',gating_html:'',
                sticky:false, timed_cta:false,timed_cta_sec:180,timed_cta_text:'Jetzt sichern',timed_cta_url:'#',timed_cta_color:'#8b5cf6',
                progress:false,progress_color:'#8b5cf6', chapters:[] },
            styles:{ borderRadius:'12px' } };
    };

    // ─── Override render() ───
    var _render = E.render;
    E.render = function(el) {
        if (el.type !== 'video') return _render(el);
        var c = migrate(el.content||{}), s = el.styles||{};
        var br = s.borderRadius||'12px';
        var hasUrl = c.embedUrl||c.video_id||c.video_url;
        if (!hasUrl) return emptyState();
        var html = '<div class="lp-video-fx" style="border-radius:'+br+';overflow:hidden;background:#000">';
        if (c.autoplay_thumb && c.thumbnail) {
            html += '<div style="position:relative;cursor:pointer">'
                + '<img src="'+esc(c.thumbnail)+'" style="width:100%;display:block;aspect-ratio:16/9;object-fit:cover">'
                + '<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.35)">'
                + '<div style="width:72px;height:72px;background:rgba(255,255,255,.95);border-radius:50%;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 20px rgba(0,0,0,.3)">'
                + '<div style="width:0;height:0;border-left:24px solid #1f2937;border-top:14px solid transparent;border-bottom:14px solid transparent;margin-left:4px"></div>'
                + '</div></div></div>';
        } else { html += videoEmbed(c); }
        // Badges
        var badges=[], tb={youtube:'YouTube',vimeo:'Vimeo',bunny:'Bunny.net',mp4:'MP4'}[c.video_type||'youtube'];
        badges.push('<span class="lp-vfx-badge" style="background:#475569">'+tb+'</span>');
        if(c.gating) badges.push('<span class="lp-vfx-badge" style="background:#ef4444">🔒 '+secToTime(c.gating_sec)+'</span>');
        if(c.sticky) badges.push('<span class="lp-vfx-badge" style="background:#3b82f6">📌 PiP</span>');
        if(c.timed_cta) badges.push('<span class="lp-vfx-badge" style="background:#8b5cf6">🎯 '+secToTime(c.timed_cta_sec)+'</span>');
        if(c.progress) badges.push('<span class="lp-vfx-badge" style="background:#10b981">📊</span>');
        if(c.chapters&&c.chapters.length) badges.push('<span class="lp-vfx-badge" style="background:#f59e0b">📑 '+c.chapters.length+'</span>');
        html += '<div style="display:flex;flex-wrap:wrap;gap:4px;padding:6px 8px;background:#0f172a">'+badges.join('')+'</div>';
        if(c.progress) html += '<div style="height:4px;background:#334155"><div style="width:35%;height:100%;background:'+(c.progress_color||'#8b5cf6')+'"></div></div>';
        html += '</div>';
        // Chapters
        if(c.chapters&&c.chapters.length) {
            html += '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">';
            c.chapters.forEach(function(ch){ html += '<span style="background:#f1f5f9;padding:4px 10px;border-radius:6px;font-size:12px;cursor:pointer"><strong style="color:var(--primary,#8b5cf6)">'+esc(ch.time||'0:00')+'</strong> '+esc(ch.label||'')+'</span>'; });
            html += '</div>';
        }
        if(c.timed_cta) html += '<div style="margin-top:8px;padding:10px;background:linear-gradient(135deg,'+(c.timed_cta_color||'#8b5cf6')+',#6d28d9);border-radius:10px;text-align:center;opacity:.7"><div style="font-size:11px;color:rgba(255,255,255,.7)">nach '+secToTime(c.timed_cta_sec)+'</div><span style="background:#fff;color:#1f2937;padding:8px 20px;border-radius:8px;font-weight:700;font-size:14px;display:inline-block;margin-top:4px">'+esc(c.timed_cta_text||'CTA')+'</span></div>';
        if(c.gating) html += '<div style="margin-top:8px;padding:12px;background:#fef2f2;border:1px dashed #fca5a5;border-radius:10px;text-align:center"><div style="font-size:18px">🔒</div><div style="font-weight:700;font-size:13px;color:#dc2626">'+esc(c.gating_headline||'')+'</div><div style="font-size:11px;color:#9ca3af">nach '+secToTime(c.gating_sec)+' · '+c.gating_type+'</div></div>';
        return html;
    };

    function videoEmbed(c) {
        var src=c.embedUrl||'', type=c.video_type||'youtube';
        if(type==='bunny'||type==='mp4') return '<video src="'+esc(src)+'" style="width:100%;aspect-ratio:16/9;display:block" controls></video>';
        return '<div style="position:relative;padding-bottom:56.25%"><iframe src="'+esc(src)+'" style="position:absolute;inset:0;width:100%;height:100%" frameborder="0" allowfullscreen></iframe></div>';
    }
    function emptyState() {
        return '<div style="border:2px dashed #cbd5e1;border-radius:12px;padding:40px 20px;text-align:center;color:#94a3b8">'
            + '<i class="fas fa-film" style="font-size:36px;margin-bottom:8px;display:block"></i>'
            + '<div style="font-weight:600;margin-bottom:4px">Video hinzufuegen</div>'
            + '<div style="font-size:12px">YouTube · Vimeo · Bunny.net · MP4</div></div>';
    }

    // ─── Settings panel ───
    var _showEl = S.showElement;
    S.showElement = function(el, si, ci, ei) {
        _showEl(el, si, ci, ei); // sets internal current
        if (el.type !== 'video') return;
        migrate(el.content||{});
        S._cur = { si:si, ci:ci, ei:ei, el:el };
        var panel = document.querySelector('#builder-settings .b-set-body');
        var h = document.querySelector('#builder-settings .b-set-header');
        if(h) h.innerHTML = '<i class="fas fa-film"></i> Video Pro <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if(panel) panel.innerHTML = videoPanel(el.content, el.styles||{});
    };

    function videoPanel(c, s) {
        var h = '';
        // ── Source ──
        h += '<div class="b-set-label">📹 Video-Quelle</div>';
        h += sf('Typ', c.video_type||'youtube', [['youtube','YouTube'],['vimeo','Vimeo'],['bunny','Bunny.net'],['mp4','MP4 / Upload']]);
        h += '<div class="b-set-group"><label>Video URL einfuegen</label>'
            + '<input type="text" value="'+esc(c.video_url||c.embedUrl||'')+'" placeholder="youtube.com/watch?v=... · vimeo.com/... · .mp4 URL" '
            + 'onchange="VideoFX.setUrl(this.value)"></div>';
        // Video Upload
        h += '<div class="b-set-group"><label>oder Video hochladen (MP4)</label>'
            + '<input type="file" accept="video/mp4,video/webm" onchange="VideoFX.uploadVideo(this)"></div>';
        if(c.embedUrl) h += '<div class="b-set-group"><p class="b-set-hint" style="color:#10b981">✓ '+esc(c.embedUrl).substring(0,55)+'</p></div>';

        // ── Thumbnail ──
        h += '<div class="b-set-label">🖼️ Thumbnail + Play-Button</div>';
        h += cb('Custom Play-Button Thumbnail', c.autoplay_thumb, 'autoplay_thumb');
        if(c.autoplay_thumb) {
            h += '<div class="b-set-group"><label>Thumbnail URL</label><input type="text" value="'+esc(c.thumbnail||'')+'" onchange="VideoFX.setField(\'thumbnail\',this.value)"></div>';
            h += '<div class="b-set-group"><label>Thumbnail hochladen</label><input type="file" accept="image/*" onchange="VideoFX.uploadThumb(this)"></div>';
            if(c.thumbnail) h += '<div class="b-set-group"><img src="'+esc(c.thumbnail)+'" style="width:100%;border-radius:8px;max-height:100px;object-fit:cover"></div>';
            else if(c.video_type==='youtube'&&c.video_id) h += '<div class="b-set-group"><button class="b-set-btn-sm" onclick="VideoFX.autoThumb()"><i class="fas fa-magic"></i> YouTube Thumbnail laden</button></div>';
        }

        // ── Progress ──
        h += '<div class="b-set-label">📊 Fortschrittsbalken</div>';
        h += cb('Farbbalken unter Video', c.progress, 'progress');
        if(c.progress) h += cf('Farbe', c.progress_color||'#8b5cf6', 'progress_color');

        // ── Sticky ──
        h += '<div class="b-set-label">📌 Sticky Video (PiP)</div>';
        h += cb('Mini-Player beim Runterscrollen', c.sticky, 'sticky');

        // ── Gating ──
        h += '<div class="b-set-label">🔒 Video-Gating</div>';
        h += cb('Video nach Zeitpunkt sperren', c.gating, 'gating');
        if(c.gating) {
            h += timeField('Sperren bei', c.gating_sec||30, 'gating_sec');
            h += sf('Overlay-Typ', c.gating_type||'optin', [['optin','Opt-in Formular'],['cta','CTA Button'],['blur','Blur + Text'],['html','Raw HTML Code']]);
            h += '<div class="b-set-group"><label>Overlay Headline</label><input type="text" value="'+esc(c.gating_headline||'')+'" onchange="VideoFX.setField(\'gating_headline\',this.value)"></div>';
            if(c.gating_type==='cta') {
                h += '<div class="b-set-group"><label>Button-Text</label><input type="text" value="'+esc(c.gating_btn||'')+'" onchange="VideoFX.setField(\'gating_btn\',this.value)"></div>';
                h += '<div class="b-set-group"><label>Button-URL</label><input type="text" value="'+esc(c.gating_btn_url||'')+'" onchange="VideoFX.setField(\'gating_btn_url\',this.value)"></div>';
            }
            if(c.gating_type==='optin'||c.gating_type==='html') {
                h += '<div class="b-set-group"><label>'+((c.gating_type==='html')?'Raw HTML Code':'Opt-in / Autoresponder HTML')+'</label>'
                    + '<textarea rows="5" style="font-family:monospace;font-size:11px" placeholder="Autoresponder HTML-Code hier einfuegen..." onchange="VideoFX.setField(\'gating_html\',this.value)">'+esc(c.gating_html||'')+'</textarea>'
                    + '<p class="b-set-hint">KlickTipp, ActiveCampaign, Mailchimp etc. — einfach den HTML-Code hier einfuegen</p></div>';
            }
        }

        // ── Timed CTA ──
        h += '<div class="b-set-label">🎯 Timed CTA-Button</div>';
        h += cb('CTA-Button nach Zeitpunkt einblenden', c.timed_cta, 'timed_cta');
        if(c.timed_cta) {
            h += timeField('Einblenden nach', c.timed_cta_sec||180, 'timed_cta_sec');
            h += '<div class="b-set-group"><label>Button-Text</label><input type="text" value="'+esc(c.timed_cta_text||'')+'" onchange="VideoFX.setField(\'timed_cta_text\',this.value)"></div>';
            h += '<div class="b-set-group"><label>Button-URL</label><input type="text" value="'+esc(c.timed_cta_url||'')+'" onchange="VideoFX.setField(\'timed_cta_url\',this.value)"></div>';
            h += cf('Button-Farbe', c.timed_cta_color||'#8b5cf6', 'timed_cta_color');
        }

        // ── Chapters ──
        h += '<div class="b-set-label">📑 Kapitelmarker</div>';
        (c.chapters||[]).forEach(function(ch, i) {
            h += '<div style="display:flex;gap:4px;margin-bottom:4px">'
                + '<input type="text" value="'+esc(ch.time||'')+'" placeholder="2:30" style="width:56px" onchange="VideoFX.updateChapter('+i+',\'time\',this.value)">'
                + '<input type="text" value="'+esc(ch.label||'')+'" placeholder="Kapitel" style="flex:1" onchange="VideoFX.updateChapter('+i+',\'label\',this.value)">'
                + '<button onclick="VideoFX.removeChapter('+i+')" style="color:#ef4444;background:none;border:none;cursor:pointer"><i class="fas fa-times"></i></button></div>';
        });
        h += '<button class="b-set-btn-sm" onclick="VideoFX.addChapter()"><i class="fas fa-plus"></i> Kapitel</button>';

        // ── Style ──
        h += '<div class="b-set-label">🎨 Stil</div>';
        h += '<div class="b-set-group"><label>Rundung: <strong id="vfx-br">'+(parseInt(s.borderRadius)||12)+'px</strong></label>'
            + '<input type="range" min="0" max="24" value="'+(parseInt(s.borderRadius)||12)+'" class="b-slider" '
            + 'oninput="document.getElementById(\'vfx-br\').textContent=this.value+\'px\';LPBuilderSettings.updateEl(\'styles\',\'borderRadius\',this.value+\'px\')"></div>';
        return h;
    }

    // ─── Time field (mm:ss) ───
    function timeField(label, sec, key) {
        var t = secToTime(sec);
        return '<div class="b-set-group"><label>'+label+' <strong id="tf-'+key+'">'+t+'</strong> ('+sec+'s)</label>'
            + '<div style="display:flex;gap:6px;align-items:center">'
            + '<input type="text" value="'+t+'" placeholder="mm:ss" style="width:70px;text-align:center;font-family:monospace" '
            + 'onchange="VideoFX.setTime(\''+key+'\',this.value)">'
            + '<input type="range" min="0" max="1800" value="'+sec+'" style="flex:1" '
            + 'oninput="var tv=parseInt(this.value);this.previousElementSibling.value=VideoFX.secToTime(tv);var lbl=document.getElementById(\'tf-'+key+'\');if(lbl)lbl.textContent=VideoFX.secToTime(tv)+\' (\'+tv+\'s)\';VideoFX.setField(\''+key+'\',tv)">'
            + '<span style="font-size:11px;color:#94a3b8;white-space:nowrap">30 min</span>'
            + '</div></div>';
    }

    // ─── Field helpers ───
    function sf(l,v,opts) { return '<div class="b-set-group"><label>'+l+'</label><select onchange="VideoFX.setField(\''+opts[0][0].indexOf('youtube')>-1?'video_type':l.toLowerCase().replace(/[^a-z]/g,'')+'\',this.value);VideoFX.refresh()">'+opts.map(function(o){return '<option value="'+o[0]+'"'+(o[0]===v?' selected':'')+'>'+o[1]+'</option>';}).join('')+'</select></div>'; }
    // Fix: simpler select with explicit key
    function sf(l,v,opts) {
        // Detect key from first option or label
        var key = '';
        if(opts===undefined) return '';
        return '<div class="b-set-group"><label>'+l+'</label><select onchange="VideoFX.onSelect(\''+l+'\',this.value)">'+opts.map(function(o){return '<option value="'+o[0]+'"'+(o[0]===v?' selected':'')+'>'+o[1]+'</option>';}).join('')+'</select></div>';
    }
    function cb(l,v,k) { return '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer"><input type="checkbox" '+(v?'checked':'')+' onchange="VideoFX.toggle(\''+k+'\',this.checked)"> '+l+'</label></div>'; }
    function cf(l,v,k) { var cv=(v||'#8b5cf6'); if(cv.length>7)cv=cv.substring(0,7); return '<div class="b-set-group"><label>'+l+'</label><div style="display:flex;gap:6px"><input type="color" value="'+cv+'" style="width:44px;height:36px" onchange="VideoFX.setField(\''+k+'\',this.value)"><input type="text" value="'+esc(v)+'" style="flex:1" onchange="VideoFX.setField(\''+k+'\',this.value)"></div></div>'; }
    function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    // ─── Data access ───
    function getEl() {
        var d = LPBuilder.getData(), c = S._cur||{};
        return d.sections[c.si]&&d.sections[c.si].columns[c.ci]&&d.sections[c.si].columns[c.ci].elements[c.ei];
    }

    // ─── Map select labels → content keys ───
    var SELECT_MAP = { 'Typ':'video_type', 'Overlay-Typ':'gating_type' };

    window.VideoFX = {
        secToTime: secToTime,
        refresh: function() { var el=getEl(),c=S._cur; if(el&&c){LPBuilder.render();S.showElement(el,c.si,c.ci,c.ei);} },
        toggle: function(k,v) { var el=getEl(); if(el){el.content[k]=v; this.refresh();} },
        setField: function(k,v) { var el=getEl(); if(el){el.content[k]=v; LPBuilder.render();} },
        setTime: function(k,v) { var el=getEl(); if(el){el.content[k]=timeToSec(v); this.refresh();} },
        onSelect: function(label,v) {
            var key = SELECT_MAP[label]; if(!key) return;
            var el = getEl(); if(el){ el.content[key]=v; this.refresh(); }
        },
        setUrl: function(url) {
            var el=getEl(); if(!el) return;
            var p = parseVideoUrl(url);
            el.content.video_url = url;
            el.content.embedUrl = p.embedUrl;
            el.content.video_id = p.video_id;
            el.content.video_type = p.video_type;
            // Auto-thumbnail for YouTube
            if(p.thumb && !el.content.thumbnail) el.content.thumbnail = p.thumb;
            this.refresh();
        },
        autoThumb: function() {
            var el=getEl(); if(!el||!el.content.video_id) return;
            el.content.thumbnail = 'https://img.youtube.com/vi/'+el.content.video_id+'/maxresdefault.jpg';
            this.refresh();
        },
        // Chapter CRUD
        updateChapter: function(i,k,v) { var el=getEl(); if(el&&el.content.chapters[i]){el.content.chapters[i][k]=v; this.refresh();} },
        addChapter: function() { var el=getEl(); if(el){el.content.chapters=el.content.chapters||[]; el.content.chapters.push({time:'0:00',label:'Neues Kapitel'}); this.refresh();} },
        removeChapter: function(i) { var el=getEl(); if(el){el.content.chapters.splice(i,1); this.refresh();} },
        // Thumbnail upload
        uploadThumb: async function(input) {
            var file=input.files[0]; if(!file) return;
            var url = await VideoFX._upload(file, 'landing_page');
            if(url){ var el=getEl(); if(el) el.content.thumbnail=url; VideoFX.refresh(); }
        },
        // Video upload (MP4)
        uploadVideo: async function(input) {
            var file=input.files[0]; if(!file) return;
            if(file.size>200*1024*1024){ Toast.error('Max 200 MB'); return; }
            Toast.info('Video wird hochgeladen...');
            var url = await VideoFX._upload(file, 'video');
            if(url) {
                var el=getEl(); if(el){
                    el.content.video_url=url; el.content.embedUrl=url;
                    el.content.video_type='mp4';
                }
                Toast.success('Video hochgeladen!');
                VideoFX.refresh();
            }
        },
        _upload: async function(file, purpose) {
            var fd=new FormData(); fd.append('file',file); fd.append('purpose',purpose);
            try {
                var headers={}; if(window.State&&State.token) headers['Authorization']='Bearer '+State.token;
                var r=await fetch('/api/v1/admin/upload/image',{method:'POST',headers:headers,body:fd,credentials:'include'});
                if(r.status===401&&window.API&&API.refreshToken){ var ok=await API.refreshToken(); if(ok) return VideoFX._upload(file,purpose); Toast.error('Sitzung abgelaufen'); return null; }
                var resp=await r.json();
                return (resp.data&&resp.data.url)||resp.url||null;
            } catch(e){ Toast.error('Upload-Fehler: '+e.message); return null; }
        }
    };

    // ─── CSS ───
    var sty = document.createElement('style');
    sty.textContent = '.lp-vfx-badge{display:inline-block;color:#fff;font-size:10px;font-weight:600;padding:2px 8px;border-radius:4px;white-space:nowrap}'
        + '.b-set-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:#8b5cf6;padding:12px 0 4px;border-top:1px solid #e2e8f0;margin-top:8px}'
        + '.b-set-label:first-child{border-top:none;margin-top:0}';
    document.head.appendChild(sty);
})();
