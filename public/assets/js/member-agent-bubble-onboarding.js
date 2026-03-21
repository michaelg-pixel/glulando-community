/**
 * glulando — Bubble Onboarding Guide v2.0
 * v2.0: Umfassende Feature-Tour fuer Admins (alle Glulando-Features)
 *       Kompakte Mobile-Variante, Member-Variante beibehalten
 */
const BubbleOnboarding = {
    KEY: 'ba_onboarded_v3',
    _timeout: null,
    _step: 0,
    _running: false,

    _isMobile(){ return window.innerWidth <= 768; },

    STEPS_ADMIN: [
        {delay:2000,msg:'Willkommen bei <strong>Glulando</strong>! &#128075; Ich bin deine KI-Bubble &mdash; dein pers&ouml;nlicher Assistent f&uuml;r alles auf der Plattform.',type:'ai'},
        {delay:4000,msg:'&#127916; <strong>Content erstellen:</strong> Erstelle <em>Videokurse</em>, <em>Webinare</em> und <em>VSLs</em> &mdash; komplett mit KI-Wizard oder manuell. Sag einfach z.B. <em>&quot;Webinar erstellen&quot;</em>.',type:'ai'},
        {delay:4500,msg:'&#128196; <strong>Marketing &amp; Funnels:</strong> Baue <em>Landing Pages</em> mit Drag &amp; Drop, erstelle <em>Verkaufsfunnels</em> mit E-Mail-, Push- und Telefonie-Automationen.',type:'ai'},
        {delay:4500,msg:'&#128101; <strong>Community:</strong> Deine Members interagieren in <em>Spaces</em>, im <em>Feed</em> und in <em>Chat-R&auml;umen</em>. Mit <em>Gamification</em> (Punkte, Badges, Levels) h&auml;ltst du sie motiviert.',type:'ai'},
        {delay:4500,msg:'&#129302; <strong>KI-Power:</strong> Die <em>Wissensdatenbank (RAG)</em> trainiert deinen KI-Coach mit deinem Wissen. <em>ContentFlow</em> plant und erstellt automatisch Social-Media-Inhalte.',type:'ai'},
        {delay:4000,msg:'&#128202; <strong>Analytics &amp; Credits:</strong> Verfolge Member-Aktivit&auml;t, Umsatz und Engagement in Echtzeit. Das Credit-System monetarisiert KI-Nutzung automatisch.',type:'ai'},
        {delay:4000,msg:'&#127912; <strong>Branding:</strong> Custom Domain, Logo, Farben, Dark Mode &mdash; deine Community tr&auml;gt deine Marke. Sogar diese Bubble kannst du unter <em>Bubble Settings</em> anpassen.',type:'ai'},
        {delay:3500,msg:'Tippe einfach was du brauchst oder nutze das <strong>+</strong> oben rechts f&uuml;r Schnellzugriffe. Jede Seite kannst du auf die Startseite <strong>pinnen</strong>. &#128640;',type:'ai',highlight:'quick'},
    ],
    STEPS_ADMIN_MOBILE: [
        {delay:2000,msg:'Willkommen bei <strong>Glulando</strong>! &#128075; Ich bin deine KI-Bubble.',type:'ai'},
        {delay:3500,msg:'&#127916; Erstelle <em>Videokurse</em>, <em>Webinare</em>, <em>VSLs</em> und <em>Landing Pages</em> &mdash; mit KI oder manuell.',type:'ai'},
        {delay:3500,msg:'&#128279; Baue <em>Funnels</em> mit E-Mail, Push &amp; Telefonie. Deine <em>Community</em> lebt in Spaces, Feed &amp; Chat.',type:'ai'},
        {delay:3500,msg:'&#129302; Trainiere deinen <em>KI-Coach</em> mit der Wissensdatenbank. <em>ContentFlow</em> erstellt automatisch Content.',type:'ai'},
        {delay:3000,msg:'&#128202; Analytics, Credits, Branding &mdash; alles dabei. Nutze <strong>+</strong> oben rechts f&uuml;r Schnellzugriffe. &#128640;',type:'ai',highlight:'quick'},
    ],
    STEPS_MEMBER: [
        {delay:2200,msg:'Hey! &#128075; Ich bin dein KI-Coach &mdash; ich helfe dir hier durch die Plattform.',type:'ai'},
        {delay:3500,msg:'Du findest hier <em>Kurse</em>, <em>Webinare</em>, eine <em>Community</em> und vieles mehr. Frag mich einfach!',type:'ai'},
        {delay:3000,msg:'Du kannst mir jederzeit sagen was du brauchst &mdash; per <strong>Text</strong> oder <strong>Sprache</strong>. &#128640;',type:'ai',highlight:'input'},
    ],
    STEPS_MEMBER_MOBILE: [
        {delay:2000,msg:'Hey! Ich bin dein KI-Coach. &#128075;',type:'ai'},
        {delay:3000,msg:'Hier findest du <em>Kurse</em>, <em>Community</em> und mehr. Tippe einfach was du brauchst!',type:'ai',highlight:'input'},
    ],

    shouldRun(){
        if(localStorage.getItem(this.KEY))return false;
        if(!BubbleAgent||BubbleAgent.mode!=='home')return false;
        return true;
    },

    start(){
        if(!this.shouldRun())return;
        var role=State.user?.role;
        var isAdmin=(role==='admin'||role==='superadmin');
        var mobile=this._isMobile();
        var steps;
        if(isAdmin){steps=mobile?this.STEPS_ADMIN_MOBILE:this.STEPS_ADMIN}
        else{steps=mobile?this.STEPS_MEMBER_MOBILE:this.STEPS_MEMBER}
        this._step=0;
        this._running=true;
        var top=document.querySelector('.ba-home-top');
        if(top)top.classList.add('ba-top-compact');
        this._runStep(steps);
    },

    _runStep(steps){
        if(!this._running)return;
        if(this._step>=steps.length){this._addDismiss();this._finish();return}
        var step=steps[this._step];
        var self=this;
        this._timeout=setTimeout(function(){
            var msgs=document.getElementById('ba-home-messages');
            if(!msgs){self._finish();return}
            var div=document.createElement('div');
            div.className='ba-msg ba-msg-'+step.type+' ba-onb-msg';
            div.style.opacity='0';
            div.style.transform='translateY(10px)';
            div.style.transition='opacity 0.6s ease, transform 0.6s ease';
            div.innerHTML=step.msg;
            msgs.appendChild(div);
            requestAnimationFrame(function(){requestAnimationFrame(function(){
                div.style.opacity='1';div.style.transform='translateY(0)';
            })});
            BubbleAgent._scrollToBottom(msgs);
            if(step.highlight)self._highlight(step.highlight);
            self._step++;
            self._runStep(steps);
        },step.delay);
    },

    _addDismiss(){
        var msgs=document.getElementById('ba-home-messages');
        if(!msgs)return;
        var btn=document.createElement('button');
        btn.className='ba-onb-dismiss';
        btn.textContent='Verstanden, los gehts!';
        btn.style.cssText='align-self:center;margin-top:10px;padding:10px 28px;border-radius:20px;border:1px solid rgba(100,150,255,0.25);background:rgba(100,150,255,0.1);color:#8BA5FF;font-size:13px;font-weight:600;cursor:pointer;transition:all .25s;opacity:0;transform:translateY(6px)';
        msgs.appendChild(btn);
        requestAnimationFrame(function(){requestAnimationFrame(function(){
            btn.style.opacity='1';btn.style.transform='translateY(0)';
        })});
        btn.addEventListener('click',function(){
            msgs.querySelectorAll('.ba-onb-msg').forEach(function(m){
                m.style.opacity='0';m.style.transform='translateY(-8px)';
                setTimeout(function(){m.remove()},300);
            });
            btn.style.opacity='0';
            setTimeout(function(){btn.remove()},300);
            var top=document.querySelector('.ba-home-top');
            if(top)top.classList.remove('ba-top-compact');
        });
        BubbleAgent._scrollToBottom(msgs);
    },

    _highlight(target){
        document.querySelectorAll('.ba-onb-highlight').forEach(function(e){e.classList.remove('ba-onb-highlight')});
        var el=null;
        if(target==='input')el=document.querySelector('.ba-input-bar');
        else if(target==='quick')el=document.getElementById('ba-quick-toggle');
        else if(target==='chips')el=document.getElementById('ba-home-chips');
        if(el){
            el.classList.add('ba-onb-highlight');
            setTimeout(function(){el.classList.remove('ba-onb-highlight')},4000);
        }
    },

    _finish(){
        localStorage.setItem(this.KEY,'1');
        this._step=0;this._running=false;
    },

    stop(){
        clearTimeout(this._timeout);
        this._step=0;this._running=false;
        document.querySelectorAll('.ba-onb-highlight').forEach(function(e){e.classList.remove('ba-onb-highlight')});
    },

    reset(){localStorage.removeItem(this.KEY)}
};

// Hook: Start onboarding after home renders
var _origCheckRouteOnb=BubbleAgent.checkRoute.bind(BubbleAgent);
BubbleAgent.checkRoute=async function(){
    await _origCheckRouteOnb();
    if(BubbleAgent.mode==='home'){
        setTimeout(function(){BubbleOnboarding.start()},1200);
    }else{
        BubbleOnboarding.stop();
    }
};
