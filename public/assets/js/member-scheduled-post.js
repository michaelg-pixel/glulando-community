/**
 * member-scheduled-post.js v1.0
 * Geplanter Post für Member: "Später posten"-Button im Composer
 * – Öffnet Datum/Uhrzeit-Picker
 * – Erstellt Post mit scheduled_at-Parameter
 * – Zeigt eigene geplante Posts in einer kleinen Liste
 */
(function () {
'use strict';

var COMPOSER_IDS = [
    { ta: 'cf-post-ta',  send: 'cf-send',    wrap: 'cf-composer-full' },
    { ta: 'post-content', send: 'submit-post', wrap: 'post-composer'   }
];

/* ── "Später" Button in Composer einfügen ── */
function injectScheduleButton(cfg) {
    var sendBtn = document.getElementById(cfg.send);
    if (!sendBtn || sendBtn.parentNode.querySelector('.gl-schedule-btn')) return;

    var btn = document.createElement('button');
    btn.className = 'gl-schedule-btn btn btn-ghost btn-sm';
    btn.innerHTML = '🕐 Später';
    btn.title = 'Geplant posten';
    btn.style.cssText = 'margin-right:4px';

    btn.onclick = function (e) {
        e.preventDefault();
        var ta = document.getElementById(cfg.ta);
        var content = ta ? ta.value.trim() : '';
        if (!content) { Toast.error('Bitte zuerst Text eingeben'); return; }
        showSchedulePicker(content, cfg);
    };

    sendBtn.parentNode.insertBefore(btn, sendBtn);
}

/* ── Datums/Uhrzeit-Picker ── */
function showSchedulePicker(content, cfg) {
    var old = document.getElementById('gl-schedule-overlay');
    if (old) old.remove();

    /* Min-Zeit: jetzt + 5 Minuten */
    var minDt = new Date(Date.now() + 5 * 60 * 1000);
    var minStr = minDt.toISOString().slice(0, 16);

    /* Default: morgen 09:00 */
    var defDt = new Date();
    defDt.setDate(defDt.getDate() + 1);
    defDt.setHours(9, 0, 0, 0);
    var defStr = defDt.toISOString().slice(0, 16);

    var overlay = document.createElement('div');
    overlay.id = 'gl-schedule-overlay';
    overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:flex-end;justify-content:center';

    overlay.innerHTML =
        '<div style="background:var(--bg-card,#fff);border-radius:16px 16px 0 0;padding:22px 18px 30px;width:100%;max-width:480px;box-shadow:0 -4px 24px rgba(0,0,0,.15)">' +
            '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">' +
                '<b style="font-size:15px">🕐 Wann soll der Post erscheinen?</b>' +
                '<button id="gl-sch-close" style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted)">✕</button>' +
            '</div>' +

            /* Vorschau */
            '<div style="background:var(--bg,#f5f6f8);border-radius:10px;padding:10px 13px;margin-bottom:14px;font-size:13px;color:var(--text-muted);max-height:60px;overflow:hidden">' +
                '<div id="gl-sch-preview" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">' + escapeHtml(content.substring(0, 120)) + '</div>' +
            '</div>' +

            /* Schnell-Auswahl */
            '<div style="display:flex;gap:7px;margin-bottom:14px;flex-wrap:wrap">' +
                quickBtn('Heute Abend 20:00', todayAt(20)) +
                quickBtn('Morgen 09:00', tomorrowAt(9)) +
                quickBtn('Morgen 18:00', tomorrowAt(18)) +
                quickBtn('In 2 Stunden', inHours(2)) +
            '</div>' +

            /* Custom datetime */
            '<label style="font-size:12px;color:var(--text-muted);display:block;margin-bottom:6px">Oder eigene Zeit wählen:</label>' +
            '<input type="datetime-local" id="gl-sch-dt" min="' + minStr + '" value="' + defStr + '" ' +
                'style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:10px;font-size:14px;box-sizing:border-box;font-family:inherit;color:var(--text);background:var(--bg)">' +

            '<div id="gl-sch-summary" style="text-align:center;font-size:13px;color:var(--primary,#1a9e7a);margin-top:10px;font-weight:600"></div>' +

            '<button id="gl-sch-submit" style="margin-top:14px;width:100%;padding:13px;background:var(--primary,#1a9e7a);color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:700;cursor:pointer">📅 Planen</button>' +
        '</div>';

    document.body.appendChild(overlay);

    var dtInput = overlay.querySelector('#gl-sch-dt');
    var summary = overlay.querySelector('#gl-sch-summary');

    function updateSummary() {
        if (!dtInput.value) { summary.textContent = ''; return; }
        var d = new Date(dtInput.value);
        summary.textContent = 'Post erscheint am ' + d.toLocaleDateString('de-DE', { weekday: 'long', day: '2-digit', month: 'long' }) + ' um ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) + ' Uhr';
    }
    dtInput.addEventListener('input', updateSummary);
    updateSummary();

    /* Quick-Buttons */
    overlay.querySelectorAll('.gl-sch-quick').forEach(function (b) {
        b.onclick = function () {
            dtInput.value = b.dataset.val;
            updateSummary();
            overlay.querySelectorAll('.gl-sch-quick').forEach(function (x) { x.style.background = ''; x.style.color = ''; });
            b.style.background = 'var(--primary,#1a9e7a)';
            b.style.color = '#fff';
        };
    });

    overlay.querySelector('#gl-sch-close').onclick = function () { overlay.remove(); };
    overlay.addEventListener('click', function (e) { if (e.target === overlay) overlay.remove(); });

    overlay.querySelector('#gl-sch-submit').onclick = async function () {
        var val = dtInput.value;
        if (!val) { Toast.error('Bitte Datum wählen'); return; }
        var scheduledAt = new Date(val).toISOString();

        var submitBtn = overlay.querySelector('#gl-sch-submit');
        submitBtn.disabled = true;
        submitBtn.textContent = '⏳ Wird geplant...';

        try {
            var res = await API.post('/posts', { content: content, scheduled_at: scheduledAt });
            if (res) {
                overlay.remove();
                /* Composer leeren */
                var ta = document.getElementById(cfg.ta);
                if (ta) { ta.value = ''; ta.dispatchEvent(new Event('input')); }
                var wrap = document.getElementById(cfg.wrap);
                if (wrap) wrap.style.display = 'none';
                /* Draft löschen */
                try { localStorage.removeItem('gl_post_draft'); } catch (e) {}
                Toast.success('📅 Post geplant für ' + new Date(scheduledAt).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }));
            } else {
                Toast.error('Fehler beim Planen');
                submitBtn.disabled = false;
                submitBtn.textContent = '📅 Planen';
            }
        } catch (err) {
            Toast.error(err?.message || 'Fehler');
            submitBtn.disabled = false;
            submitBtn.textContent = '📅 Planen';
        }
    };
}

/* ── Hilfsfunktionen ── */
function quickBtn(label, val) {
    return '<button class="gl-sch-quick" data-val="' + val + '" style="background:var(--bg,#f5f6f8);border:1px solid var(--border);border-radius:20px;padding:6px 12px;font-size:12px;cursor:pointer;white-space:nowrap">' + label + '</button>';
}

function pad(n) { return n < 10 ? '0' + n : n; }
function dtStr(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
function todayAt(h) { var d = new Date(); d.setHours(h, 0, 0, 0); return dtStr(d); }
function tomorrowAt(h) { var d = new Date(); d.setDate(d.getDate() + 1); d.setHours(h, 0, 0, 0); return dtStr(d); }
function inHours(n) { return dtStr(new Date(Date.now() + n * 3600 * 1000)); }
function escapeHtml(s) { return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

/* ── Observer ── */
var obs = new MutationObserver(function () {
    COMPOSER_IDS.forEach(function (cfg) {
        if (document.getElementById(cfg.send)) injectScheduleButton(cfg);
    });
});
obs.observe(document.body, { childList: true, subtree: true });
setTimeout(function () {
    COMPOSER_IDS.forEach(function (cfg) {
        if (document.getElementById(cfg.send)) injectScheduleButton(cfg);
    });
}, 800);

})();
