/**
 * glulando.de — Page Builder Footer Editor v1.8
 * v1.8: renderHtml() ohne Arg zeigt Footer nur wenn explizit konfiguriert (kein Auto-Create)
 * v1.7: Upload uses /admin/upload/image (proven working endpoint), key='file'
 * v1.6: Array→Object fix for social/about
 */
(function() {
    var PRESETS = [
        { name: 'Minimal', icon: 'fa-minus', bg: 'transparent', text: '#6B7280', border: '1px solid #E5E7EB', layout: 'inline', cols: 1 },
        { name: 'Professional', icon: 'fa-briefcase', bg: '#1E293B', text: '#94A3B8', border: 'none', layout: 'columns', cols: 3 },
        { name: 'Premium Dark', icon: 'fa-gem', bg: '#0F172A', text: '#CBD5E1', border: 'none', layout: 'columns', cols: 3 },
        { name: 'Clean White', icon: 'fa-feather', bg: '#F9FAFB', text: '#6B7280', border: '1px solid #E5E7EB', layout: 'columns', cols: 2 },
        { name: 'Brand Color', icon: 'fa-palette', bg: '__primary__', text: '#FFFFFF', border: 'none', layout: 'columns', cols: 3 },
        { name: 'Komplett', icon: 'fa-th', bg: '#1E293B', text: '#94A3B8', border: 'none', layout: 'columns', cols: 4 },
        { name: 'Versteckt', icon: 'fa-eye-slash', bg: 'transparent', text: '#9CA3AF', border: 'none', layout: 'hidden', cols: 0 }
    ];
    var SOCIALS = [
        { key: 'instagram', icon: 'fa-instagram', label: 'Instagram', color: '#E4405F' },
        { key: 'youtube', icon: 'fa-youtube', label: 'YouTube', color: '#FF0000' },
        { key: 'tiktok', icon: 'fa-tiktok', label: 'TikTok', color: '#000' },
        { key: 'linkedin', icon: 'fa-linkedin', label: 'LinkedIn', color: '#0A66C2' },
        { key: 'facebook', icon: 'fa-facebook', label: 'Facebook', color: '#1877F2' },
        { key: 'twitter', icon: 'fa-x-twitter', label: 'X / Twitter', color: '#000' }
    ];

    function getFooterConfig() {
        var d = LPBuilder.getData();
        if (!d.globalStyles) d.globalStyles = {};
        if (!d.globalStyles.footer) d.globalStyles.footer = getDefaults();
        var fc = d.globalStyles.footer;
        if (!fc.social || Array.isArray(fc.social)) fc.social = {};
        if (!fc.about || Array.isArray(fc.about)) fc.about = {};
        return fc;
    }
    function getDefaults() {
        return { layout:'inline', bgColor:'transparent', textColor:'#6B7280', borderTop:'1px solid #E5E7EB',
            fontSize:12, padding:12, columns:1, showPowered:true, copyrightText:'\u00a9 {year}',
            companyName:'', companyDesc:'', links:[
                {label:'Impressum',url:'/legal/impressum'},{label:'Datenschutz',url:'/legal/datenschutz'},{label:'AGB',url:'/legal/agb'}
            ], social:{}, about:{}, adjustCookie:true, adjustSticky:true, adjustBubble:true };
    }
    function flushSocialDOM() {
        var any = document.getElementById('ftr-soc-instagram');
        if (!any) return;
        var fc = getFooterConfig();
        SOCIALS.forEach(function(s) {
            var inp = document.getElementById('ftr-soc-' + s.key);
            if (inp) fc.social[s.key] = inp.value.trim();
        });
        LPBuilder.getData().globalStyles.footer = fc;
    }
    function save(fc) {
        var d = LPBuilder.getData();
        d.globalStyles.footer = JSON.parse(JSON.stringify(fc));
        if (LPBuilder.markDirty) LPBuilder.markDirty();
        LPBuilder.render();
    }
    function update(key, val) { flushSocialDOM(); var fc = getFooterConfig(); fc[key] = val; save(fc); showPanel(); }
    function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    /** Upload via proven /admin/upload/image endpoint (key='file', purpose='footer') */
    async function uploadImage(file) {
        var fd = new FormData();
        fd.append('file', file);
        fd.append('purpose', 'footer');
        var token = (window.State && State.token) || localStorage.getItem('gl_token');
        if (!token) throw new Error('Nicht eingeloggt');
        var base = (window.API && API.base) || '/api/v1';
        var res = await fetch(base + '/admin/upload/image', {
            method: 'POST', body: fd, credentials: 'include',
            headers: { 'Authorization': 'Bearer ' + token, 'Accept': 'application/json' }
        });
        if (res.status === 401) {
            if (window.API && API.refreshToken) {
                var ok = await API.refreshToken();
                if (ok) {
                    token = State.token;
                    var res2 = await fetch(base + '/admin/upload/image', {
                        method: 'POST', body: fd, credentials: 'include',
                        headers: { 'Authorization': 'Bearer ' + token, 'Accept': 'application/json' }
                    });
                    if (!res2.ok) throw new Error('HTTP ' + res2.status);
                    var d2 = await res2.json();
                    return (d2.data && d2.data.url) || d2.url || null;
                }
            }
            throw new Error('HTTP 401');
        }
        if (!res.ok) throw new Error('HTTP ' + res.status);
        var data = await res.json();
        return (data.data && data.data.url) || data.url || null;
    }

    function renderHtml(cfg) {
        // v1.8: Kein Argument = Canvas-Render: nur zeigen wenn Footer EXPLIZIT konfiguriert wurde
        // Verhindert Auto-Erscheinen des Footers bei jedem neuen Template
        if (!cfg) {
            var d = LPBuilder.getData();
            cfg = d.globalStyles && d.globalStyles.footer;
            if (!cfg) return ''; // noch nicht konfiguriert → nichts anzeigen
        }
        if (!cfg.social || Array.isArray(cfg.social)) cfg.social = {};
        if (!cfg.about || Array.isArray(cfg.about)) cfg.about = {};
        if (cfg.layout === 'hidden') return '';
        var tc = cfg.textColor||'#6B7280', fs = cfg.fontSize||12, pad = cfg.padding||12;
        var socialHtml = '', soc = cfg.social||{};
        var sKeys = Object.keys(soc).filter(function(k){return soc[k];});
        if (sKeys.length) {
            socialHtml = '<div style="display:flex;gap:8px;margin-top:6px">';
            sKeys.forEach(function(k) {
                var si = SOCIALS.find(function(s){return s.key===k;});
                if (!si) return;
                socialHtml += '<a href="'+esc(soc[k])+'" target="_blank" rel="noopener" style="width:28px;height:28px;border-radius:6px;display:flex;align-items:center;justify-content:center;background:'+tc+'15;color:'+tc+';font-size:13px;text-decoration:none"><i class="fab '+si.icon+'"></i></a>';
            });
            socialHtml += '</div>';
        }
        var yr = (cfg.copyrightText||'').replace('{year}', new Date().getFullYear());
        var powLine = cfg.showPowered ? '<span style="color:'+tc+'44;font-size:10px">Powered by glulando</span>' : '';
        var h = '';
        if (cfg.layout === 'columns') {
            var cols = Math.min(cfg.columns||3, 4);
            h += '<div style="background:'+cfg.bgColor+';border-top:'+cfg.borderTop+';padding:'+pad+'px 16px '+Math.round(pad*0.5)+'px">';
            h += '<div style="display:grid;grid-template-columns:repeat('+cols+',1fr);gap:24px;max-width:1100px;margin:0 auto">';
            h += '<div>';
            if (cfg.companyName) h += '<div style="color:'+tc+';font-weight:600;font-size:'+(fs+2)+'px;margin-bottom:6px">'+esc(cfg.companyName)+'</div>';
            if (cfg.companyDesc) h += '<div style="color:'+tc+'99;font-size:'+fs+'px;line-height:1.6">'+esc(cfg.companyDesc)+'</div>';
            h += '</div>';
            h += '<div><div style="color:'+tc+';font-weight:600;font-size:'+(fs+1)+'px;margin-bottom:6px">Rechtliches</div>';
            (cfg.links||[]).forEach(function(l) { h += '<a href="'+esc(l.url)+'" style="display:block;color:'+tc+'99;text-decoration:none;font-size:'+fs+'px;padding:3px 0">'+esc(l.label)+'</a>'; });
            h += '</div>';
            if (cols >= 3) h += '<div><div style="color:'+tc+';font-weight:600;font-size:'+(fs+1)+'px;margin-bottom:6px">Folge uns</div>'+socialHtml+'</div>';
            if (cols >= 4) {
                var ab = cfg.about||{};
                h += '<div>';
                if (ab.image) h += '<img src="'+esc(ab.image)+'" style="width:64px;height:64px;border-radius:50%;object-fit:cover;margin-bottom:8px;border:2px solid '+tc+'22">';
                if (ab.title) h += '<div style="color:'+tc+';font-weight:600;font-size:'+(fs+1)+'px;margin-bottom:4px">'+esc(ab.title)+'</div>';
                if (ab.text) h += '<div style="color:'+tc+'99;font-size:'+fs+'px;line-height:1.5">'+esc(ab.text)+'</div>';
                h += '</div>';
            }
            h += '</div>';
            h += '<div style="border-top:1px solid '+tc+'22;margin-top:'+Math.round(pad*0.6)+'px;padding-top:8px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:4px">';
            if (yr) h += '<span style="color:'+tc+'66;font-size:'+(fs-1)+'px">'+esc(yr)+'</span>';
            h += powLine+'</div></div>';
        } else {
            h += '<div style="text-align:center;padding:'+pad+'px 16px;background:'+cfg.bgColor+';border-top:'+cfg.borderTop+'">';
            (cfg.links||[]).forEach(function(l,i) { if (i>0) h+='<span style="color:'+tc+'33;margin:0 6px">|</span>'; h+='<a href="'+esc(l.url)+'" style="color:'+tc+';text-decoration:none;font-size:'+fs+'px">'+esc(l.label)+'</a>'; });
            if (yr) h += '<div style="margin-top:6px;font-size:'+(fs-1)+'px;color:'+tc+'99">'+esc(yr)+'</div>';
            if (cfg.showPowered) h += '<div style="margin-top:4px;font-size:10px;color:'+tc+'66">Powered by glulando</div>';
            h += '</div>';
        }
        return h;
    }

    function showPanel() {
        flushSocialDOM();
        var settings = document.getElementById('builder-settings');
        if (!settings) return;
        var header = settings.querySelector('.b-set-header');
        var body = settings.querySelector('.b-set-body');
        if (header) header.innerHTML = '<i class="fas fa-shoe-prints"></i> Footer <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (!body) return;
        var fc = getFooterConfig();
        var h = '';
        h += '<div class="b-set-group"><label><i class="fas fa-magic" style="margin-right:4px;color:#8b5cf6"></i>Vorlagen</label>';
        h += '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(80px,1fr));gap:6px">';
        PRESETS.forEach(function(p,i) { h += '<div onclick="LPBuilderFooter.applyPreset('+i+')" style="cursor:pointer;border:1px solid #e2e8f0;border-radius:8px;padding:8px;text-align:center;transition:all .15s;background:#fff;font-size:11px" onmouseover="this.style.borderColor=\'#8b5cf6\'" onmouseout="this.style.borderColor=\'#e2e8f0\'"><i class="fas '+p.icon+'" style="font-size:14px;display:block;margin-bottom:3px;color:#64748b"></i>'+p.name+'</div>'; });
        h += '</div></div>';
        var layouts = [['inline','Einzeilig'],['columns','Mehrspaltig'],['hidden','Versteckt']];
        h += '<div class="b-set-group"><label>Layout</label><select onchange="LPBuilderFooter.update(\'layout\',this.value)">';
        layouts.forEach(function(l) { h += '<option value="'+l[0]+'"'+(fc.layout===l[0]?' selected':'')+'>'+l[1]+'</option>'; });
        h += '</select></div>';
        if (fc.layout !== 'hidden') {
            if (fc.layout === 'columns') {
                h += '<div class="b-set-group"><label>Spalten: <strong id="ftr-cols">'+(fc.columns||2)+'</strong></label><input type="range" min="2" max="4" value="'+(fc.columns||2)+'" oninput="document.getElementById(\'ftr-cols\').textContent=this.value" onchange="LPBuilderFooter.update(\'columns\',+this.value)"></div>';
            }
            h += '<div class="b-set-group"><label>Hintergrundfarbe</label><div style="display:flex;gap:6px"><input type="color" value="'+(fc.bgColor==='transparent'?'#ffffff':fc.bgColor)+'" style="width:44px;height:36px" onchange="LPBuilderFooter.update(\'bgColor\',this.value)"><input type="text" value="'+esc(fc.bgColor)+'" style="flex:1" onchange="LPBuilderFooter.update(\'bgColor\',this.value)"></div></div>';
            h += '<div class="b-set-group"><label>Textfarbe</label><div style="display:flex;gap:6px"><input type="color" value="'+(fc.textColor||'#6B7280')+'" style="width:44px;height:36px" onchange="LPBuilderFooter.update(\'textColor\',this.value)"><input type="text" value="'+esc(fc.textColor)+'" style="flex:1" onchange="LPBuilderFooter.update(\'textColor\',this.value)"></div></div>';
            h += '<div class="b-set-group"><label>Schriftgroesse: <strong id="ftr-fs">'+(fc.fontSize||12)+'</strong>px</label><input type="range" min="10" max="18" value="'+(fc.fontSize||12)+'" oninput="document.getElementById(\'ftr-fs\').textContent=this.value" onchange="LPBuilderFooter.update(\'fontSize\',+this.value)"></div>';
            h += '<div class="b-set-group"><label>Padding: <strong id="ftr-pad">'+(fc.padding||12)+'</strong>px</label><input type="range" min="4" max="48" value="'+(fc.padding||12)+'" oninput="document.getElementById(\'ftr-pad\').textContent=this.value" onchange="LPBuilderFooter.update(\'padding\',+this.value)"></div>';
            if (fc.layout === 'columns') {
                h += '<div class="b-set-group"><label>Firmenname</label><input type="text" value="'+esc(fc.companyName)+'" onchange="LPBuilderFooter.update(\'companyName\',this.value)"></div>';
                h += '<div class="b-set-group"><label>Kurzbeschreibung</label><textarea rows="2" onchange="LPBuilderFooter.update(\'companyDesc\',this.value)">'+esc(fc.companyDesc)+'</textarea></div>';
            }
            h += '<div class="b-set-group"><label>Copyright-Text <span style="color:#94a3b8;font-size:11px">({year} = aktuelles Jahr)</span></label><input type="text" value="'+esc(fc.copyrightText)+'" onchange="LPBuilderFooter.update(\'copyrightText\',this.value)"></div>';
            var links = fc.links||[];
            h += '<div class="b-set-group"><label>Links ('+links.length+')</label>';
            links.forEach(function(l,i) { h += '<div style="display:flex;gap:4px;margin-bottom:4px"><input type="text" value="'+esc(l.label)+'" placeholder="Label" style="width:35%" onchange="LPBuilderFooter.updateLink('+i+',\'label\',this.value)"><input type="text" value="'+esc(l.url)+'" placeholder="URL" style="flex:1" onchange="LPBuilderFooter.updateLink('+i+',\'url\',this.value)"><button onclick="LPBuilderFooter.removeLink('+i+')" style="color:#ef4444;background:none;border:none;cursor:pointer"><i class="fas fa-times"></i></button></div>'; });
            h += '<button class="b-set-btn-sm" onclick="LPBuilderFooter.addLink()"><i class="fas fa-plus"></i> Link</button></div>';
            h += '<div class="b-set-group"><label><i class="fab fa-instagram" style="margin-right:4px;color:#E4405F"></i>Social Media</label>';
            var soc = fc.social||{};
            SOCIALS.forEach(function(s) {
                var val = soc[s.key]||'';
                h += '<div style="display:flex;gap:6px;align-items:center;margin-bottom:6px"><i class="fab '+s.icon+'" style="width:22px;text-align:center;color:'+s.color+';font-size:15px"></i><input type="text" value="'+esc(val)+'" placeholder="'+s.label+' URL" style="flex:1;font-size:12px;'+(val?'border-color:#22c55e':'')+'" id="ftr-soc-'+s.key+'"></div>';
            });
            h += '<button onclick="LPBuilderFooter.saveSocials()" style="width:100%;margin-top:4px;background:#8b5cf6;color:#fff;border:none;padding:10px;border-radius:8px;cursor:pointer;font-weight:600;font-size:13px"><i class="fas fa-save" style="margin-right:4px"></i>Social Links speichern</button></div>';
            if (fc.layout === 'columns' && (fc.columns||2) >= 4) {
                var ab = fc.about||{};
                h += '<div class="b-set-group" style="border:1px solid #e0e7ff;border-radius:10px;padding:12px;background:#f8faff">';
                h += '<label><i class="fas fa-user-circle" style="margin-right:4px;color:#6366f1"></i>Ueber uns (Spalte 4)</label>';
                h += '<div style="margin-bottom:8px"><label style="font-size:12px;color:#64748b">Titel</label><input type="text" value="'+esc(ab.title||'')+'" placeholder="z.B. Dein Coach" onchange="LPBuilderFooter.updateAbout(\'title\',this.value)"></div>';
                h += '<div style="margin-bottom:8px"><label style="font-size:12px;color:#64748b">Text</label><textarea rows="2" placeholder="Kurze Beschreibung..." onchange="LPBuilderFooter.updateAbout(\'text\',this.value)">'+esc(ab.text||'')+'</textarea></div>';
                h += '<div><label style="font-size:12px;color:#64748b">Bild</label>';
                if (ab.image) h += '<div style="display:flex;align-items:center;gap:8px;margin-bottom:6px"><img src="'+esc(ab.image)+'" style="width:48px;height:48px;border-radius:50%;object-fit:cover;border:2px solid #e2e8f0"><button class="b-set-btn-sm" onclick="LPBuilderFooter.updateAbout(\'image\',\'\')"><i class="fas fa-trash"></i></button></div>';
                h += '<button class="b-set-btn-sm" onclick="LPBuilderFooter.pickAboutImage()" style="width:100%"><i class="fas fa-upload"></i> Bild hochladen</button></div></div>';
            }
            h += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px"><input type="checkbox" '+(fc.showPowered?'checked':'')+' onchange="LPBuilderFooter.update(\'showPowered\',this.checked)"> "Powered by glulando" anzeigen</label>';
            if (!fc.showPowered) h += '<div style="margin-top:6px;padding:8px 10px;background:#fef3c7;border:1px solid #f59e0b33;border-radius:8px;font-size:12px;color:#92400e"><i class="fas fa-coins" style="margin-right:4px;color:#f59e0b"></i><strong>3 Credits / Monat</strong> fuer White-Label</div>';
            h += '</div>';
        }
        h += '<div class="b-set-group"><label>Automatische Anpassungen</label>'
            + '<label style="display:flex;align-items:center;gap:6px;font-size:13px;margin-bottom:4px"><input type="checkbox" '+(fc.adjustCookie?'checked':'')+' onchange="LPBuilderFooter.update(\'adjustCookie\',this.checked)"> Cookie-Banner ueber Footer</label>'
            + '<label style="display:flex;align-items:center;gap:6px;font-size:13px;margin-bottom:4px"><input type="checkbox" '+(fc.adjustSticky?'checked':'')+' onchange="LPBuilderFooter.update(\'adjustSticky\',this.checked)"> Sticky CTA ueber Footer</label>'
            + '<label style="display:flex;align-items:center;gap:6px;font-size:13px"><input type="checkbox" '+(fc.adjustBubble?'checked':'')+' onchange="LPBuilderFooter.update(\'adjustBubble\',this.checked)"> KI-Agent Bubble ueber Footer</label></div>';
        body.innerHTML = h;
        settings.classList.add('open');
    }

    window.LPBuilderFooter = {
        showPanel: showPanel, update: update, renderHtml: renderHtml, getDefaults: getDefaults,
        applyPreset: function(i) { flushSocialDOM(); var p=PRESETS[i]; if(!p)return; var fc=getFooterConfig(); var pri=(LPBuilder.getData().globalStyles||{}).primaryColor||'#8b5cf6'; fc.layout=p.layout; fc.bgColor=p.bg==='__primary__'?pri:p.bg; fc.textColor=p.text; fc.borderTop=p.border; fc.columns=p.cols; save(fc); showPanel(); },
        updateLink: function(i,k,v) { flushSocialDOM(); var fc=getFooterConfig(); fc.links[i][k]=v; save(fc); },
        addLink: function() { flushSocialDOM(); var fc=getFooterConfig(); fc.links.push({label:'Neuer Link',url:'#'}); save(fc); showPanel(); },
        removeLink: function(i) { flushSocialDOM(); var fc=getFooterConfig(); fc.links.splice(i,1); save(fc); showPanel(); },
        saveSocials: function() { flushSocialDOM(); save(getFooterConfig()); Toast.success('Social Links gespeichert'); showPanel(); },
        updateAbout: function(k,v) { flushSocialDOM(); var fc=getFooterConfig(); if(!fc.about||Array.isArray(fc.about))fc.about={}; fc.about[k]=v||''; save(fc); if(k==='image')showPanel(); },
        pickAboutImage: function() {
            var inp = document.createElement('input');
            inp.type = 'file'; inp.accept = 'image/*';
            inp.onchange = async function() {
                if (!inp.files[0]) return;
                Toast.info('Bild wird hochgeladen...');
                try {
                    var url = await uploadImage(inp.files[0]);
                    if (url) { window.LPBuilderFooter.updateAbout('image', url); Toast.success('Bild hochgeladen'); }
                    else { Toast.error('Upload: keine URL erhalten'); }
                } catch(e) { Toast.error('Upload fehlgeschlagen: ' + (e.message||'Fehler')); }
            };
            inp.click();
        }
    };
})();
