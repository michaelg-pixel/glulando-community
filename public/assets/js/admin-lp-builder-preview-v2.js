/**
 * glulando.de — Preview V2 Elements v2.6
 * v2.6 — counter preview (animated count-up/down)
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

/** Normalize video URLs to embeddable format */
function normVid(url) {
    if (!url) return '';
    var m;
    m = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/|youtube-nocookie\.com\/embed\/)([a-zA-Z0-9_-]{11})/);
    if (m) return 'https://www.youtube-nocookie.com/embed/' + m[1] + '?rel=0';
    m = url.match(/(?:vimeo\.com\/|player\.vimeo\.com\/video\/)(\d+)/);
    if (m) return 'https://player.vimeo.com/video/' + m[1];
    return url;
}

LPBuilder.openPreview = function() {
    var d = LPBuilder.getData();
    if (!d.sections || !d.sections.length) { Toast.info('Fuege zuerst Inhalte hinzu'); return; }
    var overlay = document.getElementById('builder-preview-overlay');
    var frame = document.getElementById('builder-preview-frame');
    if (!overlay || !frame) return;
    overlay.style.display = 'block';
    var btn = overlay.querySelector('#pv-close-btn');
    if (!btn) {
        var wrap = overlay.querySelector('div[style]');
        if (wrap && wrap.style.position === 'absolute') {
            wrap.innerHTML = '<button id="pv-close-btn" style="background:#fff;border:none;border-radius:12px;padding:12px 28px;cursor:pointer;font-size:15px;font-weight:700;box-shadow:0 4px 20px rgba(0,0,0,.35);display:flex;align-items:center;gap:10px;color:#1f2937"><i class="fas fa-arrow-left"></i> Zurueck zum Editor</button>';
            wrap.querySelector('#pv-close-btn').onclick = function() { overlay.style.display = 'none'; };
        }
    }
    var gs = d.globalStyles || {}, font = gs.fontFamily || 'Inter', p = gs.primaryColor || '#8b5cf6', bg = gs.bgColor || '#ffffff', txt = gs.textColor || '#1f2937';
    var html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="referrer" content="strict-origin-when-cross-origin"><meta name="viewport" content="width=device-width,initial-scale=1">'
        + '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">'
        + '<link href="https://fonts.googleapis.com/css2?family='+encodeURIComponent(font)+':wght@400;600;700;800&display=swap" rel="stylesheet">'
        + '<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:"'+font+'",system-ui,sans-serif;color:'+txt+';background:'+bg+';line-height:1.7}'
        + 'img{max-width:100%;height:auto}a{color:inherit;text-decoration:none}details summary{cursor:pointer}'
        + '.si{max-width:1100px;margin:0 auto;padding:0 24px}.ew{margin-bottom:20px}.ew:last-child{margin-bottom:0}'
        + '[data-hover="zoom"]:hover{transform:scale(1.05)}[data-hover="bright"]:hover{filter:brightness(115%)!important}[data-hover="grayscale"]:hover{filter:grayscale(0)!important}[data-hover="shadow"]:hover{box-shadow:0 12px 40px rgba(0,0,0,.3)!important}[data-hover="lift"]:hover{transform:translateY(-6px);box-shadow:0 12px 30px rgba(0,0,0,.15)!important}'
        + '@keyframes lp-btn-bounce{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}@keyframes lp-btn-pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}@keyframes lp-btn-glow{0%,100%{box-shadow:0 0 5px rgba(139,92,246,.4)}50%{box-shadow:0 0 25px rgba(139,92,246,.8),0 0 50px rgba(139,92,246,.3)}}@keyframes lp-btn-shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-4px)}75%{transform:translateX(4px)}}@keyframes lp-btn-wiggle{0%,100%{transform:rotate(0)}25%{transform:rotate(-2deg)}75%{transform:rotate(2deg)}}'
        + '@keyframes lp-btn-ring{0%{transform:scale(1);opacity:.6}100%{transform:scale(1.5);opacity:0}}'
        + '@keyframes gl-cd-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 8px rgba(239,68,68,0)}}'
        + '@keyframes glPop{from{opacity:0;transform:translateY(20px) scale(.97)}to{opacity:1;transform:translateY(0) scale(1)}}'
        + '.gl-pp-overlay{display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.65);align-items:center;justify-content:center;padding:20px;backdrop-filter:blur(4px)}.gl-pp-overlay.active{display:flex}'
        + '.gl-pp-modal{background:#fff;border-radius:16px;width:100%;max-width:640px;max-height:85vh;overflow-y:auto;position:relative;box-shadow:0 25px 60px rgba(0,0,0,.3);animation:glPop .3s ease}'
        + '.gl-pp-close{position:absolute;top:12px;right:12px;z-index:10;width:36px;height:36px;border-radius:50%;border:none;background:rgba(0,0,0,.08);color:#64748b;font-size:18px;cursor:pointer;display:flex;align-items:center;justify-content:center}'
        + '.gl-pp-close:hover{background:rgba(0,0,0,.15)}'
        + '@media(max-width:640px){.gl-pp-modal{max-width:calc(100vw - 32px)}}'
        + '[data-btn-hover="scale"]:hover{transform:scale(1.06)!important}[data-btn-hover="lift"]:hover{transform:translateY(-3px)!important;box-shadow:0 8px 25px rgba(0,0,0,.2)!important}[data-btn-hover="glow"]:hover{box-shadow:0 0 20px rgba(139,92,246,.6),0 0 40px rgba(139,92,246,.2)!important}[data-btn-hover="darken"]:hover{filter:brightness(85%)!important}[data-btn-hover="press"]:hover{transform:scale(.97)!important}'
        + '[data-btn-pulse]{position:relative;overflow:visible}[data-btn-pulse]::after{content:"";position:absolute;inset:-4px;border-radius:inherit;border:2px solid currentColor;animation:lp-btn-ring 2s ease-out infinite;pointer-events:none}'
        + '@media(max-width:768px){.grid,[style*="grid-template-columns"]{grid-template-columns:1fr!important}}</style></head><body>';
    d.sections.forEach(function(sec) {
        var sBg=sec.bg||bg,sPad=sec.padding||'60px 0';
        var bgI=sec.bgImage?'background-image:url(\''+sec.bgImage+'\');background-size:cover;background-position:center;':'';
        html+='<section style="background:'+sBg+';padding:'+sPad+';'+bgI+'"><div class="si">';
        var cols=sec.columns||[];
        if(cols.length>1){var fr=cols.map(function(c){return wFr(c.width);}).join(' ');html+='<div class="grid" style="display:grid;grid-template-columns:'+fr+';gap:24px;align-items:start">';cols.forEach(function(col){html+='<div>';(col.elements||[]).forEach(function(e){html+='<div class="ew">'+rEl(e,p)+'</div>';});html+='</div>';});html+='</div>';}
        else{cols.forEach(function(col){(col.elements||[]).forEach(function(e){html+='<div class="ew">'+rEl(e,p)+'</div>';});});}
        html+='</div></section>';
    });
    html+='<script>document.querySelectorAll("[data-btn-cd]").forEach(function(sp){var m=parseInt(sp.dataset.btnCd)||15,ex=sp.dataset.cdExpiry||"disable",k="lp_cd_"+m,xk=k+"_expired";if(sessionStorage.getItem(xk)&&ex!=="restart"){if(ex==="hide"){sp.style.display="none"}else{sp.textContent="";var b=sp.closest("a");if(b){b.style.opacity="0.5";b.style.pointerEvents="none";b.style.animation="none"}}return}var e=parseInt(sessionStorage.getItem(k)||"0");if(!e||e<Date.now()){e=Date.now()+m*60000;sessionStorage.setItem(k,String(e))}(function t(){var r=Math.max(0,e-Date.now());if(r>0){var mm=Math.floor(r/60000),ss=Math.floor(r%60000/1000);sp.textContent="\\u2014 "+String(mm).padStart(2,"0")+":"+String(ss).padStart(2,"0");setTimeout(t,1000)}else{if(ex==="restart"){e=Date.now()+m*60000;sessionStorage.setItem(k,String(e));setTimeout(t,100)}else{sessionStorage.setItem(xk,"1");if(ex==="hide"){sp.style.display="none"}else{sp.textContent="";var b=sp.closest("a");if(b){b.style.opacity="0.5";b.style.pointerEvents="none";b.style.animation="none"}}}}})()});<\/script>';
    html+='<script>document.querySelectorAll("[data-cd-el]").forEach(function(w){var dur=parseInt(w.dataset.cdDur)||900,ea=w.dataset.cdAction||"text",et=w.dataset.cdExptext||"Abgelaufen",ru=w.dataset.cdRedirect||"",eh=w.dataset.cdHtml||"",fd=w.dataset.cdFixed||"",sd=w.dataset.cdDays==="1";var end;if(fd){end=new Date(fd).getTime()}else{var k="gl_pv_"+w.id;var s=sessionStorage.getItem(k);if(!s){s=Date.now()+dur*1000;sessionStorage.setItem(k,s)}end=parseInt(s)}var ds=w.querySelectorAll(".gl-cd-d");function u(){var r=Math.max(0,Math.floor((end-Date.now())/1000));var dd=Math.floor(r/86400),hh,mm,ss;if(sd){hh=Math.floor((r%86400)/3600);mm=Math.floor((r%3600)/60);ss=r%60;if(ds[0])ds[0].textContent=String(dd).padStart(2,"0");if(ds[1])ds[1].textContent=String(hh).padStart(2,"0");if(ds[2])ds[2].textContent=String(mm).padStart(2,"0");if(ds[3])ds[3].textContent=String(ss).padStart(2,"0")}else{hh=Math.floor(r/3600);mm=Math.floor((r%3600)/60);ss=r%60;if(ds[0])ds[0].textContent=String(hh).padStart(2,"0");if(ds[1])ds[1].textContent=String(mm).padStart(2,"0");if(ds[2])ds[2].textContent=String(ss).padStart(2,"0")}if(r<=0){clearInterval(iv);if(ea==="hide")w.style.display="none";else if(ea==="redirect"&&ru)window.location.href=ru;else if(ea==="text")w.innerHTML="<div style=\\"padding:16px;text-align:center;font-weight:700;font-size:18px;opacity:.7\\">"+et+"</div>";else if(ea==="optin"||ea==="html"){try{w.outerHTML=decodeURIComponent(eh)}catch(e){w.innerHTML=et}}}}var iv=setInterval(u,1000);u()});<\/script>';
    // Popup Button JS
    html+='<script>function _nv(u){if(!u)return"";var m=u.match(/(?:youtube\\.com\\/watch\\?v=|youtu\\.be\\/|youtube\\.com\\/embed\\/|youtube-nocookie\\.com\\/embed\\/)([a-zA-Z0-9_-]{11})/);if(m)return"https://www.youtube-nocookie.com/embed/"+m[1]+"?rel=0&autoplay=1";m=u.match(/(?:vimeo\\.com\\/|player\\.vimeo\\.com\\/video\\/)(\\d+)/);if(m)return"https://player.vimeo.com/video/"+m[1]+"?autoplay=1";return u;}function glPopupOpen(uid){var o=document.getElementById(uid+"-overlay");if(!o)return;o.classList.add("active");var f=document.getElementById(uid+"-iframe");if(f&&f.dataset.src){f.src=_nv(f.dataset.src);}}function glPopupClose(uid){var o=document.getElementById(uid+"-overlay");if(o)o.classList.remove("active");var f=document.getElementById(uid+"-iframe");if(f)f.src="";}<\/script>';
    // Counter animate script
    html+='<script>document.querySelectorAll("[data-cnt]").forEach(function(el){var t=parseFloat(el.dataset.cnt)||0,s=el.dataset.cntSuffix||"",dur=parseFloat(el.dataset.cntDur)||2,dir=el.dataset.cntDir||"up";var isF=String(t).indexOf(".")>=0,dec=isF?1:0;var start=dir==="down"?t*2:0,end=t;var st=null;function a(ts){if(!st)st=ts;var p=Math.min((ts-st)/(dur*1000),1);p=1-Math.pow(1-p,3);var v=start+(end-start)*p;el.textContent=v.toFixed(dec).replace(/\\B(?=(\\d{3})+(?!\\d))/g,".")+s;if(p<1)requestAnimationFrame(a);}var ob=new IntersectionObserver(function(e){if(e[0].isIntersecting){ob.disconnect();requestAnimationFrame(a);}},{threshold:0.3});ob.observe(el);});<\/script>';
    html+='</body></html>';
    var doc=frame.contentDocument||frame.contentWindow.document;doc.open();doc.write(html);doc.close();
    document.addEventListener('keydown',function ek(e){if(e.key==='Escape'){overlay.style.display='none';document.removeEventListener('keydown',ek);}});
};

function imgFx(c,s){if(window.LPBuilderImageFx)return window.LPBuilderImageFx.buildImgStyle(c,s);var st='';if(s.shadowType==='box')st+='box-shadow:'+(parseInt(s.shadowX)||0)+'px '+(parseInt(s.shadowY)||4)+'px '+(parseInt(s.shadowBlur)||12)+'px '+(parseInt(s.shadowSpread)||0)+'px '+(s.shadowColor||'rgba(0,0,0,0.25)')+';';else if(s.shadowType==='drop')st+='filter:drop-shadow('+(parseInt(s.shadowX)||0)+'px '+(parseInt(s.shadowY)||4)+'px '+(parseInt(s.shadowBlur)||12)+'px '+(s.shadowColor||'rgba(0,0,0,0.25)')+');';if(parseInt(s.borderWidth)>0)st+='border:'+(s.borderWidth||'1px')+' '+(s.borderStyle||'solid')+' '+(s.borderColor||'#e2e8f0')+';';var f=[];if(parseInt(s.imgGrayscale)>0)f.push('grayscale('+s.imgGrayscale+')');if(parseInt(s.imgBlur)>0)f.push('blur('+parseInt(s.imgBlur)+'px)');if(s.imgBrightness&&parseInt(s.imgBrightness)!==100)f.push('brightness('+parseInt(s.imgBrightness)+'%)');if(s.imgContrast&&parseInt(s.imgContrast)!==100)f.push('contrast('+parseInt(s.imgContrast)+'%)');if(s.imgSaturate&&parseInt(s.imgSaturate)!==100)f.push('saturate('+parseInt(s.imgSaturate)+'%)');if(f.length){if(s.shadowType==='drop')st=st.replace('filter:','filter:'+f.join(' ')+' ');else st+='filter:'+f.join(' ')+';';}if(s.imgOpacity&&parseInt(s.imgOpacity)<100)st+='opacity:'+(parseInt(s.imgOpacity)/100)+';';if(s.hoverEffect&&s.hoverEffect!=='none')st+='transition:all .3s ease;';return st;}
function btnFx(s){var st='';if(s.btnBgMode==='gradient')st+='background:linear-gradient('+(s.btnGradDir||'135deg')+','+(s.btnGradFrom||'#8b5cf6')+','+(s.btnGradTo||'#3b82f6')+')!important;';var sx=parseInt(s.btnShadowX)||0,sy=parseInt(s.btnShadowY)||0,sb=parseInt(s.btnShadowBlur)||0,ss=parseInt(s.btnShadowSpread)||0;if(sb>0||sx!==0||sy!==0)st+='box-shadow:'+sx+'px '+sy+'px '+sb+'px '+ss+'px '+(s.btnShadowColor||'rgba(0,0,0,0.25)')+';';if(s.btnAnimation&&s.btnAnimation!=='none'){var dur={bounce:'2s',pulse:'2s',glow:'2s',shake:'0.8s',wiggle:'1.5s'};st+='animation:lp-btn-'+s.btnAnimation+' '+(dur[s.btnAnimation]||'2s')+' infinite;';}if(s.btnHover&&s.btnHover!=='none')st+='transition:all .25s ease;';if(s.btnPulseRing)st+='overflow:visible;';return st;}
function btnText(c){var t=esc(c.text||'Button');if(c.emojiPrefix)t=esc(c.emojiPrefix)+' '+t;if(c.emojiSuffix)t=t+' '+esc(c.emojiSuffix);if(c.btnCountdown)t+=' <span data-btn-cd="'+(parseInt(c.btnCountdownMin)||15)+'" data-cd-expiry="'+(c.btnCountdownExpiry||'disable')+'" style="font-variant-numeric:tabular-nums"></span>';if(c.btnIcon){var icon='<i class="fas '+esc(c.btnIcon)+'" style="font-size:inherit"></i>';var g='<span style="display:inline-flex;align-items:center;gap:8px">';t=c.btnIconPos==='left'?g+icon+t+'</span>':g+t+icon+'</span>';}return t;}

function rCountdown(c) {
    var v = c.variant || 'dark', lay = c.layout || 'default';
    var label = esc(c.label || 'Angebot endet in:');
    var ea = c.expired_action || 'text';
    var showDays = c.show_days;
    var dur;
    if (c.duration_days !== undefined || c.duration_hours !== undefined || c.duration_minutes !== undefined) {
        dur = ((parseInt(c.duration_days)||0)*86400) + ((parseInt(c.duration_hours)||0)*3600) + ((parseInt(c.duration_minutes)||0)*60);
    } else { dur = (parseInt(c.duration)||15)*60; }
    var uid = 'pv_cd_' + Math.random().toString(36).substr(2,6);
    var wrapBg, digitBg, txtCol='#fff', labelExtra='', animCls='';
    if (v==='gradient'){wrapBg='background:linear-gradient(135deg,#dc2626,#991b1b)';digitBg='rgba(0,0,0,.25)';}
    else if (v==='minimal'){wrapBg='border:1px solid #e2e8f0;color:#1f2937';digitBg='#f1f5f9';txtCol='#1f2937';}
    else if (v==='urgent'){wrapBg='background:linear-gradient(135deg,#f59e0b,#ef4444)';digitBg='rgba(0,0,0,.2)';labelExtra='text-transform:uppercase;letter-spacing:1px;font-weight:700;';animCls=';animation:gl-cd-pulse 2s infinite';}
    else{wrapBg='background:#1e293b';digitBg='#334155';}
    var units = showDays ? ['Tage','Std','Min','Sek'] : ['Std','Min','Sek'];
    var dAttrs = 'id="'+uid+'" data-cd-el="1" data-cd-dur="'+dur+'" data-cd-action="'+ea+'"'
        +' data-cd-exptext="'+esc(c.expired_text||'Abgelaufen')+'"'
        +' data-cd-redirect="'+esc(c.redirect_url||'')+'"'
        +(showDays?' data-cd-days="1"':'');
    if(ea==='optin'){var oh='<div style="background:#f8fafc;border-radius:12px;padding:24px;text-align:center"><div style="font-size:20px;font-weight:700;margin-bottom:4px">'+esc(c.optin_headline||'Warte!')+'</div><div style="font-size:14px;color:#64748b;margin-bottom:16px">'+esc(c.optin_subline||'')+'</div><div style="display:flex;gap:8px;max-width:380px;margin:0 auto"><input type="email" placeholder="Deine E-Mail" style="flex:1;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px"><button style="background:#8b5cf6;color:#fff;padding:10px 20px;border:none;border-radius:8px;font-weight:600;font-size:14px;cursor:pointer;white-space:nowrap">'+esc(c.optin_btn_text||'Jetzt sichern')+'</button></div></div>';dAttrs+=' data-cd-html="'+encodeURIComponent(oh)+'"';}
    else if(ea==='html'){var rh='';try{rh=c.expired_html?atob(c.expired_html):'';}catch(e){rh=c.expired_html||'';}dAttrs+=' data-cd-html="'+encodeURIComponent(rh)+'"';}
    if(c.mode==='fixed'&&c.fixed_date)dAttrs+=' data-cd-fixed="'+esc(c.fixed_date)+'"';
    var pre = v==='urgent'?'\u26a0 ':'';
    if (lay==='default') {
        var dH=units.map(function(l,i){var sep=i>0?'<span style="font-size:28px;font-weight:700;opacity:.3;margin-top:4px;line-height:1.4">:</span>':'';return sep+'<div><span class="gl-cd-d" style="display:inline-block;background:'+digitBg+';padding:10px 14px;border-radius:8px;font-family:monospace;font-size:28px;font-weight:700;min-width:52px">00</span><div style="font-size:10px;opacity:.5;margin-top:4px">'+l+'</div></div>';}).join('');
        return '<div '+dAttrs+' style="'+wrapBg+';border-radius:12px;padding:20px;text-align:center;color:'+txtCol+animCls+'"><div style="font-size:14px;opacity:.8;margin-bottom:10px;'+labelExtra+'">'+pre+label+'</div><div style="display:flex;justify-content:center;gap:8px;flex-wrap:wrap">'+dH+'</div></div>';
    }
    if (lay==='boxed') {
        var bH=units.map(function(l){return '<div style="background:'+digitBg+';border-radius:12px;padding:12px 8px;text-align:center;min-width:56px;flex:1;max-width:72px"><span class="gl-cd-d" style="font-family:monospace;font-size:28px;font-weight:800;line-height:1.2;display:block">00</span><div style="font-size:9px;opacity:.5;margin-top:4px;text-transform:uppercase;letter-spacing:1px">'+l+'</div></div>';}).join('');
        return '<div '+dAttrs+' style="'+wrapBg+';border-radius:16px;padding:20px;text-align:center;color:'+txtCol+animCls+'"><div style="font-size:14px;opacity:.8;margin-bottom:12px;'+labelExtra+'">'+pre+label+'</div><div style="display:flex;justify-content:center;gap:10px;flex-wrap:wrap">'+bH+'</div></div>';
    }
    if (lay==='inline') {
        var iH=units.map(function(l,i){var sep=i>0?'<span style="opacity:.3;margin:0 2px">:</span>':'';return sep+'<span class="gl-cd-d" style="font-family:monospace;font-weight:700;font-size:20px">00</span><span style="font-size:10px;opacity:.5;margin-right:4px">'+l[0]+'</span>';}).join('');
        return '<div '+dAttrs+' style="'+wrapBg+';border-radius:10px;padding:12px 20px;display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;color:'+txtCol+animCls+'"><span style="font-size:13px;opacity:.7;'+labelExtra+'">'+pre+label+'</span><span style="display:flex;align-items:baseline;gap:2px">'+iH+'</span></div>';
    }
    var banH=units.map(function(l,i){var sep=i>0?'<span style="font-size:20px;font-weight:700;opacity:.3">:</span>':'';return sep+'<div style="text-align:center"><span class="gl-cd-d" style="display:inline-block;background:'+digitBg+';padding:6px 10px;border-radius:6px;font-family:monospace;font-size:22px;font-weight:700;min-width:44px">00</span><div style="font-size:9px;opacity:.4;margin-top:2px">'+l+'</div></div>';}).join('');
    return '<div '+dAttrs+' style="'+wrapBg+';border-radius:8px;padding:14px 20px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;color:'+txtCol+animCls+'"><div style="font-size:14px;font-weight:600;'+labelExtra+'">'+pre+label+'</div><div style="display:flex;align-items:center;gap:6px">'+banH+'</div></div>';
}

function rIcon(c,s,p){
    var icon=c.icon||'\u2b50',size=c.size||s.fontSize||'48px',color=s.color||p,align=s.textAlign||'center';
    var isFA=typeof icon==='string'&&icon.indexOf('fa-')===0;
    var iconHtml;
    if(isFA){
        var brands=['fa-facebook','fa-instagram','fa-twitter','fa-youtube','fa-linkedin','fa-tiktok','fa-whatsapp','fa-telegram','fa-discord','fa-pinterest','fa-snapchat','fa-twitch','fa-reddit','fa-github','fa-spotify','fa-apple','fa-google','fa-amazon','fa-paypal','fa-stripe'];
        var cls=brands.indexOf(icon)>=0?'fab':'fas';
        iconHtml='<i class="'+cls+' '+esc(icon)+'" style="font-size:'+size+';color:'+color+'"></i>';
    }else{
        iconHtml='<span style="font-size:'+size+';line-height:1.2;display:inline-block">'+icon+'</span>';
    }
    return '<div style="text-align:'+align+'">'+iconHtml+(c.text?'<div style="margin-top:8px;font-size:14px">'+esc(c.text)+'</div>':'')+'</div>';
}

/* ─── Trust Badges Preview ─── */
function rTrustBadges(c) {
    var badges = c.badges || [];
    var v = c.variant || 'cards';
    var ic = c.icon_color || '#10b981';
    var bg = c.bg_color || '';
    if (v === 'minimal') {
        return '<div style="display:flex;justify-content:center;gap:28px;flex-wrap:wrap;padding:16px 0">'
            + badges.map(function(b){return '<div style="text-align:center"><i class="fas '+esc(b.icon||'fa-check')+'" style="font-size:24px;color:'+ic+';margin-bottom:6px;display:block"></i><span style="font-size:12px;color:#64748b">'+esc(b.label||'')+'</span></div>';}).join('')+'</div>';
    }
    if (v === 'banner') {
        return '<div style="background:'+(bg||'#f0fdf4')+';border-radius:12px;padding:16px 20px;display:flex;justify-content:center;gap:28px;flex-wrap:wrap;align-items:center">'
            + badges.map(function(b){return '<div style="display:flex;align-items:center;gap:8px"><div style="width:32px;height:32px;border-radius:50%;background:'+ic+'18;display:flex;align-items:center;justify-content:center"><i class="fas '+esc(b.icon||'fa-check')+'" style="font-size:14px;color:'+ic+'"></i></div><span style="font-size:13px;font-weight:600;color:#374151">'+esc(b.label||'')+'</span></div>';}).join('')+'</div>';
    }
    return '<div style="display:flex;justify-content:center;gap:16px;flex-wrap:wrap;padding:16px 0">'
        + badges.map(function(b){return '<div style="background:'+(bg||'#f8fafc')+';border:1px solid #e2e8f0;border-radius:12px;padding:16px 20px;text-align:center;min-width:120px"><div style="width:44px;height:44px;border-radius:50%;background:'+ic+'15;display:flex;align-items:center;justify-content:center;margin:0 auto 8px"><i class="fas '+esc(b.icon||'fa-check')+'" style="font-size:18px;color:'+ic+'"></i></div><span style="font-size:13px;font-weight:600;color:#374151">'+esc(b.label||'')+'</span></div>';}).join('')+'</div>';
}

/* ─── Star Rating Preview ─── */
function rStarRating(c) {
    var rating = parseFloat(c.rating) || 4.5;
    var count = parseInt(c.count) || 0;
    var label = c.label || '';
    var stars = '';
    for (var i = 1; i <= 5; i++) {
        if (i <= Math.floor(rating)) stars += '\u2605';
        else if (i - rating < 1) stars += '\u2605';
        else stars += '\u2606';
    }
    var sub = '';
    if (count || label) {
        sub = '<div style="font-size:15px;color:#475569;margin-top:4px;font-weight:600">'
            + rating.toFixed(1) + '/5'
            + (count ? ' \u2014 ' + count.toLocaleString('de-DE') + (label ? ' ' + esc(label) : '') : '')
            + '</div>';
    }
    return '<div style="text-align:center;padding:16px"><div style="font-size:28px;color:#f59e0b;letter-spacing:4px">' + stars + '</div>' + sub + '</div>';
}

/* ─── Counter Preview (with data-cnt for animation) ─── */
function rCounter(c) {
    var items = c.items || [];
    var v = c.variant || 'default';
    var col = c.color || '#8b5cf6';
    var anim = c.animate !== false;
    var dur = c.duration || 2;
    function numSpan(it) {
        if (anim) return '<span data-cnt="' + esc(it.number||'0') + '" data-cnt-suffix="' + esc(it.suffix||'') + '" data-cnt-dur="' + dur + '" data-cnt-dir="' + (it.dir||'up') + '">0' + esc(it.suffix||'') + '</span>';
        return esc(it.number||'0') + esc(it.suffix||'');
    }
    if (v === 'cards') {
        var h = '<div style="display:flex;justify-content:center;gap:16px;flex-wrap:wrap;padding:20px 0">';
        items.forEach(function(it) {
            h += '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:20px 24px;text-align:center;min-width:140px;flex:1;max-width:200px">';
            if (it.icon) h += '<div style="width:40px;height:40px;border-radius:50%;background:'+col+'15;display:flex;align-items:center;justify-content:center;margin:0 auto 10px"><i class="fas '+esc(it.icon)+'" style="color:'+col+';font-size:16px"></i></div>';
            h += '<div style="font-size:32px;font-weight:800;color:'+col+'">'+numSpan(it)+'</div>';
            h += '<div style="font-size:13px;color:#64748b;margin-top:4px">'+esc(it.label||'')+'</div></div>';
        });
        return h + '</div>';
    }
    if (v === 'minimal') {
        var h = '<div style="display:flex;justify-content:center;gap:48px;flex-wrap:wrap;padding:20px 0">';
        items.forEach(function(it) {
            h += '<div style="text-align:center"><div style="font-size:40px;font-weight:800;color:'+col+';line-height:1.1">'+numSpan(it)+'</div>';
            h += '<div style="font-size:12px;color:#94a3b8;margin-top:4px;text-transform:uppercase;letter-spacing:1px">'+esc(it.label||'')+'</div></div>';
        });
        return h + '</div>';
    }
    if (v === 'banner') {
        var h = '<div style="background:'+col+';border-radius:12px;padding:24px;display:flex;justify-content:space-around;flex-wrap:wrap;gap:16px">';
        items.forEach(function(it) {
            h += '<div style="text-align:center;color:#fff">';
            if (it.icon) h += '<i class="fas '+esc(it.icon)+'" style="font-size:20px;opacity:.7;margin-bottom:6px;display:block"></i>';
            h += '<div style="font-size:32px;font-weight:800">'+numSpan(it)+'</div>';
            h += '<div style="font-size:12px;opacity:.8;margin-top:2px">'+esc(it.label||'')+'</div></div>';
        });
        return h + '</div>';
    }
    /* default */
    var h = '<div style="display:flex;justify-content:center;gap:40px;flex-wrap:wrap;padding:20px 0">';
    items.forEach(function(it) {
        h += '<div style="text-align:center">';
        if (it.icon) h += '<i class="fas '+esc(it.icon)+'" style="color:'+col+';font-size:20px;margin-bottom:6px;display:block"></i>';
        h += '<div style="font-size:36px;font-weight:800;color:'+col+'">'+numSpan(it)+'</div>';
        h += '<div style="font-size:13px;color:#64748b">'+esc(it.label||'')+'</div></div>';
    });
    return h + '</div>';
}

/* ─── Popup Button Preview ─── */
function rPopupBtn(c, s, p) {
    var bg = s.bgColor || p, color = s.color || '#fff', pad = s.padding || '14px 32px';
    var radius = s.borderRadius || '12px', size = s.fontSize || '18px';
    var align = s.textAlign || 'center';
    var w = s.btnWidth === '100%' ? 'display:block;width:100%' : 'display:inline-block';
    var pt = c.popup_type || 'video';
    var uid = 'pp_' + Math.random().toString(36).substr(2, 6);
    var modalInner = '';
    if (pt === 'video') {
        var rawSrc = c.popup_content || '';
        var embedSrc = normVid(rawSrc);
        modalInner = rawSrc
            ? '<div style="position:relative;padding-bottom:56.25%;border-radius:16px;overflow:hidden;background:#000"><iframe id="' + uid + '-iframe" data-src="' + esc(embedSrc) + '" style="position:absolute;inset:0;width:100%;height:100%" frameborder="0" allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture" allowfullscreen></iframe></div>'
            : '<div style="padding:48px;text-align:center;color:#94a3b8"><i class="fas fa-play-circle" style="font-size:48px;margin-bottom:12px;display:block"></i>Keine Video-URL</div>';
    } else if (pt === 'text') {
        modalInner = '<div style="padding:32px 28px">'
            + (c.popup_headline ? '<h2 style="font-size:24px;font-weight:800;margin:0 0 12px;color:#1f2937;padding-right:32px">' + esc(c.popup_headline) + '</h2>' : '')
            + '<div style="font-size:15px;color:#475569;line-height:1.7">' + (c.popup_text || '<span style="color:#94a3b8">Kein Text</span>') + '</div></div>';
    } else if (pt === 'form') {
        var raw = ''; try { raw = c.popup_content ? atob(c.popup_content) : ''; } catch(e) { raw = c.popup_content || ''; }
        modalInner = raw ? '<div style="padding:24px">' + raw + '</div>' : '<div style="padding:48px;text-align:center;color:#94a3b8"><i class="fas fa-envelope" style="font-size:48px;margin-bottom:12px;display:block"></i>Kein Formular</div>';
    } else if (pt === 'checkout') {
        return '<div style="text-align:' + align + '"><a href="' + esc(c.popup_content || '#') + '" style="' + w + ';background:' + bg + ';color:' + color + ';padding:' + pad + ';border-radius:' + radius + ';font-size:' + size + ';font-weight:700;text-decoration:none;text-align:center">' + esc(c.text || 'Button') + '</a></div>';
    }
    return '<div style="text-align:' + align + '">'
        + '<span onclick="glPopupOpen(\'' + uid + '\')" style="' + w + ';background:' + bg + ';color:' + color + ';padding:' + pad + ';border-radius:' + radius + ';font-size:' + size + ';font-weight:700;cursor:pointer;text-align:center">' + esc(c.text || 'Button') + '</span></div>'
        + '<div id="' + uid + '-overlay" class="gl-pp-overlay" onclick="if(event.target===this)glPopupClose(\'' + uid + '\')">'
        + '<div class="gl-pp-modal"><button class="gl-pp-close" onclick="glPopupClose(\'' + uid + '\')">&times;</button>' + modalInner + '</div></div>';
}

function rEl(e,p){
    var t=e.type||'',c=e.content||{},s=e.styles||{},st=css(s);
    switch(t){
    case 'headline':return '<'+(c.tag||'h2')+' style="'+st+'">'+(c.html||esc(c.text||''))+('</'+(c.tag||'h2')+'>');
    case 'text':return '<div style="'+st+'">'+(c.html||esc(c.text||''))+'</div>';
    case 'image':var src=c.src||c.url||'';if(!src)return '';var mw=s.maxWidth||'100%',ih=s.height||'',fit=s.objectFit||'cover',align=s.textAlign||'center';var jc=align==='left'?'flex-start':align==='right'?'flex-end':'center';var ist='max-width:'+mw+';width:100%;display:block;border-radius:'+(c.borderRadius||'8px');if(ih&&ih!=='auto')ist+=';height:'+ih+';object-fit:'+fit;ist+=';'+imgFx(c,s);var hv=(s.hoverEffect&&s.hoverEffect!=='none')?' data-hover="'+s.hoverEffect+'"':'';var imgTag='<img src="'+esc(src)+'" alt="'+esc(c.alt||'')+'" style="'+ist+'"'+hv+'>';if(c.linkUrl)imgTag='<a href="'+esc(c.linkUrl)+'" target="'+(c.linkTarget||'_self')+'">'+imgTag+'</a>';return '<div style="display:flex;justify-content:'+jc+'">'+imgTag+'</div>';
    case 'button':var bBg=s.bgColor||p,bAlign=s.textAlign||'center';var bW=s.btnWidth==='100%'?'display:block;width:100%':'display:inline-block';var bOut=(bBg==='transparent')?';border:2px solid '+(s.color||p):'';var bFxSt=btnFx(s);var bAt='';if(s.btnHover&&s.btnHover!=='none')bAt+=' data-btn-hover="'+s.btnHover+'"';if(s.btnPulseRing)bAt+=' data-btn-pulse="1"';var bTxt=btnText(c);var badge=c.badgeText?'<span style="position:absolute;top:-10px;right:-10px;background:#ef4444;color:#fff;font-size:11px;font-weight:700;padding:3px 8px;border-radius:20px;white-space:nowrap;box-shadow:0 2px 8px rgba(239,68,68,.4);animation:lp-btn-pulse 2s infinite">'+esc(c.badgeText)+'</span>':'';var sub=c.subtext?'<div style="font-size:13px;color:#94a3b8;margin-top:6px;text-align:'+bAlign+'">'+esc(c.subtext)+'</div>':'';return '<div style="text-align:'+bAlign+'"><a href="'+esc(c.url||'#')+'" style="'+bW+';background:'+bBg+';color:'+(s.color||'#fff')+';padding:'+(s.padding||'14px 32px')+';border-radius:'+(s.borderRadius||'12px')+';font-size:'+(s.fontSize||'18px')+';font-weight:700;text-decoration:none;text-align:center;position:relative'+bOut+';'+bFxSt+'"'+bAt+'>'+bTxt+badge+'</a>'+sub+'</div>';
    case 'video':var u=c.embedUrl||'';return u?'<div style="position:relative;padding-bottom:56.25%;height:0;border-radius:12px;overflow:hidden"><iframe src="'+esc(u)+'" style="position:absolute;inset:0;width:100%;height:100%" frameborder="0" referrerpolicy="strict-origin-when-cross-origin" allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture" allowfullscreen></iframe></div>':'';
    case 'divider':return '<hr style="border:none;border-top:'+(s.thickness||'1')+'px solid '+(s.color||'#e2e8f0')+';margin:'+(s.margin||'24px 0')+'">';
    case 'spacer':return '<div style="height:'+(c.height||'40px')+'"></div>';
    case 'list':if(window.__lpListV2Render)return window.__lpListV2Render(c,s,p);return '<ul style="list-style:none;padding:0">'+(c.items||[]).map(function(i){var tx=typeof i==='string'?i:(i.text||'');return '<li style="display:flex;gap:10px;margin-bottom:10px"><span style="color:'+p+';font-weight:700">'+(c.icon||'\u2713')+'</span><span>'+esc(tx)+'</span></li>';}).join('')+'</ul>';
    case 'testimonial':var stars='';for(var i=0;i<(c.rating||5);i++)stars+='\u2605';return '<div style="background:#f8fafc;border-radius:16px;padding:28px;'+st+'"><div style="color:#f59e0b;margin-bottom:10px;font-size:18px">'+stars+'</div><p style="font-style:italic;margin-bottom:14px">"'+esc(c.quote||c.text||'')+'"</p><div style="font-weight:700">'+esc(c.author||'')+'</div></div>';
    case 'faq':return (c.items||[]).map(function(f){return '<details style="background:#f8fafc;border-radius:12px;padding:18px;margin-bottom:10px"><summary style="font-weight:700">'+esc(f.question||f.q||'')+'</summary><p style="margin-top:12px;opacity:.75">'+esc(f.answer||f.a||'')+'</p></details>';}).join('');
    case 'countdown':return rCountdown(c);
    case 'price_box':return '<div style="background:#fff;border:2px solid #e2e8f0;border-radius:20px;padding:36px;text-align:center"><h3>'+esc(c.title||'')+'</h3><div style="font-size:42px;font-weight:800;color:'+p+';margin:12px 0">'+esc(c.price||'')+'</div><ul style="list-style:none;padding:0;margin:20px 0">'+(c.features||[]).map(function(f){return '<li style="padding:8px 0;border-bottom:1px solid #f3f4f6">\u2713 '+esc(typeof f==='string'?f:(f.text||''))+'</li>';}).join('')+'</ul><a href="'+esc(c.buttonUrl||'#')+'" style="display:inline-block;background:'+p+';color:#fff;padding:14px 32px;border-radius:12px;font-weight:700;text-decoration:none">'+esc(c.buttonText||c.button_text||'Kaufen')+'</a></div>';
    case 'icon':return rIcon(c,s,p);
    case 'html':return c.html||'';
    case 'popup_button':return rPopupBtn(c,s,p);
    case 'trust_badges':return rTrustBadges(c);
    case 'star_rating':return rStarRating(c);
    case 'counter':return rCounter(c);
    default:return '<div style="padding:16px;background:#f8fafc;border-radius:8px;text-align:center;color:#9ca3af;font-size:13px">['+t+']</div>';
    }
}
function css(s){var m={fontSize:'font-size',color:'color',textAlign:'text-align',fontWeight:'font-weight',lineHeight:'line-height',margin:'margin',padding:'padding',borderRadius:'border-radius',bgColor:'background',maxWidth:'max-width'};var r='';for(var k in s){if(m[k]&&s[k]!=='')r+=m[k]+':'+s[k]+';';}return r;}
function esc(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML;}
function wFr(w){return({'1/4':'1fr','1/3':'1fr','1/2':'1fr','2/3':'2fr','3/4':'3fr','1':'1fr'})[w]||'1fr';}
})();