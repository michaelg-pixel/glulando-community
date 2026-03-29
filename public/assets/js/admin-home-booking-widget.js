/**
 * glulando — Admin Home Booking Widget v2.0
 * v2.0: + Mobile Banner unter Stats + Drawer Nav-Link + Mobile-optimiert
 * v1.0: Desktop Sidebar Widget + SuperAdmin Sidebar Link
 */
(function(){

var _bookingData = null;

/* ═══ 1. Desktop: Booking Widget in Sidebar ═══ */
var _bwInt = setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var side = document.querySelector('.ask-side');
    if(!side || side.querySelector('#ask-booking')) return;
    clearInterval(_bwInt);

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
            '<div style="text-align:center;padding:8px;opacity:.5;font-size:12px">Lade...</div>' +
        '</div>';

    if(quick && quick.nextSibling) quick.parentNode.insertBefore(widget, quick.nextSibling);
    else side.appendChild(widget);

    fetchAndRender();
}, 800);

/* ═══ 2. Mobile: Kompakter Banner unter Stats ═══ */
var _mbInt = setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    if(window.innerWidth > 768) return;
    var stats = document.querySelector('.ask-stats');
    if(!stats || document.getElementById('abw-mobile-banner')) return;

    var banner = document.createElement('div');
    banner.id = 'abw-mobile-banner';
    banner.className = 'abw-mob';
    banner.innerHTML =
        '<div class="abw-mob-icon">&#128197;</div>' +
        '<div class="abw-mob-body" id="abw-mob-text">' +
            '<div class="abw-mob-title">Termine</div>' +
            '<div class="abw-mob-sub">Lade...</div>' +
        '</div>' +
        '<div class="abw-mob-arrow">&rsaquo;</div>';
    banner.addEventListener('click', function(){ Router.navigate('/admin/booking'); });

    stats.parentNode.insertBefore(banner, stats.nextSibling);
    fetchAndRender();
}, 600);

/* ═══ 3. Mobile Drawer: Booking Nav-Link ═══ */
var _drInt = setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    if(window.innerWidth > 768) return;
    var nav = document.querySelector('.ahm-nav');
    if(!nav || nav.querySelector('[data-abw-link]')) return;

    var empty = nav.querySelector('.ahm-empty');
    var item = document.createElement('div');
    item.className = 'ahm-ni';
    item.setAttribute('data-abw-link', '1');
    item.innerHTML =
        '<div class="ahm-nd" style="background:#6366f1"></div>' +
        '<span>&#128197; Terminbuchung</span>';
    item.addEventListener('click', function(){
        Router.navigate('/admin/booking');
        document.querySelector('.ahm-dr')?.classList.remove('show');
        document.querySelector('.ahm-ov')?.classList.remove('show');
    });

    if(empty) nav.insertBefore(item, empty);
    else nav.appendChild(item);
}, 800);

/* ═══ 4. Quick Action Button ═══ */
var _qaInt = setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var qa = document.querySelector('#ask-quick .ask-qa');
    if(!qa || qa.querySelector('[data-nav="/admin/booking"]')) return;

    var btn = document.createElement('button');
    btn.className = 'ask-qab';
    btn.setAttribute('data-nav', '/admin/booking');
    btn.textContent = 'Termine';
    btn.addEventListener('click', function(){ Router.navigate('/admin/booking'); });
    qa.appendChild(btn);
}, 800);

/* ═══ 5. SuperAdmin Sidebar Link ═══ */
var _saInt = setInterval(function(){
    var sidebar = document.querySelector('.sidebar-nav');
    if(!sidebar || !sidebar.dataset.saV25) return;
    if(sidebar.querySelector('a[href="/admin/booking"]')){ clearInterval(_saInt); return; }

    var ref = sidebar.querySelector('a[href="/admin/referral"]') ||
              sidebar.querySelector('a[href="/admin/rag"]') ||
              sidebar.querySelector('a[href="/admin/credits"]');
    if(!ref) return;
    clearInterval(_saInt);

    var a = document.createElement('a');
    a.href = '/admin/booking';
    a.setAttribute('data-link', '');
    if(location.pathname.startsWith('/admin/booking')) a.classList.add('active');
    a.innerHTML = '<span class="icon">' + _s('<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><path d="M9 16l2 2 4-4"/>') + '</span> Terminbuchung';
    ref.parentNode.insertBefore(a, ref.nextSibling);
}, 500);

/* ═══ Fetch + Render ═══ */
async function fetchAndRender(){
    try {
        var d = await API.get('/admin/booking/appointments');
        var list = Array.isArray(d) ? d : (d?.appointments || []);

        var now = new Date();
        _bookingData = list.filter(function(b){
            if(b.status === 'cancelled' || b.status === 'no_show') return false;
            var bd = new Date(b.booked_date);
            var parts = (b.booked_time_start||'09:00:00').split(':');
            bd.setHours(parseInt(parts[0])||9, parseInt(parts[1])||0);
            return bd >= now;
        }).sort(function(a,b){
            return new Date(a.booked_date) - new Date(b.booked_date);
        });

        renderDesktop(_bookingData.slice(0, 3));
        renderMobileBanner(_bookingData[0], _bookingData.length);
    } catch(e){
        var el = document.getElementById('ask-book-list');
        if(el) el.innerHTML = '<div style="text-align:center;padding:8px;opacity:.4;font-size:12px">Fehler</div>';
        var mob = document.getElementById('abw-mob-text');
        if(mob) mob.innerHTML = '<div class="abw-mob-title">Termine</div><div class="abw-mob-sub">Nicht verf\u00fcgbar</div>';
    }
}

function renderDesktop(upcoming){
    var el = document.getElementById('ask-book-list');
    if(!el) return;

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
        var ini = name.split(' ').map(function(w){return w[0]}).join('').substring(0,2).toUpperCase();
        var sc = b.status === 'confirmed' ? 'abw-confirmed' : 'abw-pending';
        var st = b.status === 'confirmed' ? 'Best\u00e4tigt' : 'Ausstehend';

        return '<div class="abw-item">' +
            '<div class="abw-avatar">' + H.esc(ini) + '</div>' +
            '<div class="abw-info">' +
                '<div class="abw-name">' + H.esc(name) + '</div>' +
                '<div class="abw-time">' + tag + ' &middot; ' + zeit + (ende ? '\u2013' + ende : '') + '</div>' +
            '</div>' +
            '<span class="abw-status ' + sc + '">' + st + '</span>' +
        '</div>';
    }).join('');
}

function renderMobileBanner(next, total){
    var el = document.getElementById('abw-mob-text');
    if(!el) return;

    if(!next){
        el.innerHTML = '<div class="abw-mob-title">Keine Termine</div><div class="abw-mob-sub">Tippe um Slots einzurichten</div>';
        return;
    }

    var d = new Date(next.booked_date);
    var tag = d.toLocaleDateString('de-DE',{weekday:'short',day:'numeric',month:'short'});
    var zeit = (next.booked_time_start||'').substring(0,5);
    var name = next.booker_name || 'Termin';
    var rest = total > 1 ? ' &middot; +' + (total-1) + ' weitere' : '';

    el.innerHTML =
        '<div class="abw-mob-title">' + H.esc(name) + '</div>' +
        '<div class="abw-mob-sub">' + tag + ', ' + zeit + ' Uhr' + rest + '</div>';
}

/* ═══ CSS ═══ */
var css = document.createElement('style');
css.id = 'abw-css';
css.textContent = [
    /* Desktop Items */
    '.abw-item{display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid #f1f5f9}',
    '.abw-item:last-child{border-bottom:none}',
    '.abw-avatar{width:32px;height:32px;border-radius:50%;background:#6366f1;color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0}',
    '.abw-info{flex:1;min-width:0}',
    '.abw-name{font-size:13px;font-weight:600;color:#1e293b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
    '.abw-time{font-size:11px;color:#94a3b8}',
    '.abw-status{font-size:9px;font-weight:700;padding:2px 6px;border-radius:6px;white-space:nowrap;flex-shrink:0}',
    '.abw-confirmed{background:#dcfce7;color:#16a34a}',
    '.abw-pending{background:#fef3c7;color:#d97706}',

    /* Mobile Banner */
    '.abw-mob{display:none}',
    '@media(max-width:768px){',
    '  .abw-mob{display:flex;align-items:center;gap:12px;padding:12px 14px;margin:8px 0 4px;border-radius:12px;background:#fff;border:1px solid #e2e8f0;cursor:pointer;transition:all .15s;-webkit-tap-highlight-color:transparent}',
    '  .abw-mob:active{transform:scale(0.98);background:#f8fafc}',
    '  .abw-mob-icon{width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#6366f1,#818cf8);color:#fff;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}',
    '  .abw-mob-body{flex:1;min-width:0}',
    '  .abw-mob-title{font-size:14px;font-weight:700;color:#1e293b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
    '  .abw-mob-sub{font-size:12px;color:#64748b;margin-top:1px}',
    '  .abw-mob-arrow{font-size:22px;color:#94a3b8;font-weight:300;flex-shrink:0}',
    '  /* Desktop Widget auf Mobile: kompakter */',
    '  #ask-booking{order:-1}',
    '  #ask-booking .abw-avatar{width:28px;height:28px;font-size:10px}',
    '  #ask-booking .abw-name{font-size:14px}',
    '  #ask-booking .abw-time{font-size:12px}',
    '  #ask-booking .abw-status{font-size:10px}',
    '}'
].join('\n');
if(document.getElementById('abw-css')) document.getElementById('abw-css').remove();
document.head.appendChild(css);

/* ═══ Re-init bei SPA Navigation ═══ */
var _lastPath = '';
setInterval(function(){
    if(location.pathname === '/admin/home' && _lastPath !== '/admin/home'){
        _bookingData = null;
        setTimeout(function(){
            // Desktop re-init
            var side = document.querySelector('.ask-side');
            if(side && !side.querySelector('#ask-booking')){
                var quick = document.getElementById('ask-quick');
                var w = document.createElement('div');
                w.className='ask-box';w.id='ask-booking';
                w.innerHTML='<div class="ask-bh"><span>&#128197; N\u00e4chste Termine</span><a href="/admin/booking" data-link style="font-size:11px;color:#6366f1;text-decoration:none;font-weight:600">Alle &rarr;</a></div><div class="ask-bp" id="ask-book-list"><div style="text-align:center;padding:8px;opacity:.5;font-size:12px">Lade...</div></div>';
                if(quick&&quick.nextSibling) quick.parentNode.insertBefore(w,quick.nextSibling);
                else side.appendChild(w);
            }
            // Mobile re-init
            if(window.innerWidth<=768 && !document.getElementById('abw-mobile-banner')){
                var stats=document.querySelector('.ask-stats');
                if(stats){
                    var b=document.createElement('div');b.id='abw-mobile-banner';b.className='abw-mob';
                    b.innerHTML='<div class="abw-mob-icon">&#128197;</div><div class="abw-mob-body" id="abw-mob-text"><div class="abw-mob-title">Termine</div><div class="abw-mob-sub">Lade...</div></div><div class="abw-mob-arrow">&rsaquo;</div>';
                    b.addEventListener('click',function(){Router.navigate('/admin/booking');});
                    stats.parentNode.insertBefore(b,stats.nextSibling);
                }
            }
            fetchAndRender();
        }, 600);
    }
    if(location.pathname !== '/admin/home' && _lastPath === '/admin/home'){
        var mob = document.getElementById('abw-mobile-banner');
        if(mob) mob.remove();
    }
    _lastPath = location.pathname;
}, 300);

})();
