/**
 * member-spaces-layout-patch.js v1.1
 * Versteckt alte Sidebar/Topbar auf Space-Seiten (wie Dashboard)
 * + Injiziert Home-Button oben links
 */
(function(){
if(typeof Router==='undefined') return;

function isSpacePage(){
    return /^\/spaces(\/\d+)?$/.test(location.pathname);
}

function hideChrome(){
    var sb=document.querySelector('.sidebar');if(sb)sb.style.display='none';
    var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='none';
    var bt=document.querySelector('.bubble-toggle');if(bt)bt.style.display='none';
}

function showChrome(){
    var sb=document.querySelector('.sidebar');if(sb)sb.style.display='';
    var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='';
    var bt=document.querySelector('.bubble-toggle');if(bt)bt.style.display='';
    removeHomeBar();
}

function removeHomeBar(){
    var bar=document.getElementById('sp-home-bar');
    if(bar) bar.remove();
}

function injectHomeBar(){
    if(document.getElementById('sp-home-bar')) return;
    var content=document.getElementById('content')||document.querySelector('.main-content')||document.querySelector('[data-page]');
    if(!content) return;
    var bar=document.createElement('div');
    bar.id='sp-home-bar';
    bar.style.cssText='display:flex;align-items:center;gap:8px;padding:10px 12px;cursor:pointer;';
    bar.innerHTML='<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg><span style="font-size:15px;font-weight:600;">Home</span>';
    bar.addEventListener('click',function(e){
        e.preventDefault();
        Router.navigate('/dashboard');
    });
    content.insertBefore(bar,content.firstChild);
}

var wasSpace=false;
setInterval(function(){
    var on=isSpacePage();
    if(on){
        hideChrome();
        injectHomeBar();
    }
    if(!on&&wasSpace) showChrome();
    wasSpace=on;
},300);
})();
