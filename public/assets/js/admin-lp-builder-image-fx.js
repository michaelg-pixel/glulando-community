/**
 * glulando.de — Image Element FX Patch v1.0
 * Erweitert Image-Settings: Schatten, Rahmen, Filter, Hover, Link
 * Patcht Editor-Render + Preview-Render
 */
(function() {
    var S = window.LPBuilderSettings;
    if (!S) return;
    var _origShow = S.showElement;

    // --- Helper ---
    function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
    function u(t,k,v) { S.updateEl(t,k,v); }

    function slider(label, val, min, max, unit, key, target) {
        target = target || 'styles';
        var num = parseInt(val) || 0;
        var uid = 'ifx-' + key + '-' + Math.random().toString(36).substr(2,4);
        return '<div class="b-set-group"><label>' + label + ': <strong id="' + uid + '">' + num + unit + '</strong></label>'
            + '<input type="range" min="' + min + '" max="' + max + '" value="' + num + '" class="b-slider" '
            + 'oninput="document.getElementById(\'' + uid + '\').textContent=this.value+\'' + unit + '\';LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value+\'' + unit + '\')"></div>';
    }

    function colorF(label, val, key, target) {
        target = target || 'styles';
        var cv = (val || '#000000').substring(0,7);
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
            + '<select onchange="LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value)">' + o + '</select></div>';
    }

    function textF(label, val, key, target) {
        target = target || 'content';
        return '<div class="b-set-group"><label>' + label + '</label>'
            + '<input type="text" value="' + esc(val) + '" onchange="LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value)"></div>';
    }

    // --- Override showElement for image ---
    S.showElement = function(el, si, ci, ei) {
        if (el.type !== 'image') return _origShow(el, si, ci, ei);
        S._cur = { type:'element', si:si, ci:ci, ei:ei, el:el };
        var c = el.content || {}, s = el.styles || {};
        var panel = document.querySelector('#builder-settings .b-set-body');
        var h = document.querySelector('#builder-settings .b-set-header');
        if (h) h.innerHTML = '<i class="fas fa-image"></i> Bild <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (!panel) return;

        var html = '';
        // --- Basis ---
        html += '<div class="b-set-section-title" style="font-weight:700;font-size:12px;text-transform:uppercase;color:#64748b;margin:12px 0 6px;letter-spacing:1px">Bild</div>';
        html += textF('Bild URL', c.src||'', 'src');
        html += '<div class="b-set-group"><label>Bild hochladen</label><input type="file" accept="image/*" onchange="LPBuilderSettings.uploadImage(this)"></div>';
        html += textF('Alt-Text', c.alt||'', 'alt');
        html += slider('Breite', parseInt(s.maxWidth)||100, 10, 100, '%', 'maxWidth');
        html += slider('Hoehe', parseInt(s.height)||0, 0, 800, 'px', 'height');
        html += selectF('Passform', s.objectFit||'cover', [['cover','Fuellen'],['contain','Einpassen'],['fill','Strecken'],['none','Original']], 'objectFit');

        // Ausrichtung
        var align = s.textAlign || 'center';
        var aligns = [['left','fa-align-left'],['center','fa-align-center'],['right','fa-align-right']];
        var ab = aligns.map(function(a) {
            return '<button class="b-sz-btn' + (a[0]===align?' active':'') + '" onclick="LPBuilderSettings.updateAndRefresh(\'styles\',\'textAlign\',\'' + a[0] + '\')"><i class="fas ' + a[1] + '"></i></button>';
        }).join('');
        html += '<div class="b-set-group"><label>Ausrichtung</label><div class="b-set-sizes">' + ab + '</div></div>';
        html += slider('Rundung', parseInt(c.borderRadius)||8, 0, 50, 'px', 'borderRadius', 'content');

        // --- Schatten ---
        html += '<div class="b-set-section-title" style="font-weight:700;font-size:12px;text-transform:uppercase;color:#64748b;margin:16px 0 6px;letter-spacing:1px">Schatten</div>';
        html += selectF('Schatten-Typ', s.shadowType||'none', [['none','Kein'],['box','Box-Shadow'],['drop','Drop-Shadow']], 'shadowType');
        if (s.shadowType && s.shadowType !== 'none') {
            html += slider('X-Offset', parseInt(s.shadowX)||0, -50, 50, 'px', 'shadowX');
            html += slider('Y-Offset', parseInt(s.shadowY)||4, -50, 50, 'px', 'shadowY');
            html += slider('Blur', parseInt(s.shadowBlur)||12, 0, 80, 'px', 'shadowBlur');
            html += slider('Spread', parseInt(s.shadowSpread)||0, -20, 40, 'px', 'shadowSpread');
            html += colorF('Schatten-Farbe', s.shadowColor||'rgba(0,0,0,0.25)', 'shadowColor');
        }

        // --- Rahmen ---
        html += '<div class="b-set-section-title" style="font-weight:700;font-size:12px;text-transform:uppercase;color:#64748b;margin:16px 0 6px;letter-spacing:1px">Rahmen</div>';
        html += slider('Rahmenbreite', parseInt(s.borderWidth)||0, 0, 10, 'px', 'borderWidth');
        if (parseInt(s.borderWidth) > 0) {
            html += selectF('Rahmenstil', s.borderStyle||'solid', [['solid','Durchgezogen'],['dashed','Gestrichelt'],['dotted','Gepunktet'],['double','Doppelt']], 'borderStyle');
            html += colorF('Rahmenfarbe', s.borderColor||'#e2e8f0', 'borderColor');
        }

        // --- Filter ---
        html += '<div class="b-set-section-title" style="font-weight:700;font-size:12px;text-transform:uppercase;color:#64748b;margin:16px 0 6px;letter-spacing:1px">Filter & Effekte</div>';
        html += slider('Transparenz', parseInt(s.imgOpacity)||100, 0, 100, '%', 'imgOpacity');
        html += slider('Graustufen', parseInt(s.imgGrayscale)||0, 0, 100, '%', 'imgGrayscale');
        html += slider('Weichzeichner', parseInt(s.imgBlur)||0, 0, 20, 'px', 'imgBlur');
        html += slider('Helligkeit', parseInt(s.imgBrightness)||100, 0, 200, '%', 'imgBrightness');
        html += slider('Kontrast', parseInt(s.imgContrast)||100, 0, 200, '%', 'imgContrast');
        html += slider('Saettigung', parseInt(s.imgSaturate)||100, 0, 200, '%', 'imgSaturate');

        // --- Hover ---
        html += '<div class="b-set-section-title" style="font-weight:700;font-size:12px;text-transform:uppercase;color:#64748b;margin:16px 0 6px;letter-spacing:1px">Hover-Effekt</div>';
        html += selectF('Hover', s.hoverEffect||'none', [['none','Kein'],['zoom','Zoom'],['bright','Aufhellen'],['grayscale','Graustufen aufheben'],['shadow','Schatten verstaerken'],['lift','Anheben']], 'hoverEffect');

        // --- Link ---
        html += '<div class="b-set-section-title" style="font-weight:700;font-size:12px;text-transform:uppercase;color:#64748b;margin:16px 0 6px;letter-spacing:1px">Verlinkung</div>';
        html += textF('Link URL', c.linkUrl||'', 'linkUrl');
        html += selectF('Oeffnen in', c.linkTarget||'_self', [['_self','Gleiches Fenster'],['_blank','Neues Fenster']], 'linkTarget', 'content');

        panel.innerHTML = html;
    };

    // --- Build CSS for image from styles ---
    window.LPBuilderImageFx = {
        buildImgStyle: function(c, s) {
            var st = '';
            // Shadow
            if (s.shadowType === 'box') {
                st += 'box-shadow:' + (parseInt(s.shadowX)||0) + 'px ' + (parseInt(s.shadowY)||4) + 'px '
                    + (parseInt(s.shadowBlur)||12) + 'px ' + (parseInt(s.shadowSpread)||0) + 'px ' + (s.shadowColor||'rgba(0,0,0,0.25)') + ';';
            } else if (s.shadowType === 'drop') {
                st += 'filter:drop-shadow(' + (parseInt(s.shadowX)||0) + 'px ' + (parseInt(s.shadowY)||4) + 'px '
                    + (parseInt(s.shadowBlur)||12) + 'px ' + (s.shadowColor||'rgba(0,0,0,0.25)') + ');';
            }
            // Border
            if (parseInt(s.borderWidth) > 0) {
                st += 'border:' + (s.borderWidth||'1px') + ' ' + (s.borderStyle||'solid') + ' ' + (s.borderColor||'#e2e8f0') + ';';
            }
            // Filters (combine into one filter property if no drop-shadow)
            var filters = [];
            if (parseInt(s.imgGrayscale) > 0) filters.push('grayscale(' + s.imgGrayscale + ')');
            if (parseInt(s.imgBlur) > 0) filters.push('blur(' + parseInt(s.imgBlur) + 'px)');
            if (s.imgBrightness && parseInt(s.imgBrightness) !== 100) filters.push('brightness(' + parseInt(s.imgBrightness) + '%)');
            if (s.imgContrast && parseInt(s.imgContrast) !== 100) filters.push('contrast(' + parseInt(s.imgContrast) + '%)');
            if (s.imgSaturate && parseInt(s.imgSaturate) !== 100) filters.push('saturate(' + parseInt(s.imgSaturate) + '%)');
            if (filters.length) {
                if (s.shadowType === 'drop') {
                    // Append to existing filter
                    st = st.replace('filter:', 'filter:' + filters.join(' ') + ' ');
                } else {
                    st += 'filter:' + filters.join(' ') + ';';
                }
            }
            // Opacity
            if (s.imgOpacity && parseInt(s.imgOpacity) < 100) {
                st += 'opacity:' + (parseInt(s.imgOpacity)/100) + ';';
            }
            // Transition for hover
            if (s.hoverEffect && s.hoverEffect !== 'none') {
                st += 'transition:all .3s ease;';
            }
            return st;
        },
        hoverClass: function(s) {
            return (s.hoverEffect && s.hoverEffect !== 'none') ? ' data-hover="' + s.hoverEffect + '"' : '';
        }
    };

    // --- Inject hover CSS once ---
    var style = document.createElement('style');
    style.textContent = '[data-hover="zoom"]:hover{transform:scale(1.05)}'
        + '[data-hover="bright"]:hover{filter:brightness(115%)!important}'
        + '[data-hover="grayscale"]:hover{filter:grayscale(0)!important}'
        + '[data-hover="shadow"]:hover{box-shadow:0 12px 40px rgba(0,0,0,.3)!important}'
        + '[data-hover="lift"]:hover{transform:translateY(-6px);box-shadow:0 12px 30px rgba(0,0,0,.15)!important}';
    document.head.appendChild(style);

    // --- Patch Editor Render ---
    var E = window.LPBuilderElements;
    if (E) {
        var _origRender = E.render;
        E.render = function(el) {
            if (el.type !== 'image') return _origRender(el);
            var c = el.content || {}, s = el.styles || {};
            if (!c.src) return '<div style="border:2px dashed #cbd5e1;border-radius:12px;padding:32px;text-align:center;color:#94a3b8;cursor:pointer"><i class="fas fa-cloud-upload-alt" style="font-size:24px;margin-bottom:8px;display:block"></i><span style="font-size:13px">Bild hochladen oder URL</span></div>';
            var mw = s.maxWidth || '100%', h = s.height || 'auto', fit = s.objectFit || 'cover';
            var align = s.textAlign || 'center';
            var jc = align==='left'?'flex-start':align==='right'?'flex-end':'center';
            var ist = 'max-width:'+mw+';width:100%;display:block;border-radius:'+(c.borderRadius||'8px');
            if (h && h !== 'auto' && h !== '') ist += ';height:'+h+';object-fit:'+fit;
            ist += ';' + LPBuilderImageFx.buildImgStyle(c, s);
            var hv = LPBuilderImageFx.hoverClass(s);
            return '<div style="display:flex;justify-content:'+jc+'"><img src="'+_esc(c.src)+'" alt="'+_esc(c.alt||'')+'" style="'+ist+'"'+hv+'></div>';
        };
    }

    function _esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
})();
