/**
 * glulando — Funnel-Booking Bridge v1.0
 * 1) Panel: Slot-Dropdown mit Live-Slots vom SmartBooking
 * 2) Funnel-Page: Embed der Buchungsseite als iframe/inline
 * 3) Lead-Tracking: Funnel-Lead wird bei Buchung verknuepft
 */
(function(){

/* ═══ 1. Override Booking-Panel im Funnel-Canvas ═══ */
document.addEventListener('click', function(e){
    if(e.target.classList.contains('fc2-port')) return;
    var node = e.target.closest('.fc2-node');
    if(!node) return;
    var stype = node.dataset.stype;
    if(stype !== 'booking' && stype !== 'call_booking') return;
    e.stopImmediatePropagation();
    e.preventDefault();
    openBookingPanel(parseInt(node.dataset.sid), node);
}, true);

async function openBookingPanel(stepId, node){
    var panel = document.getElementById('fc2-panel');
    if(!panel) return;
    var fMatch = (location.hash + ' ' + location.pathname).match(/\/admin\/funnels\/(\d+)/);
    if(!fMatch) return;
    var fid = fMatch[1];
    var dk = document.body.classList.contains('dark');
    var c = dk
        ? {s1:'#222636',s2:'#2a2f45',bd:'#3a4060',tx:'#e8eaf0',mu:'#8a9ab8',bg:'#1b1e2c',acc:'#6c63ff'}
        : {s1:'#fff',s2:'#f8fafc',bd:'#e2e8f0',tx:'#1e293b',mu:'#94a3b8',bg:'#f1f5f9',acc:'#6366f1'};

    // Step laden
    var step = {title:'Terminbuchung', config:{}};
    try {
        var res = await API.get('/admin/funnels/' + fid + '/steps/' + stepId);
        step = res?.step || res?.data?.step || step;
    } catch(_){}
    var cfg = typeof step.config === 'string' ? JSON.parse(step.config || '{}') : (step.config || {});

    // Slots laden
    var slots = [];
    try {
        var sr = await API.get('/admin/booking/slots');
        slots = sr?.slots || [];
    } catch(_){}

    var activeSlots = slots.filter(function(s){ return s.active; });

    panel.innerHTML =
        '<h3>&#128197; Terminbuchung' +
            '<button class="close" id="fbb-close">&times;</button>' +
        '</h3>' +
        '<div class="fc2-pf" id="fbb-body">' +
            '<div><label>Step-Name</label>' +
                '<input id="fbb-title" value="' + H.esc(step.title || 'Terminbuchung') + '" /></div>' +
            /* Slot Dropdown */
            '<div><label>Buchungsslot ausw\u00e4hlen</label>' +
                '<select id="fbb-slot" style="width:100%;padding:8px;background:' + c.s2 + ';border:1px solid ' + c.bd + ';border-radius:7px;color:' + c.tx + ';font-size:12px">' +
                    '<option value="">-- Slot w\u00e4hlen --</option>' +
                    activeSlots.map(function(s){
                        var sel = (cfg.slot_id && cfg.slot_id == s.id) ? ' selected' : '';
                        return '<option value="' + s.id + '" data-slug="' + H.esc(s.booking_page_slug || '') + '"' + sel + '>' +
                            H.esc(s.title) + ' (' + s.duration_minutes + ' Min, ' +
                            (s.is_free ? 'kostenlos' : parseFloat(s.price_eur || 0).toFixed(2) + '\u20AC') + ')' +
                        '</option>';
                    }).join('') +
                '</select>' +
            '</div>' +
            /* Slot-Info */
            '<div id="fbb-slot-info"></div>' +
            /* Erinnerung */
            '<div><label>Erinnerung</label>' +
                '<select id="fbb-remind" style="width:100%;padding:8px;background:' + c.s2 + ';border:1px solid ' + c.bd + ';border-radius:7px;color:' + c.tx + ';font-size:12px">' +
                    '<option value="60"' + ((cfg.reminder||'60')==='60'?' selected':'') + '>1 Stunde vorher</option>' +
                    '<option value="15"' + (cfg.reminder==='15'?' selected':'') + '>15 Min. vorher</option>' +
                    '<option value="1440"' + (cfg.reminder==='1440'?' selected':'') + '>1 Tag vorher</option>' +
                    '<option value="0"' + (cfg.reminder==='0'?' selected':'') + '>Keine</option>' +
                '</select></div>' +
            /* Erinnerung via */
            '<div><label>Erinnerung per</label>' +
                '<select id="fbb-via" style="width:100%;padding:8px;background:' + c.s2 + ';border:1px solid ' + c.bd + ';border-radius:7px;color:' + c.tx + ';font-size:12px">' +
                    '<option value="email"' + ((cfg.remind_via||'email')==='email'?' selected':'') + '>E-Mail</option>' +
                    '<option value="push"' + (cfg.remind_via==='push'?' selected':'') + '>Push</option>' +
                '</select></div>' +
            /* Embed-Modus */
            '<div><label>Darstellung im Funnel</label>' +
                '<select id="fbb-mode" style="width:100%;padding:8px;background:' + c.s2 + ';border:1px solid ' + c.bd + ';border-radius:7px;color:' + c.tx + ';font-size:12px">' +
                    '<option value="embed"' + ((cfg.display_mode||'embed')==='embed'?' selected':'') + '>Eingebettet (Inline)</option>' +
                    '<option value="redirect"' + (cfg.display_mode==='redirect'?' selected':'') + '>Weiterleitung</option>' +
                    '<option value="popup"' + (cfg.display_mode==='popup'?' selected':'') + '>Popup/Modal</option>' +
                '</select></div>' +
            /* Link zur Booking-Seite */
            (activeSlots.length === 0 ?
                '<div style="background:#FEF3C7;border:1px solid #FDE68A;border-radius:8px;padding:10px;font-size:11px;color:#92400E">' +
                    '&#9888; Keine aktiven Slots. <a href="/admin/booking" data-link style="color:#D97706;font-weight:600">Jetzt erstellen</a>' +
                '</div>' :
                '<div style="background:' + c.bg + ';border-radius:8px;padding:8px;font-size:10px;color:' + c.mu + '">' +
                    '&#128279; Verbunden mit SmartBooking. Slot-Einstellungen unter <a href="/admin/booking" data-link style="color:' + c.acc + '">Admin &rarr; Booking</a>' +
                '</div>'
            ) +
            '<button class="btn-s btn-p" id="fbb-save">Speichern</button>' +
            '<button class="btn-s btn-d" id="fbb-del">&#128465; Step l\u00f6schen</button>' +
        '</div>';

    panel.classList.add('open');

    // Slot-Info aktualisieren
    var slotSel = panel.querySelector('#fbb-slot');
    updateSlotInfo(slotSel, activeSlots, c);
    slotSel.addEventListener('change', function(){ updateSlotInfo(slotSel, activeSlots, c); });

    // Events
    panel.querySelector('#fbb-close').onclick = function(){ panel.classList.remove('open'); };

    panel.querySelector('#fbb-save').onclick = async function(){
        var selOption = slotSel.options[slotSel.selectedIndex];
        var config = {
            slot_id: slotSel.value || null,
            slot_slug: selOption?.dataset?.slug || null,
            reminder: panel.querySelector('#fbb-remind').value,
            remind_via: panel.querySelector('#fbb-via').value,
            display_mode: panel.querySelector('#fbb-mode').value
        };
        var title = panel.querySelector('#fbb-title').value.trim() || 'Terminbuchung';
        await API.patch('/admin/funnels/' + fid + '/steps/' + stepId, {title: title, config: config});
        if(node){ var nn = node.querySelector('.fc2-nn'); if(nn) nn.textContent = title; }
        panel.classList.remove('open');
        Toast.success('Booking-Step gespeichert!');
    };

    panel.querySelector('#fbb-del').onclick = async function(){
        if(!confirm('Step l\u00f6schen?')) return;
        await API.del('/admin/funnels/' + fid + '/steps/' + stepId);
        panel.classList.remove('open');
        Toast.success('Gel\u00f6scht.');
        setTimeout(function(){ Router.navigate('/admin/funnels/' + fid); }, 200);
    };
}

function updateSlotInfo(sel, slots, c){
    var info = document.getElementById('fbb-slot-info');
    if(!info) return;
    var sid = sel.value;
    if(!sid){ info.innerHTML = ''; return; }
    var slot = slots.find(function(s){ return s.id == sid; });
    if(!slot){ info.innerHTML = ''; return; }

    var days = (slot.available_days||'').split(',').map(function(d){
        return {mon:'Mo',tue:'Di',wed:'Mi',thu:'Do',fri:'Fr',sat:'Sa',sun:'So'}[d]||d;
    }).join(', ');

    info.innerHTML =
        '<div style="background:' + c.bg + ';border-radius:8px;padding:10px;font-size:11px;color:' + c.tx + ';display:flex;flex-direction:column;gap:4px">' +
            '<div style="display:flex;justify-content:space-between"><span>&#9201; Dauer</span><strong>' + slot.duration_minutes + ' Min</strong></div>' +
            '<div style="display:flex;justify-content:space-between"><span>&#128197; Tage</span><strong>' + days + '</strong></div>' +
            '<div style="display:flex;justify-content:space-between"><span>&#128336; Zeiten</span><strong>' + (slot.available_hours_start||'').slice(0,5) + '\u2013' + (slot.available_hours_end||'').slice(0,5) + '</strong></div>' +
            '<div style="display:flex;justify-content:space-between"><span>&#128176; Preis</span><strong>' + (slot.is_free ? 'Kostenlos' : parseFloat(slot.price_eur||0).toFixed(2) + '\u20AC') + '</strong></div>' +
            '<div style="display:flex;justify-content:space-between"><span>&#128279; Slug</span><a href="/booking/' + H.esc(slot.booking_page_slug||'') + '" target="_blank" style="color:' + c.acc + ';font-size:10px">/booking/' + H.esc(slot.booking_page_slug||'') + '</a></div>' +
        '</div>';
}

/* ═══ 2. Funnel-Page Embed: Booking-Kalender inline rendern ═══ */
var _embedInt = setInterval(function(){
    // Suche nach Funnel-Seiten die einen booking-placeholder haben
    var placeholders = document.querySelectorAll('[data-funnel-booking]:not([data-booking-loaded])');
    placeholders.forEach(function(ph){
        ph.dataset.bookingLoaded = '1';
        var slug = ph.dataset.funnelBooking;
        var mode = ph.dataset.bookingMode || 'embed';
        if(!slug) return;
        if(mode === 'redirect'){
            window.location.href = '/booking/' + slug;
            return;
        }
        embedBookingCalendar(ph, slug, mode);
    });
}, 500);

async function embedBookingCalendar(container, slug, mode){
    if(mode === 'popup'){
        // Popup-Button rendern
        container.innerHTML =
            '<div style="text-align:center;padding:24px">' +
                '<button class="fbb-popup-btn" style="padding:14px 32px;border-radius:10px;border:none;background:#1E40AF;color:#fff;font-size:16px;font-weight:600;cursor:pointer;transition:all .15s">' +
                    '&#128197; Termin buchen' +
                '</button>' +
            '</div>';
        container.querySelector('.fbb-popup-btn').addEventListener('click', function(){
            openBookingPopup(slug);
        });
        return;
    }

    // Inline Embed
    container.innerHTML =
        '<div style="border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;min-height:400px">' +
            '<iframe src="/booking/' + H.esc(slug) + '?embed=1" style="width:100%;min-height:500px;border:none;border-radius:12px" id="fbb-iframe-' + slug + '"></iframe>' +
        '</div>';
}

function openBookingPopup(slug){
    var ov = document.createElement('div');
    ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;animation:fbbFadeIn .2s ease';
    ov.innerHTML =
        '<div style="background:#fff;border-radius:16px;width:100%;max-width:800px;max-height:90vh;overflow:hidden;position:relative;box-shadow:0 20px 60px rgba(0,0,0,.2)">' +
            '<button id="fbb-popup-close" style="position:absolute;top:12px;right:12px;width:32px;height:32px;border-radius:50%;border:none;background:#f1f5f9;font-size:16px;cursor:pointer;z-index:10">&times;</button>' +
            '<iframe src="/booking/' + H.esc(slug) + '?embed=1" style="width:100%;height:80vh;border:none"></iframe>' +
        '</div>';
    document.body.appendChild(ov);
    ov.addEventListener('click', function(e){ if(e.target === ov) ov.remove(); });
    ov.querySelector('#fbb-popup-close').addEventListener('click', function(){ ov.remove(); });
}

/* ═══ 3. Landing Page Builder: Booking-Element ═══ */
// Wenn eine Funnel-Page geladen wird und ein booking-Step verlinkt ist,
// injiziere den Booking-Placeholder automatisch
var _lpObs = new MutationObserver(function(){
    // Suche nach Landing-Pages mit funnel booking step
    var pages = document.querySelectorAll('[data-step-type="call_booking"]:not([data-fbb-done]), [data-step-type="booking"]:not([data-fbb-done])');
    pages.forEach(function(el){
        el.dataset.fbbDone = '1';
        var cfg = {};
        try { cfg = JSON.parse(el.dataset.stepConfig || '{}'); } catch(_){}
        if(!cfg.slot_slug) return;
        var ph = document.createElement('div');
        ph.dataset.funnelBooking = cfg.slot_slug;
        ph.dataset.bookingMode = cfg.display_mode || 'embed';
        el.appendChild(ph);
    });
});
_lpObs.observe(document.body, {childList:true, subtree:true});

/* ═══ 4. CSS ═══ */
if(!document.getElementById('fbb-css')){
    var st = document.createElement('style'); st.id = 'fbb-css';
    st.textContent = [
        '@keyframes fbbFadeIn{from{opacity:0}to{opacity:1}}',
        '.fbb-popup-btn:hover{transform:scale(1.03);box-shadow:0 4px 16px rgba(30,64,175,.3)}',
        '.fbb-popup-btn:active{transform:scale(0.98)}',
        '@media(max-width:640px){',
        '  #fbb-body select,#fbb-body input{font-size:14px!important;padding:10px!important}',
        '  #fbb-slot-info{font-size:12px!important}',
        '}'
    ].join('\n');
    document.head.appendChild(st);
}

})();
