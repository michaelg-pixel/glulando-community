/**
 * member-ai-expert-labels.js v1.2
 * v1.2: FIX — AuthGuard verhindert 401-Loop auf Login-Seite
 *       Script pausiert wenn kein Token da ist (user nicht eingeloggt)
 * v1.1: Fetches AI expert labels from /community/ai-labels and replaces
 *       generic "🤖 KI" badges with specific ones like "🤖 KI-SEO-Experte"
 */
(function(){
'use strict';

let labelMap = null;
let loading = false;

function isAuthenticated() {
  // Nur ausführen wenn Token gesetzt ist
  return typeof State !== 'undefined' && State && State.token;
}

async function loadLabels() {
  if (labelMap || loading) return;
  if (!isAuthenticated()) return; // v1.2: Skip wenn nicht eingeloggt
  loading = true;
  try {
    const r = await API.get('/community/ai-labels');
    if (r?.labels) labelMap = r.labels;
  } catch(e) {
    // Fallback for admins
    try {
      const r = await API.get('/admin/fake-members/agents');
      if (r?.agents) {
        labelMap = {};
        r.agents.forEach(a => {
          if (a.specialty && a.ai_disclosure_label) {
            labelMap[String(900000 + parseInt(a.id))] = a.ai_disclosure_label;
          }
        });
      }
    } catch(e2) {}
  }
  loading = false;
}

function enhance() {
  if (!labelMap) return;
  document.querySelectorAll('.ai-badge, .ai-badge-sm').forEach(badge => {
    if (badge.dataset.expertDone) return;
    const container = badge.closest('[data-author-id]') || badge.closest('.comment-node');
    if (!container) return;
    const aid = container.dataset?.authorId;
    if (!aid || parseInt(aid) < 900000) return;
    const lbl = labelMap[aid];
    if (lbl) {
      badge.textContent = '\ud83e\udd16 ' + lbl;
      badge.dataset.expertDone = '1';
    }
  });
}

// Load once after 2s, then enhance every 2s
setTimeout(loadLabels, 2000);
setInterval(() => {
  if (!isAuthenticated()) return; // v1.2: Skip wenn nicht eingeloggt
  if (!labelMap) loadLabels();
  else enhance();
}, 2000);
})();
