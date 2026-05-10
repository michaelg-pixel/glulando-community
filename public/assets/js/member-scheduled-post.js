/**
 * member-scheduled-post.js v1.1
 * Geplanter Post – Fix: WA-Composer + CF-Composer + Enhance-Composer
 */
(function () {
'use strict';

/* Alle Composer-Varianten */
var CONFIGS = [
    { ta: 'wa-post-ta',   send: 'wa-send',    wrap: 'wa-composer',      isSpa: true  },
    { ta: 'cf-post-ta',   send: 'cf-send',    wrap: 'cf-composer-full', isSpa: false },
    { ta: 'post-content', send: 'submit-post', wrap: 'post-composer',   isSpa: false }
];

function injectScheduleButton(cfg) {
    var sendBtn = document.getElementById(cfg.send);
    if (!sendBtn || sendBtn.parentNode.querySelector('.gl-schedule-btn')) return;

    var btn = document.createElement('button');
    btn.className = 'gl-schedule-btn';
    btn.innerHTML = '🕐';
    btn.title = 'Geplant posten';
    btn.style.cssText = 'background:none;border:none;cursor:pointer;font-size:18px;padding:4px;opacity:.65;flex-shrink:0';

    btn.onclick = function (e) {
        e.preventDefault();
        e.stopPropagation();
        var ta = document.getElementById(cfg.ta);
        var content = ta ? ta.value.trim() : '';
        if (!content) { Toast.error('Bitte zuerst Text eingeben'); return; }
        showSchedulePicker(content, cfg);
    };

    /* Vor Send-Button einfügen */
    sendBtn.parentNode.insertBefore(btn, sendBtn);
}

function showSchedulePicker(content, cfg) {
    var old = document.getElementById('gl-schedule-overlay');
    if (old) old.remove();

    var minDt = new Date(Date.now() + 5 * 60 * 1000);
    var minStr = minDt.toISOString().slice(0, 16);
    var defDt = new Date(); defDt.setDate(defDt.getDate() + 1); defDt.setHours(9, 0, 0, 0);
    var defStr = defDt.toISOString().slice(0, 16);

    var overlay = document.createElement('div');
    overlay.id = 'gl-schedule-overlay';
    overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-end;justify-content:center;padding:0';

    overlay.innerHTML =
        '<div style="background:var(--bg-card,#1a2332);border-radius:18px 18px 0 0;padding:22px 18px 36px;width:100%;max-width:520px;box-shadow:0 -4px 30px rgba(0,0,0,.3)">' +
            '<div style="width:36px;height:4px;background:var(--border);border-radius:4px;margin:0 auto 18px"></div>' +
            '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">' +
                '<b style="font-size:15px">🕐 Post einplanen</b>' +
                '<button id="gl-sch-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-muted);line-height:1">✕</button>' +
            '</div>' +

            '<div style="background:var(--bg-hover,rgba(255,255,255,.06));border-radius:10px;padding:10px 13px;margin-bottom:16px;font-size:13px;color:var(--text-muted)">' +
                '<div style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">' + esc(content.substring(0, 120)) + '</div>' +
            '</div>' +

            '<div style="display:flex;gap:7px;margin-bottom:16px;flex-wrap:wrap">' +
                qBtn('Heute 20:00', todayAt(20)) +
                qBtn('Morgen 09:00', tomorrowAt(9)) +
                qBtn('Morgen 18:00', tomorrowAt(18)) +
                qBtn('In 2 Stunden', inHours(2)) +
            '</div>' +

            '<label style="font-size:12px;color:var(--text-muted);display:block;margin-bottom:7px">Eigene Zeit:</label>' +
            '<input type="datetime-local" id="gl-sch-dt" min="' + minStr + '" value="' + defStr + '" ' +
                'style="width:100%;padding:11px 13px;border:1.5px solid var(--border);border-radius:10px;font-size:15px;box-sizing:border-box;font-family:inherit;color:var(--text);background:var(--bg-hover,rgba(255,255,255,.06))">' +

            '<div id="gl-sch-summary" style="text-align:center;font-size:13px;color:var(--primary,#1a9e7a);margin-top:10px;font-weight:600;min-height:20px"></div>' +

            '<button id="gl-sch-submit" style="margin-top:16px;width:100%;padding:14px;background:var(--primary,#1a9e7a);color:#fff;border:none;border-radius:12px;font-size:15px;font-weight:700;cursor:pointer">📅 Post einplanen</button>' +
        '</div>';

    document.body.appendChild(overlay);

    var dtInput = overlay.querySelector('#gl-sch-dt');
    var summary = overlay.querySelector('#gl-sch-summary');

    function updateSummary() {
        if (!dtInput.value) { summary.textContent = ''; return; }
        var d = new Date(dtInput.value);
        summary.textContent = 'Erscheint ' + d.toLocaleDateString('de-DE', { weekday: 'long', day: '2-digit', month: 'long' }) + ' um ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) + ' Uhr';
    }
    dtInput.addEventListener('input', updateSummary);
    updateSummary();

    overlay.querySelectorAll('.gl-sch-q').forEach(function (b) {
        b.onclick = function () {
            dtInput.value = b.dataset.v;
            updateSummary();
            overlay.querySelectorAll('.gl-sch-q').forEach(function (x) { x.style.background = 'var(--bg-hover,rgba(255,255,255,.08))'; x.style.color = ''; });
            b.style.background = 'var(--primary,#1a9e7a)'; b.style.color = '#fff';
        };
    });

    overlay.querySelector('#gl-sch-close').onclick = function () { overlay.remove(); };
    overlay.addEventListener('click', function (e) { if (e.target === overlay) overlay.remove(); });

    overlay.querySelector('#gl-sch-submit').onclick = async function () {
        var val = dtInput.value;
        if (!val) { Toast.error('Bitte Datum wählen'); return; }
        var scheduledAt = new Date(val).toISOString();
        var sb = overlay.querySelector('#gl-sch-submit');
        sb.disabled = true; sb.textContent = '⏳ Wird geplant...';

        try {
            var res = await API.post('/posts', { content: content, scheduled_at: scheduledAt });
            if (res) {
                overlay.remove();
                var ta = document.getElementById(cfg.ta);
                if (ta) { ta.value = ''; ta.dispatchEvent(new Event('input')); }
                /* WA-Composer schliessen */
                if (cfg.isSpa) {
                    var comp = document.getElementById(cfg.wrap);
                    var fab = document.getElementById('wa-fab');
                    if (comp) comp.classList.remove('open');
                    if (fab) fab.style.display = 'flex';
                } else {
                    var wrap = document.getElementById(cfg.wrap);
                    if (wrap) wrap.style.display = 'none';
                }
                try { localStorage.removeItem('gl_post_draft'); } catch (e) {}
                var d = new Date(scheduledAt);
                Toast.success('📅 Geplant für ' + d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' }) + ' ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }));
            } else {
                Toast.error('Fehler beim Planen');
                sb.disabled = false; sb.textContent = '📅 Post einplanen';
            }
        } catch (err) {
            Toast.error(err?.message || 'Fehler');
            sb.disabled = false; sb.textContent = '📅 Post einplanen';
        }
    };
}

function qBtn(label, val) {
    return '<button class="gl-sch-q" data-v="' + val + '" style="background:var(--bg-hover,rgba(255,255,255,.08));border:1px solid var(--border);border-radius:20px;padding:7px 13px;font-size:12px;cursor:pointer;white-space:nowrap;color:var(--text)">' + label + '</button>';
}
function pad(n) { return n < 10 ? '0' + n : n; }
function dtStr(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
function todayAt(h) { var d = new Date(); d.setHours(h, 0, 0, 0); return dtStr(d); }
function tomorrowAt(h) { var d = new Date(); d.setDate(d.getDate() + 1); d.setHours(h, 0, 0, 0); return dtStr(d); }
function inHours(n) { return dtStr(new Date(Date.now() + n * 3600 * 1000)); }
function esc(s) { return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

/* Observer */
var obs = new MutationObserver(function () {
    CONFIGS.forEach(function (cfg) {
        if (document.getElementById(cfg.send)) injectScheduleButton(cfg);
    });
});
obs.observe(document.body, { childList: true, subtree: true });
setTimeout(function () {
    CONFIGS.forEach(function (cfg) {
        if (document.getElementById(cfg.send)) injectScheduleButton(cfg);
    });
}, 600);

})();
