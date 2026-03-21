/**
 * glulando — Agent Bubble v4.3 — Umlaut-Fix + Upload User-Gesture Fix
 * v4.3: HTML entities statt UTF-8, kein setTimeout bei Actions (Mobile file-picker)
 */
const BubbleAgent = {
    state:'idle',mode:'feature',panelOpen:false,initialized:false,_sending:false,
    coach:{name:null,avatar:null,color:null,initials:'KI'},
    STATES:['idle','listening','thinking','planning','speaking','acting','success','proactive'],

    CHOICES:{
        webinar:{label:'Webinar',ki:{type:'wizard',fn:'WebinarWizard'},manual:{type:'route',to:'/admin/webinars'}},
        kurs:{label:'Videokurs',ki:{type:'wizard',fn:'CourseWizard'},manual:{type:'route',to:'/admin/courses'}},
        videokurs:{label:'Videokurs',ki:{type:'wizard',fn:'CourseWizard'},manual:{type:'route',to:'/admin/courses'}},
        course:{label:'Videokurs',ki:{type:'wizard',fn:'CourseWizard'},manual:{type:'route',to:'/admin/courses'}},
        vsl:{label:'VSL',ki:{type:'wizard',fn:'VslWizard'},manual:{type:'route',to:'/admin/vsls'}},
        'landing page':{label:'Landing Page',ki:{type:'wizard',fn:'LandingWizard'},manual:{type:'route',to:'/admin/landing-pages'}},
        landingpage:{label:'Landing Page',ki:{type:'wizard',fn:'LandingWizard'},manual:{type:'route',to:'/admin/landing-pages'}},
        funnel:{label:'Funnel',ki:{type:'route',to:'/admin/funnels'},manual:{type:'route',to:'/admin/funnels'}},
    },
    ACTION_INTENTS:[
        {words:['avatar'],action:{type:'action',fn:'uploadBubbleAvatar'}},
        {words:['profilbild'],action:{type:'action',fn:'uploadBubbleAvatar'}},
        {words:['bubble','bild'],action:{type:'action',fn:'uploadBubbleAvatar'}},
        {words:['bubble','foto'],action:{type:'action',fn:'uploadBubbleAvatar'}},
        {words:['bild','hochladen'],action:{type:'action',fn:'uploadBubbleAvatar'}},
        {words:['foto','hochladen'],action:{type:'action',fn:'uploadBubbleAvatar'}},
        {words:['bild','upload'],action:{type:'action',fn:'uploadBubbleAvatar'}},
    ],
    DIRECT_INTENTS:[
        {keywords:['bubble einstellung'],action:{type:'route',to:'/admin/bubble-settings'}},
        {keywords:['mitglieder','member'],action:{type:'route',to:'/admin/members'}},
        {keywords:['analytics','statistik'],action:{type:'route',to:'/admin/analytics'}},
        {keywords:['meine kurse','kurse anzeigen'],action:{type:'route',to:'/admin/courses'}},
        {keywords:['meine webinare','webinare anzeigen'],action:{type:'route',to:'/admin/webinars'}},
        {keywords:['community','feed'],action:{type:'route',to:'/feed'}},
        {keywords:['wissensdatenbank','rag'],action:{type:'route',to:'/admin/rag'}},
        {keywords:['contentflow','content plan'],action:{type:'route',to:'/admin/content'}},
        {keywords:['einstellung'],action:{type:'route',to:'/admin/settings'}},
        {keywords:['credit'],action:{type:'route',to:'/admin/credits'}},
        {keywords:['support','ticket'],action:{type:'route',to:'/admin/support'}},
        {keywords:['push'],action:{type:'route',to:'/admin/push'}},
        {keywords:['branding'],action:{type:'route',to:'/admin/branding'}},
        {keywords:['quiz'],action:{type:'route',to:'/admin/quizzes'}},
        {keywords:['coaching'],action:{type:'route',to:'/admin/coaching'}},
        {keywords:['booking','termin'],action:{type:'route',to:'/admin/booking'}},
        {keywords:['referral'],action:{type:'route',to:'/admin/referral'}},
        {keywords:['gamification'],action:{type:'route',to:'/admin/gamification'}},
        {keywords:['telefonie'],action:{type:'route',to:'/admin/telephony'}},
        {keywords:['spaces'],action:{type:'route',to:'/admin/spaces'}},
        {keywords:['dashboard','startseite','zurueck'],action:{type:'route',to:'/admin'}},
    ],
    QUICK_ACTIONS_ADMIN:[
        {icon:'&#127916;',label:'Webinar',msg:'Webinar erstellen'},
        {icon:'&#128218;',label:'Kurs',msg:'Kurs erstellen'},
        {icon:'&#128196;',label:'Landing Page',msg:'Landing Page erstellen'},
        {icon:'&#127910;',label:'VSL',msg:'VSL erstellen'},
        {icon:'&#128279;',label:'Funnel',msg:'Funnel erstellen'},
        {icon:'&#128247;',label:'Avatar',msg:'avatar hochladen'},
        {icon:'&#128202;',label:'Analytics',msg:'Analytics anzeigen'},
        {icon:'&#128101;',label:'Members',msg:'Mitglieder anzeigen'},
        {icon:'&#128273;',label:'Settings',msg:'Einstellungen &ouml;ffnen'},
    ],
    QUICK_ACTIONS_MEMBER:[
        {icon:'&#128218;',label:'Kurse',msg:'Zeig mir meine Kurse'},
        {icon:'&#128101;',label:'Community',msg:'Community &ouml;ffnen'},
        {icon:'&#128200;',label:'Fortschritt',msg:'Wie ist mein Fortschritt?'},
        {icon:'&#128172;',label:'Support',msg:'Ich brauche Hilfe'},
    ],

    /** Sofort File-Upload — KEIN setTimeout, direkt im User-Gesture */
    _uploadFile:function(accept,endpoint,onSuccess){
        var self=this;
        var inp=document.createElement('input');
        inp.type='file';inp.accept=accept;
        inp.style.display='none';
        document.body.appendChild(inp);
        inp.onchange=async function(){
            var file=inp.files[0];
            document.body.removeChild(inp);
            if(!file)return;
            if(file.size>2*1024*1024){Toast?.error?.('Max 2 MB');return}
            var msgs=self._getMsgs();
            var statusDiv=document.createElement('div');
            statusDiv.className='ba-msg ba-msg-ai';
            statusDiv.innerHTML='<span class="ba-typing"><span></span><span></span><span></span></span> Hochladen...';
            if(msgs){msgs.appendChild(statusDiv);self._scrollToBottom(msgs)}
            self.setState('acting');
            var fd=new FormData();fd.append('file',file);
            try{
                var res=await fetch(API.base+endpoint,{method:'POST',headers:{'Authorization':'Bearer '+State.token},body:fd});
                var j=await res.json();
                if(res.ok&&j.data){
                    statusDiv.innerHTML='&#9989; Hochgeladen!';
                    if(onSuccess)onSuccess(j.data);
                    self.setState('success');
                    setTimeout(function(){self.setState('idle')},1500);
                }else{
                    statusDiv.innerHTML='&#10060; '+(j.message||'Upload fehlgeschlagen');
                    self.setState('idle');
                }
            }catch(e){
                statusDiv.innerHTML='&#10060; Verbindungsfehler';
                self.setState('idle');
            }
            if(msgs)self._scrollToBottom(msgs);
        };
        // Muss SYNCHRON im User-Gesture aufgerufen werden!
        inp.click();
    },

    ACTIONS:{
        uploadBubbleAvatar:function(){
            BubbleAgent._uploadFile(
                'image/jpeg,image/png,image/gif,image/webp',
                '/admin/bubble/avatar',
                function(data){
                    if(data.avatar_url){
                        BubbleAgent.coach.avatar=data.avatar_url;
                        document.querySelectorAll('.ba-inner img').forEach(function(img){
                            img.src=data.avatar_url;img.style.display='';
                        });
                    }
                }
            );
        }
    },

    _getMsgs:function(){return this.mode==='home'?document.getElementById('ba-home-messages'):document.getElementById('ba-panel-msgs')},

    _scrollToBottom:function(el){
        if(!el)return;
        requestAnimationFrame(function(){requestAnimationFrame(function(){
            el.scrollTo({top:el.scrollHeight,behavior:'smooth'});
        })});
    },

    _getPageContent:function(){
        var MAX=3000,parts=[],seen=new Set();
        var add=function(label,text,maxLen){
            if(!text||text.length<3)return;
            var clean=text.replace(/\s+/g,' ').trim();
            if(seen.has(clean))return;seen.add(clean);
            parts.push(label+clean.substring(0,maxLen||250));
        };
        var skip=function(el){return el&&el.closest&&el.closest('#gl-agent-bubble-wrap,#ba-feature-wrap,.ba-home,.ba-panel')};
        document.querySelectorAll('h1,h2,h3,.page-title').forEach(function(el){if(!skip(el))add(el.tagName+': ',el.textContent,200)});
        document.querySelectorAll('.card,.stat-card,.widget,.bw-box').forEach(function(el){if(!skip(el)){var t=el.textContent?.replace(/\s+/g,' ').trim();if(t&&t.length>5&&t.length<500)add('CARD: ',t,400)}});
        document.querySelectorAll('table').forEach(function(tbl){if(skip(tbl))return;var rows=[];tbl.querySelectorAll('tr').forEach(function(tr,i){if(i>15)return;var cells=[];tr.querySelectorAll('th,td').forEach(function(c){cells.push(c.textContent?.trim())});if(cells.length)rows.push(cells.join(' | '))});if(rows.length)add('TABELLE:\n',rows.join('\n'),800)});
        document.querySelectorAll('p,.text-content,.description,.form-hint').forEach(function(el){if(!skip(el))add('',el.textContent,200)});
        document.querySelectorAll('.badge,.tag,.label,.status').forEach(function(el){if(!skip(el)&&el.textContent?.trim().length>1)add('STATUS: ',el.textContent,60)});
        var result=parts.filter(function(p){return p.length>0}).join('\n');
        return result.length>MAX?result.substring(0,MAX)+'\n[...]':result;
    },

    _getPageType:function(){
        var p=location.pathname;
        if(p.startsWith('/admin/courses'))return'admin_courses';
        if(p.startsWith('/admin/webinars'))return'admin_webinars';
        if(p.startsWith('/admin/members'))return'admin_members';
        if(p.startsWith('/admin/analytics'))return'admin_analytics';
        if(p.startsWith('/admin/funnels'))return'admin_funnels';
        if(p.startsWith('/admin/landing'))return'admin_landing_pages';
        if(p.startsWith('/admin/credits'))return'admin_credits';
        if(p.startsWith('/admin/settings'))return'admin_settings';
        if(p.startsWith('/admin'))return'admin_dashboard';
        if(p.startsWith('/courses'))return'course';
        if(p==='/feed')return'community';
        if(p==='/dashboard')return'member_dashboard';
        return'general';
    },

    setState:function(s){if(!this.STATES.includes(s))return;document.querySelectorAll('.ba-circle').forEach(function(c){BubbleAgent.STATES.forEach(function(st){c.classList.remove('ba-s-'+st)});c.classList.add('ba-s-'+s)});this.state=s},
    loadCoach:async function(){try{var r=await API.get('/bubble/config');if(r?.coach_name)this.coach.name=r.coach_name;if(r?.avatar_url)this.coach.avatar=r.avatar_url;if(r?.primary_color)this.coach.color=r.primary_color;if(this.coach.name){var p=this.coach.name.trim().split(/\s+/);this.coach.initials=p.length>1?(p[0][0]+p[p.length-1][0]).toUpperCase():p[0].substring(0,2).toUpperCase()}}catch(_){}},

    avatarInner:function(){
        if(this.coach.avatar)return'<img src="'+H.esc(this.coach.avatar)+'" style="width:100%;height:100%;object-fit:cover;border-radius:50%" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'"/><div class="ba-initials" style="display:none">'+H.esc(this.coach.initials)+'</div>';
        return'<div class="ba-initials"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="50%" height="50%"><path d="M12 2a7 7 0 00-7 7c0 3 2 5 4 6v3h6v-3c2-1 4-3 4-6a7 7 0 00-7-7z"/><path d="M9 21h6" stroke-linecap="round"/></svg></div>';
    },

    _homeRoute:function(){var r=State.user?.role;return r==='superadmin'?'/superadmin':r==='admin'?'/admin':'/dashboard'},
    isHomePage:function(){var p=location.pathname;return p==='/dashboard'||p==='/admin'||p==='/superadmin'},
    _hasAllWords:function(t,w){var tk=t.split(/\s+/);return w.every(function(x){return tk.some(function(y){return y.indexOf(x)!==-1})})},

    detectIntent:function(text){
        var lower=(text||'').toLowerCase().trim();
        var isKi=lower.indexOf('mit ki')!==-1||lower.indexOf('ki ')===0;
        var isMan=lower.indexOf('manuell')!==-1||lower.indexOf('selbst')!==-1||lower.indexOf('ohne ki')!==-1;
        for(var i=0;i<this.ACTION_INTENTS.length;i++){if(this._hasAllWords(lower,this.ACTION_INTENTS[i].words))return this.ACTION_INTENTS[i].action}
        if(isKi||isMan){for(var k in this.CHOICES){if(lower.indexOf(k)!==-1)return isKi?this.CHOICES[k].ki:this.CHOICES[k].manual}}
        var cw=['erstellen','anlegen','machen','bauen','create','neu','will','moechte','brauche'];
        if(cw.some(function(w){return lower.indexOf(w)!==-1})){for(var k in this.CHOICES){if(lower.indexOf(k)!==-1)return{type:'choice',key:k,choice:this.CHOICES[k]}}}
        for(var i=0;i<this.DIRECT_INTENTS.length;i++){var r=this.DIRECT_INTENTS[i];for(var j=0;j<r.keywords.length;j++){if(lower.indexOf(r.keywords[j])!==-1)return r.action}}
        return null;
    },

    _showChoice:function(msgs,ch){
        var html='<div class="ba-msg ba-msg-ai"><div style="margin-bottom:10px">Wie m&ouml;chtest du dein <strong>'+H.esc(ch.label)+'</strong> erstellen?</div><div class="ba-choice-btns"><button class="ba-choice-btn ba-choice-ki" data-action="ki">&#9889; Mit KI</button><button class="ba-choice-btn ba-choice-manual" data-action="manual">&#9998; Manuell</button></div></div>';
        if(msgs){msgs.innerHTML+=html;this._scrollToBottom(msgs)}
    },
    _bindChoiceButtons:function(msgs,cd){
        var self=this;if(!msgs)return;
        msgs.querySelectorAll('.ba-choice-btn').forEach(function(btn){btn.addEventListener('click',function(){
            var a=btn.dataset.action;var w=btn.closest('.ba-msg')?.querySelector('.ba-choice-btns');
            if(w)w.innerHTML='<span style="opacity:.5;font-size:12px">'+(a==='ki'?'&#9889; KI':'&#9998; Manuell')+'</span>';
            var intent=a==='ki'?cd.ki:cd.manual;
            if(intent.type==='wizard'){self.setState('acting');setTimeout(function(){if(typeof window[intent.fn]!=='undefined')window[intent.fn].open();self.setState('idle')},300)}
            else{self.setState('acting');setTimeout(function(){Router.navigate(intent.to)},400)}
        })});
    },

    _hideChrome:function(){
        document.querySelectorAll('.sidebar,.topbar').forEach(function(e){e.classList.add('ba-hide')});
        var main=document.querySelector('.main-content');
        if(main){main.style.marginLeft='0';main.style.width='100%';main.style.maxWidth='100%'}
    },
    _restoreChrome:function(){
        document.querySelectorAll('.sidebar,.topbar').forEach(function(e){e.classList.remove('ba-hide')});
        var main=document.querySelector('.main-content');
        if(main){main.style.marginLeft='';main.style.width='';main.style.maxWidth=''}
    },
    _setFullscreen:function(on){
        var fs=[document.querySelector('.layout'),document.querySelector('.main-content'),document.getElementById('app')];
        if(on){this._hideChrome();fs.forEach(function(e){if(e)e.classList.add('ba-fullscreen')});document.body.style.overflow='hidden';if(!document.body.classList.contains('dark')){document.body.classList.add('dark');document.documentElement.classList.add('dark');localStorage.setItem('gl_dark','1')}}
        else{fs.forEach(function(e){if(e)e.classList.remove('ba-fullscreen')});document.body.style.overflow=''}
    },

    _addBackButton:function(){
        if(document.getElementById('ba-back-btn'))return;
        var btn=document.createElement('button');btn.id='ba-back-btn';
        btn.innerHTML='<span class="ba-back-dot"></span><span>Zur Bubble</span>';
        btn.addEventListener('click',function(){Router.navigate(BubbleAgent._homeRoute())});
        document.body.appendChild(btn);
    },
    _removeBackButton:function(){document.getElementById('ba-back-btn')?.remove()},

    renderHome:function(){
        var content=document.getElementById('page-content');if(!content)return;
        this._setFullscreen(true);this._removeBackButton();
        var cn=this.coach.name||'KI-Coach',name=H.userName(State.user)||'';
        var hour=new Date().getHours(),greet=hour<12?'Guten Morgen':hour<18?'Hallo':'Guten Abend';
        var hasSR='SpeechRecognition' in window||'webkitSpeechRecognition' in window;
        var isDark=document.body.classList.contains('dark');
        content.innerHTML=
            '<div class="ba-home">'+
                '<div class="ba-topbar-home">'+
                    '<button class="ba-theme-toggle" id="ba-theme-toggle">'+(isDark?'&#9728;':'&#127769;')+'</button>'+
                    '<button class="ba-quick-toggle" id="ba-quick-toggle" title="Schnellzugriff">+</button>'+
                '</div>'+
                '<div class="ba-quick-menu ba-hidden" id="ba-quick-menu"></div>'+
                '<div class="ba-home-top">'+
                    '<div class="ba-circle ba-circle-home ba-s-idle"><div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-inner">'+this.avatarInner()+'</div></div>'+
                    '<div class="ba-greet">'+greet+(name?', '+H.esc(name):'')+'!</div>'+
                    '<div class="ba-sub">Ich bin '+H.esc(cn)+'. Was m&ouml;chtest du tun?</div>'+
                    '<div class="ba-chips" id="ba-home-chips"></div>'+
                '</div>'+
                '<div id="ba-home-messages"></div>'+
                '<div class="ba-input-wrap"><div class="ba-input-bar">'+
                    '<input id="ba-home-input" placeholder="Was soll ich tun?" autocomplete="off"/>'+
                    (hasSR?'<button class="ba-mic" id="ba-home-mic">&#127908;</button>':'')+
                    '<button class="ba-send" id="ba-home-send">&#10148;</button>'+
                '</div></div></div>';
        this.renderHomeChips();this._renderQuickMenu();this.bindHomeEvents();this.mode='home';
    },

    renderHomeChips:function(){
        var el=document.getElementById('ba-home-chips');if(!el)return;
        var role=State.user?.role,chips;
        if(role==='admin'||role==='superadmin'){
            chips=[{icon:'&#127916;',label:'Webinar',msg:'Webinar erstellen'},{icon:'&#128218;',label:'Kurs',msg:'Kurs erstellen'},{icon:'&#128202;',label:'Analytics',msg:'Analytics anzeigen'},{icon:'&#128101;',label:'Members',msg:'Mitglieder anzeigen'}];
        }else{
            chips=[{icon:'&#128218;',label:'Kurse',msg:'Zeig mir meine Kurse'},{icon:'&#128101;',label:'Community',msg:'Community &ouml;ffnen'},{icon:'&#128200;',label:'Fortschritt',msg:'Wie ist mein Fortschritt?'},{icon:'&#128161;',label:'Tipp',msg:'Gib mir einen Tipp'}];
        }
        el.innerHTML=chips.map(function(c){return'<button class="ba-chip" data-msg="'+H.esc(c.msg)+'">'+c.icon+' '+c.label+'</button>'}).join('');
    },
    _renderQuickMenu:function(){
        var el=document.getElementById('ba-quick-menu');if(!el)return;
        var role=State.user?.role;var items=(role==='admin'||role==='superadmin')?this.QUICK_ACTIONS_ADMIN:this.QUICK_ACTIONS_MEMBER;
        el.innerHTML=items.map(function(a){return'<button class="ba-qm-item" data-msg="'+H.esc(a.msg)+'">'+a.icon+'<span>'+H.esc(a.label)+'</span></button>'}).join('');
    },
    bindHomeEvents:function(){
        var self=this;
        document.getElementById('ba-home-send')?.addEventListener('click',function(){self.send(document.getElementById('ba-home-input')?.value)});
        document.getElementById('ba-home-input')?.addEventListener('keydown',function(e){if(e.key==='Enter')self.send(e.target.value)});
        document.getElementById('ba-home-chips')?.addEventListener('click',function(e){var btn=e.target.closest('.ba-chip');if(btn)self.send(btn.dataset.msg)});
        document.getElementById('ba-home-mic')?.addEventListener('click',function(){if(typeof BubbleVoice!=='undefined')BubbleVoice.toggle()});
        document.getElementById('ba-theme-toggle')?.addEventListener('click',function(){var d=document.body.classList.toggle('dark');document.documentElement.classList.toggle('dark',d);localStorage.setItem('gl_dark',d?'1':'0');this.textContent=d?'\u2600':'\uD83C\uDF19'});
        document.getElementById('ba-quick-toggle')?.addEventListener('click',function(){document.getElementById('ba-quick-menu')?.classList.toggle('ba-hidden');this.classList.toggle('ba-active')});
        document.getElementById('ba-quick-menu')?.addEventListener('click',function(e){var btn=e.target.closest('.ba-qm-item');if(!btn)return;document.getElementById('ba-quick-menu')?.classList.add('ba-hidden');document.getElementById('ba-quick-toggle')?.classList.remove('ba-active');self.send(btn.dataset.msg)});
    },

    renderFeature:function(){
        this._setFullscreen(false);this._hideChrome();this._addBackButton();
        if(document.getElementById('ba-feature-wrap'))return;
        var cn=this.coach.name||'KI-Coach',hasSR='SpeechRecognition' in window||'webkitSpeechRecognition' in window;
        var w=document.createElement('div');w.id='ba-feature-wrap';
        w.innerHTML='<div class="ba-circle ba-circle-feat ba-s-idle" id="ba-feat-circle"><div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-inner">'+this.avatarInner()+'</div></div><div class="ba-panel" id="ba-panel"><div class="ba-panel-head"><div><div class="ba-panel-name">'+H.esc(cn)+'</div><div class="ba-panel-status">Online</div></div><button class="ba-panel-close" id="ba-panel-close">&times;</button></div><div class="ba-panel-msgs" id="ba-panel-msgs"><div class="ba-msg ba-msg-ai">Wie kann ich helfen?</div></div><div class="ba-panel-input"><input id="ba-feat-input" placeholder="Frag mich..." autocomplete="off"/>'+(hasSR?'<button class="ba-mic" id="ba-feat-mic">&#127908;</button>':'')+'<button class="ba-send" id="ba-feat-send">&#10148;</button></div></div>';
        document.body.appendChild(w);this.bindFeatureEvents();this.mode='feature';
    },
    bindFeatureEvents:function(){
        var self=this;
        document.getElementById('ba-feat-circle')?.addEventListener('click',function(){self.togglePanel()});
        document.getElementById('ba-panel-close')?.addEventListener('click',function(){self.togglePanel()});
        document.getElementById('ba-feat-send')?.addEventListener('click',function(){self.send(document.getElementById('ba-feat-input')?.value)});
        document.getElementById('ba-feat-input')?.addEventListener('keydown',function(e){if(e.key==='Enter')self.send(e.target.value)});
        document.getElementById('ba-feat-mic')?.addEventListener('click',function(){if(typeof BubbleVoice!=='undefined')BubbleVoice.toggle()});
    },
    togglePanel:function(){this.panelOpen=!this.panelOpen;var p=document.getElementById('ba-panel');if(this.panelOpen){p?.classList.add('open');document.getElementById('ba-feat-input')?.focus()}else{p?.classList.remove('open')}},

    send:async function(text){
        if(!text?.trim()||this._sending)return;
        var isHome=this.mode==='home';
        var input=document.getElementById(isHome?'ba-home-input':'ba-feat-input');
        if(input)input.value='';
        var top=document.querySelector('.ba-home-top');
        if(top&&isHome)top.classList.add('ba-top-compact');

        var intent=this.detectIntent(text);
        if(intent){
            var msgs=this._getMsgs();
            if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
            this._scrollToBottom(msgs);
            if(intent.type==='choice'){this._showChoice(msgs,intent.choice);this._bindChoiceButtons(msgs,intent.choice);return}
            // KEIN setTimeout bei Actions — User-Gesture muss erhalten bleiben f&uuml;r File-Picker!
            if(intent.type==='action'){
                this.setState('acting');
                if(this.ACTIONS[intent.fn])this.ACTIONS[intent.fn]();
                return;
            }
            if(intent.type==='wizard'){if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai">KI-Wizard &ouml;ffnet... &#9889;</div>';this._scrollToBottom(msgs);this.setState('acting');setTimeout(function(){if(typeof window[intent.fn]!=='undefined')window[intent.fn].open();BubbleAgent.setState('idle')},400);return}
            if(intent.type==='route'){if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai">Navigiere... &#128640;</div>';this._scrollToBottom(msgs);this.setState('acting');setTimeout(function(){Router.navigate(intent.to)},500);return}
        }
        if(!isHome&&!this.panelOpen)this.togglePanel();
        var msgs=this._getMsgs();
        if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
        if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai ba-typing" id="ba-typ"><span></span><span></span><span></span></div>';
        this._scrollToBottom(msgs);
        this.setState('thinking');this._sending=true;
        try{
            var pageType=this._getPageType();
            var pageContent=this._getPageContent();
            var ctx={type:pageType,page:location.pathname,page_title:document.title||'',page_content:pageContent};
            var res=await API.post('/bubble/message',{message:text,context:ctx});
            document.getElementById('ba-typ')?.remove();
            if(res?.message){
                this.setState('speaking');
                var html=typeof renderMarkdown==='function'?renderMarkdown(res.message):H.esc(res.message);
                if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai">'+html+'</div>';
                this._scrollToBottom(msgs);
                setTimeout(function(){BubbleAgent.setState('idle')},2000);
            }else{
                if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai" style="opacity:.5">Keine Antwort.</div>';
                this._scrollToBottom(msgs);this.setState('idle');
            }
        }catch(e){document.getElementById('ba-typ')?.remove();this.setState('idle')}
        this._sending=false;
    },

    addMessage:function(html,type){var msgs=this._getMsgs();if(!msgs)return null;var div=document.createElement('div');div.className='ba-msg ba-msg-'+type;div.innerHTML=html;msgs.appendChild(div);this._scrollToBottom(msgs);return div},
    destroy:function(){if(typeof BubbleVoice!=='undefined')BubbleVoice.stop?.();document.getElementById('ba-feature-wrap')?.remove();this._removeBackButton();this._restoreChrome();this._setFullscreen(false);this.initialized=false;this.panelOpen=false;this.mode='feature';this.state='idle'},

    checkRoute:async function(){
        var path=location.pathname,isAuth=!!State.token;
        var isPublic=['/login','/register','/signup','/forgot-password','/reset-password','/guest'].includes(path);
        var isHidden=['/onboarding','/chat'].includes(path)||path.startsWith('/spaces');
        if(isAuth&&!isPublic&&!isHidden){
            if(!this.initialized){await this.loadCoach();this.initialized=true}
            if(this.isHomePage()){document.getElementById('ba-feature-wrap')?.remove();this.panelOpen=false;this.renderHome()}
            else{this.renderFeature()}
        }else{this.destroy()}
    }
};
var _origResolve2=Router.resolve.bind(Router);
Router.resolve=async function(){await _origResolve2();BubbleAgent.checkRoute()};
