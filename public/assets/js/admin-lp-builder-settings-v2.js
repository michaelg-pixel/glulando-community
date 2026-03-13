/**
 * glulando.de — Page Builder Settings V2 v2.0
 * v2.0 — before_after: image upload buttons with thumbnail preview
 */
(function() {
    var S = window.LPBuilderSettings;
    if (!S) return;
    var _show = S.showElement;
    var _uAndR = S.updateAndRefresh;

    S.updateAndRefresh = function(target, key, value) {
        var cur = S._cur;
        if (!cur || !cur.el || !PANELS[cur.el.type]) {
            _uAndR.call(S, target, key, value);
            return;
        }
        var d = LPBuilder.getData();
        var el = d.sections[cur.si] && d.sections[cur.si].columns[cur.ci] && d.sections[cur.si].columns[cur.ci].elements[cur.ei];
        if (!el) return;
        if (target === 'content') { el.content = Object.assign({}, el.content || {}); el.content[key] = value; }
        else if (target === 'styles') { el.styles = Object.assign({}, el.styles || {}); el.styles[key] = value; }
        LPBuilder.render();
        S.showElement(el, cur.si, cur.ci, cur.ei);
    };

    S.showElement = function(el, si, ci, ei) {
        if (!PANELS[el.type]) { S._cur = null; return _show(el, si, ci, ei); }
        _show(el, si, ci, ei);
        S._cur = { si:si, ci:ci, ei:ei, el:el };
        var settings = document.getElementById('builder-settings');
        var panel = settings && settings.querySelector('.b-set-body');
        var h = settings && settings.querySelector('.b-set-header');
        if (h) h.innerHTML = '<i class="fas fa-edit"></i> '+el.type.replace(/_/g,' ')+' <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (panel) panel.innerHTML = PANELS[el.type](el.content||{}, el.styles||{});
        if (settings) settings.classList.add('open');
    };

    function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
    function tf(l,v,k,t) { t=t||'content'; return '<div class="b-set-group"><label>'+l+'</label><input type="text" value="'+esc(v)+'" onchange="LPBuilderSettings.updateEl(\''+t+'\',\''+k+'\',this.value)"></div>'; }
    function cf(l,v,k,t) { t=t||'styles'; return '<div class="b-set-group"><label>'+l+'</label><div style="display:flex;gap:6px"><input type="color" value="'+(v||'#8b5cf6')+'" style="width:44px;height:36px" onchange="LPBuilderSettings.updateEl(\''+t+'\',\''+k+'\',this.value)"><input type="text" value="'+esc(v)+'" style="flex:1" onchange="LPBuilderSettings.updateEl(\''+t+'\',\''+k+'\',this.value)"></div></div>'; }
    function sf(l,v,opts,k,t) { t=t||'content'; return '<div class="b-set-group"><label>'+l+'</label><select onchange="LPBuilderSettings.updateAndRefresh(\''+t+'\',\''+k+'\',this.value)">'+opts.map(function(o){return '<option value="'+o[0]+'"'+(o[0]===v?' selected':'')+'>'+o[1]+'</option>';}).join('')+'</select></div>'; }
    function cb(l,v,k,t) { t=t||'content'; return '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px"><input type="checkbox" '+(v?'checked':'')+' onchange="LPBuilderSettings.updateAndRefresh(\''+t+'\',\''+k+'\',this.checked)"> '+l+'</label></div>'; }
    function ta(l,v,k,t) { t=t||'content'; return '<div class="b-set-group"><label>'+l+'</label><textarea rows="3" onchange="LPBuilderSettings.updateEl(\''+t+'\',\''+k+'\',this.value)">'+esc(v)+'</textarea></div>'; }

    /** Image upload field with thumbnail preview for any content key */
    function imgUpload(label, src, contentKey) {
        var thumb = src
            ? '<img src="'+esc(src)+'" style="width:100%;max-height:80px;object-fit:cover;border-radius:6px;margin-bottom:6px;display:block">'
            : '<div style="border:2px dashed #cbd5e1;border-radius:8px;padding:16px;text-align:center;color:#94a3b8;margin-bottom:6px"><i class="fas fa-cloud-upload-alt" style="font-size:18px;display:block;margin-bottom:4px"></i><span style="font-size:11px">Bild hochladen</span></div>';
        return '<div class="b-set-group"><label>'+label+'</label>'
            + thumb
            + '<input type="file" accept="image/*" onchange="LPBuilderSettings.uploadImageToKey(this,\''+contentKey+'\')" style="font-size:12px">'
            + '<input type="text" value="'+esc(src)+'" placeholder="oder URL einfuegen" style="margin-top:4px;font-size:12px" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\''+contentKey+'\',this.value)">'
            + '</div>';
    }

    /* ── Trust Badge Presets ── */
    var BADGE_PRESETS = [
        { name:'Vertrauen', icon:'fa-shield-alt', color:'#10b981', variant:'cards', badges:[
            {icon:'fa-shield-alt',label:'SSL gesichert'},{icon:'fa-undo',label:'30 Tage Garantie'},{icon:'fa-lock',label:'Sichere Zahlung'},{icon:'fa-headset',label:'24/7 Support'}
        ]},
        { name:'Qualitaet', icon:'fa-award', color:'#8b5cf6', variant:'cards', badges:[
            {icon:'fa-award',label:'Premium Qualitaet'},{icon:'fa-star',label:'Top bewertet'},{icon:'fa-users',label:'10.000+ Kunden'},{icon:'fa-gem',label:'Exklusiv'}
        ]},
        { name:'E-Commerce', icon:'fa-shopping-bag', color:'#3b82f6', variant:'banner', badges:[
            {icon:'fa-truck',label:'Gratis Versand'},{icon:'fa-undo',label:'Kostenlose Retoure'},{icon:'fa-credit-card',label:'Ratenzahlung'},{icon:'fa-box',label:'Schneller Versand'}
        ]},
        { name:'Coaching', icon:'fa-graduation-cap', color:'#f59e0b', variant:'cards', badges:[
            {icon:'fa-graduation-cap',label:'Zertifiziert'},{icon:'fa-video',label:'Live Sessions'},{icon:'fa-infinity',label:'Lebenslanger Zugang'},{icon:'fa-comments',label:'Community'}
        ]},
        { name:'SaaS / Software', icon:'fa-cloud', color:'#06b6d4', variant:'banner', badges:[
            {icon:'fa-cloud',label:'Cloud-basiert'},{icon:'fa-sync',label:'Auto-Updates'},{icon:'fa-database',label:'DSGVO konform'},{icon:'fa-rocket',label:'99.9% Uptime'}
        ]},
        { name:'Gesundheit', icon:'fa-heartbeat', color:'#ef4444', variant:'cards', badges:[
            {icon:'fa-heartbeat',label:'Klinisch getestet'},{icon:'fa-leaf',label:'100% Natuerlich'},{icon:'fa-flask',label:'Laborgepreuft'},{icon:'fa-certificate',label:'GMP zertifiziert'}
        ]},
        { name:'Finanzen', icon:'fa-chart-line', color:'#059669', variant:'minimal', badges:[
            {icon:'fa-chart-line',label:'Nachweisbare Resultate'},{icon:'fa-user-shield',label:'Datenschutz'},{icon:'fa-hand-holding-usd',label:'Geld-zurueck-Garantie'},{icon:'fa-clock',label:'Sofort-Zugang'}
        ]},
        { name:'Minimal (3)', icon:'fa-check-circle', color:'#64748b', variant:'minimal', badges:[
            {icon:'fa-check-circle',label:'Verifiziert'},{icon:'fa-lock',label:'Sicher'},{icon:'fa-thumbs-up',label:'Empfohlen'}
        ]}
    ];

    function buildPresetGrid() {
        var h = '<div class="b-set-group"><label><i class="fas fa-magic" style="margin-right:4px;color:#8b5cf6"></i>Vorlagen</label>'
            + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px">';
        BADGE_PRESETS.forEach(function(pr, i) {
            h += '<div onclick="LPBuilderSettingsV2.applyBadgePreset('+i+')" style="cursor:pointer;border:1px solid #e2e8f0;border-radius:8px;padding:10px;text-align:center;transition:all .15s;background:#fff" onmouseover="this.style.borderColor=\''+pr.color+'\';this.style.background=\''+pr.color+'08\'" onmouseout="this.style.borderColor=\'#e2e8f0\';this.style.background=\'#fff\'">'
                + '<i class="fas '+pr.icon+'" style="font-size:18px;color:'+pr.color+';display:block;margin-bottom:4px"></i>'
                + '<span style="font-size:11px;font-weight:600;color:#374151">'+pr.name+'</span>'
                + '</div>';
        });
        h += '</div></div>';
        return h;
    }

    var PANELS = {
        email_optin: function(c) {
            return tf('Headline',c.headline||'','headline') + tf('Subline',c.subline||'','subline')
                + tf('Placeholder',c.placeholder||'','placeholder') + tf('Button-Text',c.btn_text||'','btn_text')
                + cf('Button-Farbe',c.btn_color||'#8b5cf6','btn_color','content')
                + cb('Name-Feld anzeigen',c.name_field,'name_field');
        },
        order_bump: function(c) {
            var benefits = c.benefits||[];
            var urlWarn = !c.checkout_url ? '<p style="color:#ef4444;font-size:11px;margin-top:2px"><i class="fas fa-exclamation-triangle"></i> Pflichtfeld — wohin soll der User nach dem Haekchen weitergeleitet werden?</p>' : '';
            var h = sf('Variante',c.variant||'premium',[['minimal','Minimal'],['card','Card'],['ribbon','Ribbon'],['premium','Premium (Glow)']],'variant')
                + '<div class="b-set-group"><label><i class="fas fa-shopping-cart" style="margin-right:4px;color:#8b5cf6"></i>Checkout-URL</label>'
                + '<input type="text" value="'+esc(c.checkout_url||'')+'" placeholder="https://checkout.example.com/..." onchange="LPBuilderSettings.updateEl(\'content\',\'checkout_url\',this.value)" style="'+(c.checkout_url?'':'border-color:#ef4444')+'">'
                + urlWarn
                + '<p class="b-set-hint">Besucher wird hierhin weitergeleitet wenn er das Haekchen setzt</p></div>'
                + tf('Titel',c.title||'','title')
                + ta('Beschreibung',c.desc||'','desc')
                + '<div style="display:flex;gap:6px"><div style="flex:1">' + tf('Preis',c.price||'','price') + '</div><div style="flex:1">' + tf('Originalpreis',c.original_price||'','original_price') + '</div></div>'
                + tf('Bild-URL',c.image_url||'','image_url')
                + tf('Badge-Text ({savings} = %)',c.badge_text||'','badge_text')
                + tf('Urgency-Text',c.urgency_text||'','urgency_text')
                + tf('Garantie-Text',c.guarantee_text||'','guarantee_text')
                + tf('CTA-Label',c.cta_label||'','cta_label')
                + cf('Highlight-Farbe',c.highlight_color||'#f59e0b','highlight_color','content')
                + cb('Glow-Animation',c.animate,'animate')
                + cb('Vorausgewaehlt',c.checked,'checked');
            h += '<div class="b-set-group"><label>Vorteile ('+benefits.length+')</label>';
            benefits.forEach(function(b,i) {
                h += '<div style="display:flex;gap:4px;margin-bottom:4px">'
                    + '<input type="text" value="'+esc(b)+'" style="flex:1" onchange="LPBuilderSettingsV2.updateBenefit('+i+',this.value)">'
                    + '<button onclick="LPBuilderSettingsV2.removeBenefit('+i+')" style="color:#ef4444;background:none;border:none;cursor:pointer"><i class="fas fa-times"></i></button></div>';
            });
            h += '<button class="b-set-btn-sm" onclick="LPBuilderSettingsV2.addBenefit()"><i class="fas fa-plus"></i> Vorteil</button></div>';
            return h;
        },
        pricing_table: function(c) {
            var plans = c.plans||[];
            var h = '<div class="b-set-group"><label>Preis-Pakete ('+plans.length+')</label>';
            plans.forEach(function(p,i) {
                h += '<div style="border:1px solid #e2e8f0;border-radius:8px;padding:10px;margin-bottom:8px">'
                    + '<input type="text" value="'+esc(p.name||'')+'" placeholder="Name" style="margin-bottom:4px" onchange="LPBuilderSettingsV2.updatePlan('+i+',\'name\',this.value)">'
                    + '<div style="display:flex;gap:4px"><input type="text" value="'+esc(p.price||'')+'" placeholder="Preis" style="width:60px" onchange="LPBuilderSettingsV2.updatePlan('+i+',\'price\',this.value)">'
                    + '<input type="text" value="'+esc(p.period||'')+'" placeholder="/Mo" style="width:50px" onchange="LPBuilderSettingsV2.updatePlan('+i+',\'period\',this.value)"></div>'
                    + '<label style="font-size:12px;display:flex;gap:4px;margin-top:4px"><input type="checkbox" '+(p.highlight?'checked':'')+' onchange="LPBuilderSettingsV2.updatePlan('+i+',\'highlight\',this.checked)"> Hervorgehoben</label>'
                    + '<button class="b-set-btn-sm" style="margin-top:4px;color:#ef4444" onclick="LPBuilderSettingsV2.removePlan('+i+')"><i class="fas fa-trash"></i></button>'
                    + '</div>';
            });
            h += '<button class="b-set-btn-sm" onclick="LPBuilderSettingsV2.addPlan()"><i class="fas fa-plus"></i> Paket</button></div>';
            return h;
        },
        popup_button: function(c,s) {
            return tf('Button-Text',c.text||'','text')
                + sf('Popup-Typ',c.popup_type||'video',[['video','Video'],['form','Formular'],['text','Text'],['checkout','Checkout']],'popup_type')
                + tf('Popup-Inhalt/URL',c.popup_content||'','popup_content')
                + cf('Button-Farbe',s.bgColor||'#8b5cf6','bgColor','styles')
                + cf('Textfarbe',s.color||'#fff','color','styles');
        },
        sticky_cta: function(c) {
            return tf('Button-Text',c.text||'','text') + tf('URL',c.url||'#','url')
                + sf('Position',c.position||'bottom',[['bottom','Unten (Standard)'],['top','Oben']],'position')
                + cf('Hintergrund',c.bg||'#1e293b','bg','content')
                + cf('Button-Farbe',c.btn_color||'#8b5cf6','btn_color','content')
                + tf('Subtext',c.subtext||'','subtext')
                + cb('Schliessbar (X-Button)',c.dismissible,'dismissible');
        },
        trust_badges: function(c) {
            var badges = c.badges||[];
            var h = buildPresetGrid()
                + '<hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0">'
                + sf('Variante',c.variant||'cards',[['cards','Karten'],['banner','Banner'],['minimal','Minimal']],'variant')
                + cf('Icon-Farbe',c.icon_color||'#10b981','icon_color','content')
                + cf('Hintergrund',c.bg_color||'#f8fafc','bg_color','content');
            h += '<div class="b-set-group"><label>Badges ('+badges.length+')</label>';
            badges.forEach(function(b,i) {
                h += '<div style="display:flex;gap:4px;margin-bottom:4px">'
                    + '<input type="text" value="'+esc(b.icon||'')+'" placeholder="fa-icon" style="width:100px" onchange="LPBuilderSettingsV2.updateBadge('+i+',\'icon\',this.value)">'
                    + '<input type="text" value="'+esc(b.label||'')+'" placeholder="Label" style="flex:1" onchange="LPBuilderSettingsV2.updateBadge('+i+',\'label\',this.value)">'
                    + '<button onclick="LPBuilderSettingsV2.removeBadge('+i+')" style="color:#ef4444"><i class="fas fa-times"></i></button></div>';
            });
            h += '<button class="b-set-btn-sm" onclick="LPBuilderSettingsV2.addBadge()"><i class="fas fa-plus"></i> Badge</button></div>';
            h += '<div class="b-set-group"><p class="b-set-hint"><i class="fas fa-info-circle" style="margin-right:4px"></i>Icons: fa-shield-alt, fa-lock, fa-undo, fa-headset, fa-check-circle, fa-award, fa-star, fa-heart, fa-thumbs-up, fa-truck, fa-cloud, fa-rocket</p></div>';
            return h;
        },
        star_rating: function(c) {
            return '<div class="b-set-group"><label>Rating: <strong id="rv-rating">'+(c.rating||4.9)+'</strong></label>'
                + '<input type="range" min="1" max="5" step="0.1" value="'+(c.rating||4.9)+'" oninput="document.getElementById(\'rv-rating\').textContent=this.value;LPBuilderSettings.updateEl(\'content\',\'rating\',+this.value)"></div>'
                + tf('Anzahl',''+(c.count||847),'count') + tf('Label',c.label||'','label');
        },
        logo_bar: function(c) {
            return tf('Headline',c.headline||'','headline')
                + '<div class="b-set-group"><label>Logos</label><p class="b-set-hint">Komma-getrennte Namen oder Bild-URLs</p>'
                + '<textarea rows="3" onchange="LPBuilderSettings.updateEl(\'content\',\'logos\',this.value.split(\',\').map(function(s){return s.trim()}))">'+(c.logos||[]).join(', ')+'</textarea></div>';
        },
        counter: function(c) {
            var items = c.items||[];
            var h = '<div class="b-set-group"><label>Zaehler</label>';
            items.forEach(function(it,i) {
                h += '<div style="display:flex;gap:4px;margin-bottom:4px">'
                    + '<input type="text" value="'+esc(it.number||'')+'" placeholder="Zahl" style="width:70px" onchange="LPBuilderSettingsV2.updateCounter('+i+',\'number\',this.value)">'
                    + '<input type="text" value="'+esc(it.suffix||'')+'" placeholder="+" style="width:36px" onchange="LPBuilderSettingsV2.updateCounter('+i+',\'suffix\',this.value)">'
                    + '<input type="text" value="'+esc(it.label||'')+'" placeholder="Label" style="flex:1" onchange="LPBuilderSettingsV2.updateCounter('+i+',\'label\',this.value)">'
                    + '<button onclick="LPBuilderSettingsV2.removeCounter('+i+')" style="color:#ef4444"><i class="fas fa-times"></i></button></div>';
            });
            h += '<button class="b-set-btn-sm" onclick="LPBuilderSettingsV2.addCounter()"><i class="fas fa-plus"></i> Zaehler</button></div>';
            return h;
        },
        evergreen_timer: function(c) {
            return tf('Stunden',''+(c.duration_hours||2),'duration_hours') + tf('Minuten',''+(c.duration_min||0),'duration_min')
                + tf('Label',c.label||'','label') + tf('Abgelaufen-Text',c.expired_text||'','expired_text')
                + sf('Nach Ablauf',c.expired_action||'hide',[['hide','Ausblenden'],['redirect','Weiterleiten'],['show','Text anzeigen']],'expired_action');
        },
        seats_counter: function(c) {
            return tf('Gesamt',''+(c.total||20),'total') + tf('Vergeben',''+(c.taken||13),'taken')
                + tf('Label (mit {remaining})',c.label||'','label');
        },
        progress_bar: function(c) {
            return '<div class="b-set-group"><label>Prozent: <strong id="rv-pct">'+(c.percent||83)+'</strong>%</label>'
                + '<input type="range" min="0" max="100" value="'+(c.percent||83)+'" oninput="document.getElementById(\'rv-pct\').textContent=this.value;LPBuilderSettings.updateEl(\'content\',\'percent\',+this.value)"></div>'
                + tf('Label (mit {percent})',c.label||'','label')
                + cf('Farbe',c.color||'#ef4444','color','content')
                + cb('Label anzeigen',c.show_label!==false,'show_label');
        },
        tabs: function(c) {
            var tabs = c.tabs||[];
            var h = '<div class="b-set-group"><label>Tabs ('+tabs.length+')</label>';
            tabs.forEach(function(t,i) {
                h += '<div style="border:1px solid #e2e8f0;border-radius:8px;padding:8px;margin-bottom:6px">'
                    + '<input type="text" value="'+esc(t.title||'')+'" placeholder="Tab-Titel" style="margin-bottom:4px" onchange="LPBuilderSettingsV2.updateTab('+i+',\'title\',this.value)">'
                    + '<textarea rows="2" placeholder="HTML-Inhalt" onchange="LPBuilderSettingsV2.updateTab('+i+',\'html\',this.value)">'+esc(t.html||'')+'</textarea>'
                    + '<button class="b-set-btn-sm" style="color:#ef4444" onclick="LPBuilderSettingsV2.removeTab('+i+')"><i class="fas fa-trash"></i></button></div>';
            });
            h += '<button class="b-set-btn-sm" onclick="LPBuilderSettingsV2.addTab()"><i class="fas fa-plus"></i> Tab</button></div>';
            return h;
        },
        accordion: function(c) {
            var items = c.items||[];
            var h = '<div class="b-set-group"><label>Abschnitte</label>';
            items.forEach(function(it,i) {
                h += '<div style="border:1px solid #e2e8f0;border-radius:8px;padding:8px;margin-bottom:6px">'
                    + '<input type="text" value="'+esc(it.title||'')+'" placeholder="Titel" style="margin-bottom:4px" onchange="LPBuilderSettingsV2.updateAccordion('+i+',\'title\',this.value)">'
                    + '<textarea rows="2" placeholder="Inhalt" onchange="LPBuilderSettingsV2.updateAccordion('+i+',\'html\',this.value)">'+esc(it.html||'')+'</textarea>'
                    + '<button class="b-set-btn-sm" style="color:#ef4444" onclick="LPBuilderSettingsV2.removeAccordion('+i+')"><i class="fas fa-trash"></i></button></div>';
            });
            h += '<button class="b-set-btn-sm" onclick="LPBuilderSettingsV2.addAccordion()"><i class="fas fa-plus"></i> Abschnitt</button></div>';
            return h;
        },
        before_after: function(c) {
            return imgUpload('Vorher-Bild', c.before_src||'', 'before_src')
                + imgUpload('Nachher-Bild', c.after_src||'', 'after_src')
                + tf('Vorher-Label', c.before_label||'Vorher', 'before_label')
                + tf('Nachher-Label', c.after_label||'Nachher', 'after_label');
        },
        carousel: function(c) {
            var items = c.items||[];
            var h = '<div class="b-set-group"><label>Slides ('+items.length+')</label>';
            items.forEach(function(it,i) {
                h += '<div style="border:1px solid #e2e8f0;border-radius:8px;padding:8px;margin-bottom:6px">'
                    + '<textarea rows="2" placeholder="Zitat" onchange="LPBuilderSettingsV2.updateSlide('+i+',\'quote\',this.value)">'+esc(it.quote||'')+'</textarea>'
                    + '<input type="text" value="'+esc(it.author||'')+'" placeholder="Name" onchange="LPBuilderSettingsV2.updateSlide('+i+',\'author\',this.value)">'
                    + '<button class="b-set-btn-sm" style="color:#ef4444" onclick="LPBuilderSettingsV2.removeSlide('+i+')"><i class="fas fa-trash"></i></button></div>';
            });
            h += '<button class="b-set-btn-sm" onclick="LPBuilderSettingsV2.addSlide()"><i class="fas fa-plus"></i> Slide</button></div>'
                + cb('Auto-Rotation',c.auto!==false,'auto') + tf('Geschwindigkeit (Sek)',''+(c.speed||4),'speed');
            return h;
        },
        alert_box: function(c) {
            return sf('Typ',c.type||'info',[['info','Info'],['warning','Warnung'],['success','Erfolg'],['error','Fehler']],'type')
                + ta('Text',c.text||'','text') + cb('Schliessbar',c.dismissible,'dismissible');
        },
        cookie_banner: function(c) {
            return ta('Text',c.text||'','text') + tf('Akzeptieren-Button',c.btn_accept||'','btn_accept')
                + tf('Ablehnen-Button',c.btn_decline||'','btn_decline') + tf('Datenschutz-URL',c.link_url||'','link_url')
                + tf('Datenschutz-Text',c.link_text||'','link_text')
                + sf('Position',c.position||'bottom',[['bottom','Unten'],['top','Oben'],['center','Mitte/Overlay']],'position');
        }
    };

    function getEl() {
        var c = S._cur; if (!c) return null;
        var d = LPBuilder.getData();
        return d.sections[c.si] && d.sections[c.si].columns[c.ci] && d.sections[c.si].columns[c.ci].elements[c.ei];
    }
    function refresh() {
        var c = S._cur; if (!c) return;
        LPBuilder.render();
        S.showElement(c.el, c.si, c.ci, c.ei);
    }

    window.LPBuilderSettingsV2 = {
        applyBadgePreset: function(i) {
            var el = getEl(); if (!el) return;
            var pr = BADGE_PRESETS[i]; if (!pr) return;
            el.content.badges = JSON.parse(JSON.stringify(pr.badges));
            el.content.variant = pr.variant;
            el.content.icon_color = pr.color;
            refresh();
        },
        updatePlan: function(i,k,v) { var el=getEl(); if(el) { el.content.plans[i][k]=v; refresh(); } },
        addPlan: function() { var el=getEl(); if(el) { el.content.plans.push({name:'Neu',price:'0',currency:'\u20ac',period:'/Mo',features:[],btn_text:'Waehlen',highlight:false}); refresh(); } },
        removePlan: function(i) { var el=getEl(); if(el) { el.content.plans.splice(i,1); refresh(); } },
        updateBadge: function(i,k,v) { var el=getEl(); if(el) { el.content.badges[i][k]=v; refresh(); } },
        addBadge: function() { var el=getEl(); if(el) { el.content.badges.push({icon:'fa-check-circle',label:'Neu'}); refresh(); } },
        removeBadge: function(i) { var el=getEl(); if(el) { el.content.badges.splice(i,1); refresh(); } },
        updateCounter: function(i,k,v) { var el=getEl(); if(el) { el.content.items[i][k]=v; refresh(); } },
        addCounter: function() { var el=getEl(); if(el) { el.content.items.push({number:'0',suffix:'',label:'Neu'}); refresh(); } },
        removeCounter: function(i) { var el=getEl(); if(el) { el.content.items.splice(i,1); refresh(); } },
        updateTab: function(i,k,v) { var el=getEl(); if(el) { el.content.tabs[i][k]=v; refresh(); } },
        addTab: function() { var el=getEl(); if(el) { el.content.tabs.push({title:'Neuer Tab',html:'<p>Inhalt</p>'}); refresh(); } },
        removeTab: function(i) { var el=getEl(); if(el) { el.content.tabs.splice(i,1); refresh(); } },
        updateAccordion: function(i,k,v) { var el=getEl(); if(el) { el.content.items[i][k]=v; refresh(); } },
        addAccordion: function() { var el=getEl(); if(el) { el.content.items.push({title:'Neu',html:'<p>Inhalt</p>',open:false}); refresh(); } },
        removeAccordion: function(i) { var el=getEl(); if(el) { el.content.items.splice(i,1); refresh(); } },
        updateSlide: function(i,k,v) { var el=getEl(); if(el) { el.content.items[i][k]=v; refresh(); } },
        addSlide: function() { var el=getEl(); if(el) { el.content.items.push({quote:'Neues Zitat',author:'Name',rating:5}); refresh(); } },
        removeSlide: function(i) { var el=getEl(); if(el) { el.content.items.splice(i,1); refresh(); } },
        updateBenefit: function(i,v) { var el=getEl(); if(el) { if(!el.content.benefits) el.content.benefits=[]; el.content.benefits[i]=v; refresh(); } },
        addBenefit: function() { var el=getEl(); if(el) { if(!el.content.benefits) el.content.benefits=[]; el.content.benefits.push('Neuer Vorteil'); refresh(); } },
        removeBenefit: function(i) { var el=getEl(); if(el&&el.content.benefits) { el.content.benefits.splice(i,1); refresh(); } }
    };
})();
