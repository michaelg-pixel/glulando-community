/**
 * glulando.de — Content Text Editor v2.0
 * v2.0: Text direkt auf Bild tippen + Groessen-Slider + Drag
 * CapCut-Style: 20 Vorlagen, mobil-optimiert
 */

window.ContentTextEditor = {
    _canvas: null, _ctx: null, _img: null,
    _text: '', _subtext: '',
    _textX: 0.5, _textY: 0.7, _styleIdx: 0, _fontSize: 48, _dragging: false,

    styles: [
        {name:'Bold Wei\u00df',w:700,fam:'Inter,sans-serif',color:'#fff',stroke:null,shadow:'rgba(0,0,0,.9)',blur:6,bg:null},
        {name:'Schwarz',w:700,fam:'Inter,sans-serif',color:'#000',stroke:'#fff',shadow:null,blur:0,bg:null},
        {name:'Neon Pink',w:700,fam:'Inter,sans-serif',color:'#FF2D87',stroke:null,shadow:'#FF2D87',blur:20,bg:null},
        {name:'Neon Blau',w:700,fam:'Inter,sans-serif',color:'#00D4FF',stroke:null,shadow:'#00D4FF',blur:20,bg:null},
        {name:'Gold',w:700,fam:'Georgia,serif',color:'#FFD700',stroke:'#B8860B',shadow:'rgba(0,0,0,.7)',blur:4,bg:null},
        {name:'Minimal',w:300,fam:'Inter,sans-serif',color:'#fff',stroke:null,shadow:'rgba(0,0,0,.5)',blur:3,bg:null},
        {name:'Magazin',w:800,fam:'Inter,sans-serif',color:'#fff',stroke:null,shadow:null,blur:0,bg:null,upper:true,spacing:6},
        {name:'Elegant',w:400,fam:'Georgia,serif',color:'#fff',stroke:null,shadow:'rgba(0,0,0,.6)',blur:4,bg:null,italic:true},
        {name:'Retro',w:800,fam:'Inter,sans-serif',color:'#FFE135',stroke:'#000',shadow:null,blur:0,bg:'rgba(0,0,0,.7)'},
        {name:'Modern',w:600,fam:'Inter,sans-serif',color:'#fff',stroke:null,shadow:'rgba(0,0,0,.4)',blur:8,bg:null},
        {name:'Street',w:900,fam:'Inter,sans-serif',color:'#fff',stroke:'#E11D48',shadow:null,blur:0,bg:null,italic:true},
        {name:'Pop',w:800,fam:'Inter,sans-serif',color:'#FBBF24',stroke:'#7C3AED',shadow:null,blur:0,bg:null},
        {name:'Dark Box',w:600,fam:'Inter,sans-serif',color:'#fff',stroke:null,shadow:null,blur:0,bg:'rgba(0,0,0,.75)',pad:16},
        {name:'Light Box',w:600,fam:'Inter,sans-serif',color:'#1E293B',stroke:null,shadow:null,blur:0,bg:'rgba(255,255,255,.85)',pad:16},
        {name:'Sticker',w:700,fam:'Inter,sans-serif',color:'#fff',stroke:null,shadow:null,blur:0,bg:'#10B981',pad:14,radius:24},
        {name:'Lila',w:700,fam:'Inter,sans-serif',color:'#fff',stroke:null,shadow:null,blur:0,bg:'#8B5CF6',pad:14,radius:24},
        {name:'Gradient',w:700,fam:'Inter,sans-serif',color:null,stroke:null,shadow:'rgba(0,0,0,.5)',blur:4,bg:null,grad:['#A855F7','#EC4899']},
        {name:'Feuer',w:800,fam:'Inter,sans-serif',color:null,stroke:null,shadow:'rgba(0,0,0,.5)',blur:4,bg:null,grad:['#F97316','#EF4444']},
        {name:'Eis',w:600,fam:'Inter,sans-serif',color:'#E0F2FE',stroke:'#38BDF8',shadow:'#38BDF8',blur:12,bg:null},
        {name:'Highlight',w:700,fam:'Inter,sans-serif',color:'#1E293B',stroke:null,shadow:null,blur:0,bg:'#FBBF24',pad:10},
    ],

    open(imageUrl) {
        this._text = ''; this._subtext = ''; this._textX = 0.5; this._textY = 0.7;
        this._styleIdx = 0; this._fontSize = 48; this._dragging = false;
        document.getElementById('cte-ov')?.remove();

        const ov = document.createElement('div');
        ov.id = 'cte-ov';
        ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:10001;display:flex;flex-direction:column;';
        ov.innerHTML = `
        <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 12px;flex-shrink:0;">
            <button class="btn btn-ghost btn-sm" id="cte-close" style="color:#fff;">\u2715</button>
            <span style="color:#fff;font-size:14px;font-weight:600;">\u270F\uFE0F Text-Editor</span>
            <button class="btn btn-sm" id="cte-download" style="background:#3B82F6;color:#fff;border:0;font-size:13px;">\u2B07\uFE0F Speichern</button>
        </div>
        <div style="flex:1;display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative;padding:4px;" id="cte-wrap">
            <canvas id="cte-canvas" style="max-width:100%;max-height:100%;border-radius:8px;touch-action:none;"></canvas>
            <input id="cte-overlay-input" placeholder="Text eingeben..." autocomplete="off"
                style="position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);
                background:transparent;border:2px dashed rgba(255,255,255,.5);border-radius:8px;
                color:#fff;font-size:18px;font-weight:700;text-align:center;padding:8px 16px;
                width:80%;max-width:400px;outline:none;z-index:2;">
        </div>
        <div style="flex-shrink:0;background:rgba(0,0,0,.6);padding:8px 12px 12px;backdrop-filter:blur(10px);">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                <span style="color:#fff;font-size:11px;min-width:24px;">Aa</span>
                <input type="range" id="cte-size" min="16" max="120" value="48" style="flex:1;accent-color:#3B82F6;height:4px;">
                <span style="color:#fff;font-size:18px;font-weight:800;min-width:24px;">Aa</span>
            </div>
            <div id="cte-styles" style="display:flex;gap:6px;overflow-x:auto;padding-bottom:6px;-webkit-overflow-scrolling:touch;"></div>
            <div style="display:flex;gap:8px;margin-top:8px;">
                <button class="btn btn-sm flex-1" id="cte-dl-png" style="background:#10B981;color:#fff;border:0;">\u2B07\uFE0F PNG</button>
                <button class="btn btn-sm flex-1" id="cte-save-cal" style="background:#3B82F6;color:#fff;border:0;">\uD83D\uDCBE Kalender</button>
            </div>
        </div>`;

        document.body.appendChild(ov);
        setTimeout(() => {
            ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        }, 800);

        document.getElementById('cte-close').onclick = () => ov.remove();

        this._canvas = document.getElementById('cte-canvas');
        this._ctx = this._canvas.getContext('2d');
        this._img = new Image();
        this._img.crossOrigin = 'anonymous';
        this._img.onload = () => { this._resize(); this._render(); this._positionInput(); };
        this._img.src = imageUrl;

        this._renderStyles();
        this._bindEvents();

        document.getElementById('cte-dl-png').onclick = () => this._downloadPng();
        document.getElementById('cte-download').onclick = () => this._downloadPng();
        document.getElementById('cte-save-cal').onclick = () => this._saveToCalendar();
    },

    _resize() {
        const w = this._img.naturalWidth || 1080;
        const h = this._img.naturalHeight || 1080;
        this._canvas.width = w; this._canvas.height = h;
    },

    _positionInput() {
        const inp = document.getElementById('cte-overlay-input');
        const r = this._canvas.getBoundingClientRect();
        if (!inp || !r.width) return;
        const px = r.left + this._textX * r.width;
        const py = r.top + this._textY * r.height;
        inp.style.left = px + 'px';
        inp.style.top = py + 'px';
    },

    _render() {
        const c = this._canvas, ctx = this._ctx, img = this._img;
        if (!img.complete || !c.width) return;
        ctx.clearRect(0, 0, c.width, c.height);
        ctx.drawImage(img, 0, 0, c.width, c.height);

        const text = this._text || '';
        if (!text) return;

        const s = this.styles[this._styleIdx];
        const x = this._textX * c.width;
        const y = this._textY * c.height;
        const fs = this._fontSize * (c.width / 400);
        const font = `${s.italic?'italic ':''}${s.w} ${Math.round(fs)}px ${s.fam}`;

        ctx.save();
        ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        this._drawText(ctx, text, x, y, font, Math.round(fs), s);
        ctx.restore();
    },

    _drawText(ctx, text, x, y, font, fs, s) {
        const dt = s.upper ? text.toUpperCase() : text;
        ctx.font = font;
        if (s.spacing) ctx.letterSpacing = s.spacing + 'px';
        const tw = ctx.measureText(dt).width;
        const pad = s.pad || 0;

        if (s.bg) {
            const r = s.radius || 6;
            ctx.fillStyle = s.bg;
            ctx.beginPath();
            ctx.roundRect(x - tw/2 - pad, y - fs/2 - pad/2, tw + pad*2, fs + pad, r);
            ctx.fill();
        }
        if (s.shadow) { ctx.shadowColor = s.shadow; ctx.shadowBlur = s.blur || 4; ctx.shadowOffsetY = 2; }
        if (s.grad) {
            const g = ctx.createLinearGradient(x - tw/2, y, x + tw/2, y);
            g.addColorStop(0, s.grad[0]); g.addColorStop(1, s.grad[1]);
            ctx.fillStyle = g;
        } else { ctx.fillStyle = s.color || '#fff'; }
        ctx.fillText(dt, x, y);
        if (s.stroke) {
            ctx.shadowColor = 'transparent'; ctx.shadowBlur = 0;
            ctx.strokeStyle = s.stroke; ctx.lineWidth = Math.max(2, fs * 0.05);
            ctx.strokeText(dt, x, y);
        }
        ctx.shadowColor = 'transparent'; ctx.shadowBlur = 0;
        if (s.spacing) ctx.letterSpacing = '0px';
    },

    _renderStyles() {
        const wrap = document.getElementById('cte-styles');
        wrap.innerHTML = this.styles.map((s, i) => {
            const bg = s.bg || (s.grad ? `linear-gradient(90deg,${s.grad[0]},${s.grad[1]})` : '#1E293B');
            const color = s.color || '#fff';
            return `<button data-idx="${i}" style="flex-shrink:0;width:56px;height:56px;border-radius:10px;
                border:2px solid ${i===this._styleIdx?'#3B82F6':'#444'};
                background:${bg};display:flex;flex-direction:column;align-items:center;justify-content:center;cursor:pointer;">
                <span style="font-size:16px;font-weight:${s.w};color:${color};${s.italic?'font-style:italic;':''}text-shadow:${s.shadow?'0 1px 3px '+s.shadow:'none'};">Aa</span>
                <span style="font-size:6px;color:${color};opacity:.7;margin-top:1px;">${s.name}</span>
            </button>`;
        }).join('');
        wrap.querySelectorAll('button').forEach(b => {
            b.onclick = () => {
                this._styleIdx = parseInt(b.dataset.idx);
                wrap.querySelectorAll('button').forEach(x => x.style.borderColor = '#444');
                b.style.borderColor = '#3B82F6';
                this._render();
            };
        });
    },

    _bindEvents() {
        // Text input on overlay
        const inp = document.getElementById('cte-overlay-input');
        inp.addEventListener('input', () => { this._text = inp.value; this._render(); });

        // Font size slider
        document.getElementById('cte-size').addEventListener('input', (e) => {
            this._fontSize = parseInt(e.target.value);
            this._render();
        });

        // Drag text position on canvas
        const wrap = document.getElementById('cte-wrap');
        const getPos = (e) => {
            const r = this._canvas.getBoundingClientRect();
            const t = e.touches ? e.touches[0] : e;
            return { x: Math.max(0.05, Math.min(0.95, (t.clientX - r.left) / r.width)),
                     y: Math.max(0.05, Math.min(0.95, (t.clientY - r.top) / r.height)) };
        };
        const onStart = (e) => {
            if (e.target === inp) return;
            this._dragging = true;
            const p = getPos(e);
            this._textX = p.x; this._textY = p.y;
            this._render(); this._positionInput();
        };
        const onMove = (e) => {
            if (!this._dragging || e.target === inp) return;
            e.preventDefault();
            const p = getPos(e);
            this._textX = p.x; this._textY = p.y;
            this._render(); this._positionInput();
        };
        const onEnd = () => { this._dragging = false; };

        this._canvas.addEventListener('mousedown', onStart);
        this._canvas.addEventListener('mousemove', onMove);
        this._canvas.addEventListener('mouseup', onEnd);
        this._canvas.addEventListener('touchstart', onStart, {passive:true});
        this._canvas.addEventListener('touchmove', onMove, {passive:false});
        this._canvas.addEventListener('touchend', onEnd);
    },

    _downloadPng() {
        if (!this._text) { Toast.error('Text eingeben'); return; }
        // Hide overlay input for clean render
        const inp = document.getElementById('cte-overlay-input');
        if (inp) inp.style.display = 'none';
        this._render();
        const link = document.createElement('a');
        link.download = 'content_' + Date.now() + '.png';
        link.href = this._canvas.toDataURL('image/png');
        link.click();
        Toast.success('PNG heruntergeladen!');
        if (inp) inp.style.display = '';
    },

    async _saveToCalendar() {
        if (!this._text) { Toast.error('Text eingeben'); return; }
        const inp = document.getElementById('cte-overlay-input');
        if (inp) inp.style.display = 'none';
        this._render();
        const blob = await new Promise(r => this._canvas.toBlob(r, 'image/png'));
        if (inp) inp.style.display = '';

        const fd = new FormData();
        fd.append('file', blob, 'content_' + Date.now() + '.png');
        fd.append('purpose', 'content');
        const token = State.token || localStorage.getItem('gl_token');
        try {
            const uploadRes = await fetch('/api/v1/admin/upload/media', { method: 'POST', body: fd, headers: { 'Authorization': 'Bearer ' + token } });
            const upload = await uploadRes.json();
            const url = upload?.data?.url || upload?.url;
            if (!url) { Toast.error('Upload fehlgeschlagen'); return; }
            await API.post('/content-calendar', { title: this._text, platform: 'instagram', status: 'draft', media_urls: [url] });
            Toast.success('Im Kalender gespeichert!');
            document.getElementById('cte-ov')?.remove();
            if (window._acfRefresh) window._acfRefresh();
        } catch (err) { Toast.error('Fehler: ' + err.message); }
    }
};
