/**
 * glulando.de — Page Builder Footer Editor v1.0
 * Eigene Rubrik im Builder-Sidebar für Footer-Konfiguration
 * Layout, Farben, Größe, Spalten, Social Links, Presets
 */
(function() {
    var PRESETS = [
        { name: 'Minimal', icon: 'fa-minus', bg: 'transparent', text: '#6B7280', border: '1px solid #E5E7EB', layout: 'inline', cols: 1 },
        { name: 'Professional', icon: 'fa-briefcase', bg: '#1E293B', text: '#94A3B8', border: 'none', layout: 'columns', cols: 3 },
        { name: 'Premium Dark', icon: 'fa-gem', bg: '#0F172A', text: '#CBD5E1', border: 'none', layout: 'columns', cols: 3 },
        { name: 'Clean White', icon: 'fa-feather', bg: '#F9FAFB', text: '#6B7280', border: '1px solid #E5E7EB', layout: 'columns', cols: 2 },
        { name: 'Brand Color', icon: 'fa-palette', bg: '__primary__', text: '#FFFFFF', border: 'none', layout: 'columns', cols: 3 },
        { name: 'Versteckt', icon: 'fa-eye-slash', bg: 'transparent', text: '#9CA3AF', border: 'none', layout: 'hidden', cols: 0 }
    ];
    var SOCIALS = [
        { key: 'instagram', icon: 'fa-instagram', label: 'Instagram', prefix: 'https://instagram.com/' },
        { key: 'youtube', icon: 'fa-youtube', label: 'YouTube', prefix: 'https://youtube.com/' },
        { key: 'tiktok', icon: 'fa-tiktok', label: 'TikTok', prefix: 'https://tiktok.com/@' },
        { key: 'linkedin', icon: 'fa-linkedin', label: 'LinkedIn', prefix: 'https://linkedin.com/in/' },
        { key: 'facebook', icon: 'fa-facebook', label: 'Facebook', prefix: 'https://facebook.com/' },
        { key: 'twitter', icon: 'fa-x-twitter', label: 'X / Twitter', prefix: 'https://x.com/' }
    ];

    function getFooterConfig() {
        var d = LPBuilder.getData();
        if (!d.globalStyles) d.globalStyles = {};
        if (!d.globalStyles.footer) d.globalStyles.footer = getDefaults();
        return d.globalStyles.footer;
    }

    function getDefaults() {
        return {
            layout: 'inline', bgColor: 'transparent', textColor: '#6B7280', borderTop: '1px solid #E5E7EB',
            fontSize: 12, padding: 12, columns: 1, showPowered: true, copyrightText: '© {year}',
            companyName: '', companyDesc: '', links: [
                { label: 'Impressum', url: '/legal/impressum' },
                { label: 'Datenschutz', url: '/legal/datenschutz' },
                { label: 'AGB', url: '/legal/agb' }
            ],
            social: {}, adjustCookie: true, adjustSticky: true, adjustBubble: true
        };
    }

    function save(fc) {
        var d = LPBuilder.getData();
        d.globalStyles.footer = fc;
        LPBuilder.render();
    }

    function update(key, val) {
        var fc = getFooterConfig();
        fc[key] = val;
        save(fc);
        showPanel();
    }

    function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    function showPanel() {
        var settings = document.getElementById('builder-settings');
        if (!settings) return;
        var header = settings.querySelector('.b-set-header');
        var body = settings.querySelector('.b-set-body');
        if (header) header.innerHTML = '<i class="fas fa-shoe-prints"></i> Footer <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (!body) return;
        var fc = getFooterConfig();
        var gs = LPBuilder.getData().globalStyles || {};
        var h = '';

        // Presets
        h += '<div class="b-set-group"><label><i class="fas fa-magic" style="margin-right:4px;color:#8b5cf6"></i>Vorlagen</label>';
        h += '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px">';
        PRESETS.forEach(function(p, i) {
            h += '<div onclick="LPBuilderFooter.applyPreset('+i+')" style="cursor:pointer;border:1px solid #e2e8f0;border-radius:8px;padding:8px;text-align:center;transition:all .15s;background:#fff;font-size:11px" onmouseover="this.style.borderColor=\'#8b5cf6\'" onmouseout="this.style.borderColor=\'#e2e8f0\'">'
                + '<i class="fas '+p.icon+'" style="font-size:14px;display:block;margin-bottom:3px;color:#64748b"></i>'+p.name+'</div>';
        });
        h += '</div></div>';

        // Layout
        var layouts = [['inline','Einzeilig'],['columns','Mehrspaltig'],['hidden','Versteckt']];
        h += '<div class="b-set-group"><label>Layout</label><select onchange="LPBuilderFooter.update(\'layout\',this.value)">';
        layouts.forEach(function(l) { h += '<option value="'+l[0]+'"'+(fc.layout===l[0]?' selected':'')+'>'+l[1]+'</option>'; });
        h += '</select></div>';

        if (fc.layout !== 'hidden') {
            // Spalten (nur bei columns)
            if (fc.layout === 'columns') {
                h += '<div class="b-set-group"><label>Spalten: <strong id="ftr-cols">'+(fc.columns||2)+'</strong></label>'
                    + '<input type="range" min="2" max="4" value="'+(fc.columns||2)+'" oninput="document.getElementById(\'ftr-cols\').textContent=this.value;LPBuilderFooter.update(\'columns\',+this.value)"></div>';
            }

            // Farben
            h += '<div class="b-set-group"><label>Hintergrundfarbe</label><div style="display:flex;gap:6px"><input type="color" value="'+(fc.bgColor==='transparent'?'#ffffff':fc.bgColor)+'" style="width:44px;height:36px" onchange="LPBuilderFooter.update(\'bgColor\',this.value)">'
                + '<input type="text" value="'+esc(fc.bgColor)+'" style="flex:1" onchange="LPBuilderFooter.update(\'bgColor\',this.value)"></div></div>';
            h += '<div class="b-set-group"><label>Textfarbe</label><div style="display:flex;gap:6px"><input type="color" value="'+(fc.textColor||'#6B7280')+'" style="width:44px;height:36px" onchange="LPBuilderFooter.update(\'textColor\',this.value)">'
                + '<input type="text" value="'+esc(fc.textColor)+'" style="flex:1" onchange="LPBuilderFooter.update(\'textColor\',this.value)"></div></div>';

            // Größe
            h += '<div class="b-set-group"><label>Schriftgröße: <strong id="ftr-fs">'+(fc.fontSize||12)+'</strong>px</label>'
                + '<input type="range" min="10" max="18" value="'+(fc.fontSize||12)+'" oninput="document.getElementById(\'ftr-fs\').textContent=this.value;LPBuilderFooter.update(\'fontSize\',+this.value)"></div>';
            h += '<div class="b-set-group"><label>Padding: <strong id="ftr-pad">'+(fc.padding||12)+'</strong>px</label>'
                + '<input type="range" min="4" max="48" value="'+(fc.padding||12)+'" oninput="document.getElementById(\'ftr-pad\').textContent=this.value;LPBuilderFooter.update(\'padding\',+this.value)"></div>';

            // Firmenname + Beschreibung (columns)
            if (fc.layout === 'columns') {
                h += '<div class="b-set-group"><label>Firmenname</label><input type="text" value="'+esc(fc.companyName)+'" onchange="LPBuilderFooter.update(\'companyName\',this.value)"></div>';
                h += '<div class="b-set-group"><label>Kurzbeschreibung</label><textarea rows="2" onchange="LPBuilderFooter.update(\'companyDesc\',this.value)">'+esc(fc.companyDesc)+'</textarea></div>';
            }

            // Copyright
            h += '<div class="b-set-group"><label>Copyright-Text <span style="color:#94a3b8;font-size:11px">({year} = aktuelles Jahr)</span></label>'
                + '<input type="text" value="'+esc(fc.copyrightText)+'" onchange="LPBuilderFooter.update(\'copyrightText\',this.value)"></div>';

            // Links
            var links = fc.links || [];
            h += '<div class="b-set-group"><label>Links ('+links.length+')</label>';
            links.forEach(function(l, i) {
                h += '<div style="display:flex;gap:4px;margin-bottom:4px">'
                    + '<input type="text" value="'+esc(l.label)+'" placeholder="Label" style="width:35%" onchange="LPBuilderFooter.updateLink('+i+',\'label\',this.value)">'
                    + '<input type="text" value="'+esc(l.url)+'" placeholder="URL" style="flex:1" onchange="LPBuilderFooter.updateLink('+i+',\'url\',this.value)">'
                    + '<button onclick="LPBuilderFooter.removeLink('+i+')" style="color:#ef4444;background:none;border:none;cursor:pointer"><i class="fas fa-times"></i></button></div>';
            });
            h += '<button class="b-set-btn-sm" onclick="LPBuilderFooter.addLink()"><i class="fas fa-plus"></i> Link</button></div>';

            // Social Media
            h += '<div class="b-set-group"><label><i class="fab fa-instagram" style="margin-right:4px;color:#E4405F"></i>Social Media</label>';
            var soc = fc.social || {};
            SOCIALS.forEach(function(s) {
                h += '<div style="display:flex;gap:4px;align-items:center;margin-bottom:4px">'
                    + '<i class="fab '+s.icon+'" style="width:20px;text-align:center;color:#64748b"></i>'
                    + '<input type="text" value="'+esc(soc[s.key]||'')+'" placeholder="'+s.label+' URL" style="flex:1;font-size:12px" onchange="LPBuilderFooter.updateSocial(\''+s.key+'\',this.value)">'
                    + '</div>';
            });
            h += '</div>';

            // Powered by
            h += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px"><input type="checkbox" '+(fc.showPowered?'checked':'')+' onchange="LPBuilderFooter.update(\'showPowered\',this.checked)"> "Powered by glulando" anzeigen</label></div>';
        }

        // Verhalten
        h += '<div class="b-set-group"><label>Automatische Anpassungen</label>'
            + '<label style="display:flex;align-items:center;gap:6px;font-size:13px;margin-bottom:4px"><input type="checkbox" '+(fc.adjustCookie?'checked':'')+' onchange="LPBuilderFooter.update(\'adjustCookie\',this.checked)"> Cookie-Banner über Footer</label>'
            + '<label style="display:flex;align-items:center;gap:6px;font-size:13px;margin-bottom:4px"><input type="checkbox" '+(fc.adjustSticky?'checked':'')+' onchange="LPBuilderFooter.update(\'adjustSticky\',this.checked)"> Sticky CTA über Footer</label>'
            + '<label style="display:flex;align-items:center;gap:6px;font-size:13px"><input type="checkbox" '+(fc.adjustBubble?'checked':'')+' onchange="LPBuilderFooter.update(\'adjustBubble\',this.checked)"> KI-Agent Bubble über Footer</label>'
            + '</div>';

        body.innerHTML = h;
        settings.classList.add('open');
    }

    window.LPBuilderFooter = {
        showPanel: showPanel,
        update: update,
        applyPreset: function(i) {
            var p = PRESETS[i]; if (!p) return;
            var fc = getFooterConfig();
            var pri = (LPBuilder.getData().globalStyles||{}).primaryColor || '#8b5cf6';
            fc.layout = p.layout;
            fc.bgColor = p.bg === '__primary__' ? pri : p.bg;
            fc.textColor = p.text;
            fc.borderTop = p.border;
            fc.columns = p.cols;
            save(fc);
            showPanel();
        },
        updateLink: function(i, k, v) { var fc = getFooterConfig(); fc.links[i][k] = v; save(fc); },
        addLink: function() { var fc = getFooterConfig(); fc.links.push({ label: 'Neuer Link', url: '#' }); save(fc); showPanel(); },
        removeLink: function(i) { var fc = getFooterConfig(); fc.links.splice(i, 1); save(fc); showPanel(); },
        updateSocial: function(k, v) { var fc = getFooterConfig(); if (!fc.social) fc.social = {}; fc.social[k] = v; save(fc); },
        getDefaults: getDefaults
    };
})();
