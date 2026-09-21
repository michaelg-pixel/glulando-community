/**
 * glulando — Booking Public Legal v1.1
 * Footer (Impressum / Datenschutz / AGB) + DSGVO-Checkbox vor dem Absenden
 * Zusatz: /termin/:slug wird auf /booking/:slug gemappt (Query-Parameter bleiben erhalten)
 * v1.1: Meta-Pixel pro Terminseite, laedt nur nach Cookie-Zustimmung (Abschnitt 8)
 */
(function(){
if(window.__glBkLegal) return;
window.__glBkLegal = true;

var LEGAL = {
    impressum:   '/legal/impressum',
    datenschutz: '/legal/datenschutz',
    agb:         '/legal/agb'
};

/* ═══ 1. /termin/:slug → /booking/:slug ═══ */
var tm = location.pathname.match(/^\/termin\/([A-Za-z0-9_-]+)\/?$/);
if(tm){ try { history.replaceState(null, '', '/booking/' + tm[1] + location.search); } catch(e){} }

function isBookingPage(){
    return /^\/booking\/[A-Za-z0-9_-]+\/?$/.test(location.pathname);
}

/* Fallback: falls der Boot-Guard bereits auf /login umgeleitet hat */
if(tm){
    var tries = 0;
    var fb = setInterval(function(){
        if(++tries > 24 || isBookingPage()){ clearInterval(fb); return; }
        if(location.pathname === '/login' && typeof Router !== 'undefined'){
            clearInterval(fb);
            Router.navigate('/booking/' + tm[1], true);
        }
    }, 250);
}

/* ═══ 2. Footer ═══ */
function injectFooter(wrap){
    var parent = wrap.parentElement;
    if(!parent || parent.querySelector('#gl-bk-footer')) return;
    // Doppelung vermeiden, falls Slot-Legal-URLs bereits einen Footer erzeugt haben
    if(/Impressum/i.test(parent.textContent || '') && parent.querySelector('a[href*="impressum"]')) return;

    var f = document.createElement('div');
    f.id = 'gl-bk-footer';
    f.style.cssText = 'margin:20px auto 8px;padding:14px 12px;text-align:center;font-size:12px;line-height:1.7;color:var(--text-muted,#94a3b8);border-top:1px solid var(--border,#e2e8f0);max-width:800px';
    f.innerHTML =
        '<div style="display:flex;flex-wrap:wrap;gap:6px 16px;justify-content:center">' +
            '<a href="' + LEGAL.impressum + '" target="_blank" rel="noopener" class="gl-bk-fl">Impressum</a>' +
            '<a href="' + LEGAL.datenschutz + '" target="_blank" rel="noopener" class="gl-bk-fl">Datenschutz</a>' +
            '<a href="' + LEGAL.agb + '" target="_blank" rel="noopener" class="gl-bk-fl">AGB</a>' +
        '</div>';
    parent.appendChild(f);
}

/* ═══ 3. DSGVO-Checkbox ═══ */
function injectConsent(){
    var btn = document.getElementById('bk-submit');
    if(!btn || document.getElementById('gl-bk-consent')) return;

    var box = document.createElement('label');
    box.id = 'gl-bk-consent-box';
    box.style.cssText = 'display:flex;align-items:flex-start;gap:10px;padding:11px 12px;border:1px solid var(--border,#e2e8f0);border-radius:10px;font-size:12px;line-height:1.5;color:var(--text-secondary,#475569);cursor:pointer;transition:border-color .2s,background .2s';
    box.innerHTML =
        '<input type="checkbox" id="gl-bk-consent" style="width:18px;height:18px;flex-shrink:0;margin-top:1px;accent-color:var(--primary,#1E40AF);cursor:pointer">' +
        '<span>Ich habe die <a href="' + LEGAL.datenschutz + '" target="_blank" rel="noopener" class="gl-bk-fl">Datenschutzerkl&auml;rung</a> gelesen und stimme der Verarbeitung meiner Daten zur Terminabwicklung zu. *</span>';

    btn.parentNode.insertBefore(box, btn);
}

/* ═══ 4. Absenden blockieren ohne Einwilligung ═══ */
document.addEventListener('click', function(e){
    var t = e.target;
    if(!t || !t.closest) return;
    if(!t.closest('#bk-submit')) return;
    var cb = document.getElementById('gl-bk-consent');
    if(!cb || cb.checked) return;

    e.preventDefault();
    e.stopPropagation();
    var box = document.getElementById('gl-bk-consent-box');
    if(box){
        box.style.borderColor = '#EF4444';
        box.style.background = 'rgba(239,68,68,.06)';
        setTimeout(function(){ box.style.borderColor = ''; box.style.background = ''; }, 2500);
    }
    if(window.Toast) Toast.error('Bitte bestätige den Datenschutz');
}, true);

/* ═══ 5. Einwilligung mitspeichern ═══ */
function patchApi(){
    if(typeof API === 'undefined' || API.__glBkLegal) return;
    API.__glBkLegal = true;
    var _post = API.post.bind(API);
    API.post = function(path, body){
        if(typeof path === 'string' && /^\/booking\/[^/]+\/book$/.test(path)){
            body = body || {};
            var a = body.answers || {};
            a['Datenschutz akzeptiert'] = new Date().toISOString();
            body.answers = a;
        }
        return _post(path, body);
    };
}

/* ═══ 6. Loop ═══ */
setInterval(function(){
    if(!isBookingPage()) return;
    var wrap = document.getElementById('bk-wrap');
    if(!wrap) return;
    patchApi();
    injectFooter(wrap);
    injectConsent();
}, 500);

/* ═══ 7. CSS ═══ */
if(!document.getElementById('gl-bk-legal-css')){
    var st = document.createElement('style');
    st.id = 'gl-bk-legal-css';
    st.textContent = [
        '.gl-bk-fl{color:inherit;text-decoration:underline;text-underline-offset:2px}',
        '.gl-bk-fl:hover{color:var(--primary,#1E40AF)}',
        '#gl-bk-consent-box span a{color:var(--primary,#1E40AF)}',
        '@media(max-width:640px){#gl-bk-footer{margin-top:14px;padding:12px 8px}#gl-bk-consent-box{font-size:12px;padding:10px}}'
    ].join('\n');
    document.head.appendChild(st);
}

/* ═══ 8. Meta-Pixel ═══
 * Aktiv nur, wenn die Terminseite eine Pixel-ID hat UND der Besucher im
 * Cookie-Banner (admin-booking-design.js, sessionStorage bk_cookie_ok) zugestimmt hat.
 * Ohne Zustimmung wird kein Meta-Code geladen und nichts an Meta gesendet.
 */
var META = { slug: null, pixelId: null, loaded: false, fetching: false };

function metaConsent(){
    try { return sessionStorage.getItem('bk_cookie_ok') === '1'; } catch(e){ return false; }
}

function metaCookie(name){
    var m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : null;
}

function metaFbc(){
    var c = metaCookie('_fbc');
    if(c) return c;
    var id = new URLSearchParams(location.search).get('fbclid');
    return id ? 'fb.1.' + Date.now() + '.' + id : null;
}

function metaFetchSlot(slug){
    if(META.fetching || META.slug === slug || typeof API === 'undefined') return;
    META.fetching = true;
    API.get('/booking/' + slug + '/available').then(function(r){
        var id = r && r.slot_info ? r.slot_info.meta_pixel_id : null;
        META.pixelId = (id && /^\d{5,20}$/.test(String(id))) ? String(id) : null;
        META.slug = slug;
        META.fetching = false;
    }).catch(function(){ META.slug = slug; META.fetching = false; });
}

function metaLoadPixel(){
    if(META.loaded || !META.pixelId || !metaConsent()) return;
    META.loaded = true;
    !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
    n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
    n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
    t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
    document,'script','https://connect.facebook.net/en_US/fbevents.js');
    window.fbq('init', META.pixelId);
    window.fbq('track', 'PageView');
}

/* Banner-Text ergaenzen, damit die Einwilligung Meta ausdruecklich nennt */
function metaPatchBanner(){
    if(!META.pixelId) return;
    var b = document.getElementById('bkd-cookie-banner');
    if(!b || b.dataset.meta) return;
    var divs = b.querySelectorAll('div');
    for(var i = 0; i < divs.length; i++){
        var n = divs[i].firstChild;
        if(n && n.nodeType === 3 && /Terminbuchung/.test(n.nodeValue)){
            n.nodeValue = 'Für die Terminbuchung und, nur mit Ihrer Zustimmung, zur Messung unserer Werbung über Meta (Facebook, Instagram). ';
            b.dataset.meta = '1';
            return;
        }
    }
}

/* Buchung: Event-ID und Zustimmung an den Server, danach Schedule im Browser */
function metaPatchApi(){
    if(typeof API === 'undefined' || API.__glBkMeta) return;
    API.__glBkMeta = true;
    var _post = API.post.bind(API);
    API.post = function(path, body){
        if(typeof path !== 'string' || !/^\/booking\/[^/]+\/book$/.test(path)) return _post(path, body);
        body = body || {};
        var consent = metaConsent() && !!META.pixelId;
        var eventId = 'bk-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
        body.meta = consent
            ? { consent: true, event_id: eventId, fbp: metaCookie('_fbp'), fbc: metaFbc(), event_source_url: location.href }
            : { consent: false };
        return _post(path, body).then(function(r){
            if(consent && r && r.booked && typeof window.fbq === 'function'){
                window.fbq('track', 'Schedule', {}, { eventID: eventId });
            }
            return r;
        });
    };
}

setInterval(function(){
    if(!isBookingPage()) return;
    if(!document.getElementById('bk-wrap')) return;
    var slug = location.pathname.replace(/^\/booking\//, '').replace(/\/$/, '');
    metaFetchSlot(slug);
    metaPatchApi();
    metaPatchBanner();
    metaLoadPixel();
}, 500);

})();
