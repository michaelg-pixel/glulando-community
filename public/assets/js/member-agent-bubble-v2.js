/**
 * glulando — Agent Bubble v3.4 — Wizard-Overlays, Immersive Feature Mode
 */
const BubbleAgent = {
    state:'idle',mode:'feature',panelOpen:false,initialized:false,_sending:false,
    coach:{name:null,avatar:null,color:null,initials:'KI'},
    STATES:['idle','listening','thinking','planning','speaking','acting','success','proactive'],

    // Intent → action (wizard = overlay, route = navigate)
    INTENTS:{
        'webinar erstellen':{type:'wizard',fn:'WebinarWizard'},
        'neues webinar':{type:'wizard',fn:'WebinarWizard'},
        'create webinar':{type:'wizard',fn:'WebinarWizard'},
        'kurs erstellen':{type:'wizard',fn:'CourseWizard'},
        'neuen kurs':{type:'wizard',fn:'CourseWizard'},
        'create course':{type:'wizard',fn:'CourseWizard'},
        'vsl erstellen':{type:'wizard',fn:'VslWizard'},
        'neues vsl':{type:'wizard',fn:'VslWizard'},
        'landing page erstellen':{type:'wizard',fn:'LandingWizard'},
        'mitglieder':{type:'route',to:'/admin/members'},
        'zeig mir meine mitglieder':{type:'route',to:'/admin/members'},
        'analytics':{type:'route',to:'/admin/analytics'},
        'statistiken':{type:'route',to:'/admin/analytics'},
        'zeig mir meine kurse':{type:'route',to:'/admin/courses'},
        'meine kurse':{type:'route',to:'/admin/courses'},
        'community':{type:'route',to:'/feed'},
        'oeffne die community':{type:'route',to:'/feed'},
        'wissensdatenbank':{type:'route',to:'/admin/rag'},
        'contentflow':{type:'route',to:'/admin/content'},
        'content plan':{type:'route',to:'/admin/content'},
        'webinare anzeigen':{type:'route',to:'/admin/webinars'},
        'meine webinare':{type:'route',to:'/admin/webinars'},
        'einstellungen':{type:'route',to:'/admin/settings'},
        'credits':{type:'route',to:'/admin/credits'},
        'bubble einstellungen':{type:'route',to:'/admin/bubble-settings'},
        'support':{type:'route',to:'/admin/support'},
    },

    setState(s){if(!this.STATES.includes(s))return;document.querySelectorAll('.ba-circle').forEach(function(c){BubbleAgent.STATES.forEach(function(st){c.classList.remove('ba-s-'+st)});c.classList.add('ba-s-'+s)});this.state=s},
    async loadCoach(){try{var r=await API.get('/bubble/config');if(r?.coach_name)this.coach.name=r.coach_name;if(r?.avatar_url)this.coach.avatar=r.avatar_url;if(r?.primary_color)this.coach.color=r.primary_color;if(this.coach.name){var p=this.coach.name.trim().split(/\s+/);this.coach.initials=p.length>1?(p[0][0]+p[p.length-1][0]).toUpperCase():p[0].substring(0,2).toUpperCase()}}catch(_){}},

    avatarInner(){
        if(this.coach.avatar){return'<img src="'+H.esc(this.coach.avatar)+'" style="width:100%;height:100%;object-fit:cover;border-radius:50%" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'"/><div class="ba-initials" style="display:none">'+H.esc(this.coach.initials)+'</div>'}
        // KI-Look: SVG brain icon als Fallback
        return '<div class="ba-initials"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="50%" height="50%"><path d="M12 2a7 7 0 00-7 7c0 3 2 5 4 6v3h6v-3c2-1 4-3 4-6a7 7 0 00-7-7z"/><path d="M9 21h6" stroke-linecap="round"/><path d="M10 17v-2M14 17v-2" stroke-linecap="round" opacity=".5"/></svg></div>';
    },

    isHomePage(){var p=location.pathname;return p==='/dashboard'||p==='/admin'||p==='/superadmin'},

    detectIntent(text){
        var lower=(text||'').toLowerCase().trim();
        for(var key in this.INTENTS){if(lower.indexOf(key)!==-1)return this.INTENTS[key]}
        return null;
    },

    _setFullscreen(on){
        var hide=[document.querySelector('.sidebar'),document.querySelector('.topbar')];
        var fs=[document.querySelector('.layout'),document.querySelector('.main-content'),document.getElementById('app')];
        if(on){hide.forEach(function(e){if(e)e.classList.add('ba-hide')});fs.forEach(function(e){if(e)e.classList.add('ba-fullscreen')});document.body.style.overflow='hidden';if(!document.body.classList.contains('dark')){document.body.classList.add('dark');document.documentElement.classList.add('dark');localStorage.setItem('gl_dark','1')}}
        else{hide.forEach(function(e){if(e)e.classList.remove('ba-hide')});fs.forEach(function(e){if(e)e.classList.remove('ba-fullscreen')});document.body.style.overflow=''}
    },

    renderHome(){
        var content=document.getElementById('page-content');if(!content)return;
        this._setFullscreen(true);
        var cn=this.coach.name||'KI-Coach',name=H.userName(State.user)||'';
        var hour=new Date().getHours(),greet=hour<12?'Guten Morgen':hour<18?'Hallo':'Guten Abend';
        var hasSR='SpeechRecognition' in window||'webkitSpeechRecognition' in window;
        var isDark=document.body.classList.contains('dark');
        content.innerHTML=
            '<div class="ba-home">'+
                '<button class="ba-theme-toggle" id="ba-theme-toggle" title="Dark/Light">'+(isDark?'&#9728;':'&#127769;')+'</button>'+
                '<div class="ba-home-top">'+
                    '<div class="ba-circle ba-circle-home ba-s-idle"><div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-inner">'+this.avatarInner()+'</div></div>'+
                    '<div class="ba-greet">'+greet+(name?', '+H.esc(name):'')+'!</div>'+
                    '<div class="ba-sub">Ich bin '+H.esc(cn)+'. Was moechtest du tun?</div>'+
                    '<div class="ba-chips" id="ba-home-chips"></div>'+
                '</div>'+
                '<div id="ba-home-messages"></div>'+
                '<div class="ba-input-wrap"><div class="ba-input-bar">'+
                    '<input id="ba-home-input" placeholder="Was soll ich tun?" autocomplete="off"/>'+
                    (hasSR?'<button class="ba-mic" id="ba-home-mic" title="Spracheingabe">&#127908;</button>':'')+
                    '<button class="ba-send" id="ba-home-send">&#10148;</button>'+
                '</div></div></div>';
        this.renderHomeChips();this.bindHomeEvents();this.mode='home';
    },

    renderHomeChips(){
        var el=document.getElementById('ba-home-chips');if(!el)return;
        var role=State.user?.role,chips;
        if(role==='admin'||role==='superadmin'){
            chips=[{icon:'&#127916;',label:'Webinar',msg:'Ich will ein Webinar erstellen'},{icon:'&#128218;',label:'Kurs',msg:'Ich will einen Kurs erstellen'},{icon:'&#128202;',label:'Analytics',msg:'Zeig mir Analytics'},{icon:'&#128101;',label:'Members',msg:'Zeig mir meine Mitglieder'}];
        }else{
            chips=[{icon:'&#128218;',label:'Kurse',msg:'Zeig mir meine Kurse'},{icon:'&#128101;',label:'Community',msg:'Oeffne die Community'},{icon:'&#128200;',label:'Fortschritt',msg:'Wie ist mein Fortschritt?'},{icon:'&#128161;',label:'Tipp',msg:'Gib mir einen Tipp fuer heute'}];
        }
        el.innerHTML=chips.map(function(c){return'<button class="ba-chip" data-msg="'+H.esc(c.msg)+'">'+c.icon+' '+c.label+'</button>'}).join('');
    },

    bindHomeEvents(){
        var self=this;
        document.getElementById('ba-home-send')?.addEventListener('click',function(){self.send(document.getElementById('ba-home-input')?.value)});
        document.getElementById('ba-home-input')?.addEventListener('keydown',function(e){if(e.key==='Enter')self.send(e.target.value)});
        document.getElementById('ba-home-chips')?.addEventListener('click',function(e){var btn=e.target.closest('.ba-chip');if(btn)self.send(btn.dataset.msg)});
        document.getElementById('ba-home-mic')?.addEventListener('click',function(){if(typeof BubbleVoice!=='undefined')BubbleVoice.toggle()});
        document.getElementById('ba-theme-toggle')?.addEventListener('click',function(){var d=document.body.classList.toggle('dark');document.documentElement.classList.toggle('dark',d);localStorage.setItem('gl_dark',d?'1':'0');this.textContent=d?'\u2600':'\uD83C\uDF19';if(State)State.darkMode=d});
    },

    renderFeature(){
        this._setFullscreen(false);
        if(document.getElementById('ba-feature-wrap'))return;
        var cn=this.coach.name||'KI-Coach';
        var hasSR='SpeechRecognition' in window||'webkitSpeechRecognition' in window;
        var w=document.createElement('div');w.id='ba-feature-wrap';
        w.innerHTML='<div class="ba-circle ba-circle-feat ba-s-idle" id="ba-feat-circle"><div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-inner">'+this.avatarInner()+'</div></div><div class="ba-panel" id="ba-panel"><div class="ba-panel-head"><div><div class="ba-panel-name">'+H.esc(cn)+'</div><div class="ba-panel-status">Online</div></div><button class="ba-panel-close" id="ba-panel-close">&times;</button></div><div class="ba-panel-msgs" id="ba-panel-msgs"><div class="ba-msg ba-msg-ai">Wie kann ich helfen?</div></div><div class="ba-panel-input"><input id="ba-feat-input" placeholder="Frag mich..." autocomplete="off"/>'+(hasSR?'<button class="ba-mic" id="ba-feat-mic">&#127908;</button>':'')+'<button class="ba-send" id="ba-feat-send">&#10148;</button></div></div>';
        document.body.appendChild(w);this.bindFeatureEvents();this.mode='feature';
    },

    bindFeatureEvents(){
        var self=this;
        document.getElementById('ba-feat-circle')?.addEventListener('click',function(){self.togglePanel()});
        document.getElementById('ba-panel-close')?.addEventListener('click',function(){self.togglePanel()});
        document.getElementById('ba-feat-send')?.addEventListener('click',function(){self.send(document.getElementById('ba-feat-input')?.value)});
        document.getElementById('ba-feat-input')?.addEventListener('keydown',function(e){if(e.key==='Enter')self.send(e.target.value)});
        document.getElementById('ba-feat-mic')?.addEventListener('click',function(){if(typeof BubbleVoice!=='undefined')BubbleVoice.toggle()});
    },

    togglePanel(){this.panelOpen=!this.panelOpen;var p=document.getElementById('ba-panel');if(this.panelOpen){p?.classList.add('open');document.getElementById('ba-feat-input')?.focus()}else{p?.classList.remove('open')}},

    async send(text){
        if(!text?.trim()||this._sending)return;
        var isHome=this.mode==='home';
        var input=document.getElementById(isHome?'ba-home-input':'ba-feat-input');
        if(input)input.value='';

        // Intent detection
        var intent=this.detectIntent(text);
        if(intent){
            var msgs=document.getElementById(isHome?'ba-home-messages':'ba-panel-msgs');
            if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';

            if(intent.type==='wizard'){
                if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai">Wird geoeffnet... &#9889;</div>';
                this.setState('acting');
                var fn=intent.fn;
                setTimeout(function(){
                    if(typeof window[fn]!=='undefined'&&typeof window[fn].open==='function'){window[fn].open()}
                    else{Toast?.error?.('Wizard nicht verfuegbar');BubbleAgent.setState('idle')}
                },400);
                return;
            }
            if(intent.type==='route'){
                if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai">Navigiere... &#128640;</div>';
                this.setState('acting');
                setTimeout(function(){Router.navigate(intent.to)},500);
                return;
            }
        }

        if(!isHome&&!this.panelOpen)this.togglePanel();
        var msgs=document.getElementById(isHome?'ba-home-messages':'ba-panel-msgs');
        if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
        if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai ba-typing" id="ba-typ"><span></span><span></span><span></span></div>';
        if(msgs)msgs.scrollTop=msgs.scrollHeight;
        this.setState('thinking');this._sending=true;
        try{
            var ctx={type:isHome?'dashboard':'general',page:location.pathname,page_title:document.title,page_content:''};
            var res=await API.post('/bubble/message',{message:text,context:ctx});
            document.getElementById('ba-typ')?.remove();
            if(res?.message){this.setState('speaking');var html=typeof renderMarkdown==='function'?renderMarkdown(res.message):H.esc(res.message);if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai">'+html+'</div>';if(res.mood&&typeof BubbleMood!=='undefined')BubbleMood.show(res.mood);if(msgs)msgs.scrollTop=msgs.scrollHeight;setTimeout(function(){BubbleAgent.setState('idle')},2000)}
            else{if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai" style="opacity:.5">Keine Antwort.</div>';this.setState('idle')}
        }catch(e){document.getElementById('ba-typ')?.remove();this.setState('idle')}
        this._sending=false;
    },

    addMessage(html,type){var msgs=this.mode==='home'?document.getElementById('ba-home-messages'):document.getElementById('ba-panel-msgs');if(!msgs)return null;var div=document.createElement('div');div.className='ba-msg ba-msg-'+type;div.innerHTML=html;msgs.appendChild(div);return div},

    destroy(){if(typeof BubbleVoice!=='undefined')BubbleVoice.stop?.();document.getElementById('ba-feature-wrap')?.remove();this._setFullscreen(false);this.initialized=false;this.panelOpen=false;this.mode='feature';this.state='idle'},

    async checkRoute(){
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
