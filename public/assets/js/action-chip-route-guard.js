/**
 * glulando — Action Chip Route Guard v1.1
 * v1.1: FIX — Chips mit action!='navigate' (z.B. 'followup', der Default aus
 *       admin-home-actions-multi-patch buildChips) wurden von KEINEM Handler
 *       behandelt: Guard griff nur bei 'navigate', fix-patch nur bei
 *       .ah-action-chip (nicht .ba-action-chip). Klick = tote Taste.
 *       Jetzt: Nicht-navigate-Chips -> Label/Target als Chat-Nachricht senden.
 * v1.0: Fängt Klicks auf ah-action-chip / ba-action-chip ab und mappt
 *       ungültige KI-Pfade auf echte Routen via Keyword-Matching.
 *
 * z.B. "/admin/neuen-kurs-planen" → enthält "kurs" → /admin/courses
 */
(function(){

var ROUTE_MAP = [
    {kw:['kurs','course','videokurs'], to:'/admin/courses'},
    {kw:['webinar'], to:'/admin/webinars'},
    {kw:['vsl','video-sales'], to:'/admin/vsls'},
    {kw:['funnel','trichter'], to:'/admin/funnels'},
    {kw:['landing','seite','page'], to:'/admin/landing-pages'},
    {kw:['member','mitglied','nutzer','kunde'], to:'/admin/members'},
    {kw:['analytics','statistik','auswert','zahlen','kpi'], to:'/admin/analytics'},
    {kw:['credit','guthaben'], to:'/admin/credits'},
    {kw:['brand','design','logo','farb'], to:'/admin/branding'},
    {kw:['setting','einstellung','konfigur'], to:'/admin/settings'},
    {kw:['support','ticket','hilfe'], to:'/admin/support'},
    {kw:['push','benachrichtig','notification'], to:'/admin/push'},
    {kw:['rag','wissen','knowledge'], to:'/admin/rag'},
    {kw:['integrat','api','schnittstell'], to:'/admin/integrations'},
    {kw:['referral','affiliate','partner','empfehl'], to:'/admin/referral'},
    {kw:['gamif','badge','belohn','punkt'], to:'/admin/gamification'},
    {kw:['telefon','anruf','call','phone'], to:'/admin/telephony'},
    {kw:['space','grupp','channel'], to:'/admin/spaces'},
    {kw:['booking','termin','buchung'], to:'/admin/booking'},
    {kw:['content','redaktion','kalender'], to:'/admin/content'},
    {kw:['quiz'], to:'/admin/quizzes'},
    {kw:['coaching','coach'], to:'/admin/coaching'},
    {kw:['community','feed','beitrag','post'], to:'/feed'},
    {kw:['dashboard','start','home'], to:'/admin'},
    {kw:['behavioral','verhalten','ki-verhalten'], to:'/admin/behavioral'},
    {kw:['email','mail','autorespond'], to:'/admin/email-settings'},
    {kw:['produkt','product','shop','katalog'], to:'/admin/products'},
    {kw:['bubble','ki-bubble','chat-einstellung'], to:'/admin/bubble-settings'},
];

/* Gültige Routen als Set */
var VALID = {};
ROUTE_MAP.forEach(function(r){ VALID[r.to] = true; });

function resolveRoute(target){
    if(!target) return null;
    /* Bereits gültig? */
    if(VALID[target]) return target;
    /* Keyword-Matching im Pfad */
    var low = target.toLowerCase().replace(/[^a-z0-9\-\/]/g, '');
    for(var i=0; i<ROUTE_MAP.length; i++){
        var r = ROUTE_MAP[i];
        for(var j=0; j<r.kw.length; j++){
            if(low.indexOf(r.kw[j]) !== -1) return r.to;
        }
    }
    return null;
}

/* Chat-Nachricht ins Home-Input schreiben + senden */
function sendAsMessage(text){
    if(!text) return;
    var inp = document.getElementById('ah-input') || document.getElementById('ba-home-input');
    if(inp){ inp.value = text; inp.dispatchEvent(new Event('input', {bubbles:true})); }
    var send = document.getElementById('ah-send') || document.getElementById('ba-home-send');
    if(send){ send.click(); return; }
    /* Fallback: Enter simulieren */
    if(inp) inp.dispatchEvent(new KeyboardEvent('keydown', {key:'Enter', bubbles:true}));
}

/* Capture-Phase Click-Handler — läuft VOR dem bestehenden in fix-patch */
document.addEventListener('click', function(e){
    var chip = e.target.closest('.ah-action-chip,.ba-action-chip');
    if(!chip) return;
    var action = chip.dataset.action;
    var target = chip.dataset.target;

    if(action === 'navigate' && target){
        var resolved = resolveRoute(target);
        if(resolved){
            e.stopImmediatePropagation();
            e.preventDefault();
            Router.navigate(resolved);
        } else {
            /* Unbekannter Pfad → als Chat-Nachricht senden statt 404 */
            e.stopImmediatePropagation();
            e.preventDefault();
            sendAsMessage(chip.textContent?.trim() || target);
        }
        return;
    }

    /* v1.1: Alle Nicht-navigate-Chips (followup, leer, custom) -> Chat-Nachricht.
       Vorher fiel dieser Fall durch alle Handler -> Button ohne Wirkung. */
    e.stopImmediatePropagation();
    e.preventDefault();
    sendAsMessage(target || chip.textContent?.trim());
}, true); /* capture: true — läuft vor bubble-Handlern */

window._resolveActionRoute = resolveRoute;
})();
