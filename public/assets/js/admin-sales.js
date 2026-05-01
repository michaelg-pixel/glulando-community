/**
 * admin-sales.js v1.0 (Lite)
 * Sales-Uebersicht /admin/sales: DS24-Affiliate-Provisionen pro Tenant.
 * Stats-Grid, By-Day-Chart, Top-Produkte, Top-Member, Sales-Tabelle.
 */
(function(){

var CSS_ID='asales-css';
function injectCSS(){
    if(document.getElementById(CSS_ID))return;
    var s=document.createElement('style');s.id=CSS_ID;
    s.textContent=[
        '.asales-wrap{padding:18px;max-width:1200px;margin:0 auto}',
        '.asales-head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:18px}',
        '.asales-h1{font-size:22px;font-weight:700;margin:0}',
        '.asales-range{display:flex;gap:4px;background:rgba(128,128,128,.08);padding:3px;border-radius:8px}',
        '.asales-range button{padding:6px 14px;border:none;background:none;font-size:12px;font-weight:600;cursor:pointer;border-radius:6px;color:inherit;opacity:.55}',
        '.asales-range button.act{background:#6366f1;color:#fff;opacity:1}',
        '.asales-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:18px}',
        '.asales-stat{border-radius:12px;padding:14px 16px}',
        'body:not(.dark) .asales-stat{background:#fff;border:1px solid #e2e8f0}',
        '.dark .asales-stat{background:#1a1d2e;border:1px solid rgba(255,255,255,.07)}',
        '.asales-sl{font-size:11px;text-transform:uppercase;letter-spacing:.5px;opacity:.55;margin-bottom:6px}',
        '.asales-sv{font-size:24px;font-weight:700;line-height:1}',
        '.asales-sub{font-size:11px;opacity:.5;margin-top:4px}',
        '.asales-row2{display:grid;grid-template-columns:2fr 1fr;gap:14px;margin-bottom:18px}',
        '.asales-card{border-radius:12px;padding:16px}',
        'body:not(.dark) .asales-card{background:#fff;border:1px solid #e2e8f0}',
        '.dark .asales-card{background:#1a1d2e;border:1px solid rgba(255,255,255,.07)}',
        '.asales-ct{font-size:13px;font-weight:700;margin:0 0 12px;text-transform:uppercase;letter-spacing:.5px;opacity:.7}',
        '.asales-bars{display:flex;align-items:flex-end;gap:3px;height:120px;margin-top:6px}',
        '.asales-bc{flex:1;display:flex;flex-direction:column;align-items:center;gap:4px;cursor:pointer;position:relative}',
        '.asales-bar{width:100%;background:linear-gradient(180deg,#6366f1,#8b5cf6);border-radius:3px 3px 0 0;min-height:3px;transition:opacity .2s}',
        '.asales-bc:hover .asales-bar{opacity:.7}',
        '.asales-bl{font-size:9px;opacity:.5}',
        '.asales-bc:hover::after{content:attr(data-tip);position:absolute;bottom:calc(100% + 4px);left:50%;transform:translateX(-50%);background:#1e293b;color:#fff;padding:4px 8px;border-radius:4px;font-size:10px;white-space:nowrap;z-index:5}',
        '.asales-list-row{display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid rgba(128,128,128,.08);font-size:13px;gap:8px}',
        '.asales-list-row:last-child{border-bottom:none}',
        '.asales-name{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
        '.asales-meta{font-size:11px;opacity:.5;margin-top:1px}',
        '.asales-amt{font-weight:700;color:#16a34a;white-space:nowrap}',
        '.asales-empty{text-align:center;font-size:12px;opacity:.5;padding:18px 0}',
        '.asales-tbl{width:100%;border-collapse:collapse;font-size:12px}',
        '.asales-tbl th{text-align:left;padding:8px 10px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;font-size:10px;opacity:.55;border-bottom:1px solid rgba(128,128,128,.1)}',
        '.asales-tbl td{padding:9px 10px;border-bottom:1px solid rgba(128,128,128,.06)}',
        '.asales-tbl tr:hover td{background:rgba(99,102,241,.04)}',
        '.asales-st-badge{display:inline-block;padding:2px 8px;border-radius:8px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.3px}',
        '.asales-skel{height:18px;background:rgba(128,128,128,.1);border-radius:6px;animation:asalesp 1.2s infinite}',
        '@keyframes asalesp{0%,100%{opacity:1}50%{opacity:.4}}',
        '.asales-filter{display:flex;gap:6px;align-items:center;font-size:12px}',
        '.asales-filter select{padding:5px 10px;border-radius:6px;font-size:12px;border:1px solid rgba(128,128,128,.2);background:transparent;color:inherit}',
        '@media(max-width:780px){.asales-grid{grid-template-columns:repeat(2,1fr)}.asales-row2{grid-template-columns:1fr}.asales-tbl th:nth-child(3),.asales-tbl td:nth-child(3){display:none}}'
    ].join('');
    document.head.appendChild(s);
}

var SALE_STATUS={pending:{c:'#f59e0b',l:'Ausstehend'},approved:{c:'#22c55e',l:'Genehmigt'},paid:{c:'#16a34a',l:'Ausgezahlt'},refunded:{c:'#ef4444',l:'Erstattet'},reversed:{c:'#ef4444',l:'Storniert'},chargeback:{c:'#dc2626',l:'Chargeback'}};
var STATE={days:30,statusFilter:''};

function esc(s){return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;')}
function eur(v){return (parseFloat(v)||0).toFixed(2).replace('.',',')+' \u20ac'}
function toUTC(d){if(!d)return null;var s=String(d).trim();if(s.indexOf('Z')>-1||s.indexOf('+')>-1||/\-\d{2}:\d{2}$/.test(s))return s;return s.replace(' ','T')+'Z'}
function fmtDay(d){return d?new Date(d+'T00:00:00').toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit'}):''}
function fmtDateTime(d){return d?new Date(toUTC(d)).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',year:'2-digit',hour:'2-digit',minute:'2-digit'}):'\u2013'}

async function PageAdminSales(){
    if(typeof Layout!=='undefined'&&Layout.setTitle)Layout.setTitle('Sales');
    injectCSS();
    var root=document.getElementById('app-content')||document.querySelector('.main-content')||document.body;
    root.innerHTML='<div class="asales-wrap" id="asales-root"><div class="asales-head"><h1 class="asales-h1">\uD83D\uDCB0 Sales</h1>'+rangeHtml()+'</div>'+
        '<div class="asales-grid">'+skelStat()+skelStat()+skelStat()+skelStat()+'</div>'+
        '<div class="asales-row2"><div class="asales-card"><h3 class="asales-ct">Provisionen pro Tag</h3><div class="asales-skel" style="height:120px"></div></div>'+
        '<div class="asales-card"><h3 class="asales-ct">Top-Produkte</h3><div class="asales-skel" style="margin-top:10px"></div><div class="asales-skel" style="margin-top:8px"></div></div></div>'+
        '<div class="asales-row2"><div class="asales-card"><h3 class="asales-ct">Top-Member</h3><div class="asales-skel" style="margin-top:10px"></div></div>'+
        '<div class="asales-card"><h3 class="asales-ct">Letzte Sales</h3><div class="asales-skel" style="margin-top:10px"></div></div></div></div>';
    bindRange();
    await reload();
}

function rangeHtml(){
    var opts=[7,30,90,365];
    return '<div class="asales-range">'+opts.map(function(d){
        return '<button data-days="'+d+'" class="'+(STATE.days===d?'act':'')+'">'+(d===365?'1J':d+'T')+'</button>';
    }).join('')+'</div>';
}
function bindRange(){
    document.querySelectorAll('.asales-range button').forEach(function(b){
        b.onclick=function(){STATE.days=parseInt(b.dataset.days);PageAdminSales()};
    });
}
function skelStat(){return '<div class="asales-stat"><div class="asales-sl">\u2014</div><div class="asales-skel" style="height:24px;width:80%"></div></div>'}

async function reload(){
    var [sum,list]=await Promise.all([
        API.get('/admin/affiliate-sales/summary?days='+STATE.days).catch(function(){return null}),
        API.get('/admin/affiliate-sales?days='+STATE.days+'&limit=50'+(STATE.statusFilter?'&status='+STATE.statusFilter:'')).catch(function(){return null})
    ]);
    if(!sum||!list){
        var root=document.getElementById('asales-root');
        if(root)root.innerHTML+='<p style="color:#f87171;text-align:center;padding:30px">Fehler beim Laden.</p>';
        return;
    }
    renderSummary(sum);
    renderList(list);
}

function renderSummary(d){
    var t=d.totals||{},root=document.getElementById('asales-root');
    if(!root)return;
    var grid=root.querySelector('.asales-grid');
    grid.innerHTML=
        statBox('\uD83D\uDCB5','Umsatz gesamt',eur(t.sale_total),(t.count||0)+' Verk\u00e4ufe')+
        statBox('\uD83D\uDCB0','Provision gesamt','<span style="color:#16a34a">'+eur(t.commission_total)+'</span>','approved + paid')+
        statBox('\u23F3','Ausstehend',eur(t.commission_pending),'wartet auf Auszahlung')+
        statBox('\u2705','Ausgezahlt',eur(t.commission_paid),'\u00fcberwiesen');

    var rows=root.querySelectorAll('.asales-row2');
    if(rows[0]){
        rows[0].children[0].innerHTML='<h3 class="asales-ct">Provisionen pro Tag</h3>'+renderByDayChart(d.by_day||[]);
        rows[0].children[1].innerHTML='<h3 class="asales-ct">Top-Produkte</h3>'+renderTopProducts(d.top_products||[]);
    }
    if(rows[1]){
        rows[1].children[0].innerHTML='<h3 class="asales-ct">Top-Member</h3>'+renderTopMembers(d.top_members||[]);
    }
}

function renderByDayChart(byDay){
    if(!byDay.length)return '<div class="asales-empty">Keine Daten im Zeitraum.</div>';
    var max=Math.max.apply(null,byDay.map(function(d){return parseFloat(d.commission)||0}));
    if(max<=0)max=1;
    var bars=byDay.slice(-30).map(function(d){
        var v=parseFloat(d.commission)||0;
        var h=Math.round(v/max*108)+4;
        return '<div class="asales-bc" data-tip="'+fmtDay(d.day)+': '+eur(v)+' ('+d.count+')"><div class="asales-bar" style="height:'+h+'px"></div><div class="asales-bl">'+fmtDay(d.day)+'</div></div>';
    }).join('');
    return '<div class="asales-bars">'+bars+'</div>';
}

function renderTopProducts(items){
    if(!items.length)return '<div class="asales-empty">Noch keine Verk\u00e4ufe.</div>';
    return items.map(function(p){
        return '<div class="asales-list-row"><div class="asales-name"><div>'+esc(p.product_name)+'</div><div class="asales-meta">'+p.sales_count+' Verk\u00e4ufe</div></div>'+
            '<div class="asales-amt">'+eur(p.commission_total)+'</div></div>';
    }).join('');
}

function renderTopMembers(items){
    if(!items.length)return '<div class="asales-empty">Noch keine Verk\u00e4ufe.</div>';
    return items.map(function(m){
        var n=m.name||'Unbekannt';
        var openLink=m.user_id?'<a href="javascript:void(0)" data-uid="'+m.user_id+'" class="asales-member-link" style="text-decoration:none;color:inherit">'+esc(n)+'</a>':esc(n);
        return '<div class="asales-list-row"><div class="asales-name"><div>'+openLink+'</div><div class="asales-meta">'+m.sales_count+' K\u00e4ufe</div></div>'+
            '<div class="asales-amt">'+eur(m.commission_total)+'</div></div>';
    }).join('');
}

function renderList(d){
    var sales=d.sales||[],root=document.getElementById('asales-root');
    if(!root)return;
    var rows=root.querySelectorAll('.asales-row2');
    if(!rows[1])return;
    var card=rows[1].children[1];
    var statusOpts='<option value="">Alle Status</option>';
    Object.keys(SALE_STATUS).forEach(function(k){
        statusOpts+='<option value="'+k+'"'+(STATE.statusFilter===k?' selected':'')+'>'+SALE_STATUS[k].l+'</option>';
    });
    var head='<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:8px;flex-wrap:wrap">'+
        '<h3 class="asales-ct" style="margin:0">Letzte Sales ('+(d.total||sales.length)+')</h3>'+
        '<div class="asales-filter"><select id="asales-status">'+statusOpts+'</select></div></div>';
    if(!sales.length){
        card.innerHTML=head+'<div class="asales-empty">Keine Sales gefunden.</div>';
    }else{
        var body='<div style="overflow-x:auto"><table class="asales-tbl"><thead><tr>'+
            '<th>Datum</th><th>Member</th><th>Produkt</th><th style="text-align:right">Umsatz</th><th style="text-align:right">Provision</th><th>Status</th></tr></thead><tbody>'+
            sales.map(function(s){
                var stat=SALE_STATUS[s.status]||{c:'#94a3b8',l:s.status};
                var memberName=((s.first_name||'')+' '+(s.last_name||'')).trim()||s.user_email||s.buyer_email||'\u2013';
                var memberLink=s.user_id?'<a href="javascript:void(0)" data-uid="'+s.user_id+'" class="asales-member-link" style="color:#6366f1;text-decoration:none">'+esc(memberName)+'</a>':esc(memberName);
                return '<tr><td style="white-space:nowrap;font-size:11px;opacity:.65">'+fmtDateTime(s.created_at)+'</td>'+
                    '<td>'+memberLink+'</td>'+
                    '<td>'+esc(s.product_name||s.product_id||'\u2013')+'</td>'+
                    '<td style="text-align:right">'+eur(s.sale_amount)+'</td>'+
                    '<td style="text-align:right;font-weight:700;color:#16a34a">'+eur(s.commission_amount)+'</td>'+
                    '<td><span class="asales-st-badge" style="background:'+stat.c+'22;color:'+stat.c+'">'+esc(stat.l)+'</span></td></tr>';
            }).join('')+'</tbody></table></div>';
        card.innerHTML=head+body;
    }
    card.querySelector('#asales-status').onchange=function(e){STATE.statusFilter=e.target.value;reload()};
    document.querySelectorAll('.asales-member-link').forEach(function(a){
        a.onclick=function(){var uid=a.dataset.uid;if(uid&&typeof showMemberDetailV2==='function')showMemberDetailV2(uid)};
    });
}

function statBox(icon,lbl,val,sub){
    return '<div class="asales-stat"><div class="asales-sl">'+icon+' '+esc(lbl)+'</div>'+
        '<div class="asales-sv">'+val+'</div>'+(sub?'<div class="asales-sub">'+esc(sub)+'</div>':'')+'</div>';
}

if(typeof Router!=='undefined'&&Router.add){
    Router.add('/admin/sales',PageAdminSales);
}else{
    document.addEventListener('DOMContentLoaded',function(){
        if(typeof Router!=='undefined'&&Router.add)Router.add('/admin/sales',PageAdminSales);
    });
}
window.PageAdminSales=PageAdminSales;

})();
