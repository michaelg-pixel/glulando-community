/**
 * glulando.de — Content Video Text Editor v1.0
 * Video support for ContentTextEditor with animated text overlay
 * Extends ContentTextEditor to handle video files + animation preview + export
 */

window.ContentVideoText = {
    _video: null, _isVideo: false, _animFrame: null,
    _effectId: 'none', _animDuration: 1.0, _animStart: 0,
    _isPlaying: false, _isExporting: false,

    /** Detect if URL is video */
    isVideoUrl(url) {
        if (!url) return false;
        const ext = url.split('?')[0].split('.').pop().toLowerCase();
        return ['mp4','webm','mov','m4v','ogg'].includes(ext);
    },

    /** Open editor — called instead of ContentTextEditor.open() when video detected */
    open(mediaUrl) {
        const isVid = this.isVideoUrl(mediaUrl);
        this._isVideo = isVid;
        this._effectId = 'none';
        this._animDuration = 1.0;
        this._isPlaying = false;
        this._isExporting = false;

        if (!isVid) {
            // Image — use original editor but inject animation picker
            ContentTextEditor.open(mediaUrl);
            setTimeout(() => this._injectAnimUI(), 300);
            return;
        }

        // Video path
        ContentTextEditor._text = ''; ContentTextEditor._textX = 0.5;
        ContentTextEditor._textY = 0.7; ContentTextEditor._styleIdx = 0;
        ContentTextEditor._fontSize = 48; ContentTextEditor._emojis = [];
        document.getElementById('cte-ov')?.remove();

        const ov = document.createElement('div');
        ov.id = 'cte-ov';
        ov.style.cssText = 'position:fixed;inset:0;background:#000;z-index:10001;display:flex;flex-direction:column;';
        ov.innerHTML = `
        <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 12px;flex-shrink:0;">
            <button id="cte-close" style="background:none;border:none;color:#fff;font-size:22px;padding:6px;cursor:pointer;">\u2715</button>
            <span style="color:#fff;font-size:14px;font-weight:600;">\uD83C\uDFAC Video-Editor</span>
            <div style="display:flex;gap:6px;">
                <button id="cte-dl-png" style="background:#333;color:#fff;border:none;border-radius:8px;padding:6px 10px;font-size:12px;cursor:pointer;">\uD83D\uDDBC\uFE0F Frame</button>
                <button id="cte-export" style="background:#8B5CF6;color:#fff;border:none;border-radius:8px;padding:6px 10px;font-size:12px;font-weight:600;cursor:pointer;">\uD83C\uDFAC Export</button>
            </div>
        </div>
        <div style="flex:1;display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative;" id="cte-wrap">
            <canvas id="cte-canvas" style="max-width:100%;max-height:100%;touch-action:none;"></canvas>
            <button id="cvt-play" style="position:absolute;bottom:12px;left:50%;transform:translateX(-50%);background:rgba(0,0,0,.7);color:#fff;border:none;border-radius:50%;width:48px;height:48px;font-size:22px;cursor:pointer;z-index:2;">\u25B6</button>
        </div>
        <div style="flex-shrink:0;background:#111;padding:8px 12px 14px;max-height:55vh;overflow-y:auto;">
            <input id="cte-input" placeholder="Text eingeben..." autocomplete="off"
                style="width:100%;background:#222;border:1px solid #444;border-radius:8px;color:#fff;font-size:16px;font-weight:600;text-align:center;padding:10px;margin-bottom:8px;outline:none;box-sizing:border-box;">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                <span style="color:#888;font-size:10px;">Aa</span>
                <input type="range" id="cte-size" min="16" max="120" value="48" style="flex:1;accent-color:#3B82F6;">
                <span style="color:#888;font-size:18px;font-weight:800;">Aa</span>
                <button id="cte-emoji-btn" style="background:#222;border:1px solid #444;border-radius:8px;padding:6px 10px;font-size:18px;cursor:pointer;">\uD83D\uDE00</button>
            </div>
            <div id="cte-emoji-picker" style="display:none;margin-bottom:8px;"></div>
            <div id="cvt-anim-section"></div>
            <div id="cte-styles" style="display:flex;gap:5px;overflow-x:auto;-webkit-overflow-scrolling:touch;padding-bottom:4px;"></div>
        </div>`;

        document.body.appendChild(ov);
        document.getElementById('cte-close').onclick = () => this._cleanup();

        ContentTextEditor._canvas = document.getElementById('cte-canvas');
        ContentTextEditor._ctx = ContentTextEditor._canvas.getContext('2d');
        ContentTextEditor._renderStyles();
        ContentTextEditor._renderEmojiPicker();
        ContentTextEditor._bindEvents();

        // Override render to use animations
        this._origRender = ContentTextEditor._render.bind(ContentTextEditor);
        ContentTextEditor._render = () => this._renderFrame();

        // Load video
        this._video = document.createElement('video');
        this._video.crossOrigin = 'anonymous';
        this._video.muted = true;
        this._video.playsInline = true;
        this._video.preload = 'auto';
        this._video.onloadeddata = () => {
            const c = ContentTextEditor._canvas;
            c.width = this._video.videoWidth || 1080;
            c.height = this._video.videoHeight || 1920;
            this._renderFrame();
        };
        this._video.src = mediaUrl;

        document.getElementById('cvt-play').onclick = () => this._togglePlay();
        document.getElementById('cte-dl-png').onclick = () => ContentTextEditor._downloadPng();
        document.getElementById('cte-export').onclick = () => this._exportVideo();
        this._injectAnimUI();
        setTimeout(() => document.getElementById('cte-input')?.focus(), 500);
    },

    _injectAnimUI() {
        const target = document.getElementById('cvt-anim-section') || (() => {
            const d = document.createElement('div'); d.id = 'cvt-anim-section';
            const styles = document.getElementById('cte-styles');
            if (styles) styles.parentNode.insertBefore(d, styles);
            return d;
        })();
        if (!window.TextAnimations) { target.innerHTML = ''; return; }
        target.innerHTML = `
            <div style="margin-bottom:6px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                    <span style="color:#aaa;font-size:11px;font-weight:600;">\u2728 Text-Animation</span>
                    <div style="display:flex;align-items:center;gap:6px;">
                        <span style="color:#666;font-size:10px;">Dauer</span>
                        <select id="cvt-dur" style="background:#222;color:#fff;border:1px solid #444;border-radius:6px;padding:3px 6px;font-size:11px;">
                            <option value="0.5">0.5s</option>
                            <option value="0.8">0.8s</option>
                            <option value="1.0" selected>1.0s</option>
                            <option value="1.5">1.5s</option>
                            <option value="2.0">2.0s</option>
                        </select>
                        <button id="cvt-preview-btn" style="background:#3B82F6;color:#fff;border:none;border-radius:6px;padding:4px 10px;font-size:11px;cursor:pointer;">\u25B6 Preview</button>
                    </div>
                </div>
                ${TextAnimations.renderPicker(this._effectId)}
            </div>`;
        target.querySelectorAll('[data-fx]').forEach(b => {
            b.onclick = () => {
                this._effectId = b.dataset.fx;
                target.querySelectorAll('[data-fx]').forEach(x => x.style.borderColor = '#333');
                b.style.borderColor = '#3B82F6';
            };
        });
        const dur = document.getElementById('cvt-dur');
        if (dur) dur.onchange = () => { this._animDuration = parseFloat(dur.value); };
        const prev = document.getElementById('cvt-preview-btn');
        if (prev) prev.onclick = () => this._previewAnim();
    },

    _renderFrame() {
        const c = ContentTextEditor._canvas, ctx = ContentTextEditor._ctx;
        if (!c || !ctx) return;
        ctx.clearRect(0, 0, c.width, c.height);

        if (this._isVideo && this._video) {
            ctx.drawImage(this._video, 0, 0, c.width, c.height);
        } else if (ContentTextEditor._img && ContentTextEditor._img.complete) {
            ctx.drawImage(ContentTextEditor._img, 0, 0, c.width, c.height);
        }

        // Draw text with animation
        const text = ContentTextEditor._text;
        if (text && window.TextAnimations) {
            const s = ContentTextEditor.styles[ContentTextEditor._styleIdx];
            const fs = Math.round(ContentTextEditor._fontSize * (c.width / 400));
            const font = `${s.italic?'italic ':''}${s.w} ${fs}px ${s.fam}`;
            let progress = 1;
            if (this._animStart > 0 && this._effectId !== 'none') {
                const elapsed = (performance.now() - this._animStart) / 1000;
                progress = Math.min(1, elapsed / this._animDuration);
            }
            ctx.save(); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            TextAnimations.draw(ctx, text, ContentTextEditor._textX * c.width,
                ContentTextEditor._textY * c.height, font, fs, s,
                this._effectId, progress, c.width, c.height);
            ctx.restore();
        } else if (text) {
            // Fallback no animations
            const s = ContentTextEditor.styles[ContentTextEditor._styleIdx];
            const fs = Math.round(ContentTextEditor._fontSize * (c.width / 400));
            const font = `${s.italic?'italic ':''}${s.w} ${fs}px ${s.fam}`;
            ctx.save(); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            ContentTextEditor._drawText(ctx, text, ContentTextEditor._textX * c.width,
                ContentTextEditor._textY * c.height, font, fs, s);
            ctx.restore();
        }

        // Emojis
        ContentTextEditor._emojis.forEach(em => {
            const sz = Math.round(em.size * (c.width / 400));
            ctx.font = `${sz}px sans-serif`; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            ctx.fillText(em.emoji, em.x * c.width, em.y * c.height);
        });
    },

    _previewAnim() {
        this._animStart = performance.now();
        const animate = () => {
            this._renderFrame();
            const elapsed = (performance.now() - this._animStart) / 1000;
            if (elapsed < this._animDuration + 0.5) requestAnimationFrame(animate);
        };
        animate();
    },

    _togglePlay() {
        if (!this._video) return;
        const btn = document.getElementById('cvt-play');
        if (this._isPlaying) {
            this._video.pause(); this._isPlaying = false;
            if (btn) btn.textContent = '\u25B6';
            cancelAnimationFrame(this._animFrame);
        } else {
            this._video.play(); this._isPlaying = true;
            if (btn) btn.textContent = '\u23F8';
            this._animStart = performance.now();
            const loop = () => {
                if (!this._isPlaying) return;
                this._renderFrame();
                this._animFrame = requestAnimationFrame(loop);
            };
            loop();
        }
    },

    async _exportVideo() {
        if (!this._video || this._isExporting) return;
        if (!ContentTextEditor._text && !ContentTextEditor._emojis.length) {
            Toast.error('Text oder Emoji hinzuf\u00fcgen'); return;
        }
        this._isExporting = true;
        const btn = document.getElementById('cte-export');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Export...';
        try {
            const c = ContentTextEditor._canvas;
            const stream = c.captureStream(30);
            const recorder = new MediaRecorder(stream, { mimeType: 'video/webm;codecs=vp9', videoBitsPerSecond: 5000000 });
            const chunks = [];
            recorder.ondataavailable = e => { if (e.data.size > 0) chunks.push(e.data); };

            const done = new Promise(res => { recorder.onstop = () => res(); });
            recorder.start();
            this._video.currentTime = 0;
            this._animStart = performance.now();
            await this._video.play();
            this._isPlaying = true;

            const renderLoop = () => {
                if (this._video.ended || this._video.paused) {
                    recorder.stop(); this._isPlaying = false; return;
                }
                this._renderFrame();
                requestAnimationFrame(renderLoop);
            };
            renderLoop();
            this._video.onended = () => { recorder.stop(); this._isPlaying = false; };

            // Safety timeout 60s
            setTimeout(() => { if (recorder.state === 'recording') { recorder.stop(); this._isPlaying = false; } }, 60000);
            await done;

            const blob = new Blob(chunks, { type: 'video/webm' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url; a.download = 'content_video_' + Date.now() + '.webm';
            document.body.appendChild(a); a.click();
            setTimeout(() => { a.remove(); URL.revokeObjectURL(url); }, 2000);
            Toast.success('\u2705 Video exportiert!');
        } catch (err) {
            Toast.error('Export fehlgeschlagen: ' + err.message);
        }
        this._isExporting = false;
        btn.disabled = false; btn.innerHTML = '\uD83C\uDFAC Export';
    },

    _cleanup() {
        if (this._video) { this._video.pause(); this._video.src = ''; this._video = null; }
        this._isPlaying = false;
        cancelAnimationFrame(this._animFrame);
        document.getElementById('cte-ov')?.remove();
    }
};

// Monkey-patch: intercept ContentTextEditor.open to route videos
(function() {
    const origOpen = ContentTextEditor.open.bind(ContentTextEditor);
    ContentTextEditor.open = function(url) {
        if (window.ContentVideoText && ContentVideoText.isVideoUrl(url)) {
            ContentVideoText.open(url);
        } else {
            origOpen(url);
            setTimeout(() => ContentVideoText._injectAnimUI(), 400);
        }
    };
})();
