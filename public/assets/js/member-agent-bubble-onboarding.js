/**
 * glulando — Bubble Onboarding Guide v1.2
 * v1.2: Langsameres Einblenden — mehr Pause zwischen Nachrichten
 * v1.1: Mobile-optimiert — kuerzere Nachrichten, weniger Steps
 */
const BubbleOnboarding = {
    KEY: 'ba_onboarded_v1',
    _timeout: null,
    _step: 0,

    _isMobile(){ return window.innerWidth <= 768; },

    STEPS_ADMIN: [
        {delay:2200,msg:'Willkommen! Ich bin deine KI-Bubble — dein persoenlicher Assistent.',type:'ai'},
        {delay:3500,msg:'Sag mir einfach was du tun willst — per <strong>Text</strong>, <strong>Sprache</strong>, oder klick einen Quick-Button.',type:'ai'},
        {delay:3500,msg:'Probier es aus: Sag z.B. <em>"Webinar erstellen"</em> oder <em>"Zeig mir Analytics"</em>',type:'ai',highlight:'input'},
        {delay:3000,msg:'Oben rechts findest du das <strong>+</strong> Menu fuer Schnellzugriffe.',type:'ai',highlight:'quick'},
        {delay:3000,msg:'Auf jeder Seite bin ich unten rechts als kleine Bubble dabei — und oben links bringt dich <strong>"Zur Bubble"</strong> hierher zurueck.',type:'ai'},
        {delay:2500,msg:'Los gehts! Was moechtest du als Erstes tun? &#128640;',type:'ai',highlight:'chips'},
    ],
    STEPS_ADMIN_MOBILE: [
        {delay:2000,msg:'Willkommen! Ich bin deine KI-Bubble. &#128075;',type:'ai'},
        {delay:3000,msg:'Tippe was du brauchst oder nutze die <strong>Buttons</strong> unten.',type:'ai',highlight:'chips'},
        {delay:3000,msg:'Das <strong>+</strong> oben rechts zeigt mehr Optionen.',type:'ai',highlight:'quick'},
        {delay:2500,msg:'Los gehts! &#128640;',type:'ai'},
    ],
    STEPS_MEMBER: [
        {delay:2200,msg:'Hey! Ich bin dein KI-Coach — ich helfe dir hier durch die Plattform.',type:'ai'},
        {delay:3500,msg:'Du kannst mir jederzeit sagen was du brauchst — per <strong>Text</strong> oder <strong>Sprache</strong>.',type:'ai'},
        {delay:3000,msg:'Klick auf einen der Buttons unten, oder frag mich einfach!',type:'ai',highlight:'chips'},
        {delay:2500,msg:'Viel Spass! &#127881;',type:'ai'},
    ],
    STEPS_MEMBER_MOBILE: [
        {delay:2000,msg:'Hey! Ich bin dein KI-Coach. &#128075;',type:'ai'},
        {delay:3000,msg:'Tippe unten oder nutze die <strong>Buttons</strong>.',type:'ai',highlight:'chips'},
        {delay:2500,msg:'Viel Spass! &#127881;',type:'ai'},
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
        this._runStep(steps);
    },

    _runStep(steps){
        if(this._step>=steps.length){this._finish();return}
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
            // Trigger reflow then animate in
            requestAnimationFrame(function(){
                requestAnimationFrame(function(){
                    div.style.opacity='1';
                    div.style.transform='translateY(0)';
                });
            });
            msgs.scrollTop=msgs.scrollHeight;
            if(step.highlight)self._highlight(step.highlight);
            self._step++;
            self._runStep(steps);
        },step.delay);
    },

    _highlight(target){
        document.querySelectorAll('.ba-onb-highlight').forEach(function(e){e.classList.remove('ba-onb-highlight')});
        var el=null;
        if(target==='input')el=document.querySelector('.ba-input-bar');
        else if(target==='quick')el=document.getElementById('ba-quick-toggle');
        else if(target==='chips')el=document.getElementById('ba-home-chips');
        else if(target==='mic')el=document.getElementById('ba-home-mic');
        if(el){
            el.classList.add('ba-onb-highlight');
            setTimeout(function(){el.classList.remove('ba-onb-highlight')},4000);
        }
    },

    _finish(){
        localStorage.setItem(this.KEY,'1');
        this._step=0;
    },

    stop(){
        clearTimeout(this._timeout);
        this._step=0;
        document.querySelectorAll('.ba-onb-highlight').forEach(function(e){e.classList.remove('ba-onb-highlight')});
    },

    reset(){localStorage.removeItem(this.KEY)}
};

var _origCheckRoute=BubbleAgent.checkRoute.bind(BubbleAgent);
BubbleAgent.checkRoute=async function(){
    await _origCheckRoute();
    if(BubbleAgent.mode==='home'){
        setTimeout(function(){BubbleOnboarding.start()},1200);
    }else{
        BubbleOnboarding.stop();
    }
};
