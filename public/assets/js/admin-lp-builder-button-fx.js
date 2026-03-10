/**
 * glulando.de — Button Element FX Patch v2.0
 * Marketing: Subtext, Countdown, Emoji, PulseRing, Badge, Sticky, Gradient
 * + Schatten, Animation, Hover, Icon
 */
(function() {
    var S = window.LPBuilderSettings;
    if (!S) return;
    var _prevShow = S.showElement;
    function esc(s){return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
    function sec(t){return '<div style="font-weight:700;font-size:12px;text-transform:uppercase;color:#64748b;margin:16px 0 6px;letter-spacing:1px">'+t+'</div>';}
    function sl(l,v,mn,mx,u,k,tg){tg=tg||'styles';var n=parseInt(v)||0,uid='bfx-'+k+'-'+Math.random().toString(36).substr(2,4);return '<div class="b-set-group"><label>'+l+': <strong id="'+uid+'">'+n+u+'</strong></label><input type="range" min="'+mn+'" max="'+mx+'" value="'+n+'" class="b-slider" oninput="document.getElementById(\''+uid+'\').textContent=this.value+\''+u+'\';LPBuilderSettings.updateEl(\''+tg+'\',\''+k+'\',this.value+\''+u+'\')"></div>';}
    function col(l,v,k,tg){tg=tg||'styles';var cv=(v||'#000000');if(cv.length>7&&cv[0]==='#')cv=cv.substring(0,7);if(cv.indexOf('rgba')===0)cv='#000000';return '<div class="b-set-group"><label>'+l+'</label><div style="display:flex;gap:6px"><input type="color" value="'+cv+'" style="width:44px;height:36px" onchange="LPBuilderSettings.updateEl(\''+tg+'\',\''+k+'\',this.value)"><input type="text" value="'+esc(v||'')+'" style="flex:1" onchange="LPBuilderSettings.updateEl(\''+tg+'\',\''+k+'\',this.value)"></div></div>';}
    function sel(l,v,opts,k,tg){tg=tg||'styles';var o=opts.map(function(op){return '<option value="'+op[0]+'"'+(op[0]===v?' selected':'')+'>'+op[1]+'</option>';}).join('');return '<div class="b-set-group"><label>'+l+'</label><select onchange="LPBuilderSettings.updateAndRefresh(\''+tg+'\',\''+k+'\',this.value)">'+o+'</select></div>';}
    function txt(l,v,k,tg){tg=tg||'content';return '<div class="b-set-group"><label>'+l+'</label><input type="text" value="'+esc(v)+'" onchange="LPBuilderSettings.updateEl(\''+tg+'\',\''+k+'\',this.value)"></div>';}
    function chk(l,v,k,tg){tg=tg||'styles';var ch=v?'checked':'';return '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer"><input type="checkbox" '+ch+' onchange="LPBuilderSettings.updateAndRefresh(\''+tg+'\',\''+k+'\',this.checked?\'1\':\'\')" style="width:18px;height:18px;accent-color:#8b5cf6"> '+l+'</label></div>';}
    function hint(t){return '<div class="b-set-group"><p style="font-size:11px;color:#94a3b8;margin:0">'+t+'</p></div>';}

    S.showElement = function(el, si, ci, ei) {
        _prevShow(el, si, ci, ei);
        if (el.type !== 'button') return;
        var c = el.content || {}, s = el.styles || {};
        var panel = document.querySelector('#builder-settings .b-set-body');
        if (!panel) return;
        var h = panel.innerHTML;

        // --- Marketing ---
        h += sec('Marketing');
        h += txt('Subtext (Vertrauen)', c.subtext||'', 'subtext');
        h += hint('z.B. "✓ 30 Tage Geld-zurück" oder "Nur noch 3 Plätze"');
        h += txt('Emoji Prefix', c.emojiPrefix||'', 'emojiPrefix');
        h += txt('Emoji Suffix', c.emojiSuffix||'', 'emojiSuffix');
        h += hint('z.B. 🚀 🔥 ⚡ 💰 ✨ 🎯 👉');
        h += txt('Badge-Text', c.badgeText||'', 'badgeText');
        h += hint('z.B. "🔥 247 verkauft" — wird oben rechts angezeigt');

        // --- Countdown ---
        h += sec('Countdown im Button');
        h += chk('Countdown aktivieren', c.btnCountdown, 'btnCountdown', 'content');
        if (c.btnCountdown) {
            h += sl('Minuten', parseInt(c.btnCountdownMin)||15, 1, 120, '', 'btnCountdownMin', 'content');
            h += hint('Evergreen-Timer startet bei jedem Besuch neu');
        }

        // --- Gradient ---
        h += sec('Hintergrund');
        h += sel('Modus', s.btnBgMode||'solid', [['solid','Solid'],['gradient','Gradient']], 'btnBgMode');
        if (s.btnBgMode === 'gradient') {
            h += col('Farbe Von', s.btnGradFrom||'#8b5cf6', 'btnGradFrom');
            h += col('Farbe Bis', s.btnGradTo||'#3b82f6', 'btnGradTo');
            h += sel('Richtung', s.btnGradDir||'135deg', [['90deg','→ Rechts'],['135deg','↘ Diagonal'],['180deg','↓ Unten'],['45deg','↗ Diagonal hoch'],['270deg','← Links']], 'btnGradDir');
        }

        // --- Schatten ---
        h += sec('Schatten');
        h += sl('X-Offset', parseInt(s.btnShadowX)||0, -30, 30, 'px', 'btnShadowX');
        h += sl('Y-Offset', parseInt(s.btnShadowY)||4, -30, 30, 'px', 'btnShadowY');
        h += sl('Blur', parseInt(s.btnShadowBlur)||0, 0, 60, 'px', 'btnShadowBlur');
        h += sl('Spread', parseInt(s.btnShadowSpread)||0, -10, 30, 'px', 'btnShadowSpread');
        h += col('Farbe', s.btnShadowColor||'rgba(0,0,0,0.25)', 'btnShadowColor');

        // --- Animation ---
        h += sec('Animation');
        h += sel('Animation', s.btnAnimation||'none', [['none','Keine'],['bounce','Bounce'],['pulse','Pulse'],['glow','Glow'],['shake','Shake'],['wiggle','Wiggle']], 'btnAnimation');
        h += chk('Pulsierender Ring', s.btnPulseRing, 'btnPulseRing');

        // --- Hover ---
        h += sec('Hover-Effekt');
        h += sel('Hover', s.btnHover||'none', [['none','Standard'],['scale','Vergroessern'],['lift','Anheben'],['glow','Leuchten'],['darken','Abdunkeln'],['press','Druecken']], 'btnHover');

        // --- Sticky ---
        h += sec('Sticky CTA');
        h += chk('Button unten fixieren (mobil)', s.btnSticky, 'btnSticky');
        h += hint('Button bleibt beim Scrollen am unteren Rand sichtbar');

        // --- Icon ---
        h += sec('Icon');
        h += txt('Icon-Klasse', c.btnIcon||'', 'btnIcon');
        h += hint('z.B. fa-arrow-right, fa-rocket, fa-check');
        h += sel('Position', c.btnIconPos||'right', [['left','Links'],['right','Rechts']], 'btnIconPos', 'content');

        panel.innerHTML = h;
    };

    // --- Build helpers ---
    var BFx = window.LPBuilderButtonFx = {
        buildBtnStyle: function(s) {
            var st = '';
            // Gradient
            if (s.btnBgMode === 'gradient') st += 'background:linear-gradient('+( s.btnGradDir||'135deg')+','+(s.btnGradFrom||'#8b5cf6')+','+(s.btnGradTo||'#3b82f6')+')!important;';
            // Shadow
            var sx=parseInt(s.btnShadowX)||0,sy=parseInt(s.btnShadowY)||0,sb=parseInt(s.btnShadowBlur)||0,ss=parseInt(s.btnShadowSpread)||0;
            if(sb>0||sx!==0||sy!==0) st+='box-shadow:'+sx+'px '+sy+'px '+sb+'px '+ss+'px '+(s.btnShadowColor||'rgba(0,0,0,0.25)')+';';
            // Animation
            if(s.btnAnimation&&s.btnAnimation!=='none'){var dur={bounce:'2s',pulse:'2s',glow:'2s',shake:'0.8s',wiggle:'1.5s'};st+='animation:lp-btn-'+s.btnAnimation+' '+(dur[s.btnAnimation]||'2s')+' infinite;';}
            if(s.btnHover&&s.btnHover!=='none') st+='transition:all .25s ease;';
            // Pulse ring needs position relative
            if(s.btnPulseRing) st+='position:relative;overflow:visible;';
            return st;
        },
        btnAttrs: function(s) {
            var a='';
            if(s.btnHover&&s.btnHover!=='none') a+=' data-btn-hover="'+s.btnHover+'"';
            if(s.btnPulseRing) a+=' data-btn-pulse="1"';
            if(s.btnSticky) a+=' data-btn-sticky="1"';
            return a;
        },
        buildText: function(c) {
            var t = _esc(c.text||'Button');
            if(c.emojiPrefix) t = c.emojiPrefix + ' ' + t;
            if(c.emojiSuffix) t = t + ' ' + c.emojiSuffix;
            if(c.btnCountdown) t += ' <span data-btn-cd="'+(parseInt(c.btnCountdownMin)||15)+'" style="font-variant-numeric:tabular-nums"></span>';
            // Icon wrap
            if(c.btnIcon){
                var icon='<i class="fas '+_esc(c.btnIcon)+'" style="font-size:inherit"></i>';
                var gap='<span style="display:inline-flex;align-items:center;gap:8px">';
                t = c.btnIconPos==='left' ? gap+icon+t+'</span>' : gap+t+icon+'</span>';
            }
            return t;
        },
        buildBadge: function(c) {
            if(!c.badgeText) return '';
            return '<span style="position:absolute;top:-10px;right:-10px;background:#ef4444;color:#fff;font-size:11px;font-weight:700;padding:3px 8px;border-radius:20px;white-space:nowrap;box-shadow:0 2px 8px rgba(239,68,68,.4);animation:lp-btn-pulse 2s infinite">'+_esc(c.badgeText)+'</span>';
        },
        buildSubtext: function(c, align) {
            if(!c.subtext) return '';
            return '<div style="font-size:13px;color:#94a3b8;margin-top:6px;text-align:'+(align||'center')+'">'+_esc(c.subtext)+'</div>';
        },
        buildStickyWrap: function(s, inner) {
            if(!s.btnSticky) return inner;
            return '<div data-sticky-cta style="position:fixed;bottom:0;left:0;right:0;z-index:999;padding:12px 16px;background:linear-gradient(transparent,rgba(0,0,0,.06) 30%,rgba(0,0,0,.12));text-align:center;pointer-events:none;display:none"><div style="pointer-events:auto">'+inner+'</div></div>';
        }
    };

    function _esc(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML;}

    // --- CSS ---
    var css = document.createElement('style');
    css.id = 'lp-btn-fx-css';
    css.textContent =
        '@keyframes lp-btn-bounce{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}'
        +'@keyframes lp-btn-pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}'
        +'@keyframes lp-btn-glow{0%,100%{box-shadow:0 0 5px rgba(139,92,246,.4)}50%{box-shadow:0 0 25px rgba(139,92,246,.8),0 0 50px rgba(139,92,246,.3)}}'
        +'@keyframes lp-btn-shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-4px)}75%{transform:translateX(4px)}}'
        +'@keyframes lp-btn-wiggle{0%,100%{transform:rotate(0)}25%{transform:rotate(-2deg)}75%{transform:rotate(2deg)}}'
        +'@keyframes lp-btn-ring{0%{transform:scale(1);opacity:.6}100%{transform:scale(1.5);opacity:0}}'
        +'[data-btn-hover="scale"]:hover{transform:scale(1.06)!important}'
        +'[data-btn-hover="lift"]:hover{transform:translateY(-3px)!important;box-shadow:0 8px 25px rgba(0,0,0,.2)!important}'
        +'[data-btn-hover="glow"]:hover{box-shadow:0 0 20px rgba(139,92,246,.6),0 0 40px rgba(139,92,246,.2)!important}'
        +'[data-btn-hover="darken"]:hover{filter:brightness(85%)!important}'
        +'[data-btn-hover="press"]:hover{transform:scale(.97)!important}'
        +'[data-btn-pulse]::after{content:"";position:absolute;inset:-4px;border-radius:inherit;border:2px solid currentColor;animation:lp-btn-ring 2s ease-out infinite;pointer-events:none}';
    document.head.appendChild(css);

    // --- Patch Editor Render ---
    var E = window.LPBuilderElements;
    if (E) {
        var _prev = E.render;
        E.render = function(el) {
            if (el.type !== 'button') return _prev(el);
            var c=el.content||{},s=el.styles||{};
            var bg=s.bgColor||'var(--primary,#8b5cf6)',align=s.textAlign||'center';
            var w=s.btnWidth==='100%'?'display:block;width:100%':'display:inline-block';
            var outline=(bg==='transparent')?';border:2px solid '+(s.color||'#8b5cf6'):'';
            var fxSt=BFx.buildBtnStyle(s),fxAttr=BFx.btnAttrs(s),txt=BFx.buildText(c);
            var badge=BFx.buildBadge(c);
            var btn='<span style="'+w+';background:'+bg+';color:'+(s.color||'#fff')+';padding:'+(s.padding||'14px 32px')+';border-radius:'+(s.borderRadius||'12px')+';font-size:'+(s.fontSize||'18px')+';font-weight:700;cursor:default;text-align:center'+outline+';position:relative;'+fxSt+'"'+fxAttr+'>'+txt+badge+'</span>';
            return '<div style="text-align:'+align+'">'+btn+BFx.buildSubtext(c,align)+'</div>';
        };
    }

    // --- Countdown timer startup ---
    setInterval(function(){
        document.querySelectorAll('[data-btn-cd]').forEach(function(sp){
            if(sp._cdInit) return;
            sp._cdInit = true;
            var mins = parseInt(sp.getAttribute('data-btn-cd'))||15;
            var key = 'lp_btncd_' + mins;
            var end = parseInt(sessionStorage.getItem(key)||'0');
            if(!end || end < Date.now()) { end = Date.now() + mins*60000; sessionStorage.setItem(key, end); }
            (function tick(){
                var rem = Math.max(0, end - Date.now());
                var m = Math.floor(rem/60000), sec = Math.floor((rem%60000)/1000);
                sp.textContent = '— ' + String(m).padStart(2,'0') + ':' + String(sec).padStart(2,'0');
                if(rem > 0) setTimeout(tick, 1000);
                else sp.textContent = '— 00:00';
            })();
        });
    }, 500);

    // --- Sticky CTA observer ---
    setInterval(function(){
        document.querySelectorAll('[data-sticky-cta]').forEach(function(el){
            if(el._stickyInit) return;
            el._stickyInit = true;
            el.style.display = 'block';
        });
    }, 500);
})();
