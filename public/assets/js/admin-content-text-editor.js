/**
 * glulando.de — Content Text Editor v1.1
 * v1.1: FIX — delayed overlay close handler (touch propagation fix)
 * CapCut-Style: 20 Text-Vorlagen, Drag-Position, Live-Preview, PNG Download
 */

window.ContentTextEditor = {
    _canvas: null, _ctx: null, _img: null,
    _text: '', _subtext: '',
    _textX: 0.5, _textY: 0.75, _styleIdx: 0, _dragging: false,

    styles: [
        {name:'Bold Wei\u00df',font:'700 52px Inter,sans-serif',color:'#fff',stroke:null,shadow:'rgba(0,0,0,.9)',blur:6,bg:null},
        {name:'Bold Schwarz',font:'700 52px Inter,sans-serif',color:'#000',stroke:'#fff',shadow:null,blur:0,bg:null},
        {name:'Neon Pink',font:'700 48px Inter,sans-serif',color:'#FF2D87',stroke:null,shadow:'#FF2D87',blur:20,bg:null},
        {name:'Neon Blau',font:'700 48px Inter,sans-serif',color:'#00D4FF',stroke:null,shadow:'#00D4FF',blur:20,bg:null},
        {name:'Gold',font:'700 50px Georgia,serif',color:'#FFD700',stroke:'#B8860B',shadow:'rgba(0,0,0,.7)',blur:4,bg:null},
        {name:'Minimal',font:'300 44px Inter,sans-serif',color:'#fff',stroke:null,shadow:'rgba(0,0,0,.5)',blur:3,bg:null},
        {name:'Magazin',font:'800 46px Inter,sans-serif',color:'#fff',stroke:null,shadow:null,blur:0,bg:null,upper:true,spacing:6},
        {name:'Elegant',font:'400 44px Georgia,serif',color:'#fff',stroke:null,shadow:'rgba(0,0,0,.6)',blur:4,bg:null,italic:true},
        {name:'Retro Gelb',font:'800 50px Inter,sans-serif',color:'#FFE135',stroke:'#000',shadow:null,blur:0,bg:'rgba(0,0,0,.7)'},
        {name:'Modern Clean',font:'600 46px Inter,sans-serif',color:'#fff',stroke:null,shadow:'rgba(0,0,0,.4)',blur:8,bg:null},
        {name:'Street',font:'900 54px Inter,sans-serif',color:'#fff',stroke:'#E11D48',shadow:null,blur:0,bg:null,italic:true},
        {name:'Pop Bunt',font:'800 50px Inter,sans-serif',color:'#FBBF24',stroke:'#7C3AED',shadow:null,blur:0,bg:null},
        {name:'Dark Box',font:'600 42px Inter,sans-serif',color:'#fff',stroke:null,shadow:null,blur:0,bg:'rgba(0,0,0,.75)',pad:16},
        {name:'Light Box',font:'600 42px Inter,sans-serif',color:'#1E293B',stroke:null,shadow:null,blur:0,bg:'rgba(255,255,255,.85)',pad:16},
        {name:'Sticker Gr\u00fcn',font:'700 44px Inter,sans-serif',color:'#fff',stroke:null,shadow:null,blur:0,bg:'#10B981',pad:14,radius:24},
        {name:'Sticker Lila',font:'700 44px Inter,sans-serif',color:'#fff',stroke:null,shadow:null,blur:0,bg:'#8B5CF6',pad:14,radius:24},
        {name:'Gradient Lila',font:'700 50px Inter,sans-serif',color:null,stroke:null,shadow:'rgba(0,0,0,.5)',blur:4,bg:null,grad:['#A855F7','#EC4899']},
        {name:'Feuer',font:'800 52px Inter,sans-serif',color:null,stroke:null,shadow:'rgba(0,0,0,.5)',blur:4,bg:null,grad:['#F97316','#EF4444']},
        {name:'Eis',font:'600 48px Inter,sans-serif',color:'#E0F2FE',stroke:'#38BDF8',shadow:'#38BDF8',blur:12,bg:null},
        {name:'Highlight',font:'700 46px Inter,sans-serif',color:'#1E293B',stroke:null,shadow:null,blur:0,bg:'#FBBF24',pad:10},
    ],

    open(imageUrl, file) {
        this._text = ''; this._subtext = ''; this._textX = 0.5; this._textY = 0.75; this._styleIdx = 0;

        // Remove any existing editor
        document.getElementById('cte-ov')?.remove();

        const ov = document.createElement('div');
        ov.id = 'cte-ov';
        ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:10001;display:flex;align-items:flex-start;justify-content:center;overflow-y:auto;padding:8px;';

        ov.innerHTML = `<div id="cte-modal" style="background:var(--card-bg,#fff);border-radius:16px;max-width:560px;width:100%;max-height:calc(100vh - 16px);overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.3);">
            <div style="padding:12px 16px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;background:var(--card-bg,#fff);z-index:2;border-radius:16px 16px 0 0;">
                <div class="font-semibold" style="font-size:15px;">\u270F\uFE0F Text-Editor</div>
                <button class="btn btn-ghost btn-sm" id="cte-close">\u2715</button>
            </div>
            <div style="padding:12px 16px 20px;">
                <div style="position:relative;background:#000;border-radius:10px;overflow:hidden;touch-action:none;" id="cte-wrap">
                    <canvas id="cte-canvas" style="width:100%;display:block;"></canvas>
                </div>
                <div style="margin-top:12px;">
                    <input class="form-input" id="cte-input" placeholder="Headline eingeben..." style="font-size:16px;font-weight:600;" autocomplete="off">
                    <input class="form-input mt-2" id="cte-sub" placeholder="Untertitel (optional)" style="font-size:14px;" autocomplete="off">
                </div>
                <div style="margin-top:10px;">
                    <div class="text-xs text-muted mb-2">Stil w\u00e4hlen \u2192</div>
                    <div id="cte-styles" style="display:flex;gap:6px;overflow-x:auto;padding-bottom:8px;-webkit-overflow-scrolling:touch;"></div>
                </div>
                <div class="text-xs text-muted mt-2 mb-3" style="text-align:center;">\uD83D\uDC46 Tippe auf das Bild um den Text zu verschieben</div>
                <div class="flex gap-2">
                    <button class="btn btn-primary flex-1" id="cte-download">\u2B07\uFE0F Download PNG</button>
                    <button class="btn btn-secondary flex-1" id="cte-save">\uD83D\uDCBE Speichern</button>
                </div>
            </div>
        </div>`;

        document.body.appendChild(ov);

        // Delayed close handler — prevents touch event from immediately closing
        setTimeout(() => {
            ov.addEventListener('click', e => {
                if (e.target === ov) ov.remove();
            });
        }, 600);

        document.getElementById('cte-close').onclick = () => ov.remove();

        this._canvas = document.getElementById('cte-canvas');
        this._ctx = this._canvas.getContext('2d');
        this._img = new Image();
        this._img.crossOrigin = 'anonymous';
        this._img.onload = () => { this._resize(); this._render(); };
        this._img.src = imageUrl;
        this._imageUrl = imageUrl;

        this._renderStyles();
        this._bindEvents();

        document.getElementById('cte-download').onclick = () => this._download();
        document.getElementById('cte-save').onclick = () => this._saveToCalendar();

        // Focus headline after a short delay
        setTimeout(() => document.getElementById('cte-input')?.focus(), 400);
    },

    _resize() {
        const w = this._img.naturalWidth || 1080;
        const h = this._img.naturalHeight || 1080;
        const maxW = Math.min(1080, w);
        const scale = maxW / w;
        this._canvas.width = Math.round(w * scale);
        this._canvas.height = Math.round(h * scale);
    },

    _render() {
        const c = this._canvas, ctx = this._ctx, img = this._img;
        if (!img.complete) return;
        ctx.clearRect(0, 0, c.width, c.height);
        ctx.drawImage(img, 0, 0, c.width, c.height);

        const text = this._text || '';
        const sub = this._subtext || '';
        if (!text && !sub) return;

        const s = this.styles[this._styleIdx];
        const x = this._textX * c.width;
        const y = this._textY * c.height;
        const fontSize = Math.max(24, Math.round(c.width * 0.045));
        const font = s.font.replace(/\d+px/, fontSize + 'px');

        ctx.save();
        ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        if (text) this._drawStyledText(ctx, text, x, y, font, fontSize, s);
        if (sub) {
            const subSize = Math.round(fontSize * 0.6);
            const subFont = s.font.replace(/\d+px/, subSize + 'px').replace(/[7-9]00/, '400');
            this._drawStyledText(ctx, sub, x, y + fontSize + 8, subFont, subSize, {...s, bg: null, stroke: null});
        }
        ctx.restore();
    },

    _drawStyledText(ctx, text, x, y, font, fontSize, s) {
        const displayText = s.upper ? text.toUpperCase() : text;
        ctx.font = font;
        if (s.italic) ctx.font = 'italic ' + ctx.font;
        if (s.spacing) ctx.letterSpacing = s.spacing + 'px';

        const metrics = ctx.measureText(displayText);
        const tw = metrics.width;
        const pad = s.pad || 0;

        if (s.bg) {
            const r = s.radius || 6;
            const bx = x - tw/2 - pad, by = y - fontSize/2 - pad/2;
            const bw = tw + pad*2, bh = fontSize + pad;
            ctx.fillStyle = s.bg;
            ctx.beginPath();
            ctx.roundRect(bx, by, bw, bh, r);
            ctx.fill();
        }

        if (s.shadow) { ctx.shadowColor = s.shadow; ctx.shadowBlur = s.blur || 4; ctx.shadowOffsetX = 0; ctx.shadowOffsetY = 2; }

        if (s.grad) {
            const g = ctx.createLinearGradient(x - tw/2, y, x + tw/2, y);
            g.addColorStop(0, s.grad[0]); g.addColorStop(1, s.grad[1]);
            ctx.fillStyle = g;
        } else {
            ctx.fillStyle = s.color || '#fff';
        }

        ctx.fillText(displayText, x, y);

        if (s.stroke) {
            ctx.shadowColor = 'transparent'; ctx.shadowBlur = 0;
            ctx.strokeStyle = s.stroke; ctx.lineWidth = Math.max(2, fontSize * 0.06);
            ctx.strokeText(displayText, x, y);
        }

        ctx.shadowColor = 'transparent'; ctx.shadowBlur = 0;
        if (s.spacing) ctx.letterSpacing = '0px';
    },

    _renderStyles() {
        const wrap = document.getElementById('cte-styles');
        wrap.innerHTML = this.styles.map((s, i) => {
            const bg = s.bg || (s.grad ? `linear-gradient(90deg,${s.grad[0]},${s.grad[1]})` : '#1E293B');
            const color = s.color || '#fff';
            return `<button class="cte-st" data-idx="${i}" style="flex-shrink:0;width:60px;height:60px;border-radius:10px;
                border:2px solid ${i === this._styleIdx ? '#3B82F6' : 'var(--border)'};
                background:${bg};display:flex;flex-direction:column;align-items:center;justify-content:center;cursor:pointer;padding:4px;">
                <span style="font-size:14px;font-weight:700;color:${color};text-shadow:${s.shadow ? '0 1px 3px ' + s.shadow : 'none'};">Aa</span>
                <span style="font-size:7px;color:${color};opacity:.8;margin-top:1px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:52px;">${s.name}</span>
            </button>`;
        }).join('');
        wrap.querySelectorAll('.cte-st').forEach(b => {
            b.onclick = () => {
                this._styleIdx = parseInt(b.dataset.idx);
                wrap.querySelectorAll('.cte-st').forEach(x => x.style.borderColor = 'var(--border)');
                b.style.borderColor = '#3B82F6';
                this._render();
            };
        });
    },

    _bindEvents() {
        const inp = document.getElementById('cte-input');
        const sub = document.getElementById('cte-sub');
        inp.addEventListener('input', () => { this._text = inp.value; this._render(); });
        sub.addEventListener('input', () => { this._subtext = sub.value; this._render(); });

        const wrap = document.getElementById('cte-wrap');
        const getPos = (e) => {
            const r = this._canvas.getBoundingClientRect();
            const t = e.touches ? e.touches[0] : e;
            return { x: (t.clientX - r.left) / r.width, y: (t.clientY - r.top) / r.height };
        };
        const onStart = (e) => { e.preventDefault(); this._dragging = true; const p = getPos(e); this._textX = p.x; this._textY = p.y; this._render(); };
        const onMove = (e) => { if (!this._dragging) return; e.preventDefault(); const p = getPos(e); this._textX = Math.max(0.1, Math.min(0.9, p.x)); this._textY = Math.max(0.1, Math.min(0.95, p.y)); this._render(); };
        const onEnd = () => { this._dragging = false; };

        wrap.addEventListener('mousedown', onStart);
        wrap.addEventListener('mousemove', onMove);
        wrap.addEventListener('mouseup', onEnd);
        wrap.addEventListener('touchstart', onStart, {passive:false});
        wrap.addEventListener('touchmove', onMove, {passive:false});
        wrap.addEventListener('touchend', onEnd);
    },

    _download() {
        if (!this._text && !this._subtext) { Toast.error('Text eingeben'); return; }
        this._renderHiRes();
        const link = document.createElement('a');
        link.download = 'content_' + Date.now() + '.png';
        link.href = this._canvas.toDataURL('image/png');
        link.click();
        Toast.success('PNG heruntergeladen!');
        this._resize(); this._render();
    },

    _renderHiRes() {
        const w = this._img.naturalWidth || 1080;
        const h = this._img.naturalHeight || 1080;
        this._canvas.width = w; this._canvas.height = h;
        this._render();
    },

    async _saveToCalendar() {
        if (!this._text) { Toast.error('Text eingeben'); return; }
        this._renderHiRes();
        const blob = await new Promise(r => this._canvas.toBlob(r, 'image/png'));
        this._resize(); this._render();

        const fd = new FormData();
        fd.append('file', blob, 'content_' + Date.now() + '.png');
        fd.append('purpose', 'content');
        const token = State.token || localStorage.getItem('gl_token');
        try {
            const uploadRes = await fetch('/api/v1/admin/upload/media', { method: 'POST', body: fd, headers: { 'Authorization': 'Bearer ' + token } });
            const upload = await uploadRes.json();
            const url = upload?.data?.url || upload?.url;
            if (!url) { Toast.error('Upload fehlgeschlagen'); return; }
            await API.post('/content-calendar', { title: this._text, caption: this._subtext, platform: 'instagram', status: 'draft', media_urls: [url] });
            Toast.success('Im Kalender gespeichert!');
            document.getElementById('cte-ov')?.remove();
            if (window._acfRefresh) window._acfRefresh();
        } catch (err) { Toast.error('Fehler: ' + err.message); }
    }
};
