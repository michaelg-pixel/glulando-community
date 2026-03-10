/**
 * glulando.de — Button Element FX Patch v1.0
 * Erweitert Button-Settings: Schatten, Animation, Hover-Effekt
 * Patcht Editor-Render + wird dynamisch aus image-fx geladen
 */
(function() {
    var S = window.LPBuilderSettings;
    if (!S) return;
    var _prevShow = S.showElement;

    function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
    function secTitle(t) { return '<div style="font-weight:700;font-size:12px;text-transform:uppercase;color:#64748b;margin:16px 0 6px;letter-spacing:1px">'+t+'</div>'; }

    function slider(label, val, min, max, unit, key, target) {
        target = target || 'styles';
        var num = parseInt(val) || 0;
        var uid = 'bfx-' + key + '-' + Math.random().toString(36).substr(2,4);
        return '<div class="b-set-group"><label>' + label + ': <strong id="' + uid + '">' + num + unit + '</strong></label>'
            + '<input type="range" min="' + min + '" max="' + max + '" value="' + num + '" class="b-slider" '
            + 'oninput="document.getElementById(\'' + uid + '\').textContent=this.value+\'' + unit + '\';LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value+\'' + unit + '\')"></div>';
    }
    function colorF(label, val, key, target) {
        target = target || 'styles';
        var cv = (val || '#000000');
        if (cv.length > 7 && cv[0] === '#') cv = cv.substring(0,7);
        if (cv.indexOf('rgba') === 0) cv = '#000000';
        return '<div class="b-set-group"><label>' + label + '</label>'
            + '<div style="display:flex;gap:6px"><input type="color" value="' + cv + '" style="width:44px;height:36px" '
            + 'onchange="LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value)">'
            + '<input type="text" value="' + esc(val||'') + '" style="flex:1" '
            + 'onchange="LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value)"></div></div>';
    }
    function selectF(label, val, opts, key, target) {
        target = target || 'styles';
        var o = opts.map(function(op) { return '<option value="'+op[0]+'"'+(op[0]===val?' selected':'')+'>'+op[1]+'</option>'; }).join('');
        return '<div class="b-set-group"><label>' + label + '</label>'
            + '<select onchange="LPBuilderSettings.updateAndRefresh(\'' + target + '\',\'' + key + '\',this.value)">' + o + '</select></div>';
    }
    function textF(label, val, key, target) {
        target = target || 'content';
        return '<div class="b-set-group"><label>' + label + '</label>'
            + '<input type="text" value="' + esc(val) + '" onchange="LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value)"></div>';
    }

    // --- Override showElement for button ---
    S.showElement = function(el, si, ci, ei) {
        _prevShow(el, si, ci, ei);
        if (el.type !== 'button') return;

        var c = el.content || {}, s = el.styles || {};
        var panel = document.querySelector('#builder-settings .b-set-body');
        if (!panel) return;

        // Append FX sections to existing panel content
        var html = panel.innerHTML;

        // --- Schatten ---
        html += secTitle('Schatten');
        html += slider('X-Offset', parseInt(s.btnShadowX)||0, -30, 30, 'px', 'btnShadowX');
        html += slider('Y-Offset', parseInt(s.btnShadowY)||4, -30, 30, 'px', 'btnShadowY');
        html += slider('Blur', parseInt(s.btnShadowBlur)||0, 0, 60, 'px', 'btnShadowBlur');
        html += slider('Spread', parseInt(s.btnShadowSpread)||0, -10, 30, 'px', 'btnShadowSpread');
        html += colorF('Schatten-Farbe', s.btnShadowColor||'rgba(0,0,0,0.25)', 'btnShadowColor');

        // --- Animation ---
        html += secTitle('Animation');
        html += selectF('Animation', s.btnAnimation||'none', [
            ['none','Keine'],['bounce','Bounce'],['pulse','Pulse'],
            ['glow','Glow'],['shake','Shake'],['wiggle','Wiggle']
        ], 'btnAnimation');

        // --- Hover ---
        html += secTitle('Hover-Effekt');
        html += selectF('Hover', s.btnHover||'none', [
            ['none','Standard'],['scale','Vergroessern'],['lift','Anheben'],
            ['glow','Leuchten'],['darken','Abdunkeln'],['press','Druecken']
        ], 'btnHover');

        // --- Icon ---
        html += secTitle('Icon');
        html += textF('Icon-Klasse', c.btnIcon||'', 'btnIcon');
        html += '<div class="b-set-group"><p class="b-set-hint" style="font-size:11px;color:#94a3b8">z.B. fa-arrow-right, fa-rocket, fa-check</p></div>';
        html += selectF('Icon-Position', c.btnIconPos||'right', [['left','Links'],['right','Rechts']], 'btnIconPos', 'content');

        panel.innerHTML = html;
    };

    // --- Build button FX CSS ---
    window.LPBuilderButtonFx = {
        buildBtnStyle: function(s) {
            var st = '';
            // Shadow
            var sx = parseInt(s.btnShadowX)||0, sy = parseInt(s.btnShadowY)||0;
            var sb = parseInt(s.btnShadowBlur)||0, ss = parseInt(s.btnShadowSpread)||0;
            var sc = s.btnShadowColor || 'rgba(0,0,0,0.25)';
            if (sb > 0 || sx !== 0 || sy !== 0) {
                st += 'box-shadow:'+sx+'px '+sy+'px '+sb+'px '+ss+'px '+sc+';';
            }
            // Animation
            if (s.btnAnimation && s.btnAnimation !== 'none') {
                st += 'animation:lp-btn-'+s.btnAnimation+' ';
                var dur = {bounce:'2s',pulse:'2s',glow:'2s',shake:'0.8s',wiggle:'1.5s'};
                st += (dur[s.btnAnimation]||'2s') + ' infinite;';
            }
            // Hover transition
            if (s.btnHover && s.btnHover !== 'none') {
                st += 'transition:all .25s ease;';
            }
            return st;
        },
        btnAttrs: function(s) {
            var a = '';
            if (s.btnHover && s.btnHover !== 'none') a += ' data-btn-hover="'+s.btnHover+'"';
            if (s.btnAnimation && s.btnAnimation !== 'none') a += ' data-btn-anim="'+s.btnAnimation+'"';
            return a;
        },
        renderIcon: function(c) {
            if (!c.btnIcon) return '';
            return '<i class="fas '+c.btnIcon+'" style="font-size:inherit"></i>';
        },
        wrapText: function(c, text) {
            if (!c.btnIcon) return text;
            var icon = '<i class="fas '+c.btnIcon+'" style="font-size:inherit"></i>';
            var gap = '<span style="display:inline-flex;align-items:center;gap:8px">';
            if (c.btnIconPos === 'left') return gap + icon + text + '</span>';
            return gap + text + icon + '</span>';
        }
    };

    // --- Inject animation + hover CSS ---
    var css = document.createElement('style');
    css.id = 'lp-btn-fx-css';
    css.textContent =
        // Animations
        '@keyframes lp-btn-bounce{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}'
        + '@keyframes lp-btn-pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}'
        + '@keyframes lp-btn-glow{0%,100%{box-shadow:0 0 5px rgba(139,92,246,.4)}50%{box-shadow:0 0 25px rgba(139,92,246,.8),0 0 50px rgba(139,92,246,.3)}}'
        + '@keyframes lp-btn-shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-4px)}75%{transform:translateX(4px)}}'
        + '@keyframes lp-btn-wiggle{0%,100%{transform:rotate(0)}25%{transform:rotate(-2deg)}75%{transform:rotate(2deg)}}'
        // Hover effects
        + '[data-btn-hover="scale"]:hover{transform:scale(1.06)!important}'
        + '[data-btn-hover="lift"]:hover{transform:translateY(-3px)!important;box-shadow:0 8px 25px rgba(0,0,0,.2)!important}'
        + '[data-btn-hover="glow"]:hover{box-shadow:0 0 20px rgba(139,92,246,.6),0 0 40px rgba(139,92,246,.2)!important}'
        + '[data-btn-hover="darken"]:hover{filter:brightness(85%)!important}'
        + '[data-btn-hover="press"]:hover{transform:scale(0.97)!important}';
    document.head.appendChild(css);

    // --- Patch Editor Render for button ---
    var E = window.LPBuilderElements;
    if (E) {
        var _prevRender = E.render;
        E.render = function(el) {
            if (el.type !== 'button') return _prevRender(el);
            var c = el.content || {}, s = el.styles || {};
            var bg = s.bgColor || 'var(--primary, #8b5cf6)';
            var align = s.textAlign || 'center';
            var w = s.btnWidth === '100%' ? 'display:block;width:100%' : 'display:inline-block';
            var outline = (bg === 'transparent') ? ';border:2px solid ' + (s.color||'#8b5cf6') : '';
            var fxSt = LPBuilderButtonFx.buildBtnStyle(s);
            var fxAttr = LPBuilderButtonFx.btnAttrs(s);
            var txt = LPBuilderButtonFx.wrapText(c, _esc2(c.text||'Button'));
            return '<div style="text-align:' + align + '">'
                + '<span style="' + w + ';background:' + bg + ';color:' + (s.color||'#fff') + ';padding:' + (s.padding||'14px 32px') + ';border-radius:' + (s.borderRadius||'12px') + ';font-size:' + (s.fontSize||'18px') + ';font-weight:700;cursor:default;text-align:center' + outline + ';' + fxSt + '"' + fxAttr + '>' + txt + '</span>'
                + (c.subtext ? '<div style="font-size:12px;color:#94a3b8;margin-top:4px;text-align:' + align + '">' + _esc2(c.subtext) + '</div>' : '')
                + '</div>';
        };
    }

    function _esc2(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
})();
