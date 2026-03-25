/**
 * member-spaces-layout-patch.js v1.0
 * Versteckt alte Sidebar/Topbar auf Space-Seiten (wie Dashboard)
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
}

var wasSpace=false;
setInterval(function(){
    var on=isSpacePage();
    if(on) hideChrome();
    if(!on&&wasSpace) showChrome();
    wasSpace=on;
},300);
})();
