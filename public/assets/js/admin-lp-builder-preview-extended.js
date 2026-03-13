/**
 * glulando.de — Preview Extended Elements v1.2
 * v1.2 — fix: stripe pattern for default+animate, not just striped variant
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

function E(s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

function lighten(hex) {
    hex = hex.replace('#','');
    if (hex.length===3) hex=hex[0]+hex[0]+hex[1]+hex[1]+hex[2]+hex[2];
    var r=Math.min(255,parseInt(hex.substr(0,2),16)+60);
    var g=Math.min(255,parseInt(hex.substr(2,2),16)+60);
    var b=Math.min(255,parseInt(hex.substr(4,2),16)+60);
    return '#'+((1<<24)+(r<<16)+(g<<8)+b).toString(16).slice(1);
}

function renderProgressBar(c) {
    var pct=parseInt(c.percent)||83, lbl=(c.label||'').replace('{percent}',pct);
    var color=c.color||'#ef4444', bg=c.bg_color||'#e2e8f0', h=parseInt(c.height)||14;
    var v=c.variant||'default', anim=c.animate, icon=c.icon||'';
    var iconH=icon?'<i class="fas '+E(icon)+'" style="margin-right:6px"></i>':'';
    var labelAbove='';
    if(c.show_label&&!c.label_inside){
        labelAbove='<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">'
            +'<span style="font-weight:600;font-size:14px;color:#1f2937">'+iconH+E(lbl)+'</span>'
            +'<span style="font-weight:700;font-size:14px;color:'+color+'">'+pct+'%</span></div>';
    }
    var uid='pb_'+Math.random().toString(36).substr(2,5);
    var css='';

    if(v==='striped'||v==='default'){
        var sz=h*2;
        /* FIX v1.2: stripe pattern for BOTH striped AND default+animate */
        var stripeCSS=(v==='striped'||anim)?'background-image:linear-gradient(45deg,rgba(255,255,255,.2) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.2) 50%,rgba(255,255,255,.2) 75%,transparent 75%,transparent);background-size:'+sz+'px '+sz+'px;':'';
        if(anim){css='<style>@keyframes '+uid+'{from{background-position:0 0}to{background-position:'+sz+'px 0}}</style>';stripeCSS+='animation:'+uid+' 1s linear infinite;';}
        var labelIn='';
        if(c.label_inside&&c.show_label&&pct>15) labelIn='<span style="position:absolute;right:8px;top:50%;transform:translateY(-50%);font-size:11px;font-weight:700;color:#fff">'+pct+'%</span>';
        return css+'<div style="padding:8px 0">'+labelAbove
            +'<div style="background:'+bg+';border-radius:99px;height:'+h+'px;overflow:hidden;position:relative">'
            +'<div style="background:'+color+';height:100%;width:'+pct+'%;border-radius:99px;position:relative;transition:width .6s;'+stripeCSS+'">'+labelIn+'</div></div></div>';
    }
    if(v==='gradient'){
        var lt=lighten(color);
        css=anim?'<style>@keyframes '+uid+'{0%,100%{box-shadow:0 2px 8px '+color+'44}50%{box-shadow:0 4px 20px '+color+'88}}</style>':'';
        return css+'<div style="padding:8px 0">'+labelAbove
            +'<div style="background:'+bg+';border-radius:99px;height:'+h+'px;overflow:hidden">'
            +'<div style="background:linear-gradient(90deg,'+color+','+lt+');height:100%;width:'+pct+'%;border-radius:99px;transition:width .6s;'+(anim?'animation:'+uid+' 2s ease-in-out infinite;':'box-shadow:0 2px 8px '+color+'44;')+'"></div></div></div>';
    }
    if(v==='steps'){
        var steps=10, filled=Math.round(pct/steps);
        var stepsH='';
        for(var i=0;i<steps;i++) stepsH+='<div style="flex:1;height:'+h+'px;border-radius:4px;background:'+(i<filled?color:bg)+';transition:background .4s '+(anim?(i*0.08)+'s':'0s')+'"></div>';
        return '<div style="padding:8px 0">'+labelAbove+'<div style="display:flex;gap:4px">'+stepsH+'</div></div>';
    }
    if(v==='circle'){
        var size=100, stroke=8, r=(size-stroke)/2;
        var circ=2*Math.PI*r, offset=circ-(pct/100)*circ;
        css=anim?'<style>@keyframes '+uid+'{from{stroke-dashoffset:'+circ+'}to{stroke-dashoffset:'+offset+'}}</style>':'';
        var lblBelow=c.show_label?'<div style="font-weight:600;font-size:14px;margin-top:8px;color:#1f2937">'+iconH+E(lbl)+'</div>':'';
        return css+'<div style="text-align:center;padding:12px 0">'
            +'<div style="position:relative;display:inline-block;width:'+size+'px;height:'+size+'px">'
            +'<svg width="'+size+'" height="'+size+'" viewBox="0 0 '+size+' '+size+'">'
            +'<circle cx="'+(size/2)+'" cy="'+(size/2)+'" r="'+r+'" fill="none" stroke="'+bg+'" stroke-width="'+stroke+'"/>'
            +'<circle cx="'+(size/2)+'" cy="'+(size/2)+'" r="'+r+'" fill="none" stroke="'+color+'" stroke-width="'+stroke+'" stroke-linecap="round" stroke-dasharray="'+circ+'" stroke-dashoffset="'+offset+'" transform="rotate(-90 '+(size/2)+' '+(size/2)+')" style="'+(anim?'animation:'+uid+' 1.2s ease-out forwards;':'')+'"/>'
            +'</svg>'
            +'<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:800;color:'+color+'">'+pct+'%</div>'
            +'</div>'+lblBelow+'</div>';
    }
    if(v==='pill'){
        var barH=Math.max(h,28);
        css=anim?'<style>@keyframes '+uid+'{0%{background-position:200% 0}100%{background-position:-200% 0}}</style>':'';
        var shimmer=anim?'background-image:linear-gradient(90deg,transparent,rgba(255,255,255,.3),transparent);background-size:200% 100%;animation:'+uid+' 2s linear infinite;':'';
        return css+'<div style="padding:8px 0">'+labelAbove
            +'<div style="background:'+bg+';border-radius:99px;height:'+barH+'px;overflow:hidden;position:relative">'
            +'<div style="background:'+color+';height:100%;width:'+pct+'%;border-radius:99px;transition:width .6s;display:flex;align-items:center;justify-content:flex-end;padding-right:12px;'+shimmer+'">'
            +'<span style="font-size:12px;font-weight:700;color:#fff">'+pct+'%</span></div></div></div>';
    }
    return '<div style="padding:8px 0">'+labelAbove
        +'<div style="background:'+bg+';border-radius:99px;height:'+h+'px;overflow:hidden">'
        +'<div style="background:'+color+';height:100%;width:'+pct+'%;border-radius:99px"></div></div></div>';
}

window.__lpPreviewExt = {
    email_optin: function(c) {
        return '<div style="background:#f8fafc;border-radius:16px;padding:24px;text-align:center">'
            +'<div style="font-size:20px;font-weight:700;margin-bottom:4px">'+E(c.headline||'')+'</div>'
            +'<div style="font-size:14px;color:#64748b;margin-bottom:16px">'+E(c.subline||'')+'</div>'
            +(c.name_field?'<input type="text" placeholder="Dein Name" style="width:100%;max-width:340px;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:8px;font-size:14px">':'')
            +'<div style="display:flex;gap:8px;max-width:400px;margin:0 auto">'
            +'<input type="email" placeholder="'+E(c.placeholder||'E-Mail')+'" style="flex:1;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px">'
            +'<span style="background:'+(c.btn_color||'#8b5cf6')+';color:#fff;padding:10px 20px;border-radius:8px;font-weight:600;font-size:14px;white-space:nowrap">'+E(c.btn_text||'Absenden')+'</span></div></div>';
    },
    order_bump: function(c) {
        var col=c.highlight_color||'#f59e0b';
        var price='<span style="font-weight:800;color:'+col+';font-size:20px">'+E(c.price||'')+'&euro;</span>';
        if(c.original_price) price+=' <span style="text-decoration:line-through;color:#a8a29e;font-size:13px">'+E(c.original_price)+'&euro;</span>';
        var benefits=(c.benefits||[]).map(function(b){return '<div style="font-size:12px;color:#4b5563;padding:2px 0"><span style="color:#10b981;margin-right:5px">&#10003;</span>'+E(b)+'</div>';}).join('');
        return '<div style="border:2px solid '+col+';border-radius:16px;overflow:hidden;background:#fff">'
            +(c.badge_text?'<div style="background:'+col+';color:#fff;text-align:center;font-size:12px;font-weight:700;padding:6px">'+E(c.badge_text)+'</div>':'')
            +'<div style="padding:16px"><label style="display:flex;gap:12px;align-items:start;cursor:pointer">'
            +'<input type="checkbox" '+(c.checked?'checked':'')+' style="margin-top:3px;width:20px;height:20px;accent-color:'+col+'">'
            +'<div style="flex:1"><div style="font-weight:700;font-size:16px">'+E(c.title||'')+'</div>'
            +'<div style="font-size:13px;color:#78716c;margin-top:2px">'+E(c.desc||'')+'</div>'
            +(benefits?'<div style="margin-top:8px">'+benefits+'</div>':'')
            +'<div style="margin-top:8px">'+price+'</div>'
            +(c.urgency_text?'<div style="font-size:11px;color:#dc2626;font-weight:600;margin-top:6px">&#9889; '+E(c.urgency_text)+'</div>':'')
            +'</div></label></div></div>';
    },
    pricing_table: function(c) {
        var plans=c.plans||[];
        return '<div style="display:grid;grid-template-columns:repeat('+plans.length+',1fr);gap:12px">'
            +plans.map(function(pl){var hl=pl.highlight;return '<div style="background:'+(hl?'linear-gradient(135deg,#8b5cf6,#6d28d9)':'#f8fafc')+';color:'+(hl?'#fff':'#1f2937')+';border-radius:16px;padding:24px;text-align:center;'+(hl?'transform:scale(1.03);box-shadow:0 8px 30px rgba(139,92,246,.25)':'border:1px solid #e2e8f0')+'">'
                +'<div style="font-weight:700;font-size:16px;margin-bottom:8px">'+E(pl.name||'')+'</div>'
                +'<div style="font-size:36px;font-weight:800">'+E(pl.price||'')+' <span style="font-size:14px;opacity:.7">'+E((pl.currency||'\u20ac')+(pl.period||''))+'</span></div>'
                +'<div style="margin:16px 0;text-align:left;font-size:13px">'+(pl.features||[]).map(function(f){return '<div style="padding:4px 0">\u2713 '+E(f)+'</div>';}).join('')+'</div>'
                +'<span style="display:inline-block;padding:10px 24px;border-radius:10px;font-weight:700;font-size:14px;background:'+(hl?'#fff':'#8b5cf6')+';color:'+(hl?'#8b5cf6':'#fff')+'">'+E(pl.btn_text||'Waehlen')+'</span></div>';}).join('')+'</div>';
    },
    sticky_cta: function(c) {
        return '<div style="background:'+(c.bg||'#1e293b')+';border-radius:8px;padding:12px 20px;display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap">'
            +(c.subtext?'<span style="color:#e2e8f0;font-size:13px;opacity:.8">'+E(c.subtext)+'</span>':'')
            +'<a href="'+E(c.url||'#')+'" style="background:'+(c.btn_color||'#8b5cf6')+';color:#fff;padding:10px 24px;border-radius:8px;font-weight:700;font-size:14px;text-decoration:none">'+E(c.text||'')+'</a>'
            +(c.dismissible?'<span style="color:#fff;opacity:.5;font-size:20px">&times;</span>':'')+'</div>';
    },
    logo_bar: function(c) {
        return '<div style="text-align:center;padding:16px 0">'
            +(c.headline?'<div style="font-size:12px;text-transform:uppercase;letter-spacing:2px;color:#94a3b8;margin-bottom:12px">'+E(c.headline)+'</div>':'')
            +'<div style="display:flex;justify-content:center;gap:32px;flex-wrap:wrap;opacity:.5">'
            +(c.logos||[]).map(function(l){return '<div style="background:#e2e8f0;border-radius:8px;padding:12px 24px;font-size:13px;font-weight:600;color:#64748b">'+E(l)+'</div>';}).join('')+'</div></div>';
    },
    evergreen_timer: function(c) {
        var h=(c.duration_hours||2), m=(c.duration_min||0);
        var uid='et_'+Math.random().toString(36).substr(2,6);
        return '<div id="'+uid+'" data-et-h="'+h+'" data-et-m="'+m+'" data-et-action="'+E(c.expired_action||'hide')+'" data-et-text="'+E(c.expired_text||'Abgelaufen')+'" style="background:linear-gradient(135deg,#dc2626,#991b1b);border-radius:12px;padding:16px;text-align:center;color:#fff">'
            +'<div style="font-size:13px;opacity:.8;margin-bottom:8px">'+E(c.label||'')+'</div>'
            +'<div class="et-display" style="font-family:monospace;font-size:28px;font-weight:700">'+String(h).padStart(2,'0')+':'+String(m).padStart(2,'0')+':00</div></div>';
    },
    seats_counter: function(c) {
        var total=c.total||20, taken=c.taken||13, rem=total-taken, pct=Math.round((taken/total)*100);
        var lbl=(c.label||'').replace('{remaining}',rem);
        return '<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:16px;text-align:center">'
            +'<div style="font-weight:700;color:#dc2626;font-size:16px;margin-bottom:8px">'+E(lbl)+'</div>'
            +'<div style="background:#fecaca;border-radius:99px;height:10px;overflow:hidden"><div style="background:#dc2626;height:100%;width:'+pct+'%;border-radius:99px"></div></div>'
            +'<div style="font-size:12px;color:#9ca3af;margin-top:6px">'+taken+' von '+total+' vergeben</div></div>';
    },
    progress_bar: renderProgressBar,
    tabs: function(c, p) {
        var tabs=c.tabs||[], active=c.active||0, pri=p||'#8b5cf6';
        return '<div><div style="display:flex;border-bottom:2px solid #e2e8f0">'
            +tabs.map(function(t,i){return '<span style="padding:10px 20px;font-weight:'+(i===active?'700':'400')+';color:'+(i===active?pri:'#64748b')+';border-bottom:'+(i===active?'2px solid '+pri:'none')+';font-size:14px">'+E(t.title||'Tab')+'</span>';}).join('')
            +'</div><div style="padding:16px 4px;font-size:14px">'+(tabs[active]?tabs[active].html||'':'')+'</div></div>';
    },
    accordion: function(c) {
        return (c.items||[]).map(function(item){
            return '<details style="border:1px solid #e2e8f0;border-radius:10px;padding:14px;margin-bottom:6px"'+(item.open?' open':'')+'>'
                +'<summary style="font-weight:600;cursor:pointer">'+E(item.title||'')+'</summary>'
                +'<div style="margin-top:10px;font-size:14px;color:#475569">'+(item.html||'')+'</div></details>';
        }).join('');
    },
    before_after: function(c) {
        if(!c.before_src&&!c.after_src) return '<div style="border:2px dashed #cbd5e1;border-radius:12px;padding:32px;text-align:center;color:#94a3b8"><i class="fas fa-exchange-alt" style="font-size:32px;margin-bottom:8px;display:block"></i>Vorher/Nachher</div>';
        return '<div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;border-radius:12px;overflow:hidden">'
            +'<div style="position:relative"><img src="'+E(c.before_src||'')+'" style="width:100%;display:block"><span style="position:absolute;bottom:8px;left:8px;background:rgba(0,0,0,.6);color:#fff;padding:2px 10px;border-radius:6px;font-size:12px;font-weight:600">'+E(c.before_label||'Vorher')+'</span></div>'
            +'<div style="position:relative"><img src="'+E(c.after_src||'')+'" style="width:100%;display:block"><span style="position:absolute;bottom:8px;left:8px;background:rgba(0,0,0,.6);color:#fff;padding:2px 10px;border-radius:6px;font-size:12px;font-weight:600">'+E(c.after_label||'Nachher')+'</span></div></div>';
    },
    carousel: function(c) {
        var items=c.items||[];if(!items.length)return '';var first=items[0];
        return '<div style="background:#f8fafc;border-radius:16px;padding:24px;text-align:center">'
            +'<div style="color:#f59e0b;margin-bottom:6px">'+'\u2605'.repeat(first.rating||5)+'</div>'
            +'<p style="font-style:italic;margin-bottom:10px;color:#475569">&quot;'+E(first.quote||'')+'&quot;</p>'
            +'<div style="font-weight:600;font-size:14px">'+E(first.author||'')+'</div>'
            +'<div style="display:flex;justify-content:center;gap:6px;margin-top:12px">'+items.map(function(_,i){return '<span style="width:8px;height:8px;border-radius:50%;background:'+(i===0?'#8b5cf6':'#cbd5e1')+';display:inline-block"></span>';}).join('')+'</div></div>';
    },
    alert_box: function(c) {
        var colors={info:['#dbeafe','#1d4ed8','fa-info-circle'],warning:['#fef3c7','#92400e','fa-exclamation-triangle'],success:['#d1fae5','#065f46','fa-check-circle'],error:['#fee2e2','#991b1b','fa-times-circle']};
        var col=colors[c.type||'info']||colors.info;
        return '<div style="background:'+col[0]+';color:'+col[1]+';border-radius:12px;padding:14px 16px;display:flex;align-items:start;gap:10px">'
            +'<i class="fas '+col[2]+'" style="margin-top:2px"></i><div style="flex:1;font-size:14px">'+E(c.text||'')+'</div>'
            +(c.dismissible?'<span style="cursor:pointer;opacity:.5;font-size:18px">&times;</span>':'')+'</div>';
    },
    cookie_banner: function(c) {
        return '<div style="background:#1e293b;border-radius:12px;padding:16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">'
            +'<div style="color:#e2e8f0;font-size:13px;flex:1;min-width:200px"><i class="fas fa-cookie-bite" style="color:#f59e0b;margin-right:6px"></i>'+E(c.text||'')+' <a href="'+E(c.link_url||'#')+'" style="color:#93c5fd;text-decoration:underline">'+E(c.link_text||'Datenschutz')+'</a></div>'
            +'<div style="display:flex;gap:8px">'
            +'<span style="background:#10b981;color:#fff;padding:8px 16px;border-radius:8px;font-weight:600;font-size:13px">'+E(c.btn_accept||'Akzeptieren')+'</span>'
            +'<span style="background:#475569;color:#fff;padding:8px 16px;border-radius:8px;font-weight:600;font-size:13px">'+E(c.btn_decline||'Ablehnen')+'</span></div></div>';
    }
};

window.__lpEvergreenScript = function() {
    return '<script>document.querySelectorAll("[data-et-h]").forEach(function(w){var h=parseInt(w.dataset.etH)||0,m=parseInt(w.dataset.etM)||0,d=h*3600+m*60;var k="gl_et_"+w.id;var s=localStorage.getItem(k);if(!s){s=Date.now()+d*1000;localStorage.setItem(k,s)}s=parseInt(s);var el=w.querySelector(".et-display");function u(){var r=Math.max(0,Math.floor((s-Date.now())/1000));var hh=Math.floor(r/3600),mm=Math.floor((r%3600)/60),ss=r%60;if(el)el.textContent=String(hh).padStart(2,"0")+":"+String(mm).padStart(2,"0")+":"+String(ss).padStart(2,"0");if(r<=0){clearInterval(iv);var a=w.dataset.etAction||"hide";if(a==="hide")w.style.display="none";else if(el)el.textContent=w.dataset.etText||"Abgelaufen"}}var iv=setInterval(u,1000);u()})<\/script>';
};
window.__lpCarouselScript = function() {
    return '<script>document.querySelectorAll("[data-car]").forEach(function(w){var el=w.querySelectorAll(".cs"),d=w.querySelectorAll(".cd"),n=el.length,c=0,sp=parseInt(w.dataset.carSpeed)||4000;if(n<2)return;setInterval(function(){el[c].style.display="none";d[c].style.background="#cbd5e1";c=(c+1)%n;el[c].style.display="block";d[c].style.background="#8b5cf6"},sp)})<\/script>';
};
})();
