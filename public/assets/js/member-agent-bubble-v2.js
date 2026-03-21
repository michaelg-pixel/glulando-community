/**
 * glulando — Agent Bubble v3.3 — Nav-Intent, Dark Toggle, Voice Anim
 */
const BubbleAgent = {
    state:'idle',mode:'feature',panelOpen:false,initialized:false,_sending:false,
    coach:{name:null,avatar:null,color:null,initials:'KI'},
    STATES:['idle','listening','thinking','planning','speaking','acting','success','proactive'],

    // Navigation intents — Keyword → Route
    NAV_INTENTS: {
        '/admin/webinar-wizard':['webinar erstellen','neues webinar','webinar anlegen','create webinar'],
        '/admin/course-wizard':['kurs erstellen','neuen kurs','kurs anlegen','create course'],
        '/admin/landing-pages':['landing page','landingpage erstellen'],
        '/admin/vsl-wizard':['vsl erstellen','neues vsl'],
        '/admin/funnels':['funnel erstellen','neuen funnel','funnel anlegen'],
        '/admin/members':['mitglieder','zeig mir meine mitglieder','member liste'],
        '/admin/analytics':['analytics','statistiken','community-statistiken'],
        '/admin/courses':['zeig mir meine kurse','meine kurse','kurse anzeigen'],
        '/feed':['community','oeffne die community','community feed'],
        '/courses':['zeig mir kurse','kurse entdecken'],
        '/admin/rag':['wissensdatenbank','rag','knowledge base'],
        '/admin/content':['contentflow','content plan','content kalender'],
    },

    setState(s){if(!this.STATES.includes(s))return;document.querySelectorAll('.ba-circle').forEach(function(c){BubbleAgent.STATES.forEach(function(st){c.classList.remove('ba-s-'+st)});c.classList.add('ba-s-'+s)});this.state=s},

    async loadCoach(){try{var r=await API.get('/bubble/config');if(r?.coach_name)this.coach.name=r.coach_name;if(r?.avatar_url)this.coach.avatar=r.avatar_url;if(r?.primary_color)this.coach.color=r.primary_color;if(this.coach.name){var parts=this.coach.name.trim().split(/\s+/);this.coach.initials=parts.length>1?(parts[0][0]+parts[parts.length-1][0]).toUpperCase():parts[0].substring(0,2).toUpperCase()}}catch(_){}},

    avatarInner(){if(this.coach.avatar){return'<img src="'+H.esc(this.coach.avatar)+'" style="width:100%;height:100%;object-fit:cover;border-radius:50%" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'"/><div class="ba-initials" style="display:none">'+H.esc(this.coach.initials)+'</div>'}return'<div class="ba-initials">'+H.esc(this.coach.initials)+'</div>'},

    isHomePage(){var p=location.pathname;return p==='/dashboard'||p==='/admin'||p==='/superadmin'},

    // Check if text is a navigation command — returns route or null
    detectNavIntent(text){
        var lower=(text||'').toLowerCase().trim();
        for(var route in this.NAV_INTENTS){
            var keywords=this.NAV_INTENTS[route];
            for(var i=0;i<keywords.length;i++){if(lower.indexOf(keywords[i])!==-1)return route}
        }
        return null;
    },

    _setFullscreen(on){
        var els=[document.querySelector('.sidebar'),document.querySelector('.topbar')];
        var containers=[document.querySelector('.layout'),document.querySelector('.main-content'),document.getElementById('app')];
        if(on){
            els.forEach(function(e){if(e)e.classList.add('ba-hide')});
            containers.forEach(function(e){if(e)e.classList.add('ba-fullscreen')});
            document.body.style.overflow='hidden';
            // Force dark mode on home
            if(!document.body.classList.contains('dark')){document.body.classList.add('dark');document.documentElement.classList.add('dark');localStorage.setItem('gl_dark','1')}
        } else {
            els.forEach(function(e){if(e)e.classList.remove('ba-hide')});
            containers.forEach(function(e){if(e)e.classList.remove('ba-fullscreen')});
            document.body.style.overflow='';
        }
    },

    renderHome(){
        var content=document.getElementById('page-content');if(!content)return;
        this._setFullscreen(true);
        var cn=this.coach.name||'KI-Coach',name=H.userName(State.user)||'';
        var hour=new Date().getHours();
        var greet=hour<12?'Guten Morgen':hour<18?'Hallo':'Guten Abend';
        var hasSR='SpeechRecognition' in window||'webkitSpeechRecognition' in window;
        var isDark=document.body.classList.contains('dark');

        content.innerHTML=
            '<div class="ba-home">'+
                '<button class="ba-theme-toggle" id="ba-theme-toggle" title="Dark/Light Mode">'+(isDark?'&#9728;':'&#127769;')+'</button>'+
                '<div class="ba-home-top">'+
                    '<div class="ba-circle ba-circle-home ba-s-idle">'+
                        '<div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-wave"></div>'+
                        '<div class="ba-inner">'+this.avatarInner()+'</div>'+
                    '</div>'+
                    '<div class="ba-greet">'+greet+(name?', '+H.esc(name):'')+'!</div>'+
                    '<div class="ba-sub">Ich bin '+H.esc(cn)+'. Was moechtest du tun?</div>'+
                    '<div class="ba-chips" id="ba-home-chips"></div>'+
                '</div>'+
                '<div id="ba-home-messages"></div>'+
                '<div class="ba-input-wrap"><div class="ba-input-bar">'+
                    '<input id="ba-home-input" placeholder="Was soll ich tun?" autocomplete="off"/>'+
                    (hasSR?'<button class="ba-mic" id="ba-home-mic" title="Spracheingabe">&#127908;</button>':'')+
                    '<button class="ba-send" id="ba-home-send">&#10148;</button>'+
                '</div></div>'+
            '</div>';

        this.renderHomeChips();this.bindHomeEvents();this.mode='home';
    },

    renderHomeChips(){
        var el=document.getElementById('ba-home-chips');if(!el)return;
        var role=State.user?.role,chips;
        if(role==='admin'||role==='superadmin'){
            chips=[{icon:'&#128202;',label:'Analytics',msg:'Zeig mir Analytics'},{icon:'&#128101;',label:'Members',msg:'Zeig mir meine Mitglieder'},{icon:'&#127916;',label:'Webinar',msg:'Ich will ein Webinar erstellen'},{icon:'&#128218;',label:'Kurs',msg:'Ich will einen Kurs erstellen'}];
        } else {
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
        document.getElementById('ba-theme-toggle')?.addEventListener('click',function(){
            var isDark=document.body.classList.toggle('dark');
            document.documentElement.classList.toggle('dark',isDark);
            localStorage.setItem('gl_dark',isDark?'1':'0');
            this.textContent=isDark?'\u2600':'\uD83C\uDF19';
            if(State)State.darkMode=isDark;
        });
    },

    renderFeature(){
        this._setFullscreen(false);
        if(document.getElementById('ba-feature-wrap'))return;
        var cn=this.coach.name||'KI-Coach';
        var hasSR='SpeechRecognition' in window||'webkitSpeechRecognition' in window;
        var wrap=document.createElement('div');wrap.id='ba-feature-wrap';
        wrap.innerHTML=
            '<div class="ba-circle ba-circle-feat ba-s-idle" id="ba-feat-circle"><div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-wave"></div><div class="ba-inner">'+this.avatarInner()+'</div></div>'+
            '<div class="ba-panel" id="ba-panel"><div class="ba-panel-head"><div><div class="ba-panel-name">'+H.esc(cn)+'</div><div class="ba-panel-status">Online</div></div><button class="ba-panel-close" id="ba-panel-close">&times;</button></div>'+
            '<div class="ba-panel-msgs" id="ba-panel-msgs"><div class="ba-msg ba-msg-ai">Wie kann ich dir helfen?</div></div>'+
            '<div class="ba-panel-input"><input id="ba-feat-input" placeholder="Frag mich was..." autocomplete="off"/>'+(hasSR?'<button class="ba-mic" id="ba-feat-mic">&#127908;</button>':'')+'<button class="ba-send" id="ba-feat-send">&#10148;</button></div></div>';
        document.body.appendChild(wrap);this.bindFeatureEvents();this.mode='feature';
    },

    bindFeatureEvents(){
        var self=this;
        document.getElementById('ba-feat-circle')?.addEventListener('click',function(){self.togglePanel()});
        document.getElementById('ba-panel-close')?.addEventListener('click',function(){self.togglePanel()});
        document.getElementById('ba-feat-send')?.addEventListener('click',function(){self.send(document.getElementById('ba-feat-input')?.value)});
        document.getElementById('ba-feat-input')?.addEventListener('keydown',function(e){if(e.key==='Enter')self.send(e.target.value)});
        document.getElementById('ba-feat-mic')?.addEventListener('click',function(){if(typeof BubbleVoice!=='undefined')BubbleVoice.toggle()});
    },

    togglePanel(){
        this.panelOpen=!this.panelOpen;var panel=document.getElementById('ba-panel');
        if(this.panelOpen){panel?.classList.add('open');document.getElementById('ba-feat-input')?.focus()}
        else{panel?.classList.remove('open')}
    },

    async send(text){
        if(!text?.trim()||this._sending)return;
        var isHome=this.mode==='home';
        var input=document.getElementById(isHome?'ba-home-input':'ba-feat-input');
        if(input)input.value='';

        // Navigation intent? → Navigate directly
        var navRoute=this.detectNavIntent(text);
        if(navRoute){
            if(isHome){
                var msgs=document.getElementById('ba-home-messages');
                if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
                if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai">Wird geoeffnet...</div>';
            }
            this.setState('acting');
            setTimeout(function(){Router.navigate(navRoute)},600);
            return;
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
            if(res?.message){
                this.setState('speaking');
                var html=typeof renderMarkdown==='function'?renderMarkdown(res.message):H.esc(res.message);
                if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai">'+html+'</div>';
                if(res.mood&&typeof BubbleMood!=='undefined')BubbleMood.show(res.mood);
                if(msgs)msgs.scrollTop=msgs.scrollHeight;
                setTimeout(function(){BubbleAgent.setState('idle')},2000);
            }else{
                if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai" style="opacity:.5">Keine Antwort.</div>';
                this.setState('idle');
            }
        }catch(e){document.getElementById('ba-typ')?.remove();this.setState('idle')}
        this._sending=false;
    },

    addMessage(html,type){
        var msgs=this.mode==='home'?document.getElementById('ba-home-messages'):document.getElementById('ba-panel-msgs');
        if(!msgs)return null;
        var div=document.createElement('div');div.className='ba-msg ba-msg-'+type;div.innerHTML=html;
        msgs.appendChild(div);return div;
    },

    destroy(){
        if(typeof BubbleVoice!=='undefined')BubbleVoice.stop?.();
        document.getElementById('ba-feature-wrap')?.remove();
        this._setFullscreen(false);
        this.initialized=false;this.panelOpen=false;this.mode='feature';this.state='idle';
    },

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
