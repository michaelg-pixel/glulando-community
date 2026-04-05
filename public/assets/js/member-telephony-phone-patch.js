/**
 * member-telephony-phone-patch.js v1.0
 * Patch: Fuegt Telefonnummer-Eingabe zum Consent-Widget hinzu
 * + Zeigt das Widget auch im Profil/Settings-Bereich an
 *
 * Telefonnummer wird in users.phone gespeichert.
 * Ohne Telefonnummer sind outbound Calls nicht moeglich.
 */
(function(){
'use strict';

var patchApplied = false;

// Patch MemberTelephonyConsent.init um Phone-Feld einzufuegen
var origInit = window.MemberTelephonyConsent?.init;
if (origInit) {
 window.MemberTelephonyConsent.init = function(containerId) {
  origInit.call(this, containerId);
  // Warte bis Consent-Widget gerendert ist, dann Phone-Feld einfuegen
  setTimeout(function(){ injectPhoneField(containerId); }, 300);
 };
}

// Phone-Feld in Settings-Seite einbauen (wenn /settings oder /profile offen)
var obs = new MutationObserver(function(){
 if (patchApplied) return;
 var settingsEl = document.querySelector('[data-section="datenschutz"], [data-section="privacy"], #telephony-consent-panel');
 if (!settingsEl) return;

 // Wenn das Consent-Panel da ist aber noch kein Phone-Feld
 var tcContainer = settingsEl.querySelector('.tc-container') || document.querySelector('.tc-container');
 if (tcContainer && !document.getElementById('tc-phone-field')) {
  injectPhoneField();
 }
});
obs.observe(document.body, {childList: true, subtree: true});

async function injectPhoneField(containerId) {
 var tcHeader = document.querySelector('.tc-header');
 if (!tcHeader || document.getElementById('tc-phone-field')) return;
 patchApplied = true;

 // Aktuelle Telefonnummer laden
 var phone = '';
 try {
  var res = await fetch('/api/v1/profile', {
   headers: { 'Authorization': 'Bearer ' + (localStorage.getItem('token') || '') }
  });
  var data = await res.json();
  phone = data?.data?.phone || data?.phone || '';
 } catch(e) {}

 var phoneHtml = '<div id="tc-phone-field" style="margin:1rem 0 1.25rem;padding:1rem;background:var(--bg-card,#fff);border:1px solid var(--border,#e2e8f0);border-radius:10px">'
  + '<label style="display:block;font-weight:600;font-size:.9rem;margin-bottom:.4rem">\uD83D\uDCF1 Deine Telefonnummer</label>'
  + '<p style="font-size:.78rem;color:var(--text-secondary,#666);margin:0 0 .6rem">F\u00fcr KI-Anrufe. Ohne Nummer sind ausgehende Anrufe nicht m\u00f6glich.</p>'
  + '<div style="display:flex;gap:.5rem">'
  + '<input type="tel" id="tc-phone-input" placeholder="+49 170 1234567" value="' + esc(phone) + '" '
  + 'style="flex:1;padding:.55rem .75rem;border:1px solid var(--border,#e2e8f0);border-radius:8px;font-size:.9rem;outline:none">'
  + '<button id="tc-phone-save" style="padding:.55rem 1rem;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:8px;font-weight:600;font-size:.85rem;cursor:pointer;white-space:nowrap">'
  + (phone ? '\u2705' : 'Speichern') + '</button>'
  + '</div>'
  + '<p id="tc-phone-status" style="font-size:.75rem;margin:.4rem 0 0;display:none"></p>'
  + '</div>';

 tcHeader.insertAdjacentHTML('afterend', phoneHtml);

 // Speichern-Handler
 document.getElementById('tc-phone-save').addEventListener('click', async function(){
  var input = document.getElementById('tc-phone-input');
  var btn = this;
  var status = document.getElementById('tc-phone-status');
  var val = (input.value || '').trim();

  // Einfache Validierung
  if (val && !val.match(/^\+?[\d\s\-()]{6,20}$/)) {
   status.textContent = 'Bitte g\u00fcltige Nummer eingeben (z.B. +49 170 1234567)';
   status.style.display = 'block';
   status.style.color = '#ef4444';
   return;
  }

  btn.disabled = true;
  btn.textContent = '...';

  try {
   var res = await fetch('/api/v1/profile', {
    method: 'PATCH',
    headers: {
     'Content-Type': 'application/json',
     'Authorization': 'Bearer ' + (localStorage.getItem('token') || '')
    },
    body: JSON.stringify({ phone: val || null })
   });
   var data = await res.json();

   if (res.ok) {
    btn.textContent = '\u2705';
    status.textContent = val ? 'Nummer gespeichert' : 'Nummer entfernt';
    status.style.color = '#10b981';
   } else {
    btn.textContent = 'Speichern';
    status.textContent = data?.message || 'Fehler beim Speichern';
    status.style.color = '#ef4444';
   }
  } catch(e) {
   btn.textContent = 'Speichern';
   status.textContent = 'Verbindungsfehler';
   status.style.color = '#ef4444';
  }

  status.style.display = 'block';
  btn.disabled = false;
  setTimeout(function(){ status.style.display = 'none'; }, 4000);
 });

 // Enter-Key Handler
 document.getElementById('tc-phone-input').addEventListener('keydown', function(e){
  if (e.key === 'Enter') document.getElementById('tc-phone-save').click();
 });
}

function esc(s) { return s ? s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;') : ''; }

})();
