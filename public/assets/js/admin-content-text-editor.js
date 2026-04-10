/**
 * glulando.de — Content Text Editor v2.2
 * v2.2: FIX Speichern-Buttons (PNG + Kalender), Emojis mit Drag
 * Fullscreen Editor, Text + Emojis direkt auf Bild, Groessen-Slider
 */

window.ContentTextEditor = {
    _canvas: null, _ctx: null, _img: null,
    _text: '', _textX: 0.5, _textY: 0.7, _styleIdx: 0, _fontSize: 48,
    _emojis: [], _dragTarget: null,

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

    popularEmojis: ['\uD83D\uDD25','\u2764\uFE0F','\uD83D\uDE80','\u2B50','\uD83D\uDCAF','\uD83C\uDF89','\uD83D\uDCA1','\uD83D\uDCAA','\u2705','\uD83C\uDFC6','\uD83D\uDCB0','\uD83C\uDF1F','\uD83D\uDE0D','\uD83D\uDE4C','\uD83D\uDC4F','\uD83C\uDFAF','\u26A1','\uD83D\uDC8E','\uD83C\uDF08','\uD83C\uDF3F','\uD83D\uDCF8','\uD83C\uDFAC','\uD83C\uDFA4','\uD83D\uDCDA','\uD83D\uDDE3\uFE0F','\u2728','\uD83D\uDE4F','\uD83D\uDC49','\uD83D\uDC40','\u274C'],

    open(imageUrl) {
        this._text = ''; this._textX = 0.5; this._textY = 0.7;
        this._styleIdx = 0; this._fontSize = 48; this._emojis = [];
        document.getElementById('cte-ov')?.remove();

        const ov = document.createElement('div');
        ov.id = 'cte-ov';
        ov.style.cssText = 'position:fixed;inset:0;background:#000;z-index:10001;display:flex;flex-direction:column;';
        ov.innerHTML = `
        <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 12px;flex-shrink:0;">
            <button id="cte-close" style="background:none;border:none;color:#fff;font-size:22px;padding:6px;cursor:pointer;">\u2715</button>
            <span style="color:#fff;font-size:14px;font-weight:600;">\u270F\uFE0F Text-Editor</span>
            <div style="display:flex;gap:6px;">
                <button id="cte-dl-png" style="background:#333;color:#fff;border:none;border-radius:8px;padding:6px 10px;font-size:12px;cursor:pointer;">\u2B07\uFE0F PNG</button>
                <button id="cte-save" style="background:#10B981;color:#fff;border:none;border-radius:8px;padding:6px 10px;font-size:12px;font-weight:600;cursor:pointer;">\uD83D\uDCBE Speichern</button>
            </div>
        </div>
        <div style="flex:1;display:flex;align-items:center;justify-content:center;overflow:hidden;" id="cte-wrap">
            <canvas id="cte-canvas" style="max-width:100%;max-height:100%;touch-action:none;"></canvas>
        </div>
        <div style="flex-shrink:0;background:#111;padding:8px 12px 14px;">
            <input id="cte-input" placeholder="Text eingeben..." autocomplete="off"
                style="width:100%;background:#222;border:1px solid #444;border-radius:8px;color:#fff;font-size:16px;font-weight:600;text-align:center;padding:10px;margin-bottom:8px;outline:none;box-sizing:border-box;">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                <span style="color:#888;font-size:10px;">Aa</span>
                <input type="range" id="cte-size" min="16" max="120" value="48" style="flex:1;accent-color:#3B82F6;">
                <span style="color:#888;font-size:18px;font-weight:800;">Aa</span>
                <button id="cte-emoji-btn" style="background:#222;border:1px solid #444;border-radius:8px;padding:6px 10px;font-size:18px;cursor:pointer;">\uD83D\uDE00</button>
            </div>
            <div id="cte-emoji-picker" style="display:none;margin-bottom:8px;"></div>
            <div id="cte-styles" style="display:flex;gap:5px;overflow-x:auto;-webkit-overflow-scrolling:touch;padding-bottom:4px;"></div>
        </div>`;

        document.body.appendChild(ov);
        setTimeout(() => { ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); }); }, 800);
        document.getElementById('cte-close').onclick = () => ov.remove();

        this._canvas = document.getElementById('cte-canvas');
        this._ctx = this._canvas.getContext('2d');
        this._img = new Image();
        // NO crossOrigin for blob URLs — prevents SecurityError on toDataURL/toBlob
        this._img.onload = () => { this._resize(); this._render(); };
        this._img.src = imageUrl;

        this._renderStyles();
        this._renderEmojiPicker();
        this._bindEvents();

        document.getElementById('cte-dl-png').onclick = () => this._downloadPng();
        document.getElementById('cte-save').onclick = () => this._saveToCalendar();
        setTimeout(() => document.getElementById('cte-input')?.focus(), 500);
    },

    _resize() {
        const w = this._img.naturalWidth || 1080, h = this._img.naturalHeight || 1080;
        this._canvas.width = w; this._canvas.height = h;
    },

    _render() {
        const c = this._canvas, ctx = this._ctx, img = this._img;
        if (!img.complete || !c.width) return;
        ctx.clearRect(0, 0, c.width, c.height);
        ctx.drawImage(img, 0, 0, c.width, c.height);
        if (this._text) {
            const s = this.styles[this._styleIdx];
            const fs = Math.round(this._fontSize * (c.width / 400));
            const font = `${s.italic?'italic ':''}${s.w} ${fs}px ${s.fam}`;
            ctx.save(); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            this._drawText(ctx, this._text, this._textX * c.width, this._textY * c.height, font, fs, s);
            ctx.restore();
        }
        this._emojis.forEach(em => {
            const sz = Math.round(em.size * (c.width / 400));
            ctx.font = `${sz}px sans-serif`;
            ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            ctx.fillText(em.emoji, em.x * c.width, em.y * c.height);
        });
    },

    _drawText(ctx, text, x, y, font, fs, s) {
        const dt = s.upper ? text.toUpperCase() : text;
        ctx.font = font;
        if (s.spacing) ctx.letterSpacing = s.spacing + 'px';
        const tw = ctx.measureText(dt).width, pad = s.pad || 0;
        if (s.bg) { ctx.fillStyle = s.bg; ctx.beginPath(); ctx.roundRect(x-tw/2-pad, y-fs/2-pad/2, tw+pad*2, fs+pad, s.radius||6); ctx.fill(); }
        if (s.shadow) { ctx.shadowColor = s.shadow; ctx.shadowBlur = s.blur||4; ctx.shadowOffsetY = 2; }
        if (s.grad) { const g = ctx.createLinearGradient(x-tw/2,y,x+tw/2,y); g.addColorStop(0,s.grad[0]); g.addColorStop(1,s.grad[1]); ctx.fillStyle = g; }
        else { ctx.fillStyle = s.color || '#fff'; }
        ctx.fillText(dt, x, y);
        if (s.stroke) { ctx.shadowColor='transparent'; ctx.shadowBlur=0; ctx.strokeStyle=s.stroke; ctx.lineWidth=Math.max(2,fs*0.05); ctx.strokeText(dt,x,y); }
        ctx.shadowColor='transparent'; ctx.shadowBlur=0;
        if (s.spacing) ctx.letterSpacing = '0px';
    },

    _renderEmojiPicker() {
        const picker = document.getElementById('cte-emoji-picker');
        picker.innerHTML = `<div style="display:flex;flex-wrap:wrap;gap:4px;max-height:120px;overflow-y:auto;background:#222;border-radius:10px;padding:8px;">
            ${this.popularEmojis.map(e => `<button data-em="${e}" style="background:none;border:none;font-size:24px;cursor:pointer;padding:4px;">${e}</button>`).join('')}
        </div>`;
        picker.querySelectorAll('button').forEach(b => {
            b.onclick = () => {
                this._emojis.push({ emoji: b.dataset.em, x: 0.3 + Math.random()*0.4, y: 0.3 + Math.random()*0.4, size: 48 });
                this._render();
                picker.style.display = 'none';
            };
        });
        document.getElementById('cte-emoji-btn').onclick = () => {
            picker.style.display = picker.style.display === 'none' ? 'block' : 'none';
        };
    },

    _renderStyles() {
        const wrap = document.getElementById('cte-styles');
        wrap.innerHTML = this.styles.map((s, i) => {
            const bg = s.bg || (s.grad ? `linear-gradient(90deg,${s.grad[0]},${s.grad[1]})` : '#1E293B');
            const color = s.color || '#fff';
            return `<button data-idx="${i}" style="flex-shrink:0;width:52px;height:52px;border-radius:10px;
                border:2px solid ${i===this._styleIdx?'#3B82F6':'#333'};
                background:${bg};display:flex;flex-direction:column;align-items:center;justify-content:center;cursor:pointer;">
                <span style="font-size:14px;font-weight:${s.w};color:${color};${s.italic?'font-style:italic;':''}text-shadow:${s.shadow?'0 1px 3px '+s.shadow:'none'};">Aa</span>
                <span style="font-size:6px;color:${color};opacity:.6;">${s.name}</span>
            </button>`;
        }).join('');
        wrap.querySelectorAll('button').forEach(b => {
            b.onclick = () => {
                this._styleIdx = parseInt(b.dataset.idx);
                wrap.querySelectorAll('button').forEach(x => x.style.borderColor = '#333');
                b.style.borderColor = '#3B82F6';
                this._render();
            };
        });
    },

    _bindEvents() {
        document.getElementById('cte-input').addEventListener('input', (e) => { this._text = e.target.value; this._render(); });
        document.getElementById('cte-size').addEventListener('input', (e) => { this._fontSize = parseInt(e.target.value); this._render(); });

        const canvas = this._canvas;
        const getPos = (e) => {
            const r = canvas.getBoundingClientRect();
            const t = e.touches ? e.touches[0] : e;
            return { x: (t.clientX - r.left) / r.width, y: (t.clientY - r.top) / r.height };
        };
        const findTarget = (p) => {
            for (let i = this._emojis.length - 1; i >= 0; i--) {
                const em = this._emojis[i];
                if (Math.abs(p.x - em.x) < 0.08 && Math.abs(p.y - em.y) < 0.08) return { type: 'emoji', idx: i };
            }
            return { type: 'text' };
        };
        const onStart = (e) => {
            const p = getPos(e);
            this._dragTarget = findTarget(p);
            if (this._dragTarget.type === 'emoji') {
                this._emojis[this._dragTarget.idx].x = p.x;
                this._emojis[this._dragTarget.idx].y = p.y;
            } else { this._textX = p.x; this._textY = p.y; }
            this._render();
        };
        const onMove = (e) => {
            if (!this._dragTarget) return;
            e.preventDefault();
            const p = getPos(e);
            const px = Math.max(0.05, Math.min(0.95, p.x)), py = Math.max(0.05, Math.min(0.95, p.y));
            if (this._dragTarget.type === 'emoji') { this._emojis[this._dragTarget.idx].x = px; this._emojis[this._dragTarget.idx].y = py; }
            else { this._textX = px; this._textY = py; }
            this._render();
        };
        const onEnd = () => { this._dragTarget = null; };
        canvas.addEventListener('mousedown', onStart); canvas.addEventListener('mousemove', onMove); canvas.addEventListener('mouseup', onEnd);
        canvas.addEventListener('touchstart', onStart, {passive:true}); canvas.addEventListener('touchmove', onMove, {passive:false}); canvas.addEventListener('touchend', onEnd);
    },

    _downloadPng() {
        if (!this._text && !this._emojis.length) { Toast.error('Text oder Emoji hinzuf\u00fcgen'); return; }
        this._render();
        try {
            this._canvas.toBlob(blob => {
                if (!blob) { Toast.error('Konnte PNG nicht erstellen'); return; }
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url; link.download = 'content_' + Date.now() + '.png';
                document.body.appendChild(link); link.click();
                setTimeout(() => { link.remove(); URL.revokeObjectURL(url); }, 1000);
                Toast.success('PNG heruntergeladen!');
            }, 'image/png');
        } catch (err) { Toast.error('Download fehlgeschlagen: ' + err.message); }
    },

    async _saveToCalendar() {
        if (!this._text && !this._emojis.length) { Toast.error('Text oder Emoji hinzuf\u00fcgen'); return; }
        const btn = document.getElementById('cte-save');
        btn.disabled = true; btn.textContent = '\u23F3...';
        this._render();
        try {
            const blob = await new Promise((res, rej) => {
                this._canvas.toBlob(b => b ? res(b) : rej(new Error('toBlob failed')), 'image/png');
            });
            const fd = new FormData();
            fd.append('file', blob, 'content_' + Date.now() + '.png');
            fd.append('purpose', 'content');
            const token = State.token || localStorage.getItem('gl_token');
            const uploadRes = await fetch('/api/v1/admin/upload/media', { method: 'POST', body: fd, headers: { 'Authorization': 'Bearer ' + token } });
            if (!uploadRes.ok) throw new Error('Upload ' + uploadRes.status);
            const upload = await uploadRes.json();
            const url = upload?.data?.url || upload?.url;
            if (!url) throw new Error('Keine URL');
            await API.post('/content-calendar', { title: this._text || 'Content', platform: 'instagram', status: 'draft', media_urls: [url] });
            Toast.success('\u2705 Im Kalender gespeichert!');
            document.getElementById('cte-ov')?.remove();
            if (window._acfRefresh) window._acfRefresh();
        } catch (err) {
            Toast.error('Speichern fehlgeschlagen: ' + err.message);
            btn.disabled = false; btn.textContent = '\uD83D\uDCBE Speichern';
        }
    }
};
