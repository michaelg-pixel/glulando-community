/**
 * admin-branding-presets.js — Design-Preset System v1.0
 * Preset-Bar ueber der Branding-Seite: speichern, laden, loeschen
 * 20260324-v001
 */
(function(){
'use strict';

let presets = [];
let presetBar = null;

// Nach Branding-Page-Load die Preset-Bar einfuegen
const origBranding = window.PageAdminBranding;
if (!origBranding) return;

window.PageAdminBranding = async function(p, el) {
    await origBranding(p, el);
    setTimeout(() => initPresetBar(el), 100);
};

async function initPresetBar(el) {
    const title = el.querySelector('.page-title');
    if (!title || el.querySelector('.bp-bar')) return;

    // Preset-Bar HTML
    presetBar = document.createElement('div');
    presetBar.className = 'bp-bar';
    presetBar.innerHTML = `
        <style>
        .bp-bar{background:var(--bg-secondary);border:1px solid var(--border);border-radius:10px;padding:12px 16px;margin-bottom:16px;}
        .bp-header{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;}
        .bp-header h4{margin:0;font-size:14px;white-space:nowrap;}
        .bp-list{display:flex;gap:8px;flex-wrap:wrap;flex:1;min-width:0;}
        .bp-chip{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:8px;font-size:13px;cursor:pointer;
            background:var(--bg);border:1px solid var(--border);transition:.2s;white-space:nowrap;max-width:180px;overflow:hidden;text-overflow:ellipsis;}
        .bp-chip:hover{border-color:var(--primary);background:var(--bg-secondary);}
        .bp-chip.active{background:var(--primary);color:#fff;border-color:var(--primary);}
        .bp-chip .bp-del{opacity:.5;font-size:15px;margin-left:2px;line-height:1;}
        .bp-chip .bp-del:hover{opacity:1;color:#ef4444;}
        .bp-chip.active .bp-del:hover{color:#fca5a5;}
        .bp-actions{display:flex;gap:6px;flex-shrink:0;}
        .bp-save-form{display:flex;gap:6px;align-items:center;margin-top:10px;}
        .bp-save-form input{font-size:13px;padding:6px 10px;border-radius:6px;border:1px solid var(--border);background:var(--bg);color:var(--text);width:180px;}
        .bp-empty{font-size:12px;color:var(--text-muted);padding:4px 0;}
        @media(max-width:600px){.bp-header{flex-direction:column;align-items:stretch;}.bp-actions{justify-content:flex-end;}}
        </style>
        <div class="bp-header">
            <h4>${icon('layers')} Design-Presets</h4>
            <div class="bp-list" id="bp-list"><span class="bp-empty">Laden...</span></div>
            <div class="bp-actions">
                <button class="btn btn-secondary btn-sm" id="bp-save-btn">${icon('plus')} Preset speichern</button>
            </div>
        </div>
        <div class="bp-save-form hidden" id="bp-save-form">
            <input id="bp-name-input" placeholder="Name z.B. Sommer-Look" maxlength="100">
            <button class="btn btn-primary btn-sm" id="bp-confirm-save">Speichern</button>
            <button class="btn btn-ghost btn-sm" id="bp-cancel-save">Abbrechen</button>
        </div>
    `;

    // Einfuegen nach dem Titel-Bereich
    const tabsEl = el.querySelector('.br-tabs');
    if (tabsEl) {
        tabsEl.parentNode.insertBefore(presetBar, tabsEl);
    } else {
        title.parentNode.insertBefore(presetBar, title.nextSibling);
    }

    // Events
    document.getElementById('bp-save-btn')?.addEventListener('click', () => {
        document.getElementById('bp-save-form')?.classList.toggle('hidden');
        document.getElementById('bp-name-input')?.focus();
    });
    document.getElementById('bp-cancel-save')?.addEventListener('click', () => {
        document.getElementById('bp-save-form')?.classList.add('hidden');
    });
    document.getElementById('bp-confirm-save')?.addEventListener('click', savePreset);
    document.getElementById('bp-name-input')?.addEventListener('keydown', e => {
        if (e.key === 'Enter') savePreset();
    });

    await loadPresets();
}

async function loadPresets() {
    try {
        const res = await API.get('/admin/branding/presets');
        presets = res?.presets || [];
    } catch(e) { presets = []; }
    renderPresets();
}

function renderPresets() {
    const list = document.getElementById('bp-list');
    if (!list) return;

    if (!presets.length) {
        list.innerHTML = '<span class="bp-empty">Noch keine Presets gespeichert</span>';
        return;
    }

    list.innerHTML = presets.map(p => {
        const active = p.is_active ? ' active' : '';
        return '<span class="bp-chip' + active + '" data-id="' + p.id + '" title="' + H.esc(p.name) + '">'
            + H.esc(p.name)
            + '<span class="bp-del" data-del="' + p.id + '">&times;</span>'
            + '</span>';
    }).join('');

    // Click auf Chip = aktivieren
    list.querySelectorAll('.bp-chip').forEach(chip => {
        chip.addEventListener('click', (e) => {
            if (e.target.classList.contains('bp-del')) return;
            activatePreset(+chip.dataset.id);
        });
    });

    // Click auf X = loeschen
    list.querySelectorAll('.bp-del').forEach(del => {
        del.addEventListener('click', (e) => {
            e.stopPropagation();
            deletePreset(+del.dataset.del);
        });
    });
}

async function savePreset() {
    const input = document.getElementById('bp-name-input');
    const name = input?.value.trim();
    if (!name) { Toast.error('Name eingeben'); return; }

    const btn = document.getElementById('bp-confirm-save');
    if (btn) { btn.disabled = true; btn.textContent = '...'; }

    const res = await API.post('/admin/branding/presets', { name });
    if (btn) { btn.disabled = false; btn.textContent = 'Speichern'; }

    if (res) {
        Toast.success('Preset "' + name + '" gespeichert!');
        if (input) input.value = '';
        document.getElementById('bp-save-form')?.classList.add('hidden');
        await loadPresets();
    }
}

async function activatePreset(id) {
    if (!confirm('Design-Preset laden? Dein aktuelles Design wird ueberschrieben.')) return;

    const res = await API.post('/admin/branding/presets/' + id + '/activate');
    if (res) {
        Toast.success('Design-Preset aktiviert! Seite wird neu geladen...');
        setTimeout(() => Router.navigate('/admin/branding'), 600);
    }
}

async function deletePreset(id) {
    const p = presets.find(x => x.id === id);
    if (!confirm('Preset "' + (p?.name || '') + '" wirklich loeschen?')) return;

    const res = await API.del('/admin/branding/presets/' + id);
    if (res) {
        Toast.success('Preset geloescht');
        await loadPresets();
    }
}
})();
