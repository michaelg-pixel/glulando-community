/**
 * glulando — Admin Home Booking Widget v2.2
 * v2.2: Desktop Sidebar-Box entfernt — nur noch Mobile Banner + Drawer + SuperAdmin Sidebar
 * v2.1: Quick Action Button entfernt
 */
(function(){

var _bookingData = null;

/* ═══ 1. Mobile: Kompakter Banner unter Stats ═══ */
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

/* ═══ 2. Mobile Drawer: Booking Nav-Link ═══ */
var _drInt = setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    if(window.innerWidth > 768) return;
    var nav = document.querySelector('.ahm-nav');
    if(!nav || nav.querySelector('[data-abw-link]')) return;

    var empty = nav.querySelector('.ahm-empty');
    var item = document.createElement('div');
    item.className = 'ahm-ni';
    item.setAttribute('data-abw-link', '1');
    item.innerHTML = '<div class="ahm-nd" style="background:#6366f1"></div><span>Terminbuchung</span>';
    item.addEventListener('click', function(){
        Router.navigate('/admin/booking');
        document.querySelector('.ahm-dr')?.classList.remove('show');
        document.querySelector('.ahm-ov')?.classList.remove('show');
    });

    if(empty) nav.insertBefore(item, empty);
    else nav.appendChild(item);
}, 800);

/* ═══ 3. SuperAdmin Sidebar Link ═══ */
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
        }).sort(function(a,b){ return new Date(a.booked_date) - new Date(b.booked_date); });
        renderMobileBanner(_bookingData[0], _bookingData.length);
    } catch(e){}
}

function renderMobileBanner(next, total){
    var el = document.getElementById('abw-mob-text');
    if(!el) return;
    if(!next){ el.innerHTML = '<div class="abw-mob-title">Keine Termine</div><div class="abw-mob-sub">Tippe um Slots einzurichten</div>'; return; }
    var d = new Date(next.booked_date);
    var tag = d.toLocaleDateString('de-DE',{weekday:'short',day:'numeric',month:'short'});
    var zeit = (next.booked_time_start||'').substring(0,5);
    var name = next.booker_name || 'Termin';
    var rest = total > 1 ? ' &middot; +' + (total-1) + ' weitere' : '';
    el.innerHTML = '<div class="abw-mob-title">' + H.esc(name) + '</div><div class="abw-mob-sub">' + tag + ', ' + zeit + ' Uhr' + rest + '</div>';
}

/* ═══ CSS ═══ */
var css = document.createElement('style'); css.id = 'abw-css';
css.textContent = [
    '.abw-mob{display:none}',
    '@media(max-width:768px){',
    '  .abw-mob{display:flex;align-items:center;gap:12px;padding:12px 14px;margin:8px 0 4px;border-radius:12px;background:#fff;border:1px solid #e2e8f0;cursor:pointer;transition:all .15s;-webkit-tap-highlight-color:transparent}',
    '  .abw-mob:active{transform:scale(0.98);background:#f8fafc}',
    '  .abw-mob-icon{width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#6366f1,#818cf8);color:#fff;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}',
    '  .abw-mob-body{flex:1;min-width:0}',
    '  .abw-mob-title{font-size:14px;font-weight:700;color:#1e293b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
    '  .abw-mob-sub{font-size:12px;color:#64748b;margin-top:1px}',
    '  .abw-mob-arrow{font-size:22px;color:#94a3b8;font-weight:300;flex-shrink:0}',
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
            if(window.innerWidth<=768 && !document.getElementById('abw-mobile-banner')){
                var stats=document.querySelector('.ask-stats');
                if(stats){
                    var b=document.createElement('div'); b.id='abw-mobile-banner'; b.className='abw-mob';
                    b.innerHTML='<div class="abw-mob-icon">&#128197;</div><div class="abw-mob-body" id="abw-mob-text"><div class="abw-mob-title">Termine</div><div class="abw-mob-sub">Lade...</div></div><div class="abw-mob-arrow">&rsaquo;</div>';
                    b.addEventListener('click',function(){Router.navigate('/admin/booking');});
                    stats.parentNode.insertBefore(b,stats.nextSibling);
                }
            }
            fetchAndRender();
        }, 600);
    }
    if(location.pathname !== '/admin/home' && _lastPath === '/admin/home'){
        var mob = document.getElementById('abw-mobile-banner'); if(mob) mob.remove();
    }
    _lastPath = location.pathname;
}, 300);

})();
