/**
 * glulando — Admin KI-Wissensbasis v1.2 (05.07.2026)
 * v1.2: + YouTube-Tab — Video-URL eingeben, Transkript wird serverseitig
 *       geholt (Captions/Gemini) und indexiert. Timeout-Hinweis waehrend
 *       Verarbeitung (kann bei langen Videos 1-2 Min dauern).
 * v1.1: FIX — API.delete existiert nicht (heisst API.del in app.js).
 * v1.0 (03.07.2026): Initial.
 *
 * Seite /admin/knowledge: Verwaltung der RAG-Wissensbasis (RagService v2.0,
 * MySQL-Vektorsuche). KI-Experten und KI-Coach greifen ueber RagEnforcer
 * automatisch auf dieses Wissen zu. Mobil-optimiert.
 */
(function () {
    'use strict';

    var TYPE_ICON = { text: '\u{1F4DD}', url: '\u{1F310}', pdf: '\u{1F4C4}', image: '\u{1F5BC}\uFE0F', youtube_video: '\u25B6\uFE0F', youtube_channel: '\u25B6\uFE0F', audio: '\u{1F3B5}', video: '\u{1F3AC}' };
    var STATUS_BADGE = {
        active:     '<span class="badge badge-success" style="font-size:11px;">aktiv</span>',
        processing: '<span class="badge badge-warning" style="font-size:11px;">verarbeitet\u2026</span>',
        pending:    '<span class="badge badge-neutral" style="font-size:11px;">wartet</span>',
        error:      '<span class="badge badge-danger" style="font-size:11px;">Fehler</span>'
    };

    function esc(s) { return (window.H && H.esc) ? H.esc(String(s == null ? '' : s)) : String(s == null ? '' : s); }

    async function PageAdminKnowledge(_, el) {
        Layout.setTitle('KI-Wissensbasis');

        el.innerHTML =
            '<div class="gl-kb-page" style="max-width:760px;margin:0 auto;padding:20px 14px 40px;">' +
              '<h1 style="font-size:22px;margin:0 0 4px;">\u{1F9E0} KI-Wissensbasis</h1>' +
              '<p style="font-size:13px;color:var(--text-muted);margin:0 0 18px;">Dein Wissen f\u00fcr KI-Coach & KI-Experten. Alles hier Indexierte nutzen sie automatisch in Kommentaren und Antworten.</p>' +

              '<div class="card" style="margin-bottom:14px;"><div class="card-body" style="padding:14px 16px;">' +
                '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">' +
                  '<div style="display:flex;gap:18px;flex-wrap:wrap;">' +
                    '<div><div style="font-size:20px;font-weight:700;" id="kb-src-count">\u2013</div><div style="font-size:11px;color:var(--text-muted);">Quellen</div></div>' +
                    '<div><div style="font-size:20px;font-weight:700;" id="kb-chunk-count">\u2013</div><div style="font-size:11px;color:var(--text-muted);">Wissens-Chunks</div></div>' +
                  '</div>' +
                  '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;">' +
                    '<span>RAG aktiv</span>' +
                    '<input type="checkbox" id="kb-toggle" style="width:20px;height:20px;accent-color:var(--primary,#1E40AF);cursor:pointer;">' +
                  '</label>' +
                '</div>' +
                '<div id="kb-embed-warn" style="display:none;margin-top:10px;padding:8px 12px;border-radius:8px;background:#FEF3C7;color:#92400E;font-size:12px;">\u26A0\uFE0F Kein OpenAI-Key hinterlegt \u2013 neue Quellen k\u00f6nnen nicht indexiert werden. Key unter Integrationen eintragen.</div>' +
              '</div></div>' +

              '<div class="card" style="margin-bottom:14px;"><div class="card-body" style="padding:14px 16px;">' +
                '<div style="display:flex;gap:6px;margin-bottom:12px;">' +
                  '<button class="btn btn-sm btn-primary" id="kb-tab-text" style="flex:1;min-width:0;">\u{1F4DD} Text</button>' +
                  '<button class="btn btn-sm btn-secondary" id="kb-tab-url" style="flex:1;min-width:0;">\u{1F310} URL</button>' +
                  '<button class="btn btn-sm btn-secondary" id="kb-tab-yt" style="flex:1;min-width:0;">\u25B6\uFE0F YouTube</button>' +
                '</div>' +
                '<div id="kb-form-text">' +
                  '<div class="form-group"><input class="form-input" id="kb-title" placeholder="Titel (z.B. Meine Preisliste)" maxlength="500"></div>' +
                  '<div class="form-group"><textarea class="form-textarea" id="kb-text" rows="5" placeholder="Wissen einf\u00fcgen \u2013 FAQs, Methoden, Angebote, Fakten\u2026 (min. 50 Zeichen)" style="resize:vertical;"></textarea></div>' +
                  '<button class="btn btn-primary" id="kb-save-text" style="width:100%;">\u{1F4BE} Indexieren</button>' +
                '</div>' +
                '<div id="kb-form-url" style="display:none;">' +
                  '<div class="form-group"><input class="form-input" id="kb-url" placeholder="https://\u2026" inputmode="url"></div>' +
                  '<div style="font-size:11px;color:var(--text-muted);margin:-4px 0 10px;">Die Seite wird geladen, Text extrahiert und indexiert.</div>' +
                  '<button class="btn btn-primary" id="kb-save-url" style="width:100%;">\u{1F310} URL indexieren</button>' +
                '</div>' +
                '<div id="kb-form-yt" style="display:none;">' +
                  '<div class="form-group"><input class="form-input" id="kb-yt-url" placeholder="https://youtube.com/watch?v=\u2026" inputmode="url"></div>' +
                  '<div style="font-size:11px;color:var(--text-muted);margin:-4px 0 10px;">Transkript wird automatisch geholt (Untertitel oder Gemini) und indexiert. Kann bei langen Videos 1\u20132 Min. dauern.</div>' +
                  '<button class="btn btn-primary" id="kb-save-yt" style="width:100%;">\u25B6\uFE0F Video indexieren</button>' +
                '</div>' +
              '</div></div>' +

              '<div id="kb-list"><div class="skeleton" style="height:180px;border-radius:12px;"></div></div>' +
            '</div>';

        var busy = false;

        function setTab(which) {
            var tabs = { text: 'kb-tab-text', url: 'kb-tab-url', yt: 'kb-tab-yt' };
            var forms = { text: 'kb-form-text', url: 'kb-form-url', yt: 'kb-form-yt' };
            Object.keys(tabs).forEach(function (k) {
                var btn = document.getElementById(tabs[k]);
                var frm = document.getElementById(forms[k]);
                if (btn) btn.className = 'btn btn-sm ' + (k === which ? 'btn-primary' : 'btn-secondary');
                if (frm) frm.style.display = (k === which) ? '' : 'none';
            });
        }

        function renderList(data) {
            var area = document.getElementById('kb-list');
            if (!area) return;
            var sources = (data && data.sources) || [];
            document.getElementById('kb-src-count').textContent = sources.length;
            document.getElementById('kb-chunk-count').textContent = (data && data.total_chunks) || 0;
            var toggle = document.getElementById('kb-toggle');
            if (toggle) toggle.checked = !!(data && data.rag_enabled);
            var warn = document.getElementById('kb-embed-warn');
            if (warn) warn.style.display = (data && data.embedder_ready === false) ? '' : 'none';

            if (!sources.length) {
                area.innerHTML = '<div class="empty-state" style="padding:40px 16px;text-align:center;"><div style="font-size:34px;">\u{1F9E0}</div><h3 style="margin:8px 0 4px;font-size:16px;">Noch kein Wissen</h3><p style="font-size:13px;color:var(--text-muted);margin:0;">F\u00fcge oben Text, eine URL oder ein YouTube-Video hinzu.</p></div>';
                return;
            }

            area.innerHTML = sources.map(function (s) {
                var icon = TYPE_ICON[s.source_type] || '\u{1F4C4}';
                var badge = STATUS_BADGE[s.status] || '';
                var err = (s.status === 'error' && s.error_message)
                    ? '<div style="font-size:11px;color:#B91C1C;margin-top:4px;word-break:break-word;">' + esc(s.error_message) + '</div>' : '';
                return '<div class="card" style="margin-bottom:10px;"><div class="card-body" style="padding:12px 14px;">' +
                    '<div style="display:flex;align-items:flex-start;gap:10px;">' +
                      '<div style="font-size:20px;flex-shrink:0;">' + icon + '</div>' +
                      '<div style="flex:1;min-width:0;">' +
                        '<div style="font-size:14px;font-weight:600;word-break:break-word;">' + esc(s.title) + '</div>' +
                        '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:4px;font-size:12px;color:var(--text-muted);">' +
                          badge + '<span>' + (s.chunks_count || 0) + ' Chunks</span>' +
                        '</div>' + err +
                      '</div>' +
                      '<div style="display:flex;gap:6px;flex-shrink:0;">' +
                        '<button class="btn btn-ghost btn-sm" data-kb-reindex="' + s.id + '" title="Neu indexieren" style="padding:6px 8px;">\u{1F504}</button>' +
                        '<button class="btn btn-ghost btn-sm" data-kb-del="' + s.id + '" title="L\u00f6schen" style="padding:6px 8px;color:#B91C1C;">\u{1F5D1}\uFE0F</button>' +
                      '</div>' +
                    '</div>' +
                '</div></div>';
            }).join('');
        }

        async function load() {
            try {
                var data = await API.get('/admin/knowledge');
                renderList(data || {});
            } catch (e) {
                var area = document.getElementById('kb-list');
                if (area) area.innerHTML = '<div class="empty-state" style="padding:32px;text-align:center;color:var(--text-muted);">Konnte Wissensbasis nicht laden.</div>';
            }
        }

        document.getElementById('kb-tab-text').addEventListener('click', function () { setTab('text'); });
        document.getElementById('kb-tab-url').addEventListener('click', function () { setTab('url'); });
        document.getElementById('kb-tab-yt').addEventListener('click', function () { setTab('yt'); });

        document.getElementById('kb-save-text').addEventListener('click', async function () {
            if (busy) return;
            var title = document.getElementById('kb-title').value.trim();
            var text = document.getElementById('kb-text').value.trim();
            if (!title) { Toast.error('Titel eingeben'); return; }
            if (text.length < 50) { Toast.error('Text zu kurz (min. 50 Zeichen)'); return; }
            busy = true; this.disabled = true; this.textContent = 'Indexiere\u2026';
            var res = await API.post('/admin/knowledge/text', { title: title, text: text });
            busy = false; this.disabled = false; this.textContent = '\u{1F4BE} Indexieren';
            if (res) {
                Toast.success('Wissen indexiert!');
                document.getElementById('kb-title').value = '';
                document.getElementById('kb-text').value = '';
                load();
            }
        });

        document.getElementById('kb-save-url').addEventListener('click', async function () {
            if (busy) return;
            var url = document.getElementById('kb-url').value.trim();
            if (!/^https?:\/\/.+/i.test(url)) { Toast.error('G\u00fcltige URL eingeben'); return; }
            busy = true; this.disabled = true; this.textContent = 'Lade & indexiere\u2026';
            var res = await API.post('/admin/knowledge/url', { url: url });
            busy = false; this.disabled = false; this.textContent = '\u{1F310} URL indexieren';
            if (res) {
                Toast.success('URL indexiert!');
                document.getElementById('kb-url').value = '';
                load();
            }
        });

        document.getElementById('kb-save-yt').addEventListener('click', async function () {
            if (busy) return;
            var url = document.getElementById('kb-yt-url').value.trim();
            if (!/^https?:\/\/(www\.)?(youtube\.com|youtu\.be)\//i.test(url)) { Toast.error('G\u00fcltige YouTube-URL eingeben'); return; }
            busy = true; this.disabled = true; this.textContent = 'Transkribiere\u2026 (bis 2 Min.)';
            var res = await API.post('/admin/knowledge/youtube', { url: url });
            busy = false; this.disabled = false; this.textContent = '\u25B6\uFE0F Video indexieren';
            if (res) {
                Toast.success('Video indexiert!');
                document.getElementById('kb-yt-url').value = '';
                load();
            }
        });

        document.getElementById('kb-toggle').addEventListener('change', async function () {
            var res = await API.patch('/admin/knowledge/settings', { rag_enabled: this.checked });
            if (res) Toast.success(this.checked ? 'Wissensbasis aktiviert' : 'Wissensbasis deaktiviert');
            else this.checked = !this.checked;
        });

        document.getElementById('kb-list').addEventListener('click', async function (e) {
            var del = e.target.closest('[data-kb-del]');
            var rei = e.target.closest('[data-kb-reindex]');
            if (del) {
                if (busy || !confirm('Quelle und alle Chunks wirklich l\u00f6schen?')) return;
                busy = true;
                try {
                    var rd = await API.del('/admin/knowledge/' + del.getAttribute('data-kb-del'));
                    if (rd !== null) Toast.success('Gel\u00f6scht');
                } catch (ex) { Toast.error('L\u00f6schen fehlgeschlagen'); }
                busy = false;
                load();
                return;
            }
            if (rei) {
                if (busy) return;
                busy = true; rei.disabled = true;
                var r2 = await API.post('/admin/knowledge/' + rei.getAttribute('data-kb-reindex') + '/reindex', {});
                busy = false; rei.disabled = false;
                if (r2) { Toast.success('Neu indexiert'); load(); }
                return;
            }
        });

        load();
    }

    function register() {
        if (typeof Router === 'undefined' || !Router.add) { setTimeout(register, 100); return; }
        Router.add('/admin/knowledge', PageAdminKnowledge, { auth: true, admin: true });
    }
    register();

    console.log('[Admin-Knowledge] v1.2 geladen');
})();
