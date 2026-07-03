/**
 * glulando.de — Page Builder 1:1 Screenshot-Klon v1.0
 * Toolbar-Button im Page Builder: Screenshot hochladen → KI baut die Seite
 * 1:1 als editierbare Sections nach (POST /admin/lp-builder/ki-clone).
 *
 * - Client-seitiges Downscaling (max 1400px Breite, JPEG) spart Upload + Tokens
 * - Ersetzt den aktuellen Seiteninhalt via LPBuilder.setData() → Ctrl+Z möglich
 */
(function() {
var _ready = setInterval(function() {
    if (typeof LPBuilder === 'undefined') return;
    clearInterval(_ready); init();
}, 300);

var _file = null;
var _busy = false;

function init() {
    var orig = LPBuilder.render;
    LPBuilder.render = function() { orig.apply(this, arguments); hookToolbar(); };
    injectStyles();
    hookToolbar();
}

function hookToolbar() {
    var tb = document.querySelector('.b-toolbar-right') || document.querySelector('.b-actions');
    if (!tb || tb.querySelector('#lpclone-btn')) return;
    var btn = document.createElement('button');
    btn.id = 'lpclone-btn'; btn.className = 'btn btn-sm btn-ghost'; btn.title = '1:1 Klon aus Screenshot';
    btn.innerHTML = '<i class="fas fa-clone"></i>';
    btn.onclick = openModal;
    tb.insertBefore(btn, tb.firstChild);
}

// ─── Modal ──────────────────────────────────────────────────────────────────
function openModal() {
    closeModal();
    var m = document.createElement('div'); m.id = 'lpclone-modal';
    m.innerHTML = '<div class="lpclone-overlay"></div>'
        + '<div class="lpclone-box">'
        + '<div class="lpclone-title"><i class="fas fa-clone"></i> 1:1 Klon aus Screenshot</div>'
        + '<p class="lpclone-desc">Lade einen Screenshot einer Webseite hoch (gerne auch Full-Page). Die KI baut Layout, Farben, Texte und Sections 1:1 als editierbare Seite nach.</p>'
        + '<div class="lpclone-drop" id="lpclone-drop"><i class="fas fa-image"></i><span>Screenshot hierher ziehen oder klicken</span><small>JPG, PNG, WebP</small></div>'
        + '<input type="file" id="lpclone-file" accept="image/jpeg,image/png,image/webp" style="display:none">'
        + '<div class="lpclone-preview" id="lpclone-preview" style="display:none"></div>'
        + '<div class="lpclone-warn"><i class="fas fa-triangle-exclamation"></i> Ersetzt den aktuellen Seiteninhalt (Ctrl+Z macht es rückgängig).</div>'
        + '<div class="lpclone-status" id="lpclone-status"></div>'
        + '<div class="lpclone-actions">'
        + '<button class="lpclone-cancel" id="lpclone-cancel">Abbrechen</button>'
        + '<button class="lpclone-go" id="lpclone-go" disabled><i class="fas fa-wand-magic-sparkles"></i> Klonen starten</button>'
        + '</div></div>';
    document.body.appendChild(m);

    var drop = document.getElementById('lpclone-drop');
    var input = document.getElementById('lpclone-file');
    drop.onclick = function() { input.click(); };
    drop.ondragover = function(e) { e.preventDefault(); drop.classList.add('over'); };
    drop.ondragleave = function() { drop.classList.remove('over'); };
    drop.ondrop = function(e) { e.preventDefault(); drop.classList.remove('over'); if (e.dataTransfer.files[0]) pickFile(e.dataTransfer.files[0]); };
    input.onchange = function() { if (input.files[0]) pickFile(input.files[0]); };
    document.querySelector('#lpclone-modal .lpclone-overlay').onclick = function() { if (!_busy) closeModal(); };
    document.getElementById('lpclone-cancel').onclick = function() { if (!_busy) closeModal(); };
    document.getElementById('lpclone-go').onclick = startClone;
}

function closeModal() { var m = document.getElementById('lpclone-modal'); if (m) m.remove(); _file = null; _busy = false; }

function pickFile(f) {
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { Toast.error('Nur JPG, PNG oder WebP'); return; }
    if (f.size > 25 * 1024 * 1024) { Toast.error('Bild zu groß (max. 25 MB)'); return; }
    _file = f;
    var pv = document.getElementById('lpclone-preview');
    var drop = document.getElementById('lpclone-drop');
    var url = URL.createObjectURL(f);
    pv.innerHTML = '<img src="' + url + '" alt=""><div class="lpclone-fname">' + esc(f.name) + ' (' + (f.size / 1024 / 1024).toFixed(1) + ' MB)</div>';
    pv.style.display = 'block'; drop.style.display = 'none';
    document.getElementById('lpclone-go').disabled = false;
}

// ─── Klon-Prozess ───────────────────────────────────────────────────────────
async function startClone() {
    if (!_file || _busy) return;
    _busy = true;
    var go = document.getElementById('lpclone-go');
    var cancel = document.getElementById('lpclone-cancel');
    go.disabled = true; cancel.disabled = true;

    try {
        setStatus('<i class="fas fa-spinner fa-spin"></i> Screenshot wird vorbereitet...');
        var dataUrl = await downscale(_file);

        setStatus('<i class="fas fa-spinner fa-spin"></i> KI analysiert Layout, Farben & Texte... <small>(bei langen Seiten bis zu 2 Min)</small>');
        var r = await API.post('/admin/lp-builder/ki-clone', { image: dataUrl });

        if (r && r.pageData && r.pageData.sections && r.pageData.sections.length) {
            LPBuilder.setData(r.pageData);
            Toast.success('Klon erstellt: ' + r.sections + ' Sections \u2014 jetzt Bilder ersetzen & feintunen!');
            closeModal();
        } else {
            setStatus('<span class="lpclone-err">Keine Sections erkannt. Bitte einen vollständigeren Screenshot versuchen.</span>');
            _busy = false; go.disabled = false; cancel.disabled = false;
        }
    } catch (e) {
        var msg = (e && e.message) ? e.message : 'Klon fehlgeschlagen';
        setStatus('<span class="lpclone-err">' + esc(msg) + '</span>');
        _busy = false; go.disabled = false; cancel.disabled = false;
    }
}

function setStatus(html) { var s = document.getElementById('lpclone-status'); if (s) s.innerHTML = html; }

/**
 * Downscaling im Browser: max. 1400px Breite, max. ~28000px Höhe (Canvas-Limit),
 * Export als JPEG 0.85 → deutlich kleinerer Upload.
 */
function downscale(file) {
    return new Promise(function(resolve, reject) {
        var img = new Image();
        img.onload = function() {
            try {
                var MAX_W = 1400, MAX_H = 28000;
                var scale = Math.min(1, MAX_W / img.width, MAX_H / img.height);
                var w = Math.round(img.width * scale), h = Math.round(img.height * scale);
                var c = document.createElement('canvas'); c.width = w; c.height = h;
                var ctx = c.getContext('2d');
                ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, w, h); // PNG-Transparenz → weiß
                ctx.drawImage(img, 0, 0, w, h);
                var out = c.toDataURL('image/jpeg', 0.85);
                URL.revokeObjectURL(img.src);
                resolve(out);
            } catch (err) { reject(new Error('Bild konnte nicht verarbeitet werden')); }
        };
        img.onerror = function() { reject(new Error('Bild konnte nicht geladen werden')); };
        img.src = URL.createObjectURL(file);
    });
}

function esc(s) { var d = document.createElement('div'); d.textContent = String(s || ''); return d.innerHTML; }

// ─── CSS ────────────────────────────────────────────────────────────────────
function injectStyles() {
    if (document.getElementById('lpclone-css')) return;
    var s = document.createElement('style'); s.id = 'lpclone-css';
    s.textContent = '#lpclone-modal .lpclone-overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9998}'
        + '#lpclone-modal .lpclone-box{position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:var(--bg-card,#fff);border-radius:18px;padding:24px;z-index:9999;width:92%;max-width:460px;box-shadow:0 24px 70px rgba(0,0,0,.25)}'
        + '.lpclone-title{font-weight:700;font-size:16px;color:#8b5cf6;margin-bottom:8px}.lpclone-title i{margin-right:6px}'
        + '.lpclone-desc{font-size:13px;color:#64748b;line-height:1.6;margin-bottom:16px}'
        + '.lpclone-drop{border:2px dashed #cbd5e1;border-radius:14px;padding:34px 16px;text-align:center;cursor:pointer;color:#94a3b8;transition:all .15s;display:flex;flex-direction:column;gap:6px;align-items:center}'
        + '.lpclone-drop:hover,.lpclone-drop.over{border-color:#8b5cf6;color:#8b5cf6;background:color-mix(in srgb,#8b5cf6 5%,transparent)}'
        + '.lpclone-drop i{font-size:26px}.lpclone-drop small{font-size:11px;opacity:.7}'
        + '.lpclone-preview img{width:100%;max-height:220px;object-fit:cover;object-position:top;border-radius:12px;border:1px solid var(--border,#e2e8f0)}'
        + '.lpclone-fname{font-size:12px;color:#64748b;margin-top:6px;text-align:center}'
        + '.lpclone-warn{font-size:12px;color:#92400e;background:#fff7ed;border-radius:10px;padding:8px 12px;margin-top:14px}.lpclone-warn i{margin-right:5px}'
        + '.lpclone-status{min-height:22px;font-size:13px;color:#64748b;margin-top:12px;text-align:center}.lpclone-status small{display:block;font-size:11px;opacity:.75;margin-top:2px}'
        + '.lpclone-err{color:#dc2626}'
        + '.lpclone-actions{display:flex;gap:10px;margin-top:16px}'
        + '.lpclone-cancel{flex:1;padding:11px;border:1px solid var(--border,#e2e8f0);border-radius:11px;background:transparent;color:#64748b;cursor:pointer;font-size:14px}'
        + '.lpclone-go{flex:2;padding:11px;border:none;border-radius:11px;background:linear-gradient(135deg,#8b5cf6,#6d28d9);color:#fff;font-weight:700;font-size:14px;cursor:pointer;transition:opacity .15s}'
        + '.lpclone-go:disabled{opacity:.5;cursor:not-allowed}.lpclone-go i{margin-right:6px}'
        + '@media(max-width:640px){#lpclone-modal .lpclone-box{width:94%;padding:18px}}';
    document.head.appendChild(s);
}
})();
