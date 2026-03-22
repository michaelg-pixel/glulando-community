/**
 * glulando — Bubble Footer Links v1.0
 * Zeigt Footer-Links (links) + Social-Icons (rechts) auf Hoehe der Input-Bar.
 * Daten aus /bubble/config (footer_links + social_links aus Branding).
 * Desktop: Links + Icons neben Input. Mobile: Kompakt unter Input.
 * 20260322-v001
 */
(function(){
if(typeof BubbleAgent==='undefined')return;

var SOCIAL_ICONS={
    instagram:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="16" height="16"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="5"/><circle cx="17.5" cy="6.5" r="1.5" fill="currentColor" stroke="none"/></svg>',
    youtube:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="16" height="16"><rect x="2" y="4" width="20" height="16" rx="4"/><polygon points="10,8 16,12 10,16" fill="currentColor" stroke="none"/></svg>',
    tiktok:'<svg viewBox="0 0 24 24" fill="currentColor" width="16" height="16"><path d="M16.6 5.82A4.28 4.28 0 0115 2h-3v14a3 3 0 11-2.12-2.87V10a6.13 6.13 0 00-1.88.3A6 6 0 1015 16V9.34A7.26 7.26 0 0019 10V7a4.36 4.36 0 01-2.4-1.18z"/></svg>',
    facebook:'<svg viewBox="0 0 24 24" fill="currentColor" width="16" height="16"><path d="M18 2h-3a5 5 0 00-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 011-1h3z"/></svg>',
    linkedin:'<svg viewBox="0 0 24 24" fill="currentColor" width="16" height="16"><path d="M16 8a6 6 0 016 6v7h-4v-7a2 2 0 00-4 0v7h-4v-7a6 6 0 016-6zM2 9h4v12H2zM4 6a2 2 0 100-4 2 2 0 000 4z"/></svg>',
    twitter:'<svg viewBox="0 0 24 24" fill="currentColor" width="16" height="16"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
    website:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="16" height="16"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10A15.3 15.3 0 0112 2z"/></svg>'
};

// loadCoach patchen: footer_links + social_links mitlesen
var _origLC2=BubbleAgent.loadCoach.bind(BubbleAgent);
BubbleAgent.loadCoach=async function(){
    await _origLC2();
    try{
        var r=await API.get('/bubble/config');
        if(r){
            if(r.footer_links)this.coach.footerLinks=r.footer_links;
            if(r.social_links)this.coach.socialLinks=r.social_links;
        }
    }catch(_){}
};

// renderHome patchen: Footer einfuegen
var _origRH2=BubbleAgent.renderHome.bind(BubbleAgent);
BubbleAgent.renderHome=async function(){
    await _origRH2();
    injectBubbleFooter();
};

function injectBubbleFooter(){
    if(document.getElementById('ba-footer-bar'))return;
    var fl=BubbleAgent.coach.footerLinks||[];
    var sl=BubbleAgent.coach.socialLinks||{};
    // Filtern: nur nicht-leere Social-Links
    var socialEntries=Object.entries(sl).filter(function(e){return e[1]&&e[1].trim()});
    if(!fl.length&&!socialEntries.length)return;

    var inputWrap=document.querySelector('.ba-input-wrap');
    if(!inputWrap)return;

    var bar=document.createElement('div');
    bar.id='ba-footer-bar';
    bar.style.cssText='display:flex;justify-content:space-between;align-items:center;padding:0 16px 8px;max-width:460px;width:100%;margin:0 auto;gap:8px;';

    // Links (Footer-Links)
    var left='<div class="ba-footer-links" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">';
    fl.forEach(function(l){
        if(l.label&&l.url){
            left+='<a href="'+H.esc(l.url)+'" target="_blank" rel="noopener" style="color:rgba(200,215,255,0.35);font-size:11px;text-decoration:none;transition:color .2s;white-space:nowrap;" onmouseover="this.style.color=\'rgba(200,215,255,0.7)\'" onmouseout="this.style.color=\'rgba(200,215,255,0.35)\'">'+H.esc(l.label)+'</a>';
        }
    });
    left+='</div>';

    // Rechts (Social Icons)
    var right='<div class="ba-footer-social" style="display:flex;gap:6px;align-items:center;">';
    socialEntries.forEach(function(e){
        var key=e[0],url=e[1];
        var svg=SOCIAL_ICONS[key]||SOCIAL_ICONS.website;
        right+='<a href="'+H.esc(url)+'" target="_blank" rel="noopener" title="'+H.esc(key)+'" style="color:rgba(200,215,255,0.3);transition:color .2s;display:flex;align-items:center;" onmouseover="this.style.color=\'rgba(200,215,255,0.7)\'" onmouseout="this.style.color=\'rgba(200,215,255,0.3)\'">'+svg+'</a>';
    });
    right+='</div>';

    bar.innerHTML=left+right;

    // Einfuegen: direkt nach der Input-Wrap (am unteren Rand)
    inputWrap.insertAdjacentElement('afterend',bar);

    // Mobile CSS injizieren
    if(!document.getElementById('ba-footer-css')){
        var s=document.createElement('style');
        s.id='ba-footer-css';
        s.textContent='@media(max-width:768px){#ba-footer-bar{padding:0 12px 6px!important;gap:4px!important}#ba-footer-bar .ba-footer-links a{font-size:10px!important}#ba-footer-bar .ba-footer-social a svg{width:14px!important;height:14px!important}}@media(max-width:380px){#ba-footer-bar .ba-footer-links{gap:6px!important}#ba-footer-bar .ba-footer-social{gap:4px!important}}body:not(.dark) #ba-footer-bar a{color:rgba(30,41,59,0.35)!important}body:not(.dark) #ba-footer-bar a:hover{color:rgba(30,41,59,0.7)!important}';
        document.head.appendChild(s);
    }
}

})();
