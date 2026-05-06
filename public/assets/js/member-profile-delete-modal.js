/**
 * member-profile-delete-modal.js v1.0
 * Sauberes DSGVO-Lösch-Modal — überschreibt den primitiven confirm()-Dialog
 * aus member-profile.js v2.2 via Capture-phase + stopImmediatePropagation.
 *
 * UX:
 * 1. Status-Check: Wenn bereits Request läuft → Info-Modal
 * 2. Sonst: Modal mit Erklärung (was wird gelöscht), optionaler Reason,
 *    Pflicht-Eingabe "LÖSCHEN" zur Bestätigung
 * 3. Submit erst aktiv wenn alles korrekt
 * 4. Reason wird als {reason: '...'} an /privacy/delete-request gesendet
 *    (Backend ComplianceController v1.8 unterstützt das bereits)
 */
(function () {
'use strict';

/* ─── CSS ─── */
var sty = document.createElement('style');
sty.textContent = ''
+ '.mpd-overlay{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:10000;display:flex;align-items:center;justify-content:center;padding:16px;animation:mpdFade .2s}'
+ '.mpd-modal{background:#fff;border-radius:18px;width:100%;max-width:440px;padding:24px 22px 20px;position:relative;animation:mpdSlide .25s;max-height:92vh;overflow-y:auto}'
+ '.dark .mpd-modal{background:#1e293b;color:#e2e8f0}'
+ '.mpd-close{position:absolute;top:10px;right:14px;background:none;border:none;font-size:22px;color:#94a3b8;cursor:pointer;line-height:1;padding:4px 8px;border-radius:6px}'
+ '.mpd-close:hover{background:rgba(128,128,128,.12)}'
+ '.mpd-icon{width:48px;height:48px;border-radius:50%;background:#fee2e2;display:flex;align-items:center;justify-content:center;font-size:24px;margin-bottom:12px}'
+ '.dark .mpd-icon{background:rgba(239,68,68,.18)}'
+ '.mpd-title{font-size:18px;font-weight:700;margin:0 0 6px;color:#dc2626}'
+ '.dark .mpd-title{color:#fca5a5}'
+ '.mpd-sub{font-size:13px;color:#64748b;margin:0 0 16px;line-height:1.5}'
+ '.dark .mpd-sub{color:#94a3b8}'
+ '.mpd-info-box{background:#fef3c7;border:1px solid #fde68a;border-radius:10px;padding:11px 13px;margin-bottom:14px;font-size:12px;color:#78350f;line-height:1.5}'
+ '.dark .mpd-info-box{background:rgba(251,191,36,.1);border-color:rgba(251,191,36,.25);color:#fde68a}'
+ '.mpd-info-box b{display:block;margin-bottom:4px}'
+ '.mpd-info-box ul{margin:6px 0 0 16px;padding:0}'
+ '.mpd-info-box li{margin-bottom:2px}'
+ '.mpd-label{display:block;font-size:12px;font-weight:600;color:#475569;margin:12px 0 5px}'
+ '.dark .mpd-label{color:#cbd5e1}'
+ '.mpd-input,.mpd-textarea{width:100%;padding:10px 12px;border-radius:8px;font-size:14px;font-family:inherit;outline:none;box-sizing:border-box;background:#fff;border:1px solid #cbd5e1;color:#1e293b}'
+ '.dark .mpd-input,.dark .mpd-textarea{background:rgba(255,255,255,.06);border-color:rgba(255,255,255,.15);color:#e2e8f0}'
+ '.mpd-input:focus,.mpd-textarea:focus{border-color:#dc2626;box-shadow:0 0 0 3px rgba(220,38,38,.12)}'
+ '.mpd-textarea{resize:vertical;min-height:64px;max-height:140px}'
+ '.mpd-confirm-hint{font-size:11px;color:#64748b;margin-top:4px}'
+ '.dark .mpd-confirm-hint{color:#94a3b8}'
+ '.mpd-actions{display:flex;gap:8px;margin-top:18px}'
+ '.mpd-btn{flex:1;padding:11px 14px;border-radius:9px;font-size:14px;font-weight:600;cursor:pointer;border:none;font-family:inherit;transition:all .15s}'
+ '.mpd-btn-cancel{background:#f1f5f9;color:#475569}'
+ '.dark .mpd-btn-cancel{background:rgba(255,255,255,.07);color:#e2e8f0}'
+ '.mpd-btn-cancel:hover{background:#e2e8f0}'
+ '.mpd-btn-danger{background:#dc2626;color:#fff}'
+ '.mpd-btn-danger:hover:not(:disabled){background:#b91c1c}'
+ '.mpd-btn-danger:disabled{background:#fca5a5;cursor:not-allowed;opacity:.7}'
+ '.dark .mpd-btn-danger:disabled{background:rgba(239,68,68,.3)}'
+ '.mpd-pending{background:#dbeafe;border:1px solid #bfdbfe;border-radius:10px;padding:12px 14px;font-size:13px;color:#1e40af;line-height:1.5}'
+ '.dark .mpd-pending{background:rgba(59,130,246,.12);border-color:rgba(59,130,246,.25);color:#93c5fd}'
+ '@keyframes mpdFade{from{opacity:0}to{opacity:1}}'
+ '@keyframes mpdSlide{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}'
+ '@media(max-width:480px){.mpd-modal{padding:20px 16px 16px;border-radius:14px}.mpd-title{font-size:17px}.mpd-actions{flex-direction:column-reverse}.mpd-actions .mpd-btn{width:100%}}';
document.head.appendChild(sty);

/* ─── Helpers ─── */
function fmtDate(d) {
  if (!d) return '–';
  try {
    var s = String(d).indexOf('Z') > -1 ? d : String(d).replace(' ', 'T') + 'Z';
    return new Date(s).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
  } catch (e) { return '–'; }
}

function closeModal() {
  var ov = document.querySelector('.mpd-overlay');
  if (ov) ov.remove();
}

/* ─── Status-Modal: Anfrage läuft bereits ─── */
function showPendingModal(req) {
  closeModal();
  var ov = document.createElement('div');
  ov.className = 'mpd-overlay';
  var statusText = req.status === 'pending' ? 'Wartet auf Bearbeitung' : (req.status === 'processing' ? 'Wird gerade bearbeitet' : req.status);
  ov.innerHTML =
    '<div class="mpd-modal" role="dialog" aria-labelledby="mpd-t">' +
    '<button class="mpd-close" aria-label="Schließen">&times;</button>' +
    '<div class="mpd-icon" style="background:#dbeafe;color:#1e40af">&#8987;</div>' +
    '<h3 class="mpd-title" id="mpd-t" style="color:#1e40af">L&ouml;schanfrage l&auml;uft bereits</h3>' +
    '<p class="mpd-sub">Du hast bereits eine DSGVO-L&ouml;schanfrage gestellt.</p>' +
    '<div class="mpd-pending">' +
    '<b>Status:</b> ' + statusText + '<br>' +
    '<b>Beantragt am:</b> ' + fmtDate(req.requested_at) + '<br>' +
    'Deine Anfrage wird gem&auml;&szlig; DSGVO Art. 17 innerhalb von 30 Tagen bearbeitet. Du wirst per E-Mail benachrichtigt.' +
    '</div>' +
    '<div class="mpd-actions"><button class="mpd-btn mpd-btn-cancel" id="mpd-ok">Verstanden</button></div>' +
    '</div>';
  document.body.appendChild(ov);
  ov.addEventListener('click', function (e) { if (e.target === ov) closeModal(); });
  ov.querySelector('.mpd-close').onclick = closeModal;
  ov.querySelector('#mpd-ok').onclick = closeModal;
}

/* ─── Lösch-Modal ─── */
function showDeleteModal() {
  closeModal();
  var ov = document.createElement('div');
  ov.className = 'mpd-overlay';
  ov.innerHTML =
    '<div class="mpd-modal" role="dialog" aria-labelledby="mpd-t">' +
    '<button class="mpd-close" aria-label="Schließen">&times;</button>' +
    '<div class="mpd-icon">&#9888;&#65039;</div>' +
    '<h3 class="mpd-title" id="mpd-t">Daten endg&uuml;ltig l&ouml;schen</h3>' +
    '<p class="mpd-sub">Recht auf L&ouml;schung gem. DSGVO Art. 17. Diese Aktion kann nicht r&uuml;ckg&auml;ngig gemacht werden.</p>' +
    '<div class="mpd-info-box">' +
    '<b>Was wird gel&ouml;scht oder anonymisiert:</b>' +
    '<ul>' +
    '<li>Profil (Name, Email, Avatar)</li>' +
    '<li>Posts &amp; Kommentare (anonymisiert)</li>' +
    '<li>Chat-Verl&auml;ufe, Likes, Push-Abos</li>' +
    '<li>Kursfortschritt &amp; Pers&ouml;nlichkeitsprofile</li>' +
    '</ul>' +
    'Bearbeitungsfrist: bis zu 30 Tage.' +
    '</div>' +
    '<label class="mpd-label" for="mpd-reason">Grund (optional)</label>' +
    '<textarea class="mpd-textarea" id="mpd-reason" maxlength="500" placeholder="z.B. Account nicht mehr ben&ouml;tigt"></textarea>' +
    '<label class="mpd-label" for="mpd-confirm">Zur Best&auml;tigung tippe <b style="color:#dc2626">L&Ouml;SCHEN</b> ein</label>' +
    '<input type="text" class="mpd-input" id="mpd-confirm" autocomplete="off" placeholder="L&Ouml;SCHEN" />' +
    '<div class="mpd-confirm-hint">Der Lösch-Button aktiviert sich erst bei korrekter Eingabe.</div>' +
    '<div class="mpd-actions">' +
    '<button class="mpd-btn mpd-btn-cancel" id="mpd-cancel">Abbrechen</button>' +
    '<button class="mpd-btn mpd-btn-danger" id="mpd-submit" disabled>L&ouml;schung beantragen</button>' +
    '</div>' +
    '</div>';
  document.body.appendChild(ov);

  var inp = ov.querySelector('#mpd-confirm');
  var btn = ov.querySelector('#mpd-submit');
  var reasonEl = ov.querySelector('#mpd-reason');

  inp.addEventListener('input', function () {
    btn.disabled = inp.value.trim().toUpperCase() !== 'LÖSCHEN';
  });

  ov.querySelector('.mpd-close').onclick = closeModal;
  ov.querySelector('#mpd-cancel').onclick = closeModal;
  ov.addEventListener('click', function (e) { if (e.target === ov) closeModal(); });

  btn.onclick = async function () {
    if (btn.disabled) return;
    btn.disabled = true;
    btn.textContent = 'Wird gesendet…';
    var reason = (reasonEl.value || '').trim().slice(0, 500) || null;
    try {
      var res = await API.post('/privacy/delete-request', reason ? { reason: reason } : {});
      if (res) {
        closeModal();
        if (typeof Toast !== 'undefined' && Toast.success) {
          Toast.success('L\u00f6schanfrage eingereicht. Du wirst innerhalb von 30 Tagen benachrichtigt.');
        }
      } else {
        btn.disabled = false;
        btn.textContent = 'L\u00f6schung beantragen';
      }
    } catch (err) {
      btn.disabled = false;
      btn.textContent = 'L\u00f6schung beantragen';
      var msg = (err && err.message) || 'Fehler beim Senden der Anfrage.';
      if (typeof Toast !== 'undefined' && Toast.error) Toast.error(msg);
    }
  };

  setTimeout(function () { inp.focus(); }, 100);
}

/* ─── Click-Handler mit Status-Check ─── */
async function handleDeleteClick(ev) {
  ev.preventDefault();
  ev.stopImmediatePropagation();
  try {
    var status = await API.get('/privacy/delete-status');
    var reqs = (status && (status.requests || (status.data && status.data.requests))) || [];
    var pending = reqs.find(function (r) { return r.status === 'pending' || r.status === 'processing'; });
    if (pending) { showPendingModal(pending); return; }
  } catch (e) { /* fail-open: Modal trotzdem zeigen */ }
  showDeleteModal();
}

/* ─── Bind: Capture-phase, blockt member-profile.js Handler ─── */
document.addEventListener('click', function (e) {
  var el = e.target;
  while (el && el !== document.body) {
    if (el.id === 'delete-data') { handleDeleteClick(e); return; }
    el = el.parentNode;
  }
}, true);

})();
