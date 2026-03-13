/**
 * glulando.de — Progress Bar V2 v1.2
 * v1.2 — fix: liveUpdate for sliders (no panel rebuild), persistent keyframes
 */
(function() {
var orig = window.LPBuilderElements;
var S = window.LPBuilderSettings;
if (!orig || !S) return;

/* ── Inject persistent keyframes once ── */
var styleEl = document.createElement('style');
styleEl.textContent = '@keyframes lp-pb-stripe{from{background-position:0 0}to{background-position:28px 0}}'
    + '@keyframes lp-pb-glow{0%,100%{box-shadow:0 2px 8px rgba(239,68,68,.3)}50%{box-shadow:0 4px 20px rgba(239,68,68,.6)}}'
    + '@keyframes lp-pb-shimmer{0%{background-position:200% 0}100%{background-position:-200% 0}}'
    + '@keyframes lp-pb-circ{from{stroke-dashoffset:999}to{stroke-dashoffset:0}}';
document.head.appendChild(styleEl);

/* ── Patch defaults ── */
var _create = orig.create;
orig.create = function(type) {
    if (type === 'progress_bar') {
        return { id:'e_'+Math.random().toString(36).substr(2,6), type:'progress_bar',
            content:{ percent:83, label:'{percent}% der Plaetze vergeben', color:'#ef4444',
                variant:'default', show_label:true, height:14, animate:true,
                bg_color:'#e2e8f0', label_inside:false, icon:'' }, styles:{} };
    }
    return _create(type);
};

/* ── Patch renderer ── */
var _render = orig.render;
orig.render = function(el) {
    if (el.type === 'progress_bar') return renderPB(el.content || {});
    return _render(el);
};

function esc(s) { var d=document.createElement('div'); d.textContent=String(s); return d.innerHTML; }
function lighten(hex) {
    hex=hex.replace('#',''); if(hex.length===3) hex=hex[0]+hex[0]+hex[1]+hex[1]+hex[2]+hex[2];
    var r=Math.min(255,parseInt(hex.substr(0,2),16)+60), g=Math.min(255,parseInt(hex.substr(2,2),16)+60), b=Math.min(255,parseInt(hex.substr(4,2),16)+60);
    return '#'+((1<<24)+(r<<16)+(g<<8)+b).toString(16).slice(1);
}

function renderPB(c) {
    var pct=parseInt(c.percent)||0, lbl=(c.label||'').replace('{percent}',pct);
    var color=c.color||'#ef4444', bg=c.bg_color||'#e2e8f0', h=parseInt(c.height)||14;
    var v=c.variant||'default', anim=c.animate, icon=c.icon||'';
    var iconH=icon?'<i class="fas '+esc(icon)+'" style="margin-right:6px"></i>':'';
    var labelAbove='';
    if(c.show_label&&!c.label_inside){
        labelAbove='<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">'
            +'<span style="font-weight:600;font-size:14px;color:#1f2937">'+iconH+esc(lbl)+'</span>'
            +'<span style="font-weight:700;font-size:14px;color:'+color+'">'+pct+'%</span></div>';
    }
    var sz=h*2;

    if(v==='default'||v==='striped') {
        var stripe=(v==='striped'||anim)?'background-image:linear-gradient(45deg,rgba(255,255,255,.2) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.2) 50%,rgba(255,255,255,.2) 75%,transparent 75%,transparent);background-size:'+sz+'px '+sz+'px;':'';
        if(anim) stripe+='animation:lp-pb-stripe 1s linear infinite;';
        var labelIn='';
        if(c.label_inside&&c.show_label&&pct>15) labelIn='<span style="position:absolute;right:8px;top:50%;transform:translateY(-50%);font-size:11px;font-weight:700;color:#fff">'+pct+'%</span>';
        return '<div style="padding:8px 0">'+labelAbove
            +'<div style="background:'+bg+';border-radius:99px;height:'+h+'px;overflow:hidden;position:relative">'
            +'<div style="background:'+color+';height:100%;width:'+pct+'%;border-radius:99px;transition:width .4s;position:relative;'+stripe+'">'+labelIn+'</div></div></div>';
    }
    if(v==='gradient') {
        var lt=lighten(color);
        var glowSt=anim?'animation:lp-pb-glow 2s ease-in-out infinite;':'box-shadow:0 2px 8px '+color+'44;';
        return '<div style="padding:8px 0">'+labelAbove
            +'<div style="background:'+bg+';border-radius:99px;height:'+h+'px;overflow:hidden">'
            +'<div style="background:linear-gradient(90deg,'+color+','+lt+');height:100%;width:'+pct+'%;border-radius:99px;transition:width .4s;'+glowSt+'"></div></div></div>';
    }
    if(v==='steps') {
        var steps=10, filled=Math.round(pct/steps), stepsH='';
        for(var i=0;i<steps;i++) stepsH+='<div style="flex:1;height:'+h+'px;border-radius:4px;background:'+(i<filled?color:bg)+';transition:background .3s '+(i*0.06)+'s"></div>';
        return '<div style="padding:8px 0">'+labelAbove+'<div style="display:flex;gap:4px">'+stepsH+'</div></div>';
    }
    if(v==='circle') {
        var size=100, stroke=8, r=(size-stroke)/2, circ=2*Math.PI*r;
        var offset=circ-(pct/100)*circ;
        var lblB=c.show_label?'<div style="font-weight:600;font-size:14px;margin-top:8px;color:#1f2937">'+iconH+esc(lbl)+'</div>':'';
        return '<div style="text-align:center;padding:12px 0"><div style="position:relative;display:inline-block;width:'+size+'px;height:'+size+'px">'
            +'<svg width="'+size+'" height="'+size+'" viewBox="0 0 '+size+' '+size+'">'
            +'<circle cx="'+(size/2)+'" cy="'+(size/2)+'" r="'+r+'" fill="none" stroke="'+bg+'" stroke-width="'+stroke+'"/>'
            +'<circle cx="'+(size/2)+'" cy="'+(size/2)+'" r="'+r+'" fill="none" stroke="'+color+'" stroke-width="'+stroke+'" stroke-linecap="round" stroke-dasharray="'+circ+'" stroke-dashoffset="'+offset+'" transform="rotate(-90 '+(size/2)+' '+(size/2)+')" style="transition:stroke-dashoffset .6s ease"/>'
            +'</svg><div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:800;color:'+color+'">'+pct+'%</div>'
            +'</div>'+lblB+'</div>';
    }
    if(v==='pill') {
        var barH=Math.max(h,28);
        var shimmer=anim?'background-image:linear-gradient(90deg,transparent,rgba(255,255,255,.3),transparent);background-size:200% 100%;animation:lp-pb-shimmer 2s linear infinite;':'';
        return '<div style="padding:8px 0">'+labelAbove
            +'<div style="background:'+bg+';border-radius:99px;height:'+barH+'px;overflow:hidden">'
            +'<div style="background:'+color+';height:100%;width:'+pct+'%;border-radius:99px;transition:width .4s;display:flex;align-items:center;justify-content:flex-end;padding-right:12px;'+shimmer+'">'
            +'<span style="font-size:12px;font-weight:700;color:#fff">'+pct+'%</span></div></div></div>';
    }
    return '<div style="padding:8px 0">'+labelAbove+'<div style="background:'+bg+';border-radius:99px;height:'+h+'px;overflow:hidden"><div style="background:'+color+';height:100%;width:'+pct+'%;border-radius:99px"></div></div></div>';
}

/* ── Settings Panel (overrides settings-v2 for progress_bar) ── */
var _showEl = S.showElement;
S.showElement = function(el, si, ci, ei) {
    if (el.type !== 'progress_bar') return _showEl(el, si, ci, ei);
    _showEl(el, si, ci, ei);
    S._cur = { si:si, ci:ci, ei:ei, el:el };
    var settings = document.getElementById('builder-settings');
    var panel = settings && settings.querySelector('.b-set-body');
    var header = settings && settings.querySelector('.b-set-header');
    if(header) header.innerHTML='<i class="fas fa-tasks"></i> Fortschrittsbalken <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
    if(panel) panel.innerHTML=buildPanel(el.content||{});
    if(settings) settings.classList.add('open');
};

function e(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

function buildPanel(c) {
    var pct=parseInt(c.percent)||83, v=c.variant||'default', h=parseInt(c.height)||14;
    var layouts=[['default','Balken','fa-minus'],['striped','Gestreift','fa-bars'],['gradient','Gradient','fa-palette'],['steps','Stufen','fa-th'],['circle','Kreis','fa-circle-notch'],['pill','Pill','fa-capsules']];
    var html='<div class="b-set-group"><label><i class="fas fa-th-large" style="margin-right:4px;color:#8b5cf6"></i>Layout</label><div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px">';
    layouts.forEach(function(l){var active=l[0]===v;
        html+='<div onclick="LPBuilderProgressV2.setVariant(\''+l[0]+'\')" style="cursor:pointer;border:2px solid '+(active?'#8b5cf6':'#e2e8f0')+';border-radius:8px;padding:10px 6px;text-align:center;background:'+(active?'#8b5cf620':'#fff')+';transition:all .15s">'
            +'<i class="fas '+l[2]+'" style="font-size:16px;color:'+(active?'#8b5cf6':'#94a3b8')+';display:block;margin-bottom:4px"></i>'
            +'<span style="font-size:10px;font-weight:600;color:'+(active?'#8b5cf6':'#64748b')+'">'+l[1]+'</span></div>';
    });
    html+='</div></div>';

    /* Percent — oninput=liveUpdate (no panel rebuild), onchange=full refresh */
    html+='<div class="b-set-group"><label>Prozent: <strong id="rv-pct" style="color:#8b5cf6">'+pct+'%</strong></label>'
        +'<input type="range" min="0" max="100" value="'+pct+'" style="width:100%" '
        +'oninput="document.getElementById(\'rv-pct\').textContent=this.value+\'%\';LPBuilderProgressV2.live(\'percent\',parseInt(this.value))" '
        +'onchange="LPBuilderProgressV2.live(\'percent\',parseInt(this.value))"></div>';

    html+='<div class="b-set-group"><label>Label-Text</label>'
        +'<input type="text" value="'+e(c.label||'')+'" placeholder="{percent}% vergeben" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'label\',this.value)">'
        +'<p style="font-size:11px;color:#94a3b8;margin-top:2px">{percent} wird durch den Wert ersetzt</p></div>';

    html+='<div class="b-set-group"><label>Balken-Farbe</label><div style="display:flex;gap:6px;flex-wrap:wrap">';
    ['#ef4444','#f59e0b','#10b981','#3b82f6','#8b5cf6','#ec4899','#1e293b'].forEach(function(pc){
        html+='<div onclick="LPBuilderSettings.updateAndRefresh(\'content\',\'color\',\''+pc+'\')" style="width:28px;height:28px;border-radius:50%;background:'+pc+';cursor:pointer;border:3px solid '+(pc===(c.color||'#ef4444')?'#1f2937':'transparent')+';transition:border .15s"></div>';
    });
    html+='<input type="color" value="'+(c.color||'#ef4444')+'" style="width:28px;height:28px;border:none;padding:0;cursor:pointer;border-radius:50%" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'color\',this.value)">';
    html+='</div></div>';

    html+='<div class="b-set-group"><label>Hintergrund</label><div style="display:flex;gap:6px">'
        +'<input type="color" value="'+(c.bg_color||'#e2e8f0')+'" style="width:44px;height:36px" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'bg_color\',this.value)">'
        +'<input type="text" value="'+e(c.bg_color||'#e2e8f0')+'" style="flex:1" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'bg_color\',this.value)"></div></div>';

    if(v!=='circle') {
        html+='<div class="b-set-group"><label>Hoehe: <strong id="rv-h">'+h+'px</strong></label>'
            +'<input type="range" min="6" max="40" value="'+h+'" style="width:100%" '
            +'oninput="document.getElementById(\'rv-h\').textContent=this.value+\'px\';LPBuilderProgressV2.live(\'height\',parseInt(this.value))" '
            +'onchange="LPBuilderProgressV2.live(\'height\',parseInt(this.value))"></div>';
    }

    html+='<div class="b-set-group"><label>Icon (optional)</label>'
        +'<input type="text" value="'+e(c.icon||'')+'" placeholder="z.B. fa-fire, fa-users" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'icon\',this.value)">'
        +'<p style="font-size:11px;color:#94a3b8;margin-top:2px">FontAwesome Icon vor dem Label</p></div>';

    html+='<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px">'
        +'<input type="checkbox" '+(c.show_label!==false?'checked':'')+' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'show_label\',this.checked)"> Label anzeigen</label></div>';

    if(v!=='circle'&&v!=='steps') {
        html+='<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px">'
            +'<input type="checkbox" '+(c.label_inside?'checked':'')+' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'label_inside\',this.checked)"> Prozent im Balken</label></div>';
    }

    if(v!=='steps') {
        var animLabel={'default':'Animation','striped':'Streifen-Animation','gradient':'Glow-Puls','circle':'Einfahr-Animation','pill':'Shimmer-Effekt'}[v]||'Animation';
        html+='<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px">'
            +'<input type="checkbox" '+(c.animate?'checked':'')+' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'animate\',this.checked)"> '+animLabel+'</label></div>';
    }
    return html;
}

/* ── Public API ── */
window.LPBuilderProgressV2 = {
    setVariant: function(v) { LPBuilderSettings.updateAndRefresh('content','variant',v); },
    /* Live update: changes data + re-renders canvas WITHOUT rebuilding settings panel */
    live: function(key, val) {
        var cur = S._cur; if (!cur) return;
        var d = LPBuilder.getData();
        var el = d.sections[cur.si] && d.sections[cur.si].columns[cur.ci] && d.sections[cur.si].columns[cur.ci].elements[cur.ei];
        if (!el) return;
        el.content = Object.assign({}, el.content || {});
        el.content[key] = val;
        LPBuilder.render(); /* only canvas, panel stays intact */
    }
};
})();
