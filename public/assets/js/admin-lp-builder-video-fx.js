/**
 * glulando.de — Video Element FX v1.1
 * 7 Features: Gating, Sticky PiP, Timed CTA, Custom Thumbnail,
 * Progress Bar, Bunny.net/MP4 Support, Kapitelmarker
 * Fix: current-State, YouTube URL Parsing, Upload
 */
(function() {
    var E = window.LPBuilderElements, S = window.LPBuilderSettings;
    if (!E || !S) return;

    // ─── YouTube/Vimeo URL → Embed URL Parser ───
    function parseVideoUrl(url) {
        if (!url) return { embedUrl: '', video_id: '', video_type: 'youtube' };
        var m, type = 'youtube', id = '', embed = url;
        // YouTube watch URL
        if ((m = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/|youtube-nocookie\.com\/embed\/)([a-zA-Z0-9_-]{11})/))) {
            id = m[1]; type = 'youtube';
            embed = 'https://www.youtube-nocookie.com/embed/' + id + '?rel=0';
        }
        // Vimeo
        else if ((m = url.match(/vimeo\.com\/(?:video\/)?(\d+)/))) {
            id = m[1]; type = 'vimeo';
            embed = 'https://player.vimeo.com/video/' + id;
        }
        // Bunny.net
        else if (url.indexOf('mediadelivery.net') > -1 || url.indexOf('bunny') > -1) {
            type = 'bunny'; embed = url;
        }
        // MP4 direct
        else if (url.match(/\.mp4(\?|$)/i)) {
            type = 'mp4'; embed = url;
        }
        return { embedUrl: embed, video_id: id, video_type: type };
    }

    // ─── 1. Override create() defaults ───
    var _create = E.create;
    E.create = function(type) {
        if (type !== 'video') return _create(type);
        return {
            id: 'e_' + Math.random().toString(36).substr(2, 6),
            type: 'video',
            content: {
                video_type: 'youtube', embedUrl: '', video_id: '', video_url: '',
                thumbnail: '', autoplay_thumb: false,
                gating: false, gating_sec: 30, gating_type: 'optin',
                gating_headline: 'Weiter schauen?', gating_btn: 'Jetzt freischalten', gating_btn_url: '#',
                sticky: false,
                timed_cta: false, timed_cta_sec: 180, timed_cta_text: 'Jetzt sichern', timed_cta_url: '#', timed_cta_color: '#8b5cf6',
                progress: true, progress_color: '#8b5cf6',
                chapters: []
            },
            styles: { borderRadius: '12px', maxWidth: '100%' }
        };
    };

    // ─── 2. Override render() ───
    var _render = E.render;
    E.render = function(el) {
        if (el.type !== 'video') return _render(el);
        var c = el.content || {}, s = el.styles || {};
        var br = s.borderRadius || '12px';
        var hasUrl = c.embedUrl || c.video_id || c.video_url;
        if (!hasUrl) return emptyState();

        var html = '<div class="lp-video-fx" style="border-radius:'+br+';overflow:hidden;position:relative;background:#000">';
        if (c.autoplay_thumb && c.thumbnail) {
            html += '<div class="lp-vfx-thumb" style="position:relative;cursor:pointer">'
                + '<img src="'+esc(c.thumbnail)+'" style="width:100%;display:block;aspect-ratio:16/9;object-fit:cover">'
                + '<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.3)">'
                + '<div style="width:72px;height:72px;background:rgba(255,255,255,.95);border-radius:50%;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 20px rgba(0,0,0,.3)">'
                + '<div style="width:0;height:0;border-left:24px solid #1f2937;border-top:14px solid transparent;border-bottom:14px solid transparent;margin-left:4px"></div>'
                + '</div></div></div>';
        } else {
            html += videoEmbed(c);
        }
        // Badges
        var badges = [];
        var typeBadge = {youtube:'YouTube',vimeo:'Vimeo',bunny:'Bunny.net',mp4:'MP4'}[c.video_type||'youtube'];
        badges.push('<span style="background:#475569">'+typeBadge+'</span>');
        if (c.gating) badges.push('<span style="background:#ef4444">🔒 Gating @'+c.gating_sec+'s</span>');
        if (c.sticky) badges.push('<span style="background:#3b82f6">📌 Sticky</span>');
        if (c.timed_cta) badges.push('<span style="background:#8b5cf6">🎯 CTA @'+c.timed_cta_sec+'s</span>');
        if (c.progress) badges.push('<span style="background:#10b981">📊 Progress</span>');
        if (c.chapters && c.chapters.length) badges.push('<span style="background:#f59e0b">📑 '+c.chapters.length+'x</span>');
        html += '<div style="display:flex;flex-wrap:wrap;gap:4px;padding:8px;background:#0f172a">'
            + badges.map(function(b){return b.replace('<span','<span class="lp-vfx-badge" ');}).join('') + '</div>';
        if (c.progress) {
            html += '<div style="height:4px;background:#334155"><div style="width:35%;height:100%;background:'+(c.progress_color||'#8b5cf6')+'"></div></div>';
        }
        html += '</div>';
        // Chapters
        if (c.chapters && c.chapters.length) {
            html += '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">';
            c.chapters.forEach(function(ch) {
                html += '<span style="background:#f1f5f9;padding:4px 10px;border-radius:6px;font-size:12px;cursor:pointer;white-space:nowrap">'
                    + '<strong style="color:var(--primary,#8b5cf6)">'+esc(ch.time||'0:00')+'</strong> '+esc(ch.label||'')+'</span>';
            });
            html += '</div>';
        }
        // Timed CTA preview
        if (c.timed_cta) {
            html += '<div style="margin-top:8px;padding:12px;background:linear-gradient(135deg,'+(c.timed_cta_color||'#8b5cf6')+',#6d28d9);border-radius:10px;text-align:center;opacity:.7">'
                + '<div style="font-size:11px;color:rgba(255,255,255,.7);margin-bottom:4px">Erscheint nach '+c.timed_cta_sec+'s</div>'
                + '<span style="background:#fff;color:#1f2937;padding:10px 24px;border-radius:8px;font-weight:700;font-size:15px;display:inline-block">'+esc(c.timed_cta_text||'CTA')+'</span></div>';
        }
        // Gating preview
        if (c.gating) {
            html += '<div style="margin-top:8px;padding:16px;background:#fef2f2;border:1px dashed #fca5a5;border-radius:10px;text-align:center">'
                + '<div style="font-size:20px;margin-bottom:4px">🔒</div>'
                + '<div style="font-weight:700;font-size:14px;color:#dc2626">'+esc(c.gating_headline||'')+'</div>'
                + '<div style="font-size:12px;color:#9ca3af;margin-top:2px">nach '+c.gating_sec+'s · '+c.gating_type+'</div></div>';
        }
        return html;
    };

    function videoEmbed(c) {
        var src = c.embedUrl || '';
        var type = c.video_type || 'youtube';
        if (type === 'bunny' || type === 'mp4') {
            return '<video src="'+esc(src)+'" style="width:100%;aspect-ratio:16/9;display:block" controls></video>';
        }
        return '<div style="position:relative;padding-bottom:56.25%"><iframe src="'+esc(src)+'" style="position:absolute;inset:0;width:100%;height:100%" frameborder="0" allowfullscreen></iframe></div>';
    }

    function emptyState() {
        return '<div style="border:2px dashed #cbd5e1;border-radius:12px;padding:40px 20px;text-align:center;color:#94a3b8">'
            + '<i class="fas fa-film" style="font-size:36px;margin-bottom:8px;display:block"></i>'
            + '<div style="font-weight:600;margin-bottom:4px">Video hinzufuegen</div>'
            + '<div style="font-size:12px">YouTube · Vimeo · Bunny.net · MP4</div></div>';
    }

    // ─── 3. Settings panel override ───
    // KEY FIX: Call original FIRST (sets internal `current`), THEN replace panel HTML
    var _showEl = S.showElement;
    S.showElement = function(el, si, ci, ei) {
        // Always call original chain first — sets internal `current` for updateEl
        _showEl(el, si, ci, ei);
        if (el.type !== 'video') return;
        // Now override the panel content
        var panel = document.querySelector('#builder-settings .b-set-body');
        var h = document.querySelector('#builder-settings .b-set-header');
        if (h) h.innerHTML = '<i class="fas fa-film"></i> Video Pro <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (panel) panel.innerHTML = videoPanel(el.content||{}, el.styles||{});
    };

    function videoPanel(c, s) {
        var h = '';
        // Source
        h += '<div class="b-set-label">📹 Video-Quelle</div>';
        h += sf('Typ', c.video_type||'youtube', [['youtube','YouTube'],['vimeo','Vimeo'],['bunny','Bunny.net'],['mp4','MP4 URL']], 'video_type');
        h += '<div class="b-set-group"><label>Video URL</label>'
            + '<input type="text" value="'+esc(c.video_url||c.embedUrl||'')+'" placeholder="https://youtube.com/watch?v=... oder Embed-URL" '
            + 'onchange="VideoFX.setUrl(this.value)"></div>';
        if (c.embedUrl) {
            h += '<div class="b-set-group"><p class="b-set-hint" style="color:#10b981">✓ Embed: '+esc(c.embedUrl).substring(0,60)+'...</p></div>';
        }

        // Thumbnail
        h += '<div class="b-set-label">🖼️ Thumbnail + Play-Button</div>';
        h += cb('Custom Thumbnail anzeigen', c.autoplay_thumb, 'autoplay_thumb');
        if (c.autoplay_thumb) {
            h += tf('Thumbnail URL', c.thumbnail||'', 'thumbnail');
            h += '<div class="b-set-group"><label>Thumbnail hochladen</label><input type="file" accept="image/*" onchange="VideoFX.uploadThumb(this)"></div>';
            if (c.thumbnail) h += '<div class="b-set-group"><img src="'+esc(c.thumbnail)+'" style="width:100%;border-radius:8px;max-height:120px;object-fit:cover"></div>';
        }

        // Progress
        h += '<div class="b-set-label">📊 Fortschrittsbalken</div>';
        h += cb('Fortschrittsbalken anzeigen', c.progress, 'progress');
        if (c.progress) h += cf('Balken-Farbe', c.progress_color||'#8b5cf6', 'progress_color', 'content');

        // Sticky
        h += '<div class="b-set-label">📌 Sticky Video (PiP)</div>';
        h += cb('Mini-Player beim Scrollen', c.sticky, 'sticky');

        // Gating
        h += '<div class="b-set-label">🔒 Video-Gating</div>';
        h += cb('Video nach X Sekunden sperren', c.gating, 'gating');
        if (c.gating) {
            h += nf('Stopp bei Sekunde', c.gating_sec||30, 'gating_sec');
            h += sf('Overlay-Typ', c.gating_type||'optin', [['optin','E-Mail Opt-in'],['cta','CTA Button'],['blur','Blur + Text']], 'gating_type');
            h += tf('Headline', c.gating_headline||'', 'gating_headline');
            h += tf('Button-Text', c.gating_btn||'', 'gating_btn');
            h += tf('Button-URL', c.gating_btn_url||'#', 'gating_btn_url');
        }

        // Timed CTA
        h += '<div class="b-set-label">🎯 Timed CTA-Button</div>';
        h += cb('CTA nach X Sekunden einblenden', c.timed_cta, 'timed_cta');
        if (c.timed_cta) {
            h += nf('Erscheint bei Sekunde', c.timed_cta_sec||180, 'timed_cta_sec');
            h += tf('Button-Text', c.timed_cta_text||'', 'timed_cta_text');
            h += tf('Button-URL', c.timed_cta_url||'#', 'timed_cta_url');
            h += cf('Button-Farbe', c.timed_cta_color||'#8b5cf6', 'timed_cta_color', 'content');
        }

        // Chapters
        h += '<div class="b-set-label">📑 Kapitelmarker</div>';
        var chapters = c.chapters || [];
        chapters.forEach(function(ch, i) {
            h += '<div style="display:flex;gap:4px;margin-bottom:4px">'
                + '<input type="text" value="'+esc(ch.time||'')+'" placeholder="0:00" style="width:56px" onchange="VideoFX.updateChapter('+i+',\'time\',this.value)">'
                + '<input type="text" value="'+esc(ch.label||'')+'" placeholder="Kapitel" style="flex:1" onchange="VideoFX.updateChapter('+i+',\'label\',this.value)">'
                + '<button onclick="VideoFX.removeChapter('+i+')" style="color:#ef4444;background:none;border:none;cursor:pointer"><i class="fas fa-times"></i></button></div>';
        });
        h += '<button class="b-set-btn-sm" onclick="VideoFX.addChapter()"><i class="fas fa-plus"></i> Kapitel</button>';

        // Style
        h += '<div class="b-set-label">🎨 Stil</div>';
        h += '<div class="b-set-group"><label>Rundung: <strong id="vfx-br">'+(parseInt(s.borderRadius)||12)+'px</strong></label>'
            + '<input type="range" min="0" max="24" value="'+(parseInt(s.borderRadius)||12)+'" class="b-slider" '
            + 'oninput="document.getElementById(\'vfx-br\').textContent=this.value+\'px\';LPBuilderSettings.updateEl(\'styles\',\'borderRadius\',this.value+\'px\')"></div>';
        return h;
    }

    // ─── Field helpers ───
    function tf(l,v,k) { return '<div class="b-set-group"><label>'+l+'</label><input type="text" value="'+esc(v)+'" onchange="LPBuilderSettings.updateEl(\'content\',\''+k+'\',this.value)"></div>'; }
    function nf(l,v,k) { return '<div class="b-set-group"><label>'+l+'</label><input type="number" min="0" value="'+(v||0)+'" style="width:80px" onchange="LPBuilderSettings.updateEl(\'content\',\''+k+'\',+this.value)"></div>'; }
    function cf(l,v,k,t) { t=t||'styles'; var cv=(v||'#8b5cf6'); if(cv.length>7)cv=cv.substring(0,7); return '<div class="b-set-group"><label>'+l+'</label><div style="display:flex;gap:6px"><input type="color" value="'+cv+'" style="width:44px;height:36px" onchange="LPBuilderSettings.updateEl(\''+t+'\',\''+k+'\',this.value)"><input type="text" value="'+esc(v)+'" style="flex:1" onchange="LPBuilderSettings.updateEl(\''+t+'\',\''+k+'\',this.value)"></div></div>'; }
    function sf(l,v,opts,k) { return '<div class="b-set-group"><label>'+l+'</label><select onchange="LPBuilderSettings.updateEl(\'content\',\''+k+'\',this.value)">'+opts.map(function(o){return '<option value="'+o[0]+'"'+(o[0]===v?' selected':'')+'>'+o[1]+'</option>';}).join('')+'</select></div>'; }
    function cb(l,v,k) { return '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer"><input type="checkbox" '+(v?'checked':'')+' onchange="VideoFX.toggle(\''+k+'\',this.checked)"> '+l+'</label></div>'; }
    function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    // ─── Direct data manipulation (bypasses updateEl for complex ops) ───
    function getEl() {
        var d = LPBuilder.getData();
        var c = S._cur || {};
        return d.sections[c.si] && d.sections[c.si].columns[c.ci] && d.sections[c.si].columns[c.ci].elements[c.ei];
    }
    function refresh() {
        var el = getEl(); if (!el) return;
        var c = S._cur;
        LPBuilder.render();
        S.showElement(el, c.si, c.ci, c.ei);
    }

    window.VideoFX = {
        // Toggle checkbox → write directly to data, then refresh panel
        toggle: function(key, val) {
            var el = getEl(); if (!el) return;
            el.content[key] = val;
            refresh();
        },
        // Parse + set video URL
        setUrl: function(url) {
            var el = getEl(); if (!el) return;
            var parsed = parseVideoUrl(url);
            el.content.video_url = url;
            el.content.embedUrl = parsed.embedUrl;
            el.content.video_id = parsed.video_id;
            el.content.video_type = parsed.video_type;
            refresh();
        },
        // Chapter CRUD
        updateChapter: function(i,k,v) { var el=getEl(); if(el && el.content.chapters[i]){el.content.chapters[i][k]=v; refresh();} },
        addChapter: function() { var el=getEl(); if(el){el.content.chapters=el.content.chapters||[]; el.content.chapters.push({time:'0:00',label:'Neues Kapitel'}); refresh();} },
        removeChapter: function(i) { var el=getEl(); if(el){el.content.chapters.splice(i,1); refresh();} },
        // Thumbnail upload
        uploadThumb: async function(input) {
            var file = input.files[0]; if (!file) return;
            var fd = new FormData(); fd.append('file', file); fd.append('purpose', 'landing_page');
            try {
                var headers = {}; if (window.State && State.token) headers['Authorization'] = 'Bearer ' + State.token;
                var r = await fetch('/api/v1/admin/upload/image', { method:'POST', headers:headers, body:fd, credentials:'include' });
                if (r.status === 401 && window.API && API.refreshToken) {
                    var ok = await API.refreshToken();
                    if (ok) return VideoFX.uploadThumb(input);
                    if (window.Toast) Toast.error('Sitzung abgelaufen'); return;
                }
                var resp = await r.json();
                var url = (resp.data && resp.data.url) || resp.url || null;
                if (url) {
                    var el = getEl(); if (el) { el.content.thumbnail = url; }
                    if (window.Toast) Toast.success('Thumbnail hochgeladen');
                    refresh();
                } else {
                    if (window.Toast) Toast.error(resp.message || 'Upload fehlgeschlagen');
                }
            } catch(e) { if (window.Toast) Toast.error('Upload-Fehler'); }
        }
    };

    // ─── CSS ───
    var style = document.createElement('style');
    style.textContent = '.lp-vfx-badge{display:inline-block;color:#fff;font-size:10px;font-weight:600;padding:2px 8px;border-radius:4px;white-space:nowrap}'
        + '.b-set-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:#8b5cf6;padding:12px 0 4px;border-top:1px solid #e2e8f0;margin-top:8px}';
    document.head.appendChild(style);
})();
