/**
 * glulando — Bubble Onboarding Guide v1.4
 * v1.4: Umlaut-Fix (HTML entities), kein doppelter send-wrap
 */
const BubbleOnboarding = {
    KEY: 'ba_onboarded_v1',
    _timeout: null,
    _step: 0,
    _running: false,

    _isMobile(){ return window.innerWidth <= 768; },

    STEPS_ADMIN: [
        {delay:2200,msg:'Willkommen! Ich bin deine KI-Bubble &mdash; dein pers&ouml;nlicher Assistent.',type:'ai'},
        {delay:3500,msg:'Sag mir einfach was du tun willst &mdash; per <strong>Text</strong>, <strong>Sprache</strong>, oder klick einen Quick-Button.',type:'ai'},
        {delay:3500,msg:'Probier es aus: Sag z.B. <em>&quot;Webinar erstellen&quot;</em> oder <em>&quot;Zeig mir Analytics&quot;</em>',type:'ai',highlight:'input'},
        {delay:3000,msg:'Oben rechts findest du das <strong>+</strong> Men&uuml; f&uuml;r Schnellzugriffe.',type:'ai',highlight:'quick'},
        {delay:2500,msg:'Los gehts! Was m&ouml;chtest du als Erstes tun? &#128640;',type:'ai',highlight:'chips'},
    ],
    STEPS_ADMIN_MOBILE: [
        {delay:2000,msg:'Willkommen! Ich bin deine KI-Bubble. &#128075;',type:'ai'},
        {delay:3000,msg:'Tippe was du brauchst oder nutze die <strong>Buttons</strong> unten.',type:'ai',highlight:'chips'},
        {delay:3000,msg:'Das <strong>+</strong> oben rechts zeigt mehr Optionen.',type:'ai',highlight:'quick'},
        {delay:2500,msg:'Los gehts! &#128640;',type:'ai'},
    ],
    STEPS_MEMBER: [
        {delay:2200,msg:'Hey! Ich bin dein KI-Coach &mdash; ich helfe dir hier durch die Plattform.',type:'ai'},
        {delay:3500,msg:'Du kannst mir jederzeit sagen was du brauchst &mdash; per <strong>Text</strong> oder <strong>Sprache</strong>.',type:'ai'},
        {delay:3000,msg:'Klick auf einen der Buttons unten, oder frag mich einfach!',type:'ai',highlight:'chips'},
    ],
    STEPS_MEMBER_MOBILE: [
        {delay:2000,msg:'Hey! Ich bin dein KI-Coach. &#128075;',type:'ai'},
        {delay:3000,msg:'Tippe unten oder nutze die <strong>Buttons</strong>.',type:'ai',highlight:'chips'},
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
        btn.textContent='Verstanden';
        btn.style.cssText='align-self:center;margin-top:6px;padding:8px 24px;border-radius:20px;border:1px solid rgba(100,150,255,0.2);background:rgba(100,150,255,0.08);color:#8BA5FF;font-size:12px;font-weight:600;cursor:pointer;transition:all .25s;opacity:0;transform:translateY(6px)';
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
