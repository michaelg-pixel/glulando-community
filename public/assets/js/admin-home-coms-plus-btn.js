/**
 * glulando — Admin Home Communities Plus Button v11 (Desktop-only + Sync)
 * v11 01.06.2026:
 *  - Buy-Link-Param von ?tenant= auf ?custom= umgestellt. DS24 reicht NUR
 *    den Wert des Parameters `custom` an die Danke-Seite durch (Platzhalter
 *    [CUSTOM]). DS24-Thank-You-URL daher:
 *    https://glulando.de/danke/slots/3?tenant=[CUSTOM]
 *    Die Danke-Seite liest weiterhin ?tenant= (von [CUSTOM] befuellt).
 * v10 01.06.2026:
 *  - DS24-Produkt-IDs aktualisiert: +3 -> 696630, +5 -> 696631.
 *    Synchron mit platform_settings.lite_addon_community_slots_map.
 * v9 01.06.2026:
 *  - Buy-Links haengen Tenant-Subdomain an (aus location.hostname). Damit
 *    weiss die DS24-Danke-Seite, aus welcher Community gekauft wurde, und
 *    leitet den Admin zurueck in SEIN Dashboard + zeigt seine Footer-Links.
 * v8 22.05.2026:
 *  - Upsell-Headline zeigt echte Gesamtnutzung inkl. Basis-Community
 *    (Lifetime = 1 inkl.): usedTotal = used+1, totalSlots = purchased+1.
 *  - Support-Mail auf kontakt@glulando.de.
 * v7 22.05.2026:
 *  - +3-Link auf DS24-Produkt-ID korrigiert.
 * v6 22.05.2026:
 *  - Upsell-Packs auf +3 / +5 reduziert (+10 entfernt).
 *  - IDs decken sich nun mit platform_settings.lite_addon_community_slots_map.
 * v5 18.05.2026:
 *  - injectPlusBtn() skippt jetzt bei innerWidth <= 768. Damit ist auf
 *    Mobile NUR noch der .ahc-mob-add Button (aus admin-home-community-
 *    mobile.js) sichtbar. Vorher: 2 Plus-Buttons nebeneinander im Header.
 *  - Bei Resize von Mobile -> Desktop wird beim naechsten MutationObserver-
 *    Tick injiziert. Bei Desktop -> Mobile wird der vorhandene Button NICHT
 *    automatisch entfernt (Edge-Case, irrelevant da User selten resized).
 * v4: Statt bridge.openCreate() (simples Modal) -> __ahcOpenCreate() (volles
 *     3-Step-Modal mit Niche, Visibility, Payment, Branding).
 * v3: SuperAdmin-Skip + DS24-Direct-Pack-Links.
 * v2: Quota-Check vor Modal-Open.
 */
(function(){
'use strict';

/* DS24-Produkt-IDs aus platform_settings.lite_addon_community_slots_map */
var DS24_PACKS = [
    { slots: 3, productId: '696630', popular: false },
    { slots: 5, productId: '696631', popular: true  }
];
var DS24_BASE = 'https://www.digistore24.com/product/';

/* v9: aktuelle Tenant-Subdomain aus dem Host ableiten (z.B.
   "meinecommunity.glulando.de" -> "meinecommunity"). Plattform-Hosts
   (app/community/www/glulando.de) liefern keinen gueltigen Tenant. */
function currentTenant(){
    var h = (location.hostname || '').toLowerCase();
    var m = h.match(/^([a-z0-9][a-z0-9\-]*)\.glulando\.de$/);
    if(!m) return '';
    var sub = m[1];
    if(['app','community','www'].indexOf(sub) !== -1) return '';
    return sub;
}

/* v11: DS24 reicht ausschliesslich den Parameter `custom` an die Danke-Seite
   durch (via Platzhalter [CUSTOM]). Daher heisst der Buy-Link-Param `custom`,
   nicht `tenant`. Auf der Danke-Seite wird [CUSTOM] dann in ?tenant= gemappt. */
function packUrl(productId){
    var url = DS24_BASE + productId;
    var t = currentTenant();
    if(t) url += '?custom=' + encodeURIComponent(t);
    return url;
}

function openFullCreate(){
    if(typeof window.__ahcOpenCreate !== 'function'){
        if(typeof Toast !== 'undefined') Toast.error('Community-Erstellung nicht verf\u00fcgbar');
        return;
    }
    window.__ahcOpenCreate(function(){
        try { window.glAddonBanner && window.glAddonBanner.fetchQuota && window.glAddonBanner.fetchQuota(); } catch(_){}
        var tries = 0;
        var reload = function(){
            if(typeof window.__ahcReload === 'function'){ window.__ahcReload(); return; }
            if(++tries < 5) setTimeout(reload, 300);
        };
        reload();
    });
}

function injectPlusBtn(){
    if(location.pathname !== '/admin/home') return;
    /* v5: Mobile-Skip — Mobile hat eigenen ahc-mob-add Button */
    if(window.innerWidth <= 768) return;
    var header = document.querySelector('#ask-coms .ask-bh');
    if(!header || header.querySelector('.ahc-desk-add')) return;

    var btn = document.createElement('button');
    btn.className = 'ahc-desk-add';
    btn.title = 'Neue Community erstellen';
    btn.innerHTML = '+';
    btn.style.cssText = [
        'width:26px;height:26px;border-radius:50%;border:none',
        'background:#6366f1;color:#fff;font-size:16px;font-weight:700',
        'cursor:pointer;display:flex;align-items:center;justify-content:center',
        'transition:transform .15s,opacity .15s;line-height:1;flex-shrink:0',
        '-webkit-tap-highlight-color:transparent'
    ].join(';');

    btn.addEventListener('mouseenter', function(){ btn.style.transform='scale(1.12)'; });
    btn.addEventListener('mouseleave', function(){ btn.style.transform='scale(1)'; });
    btn.addEventListener('mousedown', function(){ btn.style.opacity='.8'; });
    btn.addEventListener('mouseup', function(){ btn.style.opacity='1'; });

    btn.addEventListener('click', async function(e){
        e.stopPropagation();

        var bridge = window.glAddonBanner;
        var quota = bridge && bridge.getQuota && bridge.getQuota();
        if (!quota && bridge && bridge.fetchQuota) {
            try { quota = await bridge.fetchQuota(); } catch(_){}
        }

        /* SuperAdmin / unlimited */
        if (quota && quota.unlimited === true) {
            openFullCreate();
            return;
        }

        /* Wenn Quota gar nicht ermittelbar (z.B. Endpoint-Fehler): trotzdem oeffnen.
           Backend wird ggf. mit 402 abweisen. Besser als komplett blockieren. */
        if (!quota) {
            openFullCreate();
            return;
        }

        var available = parseInt(quota.available || 0);
        if (available > 0) {
            openFullCreate();
        } else {
            showUpsellHint(quota);
        }
    });

    header.appendChild(btn);
}

function showUpsellHint(quota){
    if (document.getElementById('gl-upsell-hint-modal')) return;

    /* +1 = Basis-Community (im Lifetime-Deal inklusive). Die Quota zaehlt nur
       Zusatz-Slots; die Hauptcommunity wird hier mitgerechnet, damit die echte
       Gesamtnutzung erscheint (z.B. "1 von 1"). */
    var usedTotal  = parseInt(quota && quota.used || 0) + 1;
    var totalSlots = parseInt(quota && quota.purchased || 0) + 1;
    if (totalSlots < usedTotal) totalSlots = usedTotal;

    var packsHtml = DS24_PACKS.map(function(p){
        var url = packUrl(p.productId);
        var badge = p.popular
            ? '<span style="position:absolute;top:-8px;right:10px;background:#ef4444;color:#fff;font-size:9px;font-weight:700;padding:3px 7px;border-radius:8px;letter-spacing:.3px">BELIEBT</span>'
            : '';
        return ''
            + '<a href="'+url+'" target="_blank" rel="noopener" class="gl-pack" '
            +    'style="position:relative;display:flex;align-items:center;justify-content:space-between;'
            +           'padding:14px 16px;border-radius:12px;border:'+(p.popular?'2px solid #ef4444':'1px solid var(--border,#e2e8f0)')+';'
            +           'background:'+(p.popular?'#fef2f208':'var(--bg-card,#fff)')+';'
            +           'text-decoration:none;color:inherit;transition:transform .15s,box-shadow .15s;'
            +           '-webkit-tap-highlight-color:transparent">'
            +   badge
            +   '<div>'
            +     '<div style="font-weight:700;font-size:15px;color:var(--text,#1e293b)">+' + p.slots + ' Communities</div>'
            +     '<div style="font-size:11px;color:var(--text-muted);margin-top:2px">via Digistore24 \u2197</div>'
            +   '</div>'
            +   '<span style="background:#1E40AF;color:#fff;font-size:12px;font-weight:600;padding:8px 14px;border-radius:8px">Kaufen \u2192</span>'
            + '</a>';
    }).join('');

    var modal = document.createElement('div');
    modal.id = 'gl-upsell-hint-modal';
    modal.className = 'modal-overlay';
    modal.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,.5);z-index:10001;display:flex;align-items:center;justify-content:center;padding:16px;overflow-y:auto';
    modal.innerHTML = ''
        + '<div class="modal" style="max-width:440px;width:100%;background:var(--bg-card,#fff);border-radius:14px;max-height:92vh;overflow-y:auto;">'
        +   '<div class="modal-header" style="display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--border,#e5e7eb)">'
        +     '<h3 style="margin:0;font-size:15px;font-weight:700">\u{1F512} Keine freien Slots</h3>'
        +     '<button class="btn btn-ghost btn-sm" id="glu-close" style="background:none;border:none;font-size:20px;cursor:pointer;color:#64748b;padding:0 4px">\u2715</button>'
        +   '</div>'
        +   '<div class="modal-body" style="padding:16px 18px">'
        +     '<div style="text-align:center;padding:6px 0 14px">'
        +       '<div style="font-size:14px;color:var(--text-muted);line-height:1.55">Du nutzt aktuell <strong>' + usedTotal + '</strong> von <strong>' + totalSlots + '</strong> Slots.<br>W\u00e4hle ein Paket f\u00fcr weitere Communities:</div>'
        +     '</div>'
        +     '<div style="display:flex;flex-direction:column;gap:10px">' + packsHtml + '</div>'
        +     '<div style="margin-top:14px;font-size:11px;color:var(--text-muted);text-align:center;line-height:1.5">Mehr Slots ben\u00f6tigt? <a href="mailto:kontakt@glulando.de" style="color:#1E40AF">Direkt anfragen \u2197</a></div>'
        +   '</div>'
        + '</div>';
    document.body.appendChild(modal);

    var close = function(){ try { document.body.removeChild(modal); } catch(_){} };
    document.getElementById('glu-close').addEventListener('click', close);
    modal.addEventListener('click', function(e){ if(e.target===modal) close(); });

    modal.querySelectorAll('.gl-pack').forEach(function(el){
        el.addEventListener('mouseenter', function(){ el.style.transform='translateY(-1px)'; el.style.boxShadow='0 4px 12px rgba(0,0,0,.08)'; });
        el.addEventListener('mouseleave', function(){ el.style.transform=''; el.style.boxShadow=''; });
    });
}

new MutationObserver(function(){
    if(location.pathname === '/admin/home') injectPlusBtn();
}).observe(document.body, {childList:true, subtree:true});

var _lp = '';
setInterval(function(){
    if(location.pathname !== _lp){
        _lp = location.pathname;
        if(_lp === '/admin/home') setTimeout(injectPlusBtn, 400);
    }
}, 300);

setTimeout(injectPlusBtn, 700);

})();
