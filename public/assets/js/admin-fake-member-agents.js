/**
 * admin-fake-member-agents.js v1.0
 * Expert Agent configuration tab for Fake Members admin panel.
 * Adds "Experten-Team" tab with specialty badges, promote/demote, inline editing.
 */
(function(){
'use strict';

const SPEC_COLORS = {
  seo:'#22c55e', copywriting:'#8b5cf6', ads:'#ef4444', analytics:'#3b82f6',
  finance:'#f59e0b', mindset:'#ec4899', tech:'#06b6d4', design:'#a855f7',
  sales:'#f97316', strategy:'#14b8a6', content:'#6366f1', email:'#84cc16'
};
const SPEC_ICONS = {
  seo:'\u{1f50d}', copywriting:'\u{270d}\ufe0f', ads:'\u{1f4e2}', analytics:'\u{1f4ca}',
  finance:'\u{1f4b0}', mindset:'\u{1f9e0}', tech:'\u{2699}\ufe0f', design:'\u{1f3a8}',
  sales:'\u{1f4bc}', strategy:'\u{1f3af}', content:'\u{1f4f1}', email:'\u{1f4e7}'
};
let agentData = null;

function addAgentTab() {
  const tabBar = document.querySelector('.fake-member-tabs, .fm-tabs');
  if (!tabBar || tabBar.querySelector('[data-tab="agents"]')) return;
  const btn = document.createElement('button');
  btn.className = 'fm-tab';
  btn.dataset.tab = 'agents';
  btn.textContent = '\u{1f9d1}\u200d\u{1f4bb} Experten-Team';
  btn.style.cssText = 'padding:8px 16px;border:none;background:none;cursor:pointer;font-size:14px;border-bottom:2px solid transparent;white-space:nowrap';
  btn.onclick = () => { setActiveTab(btn); loadAgents(); };
  tabBar.appendChild(btn);
}

function setActiveTab(btn) {
  btn.parentElement.querySelectorAll('.fm-tab,[data-tab]').forEach(t => {
    t.style.borderBottomColor = 'transparent'; t.style.fontWeight = 'normal';
  });
  btn.style.borderBottomColor = 'var(--primary,#6366f1)';
  btn.style.fontWeight = '600';
}

async function loadAgents() {
  const wid = window.fakeMemberSelectedWid || '';
  const qs = wid ? `?webapp_id=${wid}` : '';
  let container = document.getElementById('agent-panel');
  if (!container) {
    const parent = document.querySelector('.fake-member-content, .fm-content') || document.querySelector('[data-page="fake-members"]');
    if (!parent) return;
    container = document.createElement('div');
    container.id = 'agent-panel';
    parent.appendChild(container);
  }
  container.innerHTML = '<p style="padding:20px;color:#888">Lade Experten-Team...</p>';
  // Hide other panels
  document.querySelectorAll('.fm-panel,[data-fm-panel]').forEach(p => p.style.display = 'none');
  container.style.display = 'block';

  try {
    const r = await API.get(`/api/v1/admin/fake-members/agents${qs}`);
    agentData = r;
    renderAgentPanel(container, r);
  } catch(e) { container.innerHTML = `<p style="padding:20px;color:#ef4444">Fehler: ${e.message}</p>`; }
}

function renderAgentPanel(el, data) {
  const agents = data.agents || [];
  const specs = data.specialties || {};
  const experts = agents.filter(a => a.specialty);
  const members = agents.filter(a => !a.specialty);
  const stats = data.activity_stats || {};

  el.innerHTML = `
    <div style="padding:16px">
      <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px">
        <div style="background:var(--card,#1a1a2e);border-radius:12px;padding:16px;flex:1;min-width:140px">
          <div style="font-size:28px;font-weight:700;color:var(--primary,#6366f1)">${experts.length}</div>
          <div style="font-size:13px;color:#888">Experten aktiv</div>
        </div>
        <div style="background:var(--card,#1a1a2e);border-radius:12px;padding:16px;flex:1;min-width:140px">
          <div style="font-size:28px;font-weight:700;color:#22c55e">${members.length}</div>
          <div style="font-size:13px;color:#888">Community-Mitglieder</div>
        </div>
        <div style="background:var(--card,#1a1a2e);border-radius:12px;padding:16px;flex:1;min-width:140px">
          <div style="font-size:28px;font-weight:700;color:#f59e0b">${Object.keys(specs).length}</div>
          <div style="font-size:13px;color:#888">Fachgebiete</div>
        </div>
      </div>

      <h3 style="font-size:16px;margin:0 0 12px;color:var(--text,#e2e8f0)">\u{1f9d1}\u200d\u{1f4bb} Experten-Agenten</h3>
      <div id="agent-expert-list" style="display:grid;gap:10px;margin-bottom:24px">${experts.length ? experts.map(a => agentCard(a, stats, specs)).join('') : '<p style="color:#888;font-size:14px">Noch keine Experten konfiguriert. Bef\u00f6rdere Community-Mitglieder unten.</p>'}</div>

      <h3 style="font-size:16px;margin:0 0 12px;color:var(--text,#e2e8f0)">\u{1f465} Community-Mitglieder</h3>
      <p style="color:#888;font-size:13px;margin:0 0 10px">Klicke "Bef\u00f6rdern" um ein Mitglied zum Experten zu machen.</p>
      <div id="agent-member-list" style="display:grid;gap:8px">${members.slice(0, 20).map(a => memberCard(a, specs)).join('')}
      ${members.length > 20 ? `<p style="color:#666;font-size:13px;text-align:center">+${members.length - 20} weitere</p>` : ''}</div>
    </div>`;
}

function agentCard(a, stats, specs) {
  const s = stats[a.id] || {};
  const total = Object.values(s).reduce((x, v) => x + v, 0);
  const col = SPEC_COLORS[a.specialty] || '#6366f1';
  const ico = SPEC_ICONS[a.specialty] || '\u{2b50}';
  const lbl = specs[a.specialty] || a.specialty;
  const caps = [];
  if (+a.can_analyze) caps.push('Analyse');
  if (+a.can_strategize) caps.push('Strategie');
  if (+a.peer_review_enabled) caps.push('Peer Review');

  return `<div style="background:var(--card,#1a1a2e);border-radius:12px;padding:14px;border-left:3px solid ${col};display:flex;gap:12px;align-items:flex-start" data-agent-id="${a.id}">
    <img src="${a.avatar_url || ''}" style="width:44px;height:44px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.style.display='none'">
    <div style="flex:1;min-width:0">
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <strong style="color:var(--text,#e2e8f0);font-size:14px">${esc(a.display_name)}</strong>
        <span style="background:${col}22;color:${col};font-size:11px;padding:2px 8px;border-radius:20px;font-weight:600">${ico} ${lbl}</span>
        ${+a.is_active ? '' : '<span style="background:#ef444422;color:#ef4444;font-size:11px;padding:2px 6px;border-radius:20px">inaktiv</span>'}
      </div>
      <p style="color:#888;font-size:12px;margin:4px 0 0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(a.bio || '')}</p>
      <div style="display:flex;gap:6px;margin-top:6px;flex-wrap:wrap">
        ${caps.map(c => `<span style="font-size:10px;padding:1px 6px;border-radius:8px;background:var(--bg,#0f0f23);color:#aaa">${c}</span>`).join('')}
        <span style="font-size:10px;color:#666;margin-left:auto">${total} Aktionen (7T) \u00b7 max ${a.max_response_chars} Zeichen</span>
      </div>
    </div>
    <div style="display:flex;gap:6px;flex-shrink:0">
      <button onclick="window._editAgent(${a.id})" style="padding:6px 10px;border-radius:8px;border:1px solid #333;background:none;color:#ccc;cursor:pointer;font-size:12px">\u270f\ufe0f</button>
      <button onclick="window._demoteAgent(${a.id},'${esc(a.display_name)}')" style="padding:6px 10px;border-radius:8px;border:1px solid #ef444444;background:none;color:#ef4444;cursor:pointer;font-size:12px">\u2b07\ufe0f</button>
    </div>
  </div>`;
}

function memberCard(a, specs) {
  return `<div style="background:var(--card,#1a1a2e);border-radius:10px;padding:10px 14px;display:flex;align-items:center;gap:10px">
    <img src="${a.avatar_url || ''}" style="width:32px;height:32px;border-radius:50%;object-fit:cover" onerror="this.style.display='none'">
    <span style="color:var(--text,#e2e8f0);font-size:13px;flex:1">${esc(a.display_name)}</span>
    <span style="color:#666;font-size:11px">${a.persona_type}</span>
    <button onclick="window._promoteAgent(${a.id},'${esc(a.display_name)}')" style="padding:4px 10px;border-radius:6px;border:none;background:var(--primary,#6366f1);color:#fff;cursor:pointer;font-size:12px">\u2b06\ufe0f Bef\u00f6rdern</button>
  </div>`;
}

window._promoteAgent = async function(id, name) {
  const specs = agentData?.specialties || {};
  const opts = Object.entries(specs).map(([k,v]) => `<option value="${k}">${SPEC_ICONS[k]||''} ${v}</option>`).join('');
  const html = `<div style="padding:20px"><h3 style="margin:0 0 12px">${name} zum Experten bef\u00f6rdern</h3>
    <label style="color:#aaa;font-size:13px">Fachgebiet w\u00e4hlen:</label>
    <select id="promote-spec" style="width:100%;padding:10px;border-radius:8px;border:1px solid #333;background:var(--card,#1a1a2e);color:var(--text,#e2e8f0);margin-top:6px;font-size:14px">${opts}</select>
    <div style="display:flex;gap:8px;margin-top:16px;justify-content:flex-end">
      <button onclick="this.closest('.gl-modal-overlay')?.remove()" style="padding:8px 16px;border-radius:8px;border:1px solid #333;background:none;color:#ccc;cursor:pointer">Abbrechen</button>
      <button id="promote-confirm" style="padding:8px 16px;border-radius:8px;border:none;background:var(--primary,#6366f1);color:#fff;cursor:pointer">Bef\u00f6rdern</button>
    </div></div>`;
  showModal(html);
  document.getElementById('promote-confirm').onclick = async function() {
    const spec = document.getElementById('promote-spec').value;
    const wid = window.fakeMemberSelectedWid || '';
    const qs = wid ? `?webapp_id=${wid}` : '';
    try {
      await API.post(`/api/v1/admin/fake-members/agents/${id}/promote${qs}`, { specialty: spec });
      document.querySelector('.gl-modal-overlay')?.remove();
      if (window.Toast) Toast.success('Zum Experten bef\u00f6rdert!');
      loadAgents();
    } catch(e) { if (window.Toast) Toast.error(e.message); }
  };
};

window._demoteAgent = async function(id, name) {
  if (!confirm(`${name} wieder zum normalen Community-Mitglied machen?`)) return;
  const wid = window.fakeMemberSelectedWid || '';
  const qs = wid ? `?webapp_id=${wid}` : '';
  try {
    await API.post(`/api/v1/admin/fake-members/agents/${id}/demote${qs}`, {});
    if (window.Toast) Toast.success('Zur\u00fcck zum Community-Mitglied');
    loadAgents();
  } catch(e) { if (window.Toast) Toast.error(e.message); }
};

window._editAgent = function(id) {
  const a = (agentData?.agents || []).find(x => +x.id === id);
  if (!a) return;
  const specs = agentData?.specialties || {};
  const specOpts = Object.entries(specs).map(([k,v]) => `<option value="${k}" ${a.specialty===k?'selected':''}>${SPEC_ICONS[k]||''} ${v}</option>`).join('');
  const roles = {'support_agent':'KI-Assistent','community_member':'Community-Mitglied','hybrid':'Hybrid'};
  const roleOpts = Object.entries(roles).map(([k,v]) => `<option value="${k}" ${a.agent_role===k?'selected':''}>${v}</option>`).join('');

  const html = `<div style="padding:20px;max-height:80vh;overflow-y:auto">
    <h3 style="margin:0 0 16px">\u270f\ufe0f ${esc(a.display_name)} bearbeiten</h3>
    <div style="display:grid;gap:12px">
      <div><label style="color:#aaa;font-size:12px">Fachgebiet</label><select id="ea-spec" style="width:100%;padding:8px;border-radius:8px;border:1px solid #333;background:var(--card,#1a1a2e);color:var(--text,#e2e8f0)">${specOpts}</select></div>
      <div><label style="color:#aaa;font-size:12px">Rolle</label><select id="ea-role" style="width:100%;padding:8px;border-radius:8px;border:1px solid #333;background:var(--card,#1a1a2e);color:var(--text,#e2e8f0)">${roleOpts}</select></div>
      <div><label style="color:#aaa;font-size:12px">Bio</label><textarea id="ea-bio" rows="2" style="width:100%;padding:8px;border-radius:8px;border:1px solid #333;background:var(--card,#1a1a2e);color:var(--text,#e2e8f0);resize:none">${esc(a.bio||'')}</textarea></div>
      <div><label style="color:#aaa;font-size:12px">Expertise-Prompt</label><textarea id="ea-prompt" rows="4" style="width:100%;padding:8px;border-radius:8px;border:1px solid #333;background:var(--card,#1a1a2e);color:var(--text,#e2e8f0);resize:vertical;font-size:12px">${esc(a.expertise_prompt||'')}</textarea></div>
      <div><label style="color:#aaa;font-size:12px">Max Zeichen</label><input id="ea-chars" type="number" min="100" max="1500" value="${a.max_response_chars||500}" style="width:100%;padding:8px;border-radius:8px;border:1px solid #333;background:var(--card,#1a1a2e);color:var(--text,#e2e8f0)"></div>
      <div style="display:flex;gap:16px;flex-wrap:wrap">
        <label style="color:#ccc;font-size:13px;display:flex;align-items:center;gap:6px"><input type="checkbox" id="ea-analyze" ${+a.can_analyze?'checked':''}> Analyse</label>
        <label style="color:#ccc;font-size:13px;display:flex;align-items:center;gap:6px"><input type="checkbox" id="ea-strat" ${+a.can_strategize?'checked':''}> Strategie</label>
        <label style="color:#ccc;font-size:13px;display:flex;align-items:center;gap:6px"><input type="checkbox" id="ea-peer" ${+a.peer_review_enabled?'checked':''}> Peer Review</label>
      </div>
    </div>
    <div style="display:flex;gap:8px;margin-top:16px;justify-content:flex-end">
      <button onclick="this.closest('.gl-modal-overlay')?.remove()" style="padding:8px 16px;border-radius:8px;border:1px solid #333;background:none;color:#ccc;cursor:pointer">Abbrechen</button>
      <button id="ea-save" style="padding:8px 16px;border-radius:8px;border:none;background:var(--primary,#6366f1);color:#fff;cursor:pointer">Speichern</button>
    </div></div>`;
  showModal(html);
  document.getElementById('ea-save').onclick = async function() {
    const wid = window.fakeMemberSelectedWid || '';
    const qs = wid ? `?webapp_id=${wid}` : '';
    try {
      await API.put(`/api/v1/admin/fake-members/agents/${id}${qs}`, {
        specialty: document.getElementById('ea-spec').value,
        agent_role: document.getElementById('ea-role').value,
        bio: document.getElementById('ea-bio').value,
        expertise_prompt: document.getElementById('ea-prompt').value,
        max_response_chars: +document.getElementById('ea-chars').value,
        can_analyze: document.getElementById('ea-analyze').checked ? 1 : 0,
        can_strategize: document.getElementById('ea-strat').checked ? 1 : 0,
        peer_review_enabled: document.getElementById('ea-peer').checked ? 1 : 0,
      });
      document.querySelector('.gl-modal-overlay')?.remove();
      if (window.Toast) Toast.success('Agent aktualisiert!');
      loadAgents();
    } catch(e) { if (window.Toast) Toast.error(e.message); }
  };
};

function showModal(html) {
  document.querySelector('.gl-modal-overlay')?.remove();
  const ov = document.createElement('div');
  ov.className = 'gl-modal-overlay';
  ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px';
  ov.onclick = e => { if (e.target === ov) ov.remove(); };
  const box = document.createElement('div');
  box.style.cssText = 'background:var(--card,#1a1a2e);border-radius:16px;max-width:500px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.4)';
  box.innerHTML = html;
  ov.appendChild(box);
  document.body.appendChild(ov);
}

function esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

// Auto-inject tab when fake member page loads
const obs = new MutationObserver(() => {
  const tabBar = document.querySelector('.fake-member-tabs, .fm-tabs');
  if (tabBar && !tabBar.querySelector('[data-tab="agents"]')) addAgentTab();
});
obs.observe(document.body, { childList: true, subtree: true });
setTimeout(() => addAgentTab(), 2000);
})();
