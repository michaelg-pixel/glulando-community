/**
 * admin-gc-pitch-settings.js v1.0
 * Pitch-Einstellungen pro GC-Raum:
 * - Standard-Kurs (target_course_id) — wird gepitcht wenn Session leer/duenn
 * - Auto-Pitch ein/aus Toggle
 *
 * Injiziert einen Button in jede GC-Raum-Karte auf /admin/group-coaching.
 */
(function(){
'use strict';

var css = document.createElement('style'); css.id = 'gc-ps-css';
css.textContent = [
'.gc-ps-btn{display:inline-flex;align-items:center;gap:4px;font-size:12px;padding:5px 10px;border-radius:8px;border:1px solid var(--border);background:var(--bg-secondary);cursor:pointer;color:var(--text);margin-top:6px}',
'.gc-ps-btn:hover{background:var(--bg-tertiary)}',
'.gc-ps-modal{position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;animation:gc-ps-fade .2s}',
'@keyframes gc-ps-fade{from{opacity:0}to{opacity:1}}',
'.gc-ps-card{background:var(--bg-card);border-radius:14px;padding:20px;max-width:480px;width:100%;max-height:90vh;overflow-y:auto;border:1px solid var(--border)}',
'.gc-ps-title{font-size:17px;font-weight:700;margin-bottom:4px;color:var(--text)}',
'.gc-ps-sub{font-size:12px;color:var(--text-muted);margin-bottom:16px;line-height:1.4}',
'.gc-ps-row{margin-bottom:14px}',
'.gc-ps-label{display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:var(--text)}',
'.gc-ps-select,.gc-ps-input{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:8px;background:var(--bg);color:var(--text);font-size:14px}',
'.gc-ps-toggle{display:flex;align-items:center;gap:10px;padding:10px 12px;background:var(--bg-secondary);border-radius:8px;cursor:pointer}',
'.gc-ps-toggle input{width:18px;height:18px;cursor:pointer}',
'.gc-ps-hint{font-size:11px;color:var(--text-muted);margin-top:4px;line-height:1.4}',
'.gc-ps-actions{display:flex;gap:8px;margin-top:18px;justify-content:flex-end}',
'.gc-ps-btn-save{padding:10px 18px;background:var(--primary,#4f46e5);color:#fff;border:none;border-radius:8px;font-weight:600;cursor:pointer}',
'.gc-ps-btn-cancel{padding:10px 18px;background:transparent;color:var(--text-muted);border:1px solid var(--border);border-radius:8px;cursor:pointer}',
'@media(max-width:640px){.gc-ps-card{padding:16px;border-radius:12px}}'
].join('\n');
if(!document.getElementById('gc-ps-css')) document.head.appendChild(css);

/* Button auf jeder Raum-Karte einfuegen */
function injectButtons(){
 if(!location.pathname.includes('/admin/group-coaching')) return;
 if(location.pathname.includes('/edit')) return;

 document.querySelectorAll('[data-gc-room-id]').forEach(function(card){
  if(card.querySelector('.gc-ps-btn')) return;
  var roomId = card.dataset.gcRoomId;
  var btn = document.createElement('button');
  btn.className = 'gc-ps-btn';
  btn.innerHTML = '\u{1F3AF} Pitch-Einstellungen';
  btn.onclick = function(e){ e.stopPropagation(); openModal(roomId); };
  /* In den Footer-Bereich der Karte einfuegen */
  var target = card.querySelector('.gc-room-actions') || card.querySelector('.card-footer') || card.querySelector('.card-body') || card;
  target.appendChild(btn);
 });

 /* Fallback: Karten ohne data-attribute - via Edit-Buttons */
 document.querySelectorAll('[data-action="edit-gc-room"], [onclick*="editRoom"]').forEach(function(editBtn){
  var card = editBtn.closest('.card, .gc-card, [data-room-id]');
  if(!card || card.querySelector('.gc-ps-btn')) return;
  var match = (editBtn.getAttribute('onclick') || '').match(/\d+/);
  var roomId = card.dataset.roomId || (match ? match[0] : null);
  if(!roomId) return;
  var btn = document.createElement('button');
  btn.className = 'gc-ps-btn';
  btn.innerHTML = '\u{1F3AF} Pitch-Einstellungen';
  btn.onclick = function(e){ e.stopPropagation(); openModal(roomId); };
  editBtn.parentNode.insertBefore(btn, editBtn.nextSibling);
 });
}

async function openModal(roomId){
 /* Aktuellen Raum + Kurse laden */
 var roomData = null, courses = [];
 try {
  var res = await API.get('/admin/group-coaching');
  var rooms = res?.rooms || [];
  roomData = rooms.find(function(r){ return r.id == roomId; });
 } catch(e){ Toast.error('Raum konnte nicht geladen werden'); return; }
 if(!roomData){ Toast.error('Raum nicht gefunden'); return; }

 try {
  var c = await API.get('/admin/courses');
  courses = c?.courses || [];
 } catch(e){}

 var autoPitch = !!roomData.auto_pitch_enabled;
 var targetId = roomData.target_course_id || '';

 var overlay = document.createElement('div');
 overlay.className = 'gc-ps-modal';
 overlay.innerHTML =
  '<div class="gc-ps-card">' +
   '<div class="gc-ps-title">\u{1F3AF} Pitch-Einstellungen</div>' +
   '<div class="gc-ps-sub">Konfiguriere wie der KI-Agent am Ende der Session pitcht.</div>' +
   '<div class="gc-ps-row">' +
    '<label class="gc-ps-toggle">' +
     '<input type="checkbox" id="gc-ps-auto"' + (autoPitch ? ' checked' : '') + '>' +
     '<span><strong>Auto-Pitch aktiv</strong><div class="gc-ps-hint">KI sendet automatisch Kurs-Empfehlung wenn Session endet.</div></span>' +
    '</label>' +
   '</div>' +
   '<div class="gc-ps-row">' +
    '<label class="gc-ps-label">Standard-Pitch-Kurs (Fallback)</label>' +
    '<select class="gc-ps-select" id="gc-ps-course">' +
     '<option value="">\u2014 Automatisch w\u00e4hlen \u2014</option>' +
     courses.map(function(c){
      var sel = c.id == targetId ? ' selected' : '';
      return '<option value="' + c.id + '"' + sel + '>' + esc(c.title) + '</option>';
     }).join('') +
    '</select>' +
    '<div class="gc-ps-hint">Wird gepitcht wenn die Session leer/duenn ist (wenig Fragen). Ohne Auswahl: KI nimmt Kurs mit h\u00f6chster Priorit\u00e4t.</div>' +
   '</div>' +
   '<div class="gc-ps-actions">' +
    '<button class="gc-ps-btn-cancel" id="gc-ps-cancel">Abbrechen</button>' +
    '<button class="gc-ps-btn-save" id="gc-ps-save">\u{1F4BE} Speichern</button>' +
   '</div>' +
  '</div>';
 document.body.appendChild(overlay);

 overlay.addEventListener('click', function(e){ if(e.target === overlay) overlay.remove(); });
 overlay.querySelector('#gc-ps-cancel').onclick = function(){ overlay.remove(); };

 overlay.querySelector('#gc-ps-save').onclick = async function(){
  var btn = this;
  btn.disabled = true; btn.textContent = '\u23F3...';
  var newAuto = overlay.querySelector('#gc-ps-auto').checked;
  var newCourseId = overlay.querySelector('#gc-ps-course').value || null;
  try {
   await API.patch('/admin/group-coaching/' + roomId, {
    auto_pitch_enabled: newAuto ? 1 : 0,
    target_course_id: newCourseId ? parseInt(newCourseId) : null
   });
   Toast.success('Pitch-Einstellungen gespeichert');
   overlay.remove();
  } catch(e){
   Toast.error(e?.message || 'Fehler beim Speichern');
   btn.disabled = false; btn.textContent = '\u{1F4BE} Speichern';
  }
 };
}

function esc(s){
 return s ? String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;') : '';
}

/* Observer */
var obs = new MutationObserver(function(){ injectButtons(); });
obs.observe(document.body, { childList: true, subtree: true });
setTimeout(injectButtons, 800);

if (typeof Router !== 'undefined' && Router.afterEach) {
 Router.afterEach(function(){ setTimeout(injectButtons, 400); });
}

})();
