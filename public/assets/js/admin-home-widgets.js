/**
 * glulando — Admin Home Widgets v3.0
 * v3.0: Kurse + KI-Chats entfernt, 4 neue Widgets:
 *        Umsatz, Online jetzt, Funnels, Neue Leads
 * v2.1: Kurse entfernt
 * v2.0: Horizontales Scroll-Band
 */

const HomeWidgets = {
    TYPES:[
        {key:'credits',icon:'&#128142;',label:'Credits',fetchKey:'credits'},
        {key:'members',icon:'&#128101;',label:'Members',fetchKey:'members'},
        {key:'revenue',icon:'&#128176;',label:'Umsatz',fetchKey:'credits'},
        {key:'online',icon:'&#128994;',label:'Online',fetchKey:'members'},
        {key:'funnels',icon:'&#128279;',label:'Funnels',fetchKey:'_funnels'},
        {key:'leads',icon:'&#128200;',label:'Neue Leads',fetchKey:'members'},
        {key:'support',icon:'&#127915;',label:'Support',fetchKey:'engagement'},
        {key:'posts',icon:'&#128221;',label:'Posts',fetchKey:'engagement'},
    ],
    data:null,funnelCount:null,dragging:null,

    getPlaced(){
        try{
            var arr=JSON.parse(localStorage.getItem('gl_widgets')||'[]');
            return arr.filter(function(k){return k!=='courses'&&k!=='chats'});
        }catch(_){return[]}
    },
    setPlaced(arr){localStorage.setItem('gl_widgets',JSON.stringify(arr))},

    async fetchData(){
        if(this.data)return this.data;
        try{var d=await API.get('/admin/dashboard');this.data=d;return d}catch(_){return null}
    },

    async fetchFunnelCount(){
        if(this.funnelCount!==null)return this.funnelCount;
        try{
            var r=await API.get('/admin/funnels');
            this.funnelCount=Array.isArray(r)?r.length:(r?.funnels?.length??0);
        }catch(_){this.funnelCount=0}
        return this.funnelCount;
    },

    renderValue(type,data){
        if(!data)return{val:'&mdash;',sub:''};
        var m=data.members||(Array.isArray(data.members)?data.members[0]:null)||{};
        var e=data.engagement||{};
        var cr=data.credits||{};
        switch(type){
            case'credits':return{val:cr.balance??0,sub:(cr.usage_30d??0)+' verbr.'};
            case'members':return{val:m.total??0,sub:'+'+(m.new_today??0)+' heute'};
            case'revenue':
                var rev=((cr.usage_30d??0)*0.09).toFixed(2);
                return{val:rev+'&euro;',sub:'30 Tage'};
            case'online':return{val:m.active_today??0,sub:'gerade aktiv'};
            case'funnels':return{val:this.funnelCount??'&mdash;',sub:'aktiv'};
            case'leads':return{val:m.new_today??0,sub:'heute neu'};
            case'support':return{val:e.posts_24h??0,sub:'Posts heute'};
            case'posts':return{val:e.posts_24h??0,sub:'24h'};
        }
        return{val:'&mdash;',sub:''};
    },

    renderDrawer(){
        var el=document.getElementById('bw-drawer');if(!el)return;
        var placed=this.getPlaced();
        el.innerHTML=this.TYPES.map(function(t){
            var isPlaced=placed.indexOf(t.key)!==-1;
            return'<div class="bw-drawer-card'+(isPlaced?' bw-placed':'')+'" data-wtype="'+t.key+'" draggable="true">'+
                '<span class="bw-ico">'+t.icon+'</span><span class="bw-lbl">'+t.label+'</span></div>';
        }).join('');
    },

    async renderGrid(){
        var wrap=document.getElementById('bw-grid-wrap');
        var grid=document.getElementById('bw-grid');if(!grid)return;
        var placed=this.getPlaced();
        if(!placed.length){
            if(wrap)wrap.style.display='none';
            grid.innerHTML='';return;
        }
        if(wrap)wrap.style.display='';
        var data=await this.fetchData();
        // Funnels parallel laden falls noetig
        if(placed.indexOf('funnels')!==-1) await this.fetchFunnelCount();
        var self=this;
        grid.innerHTML=placed.map(function(key){
            var t=self.TYPES.find(function(x){return x.key===key});
            if(!t)return'';
            var v=self.renderValue(key,data);
            return'<div class="bw-box" data-type="'+key+'" draggable="true">'+
                '<button class="bw-box-remove" data-rm="'+key+'">&times;</button>'+
                '<div class="bw-box-icon">'+t.icon+'</div>'+
                '<div class="bw-box-label">'+t.label+'</div>'+
                '<div class="bw-box-value">'+v.val+'</div>'+
                '<div class="bw-box-sub">'+v.sub+'</div></div>';
        }).join('');
        this.updateArrows();
    },

    updateArrows(){
        var grid=document.getElementById('bw-grid');if(!grid)return;
        var left=document.getElementById('bw-arrow-l');
        var right=document.getElementById('bw-arrow-r');
        if(!left||!right)return;
        left.style.opacity=grid.scrollLeft>10?'1':'0';
        left.style.pointerEvents=grid.scrollLeft>10?'auto':'none';
        right.style.opacity=grid.scrollLeft<grid.scrollWidth-grid.clientWidth-10?'1':'0';
        right.style.pointerEvents=grid.scrollLeft<grid.scrollWidth-grid.clientWidth-10?'auto':'none';
    },

    scrollGrid(dir){
        var grid=document.getElementById('bw-grid');if(!grid)return;
        grid.scrollBy({left:dir*160,behavior:'smooth'});
        setTimeout(function(){HomeWidgets.updateArrows()},350);
    },

    addWidget(key){
        if(key==='courses'||key==='chats')return;
        var placed=this.getPlaced();if(placed.indexOf(key)!==-1)return;
        placed.push(key);this.setPlaced(placed);this.renderDrawer();this.renderGrid();
    },
    removeWidget(key){var placed=this.getPlaced().filter(function(k){return k!==key});this.setPlaced(placed);this.renderDrawer();this.renderGrid()},

    bindEvents(){
        var self=this;
        document.getElementById('bw-drawer')?.addEventListener('click',function(e){var card=e.target.closest('.bw-drawer-card');if(!card||card.classList.contains('bw-placed'))return;self.addWidget(card.dataset.wtype)});
        document.getElementById('bw-grid')?.addEventListener('click',function(e){var rm=e.target.closest('.bw-box-remove');if(rm){e.stopPropagation();self.removeWidget(rm.dataset.rm)}});
        document.getElementById('bw-grid')?.addEventListener('scroll',function(){self.updateArrows()});
        document.getElementById('bw-arrow-l')?.addEventListener('click',function(){self.scrollGrid(-1)});
        document.getElementById('bw-arrow-r')?.addEventListener('click',function(){self.scrollGrid(1)});

        // Drag&Drop
        document.getElementById('bw-drawer')?.addEventListener('dragstart',function(e){var card=e.target.closest('.bw-drawer-card');if(!card)return;self.dragging={type:'add',key:card.dataset.wtype};e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',card.dataset.wtype)});
        document.getElementById('bw-grid')?.addEventListener('dragstart',function(e){var box=e.target.closest('.bw-box');if(!box)return;self.dragging={type:'reorder',key:box.dataset.type};box.classList.add('bw-dragging');e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',box.dataset.type)});
        document.getElementById('bw-grid')?.addEventListener('dragend',function(e){var box=e.target.closest('.bw-box');if(box)box.classList.remove('bw-dragging');self.dragging=null});
        var grid=document.getElementById('bw-grid');
        if(grid){
            grid.addEventListener('dragover',function(e){e.preventDefault()});
            grid.addEventListener('drop',function(e){e.preventDefault();var d=self.dragging;if(!d)return;if(d.type==='add'){self.addWidget(d.key)}self.dragging=null});
        }
    },

    toggleDrawer(){
        var d=document.getElementById('bw-drawer');if(d)d.classList.toggle('bw-open');
        var btn=document.getElementById('ba-quick-toggle');if(btn)btn.classList.toggle('ba-active');
    },

    init(){this.data=null;this.funnelCount=null;this.renderDrawer();this.renderGrid();this.bindEvents()}
};

// ══════════════════════════════════════════
// Patch renderHome: horizontales Scroll-Band
// ══════════════════════════════════════════
(function(){
    if(typeof BubbleAgent==='undefined')return;
    var _origRenderHome=BubbleAgent.renderHome.bind(BubbleAgent);

    BubbleAgent.renderHome=function(){
        _origRenderHome();

        var qm=document.getElementById('ba-quick-menu');if(qm)qm.remove();
        var topbar=document.querySelector('.ba-topbar-home');
        if(topbar&&!document.getElementById('bw-drawer')){
            var drawer=document.createElement('div');drawer.id='bw-drawer';drawer.className='bw-drawer';
            topbar.parentElement.appendChild(drawer);
        }

        var msgs=document.getElementById('ba-home-messages');
        if(msgs&&!document.getElementById('bw-grid-wrap')){
            var wrap=document.createElement('div');
            wrap.id='bw-grid-wrap';
            wrap.className='bw-grid-wrap';
            wrap.innerHTML='<button class="bw-arrow bw-arrow-l" id="bw-arrow-l"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M15 18l-6-6 6-6"/></svg></button><div id="bw-grid" class="bw-grid"></div><button class="bw-arrow bw-arrow-r" id="bw-arrow-r"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg></button>';
            msgs.parentElement.insertBefore(wrap,msgs);
        }

        var qt=document.getElementById('ba-quick-toggle');
        if(qt){var nq=qt.cloneNode(true);qt.parentNode.replaceChild(nq,qt);nq.addEventListener('click',function(){HomeWidgets.toggleDrawer()})}
        HomeWidgets.init();
    };
})();

// ══════════════════════════════════════════
// CSS v2.0 — Scroll-Band + Dark heller
// ══════════════════════════════════════════
(function(){
var css=document.createElement('style');
css.id='bw-widgets-css-v2';
css.textContent=[

'.bw-grid-wrap{position:relative;margin:12px 0 8px;padding:0 28px}',
'.bw-grid{display:flex;gap:10px;overflow-x:auto;scroll-snap-type:x mandatory;-webkit-overflow-scrolling:touch;scrollbar-width:none;padding:4px 0}',
'.bw-grid::-webkit-scrollbar{display:none}',
'.bw-arrow{position:absolute;top:50%;transform:translateY(-50%);z-index:10;width:28px;height:28px;border-radius:50%;border:none;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .2s;padding:0}',
'.bw-arrow-l{left:0}','.bw-arrow-r{right:0}',
'.dark .bw-arrow{background:rgba(255,255,255,0.1);color:rgba(255,255,255,0.6)}',
'.dark .bw-arrow:hover{background:rgba(255,255,255,0.2);color:#fff}',
'.dark .bw-arrow svg{stroke:rgba(255,255,255,0.6)}','.dark .bw-arrow:hover svg{stroke:#fff}',
'body:not(.dark) .bw-arrow{background:rgba(0,0,0,0.06);color:rgba(0,0,0,0.4)}',
'body:not(.dark) .bw-arrow:hover{background:rgba(0,0,0,0.12);color:#1e293b}',

'.bw-box{flex:0 0 auto;width:120px;scroll-snap-align:start;border-radius:14px;padding:12px;position:relative;text-align:center;transition:all .2s;cursor:grab}',
'.bw-box:active{cursor:grabbing}',
'.dark .bw-box{background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.15)}',
'.dark .bw-box:hover{background:rgba(255,255,255,0.12);border-color:rgba(255,255,255,0.25)}',
'body:not(.dark) .bw-box{background:rgba(255,255,255,0.9);border:1px solid #e2e8f0;box-shadow:0 1px 4px rgba(0,0,0,0.04)}',
'body:not(.dark) .bw-box:hover{border-color:#3b82f6;background:#fff}',

'.bw-box-icon{font-size:20px;margin-bottom:2px}',
'.bw-box-label{font-size:10px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px}',
'.dark .bw-box-label{color:rgba(255,255,255,0.5)}','body:not(.dark) .bw-box-label{color:#64748b}',
'.bw-box-value{font-size:22px;font-weight:800;line-height:1.1}',
'.dark .bw-box-value{color:#f1f5f9}','body:not(.dark) .bw-box-value{color:#0f172a}',
'.bw-box-sub{font-size:10px;margin-top:2px}',
'.dark .bw-box-sub{color:rgba(255,255,255,0.4)}','body:not(.dark) .bw-box-sub{color:#94a3b8}',

/* Widget-spezifische Farben */
'.bw-box[data-type="revenue"] .bw-box-value{color:#22c55e}',
'.bw-box[data-type="online"] .bw-box-value{color:#22d3ee}',
'.bw-box[data-type="funnels"] .bw-box-value{color:#ec4899}',
'.bw-box[data-type="leads"] .bw-box-value{color:#f59e0b}',
'body:not(.dark) .bw-box[data-type="revenue"] .bw-box-value{color:#16a34a}',
'body:not(.dark) .bw-box[data-type="online"] .bw-box-value{color:#0891b2}',
'body:not(.dark) .bw-box[data-type="funnels"] .bw-box-value{color:#db2777}',
'body:not(.dark) .bw-box[data-type="leads"] .bw-box-value{color:#d97706}',

'.bw-box-remove{position:absolute;top:4px;right:4px;width:20px;height:20px;border-radius:50%;border:none;cursor:pointer;font-size:12px;line-height:1;display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .15s,background .15s}',
'.bw-box:hover .bw-box-remove{opacity:1}',
'.dark .bw-box-remove{background:rgba(255,255,255,0.15);color:rgba(255,255,255,0.7)}',
'.dark .bw-box-remove:hover{background:rgba(239,68,68,0.3);color:#ff6b6b}',
'body:not(.dark) .bw-box-remove{background:rgba(0,0,0,0.06);color:#64748b}',
'body:not(.dark) .bw-box-remove:hover{background:rgba(239,68,68,0.15);color:#ef4444}',
'.bw-box.bw-dragging{opacity:0.4;transform:scale(0.95)}',

'.bw-drawer{display:none;flex-wrap:wrap;gap:6px;padding:8px 16px}',
'.bw-drawer.bw-open{display:flex}',
'.bw-drawer-card{display:flex;align-items:center;gap:4px;padding:5px 10px;border-radius:10px;font-size:12px;cursor:pointer;transition:all .15s}',
'.dark .bw-drawer-card{background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.12);color:#e2e8f0}',
'body:not(.dark) .bw-drawer-card{background:#fff;border:1px solid #e2e8f0;color:#334155}',
'.bw-drawer-card:hover{border-color:rgba(96,165,250,0.5)}',
'.bw-drawer-card.bw-placed{opacity:0.35;pointer-events:none}',
'.bw-ico{font-size:14px}','.bw-lbl{font-size:11px}',

'@media(max-width:640px){',
  '.bw-grid-wrap{margin:8px 0 4px;padding:0 24px}',
  '.bw-box{width:100px;padding:10px 8px}',
  '.bw-box-icon{font-size:16px}','.bw-box-value{font-size:18px}',
  '.bw-box-label{font-size:9px}','.bw-box-sub{font-size:9px}',
  '.bw-arrow{width:22px;height:22px}','.bw-arrow svg{width:14px;height:14px}',
  '.bw-grid-wrap{max-height:90px}',
  '.bw-box-remove{opacity:1;width:18px;height:18px;font-size:11px}',
'}'

].join('\n');
if(document.getElementById('bw-widgets-css-v2'))document.getElementById('bw-widgets-css-v2').remove();
if(document.getElementById('bw-widgets-css'))document.getElementById('bw-widgets-css').remove();
document.head.appendChild(css);
})();
