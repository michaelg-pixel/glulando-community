/**
 * glulando — Bubble WOW Effects v1.1
 * v1.1: FIX AudioContext resume() — Browser blockiert Sound ohne User-Geste
 * #2 Stimmungs-Glow: Wellen-Farbe aendert sich je nach Mood
 * #3 Konfetti bei Meilensteinen (Kurs fertig, erster Post, etc.)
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
// #3 KONFETTI BEI MEILENSTEINEN
// ══════════════════════════════════════════
window.BubbleKonfetti = {
    fire: function(duration){
        duration = duration || 2000;
        var canvas = document.createElement('canvas');
        canvas.id = 'ba-konfetti';
        canvas.style.cssText = 'position:fixed;inset:0;z-index:99999;pointer-events:none';
        canvas.width = window.innerWidth;
        canvas.height = window.innerHeight;
        document.body.appendChild(canvas);
        var ctx = canvas.getContext('2d');

        var particles = [];
        var colors = ['#ef4444','#f59e0b','#22c55e','#3b82f6','#8b5cf6','#ec4899','#06b6d4'];
        for(var i=0; i<80; i++){
            particles.push({
                x: Math.random() * canvas.width,
                y: -20 - Math.random() * 100,
                vx: (Math.random()-0.5) * 4,
                vy: 2 + Math.random() * 4,
                size: 4 + Math.random() * 6,
                color: colors[Math.floor(Math.random()*colors.length)],
                rot: Math.random() * 360,
                rotV: (Math.random()-0.5) * 10,
                shape: Math.random() > 0.5 ? 'rect' : 'circle',
                alpha: 1
            });
        }

        var start = Date.now();
        function draw(){
            var elapsed = Date.now() - start;
            if(elapsed > duration){ canvas.remove(); return; }
            ctx.clearRect(0,0,canvas.width,canvas.height);
            var fadeStart = duration * 0.7;
            particles.forEach(function(p){
                p.x += p.vx;
                p.y += p.vy;
                p.vy += 0.08;
                p.rot += p.rotV;
                p.alpha = elapsed > fadeStart ? 1 - (elapsed-fadeStart)/(duration-fadeStart) : 1;
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate(p.rot * Math.PI/180);
                ctx.globalAlpha = Math.max(0, p.alpha);
                ctx.fillStyle = p.color;
                if(p.shape === 'rect') ctx.fillRect(-p.size/2, -p.size/4, p.size, p.size/2);
                else { ctx.beginPath(); ctx.arc(0,0,p.size/2,0,Math.PI*2); ctx.fill(); }
                ctx.restore();
            });
            requestAnimationFrame(draw);
        }
        draw();
    }
};

// Konfetti bei bestimmten KI-Antworten triggern
if(typeof IntentRouter !== 'undefined'){
    IntentRouter.onSend('after', function(text, ctx){
        var res = ctx?.response;
        if(!res?.message) return;
        var lower = res.message.toLowerCase();
        var triggers = ['kurs abgeschlossen','gratulation','herzlichen glueckwunsch',
            'super gemacht','ausgezeichnet','fantastisch','du hast es geschafft',
            'meilenstein','achievement','level up'];
        var isSpecial = triggers.some(function(t){ return lower.indexOf(t)!==-1; });
        if(isSpecial) setTimeout(function(){ BubbleKonfetti.fire(2500); }, 300);
    });
}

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

    /** AudioContext aus suspended-State aufwecken (braucht User-Geste) */
    warmup: function(){
        if(this._warmed) return;
        var ctx = this.getCtx();
        if(ctx && ctx.state === 'suspended'){
            ctx.resume().then(function(){
                console.log('[Sound] AudioContext resumed');
            });
        }
        this._warmed = true;
    },

    play: function(type){
        if(!this.enabled) return;
        var ctx = this.getCtx();
        if(!ctx) return;

        // Sicherstellen dass Context aktiv ist
        if(ctx.state === 'suspended'){
            ctx.resume();
            return; // Beim naechsten Mal kommt Sound
        }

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
        } catch(e){ console.warn('[Sound] play error:', e); }
    },

    toggle: function(){
        this.enabled = !this.enabled;
        localStorage.setItem('gl_bubble_sound', this.enabled ? '1' : '0');
        return this.enabled;
    }
};

window.BubbleSound = BubbleSound;

// ── Warmup bei erstem User-Klick irgendwo auf der Seite ──
document.addEventListener('click', function _warmSound(){
    BubbleSound.warmup();
    document.removeEventListener('click', _warmSound);
}, {once: true});
// Auch bei Tastendruck (Enter zum Senden)
document.addEventListener('keydown', function _warmKey(){
    BubbleSound.warmup();
    document.removeEventListener('keydown', _warmKey);
}, {once: true});

// Sound bei Send/Receive
if(typeof IntentRouter !== 'undefined'){
    IntentRouter.onSend('before', function(text){
        BubbleSound.play('send');
        return text;
    });
    IntentRouter.onSend('after', function(text, ctx){
        if(ctx?.response?.message) BubbleSound.play('receive');
    });
}

// Sound bei Erfolg
var _origSS2 = BubbleAgent.setState;
BubbleAgent.setState = function(s){
    _origSS2.call(this, s);
    if(s === 'success') BubbleSound.play('success');
};

// Sound-Toggle Button im Topbar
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

console.log('[WOW] v1.1 — Mood-Glow + Konfetti + Sound (AudioContext-Fix)');
})();
