/**
 * admin-expert-team.js v2.1
 * v2.1: Exposes as _loadExpertTeam (no longer overrides _loadFakeMembers)
 * v2.0: KI-Experten-Team UI with trigger keywords, expertise prompts
 */
(function(){
'use strict';

const SC = {
  seo:'#22c55e', copywriting:'#8b5cf6', ads:'#ef4444', analytics:'#3b82f6',
  finance:'#f59e0b', mindset:'#ec4899', tech:'#06b6d4', design:'#a855f7',
  sales:'#f97316', strategy:'#14b8a6', content:'#6366f1', email:'#84cc16'
};
const SI = {
  seo:'\ud83d\udd0d', copywriting:'\u270d\ufe0f', ads:'\ud83d\udce2', analytics:'\ud83d\udcca',
  finance:'\ud83d\udcb0', mindset:'\ud83e\udde0', tech:'\u2699\ufe0f', design:'\ud83c\udfa8',
  sales:'\ud83d\udcbc', strategy:'\ud83c\udfaf', content:'\ud83d\udcf1', email:'\ud83d\udce7'
};
let DATA = null;

/* Expose as own function — NOT overriding _loadFakeMembers anymore */
window._loadExpertTeam = function(parentEl) {
  if (!parentEl) return;
  const wrap = document.createElement('div');
  wrap.id = 'expert-team-root';
  wrap.innerHTML = '<p style="padding:20px;color:#888">Lade Experten-Team...</p>';
  parentEl.appendChild(wrap);
  loadTeam(wrap);
};

async function loadTeam(root) {
  try {
    const wid = window.fakeMemberSelectedWid || '';
    const qs = wid ? `?webapp_id=${wid}` : '';
    const r = await API.get(`/admin/fake-members/agents${qs}`);
    if (!r || !r.agents) { root.innerHTML = '<div class="card mt-4"><div class="card-body"><p style="color:#888">Keine Experten gefunden. Erstelle zuerst Fake Members, dann werden automatisch Experten zugewiesen.</p></div></div>'; return; }
    DATA = r;
    render(root, r);
  } catch(e) { root.innerHTML = `<div class="card mt-4"><div class="card-body"><p style="color:#ef4444">Fehler: ${e.message}</p></div></div>`; }
}

function render(el, d) {
  const agents = (d.agents || []).filter(a => a.specialty);
  const active = agents.filter(a => +a.is_active).length;
  const stats = d.activity_stats || {};
  const totalActs = Object.values(stats).reduce((s, m) => s + Object.values(m).reduce((a,b) => a+b, 0), 0);

  el.innerHTML = `
  <div class="card mt-4">
    <div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px">
      <h3 style="margin:0">\ud83e\uddd1\u200d\ud83d\udcbb KI-Experten-Team</h3>
      <span class="text-sm text-muted">${active}/${agents.length} aktiv \u00b7 ${totalActs} Aktionen (7T)</span>
    </div>
    <div class="card-body">
      <p class="text-sm text-muted" style="margin:0 0 14px">Themen-Experten f\u00fcr deine Community. Sie reagieren automatisch auf Member-Fragen basierend auf Trigger-Keywords und ihrem Fachgebiet.</p>
      <div id="expert-cards" style="display:grid;gap:10px"></div>
    </div>
  </div>`;
  const grid = document.getElementById('expert-cards');
  agents.forEach(a => grid.appendChild(buildCard(a, stats)));
}

function buildCard(a, stats) {
  const col = SC[a.specialty] || '#6366f1';
  const ico = SI[a.specialty] || '\u2b50';
  const lbl = DATA?.specialties?.[a.specialty] || a.specialty;
  const s = stats[a.id] || {};
  const total = Object.values(s).reduce((x,v) => x+v, 0);
  const kw = a.trigger_keywords || [];
  const inactive = !+a.is_active;

  const card = document.createElement('div');
  card.style.cssText = `border:1px solid var(--border);border-radius:12px;border-left:3px solid ${col};overflow:hidden;${inactive ? 'opacity:.5;' : ''}`;
  card.innerHTML = `
    <div style="padding:12px 14px;cursor:pointer" data-toggle="${a.id}">
      <div style="display:flex;align-items:center;gap:10px">
        <img src="${esc(a.avatar_url||'')}" style="width:38px;height:38px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.style.display='none'">
        <div style="flex:1;min-width:0">
          <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
            <strong style="font-size:14px">${esc(a.display_name)}</strong>
            <span style="background:${col}18;color:${col};font-size:11px;padding:2px 8px;border-radius:20px;font-weight:600">${ico} ${lbl}</span>
          </div>
          <p class="text-sm text-muted" style="margin:2px 0 0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(a.bio||'')}</p>
        </div>
        <div style="text-align:right;flex-shrink:0">
          <div class="text-sm text-muted">${total} Akt.</div>
          <svg width="14" height="14" viewBox="0 0 16 16" fill="none" class="chev-${a.id}" style="transition:transform .2s"><path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" opacity=".4"/></svg>
        </div>
      </div>
      ${kw.length ? `<div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:8px">${kw.slice(0,5).map(k => `<span style="font-size:10px;padding:1px 6px;border-radius:6px;background:${col}10;color:${col};border:1px solid ${col}25">${esc(k)}</span>`).join('')}${kw.length > 5 ? `<span class="text-sm text-muted">+${kw.length-5}</span>` : ''}</div>` : ''}
    </div>
    <div id="det-${a.id}" style="display:none;padding:0 14px 14px;border-top:1px solid var(--border)">
      <div style="display:grid;gap:10px;margin-top:12px">
        <div>
          <label class="form-label" style="font-size:12px">Trigger-Keywords</label>
          <input class="form-input" id="kw-${a.id}" value="${esc(kw.join(', '))}" placeholder="seo, ranking, google..." style="font-size:13px">
          <div class="text-sm text-muted" style="margin-top:2px">Kommagetrennt \u2014 Agent reagiert bei diesen W\u00f6rtern</div>
        </div>
        <div>
          <label class="form-label" style="font-size:12px">Expertise-Prompt</label>
          <textarea class="form-textarea" id="ep-${a.id}" rows="4" style="font-size:12px;resize:vertical">${esc(a.expertise_prompt||'')}</textarea>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
          <label style="font-size:12px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="ca-${a.id}" ${+a.can_analyze?'checked':''}> Analyse</label>
          <label style="font-size:12px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="cs-${a.id}" ${+a.can_strategize?'checked':''}> Strategie</label>
          <label style="font-size:12px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="pr-${a.id}" ${+a.peer_review_enabled?'checked':''}> Peer Review</label>
          <div style="margin-left:auto;display:flex;align-items:center;gap:4px">
            <span class="text-sm text-muted">Max:</span>
            <input class="form-input" id="mc-${a.id}" type="number" min="100" max="1500" value="${a.max_response_chars||500}" style="width:60px;font-size:12px;padding:4px 6px">
          </div>
        </div>
        <div style="text-align:right">
          <button class="btn btn-primary btn-sm" onclick="window._saveExp(${a.id})">\ud83d\udcbe Speichern</button>
        </div>
      </div>
    </div>`;

  card.querySelector(`[data-toggle="${a.id}"]`).onclick = () => {
    const det = document.getElementById(`det-${a.id}`);
    const chev = card.querySelector(`.chev-${a.id}`);
    const open = det.style.display === 'none';
    det.style.display = open ? 'block' : 'none';
    if (chev) chev.style.transform = open ? 'rotate(180deg)' : '';
  };
  return card;
}

window._saveExp = async function(id) {
  const kwRaw = document.getElementById(`kw-${id}`)?.value || '';
  const keywords = kwRaw.split(',').map(k => k.trim().toLowerCase()).filter(Boolean);
  const wid = window.fakeMemberSelectedWid || '';
  const qs = wid ? `?webapp_id=${wid}` : '';
  try {
    await API.put(`/admin/fake-members/agents/${id}${qs}`, {
      trigger_keywords: keywords,
      expertise_prompt: document.getElementById(`ep-${id}`)?.value || '',
      can_analyze: document.getElementById(`ca-${id}`)?.checked ? 1 : 0,
      can_strategize: document.getElementById(`cs-${id}`)?.checked ? 1 : 0,
      peer_review_enabled: document.getElementById(`pr-${id}`)?.checked ? 1 : 0,
      max_response_chars: +(document.getElementById(`mc-${id}`)?.value || 500),
    });
    if (window.Toast) Toast.success('Experte gespeichert!');
  } catch(e) { if (window.Toast) Toast.error(e.message); }
};

function esc(s) { const d = document.createElement('div'); d.textContent = s||''; return d.innerHTML; }
})();
