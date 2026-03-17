/**
 * glulando — Chat Rooms Delete Patch v1.1
 * v1.1: Nach POST die msg-ID ins DOM patchen + Delete-Button injizieren (kein F5 noetig)
 *       Trash-Icon groesser auf Desktop (18px)
 * v1.0: Nachrichten loeschen mit Confirm-Popup
 */
(function () {
    'use strict';

    // ── msgHtml Override: eigene Nachrichten bekommen data-msgid + Loeschen-Button ──
    window.msgHtml = function (m) {
        if (m.message_type === 'system') {
            return '<div class="cr-msg-system">' + H.esc(m.content) + '</div>';
        }
        var cls = m.is_mine ? 'cr-msg-mine' : 'cr-msg-other';
        var name = !m.is_mine ? '<div class="cr-msg-name">' + H.esc(m.sender && m.sender.name || '') + '</div>' : '';
        var edited = m.is_edited ? ' <span style="opacity:.4;font-size:11px">(bearbeitet)</span>' : '';
        var time = m.created_at ? new Date(m.created_at).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) : '';

        var body = '';
        if (m.message_type === 'image' && m.media_url) {
            body = '<img src="' + H.esc(m.media_url) + '" style="max-width:240px;border-radius:12px;cursor:pointer;display:block" class="cr-img-preview" loading="lazy">';
            if (m.content) body += '<div style="margin-top:6px">' + H.esc(m.content) + '</div>';
        } else if (m.message_type === 'voice' && m.media_url) {
            body = '<audio src="' + H.esc(m.media_url) + '" controls preload="metadata" style="max-width:220px;height:36px"></audio>';
        } else {
            body = H.esc(m.content || '') + edited;
        }

        var deleteBtn = '';
        if (m.is_mine && m.id) {
            deleteBtn = '<button class="cr-del-btn" data-msgid="' + m.id + '" title="L\u00f6schen" aria-label="Nachricht l\u00f6schen">\uD83D\uDDD1</button>';
        }

        return '<div class="cr-msg ' + cls + '" data-msgid="' + (m.id || '') + '">'
            + name
            + '<div class="cr-msg-row">'
            + (m.is_mine ? deleteBtn : '')
            + '<div class="cr-msg-bubble">' + body + '</div>'
            + '</div>'
            + '<div class="cr-msg-time">' + time + '</div>'
            + '</div>';
    };

    // ── Delete-Klick-Handler ──
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.cr-del-btn');
        if (!btn) return;
        e.stopPropagation();
        var msgId = btn.dataset.msgid;
        if (!msgId) return;

        var existing = document.getElementById('cr-del-confirm');
        if (existing) existing.remove();

        var popup = document.createElement('div');
        popup.id = 'cr-del-confirm';
        popup.className = 'cr-del-popup';
        popup.innerHTML = '<span>Nachricht l\u00f6schen?</span>'
            + '<button class="btn btn-danger btn-sm" id="cr-del-yes">L\u00f6schen</button>'
            + '<button class="btn btn-ghost btn-sm" id="cr-del-no">Abbrechen</button>';

        var rect = btn.getBoundingClientRect();
        popup.style.top = (window.scrollY + rect.bottom + 4) + 'px';
        popup.style.left = Math.max(8, rect.left - 80) + 'px';
        document.body.appendChild(popup);

        document.getElementById('cr-del-yes').onclick = async function () {
            popup.remove();
            var token = (window.State && State.token) ? State.token : localStorage.getItem('gl_token');
            try {
                var res = await fetch('/api/v1/chat-rooms/messages/' + msgId, {
                    method: 'DELETE',
                    headers: { 'Authorization': 'Bearer ' + token },
                    credentials: 'include'
                });
                if (res.ok) {
                    var el = document.querySelector('.cr-msg[data-msgid="' + msgId + '"]');
                    if (el) {
                        el.style.transition = 'opacity .2s';
                        el.style.opacity = '0';
                        setTimeout(function () { el.remove(); }, 220);
                    }
                    if (window.Toast) Toast.success('Gel\u00f6scht');
                } else {
                    if (window.Toast) Toast.error('L\u00f6schen fehlgeschlagen');
                }
            } catch (err) {
                console.error('[delete]', err);
                if (window.Toast) Toast.error('Fehler');
            }
        };
        document.getElementById('cr-del-no').onclick = function () { popup.remove(); };

        setTimeout(function () {
            document.addEventListener('click', function handler(ev) {
                if (!popup.contains(ev.target)) { popup.remove(); document.removeEventListener('click', handler); }
            });
        }, 100);
    });

    // ── Fetch-Interceptor: lastId updaten + Delete-Button in DOM nachpatchen ──
    var _origFetch = window.fetch;
    window.fetch = function (url, opts) {
        var p = _origFetch.apply(this, arguments);
        if (typeof url === 'string' && /\/api\/v1\/chat-rooms\/\d+\/messages$/.test(url) && opts && opts.method === 'POST') {
            p.then(function (res) {
                return res.clone().json().then(function (d) {
                    var mid = d && d.data && d.data.message && d.data.message.id;
                    if (!mid) return;
                    // 1) lastId updaten
                    if (window.__crUpdateLastId) window.__crUpdateLastId(mid);
                    // 2) DOM patchen: letztes .cr-msg-mine ohne msgid bekommt die ID + Delete-Button
                    var msgs = document.querySelectorAll('.cr-msg-mine[data-msgid=""]');
                    if (msgs.length) {
                        var el = msgs[msgs.length - 1];
                        el.setAttribute('data-msgid', mid);
                        var row = el.querySelector('.cr-msg-row');
                        if (row && !row.querySelector('.cr-del-btn')) {
                            var btn = document.createElement('button');
                            btn.className = 'cr-del-btn';
                            btn.dataset.msgid = mid;
                            btn.title = 'L\u00f6schen';
                            btn.setAttribute('aria-label', 'Nachricht l\u00f6schen');
                            btn.textContent = '\uD83D\uDDD1';
                            row.insertBefore(btn, row.firstChild);
                        }
                    }
                }).catch(function () {});
            }).catch(function () {});
        }
        return p;
    };

    // ── CSS ──
    var s = document.createElement('style');
    s.textContent =
        '.cr-msg-row{display:flex;align-items:flex-end;gap:6px}'
        + '.cr-msg-mine .cr-msg-row{flex-direction:row}'
        + '.cr-del-btn{display:none;background:none;border:none;cursor:pointer;font-size:18px;opacity:.45;padding:4px 6px;flex-shrink:0;line-height:1;border-radius:6px;transition:opacity .15s,background .15s}'
        + '.cr-del-btn:hover{opacity:1;background:rgba(239,68,68,.15)}'
        + '.cr-msg-mine:hover .cr-del-btn{display:inline-flex}'
        + '.cr-del-popup{position:fixed;z-index:9999;background:var(--bg-card);border:1px solid var(--border);border-radius:10px;padding:10px 14px;display:flex;align-items:center;gap:8px;box-shadow:0 4px 20px rgba(0,0,0,.35);font-size:13px}'
        + '@media(max-width:768px){'
        + '.cr-del-btn{display:inline-flex!important;font-size:15px!important;padding:2px 4px!important}'
        + '.cr-del-popup{left:50%!important;transform:translateX(-50%)}'
        + '}';
    document.head.appendChild(s);
})();
