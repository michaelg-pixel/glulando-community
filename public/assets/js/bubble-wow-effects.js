/**
 * glulando — Bubble WOW Effects v1.2
 * v1.2: Konfetti komplett deaktiviert (BubbleKonfetti.fire = no-op)
 * v1.1: FIX AudioContext resume() — Browser blockiert Sound ohne User-Geste
 * #2 Stimmungs-Glow: Wellen-Farbe aendert sich je nach Mood
 * #4 Sound-Feedback (dezent, abschaltbar)
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// ══════════════════════════════════════════
// #2 STIMMUNGS-GLOW
// ══════════════════════════════════════════
var MOOD_COLORS = {
    idle:     {wave:'var(--ba-accent, #6366f1)', glow:'rgba(99,102,241,0.3)'},
    thinking: {wave:'#f59e0b', glow:'rgba(245,158,11,0.35)'},
    speaking: {wave:'#22c55e', glow:'rgba(34,197,94,0.3)'},
    success:  {wave:'#22c55e', glow:'rgba(34,197,94,0.4)'},
    acting:   {wave:'#8b5cf6', glow:'rgba(139,92,246,0.35)'},
    listening:{wave:'#ef4444', glow:'rgba(239,68,68,0.3)'},
    proactive:{wave:'#06b6d4', glow:'rgba(6,182,212,0.3)'},
};

var _origSetState = BubbleAgent.setState;
BubbleAgent.setState = function(s){
    _origSetState.call(this, s);
    var mc = MOOD_COLORS[s] || MOOD_COLORS.idle;
    document.querySelectorAll('.ba-wave').forEach(function(w){
        w.style.transition = 'border-color 0.6s ease, box-shadow 0.6s ease';
        w.style.borderColor = mc.wave;
        w.style.boxShadow = '0 0 20px ' + mc.glow;
    });
    document.querySelectorAll('.ba-inner').forEach(function(i){
        i.style.transition = 'box-shadow 0.6s ease';
        i.style.boxShadow = '0 0 15px ' + mc.glow + ', inset 0 0 10px ' + mc.glow;
    });
};

// ══════════════════════════════════════════
// #3 KONFETTI — deaktiviert (no-op, damit Aufrufe nicht crashen)
// ══════════════════════════════════════════
window.BubbleKonfetti = { fire: function(){} };

// ══════════════════════════════════════════
// #4 SOUND-FEEDBACK (abschaltbar)
// v1.1: AudioContext resume() + Warmup
// ══════════════════════════════════════════
var BubbleSound = {
    enabled: localStorage.getItem('gl_bubble_sound') !== '0',
    _ctx: null,
    _warmed: false,

    getCtx: function(){
        if(!this._ctx){
            try { this._ctx = new (window.AudioContext||window.webkitAudioContext)(); }
            catch(e){ this.enabled = false; }
        }
        return this._ctx;
    },

    warmup: function(){
        if(this._warmed) return;
        var ctx = this.getCtx();
        if(ctx && ctx.state === 'suspended'){
            ctx.resume();
        }
        this._warmed = true;
    },

    play: function(type){
        if(!this.enabled) return;
        var ctx = this.getCtx();
        if(!ctx) return;
        if(ctx.state === 'suspended'){ ctx.resume(); return; }

        try {
            var osc = ctx.createOscillator();
            var gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);

            if(type === 'send'){
                osc.frequency.setValueAtTime(800, ctx.currentTime);
                osc.frequency.exponentialRampToValueAtTime(1200, ctx.currentTime+0.08);
                gain.gain.setValueAtTime(0.04, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime+0.1);
                osc.start(); osc.stop(ctx.currentTime+0.1);
            } else if(type === 'receive'){
                osc.frequency.setValueAtTime(600, ctx.currentTime);
                osc.frequency.exponentialRampToValueAtTime(900, ctx.currentTime+0.06);
                osc.frequency.exponentialRampToValueAtTime(700, ctx.currentTime+0.12);
                gain.gain.setValueAtTime(0.03, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime+0.15);
                osc.start(); osc.stop(ctx.currentTime+0.15);
            } else if(type === 'success'){
                osc.frequency.setValueAtTime(523, ctx.currentTime);
                gain.gain.setValueAtTime(0.04, ctx.currentTime);
                osc.start();
                osc.frequency.setValueAtTime(659, ctx.currentTime+0.1);
                osc.frequency.setValueAtTime(784, ctx.currentTime+0.2);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime+0.35);
                osc.stop(ctx.currentTime+0.35);
            }
        } catch(e){}
    },

    toggle: function(){
        this.enabled = !this.enabled;
        localStorage.setItem('gl_bubble_sound', this.enabled ? '1' : '0');
        return this.enabled;
    }
};

window.BubbleSound = BubbleSound;

document.addEventListener('click', function _warmSound(){
    BubbleSound.warmup();
    document.removeEventListener('click', _warmSound);
}, {once: true});
document.addEventListener('keydown', function _warmKey(){
    BubbleSound.warmup();
    document.removeEventListener('keydown', _warmKey);
}, {once: true});

if(typeof IntentRouter !== 'undefined'){
    IntentRouter.onSend('before', function(text){
        BubbleSound.play('send');
        return text;
    });
    IntentRouter.onSend('after', function(text, ctx){
        if(ctx?.response?.message) BubbleSound.play('receive');
    });
}

var _origSS2 = BubbleAgent.setState;
BubbleAgent.setState = function(s){
    _origSS2.call(this, s);
    if(s === 'success') BubbleSound.play('success');
};

var _origRH4 = BubbleAgent.renderHome;
BubbleAgent.renderHome = function(){
    _origRH4.call(this);
    var topbar = document.querySelector('.ba-topbar-home');
    if(!topbar || document.getElementById('ba-sound-toggle')) return;
    var btn = document.createElement('button');
    btn.id = 'ba-sound-toggle';
    btn.className = 'ba-theme-toggle';
    btn.innerHTML = BubbleSound.enabled ? '&#128266;' : '&#128263;';
    btn.title = 'Sound ' + (BubbleSound.enabled ? 'an' : 'aus');
    btn.addEventListener('click', function(){
        BubbleSound.warmup();
        var on = BubbleSound.toggle();
        btn.innerHTML = on ? '&#128266;' : '&#128263;';
        btn.title = 'Sound ' + (on ? 'an' : 'aus');
        if(on) BubbleSound.play('send');
    });
    var themeBtn = document.getElementById('ba-theme-toggle');
    if(themeBtn) topbar.insertBefore(btn, themeBtn);
    else topbar.appendChild(btn);
};
})();
