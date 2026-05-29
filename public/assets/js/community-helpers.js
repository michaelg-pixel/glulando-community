/**
 * glulando — Community Helpers v3.10
 * v3.10: FIX — URL-Linkify zog unbalancierte schliessende Klammern ")", "]", "}"
 *        mit in den href. KI schreibt Werbe-Links meist als "(https://.../resources/2)" —
 *        href wurde "/resources/2)" -> Server-Regex #^/resources/[0-9]+$# matcht nicht
 *        -> SPA-Fallback -> Login-Redirect. Loop behandelt auch gemischte Trails wie "(URL).".
 *        Balancierte Klammern (z.B. Wikipedia-Style "/wiki/Foo_(bar)") bleiben Teil der URL.
 * v3.9: FIX — URL-Linkify zog nachgestellte Satzzeichen (.,;:!?) mit in den href.
 *       KI schrieb "…/resources/17. (Werbung)" -> href wurde "/resources/17."
 *       -> Server-Regex #^/resources/[0-9]+$# matcht nicht -> SPA-404 ("Nirwana").
 *       renderContent() linkified jetzt per Callback und laesst Trailing-Satz-
 *       zeichen als Text stehen. Greift in Posts UND Kommentaren.
 * v3.8: KI-Badge auch fuer Admin-User-Kommentare mit is_ai_reply=1 (nicht nur Fake-Members).
 *       _aiBadgeHtml() akzeptiert jetzt 3. Parameter isAiReply.
 *       renderCommentNode uebergibt c.is_ai_reply.
 * v3.7: BUGFIX — data-ai-labeled NUR setzen wenn Badge wirklich da ist.
 * v3.6: FIX — URL-Links in Kommentaren klickbar (nicht mehr nur in Admin-Posts)
 * v3.5: AI-Badge DIREKT in renderCommentNode eingebaut (kein nachtraegliches Patchen)
 * v3.4: + data-author-id auf comment-node
 * v3.3: Avatar-Bild in Kommentaren
 */

function glTime(dateStr) {
    if (!dateStr) return '-';
    var raw = String(dateStr);
    var d;
    if (raw.indexOf('Z') === -1 && raw.indexOf('+') === -1) {
        d = new Date(raw.replace(' ', 'T') + 'Z');
    } else {
        d = new Date(raw);
    }
    if (isNaN(d.getTime())) return '-';
    var now = new Date();
    var zeit = d.toLocaleTimeString('de-DE', {hour:'2-digit', minute:'2-digit'});
    if (d.toDateString() === now.toDateString()) return zeit;
    var g = new Date(now); g.setDate(g.getDate() - 1);
    if (d.toDateString() === g.toDateString()) return 'gestern, ' + zeit;
    var diff = Math.floor((now - d) / 1000);
    if (diff < 604800) {
        var tage = ['So','Mo','Di','Mi','Do','Fr','Sa'];
        return tage[d.getDay()] + ', ' + zeit;
    }
    return d.toLocaleDateString('de-DE', {day:'2-digit', month:'2-digit'}) + ', ' + zeit;
}
if (typeof H !== 'undefined') H.ago = glTime;

const REACTIONS = {like:'\u2764\uFE0F', fire:'\uD83D\uDD25', lightbulb:'\uD83D\uDCA1', clap:'\uD83D\uDC4F', target:'\uD83C\uDFAF'};
const LINKED_ICONS = {course:'\uD83C\uDF93',webinar:'\uD83C\uDF99\uFE0F',vsl:'\uD83C\uDFAC',coaching:'\uD83D\uDC65'};
const LINKED_LABELS = {course:'Zum Kurs',webinar:'Zum Webinar',vsl:'Zum Video',coaching:'Zum Coaching'};

/** v3.8: Inline AI-Badge — greift bei Fake-Members ODER bei is_ai_reply=1 (Admin-Coach-Replies) */
function _aiBadgeHtml(authorId, small, isAiReply) {
    var isFakeAi = authorId && parseInt(authorId, 10) >= 900000;
    var isAdminAi = !!isAiReply;
    if (!isFakeAi && !isAdminAi) return '';
    var lbl = (window.GL_LANG || 'de') === 'en' ? 'AI' : 'KI';
    var cls = small ? 'ai-badge ai-badge-sm' : 'ai-badge';
    return ' <span class="' + cls + '" title="' + ((window.GL_LANG || 'de') === 'en' ? 'AI-generated content' : 'KI-generierter Inhalt') + '">\u{1F916} ' + lbl + '</span>';
}

function renderContent(text, authorRole) {
    if (!text) return '';
    let s = H.esc(text);
    const isAdminPost = authorRole === 'admin' || authorRole === 'superadmin';
    if (isAdminPost) {
        s = s.replace(/\[button:([^\]|]+)\|([^\]]+)\]/g, '<a href="$2" target="_blank" rel="noopener" style="display:inline-block;margin:8px 0 4px;padding:10px 20px;background:var(--primary);color:#fff;border-radius:10px;text-decoration:none;font-weight:600;font-size:14px">$1</a>');
    } else {
        s = s.replace(/\[button:([^\]|]+)\|([^\]]+)\]/g, '$1');
    }
    // v3.10: Linkify per Callback — strippt Satzzeichen UND unbalancierte schliessende
    // Klammern ")", "]", "}" vom Ende. Loop laeuft bis nix mehr zu tun ist (deckt
    // gemischte Faelle wie "(URL)." ab). Balancierte Klammern bleiben in der URL.
    s = s.replace(/(https?:\/\/[^\s<"']+)/g, function (url) {
        var trail = '';
        var pairs = [[')','('], [']','['], ['}','{']];
        var changed = true;
        while (changed) {
            changed = false;
            // 1) Trailing-Satzzeichen
            var m = url.match(/[.,;:!?]+$/);
            if (m) { trail = m[0] + trail; url = url.slice(0, url.length - m[0].length); changed = true; }
            // 2) Unbalancierte schliessende Klammern (mehr close als open)
            for (var i = 0; i < pairs.length; i++) {
                var close = pairs[i][0], open = pairs[i][1];
                if (url.length && url.charAt(url.length - 1) === close) {
                    var opens  = (url.split(open).length  - 1);
                    var closes = (url.split(close).length - 1);
                    if (closes > opens) { trail = close + trail; url = url.slice(0, -1); changed = true; }
                }
            }
        }
        return '<a href="' + url + '" target="_blank" rel="noopener" style="color:var(--primary);text-decoration:underline;word-break:break-all">' + url + '</a>' + trail;
    });
    s = s.replace(/#(\w{2,30})/g, '<span class="hashtag" style="color:var(--primary);cursor:pointer;font-weight:600" data-tag="$1">#$1</span>');
    s = s.replace(/@(\w{2,30})/g, '<span class="mention" style="color:var(--primary-light);cursor:pointer;font-weight:600" data-user="$1">@$1</span>');
    return s;
}

function renderSalespageBadge(p) {
    if (!p.salespage_url || !p.linked_type) return '';
    const ic = LINKED_ICONS[p.linked_type] || '\uD83D\uDCC4';
    const label = LINKED_LABELS[p.linked_type] || 'Mehr erfahren';
    return `<div style="margin:12px 0 4px"><a href="${H.esc(p.salespage_url)}" data-link style="display:inline-flex;align-items:center;gap:8px;padding:10px 18px;background:linear-gradient(135deg,rgba(59,130,246,.08),rgba(139,92,246,.08));border:1px solid rgba(59,130,246,.2);border-radius:12px;text-decoration:none;color:var(--text);font-size:14px;font-weight:600;transition:all .15s" onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='rgba(59,130,246,.2)'">${ic} ${label} \u2192</a></div>`;
}

function reactionBar(postId, myReaction, counts) {
    return `<div class="reaction-wrap" data-id="${postId}" style="display:inline-flex;gap:3px;flex-wrap:wrap">
        ${Object.entries(REACTIONS).map(([k,v])=>{
            const c=(counts||{})[k]||0;const active=myReaction===k;
            return `<button class="react-btn" data-id="${postId}" data-type="${k}" style="font-size:15px;padding:4px 8px;background:${active?'rgba(59,130,246,.12)':'var(--bg-hover,#f3f4f6)'};border:1px solid ${active?'var(--primary)':'transparent'};border-radius:20px;cursor:pointer;display:inline-flex;align-items:center;gap:3px;transition:all .15s;line-height:1">${v}${c?`<span style="font-size:11px;font-weight:600">${c}</span>`:''}</button>`;
        }).join('')}
    </div>`;
}

function renderMedia(p) {
    let html = '';
    const imgSrc = p.image_url || (p.media_type === 'image' ? p.media_url : null);
    const vidSrc = p.media_type === 'video' ? p.media_url : null;
    if (imgSrc) html += `<div style="margin:12px 0"><img src="${H.esc(imgSrc)}" style="max-width:100%;max-height:400px;border-radius:8px;cursor:zoom-in" class="post-img" loading="lazy"></div>`;
    if (vidSrc) html += `<div style="margin:12px 0;max-width:100%"><video src="${H.esc(vidSrc)}" controls playsinline preload="metadata" style="width:100%;max-height:400px;border-radius:8px;object-fit:contain;background:#000"></video></div>`;
    return html;
}

function buildCommentTree(comments) {
    const map = {}, roots = [];
    comments.forEach(c => { c._children = []; map[c.id] = c; });
    comments.forEach(c => {
        if (c.parent_id && map[c.parent_id]) map[c.parent_id]._children.push(c);
        else roots.push(c);
    });
    return roots;
}

/** v3.8: c.is_ai_reply wird an _aiBadgeHtml uebergeben — KI-Badge greift auch bei Admin-Coach-Replies */
function renderCommentNode(c, postId, depth, isAdmin) {
    const indent = Math.min(depth, 2) * 24;
    const aInit = (c.author?.name||'?')[0].toUpperCase();
    const aName = H.esc(c.author?.name||'');
    const nameSlug = (c.author?.name||'').replace(/\s+/g,'').substring(0,20);
    const canDel = c.is_mine || isAdmin;
    const authorId = c.author?.id || '';
    const badge = _aiBadgeHtml(authorId, true, c.is_ai_reply);
    const labeledAttr = badge ? ' data-ai-labeled="1"' : '';
    const avatarHtml = (c.author?.avatar && c.author.avatar.length > 4)
        ? `<img src="${H.esc(c.author.avatar)}" style="width:28px;height:28px;border-radius:50%;object-fit:cover;display:block;" loading="lazy">`
        : aInit;
    let html = `<div class="comment-node" data-cid="${c.id}" data-author-id="${authorId}"${labeledAttr} style="padding-left:${indent}px;margin-bottom:10px">
        <div class="flex gap-2">
            <div class="avatar" style="width:28px;height:28px;font-size:11px;flex-shrink:0;overflow:hidden;">${avatarHtml}</div>
            <div style="flex:1;min-width:0">
                <div class="text-sm"><strong>${aName}</strong>${badge} <span class="text-muted">${glTime(c.created_at)}</span></div>
                <div class="text-sm comment-text" style="white-space:pre-wrap;margin-top:2px">${renderContent(c.content,'member')}</div>
                <div class="flex gap-3" style="margin-top:4px">
                    <button class="reply-btn" data-cid="${c.id}" data-name="${H.esc(nameSlug)}" data-post="${postId}" style="background:none;border:none;color:var(--primary-light);font-size:12px;cursor:pointer;padding:2px 0;font-weight:600">\u21A9 Antworten</button>
                    ${canDel?`<button class="del-comment" data-cid="${c.id}" data-pid="${postId}" style="background:none;border:none;color:var(--text-muted);font-size:12px;cursor:pointer;padding:2px 0">\uD83D\uDDD1\uFE0F</button>`:''}
                </div>
            </div>
        </div>
    </div>`;
    if (c._children?.length) c._children.forEach(child => { html += renderCommentNode(child, postId, depth + 1, isAdmin); });
    return html;
}

var _commentSending = {};
function initCommentSection(sec, postId, reloadFn, isAdmin) {
    let replyParentId = null;
    sec.querySelectorAll('.reply-btn').forEach(b => {
        b.onclick = () => {
            const inp = sec.querySelector('.comment-input');
            if (!inp) return;
            replyParentId = parseInt(b.dataset.cid);
            inp.value = `@${b.dataset.name} `;
            inp.focus();
            const indicator = sec.querySelector('.reply-indicator');
            if (indicator) { indicator.style.display = 'flex'; indicator.querySelector('.reply-to-name').textContent = b.dataset.name; }
        };
    });
    sec.querySelector('.cancel-reply')?.addEventListener('click', () => {
        replyParentId = null;
        const inp = sec.querySelector('.comment-input'); if (inp) inp.value = '';
        const indicator = sec.querySelector('.reply-indicator'); if (indicator) indicator.style.display = 'none';
    });
    const sendFn = async () => {
        if (_commentSending[postId]) return;
        const inp = sec.querySelector('.comment-input');
        const sendBtn = sec.querySelector('.send-c');
        const val = inp?.value?.trim(); if (!val) return;
        _commentSending[postId] = true;
        if (inp) inp.disabled = true;
        if (sendBtn) { sendBtn.disabled = true; sendBtn.style.opacity = '.5'; }
        const body = { content: val }; if (replyParentId) body.parent_id = replyParentId;
        try { await API.post(`/posts/${postId}/comments`, body); } catch(e) {}
        if (inp) { inp.value = ''; inp.disabled = false; }
        if (sendBtn) { sendBtn.disabled = false; sendBtn.style.opacity = '1'; }
        replyParentId = null;
        const indicator = sec.querySelector('.reply-indicator'); if (indicator) indicator.style.display = 'none';
        setTimeout(() => { _commentSending[postId] = false; }, 500);
        reloadFn();
    };
    sec.querySelector('.send-c')?.addEventListener('click', sendFn);
    sec.querySelector('.comment-input')?.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendFn(); } });
    sec.querySelectorAll('.del-comment').forEach(d => { d.onclick = async () => { if (!confirm('Kommentar loeschen?')) return; await API.del(`/comments/${d.dataset.cid}`); reloadFn(); }; });
}

function bindSharedPostEvents(container, reloadFn, isAdmin) {
    container.querySelectorAll('.react-btn').forEach(b => { b.onclick = async () => {
        b.style.opacity = '.5';
        const res = await API.post(`/posts/${b.dataset.id}/react`, { type: b.dataset.type });
        if (res) {
            const wrap = b.closest('.reaction-wrap'); const counts = res.counts || {}; const myType = res.type || null;
            wrap.innerHTML = Object.entries(REACTIONS).map(([k,v]) => {
                const c = (counts)[k] || 0; const active = myType === k;
                return `<button class="react-btn" data-id="${b.dataset.id}" data-type="${k}" style="font-size:15px;padding:4px 8px;background:${active ? 'rgba(59,130,246,.12)' : 'var(--bg-hover,#f3f4f6)'};border:1px solid ${active ? 'var(--primary)' : 'transparent'};border-radius:20px;cursor:pointer;display:inline-flex;align-items:center;gap:3px;transition:all .15s;line-height:1">${v}${c ? `<span style="font-size:11px;font-weight:600">${c}</span>` : ''}</button>`;
            }).join('');
            bindSharedPostEvents(wrap, reloadFn, isAdmin);
        } else b.style.opacity = '1';
    }; });
    container.querySelectorAll('.bookmark-btn').forEach(b => { b.onclick = async () => {
        b.disabled = true; const res = await API.post(`/posts/${b.dataset.id}/bookmark`);
        if (res != null) { const bm = res.bookmarked; b.textContent = bm ? '\uD83D\uDD16' : '\uD83C\uDFF7\uFE0F'; b.title = bm ? 'Gemerkt' : 'Merken'; b.style.color = bm ? 'var(--primary)' : ''; Toast.success(bm ? '\uD83D\uDD16 Gemerkt' : 'Lesezeichen entfernt'); }
        b.disabled = false;
    }; });
    container.querySelectorAll('.edit-post').forEach(b => { b.onclick = () => {
        const card = b.closest('.feed-post'), cel = card.querySelector('.post-content'), raw = cel.dataset.raw || cel.textContent, role = cel.dataset.role || 'member';
        cel.innerHTML = `<textarea class="form-textarea edit-ta" rows="3" style="width:100%;resize:vertical">${H.esc(raw)}</textarea><div class="flex gap-2 mt-2"><button class="btn btn-primary btn-sm save-edit" data-id="${b.dataset.id}">Speichern</button><button class="btn btn-ghost btn-sm cancel-edit">Abbrechen</button></div>`;
        cel.querySelector('.cancel-edit').onclick = () => { cel.innerHTML = renderContent(raw, role); cel.dataset.raw = raw; };
        cel.querySelector('.save-edit').onclick = async () => { const nv = cel.querySelector('.edit-ta').value.trim(); if (!nv) return; const res = await API.patch(`/posts/${b.dataset.id}`, { content: nv }); if (res) { cel.innerHTML = renderContent(nv, role); cel.dataset.raw = nv; Toast.success('Aktualisiert'); } };
    }; });
    container.querySelectorAll('.delete-post').forEach(b => { b.onclick = async () => { if (!confirm('Post loeschen?')) return; if (await API.del(`/posts/${b.dataset.id}`)) { b.closest('.feed-post').remove(); Toast.success('Geloescht'); } }; });
    container.querySelectorAll('.pin-post').forEach(b => { b.onclick = async () => { const r = await API.post(`/posts/${b.dataset.id}/pin`); if (r) { Toast.success(r.is_pinned ? 'Angepinnt' : 'Losgeloest'); reloadFn(); } }; });
    container.querySelectorAll('.post-img').forEach(img => { img.onclick = () => { const ov = document.createElement('div'); ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px'; ov.innerHTML = `<img src="${img.src}" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">`; ov.onclick = () => ov.remove(); document.body.appendChild(ov); }; });
}

async function loadAndRenderComments(postId, sec, isAdmin) {
    sec.innerHTML = '<div class="text-sm text-muted">Laden...</div>';
    const reloadComments = async () => await loadAndRenderComments(postId, sec, isAdmin);
    const data = await API.get(`/posts/${postId}`);
    if (!data) { sec.innerHTML = '<div class="text-sm text-muted">Fehler</div>'; return; }
    const tree = buildCommentTree(data.comments || []);
    const commentsHtml = tree.length > 0 ? tree.map(c => renderCommentNode(c, postId, 0, isAdmin)).join('') : '<div class="text-sm text-muted mb-3">Noch keine Kommentare</div>';
    sec.innerHTML = `<div class="comments-list">${commentsHtml}</div>
        <div class="reply-indicator flex items-center gap-2 mb-2" style="display:none;font-size:12px;color:var(--primary-light);padding:4px 8px;background:rgba(59,130,246,.06);border-radius:8px">
            <span>\u21A9 Antwort an <strong class="reply-to-name"></strong></span>
            <button class="cancel-reply" style="background:none;border:none;cursor:pointer;font-size:14px;color:var(--text-muted);padding:0 4px">\u2715</button>
        </div>
        <div class="flex gap-2 mt-3"><input class="form-input comment-input" style="flex:1" placeholder="Kommentar schreiben..."><button class="btn btn-primary btn-sm send-c" data-id="${postId}">Senden</button></div>`;
    initCommentSection(sec, postId, reloadComments, isAdmin);
    var countEl = document.querySelector('[data-post-id="'+postId+'"] .comment-toggle,[data-id="'+postId+'"].comment-toggle');
    if (countEl && data.comments) {
        var n = data.comments.length;
        countEl.textContent = '\uD83D\uDCAC ' + n + ' Kommentar' + (n !== 1 ? 'e' : '');
    }
}
