/**
 * glulando — Bubble Navigation Patch v1.0
 * Erweitert Intent-Erkennung + Kategorien-Picker bei generischem "erstellen"
 * Erkennt: Page Builder, erstellen ohne Ziel, alle Feature-Seiten
 */
(function(){
    if(typeof BubbleAgent==='undefined')return;

    // === Erweiterte Keywords fuer DIRECT_INTENTS ===
    var extraIntents=[
        {keywords:['page builder','pagebuilder','seitenbuilder','seiten builder','seiten-editor','seiteneditor'],action:{type:'route',to:'/admin/landing-pages'}},
        {keywords:['seite erstellen','seite bauen','neue seite'],action:{type:'choice_create'}},
        {keywords:['landing erstellen','landing bauen','neue landing'],action:{type:'choice',key:'landing page',choice:BubbleAgent.CHOICES['landing page']}},
        {keywords:['neuen funnel','funnel bauen','funnel anlegen','sales funnel'],action:{type:'choice',key:'funnel',choice:BubbleAgent.CHOICES['funnel']}},
        {keywords:['neuen kurs','kurs bauen','kurs anlegen','online kurs','onlinekurs'],action:{type:'choice',key:'kurs',choice:BubbleAgent.CHOICES['kurs']}},
        {keywords:['neues webinar','webinar bauen','webinar anlegen','live webinar'],action:{type:'choice',key:'webinar',choice:BubbleAgent.CHOICES['webinar']}},
        {keywords:['neues vsl','vsl bauen','vsl anlegen','video sales letter'],action:{type:'choice',key:'vsl',choice:BubbleAgent.CHOICES['vsl']}},
        {keywords:['autopilot','auto pilot','automatisierung'],action:{type:'route',to:'/admin/autopilot'}},
        {keywords:['tools','ki-tools','ki tools','meine tools'],action:{type:'route',to:'/admin/tools'}},
        {keywords:['plan','abo','subscription','mein plan'],action:{type:'route',to:'/admin/plan'}},
        {keywords:['zertifikate','certificate','zertifikat'],action:{type:'route',to:'/admin/certificates'}},
        {keywords:['onboarding','willkommen','welcome'],action:{type:'route',to:'/admin/onboarding'}},
        {keywords:['chatrooms','chat rooms','chatraum'],action:{type:'route',to:'/chat'}},
        {keywords:['lp-builder','lp builder','builder oeffnen'],action:{type:'route',to:'/admin/landing-pages'}},
    ];
    BubbleAgent.DIRECT_INTENTS=BubbleAgent.DIRECT_INTENTS.concat(extraIntents);

    // === Kategorien-Picker HTML ===
    function showCreatePicker(msgs){
        var cats=[
            {icon:'&#128196;',label:'Landing Page',msg:'Landing Page erstellen',desc:'Salespage, Opt-in, Danke-Seite'},
            {icon:'&#128279;',label:'Funnel',msg:'Funnel erstellen',desc:'Verkaufstrichter mit Automatisierung'},
            {icon:'&#128218;',label:'Videokurs',msg:'Kurs erstellen',desc:'Online-Kurs mit Lektionen'},
            {icon:'&#127916;',label:'Webinar',msg:'Webinar erstellen',desc:'Live oder Evergreen Webinar'},
            {icon:'&#127910;',label:'VSL',msg:'VSL erstellen',desc:'Video Sales Letter Seite'},
            {icon:'&#128232;',label:'E-Mail Sequenz',msg:'E-Mail Sequenz erstellen',desc:'Automatisierte E-Mails'},
            {icon:'&#128290;',label:'Quiz',msg:'Quiz erstellen',desc:'Interaktives Quiz'},
        ];
        var html='<div class="ba-msg ba-msg-ai"><div style="margin-bottom:10px;font-weight:600">Was m&ouml;chtest du erstellen?</div><div class="ba-create-grid">';
        cats.forEach(function(c){
            html+='<button class="ba-create-card" data-msg="'+H.esc(c.msg)+'"><span class="ba-cc-icon">'+c.icon+'</span><span class="ba-cc-label">'+H.esc(c.label)+'</span><span class="ba-cc-desc">'+H.esc(c.desc)+'</span></button>';
        });
        html+='</div></div>';
        if(msgs){msgs.innerHTML+=html;BubbleAgent._scrollToBottom(msgs)}
        // Bind clicks
        setTimeout(function(){
            msgs?.querySelectorAll('.ba-create-card').forEach(function(btn){
                btn.addEventListener('click',function(){
                    var w=btn.closest('.ba-msg');
                    if(w){var g=w.querySelector('.ba-create-grid');if(g)g.innerHTML='<span style="opacity:.5;font-size:13px">&#10004; '+btn.querySelector('.ba-cc-label')?.textContent+'</span>'}
                    BubbleAgent.send(btn.dataset.msg);
                });
            });
        },50);
    }

    // === CSS fuer Kategorien-Grid ===
    var style=document.createElement('style');
    style.id='ba-nav-patch-css';
    style.textContent=
        '.ba-create-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}'+
        '.ba-create-card{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:10px;padding:10px;text-align:left;cursor:pointer;transition:all .2s;display:flex;flex-direction:column;gap:3px}'+
        '.ba-create-card:hover,.ba-create-card:active{background:rgba(255,255,255,.12);border-color:var(--ba-accent,#6366f1);transform:scale(1.02)}'+
        '.ba-cc-icon{font-size:20px;line-height:1}'+
        '.ba-cc-label{font-size:13px;font-weight:600;color:#fff}'+
        '.ba-cc-desc{font-size:11px;opacity:.55;line-height:1.3}'+
        '@media(max-width:400px){.ba-create-grid{grid-template-columns:1fr 1fr;gap:6px}.ba-create-card{padding:8px}}'+
        /* Light mode */
        'body:not(.dark) .ba-create-card{background:rgba(0,0,0,.04);border-color:rgba(0,0,0,.1)}'+
        'body:not(.dark) .ba-create-card:hover{background:rgba(0,0,0,.08)}'+
        'body:not(.dark) .ba-cc-label{color:#1a1a2e}';
    document.head.appendChild(style);

    // === Hook detectIntent fuer generisches "erstellen" ===
    var _origDetect=BubbleAgent.detectIntent.bind(BubbleAgent);
    BubbleAgent.detectIntent=function(text){
        var lower=(text||'').toLowerCase().trim();

        // Erst extra-Intents pruefen
        for(var i=0;i<extraIntents.length;i++){
            var r=extraIntents[i];
            for(var j=0;j<r.keywords.length;j++){
                if(lower.indexOf(r.keywords[j])!==-1){
                    return r.action;
                }
            }
        }

        // Generisches "erstellen" ohne konkretes Ziel -> Picker
        var createWords=['erstellen','anlegen','bauen','erzeugen','generieren','create','was erstellen','was bauen','was anlegen','etwas erstellen','neues erstellen','neu erstellen','ich will erstellen','will erstellen'];
        var hasCreate=createWords.some(function(w){return lower.indexOf(w)!==-1});
        if(hasCreate){
            // Pruefen ob KEIN konkretes Ziel (webinar, kurs, etc) enthalten
            var targets=['webinar','kurs','course','vsl','landing','funnel','page','seite','quiz','email','e-mail'];
            var hasTarget=targets.some(function(t){return lower.indexOf(t)!==-1});
            if(!hasTarget)return{type:'choice_create'};
        }

        // Original detectIntent
        return _origDetect(text);
    };

    // === Hook send fuer choice_create ===
    var _origSend=BubbleAgent.send;
    BubbleAgent.send=async function(text){
        if(!text?.trim()||this._sending)return;
        var intent=this.detectIntent(text);
        if(intent&&intent.type==='choice_create'){
            var msgs=this._getMsgs();
            var top=document.querySelector('.ba-home-top');
            if(top&&this.mode==='home')top.classList.add('ba-top-compact');
            if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
            this._scrollToBottom(msgs);
            showCreatePicker(msgs);
            return;
        }
        return _origSend.call(this,text);
    };
})();
