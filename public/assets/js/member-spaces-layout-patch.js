/**
 * member-spaces-layout-patch.js v1.2
 * Versteckt alte Sidebar auf Space-Seiten
 * Wandelt Hamburger-Menu in Home-Button um
 */
(function(){
if(typeof Router==='undefined') return;

var homeSvg='<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>';
var menuSvg=null;

function isSpacePage(){
    return /^\/spaces(\/\d+)?$/.test(location.pathname);
}

function hideChrome(){
    var sb=document.querySelector('.sidebar');if(sb)sb.style.display='none';
    var bd=document.getElementById('sidebar-backdrop');if(bd)bd.style.display='none';
    var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='none';

    /* Hamburger → Home-Button */
    var btn=document.getElementById('menu-toggle');
    if(btn && !btn.dataset.spHome){
        menuSvg=menuSvg||btn.innerHTML;
        btn.innerHTML=homeSvg;
        btn.dataset.spHome='1';
        btn.onclick=function(e){
            e.preventDefault();e.stopPropagation();
            Router.navigate('/dashboard');
        };
    }
}

function showChrome(){
    var sb=document.querySelector('.sidebar');if(sb)sb.style.display='';
    var fw=document.getElementById('ba-feature-wrap');if(fw)fw.style.display='';

    /* Home-Button → Hamburger zurueck */
    var btn=document.getElementById('menu-toggle');
    if(btn && btn.dataset.spHome){
        if(menuSvg) btn.innerHTML=menuSvg;
        delete btn.dataset.spHome;
        btn.onclick=null;
    }
}

var wasSpace=false;
setInterval(function(){
    var on=isSpacePage();
    if(on) hideChrome();
    if(!on&&wasSpace) showChrome();
    wasSpace=on;
},300);
})();
