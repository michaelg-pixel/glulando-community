/**
 * glulando.de — Preview V2 Core v3.2
 * v3.2 — fix: footer immer in Vorschau — renderHtml() ohne Arg → getFooterConfig() initialisiert immer korrekt
 * v3.1 — email_optin + star_rating inline in rEl() (kein externes window-Global nötig)
 * v3.0 — Refactored: heavy renderers → preview-renderers.js
 * v2.9 — Sticky footer via flex layout
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

function normVid(url) {
    if (!url) return '';
    var m;
    m = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/|youtube-nocookie\.com\/embed\/)([a-zA-Z0-9_-]{11})/);
    if (m) return 'https://www.youtube-nocookie.com/embed/' + m[1] + '?rel=0';
    m = url.match(/(?:vimeo\.com\/|player\.vimeo\.com\/video\/)(\d+)/);
    if (m) return 'https://player.vimeo.com/video/' + m[1];
    return url;
}
function esc(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML;}
function css(s){var m={fontSize:'font-size',color:'color',textAlign:'text-align',fontWeight:'font-weight',lineHeight:'line-height',margin:'margin',padding:'padding',borderRadius:'border-radius',bgColor:'background',maxWidth:'max-width'};var r='';for(var k in s){if(m[k]&&s[k]!=='')r+=m[k]+':'+s[k]+';';}return r;}
function wFr(w){return({'1/4':'1fr','1/3':'1fr','1/2':'1fr','2/3':'2fr','3/4':'3fr','1':'1fr'})[w]||'1fr';}

function imgFx(c,s){if(window.LPBuilderImageFx)return window.LPBuilderImageFx.buildImgStyle(c,s);var st='';if(s.shadowType==='box')st+='box-shadow:'+(parseInt(s.shadowX)||0)+'px '+(parseInt(s.shadowY)||4)+'px '+(parseInt(s.shadowBlur)||12)+'px '+(parseInt(s.shadowSpread)||0)+'px '+(s.shadowColor||'rgba(0,0,0,0.25)')+';';else if(s.shadowType==='drop')st+='filter:drop-shadow('+(parseInt(s.shadowX)||0)+'px '+(parseInt(s.shadowY)||4)+'px '+(parseInt(s.shadowBlur)||12)+'px '+(s.shadowColor||'rgba(0,0,0,0.25)')+');';if(parseInt(s.borderWidth)>0)st+='border:'+(s.borderWidth||'1px')+' '+(s.borderStyle||'solid')+' '+(s.borderColor||'#e2e8f0')+';';var f=[];if(parseInt(s.imgGrayscale)>0)f.push('grayscale('+s.imgGrayscale+')');if(parseInt(s.imgBlur)>0)f.push('blur('+parseInt(s.imgBlur)+'px)');if(s.imgBrightness&&parseInt(s.imgBrightness)!==100)f.push('brightness('+parseInt(s.imgBrightness)+'%)');if(s.imgContrast&&parseInt(s.imgContrast)!==100)f.push('contrast('+parseInt(s.imgContrast)+'%)');if(s.imgSaturate&&parseInt(s.imgSaturate)!==100)f.push('saturate('+parseInt(s.imgSaturate)+'%)');if(f.length){if(s.shadowType==='drop')st=st.replace('filter:','filter:'+f.join(' ')+' ');else st+='filter:'+f.join(' ')+';';}if(s.imgOpacity&&parseInt(s.imgOpacity)<100)st+='opacity:'+(parseInt(s.imgOpacity)/100)+';';if(s.hoverEffect&&s.hoverEffect!=='none')st+='transition:all .3s ease;';return st;}

function btnFx(s){var st='';if(s.btnBgMode==='gradient')st+='background:linear-gradient('+(s.btnGradDir||'135deg')+','+(s.btnGradFrom||'#8b5cf6')+','+(s.btnGradTo||'#3b82f6')+')!important;';var sx=parseInt(s.btnShadowX)||0,sy=parseInt(s.btnShadowY)||0,sb=parseInt(s.btnShadowBlur)||0,ss=parseInt(s.btnShadowSpread)||0;if(sb>0||sx!==0||sy!==0)st+='box-shadow:'+sx+'px '+sy+'px '+sb+'px '+ss+'px '+(s.btnShadowColor||'rgba(0,0,0,0.25)')+';';if(s.btnAnimation&&s.btnAnimation!=='none'){var dur={bounce:'2s',pulse:'2s',glow:'2s',shake:'0.8s',wiggle:'1.5s'};st+='animation:lp-btn-'+s.btnAnimation+' '+(dur[s.btnAnimation]||'2s')+' infinite;';}if(s.btnHover&&s.btnHover!=='none')st+='transition:all .25s ease;';if(s.btnPulseRing)st+='overflow:visible;';return st;}

function btnText(c){var t=esc(c.text||'Button');if(c.emojiPrefix)t=esc(c.emojiPrefix)+' '+t;if(c.emojiSuffix)t=t+' '+esc(c.emojiSuffix);if(c.btnCountdown)t+=' <span data-btn-cd="'+(parseInt(c.btnCountdownMin)||15)+'" data-cd-expiry="'+(c.btnCountdownExpiry||'disable')+'" style="font-variant-numeric:tabular-nums"></span>';if(c.btnIcon){var icon='<i class="fas '+esc(c.btnIcon)+'" style="font-size:inherit"></i>';var g='<span style="display:inline-flex;align-items:center;gap:8px">';t=c.btnIconPos==='left'?g+icon+t+'</span>':g+t+icon+'</span>';}return t;}

// Expose helpers for renderer plugins
LPBuilder._pvH = { esc: esc, normVid: normVid, imgFx: imgFx, btnFx: btnFx, btnText: btnText };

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
        + '<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:"'+font+'",system-ui,sans-serif;color:'+txt+';background:'+bg+';line-height:1.7;display:flex;flex-direction:column;min-height:100vh}'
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
        + '@media(max-width:768px){.grid,[style*="grid-template-columns"]{grid-template-columns:1fr!important}}</style></head><body><main style="flex:1">';
    d.sections.forEach(function(sec) {
        var sBg=sec.bg||bg,sPad=sec.padding||'60px 0';
        var bgI=sec.bgImage?'background-image:url(\''+sec.bgImage+'\');background-size:cover;background-position:center;':'';
        html+='<section style="background:'+sBg+';padding:'+sPad+';'+bgI+'"><div class="si">';
        var cols=sec.columns||[];
        if(cols.length>1){var fr=cols.map(function(c){return wFr(c.width);}).join(' ');html+='<div class="grid" style="display:grid;grid-template-columns:'+fr+';gap:24px;align-items:start">';cols.forEach(function(col){html+='<div>';(col.elements||[]).forEach(function(e){html+='<div class="ew">'+rEl(e,p)+'</div>';});html+='</div>';});html+='</div>';}
        else{cols.forEach(function(col){(col.elements||[]).forEach(function(e){html+='<div class="ew">'+rEl(e,p)+'</div>';});});}
        html+='</div></section>';
    });
    html+='</main>';
    /* v3.2 FIX: renderHtml() ohne Arg → ruft getFooterConfig() intern → initialisiert Defaults + normalisiert about/social.
       Vorher: if (fc) renderHtml(fc) → footer fehlte wenn fc=null oder about=[] (Array statt Object) */
    if (window.LPBuilderFooter) { html += LPBuilderFooter.renderHtml(); }
    html+='<script>document.querySelectorAll("[data-btn-cd]").forEach(function(sp){var m=parseInt(sp.dataset.btnCd)||15,ex=sp.dataset.cdExpiry||"disable",k="lp_cd_"+m,xk=k+"_expired";if(sessionStorage.getItem(xk)&&ex!=="restart"){if(ex==="hide"){sp.style.display="none"}else{sp.textContent="";var b=sp.closest("a");if(b){b.style.opacity="0.5";b.style.pointerEvents="none";b.style.animation="none"}}return}var e=parseInt(sessionStorage.getItem(k)||"0");if(!e||e<Date.now()){e=Date.now()+m*60000;sessionStorage.setItem(k,String(e))}(function t(){var r=Math.max(0,e-Date.now());if(r>0){var mm=Math.floor(r/60000),ss=Math.floor(r%60000/1000);sp.textContent="\\u2014 "+String(mm).padStart(2,"0")+":"+String(ss).padStart(2,"0");setTimeout(t,1000)}else{if(ex==="restart"){e=Date.now()+m*60000;sessionStorage.setItem(k,String(e));setTimeout(t,100)}else{sessionStorage.setItem(xk,"1");if(ex==="hide"){sp.style.display="none"}else{sp.textContent="";var b=sp.closest("a");if(b){b.style.opacity="0.5";b.style.pointerEvents="none";b.style.animation="none"}}}}})()});<\/script>';
    html+='<script>document.querySelectorAll("[data-cd-el]").forEach(function(w){var dur=parseInt(w.dataset.cdDur)||900,ea=w.dataset.cdAction||"text",et=w.dataset.cdExptext||"Abgelaufen",ru=w.dataset.cdRedirect||"",eh=w.dataset.cdHtml||"",fd=w.dataset.cdFixed||"",sd=w.dataset.cdDays==="1";var end;if(fd){end=new Date(fd).getTime()}else{var k="gl_pv_"+w.id;var s=sessionStorage.getItem(k);if(!s){s=Date.now()+dur*1000;sessionStorage.setItem(k,s)}end=parseInt(s)}var ds=w.querySelectorAll(".gl-cd-d");function u(){var r=Math.max(0,Math.floor((end-Date.now())/1000));var dd=Math.floor(r/86400),hh,mm,ss;if(sd){hh=Math.floor((r%86400)/3600);mm=Math.floor((r%3600)/60);ss=r%60;if(ds[0])ds[0].textContent=String(dd).padStart(2,"0");if(ds[1])ds[1].textContent=String(hh).padStart(2,"0");if(ds[2])ds[2].textContent=String(mm).padStart(2,"0");if(ds[3])ds[3].textContent=String(ss).padStart(2,"0")}else{hh=Math.floor(r/3600);mm=Math.floor((r%3600)/60);ss=r%60;if(ds[0])ds[0].textContent=String(hh).padStart(2,"0");if(ds[1])ds[1].textContent=String(mm).padStart(2,"0");if(ds[2])ds[2].textContent=String(ss).padStart(2,"0")}if(r<=0){clearInterval(iv);if(ea==="hide")w.style.display="none";else if(ea==="redirect"&&ru)window.location.href=ru;else if(ea==="text")w.innerHTML="<div style=\\"padding:16px;text-align:center;font-weight:700;font-size:18px;opacity:.7\\">"+et+"</div>";else if(ea==="optin"||ea==="html"){try{w.outerHTML=decodeURIComponent(eh)}catch(e){w.innerHTML=et}}}}var iv=setInterval(u,1000);u()});<\/script>';
    html+='<script>function _nv(u){if(!u)return"";var m=u.match(/(?:youtube\\.com\\/watch\\?v=|youtu\\.be\\/|youtube\\.com\\/embed\\/|youtube-nocookie\\.com\\/embed\\/)([a-zA-Z0-9_-]{11})/);if(m)return"https://www.youtube-nocookie.com/embed/"+m[1]+"?rel=0&autoplay=1";m=u.match(/(?:vimeo\\.com\\/|player\\.vimeo\\.com\\/video\\/)(\\d+)/);if(m)return"https://player.vimeo.com/video/"+m[1]+"?autoplay=1";return u;}function glPopupOpen(uid){var o=document.getElementById(uid+"-overlay");if(!o)return;o.classList.add("active");var f=document.getElementById(uid+"-iframe");if(f&&f.dataset.src){f.src=_nv(f.dataset.src);}}function glPopupClose(uid){var o=document.getElementById(uid+"-overlay");if(o)o.classList.remove("active");var f=document.getElementById(uid+"-iframe");if(f)f.src="";}<\/script>';
    html+='<script>document.querySelectorAll("[data-cnt]").forEach(function(el){var t=parseFloat(el.dataset.cnt)||0,s=el.dataset.cntSuffix||"",dur=parseFloat(el.dataset.cntDur)||2,dir=el.dataset.cntDir||"up";var isF=String(t).indexOf(".")>=0,dec=isF?1:0;var start=dir==="down"?t*2:0,end=t;var st=null;function a(ts){if(!st)st=ts;var p=Math.min((ts-st)/(dur*1000),1);p=1-Math.pow(1-p,3);var v=start+(end-start)*p;el.textContent=v.toFixed(dec).replace(/\\B(?=(\\d{3})+(?!\\d))/g,".")+s;if(p<1)requestAnimationFrame(a);}var ob=new IntersectionObserver(function(e){if(e[0].isIntersecting){ob.disconnect();requestAnimationFrame(a);}},{threshold:0.3});ob.observe(el);});<\/script>';
    html+='</body></html>';
    var doc=frame.contentDocument||frame.contentWindow.document;doc.open();doc.write(html);doc.close();
    document.addEventListener('keydown',function ek(e){if(e.key==='Escape'){overlay.style.display='none';document.removeEventListener('keydown',ek);}});
};

function rEl(e,p){
    var t=e.type||'',c=e.content||{},s=e.styles||{},st=css(s);
    switch(t){
    case 'headline':return '<'+(c.tag||'h2')+' style="'+st+'">'+(c.html||esc(c.text||''))+('</'+(c.tag||'h2')+'>');
    case 'text':return '<div style="'+st+'">'+(c.html||esc(c.text||''))+'</div>';
    case 'image':var src=c.src||c.url||'';if(!src)return '';var mw=s.maxWidth||'100%',ih=s.height||'',fit=s.objectFit||'cover',align=s.textAlign||'center';var jc=align==='left'?'flex-start':align==='right'?'flex-end':'center';var ist='max-width:'+mw+';width:100%;display:block;border-radius:'+(c.borderRadius||'8px');if(ih&&ih!=='auto')ist+=';height:'+ih+';object-fit:'+fit;ist+=';'+imgFx(c,s);var hv=(s.hoverEffect&&s.hoverEffect!=='none')?' data-hover="'+s.hoverEffect+'"':'';var imgTag='<img src="'+esc(src)+'" alt="'+esc(c.alt||'')+'" style="'+ist+'"'+hv+'>';if(c.linkUrl)imgTag='<a href="'+esc(c.linkUrl)+'" target="'+(c.linkTarget||'_self')+'">'+imgTag+'</a>';return '<div style="display:flex;justify-content:'+jc+'">'+imgTag+'</div>';
    case 'button':var bBg=s.bgColor||p,bAlign=s.textAlign||'center';var bW=s.btnWidth==='100%'?'display:block;width:100%':'display:inline-block';var bOut=(bBg==='transparent')?';border:2px solid '+(s.color||p):'';var bFxSt=btnFx(s);var bAt='';if(s.btnHover&&s.btnHover!=='none')bAt+=' data-btn-hover="'+s.btnHover+'"';if(s.btnPulseRing)bAt+=' data-btn-pulse="1"';var bTxt=btnText(c);var badge=c.badgeText?'<span style="position:absolute;top:-10px;right:-10px;background:#ef4444;color:#fff;font-size:11px;font-weight:700;padding:3px 8px;border-radius:20px;white-space:nowrap;box-shadow:0 2px 8px rgba(239,68,68,.4);animation:lp-btn-pulse 2s infinite">'+esc(c.badgeText)+'</span>':'';var sub=c.subtext?'<div style="font-size:13px;color:#94a3b8;margin-top:6px;text-align:'+bAlign+'">'+esc(c.subtext)+'</div>':'';return '<div style="text-align:'+bAlign+'"><a href="'+esc(c.url||'#')+'" style="'+bW+';background:'+bBg+';color:'+(s.color||'#fff')+';padding:'+(s.padding||'14px 32px')+';border-radius:'+(s.borderRadius||'12px')+';font-size:'+(s.fontSize||'18px')+';font-weight:700;text-decoration:none;text-align:center;position:relative'+bOut+';'+bFxSt+'"'+bAt+'>'+bTxt+badge+'</a>'+sub+'</div>';
    case 'video':var vu=c.embedUrl||'';return vu?'<div style="position:relative;padding-bottom:56.25%;height:0;border-radius:12px;overflow:hidden"><iframe src="'+esc(vu)+'" style="position:absolute;inset:0;width:100%;height:100%" frameborder="0" referrerpolicy="strict-origin-when-cross-origin" allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture" allowfullscreen></iframe></div>':'';
    case 'divider':return '<hr style="border:none;border-top:'+(s.thickness||'1')+'px solid '+(s.color||'#e2e8f0')+';margin:'+(s.margin||'24px 0')+'">';
    case 'spacer':return '<div style="height:'+(c.height||'40px')+'"></div>';
    case 'list':if(window.__lpListV2Render)return window.__lpListV2Render(c,s,p);return '<ul style="list-style:none;padding:0">'+(c.items||[]).map(function(i){var tx=typeof i==='string'?i:(i.text||'');return '<li style="display:flex;gap:10px;margin-bottom:10px"><span style="color:'+p+';font-weight:700">'+(c.icon||'\u2713')+'</span><span>'+esc(tx)+'</span></li>';}).join('')+'</ul>';
    case 'testimonial':var tstars='';for(var ti=0;ti<(c.rating||5);ti++)tstars+='\u2605';return '<div style="background:#f8fafc;border-radius:16px;padding:28px;'+st+'"><div style="color:#f59e0b;margin-bottom:10px;font-size:18px">'+tstars+'</div><p style="font-style:italic;margin-bottom:14px">"'+esc(c.quote||c.text||'')+'"</p><div style="font-weight:700">'+esc(c.author||'')+'</div></div>';
    case 'faq':if(window.__lpFaqV2Render)return window.__lpFaqV2Render(c,p);return (c.items||[]).map(function(f){return '<details style="background:#f8fafc;border-radius:12px;padding:18px;margin-bottom:10px"><summary style="font-weight:700">'+esc(f.question||f.q||'')+'</summary><p style="margin-top:12px;opacity:.75">'+esc(f.answer||f.a||'')+'</p></details>';}).join('');
    case 'countdown':if(window.__lpCountdownRender)return window.__lpCountdownRender(c,p);return '<div style="padding:16px;background:#f8fafc;border-radius:8px;text-align:center;color:#9ca3af">[countdown]</div>';
    case 'price_box':if(window.__lpPriceBoxRender)return window.__lpPriceBoxRender(c,p);return '<div style="background:#fff;border:2px solid #e2e8f0;border-radius:20px;padding:36px;text-align:center"><h3>'+esc(c.title||'')+'</h3><div style="font-size:42px;font-weight:800;color:'+p+';margin:12px 0">'+esc(c.price||'')+'</div><ul style="list-style:none;padding:0;margin:20px 0">'+(c.features||[]).map(function(f){return '<li style="padding:8px 0;border-bottom:1px solid #f3f4f6">\u2713 '+esc(typeof f==='string'?f:(f.text||''))+'</li>';}).join('')+'</ul><a href="'+esc(c.buttonUrl||'#')+'" style="display:inline-block;background:'+p+';color:#fff;padding:14px 32px;border-radius:12px;font-weight:700;text-decoration:none">'+esc(c.buttonText||c.button_text||'Kaufen')+'</a></div>';
    case 'icon':if(window.__lpIconRender)return window.__lpIconRender(c,s,p);return '<div style="text-align:center;font-size:48px">'+(c.icon||'\u2b50')+'</div>';
    case 'html':return c.html||'';
    case 'popup_button':if(window.__lpPopupBtnRender)return window.__lpPopupBtnRender(c,s,p);return '<div style="text-align:center"><span style="background:'+p+';color:#fff;padding:14px 32px;border-radius:12px;font-weight:700;cursor:pointer">'+esc(c.text||'Button')+'</span></div>';
    case 'trust_badges':if(window.__lpTrustBadgesRender)return window.__lpTrustBadgesRender(c);return '<div style="text-align:center;color:#9ca3af">[trust badges]</div>';
    /* v3.1: email_optin inline — kein externes Render-Global nötig */
    case 'email_optin':
        return '<div style="background:#f8fafc;border-radius:16px;padding:24px;text-align:center">'
            +'<div style="font-size:20px;font-weight:700;margin-bottom:4px">'+esc(c.headline||'Jetzt eintragen!')+'</div>'
            +'<div style="font-size:14px;color:#64748b;margin-bottom:16px">'+esc(c.subline||'')+'</div>'
            +(c.name_field?'<input type="text" placeholder="Dein Name" style="width:100%;max-width:340px;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:8px;font-size:14px;display:block;margin-left:auto;margin-right:auto">':'')
            +'<div style="display:flex;gap:8px;max-width:400px;margin:0 auto">'
            +'<input type="email" placeholder="'+esc(c.placeholder||'Deine E-Mail')+'" style="flex:1;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px">'
            +'<span style="background:'+(c.btn_color||'#8b5cf6')+';color:#fff;padding:10px 20px;border-radius:8px;font-weight:600;font-size:14px;white-space:nowrap;cursor:pointer">'+esc(c.btn_text||'Absenden')+'</span>'
            +'</div></div>';
    /* v3.1: star_rating inline — kein __lpStarRatingRender global nötig */
    case 'star_rating':
        var _sRating=parseFloat(c.rating)||4.9;
        var _sFull=Math.floor(_sRating),_sHalf=(_sRating%1>=0.5)?1:0;
        var _sStars='\u2605'.repeat(_sFull)+(_sHalf?'\u00bd':'')+'\u2606'.repeat(5-_sFull-_sHalf);
        var _sCount=parseInt(c.count)||0;
        return '<div style="text-align:center;padding:16px">'
            +'<div style="font-size:28px;color:#f59e0b;letter-spacing:4px">'+_sStars+'</div>'
            +(_sCount||c.label?'<div style="font-size:15px;color:#475569;margin-top:4px;font-weight:600">'+_sRating.toFixed(1)+'/5'
                +(_sCount?' \u2014 '+_sCount.toLocaleString('de-DE')+(c.label?' '+esc(c.label):''):'')
                +'</div>':'')
            +'</div>';
    case 'counter':if(window.__lpCounterRender)return window.__lpCounterRender(c);return '<div style="text-align:center;color:#9ca3af">[counter]</div>';
    default:return '<div style="padding:16px;background:#f8fafc;border-radius:8px;text-align:center;color:#9ca3af;font-size:13px">['+t+']</div>';
    }
}
})();
