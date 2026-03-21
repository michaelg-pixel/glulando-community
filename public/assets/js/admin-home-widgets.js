/**
 * glulando — Admin Home Widgets v1.0
 * Viereckige animierte Widget-Boxen: Klick oder Drag & Drop
 * Fix: Umlaute in BubbleAgent (oe/ae/ue -> Umlaute)
 * 20260321-v001
 */

const HomeWidgets = {
    TYPES:[
        {key:'credits',icon:'\uD83D\uDC8E',label:'Credits',fetchKey:'credits'},
        {key:'members',icon:'\uD83D\uDC65',label:'Members',fetchKey:'members'},
        {key:'courses',icon:'\uD83D\uDCDA',label:'Kurse',fetchKey:'content'},
        {key:'support',icon:'\uD83C\uDFAB',label:'Support',fetchKey:'engagement'},
        {key:'posts',icon:'\uD83D\uDCDD',label:'Posts',fetchKey:'engagement'},
        {key:'chats',icon:'\uD83E\uDD16',label:'KI-Chats',fetchKey:'engagement'},
    ],
    data:null,dragging:null,

    getPlaced(){try{return JSON.parse(localStorage.getItem('gl_widgets')||'[]')}catch(_){return[]}},
    setPlaced(arr){localStorage.setItem('gl_widgets',JSON.stringify(arr))},

    async fetchData(){
        if(this.data)return this.data;
        try{var d=await API.get('/admin/dashboard');this.data=d;return d}catch(_){return null}
    },

    renderValue(type,data){
        if(!data)return{val:'—',sub:''};
        var m=data.members||{},c=data.content||{},e=data.engagement||{},cr=data.credits||{};
        switch(type){
            case'credits':return{val:cr.balance??0,sub:(cr.usage_30d??0)+' verbraucht'};
            case'members':return{val:m.total??0,sub:'+'+(m.new_today??0)+' heute'};
            case'courses':return{val:c.courses??0,sub:(c.webinars??0)+' Webinare'};
            case'support':return{val:e.posts_24h??0,sub:'Posts heute'};
            case'posts':return{val:e.posts_24h??0,sub:'Aktivit\u00e4t 24h'};
            case'chats':return{val:e.chats_24h??0,sub:'Chats heute'};
        }
        return{val:'—',sub:''};
    },

    renderDrawer(){
        var el=document.getElementById('bw-drawer');if(!el)return;
        var placed=this.getPlaced();
        el.innerHTML=this.TYPES.map(function(t){
            var isPlaced=placed.indexOf(t.key)!==-1;
            return'<div class="bw-drawer-card'+(isPlaced?' bw-placed':'')+'" data-wtype="'+t.key+'" draggable="true">'+
                '<span class="bw-ico">'+t.icon+'</span>'+
                '<span class="bw-lbl">'+t.label+'</span></div>';
        }).join('');
    },

    async renderGrid(){
        var grid=document.getElementById('bw-grid');if(!grid)return;
        var placed=this.getPlaced();
        if(!placed.length){grid.innerHTML='';return}
        var data=await this.fetchData();
        var self=this;
        grid.innerHTML=placed.map(function(key){
            var t=self.TYPES.find(function(x){return x.key===key});
            if(!t)return'';
            var v=self.renderValue(key,data);
            return'<div class="bw-box" data-type="'+key+'" draggable="true">'+
                '<div class="bw-box-head">'+
                    '<div class="bw-box-title"><span class="bw-tico">'+t.icon+'</span>'+t.label+'</div>'+
                    '<button class="bw-box-remove" data-rm="'+key+'" title="Entfernen">&times;</button>'+
                '</div>'+
                '<div class="bw-box-value">'+v.val+'</div>'+
                '<div class="bw-box-sub">'+v.sub+'</div></div>';
        }).join('');
    },

    addWidget(key){
        var placed=this.getPlaced();
        if(placed.indexOf(key)!==-1)return;
        placed.push(key);
        this.setPlaced(placed);
        this.renderDrawer();
        this.renderGrid();
    },

    removeWidget(key){
        var placed=this.getPlaced().filter(function(k){return k!==key});
        this.setPlaced(placed);
        this.renderDrawer();
        this.renderGrid();
    },

    bindEvents(){
        var self=this;
        // Click to add
        document.getElementById('bw-drawer')?.addEventListener('click',function(e){
            var card=e.target.closest('.bw-drawer-card');
            if(!card||card.classList.contains('bw-placed'))return;
            self.addWidget(card.dataset.wtype);
        });
        // Remove
        document.getElementById('bw-grid')?.addEventListener('click',function(e){
            var rm=e.target.closest('.bw-box-remove');
            if(rm)self.removeWidget(rm.dataset.rm);
        });
        // Drawer drag start
        document.getElementById('bw-drawer')?.addEventListener('dragstart',function(e){
            var card=e.target.closest('.bw-drawer-card');
            if(!card)return;
            self.dragging={type:'add',key:card.dataset.wtype};
            e.dataTransfer.effectAllowed='move';
            e.dataTransfer.setData('text/plain',card.dataset.wtype);
        });
        // Grid drag for reorder
        document.getElementById('bw-grid')?.addEventListener('dragstart',function(e){
            var box=e.target.closest('.bw-box');
            if(!box)return;
            self.dragging={type:'reorder',key:box.dataset.type};
            box.classList.add('bw-dragging');
            e.dataTransfer.effectAllowed='move';
            e.dataTransfer.setData('text/plain',box.dataset.type);
        });
        document.getElementById('bw-grid')?.addEventListener('dragend',function(e){
            var box=e.target.closest('.bw-box');
            if(box)box.classList.remove('bw-dragging');
            self.dragging=null;
        });
        // Drop on grid
        var grid=document.getElementById('bw-grid');
        if(grid){
            grid.addEventListener('dragover',function(e){e.preventDefault();e.dataTransfer.dropEffect='move';
                var box=e.target.closest('.bw-box');
                grid.querySelectorAll('.bw-box').forEach(function(b){b.classList.remove('bw-drop-target')});
                if(box)box.classList.add('bw-drop-target');
            });
            grid.addEventListener('dragleave',function(e){
                var box=e.target.closest('.bw-box');if(box)box.classList.remove('bw-drop-target');
            });
            grid.addEventListener('drop',function(e){
                e.preventDefault();
                grid.querySelectorAll('.bw-box').forEach(function(b){b.classList.remove('bw-drop-target')});
                var d=self.dragging;if(!d)return;
                if(d.type==='add'){self.addWidget(d.key);return}
                if(d.type==='reorder'){
                    var target=e.target.closest('.bw-box');
                    if(!target||target.dataset.type===d.key)return;
                    var placed=self.getPlaced();
                    var fromIdx=placed.indexOf(d.key),toIdx=placed.indexOf(target.dataset.type);
                    if(fromIdx===-1||toIdx===-1)return;
                    placed.splice(fromIdx,1);placed.splice(toIdx,0,d.key);
                    self.setPlaced(placed);self.renderGrid();self.renderDrawer();
                }
                self.dragging=null;
            });
        }
        // Drop anywhere on home (for adding from drawer)
        var home=document.querySelector('.ba-home');
        if(home){
            home.addEventListener('dragover',function(e){
                if(self.dragging?.type==='add')e.preventDefault();
            });
            home.addEventListener('drop',function(e){
                if(self.dragging?.type!=='add')return;
                e.preventDefault();self.addWidget(self.dragging.key);self.dragging=null;
            });
        }
    },

    toggleDrawer(){
        var d=document.getElementById('bw-drawer');
        if(d)d.classList.toggle('bw-open');
        var btn=document.getElementById('ba-quick-toggle');
        if(btn)btn.classList.toggle('ba-active');
    },

    init(){
        this.data=null;
        this.renderDrawer();
        this.renderGrid();
        this.bindEvents();
    }
};

// ── Patch BubbleAgent.renderHome: Umlaute + Widget-System ──
(function(){
    if(typeof BubbleAgent==='undefined')return;
    var _origRenderHome=BubbleAgent.renderHome.bind(BubbleAgent);

    BubbleAgent.renderHome=function(){
        _origRenderHome();

        // 1) Fix Umlaute
        var greetEl=document.querySelector('.ba-greet');
        if(greetEl){
            greetEl.textContent=greetEl.textContent
                .replace('Guten Morgen','Guten Morgen')
                .replace('Guten Abend','Guten Abend');
        }
        var subEl=document.querySelector('.ba-sub');
        if(subEl){
            subEl.textContent=subEl.textContent
                .replace('moechtest','m\u00f6chtest')
                .replace('Moechtest','M\u00f6chtest');
        }

        // 2) Widget Drawer einbauen (ersetzt Quick Menu)
        var qm=document.getElementById('ba-quick-menu');
        if(qm)qm.remove();

        var topbar=document.querySelector('.ba-topbar-home');
        if(topbar&&!document.getElementById('bw-drawer')){
            var drawer=document.createElement('div');
            drawer.id='bw-drawer';drawer.className='bw-drawer';
            topbar.parentElement.appendChild(drawer);
        }

        // 3) Widget Grid einbauen (nach chips, vor messages)
        var msgs=document.getElementById('ba-home-messages');
        if(msgs&&!document.getElementById('bw-grid')){
            var grid=document.createElement('div');
            grid.id='bw-grid';grid.className='bw-grid';
            msgs.parentElement.insertBefore(grid,msgs);
        }

        // 4) Quick Toggle -> Widget Drawer toggle
        var qt=document.getElementById('ba-quick-toggle');
        if(qt){
            var newQt=qt.cloneNode(true);
            qt.parentNode.replaceChild(newQt,qt);
            newQt.addEventListener('click',function(){HomeWidgets.toggleDrawer()});
        }

        HomeWidgets.init();
    };

    // Fix Umlaute in Chips
    var _origChips=BubbleAgent.renderHomeChips.bind(BubbleAgent);
    BubbleAgent.renderHomeChips=function(){
        _origChips();
        // Chips sind ok, aber Text in send() braucht Fix
    };

    // Fix Umlaute in detectIntent response texts
    var _origSend=BubbleAgent.send.bind(BubbleAgent);
    BubbleAgent.send=async function(text){
        if(text)text=text.replace('oeffnen','\u00f6ffnen').replace('Oeffnen','\u00d6ffnen');
        return _origSend(text);
    };
})();
