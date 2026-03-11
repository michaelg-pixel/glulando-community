/**
 * glulando.de — Icon Element V2 v1.0
 * Emoji + FontAwesome Picker mit Kategorien & Suche
 */
window.LPBuilderIconV2 = (function() {

    const emojis = {
        'Beliebt': ['⭐','🔥','✅','❤️','🎯','💡','🚀','💪','👍','🏆','✨','💰','📈','🎁','⚡','🔒','💎','👑','🎉','💯'],
        'Gesichter': ['😊','😍','🤩','😎','🥳','💪','🙌','👏','🤝','💪','😢','😡','🤔','🥰','😇','🤗','😜','🤯','🥺','😤'],
        'Business': ['💼','📊','📈','💰','🏦','📧','📱','💻','🖥️','📋','✍️','📝','🗂️','📁','🔑','🏢','👔','📅','⏰','📞'],
        'Fitness': ['💪','🏋️','🧘','🏃','🚴','⚽','🏀','🎾','🥊','🏊','🧗','🤸','🏄','⛷️','🥇','🏅','❤️‍🔥','🫀','🦵','💯'],
        'Natur': ['🌟','🌈','🌍','🌊','🔥','❄️','🌸','🌺','🍀','🌙','☀️','⭐','🌻','🍁','🌴','🦋','🐝','🌿','💧','🌕'],
        'Essen': ['🍕','🍔','🥗','🍣','☕','🍷','🍰','🍎','🥑','🍓','🧁','🍩','🌮','🥤','🍿','🫐','🍝','🥘','🍦','🧇'],
        'Symbole': ['✅','❌','⚠️','ℹ️','❓','❗','💬','📌','🔗','🔔','🛡️','⚙️','🔧','📍','🎵','♻️','⏳','🔄','📢','🏷️'],
        'Pfeile': ['➡️','⬅️','⬆️','⬇️','↗️','↘️','↙️','↖️','🔀','🔁','↩️','↪️','⤴️','⤵️','▶️','◀️','🔼','🔽','⏩','⏪']
    };

    const faIcons = {
        'Beliebt': ['fa-star','fa-heart','fa-check','fa-bolt','fa-fire','fa-rocket','fa-crown','fa-gem','fa-trophy','fa-medal','fa-thumbs-up','fa-gift','fa-shield-alt','fa-lock','fa-chart-line','fa-bullseye','fa-lightbulb','fa-magic','fa-award','fa-flag'],
        'Business': ['fa-briefcase','fa-chart-bar','fa-chart-pie','fa-dollar-sign','fa-euro-sign','fa-credit-card','fa-handshake','fa-building','fa-users','fa-user-tie','fa-envelope','fa-phone','fa-laptop','fa-cog','fa-calendar','fa-clock','fa-file-alt','fa-tasks','fa-clipboard','fa-headset'],
        'Medien': ['fa-play-circle','fa-video','fa-camera','fa-image','fa-music','fa-microphone','fa-podcast','fa-film','fa-tv','fa-volume-up','fa-headphones','fa-book','fa-newspaper','fa-pen','fa-paint-brush','fa-palette','fa-blog','fa-rss','fa-wifi','fa-signal'],
        'Pfeile': ['fa-arrow-right','fa-arrow-left','fa-arrow-up','fa-arrow-down','fa-chevron-right','fa-chevron-left','fa-chevron-up','fa-chevron-down','fa-angle-double-right','fa-angle-double-left','fa-long-arrow-alt-right','fa-long-arrow-alt-down','fa-exchange-alt','fa-sync','fa-redo','fa-undo','fa-share','fa-reply','fa-external-link-alt','fa-download'],
        'Social': ['fa-facebook','fa-instagram','fa-twitter','fa-youtube','fa-linkedin','fa-tiktok','fa-whatsapp','fa-telegram','fa-discord','fa-pinterest','fa-snapchat','fa-twitch','fa-reddit','fa-github','fa-spotify','fa-apple','fa-google','fa-amazon','fa-paypal','fa-stripe'],
        'UI': ['fa-check-circle','fa-times-circle','fa-exclamation-triangle','fa-info-circle','fa-question-circle','fa-plus-circle','fa-minus-circle','fa-ban','fa-eye','fa-eye-slash','fa-search','fa-filter','fa-sort','fa-ellipsis-h','fa-bars','fa-th','fa-list','fa-map-marker-alt','fa-globe','fa-home']
    };

    let modal = null;
    let searchTerm = '';
    let activeTab = 'emoji';
    let activeCat = '';
    let callback = null;

    function open(cb) {
        callback = cb;
        searchTerm = '';
        activeTab = 'emoji';
        activeCat = Object.keys(emojis)[0];
        if (!modal) createModal();
        modal.style.display = 'flex';
        setTimeout(() => { const inp = modal.querySelector('.ip-search'); if (inp) inp.focus(); }, 100);
        renderGrid();
    }

    function close() { if (modal) modal.style.display = 'none'; }

    function createModal() {
        modal = document.createElement('div');
        modal.className = 'ip-overlay';
        modal.innerHTML = `
            <div class="ip-modal">
                <div class="ip-header">
                    <span style="font-weight:700;font-size:15px">Icon wählen</span>
                    <button onclick="LPBuilderIconV2.close()" class="ip-close">&times;</button>
                </div>
                <div class="ip-tabs">
                    <button class="ip-tab active" data-tab="emoji" onclick="LPBuilderIconV2._tab('emoji',this)">😊 Emojis</button>
                    <button class="ip-tab" data-tab="fa" onclick="LPBuilderIconV2._tab('fa',this)"><i class="fas fa-icons"></i> Icons</button>
                </div>
                <div class="ip-search-wrap">
                    <input class="ip-search" type="text" placeholder="Suchen..." oninput="LPBuilderIconV2._search(this.value)">
                </div>
                <div class="ip-cats"></div>
                <div class="ip-grid"></div>
            </div>`;
        document.body.appendChild(modal);
        modal.querySelector('.ip-overlay')?.addEventListener('click', e => { if (e.target === modal) close(); });
        modal.addEventListener('click', e => { if (e.target === modal) close(); });
    }

    function _tab(tab, btn) {
        activeTab = tab;
        searchTerm = '';
        const inp = modal.querySelector('.ip-search'); if (inp) inp.value = '';
        activeCat = Object.keys(tab === 'emoji' ? emojis : faIcons)[0];
        modal.querySelectorAll('.ip-tab').forEach(t => t.classList.remove('active'));
        btn.classList.add('active');
        renderGrid();
    }

    function _search(val) { searchTerm = val.toLowerCase(); renderGrid(); }

    function renderGrid() {
        const src = activeTab === 'emoji' ? emojis : faIcons;
        const catEl = modal.querySelector('.ip-cats');
        const gridEl = modal.querySelector('.ip-grid');

        // Categories
        if (!searchTerm) {
            catEl.innerHTML = Object.keys(src).map(cat =>
                `<button class="ip-cat${cat === activeCat ? ' active' : ''}" onclick="LPBuilderIconV2._cat('${cat}')">${cat}</button>`
            ).join('');
            catEl.style.display = '';
        } else {
            catEl.style.display = 'none';
        }

        // Items
        let items = [];
        if (searchTerm) {
            Object.values(src).forEach(arr => arr.forEach(ic => {
                if (ic.toLowerCase().includes(searchTerm)) items.push(ic);
            }));
        } else {
            items = src[activeCat] || [];
        }

        if (activeTab === 'emoji') {
            gridEl.innerHTML = items.map(e =>
                `<button class="ip-item ip-emoji" onclick="LPBuilderIconV2._pick('${e}','emoji')" title="${e}">${e}</button>`
            ).join('') || '<div style="padding:20px;text-align:center;color:#94a3b8;font-size:13px">Keine Ergebnisse</div>';
        } else {
            gridEl.innerHTML = items.map(ic => {
                const cls = ['fa-facebook','fa-instagram','fa-twitter','fa-youtube','fa-linkedin','fa-tiktok','fa-whatsapp','fa-telegram','fa-discord','fa-pinterest','fa-snapchat','fa-twitch','fa-reddit','fa-github','fa-spotify','fa-apple','fa-google','fa-amazon','fa-paypal','fa-stripe'].includes(ic) ? 'fab' : 'fas';
                return `<button class="ip-item ip-fa" onclick="LPBuilderIconV2._pick('${ic}','fa')" title="${ic.replace('fa-','')}"><i class="${cls} ${ic}"></i></button>`;
            }).join('') || '<div style="padding:20px;text-align:center;color:#94a3b8;font-size:13px">Keine Ergebnisse</div>';
        }
    }

    function _cat(cat) { activeCat = cat; renderGrid(); }

    function _pick(icon, type) {
        close();
        if (callback) callback(icon, type);
    }

    /* ── Render for preview ── */
    function render(c, s) {
        const icon = c.icon || '⭐';
        const size = c.size || s.fontSize || '48px';
        const color = s.color || 'var(--primary,#8b5cf6)';
        const align = s.textAlign || 'center';
        const isEmoji = !icon.startsWith('fa-');
        let iconHtml;
        if (isEmoji) {
            iconHtml = `<span style="font-size:${size};line-height:1.2;display:inline-block">${icon}</span>`;
        } else {
            const cls = isBrand(icon) ? 'fab' : 'fas';
            iconHtml = `<i class="${cls} ${icon}" style="font-size:${size};color:${color}"></i>`;
        }
        const text = c.text ? `<div style="margin-top:8px;font-size:14px;color:${document.body.classList.contains('dark')?'#e2e8f0':'#1f2937'}">${esc(c.text)}</div>` : '';
        return `<div style="text-align:${align}">${iconHtml}${text}</div>`;
    }

    function isBrand(ic) {
        return ['fa-facebook','fa-instagram','fa-twitter','fa-youtube','fa-linkedin','fa-tiktok','fa-whatsapp','fa-telegram','fa-discord','fa-pinterest','fa-snapchat','fa-twitch','fa-reddit','fa-github','fa-spotify','fa-apple','fa-google','fa-amazon','fa-paypal','fa-stripe'].includes(ic);
    }

    /* ── Settings panel ── */
    function settingsHtml(el) {
        const c = el.content || {}, s = el.styles || {};
        const icon = c.icon || '⭐';
        const isEmoji = !icon.startsWith('fa-');
        const preview = isEmoji
            ? `<span style="font-size:32px">${icon}</span>`
            : `<i class="${isBrand(icon)?'fab':'fas'} ${icon}" style="font-size:32px;color:${s.color||'var(--primary,#8b5cf6)'}"></i>`;

        return `
            <div class="b-set-group">
                <label>Icon / Emoji</label>
                <div style="display:flex;align-items:center;gap:10px">
                    <div style="width:52px;height:52px;border:2px solid #e2e8f0;border-radius:12px;display:flex;align-items:center;justify-content:center;background:#f8fafc;flex-shrink:0">${preview}</div>
                    <button class="b-set-btn" style="flex:1" onclick="LPBuilderIconV2.openPicker()"><i class="fas fa-icons"></i> Icon wählen</button>
                </div>
            </div>
            <div class="b-set-group"><label>Beschreibung</label>
                <input type="text" value="${esc(c.text||'')}" placeholder="Optional..." onchange="LPBuilderSettings.updateEl('content','text',this.value)">
            </div>`;
    }

    function openPicker() {
        open((icon, type) => {
            LPBuilderSettings.updateAndRefresh('content', 'icon', icon);
            if (type === 'emoji') LPBuilderSettings.updateAndRefresh('content', 'icon_type', 'emoji');
            else LPBuilderSettings.updateAndRefresh('content', 'icon_type', 'fa');
        });
    }

    function esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    /* ── Inject CSS ── */
    function injectCSS() {
        if (document.getElementById('ip-styles')) return;
        const style = document.createElement('style');
        style.id = 'ip-styles';
        style.textContent = `
.ip-overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99999;display:none;align-items:center;justify-content:center;padding:16px}
.ip-modal{background:#fff;border-radius:16px;width:100%;max-width:440px;max-height:80vh;display:flex;flex-direction:column;box-shadow:0 25px 50px rgba(0,0,0,.15);overflow:hidden}
.ip-header{display:flex;justify-content:space-between;align-items:center;padding:14px 18px;border-bottom:1px solid #e2e8f0}
.ip-close{background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;padding:4px 8px;border-radius:8px}
.ip-close:hover{background:#f1f5f9}
.ip-tabs{display:flex;gap:4px;padding:10px 18px 0}
.ip-tab{flex:1;padding:8px;border:1.5px solid #e2e8f0;border-radius:10px;background:#f8fafc;cursor:pointer;font-size:13px;font-weight:600;color:#64748b;transition:all .15s}
.ip-tab.active{background:#8b5cf6;color:#fff;border-color:#8b5cf6}
.ip-search-wrap{padding:10px 18px}
.ip-search{width:100%;padding:9px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:14px;outline:none;box-sizing:border-box}
.ip-search:focus{border-color:#8b5cf6;box-shadow:0 0 0 3px rgba(139,92,246,.1)}
.ip-cats{display:flex;gap:4px;padding:0 18px 8px;flex-wrap:wrap}
.ip-cat{padding:4px 10px;border:1px solid #e2e8f0;border-radius:20px;font-size:11px;font-weight:600;cursor:pointer;background:#f8fafc;color:#64748b;white-space:nowrap}
.ip-cat.active{background:#8b5cf6;color:#fff;border-color:#8b5cf6}
.ip-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(48px,1fr));gap:4px;padding:0 18px 18px;overflow-y:auto;max-height:300px}
.ip-item{width:48px;height:48px;display:flex;align-items:center;justify-content:center;border:1.5px solid transparent;border-radius:10px;cursor:pointer;background:none;transition:all .12s}
.ip-item:hover{background:#f1f5f9;border-color:#e2e8f0;transform:scale(1.08)}
.ip-emoji{font-size:24px}
.ip-fa{font-size:20px;color:#475569}
.ip-fa:hover{color:#8b5cf6}
@media(max-width:480px){.ip-modal{max-width:100%;max-height:90vh;border-radius:12px}.ip-grid{grid-template-columns:repeat(auto-fill,minmax(44px,1fr))}}`;
        document.head.appendChild(style);
    }

    // Auto-init CSS
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', injectCSS);
    else injectCSS();

    return { open, close, render, settingsHtml, openPicker, _tab, _search, _cat, _pick };
})();
