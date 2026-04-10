/**
 * glulando.de — Content Text Animations v1.0
 * 20 CapCut-style text effects (static + animated)
 * Used by ContentTextEditor and ContentVideoText
 */

window.TextAnimations = {

    effects: [
        {id:'none',name:'Statisch',icon:'\u2712\uFE0F',desc:'Kein Effekt'},
        {id:'fadeIn',name:'Fade In',icon:'\uD83C\uDF1F',desc:'Sanft einblenden'},
        {id:'slideUp',name:'Slide Up',icon:'\u2B06\uFE0F',desc:'Von unten hoch'},
        {id:'slideDown',name:'Slide Down',icon:'\u2B07\uFE0F',desc:'Von oben runter'},
        {id:'slideLeft',name:'Slide Left',icon:'\u2B05\uFE0F',desc:'Von rechts rein'},
        {id:'slideRight',name:'Slide Right',icon:'\u27A1\uFE0F',desc:'Von links rein'},
        {id:'scalePop',name:'Pop',icon:'\uD83D\uDCA5',desc:'Reinploppen'},
        {id:'typewriter',name:'Typewriter',icon:'\u2328\uFE0F',desc:'Buchstabe f\u00fcr Buchstabe'},
        {id:'bounceIn',name:'Bounce',icon:'\u26BD',desc:'Reinbouncen'},
        {id:'glitch',name:'Glitch',icon:'\u26A1',desc:'Glitch-Effekt'},
        {id:'wave',name:'Wave',icon:'\uD83C\uDF0A',desc:'Welleneffekt'},
        {id:'shake',name:'Shake',icon:'\uD83D\uDCA2',desc:'Sch\u00fctteln'},
        {id:'rotateIn',name:'Rotate',icon:'\uD83D\uDD04',desc:'Reindrehend'},
        {id:'blurIn',name:'Blur In',icon:'\uD83D\uDCA8',desc:'Unscharf → scharf'},
        {id:'neonPulse',name:'Neon Pulse',icon:'\uD83D\uDCA0',desc:'Neon pulsierend'},
        {id:'elastic',name:'Elastic',icon:'\uD83E\uDDBF',desc:'Elastisch reinspringen'},
        {id:'flipIn',name:'Flip',icon:'\uD83D\uDD03',desc:'3D-Flip'},
        {id:'letterDrop',name:'Letter Drop',icon:'\uD83C\uDFB2',desc:'Buchstaben fallen'},
        {id:'zoomBlur',name:'Zoom Blur',icon:'\uD83D\uDD0D',desc:'Zoom mit Blur'},
        {id:'splitReveal',name:'Split Reveal',icon:'\u2702\uFE0F',desc:'Mitte aufteilen'},
    ],

    /** Get animation progress value (0-1) with easing */
    _ease(t, type) {
        t = Math.max(0, Math.min(1, t));
        switch (type) {
            case 'easeOut': return 1 - Math.pow(1 - t, 3);
            case 'easeIn': return t * t * t;
            case 'bounce': {
                if (t < 0.5) return 4 * t * t * t;
                const f = (2 * t - 2);
                return 0.5 * f * f * f + 1;
            }
            case 'elastic': {
                if (t === 0 || t === 1) return t;
                return Math.pow(2, -10 * t) * Math.sin((t - 0.075) * (2 * Math.PI) / 0.3) + 1;
            }
            default: return t;
        }
    },

    /**
     * Draw animated text on canvas
     * @param {CanvasRenderingContext2D} ctx
     * @param {string} text
     * @param {number} x - center x
     * @param {number} y - center y
     * @param {string} font - CSS font string
     * @param {number} fs - font size in px
     * @param {object} style - from ContentTextEditor.styles
     * @param {string} effectId - animation effect id
     * @param {number} progress - 0 to 1 (animation progress)
     * @param {number} cw - canvas width
     * @param {number} ch - canvas height
     */
    draw(ctx, text, x, y, font, fs, style, effectId, progress, cw, ch) {
        if (!text) return;
        if (effectId === 'none' || progress >= 1) {
            this._drawStatic(ctx, text, x, y, font, fs, style);
            return;
        }
        const p = Math.max(0, Math.min(1, progress));
        ctx.save();

        switch (effectId) {
            case 'fadeIn': this._fadeIn(ctx, text, x, y, font, fs, style, p); break;
            case 'slideUp': this._slide(ctx, text, x, y, font, fs, style, p, 0, ch * 0.3); break;
            case 'slideDown': this._slide(ctx, text, x, y, font, fs, style, p, 0, -ch * 0.3); break;
            case 'slideLeft': this._slide(ctx, text, x, y, font, fs, style, p, cw * 0.4, 0); break;
            case 'slideRight': this._slide(ctx, text, x, y, font, fs, style, p, -cw * 0.4, 0); break;
            case 'scalePop': this._scalePop(ctx, text, x, y, font, fs, style, p); break;
            case 'typewriter': this._typewriter(ctx, text, x, y, font, fs, style, p); break;
            case 'bounceIn': this._bounceIn(ctx, text, x, y, font, fs, style, p); break;
            case 'glitch': this._glitch(ctx, text, x, y, font, fs, style, p, cw); break;
            case 'wave': this._wave(ctx, text, x, y, font, fs, style, p); break;
            case 'shake': this._shake(ctx, text, x, y, font, fs, style, p); break;
            case 'rotateIn': this._rotateIn(ctx, text, x, y, font, fs, style, p); break;
            case 'blurIn': this._blurIn(ctx, text, x, y, font, fs, style, p); break;
            case 'neonPulse': this._neonPulse(ctx, text, x, y, font, fs, style, p); break;
            case 'elastic': this._elastic(ctx, text, x, y, font, fs, style, p); break;
            case 'flipIn': this._flipIn(ctx, text, x, y, font, fs, style, p); break;
            case 'letterDrop': this._letterDrop(ctx, text, x, y, font, fs, style, p); break;
            case 'zoomBlur': this._zoomBlur(ctx, text, x, y, font, fs, style, p); break;
            case 'splitReveal': this._splitReveal(ctx, text, x, y, font, fs, style, p, cw, ch); break;
            default: this._drawStatic(ctx, text, x, y, font, fs, style);
        }
        ctx.restore();
    },

    _drawStatic(ctx, text, x, y, font, fs, style) {
        ctx.save();
        ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.font = font;
        if (window.ContentTextEditor && window.ContentTextEditor._drawText) {
            window.ContentTextEditor._drawText(ctx, text, x, y, font, fs, style);
        } else {
            // Fallback
            const dt = style.upper ? text.toUpperCase() : text;
            if (style.shadow) { ctx.shadowColor = style.shadow; ctx.shadowBlur = style.blur || 4; ctx.shadowOffsetY = 2; }
            if (style.bg) { const tw = ctx.measureText(dt).width, pad = style.pad || 0; ctx.fillStyle = style.bg; ctx.beginPath(); ctx.roundRect(x-tw/2-pad,y-fs/2-pad/2,tw+pad*2,fs+pad,style.radius||6); ctx.fill(); }
            if (style.grad) { const tw = ctx.measureText(dt).width; const g = ctx.createLinearGradient(x-tw/2,y,x+tw/2,y); g.addColorStop(0,style.grad[0]); g.addColorStop(1,style.grad[1]); ctx.fillStyle = g; }
            else ctx.fillStyle = style.color || '#fff';
            ctx.fillText(dt, x, y);
            if (style.stroke) { ctx.shadowColor='transparent'; ctx.strokeStyle=style.stroke; ctx.lineWidth=Math.max(2,fs*0.05); ctx.strokeText(dt,x,y); }
            ctx.shadowColor='transparent'; ctx.shadowBlur=0;
        }
        ctx.restore();
    },

    _fadeIn(ctx, t, x, y, font, fs, s, p) {
        ctx.globalAlpha = this._ease(p, 'easeOut');
        this._drawStatic(ctx, t, x, y, font, fs, s);
        ctx.globalAlpha = 1;
    },

    _slide(ctx, t, x, y, font, fs, s, p, offX, offY) {
        const ep = this._ease(p, 'easeOut');
        ctx.globalAlpha = ep;
        this._drawStatic(ctx, t, x + offX * (1 - ep), y + offY * (1 - ep), font, fs, s);
        ctx.globalAlpha = 1;
    },

    _scalePop(ctx, t, x, y, font, fs, s, p) {
        const ep = this._ease(p, 'elastic');
        const scale = ep * (p < 0.6 ? 1.3 - 0.3 * (p / 0.6) : 1);
        ctx.translate(x, y); ctx.scale(scale, scale); ctx.globalAlpha = Math.min(1, p * 3);
        this._drawStatic(ctx, t, 0, 0, font, fs, s);
    },

    _typewriter(ctx, t, x, y, font, fs, s, p) {
        const chars = Math.floor(p * (t.length + 2));
        const visible = t.substring(0, Math.min(chars, t.length));
        if (visible) this._drawStatic(ctx, visible, x, y, font, fs, s);
    },

    _bounceIn(ctx, t, x, y, font, fs, s, p) {
        const ep = this._ease(p, 'bounce');
        const scale = ep;
        ctx.globalAlpha = Math.min(1, p * 4);
        ctx.translate(x, y); ctx.scale(scale, scale);
        this._drawStatic(ctx, t, 0, 0, font, fs, s);
    },

    _glitch(ctx, t, x, y, font, fs, s, p) {
        if (p > 0.8) { this._drawStatic(ctx, t, x, y, font, fs, s); return; }
        const intensity = (1 - p / 0.8) * fs * 0.15;
        for (let i = 0; i < 3; i++) {
            const ox = (Math.random() - 0.5) * intensity;
            const oy = (Math.random() - 0.5) * intensity * 0.5;
            ctx.globalAlpha = 0.5 + Math.random() * 0.5;
            const colors = ['#FF0000', '#00FF00', '#0000FF'];
            const gs = { ...s, color: i === 2 ? (s.color || '#fff') : colors[i], shadow: null, stroke: null, bg: null };
            this._drawStatic(ctx, t, x + ox, y + oy, font, fs, gs);
        }
        ctx.globalAlpha = 1;
    },

    _wave(ctx, t, x, y, font, fs, s, p) {
        const dt = s.upper ? t.toUpperCase() : t;
        ctx.font = font; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        const totalW = ctx.measureText(dt).width;
        let cx = x - totalW / 2;
        for (let i = 0; i < dt.length; i++) {
            const charP = Math.max(0, Math.min(1, (p * 1.5 - i * 0.08)));
            const oy = Math.sin(charP * Math.PI * 2) * fs * 0.2 * (1 - charP);
            ctx.globalAlpha = this._ease(charP, 'easeOut');
            const cw = ctx.measureText(dt[i]).width;
            this._drawStatic(ctx, dt[i], cx + cw / 2, y + oy, font, fs, { ...s, bg: null, upper: false });
            cx += cw;
        }
        ctx.globalAlpha = 1;
    },

    _shake(ctx, t, x, y, font, fs, s, p) {
        if (p > 0.7) { this._drawStatic(ctx, t, x, y, font, fs, s); return; }
        const intensity = (1 - p / 0.7) * fs * 0.1;
        const ox = Math.sin(p * 40) * intensity;
        const oy = Math.cos(p * 35) * intensity * 0.5;
        ctx.globalAlpha = Math.min(1, p * 5);
        this._drawStatic(ctx, t, x + ox, y + oy, font, fs, s);
    },

    _rotateIn(ctx, t, x, y, font, fs, s, p) {
        const ep = this._ease(p, 'easeOut');
        const angle = (1 - ep) * -Math.PI * 0.5;
        ctx.globalAlpha = ep;
        ctx.translate(x, y); ctx.rotate(angle); ctx.scale(ep, ep);
        this._drawStatic(ctx, t, 0, 0, font, fs, s);
    },

    _blurIn(ctx, t, x, y, font, fs, s, p) {
        const ep = this._ease(p, 'easeOut');
        ctx.filter = `blur(${Math.round((1 - ep) * 12)}px)`;
        ctx.globalAlpha = ep;
        this._drawStatic(ctx, t, x, y, font, fs, s);
        ctx.filter = 'none';
    },

    _neonPulse(ctx, t, x, y, font, fs, s, p) {
        const pulse = 0.5 + 0.5 * Math.sin(p * Math.PI * 6);
        const glow = s.shadow || s.color || '#FF2D87';
        const ns = { ...s, shadow: glow, blur: (s.blur || 8) + pulse * 20 };
        ctx.globalAlpha = this._ease(Math.min(p * 2, 1), 'easeOut');
        this._drawStatic(ctx, t, x, y, font, fs, ns);
    },

    _elastic(ctx, t, x, y, font, fs, s, p) {
        const ep = this._ease(p, 'elastic');
        ctx.globalAlpha = Math.min(1, p * 3);
        ctx.translate(x, y);
        ctx.scale(ep, 2 - ep);
        this._drawStatic(ctx, t, 0, 0, font, fs, s);
    },

    _flipIn(ctx, t, x, y, font, fs, s, p) {
        const ep = this._ease(p, 'easeOut');
        const scaleY = Math.abs(Math.cos((1 - ep) * Math.PI / 2));
        ctx.globalAlpha = ep;
        ctx.translate(x, y); ctx.scale(1, scaleY);
        this._drawStatic(ctx, t, 0, 0, font, fs, s);
    },

    _letterDrop(ctx, t, x, y, font, fs, s, p) {
        const dt = s.upper ? t.toUpperCase() : t;
        ctx.font = font; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        const totalW = ctx.measureText(dt).width;
        let cx = x - totalW / 2;
        for (let i = 0; i < dt.length; i++) {
            const delay = i * 0.06;
            const lp = Math.max(0, Math.min(1, (p - delay) / (1 - delay * dt.length * 0.3)));
            const ep = this._ease(lp, 'bounce');
            const oy = (1 - ep) * -fs * 2;
            ctx.globalAlpha = ep;
            const cw = ctx.measureText(dt[i]).width;
            this._drawStatic(ctx, dt[i], cx + cw / 2, y + oy, font, fs, { ...s, bg: null, upper: false });
            cx += cw;
        }
        ctx.globalAlpha = 1;
    },

    _zoomBlur(ctx, t, x, y, font, fs, s, p) {
        const ep = this._ease(p, 'easeOut');
        const scale = 3 - 2 * ep;
        ctx.filter = `blur(${Math.round((1 - ep) * 8)}px)`;
        ctx.globalAlpha = ep;
        ctx.translate(x, y); ctx.scale(scale, scale);
        this._drawStatic(ctx, t, 0, 0, font, fs, s);
        ctx.filter = 'none';
    },

    _splitReveal(ctx, t, x, y, font, fs, s, p, cw, ch) {
        const ep = this._ease(p, 'easeOut');
        ctx.save();
        ctx.beginPath(); ctx.rect(0, 0, cw, y + fs * ep / 2);
        ctx.clip();
        ctx.globalAlpha = ep;
        this._drawStatic(ctx, t, x, y - fs * (1 - ep) * 0.3, font, fs, s);
        ctx.restore();
        ctx.save();
        ctx.beginPath(); ctx.rect(0, y - fs * ep / 2, cw, ch);
        ctx.clip();
        ctx.globalAlpha = ep;
        this._drawStatic(ctx, t, x, y + fs * (1 - ep) * 0.3, font, fs, s);
        ctx.restore();
    },

    /** Render effect picker UI, returns HTML string */
    renderPicker(selectedId) {
        return `<div style="display:flex;gap:5px;overflow-x:auto;-webkit-overflow-scrolling:touch;padding:4px 0;">
            ${this.effects.map(e => `<button data-fx="${e.id}" style="flex-shrink:0;min-width:64px;padding:6px 8px;border-radius:10px;
                border:2px solid ${e.id===selectedId?'#3B82F6':'#333'};background:#1E293B;cursor:pointer;text-align:center;">
                <div style="font-size:18px;">${e.icon}</div>
                <div style="font-size:9px;color:#ccc;white-space:nowrap;">${e.name}</div>
            </button>`).join('')}
        </div>`;
    }
};
