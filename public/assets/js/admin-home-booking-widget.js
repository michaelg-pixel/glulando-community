/**
 * glulando — Admin Home Booking Widget v1.0
 * Zeigt n\u00e4chste Termine in der Admin-Home Sidebar + Sidebar-Link f\u00fcr SuperAdmin
 */
(function(){

/* ═══ 1. Booking Widget auf Admin Home ═══ */
var _bwInt = setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var side = document.querySelector('.ask-side');
    if(!side || side.querySelector('#ask-booking')) return;
    clearInterval(_bwInt);

    // Widget nach Quick Actions einf\u00fcgen
    var quick = document.getElementById('ask-quick');
    var widget = document.createElement('div');
    widget.className = 'ask-box';
    widget.id = 'ask-booking';
    widget.innerHTML =
        '<div class="ask-bh">' +
            '<span>&#128197; N\u00e4chste Termine</span>' +
            '<a href="/admin/booking" data-link style="font-size:11px;color:#6366f1;text-decoration:none;font-weight:600">Alle &rarr;</a>' +
        '</div>' +
        '<div class="ask-bp" id="ask-book-list">' +
            '<div style="text-align:center;padding:8px;opacity:.5;font-size:12px">Lade Termine...</div>' +
        '</div>';

    if(quick && quick.nextSibling) {
        quick.parentNode.insertBefore(widget, quick.nextSibling);
    } else {
        side.appendChild(widget);
    }

    loadBookings();
}, 800);

async function loadBookings(){
    var el = document.getElementById('ask-book-list');
    if(!el) return;
    try {
        var d = await API.get('/admin/booking/appointments');
        var list = Array.isArray(d) ? d : (d?.appointments || []);

        // Nur zuk\u00fcnftige + confirmed/pending
        var now = new Date();
        var upcoming = list.filter(function(b){
            if(b.status === 'cancelled' || b.status === 'no_show') return false;
            var bd = new Date(b.booked_date);
            var parts = (b.booked_time_start||'09:00:00').split(':');
            bd.setHours(parseInt(parts[0])||9, parseInt(parts[1])||0);
            return bd >= now;
        }).sort(function(a,b){
            return new Date(a.booked_date) - new Date(b.booked_date);
        }).slice(0, 3);

        if(!upcoming.length){
            el.innerHTML =
                '<div style="text-align:center;padding:12px">' +
                    '<div style="font-size:28px;margin-bottom:6px;opacity:.4">&#128197;</div>' +
                    '<div style="font-size:12px;color:#94a3b8">Keine anstehenden Termine</div>' +
                    '<a href="/admin/booking" data-link class="ask-qab" style="display:inline-block;margin-top:8px;width:auto;font-size:11px">Slots einrichten</a>' +
                '</div>';
            return;
        }

        el.innerHTML = upcoming.map(function(b){
            var d = new Date(b.booked_date);
            var tag = d.toLocaleDateString('de-DE',{weekday:'short',day:'numeric',month:'short'});
            var zeit = (b.booked_time_start||'').substring(0,5);
            var ende = (b.booked_time_end||'').substring(0,5);
            var name = b.booker_name || 'Unbekannt';
            var initials = name.split(' ').map(function(w){return w[0]}).join('').substring(0,2).toUpperCase();
            var statusCls = b.status === 'confirmed' ? 'abw-confirmed' : 'abw-pending';
            var statusTxt = b.status === 'confirmed' ? 'Best\u00e4tigt' : 'Ausstehend';

            return '<div class="abw-item">' +
                '<div class="abw-avatar">' + H.esc(initials) + '</div>' +
                '<div class="abw-info">' +
                    '<div class="abw-name">' + H.esc(name) + '</div>' +
                    '<div class="abw-time">' + tag + ' &middot; ' + zeit + (ende ? '–' + ende : '') + '</div>' +
                '</div>' +
                '<span class="abw-status ' + statusCls + '">' + statusTxt + '</span>' +
            '</div>';
        }).join('');

    } catch(e){
        el.innerHTML = '<div style="text-align:center;padding:8px;opacity:.4;font-size:12px">Fehler beim Laden</div>';
    }
}

/* ═══ 2. Quick Action Button f\u00fcr Booking ═══ */
var _qaInt = setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var qa = document.querySelector('#ask-quick .ask-qa');
    if(!qa || qa.querySelector('[data-nav="/admin/booking"]')) return;

    var btn = document.createElement('button');
    btn.className = 'ask-qab';
    btn.setAttribute('data-nav', '/admin/booking');
    btn.textContent = 'Termin verwalten';
    btn.addEventListener('click', function(){ Router.navigate('/admin/booking'); });
    qa.appendChild(btn);
}, 800);

/* ═══ 3. SuperAdmin Sidebar: Booking-Link ═══ */
var _saInt = setInterval(function(){
    var sidebar = document.querySelector('.sidebar-nav');
    if(!sidebar || !sidebar.dataset.saV25) return;
    if(sidebar.querySelector('a[href="/admin/booking"]')) { clearInterval(_saInt); return; }

    var ref = sidebar.querySelector('a[href="/admin/referral"]') ||
              sidebar.querySelector('a[href="/admin/rag"]') ||
              sidebar.querySelector('a[href="/admin/credits"]');
    if(!ref) return;
    clearInterval(_saInt);

    var a = document.createElement('a');
    a.href = '/admin/booking';
    a.setAttribute('data-link', '');
    var cur = location.pathname;
    if(cur.startsWith('/admin/booking')) a.classList.add('active');
    a.innerHTML = '<span class="icon">' + _s('<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><path d="M9 16l2 2 4-4"/>') + '</span> Terminbuchung';
    ref.parentNode.insertBefore(a, ref.nextSibling);
}, 500);

/* ═══ 4. CSS ═══ */
var css = document.createElement('style');
css.id = 'abw-css';
css.textContent = [
    '.abw-item{display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid #f1f5f9}',
    '.abw-item:last-child{border-bottom:none}',
    '.abw-avatar{width:32px;height:32px;border-radius:50%;background:#6366f1;color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0}',
    '.abw-info{flex:1;min-width:0}',
    '.abw-name{font-size:13px;font-weight:600;color:#1e293b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
    '.abw-time{font-size:11px;color:#94a3b8}',
    '.abw-status{font-size:9px;font-weight:700;padding:2px 6px;border-radius:6px;white-space:nowrap;flex-shrink:0}',
    '.abw-confirmed{background:#dcfce7;color:#16a34a}',
    '.abw-pending{background:#fef3c7;color:#d97706}',
    '@media(max-width:768px){',
    '  .abw-avatar{width:28px;height:28px;font-size:10px}',
    '  .abw-name{font-size:12px}.abw-time{font-size:10px}',
    '}'
].join('\n');
if(document.getElementById('abw-css')) document.getElementById('abw-css').remove();
document.head.appendChild(css);

/* ═══ Re-init bei Navigation ═══ */
var _lastPath = '';
setInterval(function(){
    if(location.pathname === '/admin/home' && _lastPath !== '/admin/home'){
        _bwInt = setInterval(function(){
            var side = document.querySelector('.ask-side');
            if(!side || side.querySelector('#ask-booking')) return;
            clearInterval(_bwInt);
            var quick = document.getElementById('ask-quick');
            var widget = document.createElement('div');
            widget.className = 'ask-box';
            widget.id = 'ask-booking';
            widget.innerHTML =
                '<div class="ask-bh"><span>&#128197; N\u00e4chste Termine</span><a href="/admin/booking" data-link style="font-size:11px;color:#6366f1;text-decoration:none;font-weight:600">Alle &rarr;</a></div>' +
                '<div class="ask-bp" id="ask-book-list"><div style="text-align:center;padding:8px;opacity:.5;font-size:12px">Lade...</div></div>';
            if(quick && quick.nextSibling) quick.parentNode.insertBefore(widget, quick.nextSibling);
            else if(document.querySelector('.ask-side')) document.querySelector('.ask-side').appendChild(widget);
            loadBookings();
        }, 400);
    }
    _lastPath = location.pathname;
}, 300);

})();
