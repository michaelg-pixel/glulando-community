/**
 * glulando — Admin Lead-Sync (ESP-Bridge UI) v1.2
 * 16.07.2026 / 31.08.2026
 *
 * Frontend fuer das bestehende ESP-Bridge-Backend (routes-esp.php /
 * EspBridgeController). Verbindet Lead-Events (Webinar-Anmeldungen,
 * DM Champ o.a.) mit dem E-Mail-Tool des Admins: KlickTipp, Mailjet,
 * Brevo, Quentn, GetResponse oder generischer Webhook.
 *
 * Route: /admin/lead-sync  (auth + admin)
 *
 * v1.2 31.08.2026: + KlickTipp (Benutzername + Passwort, Management-API).
 *      + Tag-Feld fuer Webinar-Anmeldungen (tag_map.webinar_signup) — der
 *      Cron (EspWebinarSync) reiht jede Anmeldung als Event
 *      'webinar_signup' ein, dieser Tag loest dann die Automation aus.
 *      Passwortfelder werden maskiert dargestellt.
 * v1.1 16.07.2026: Zielliste robuster — (a) manuelles Listen-ID-Feld als
 *      Fallback (unabhaengig vom API-Abruf), (b) "Listen laden"-Button,
 *      (c) Fehlermeldung des /lists-Endpoints wird angezeigt statt stumm
 *      "keine Listen". Behebt: Dropdown blieb leer, keine Auswahl moeglich.
 *
 * Keys werden nie im Klartext zurueckgegeben (Backend zeigt nur "gesetzt").
 * gl-Praefix fuer Body-Marker (Projekt-Konvention).
 */
(function () {
    'use strict';

    function esc(s) {
        return (window.H && H.esc) ? H.esc(String(s == null ? '' : s)) : String(s == null ? '' : s);
    }

    // Welche Felder braucht welcher Anbieter?
    //  key    = API-Key/Token/Benutzername (immer)
    //  secret = zweites Geheimnis: Mailjet Secret / Quentn API-URL / KlickTipp Passwort
    //  list   = Liste bzw. Opt-In-Prozess (Dropdown, wenn per API abrufbar)
    //  tags   = Tag-Zuordnung anzeigen (nur Anbieter mit echten Tag-IDs)
    var PROVIDER_FIELDS = {
        klicktipp:   { key: 'API-Benutzername', secret: 'API-Passwort', secretType: 'password', list: true,  tags: true,  hint: 'KlickTipp \u2192 Einstellungen \u2192 API. Benutzername verwenden, NICHT die E-Mail-Adresse. Empfohlen: Unterkonto mit der Rolle \u201eAPI\u201c. Die Zielliste ist dein Opt-In-Prozess.' },
        mailjet:     { key: 'API Key',   secret: 'Secret Key',  secretType: 'text', list: true,  tags: false, hint: 'Mailjet \u2192 Account Settings \u2192 REST API \u2192 Master API Key. Zwei Werte (API Key + Secret Key).' },
        brevo:       { key: 'API Key',   secret: null,          secretType: 'text', list: true,  tags: false, hint: 'Brevo \u2192 SMTP & API \u2192 API Keys.' },
        quentn:      { key: 'API Token', secret: 'API-URL',     secretType: 'url',  list: false, tags: false, hint: 'Quentn \u2192 Einstellungen \u2192 API. Die API-URL beginnt mit https:// und endet auf /public/api/v1.' },
        getresponse: { key: 'API Key',   secret: null,          secretType: 'text', list: true,  tags: false, hint: 'GetResponse \u2192 Integrations & API \u2192 API.' },
        webhook:     { key: null,        secret: null,          secretType: 'text', list: false, tags: false, hint: 'Sendet das Roh-JSON an eine beliebige https-URL (Zapier, Make, n8n \u2026).' }
    };

    async function PageAdminLeadSync(_, el) {
        Layout.setTitle('Lead-Sync');

        el.innerHTML =
            '<div class="gl-lsync-page" style="max-width:720px;margin:0 auto;padding:20px 14px 48px;">' +
              '<h1 style="font-size:22px;margin:0 0 4px;">\u{1F517} Lead-Sync</h1>' +
              '<p style="font-size:13px;color:var(--text-muted);margin:0 0 18px;">Webinar-Anmeldungen und Leads aus DM Champ automatisch in dein E-Mail-Tool \u00fcbertragen \u2013 ohne CSV, in Echtzeit.</p>' +

              '<div id="lsync-body"><div class="skeleton" style="height:260px;border-radius:12px;"></div></div>' +
            '</div>';

        var state = { cfg: null, tags: [] };

        function fields() { return PROVIDER_FIELDS[getProvider()] || PROVIDER_FIELDS.mailjet; }
        function getProvider() {
            var sel = document.getElementById('lsync-provider');
            return sel ? sel.value : (state.cfg && state.cfg.provider) || 'mailjet';
        }

        function render() {
            var c = state.cfg || {};
            var providers = c.providers || {
                klicktipp: 'KlickTipp', mailjet: 'Mailjet', brevo: 'Brevo', quentn: 'Quentn',
                getresponse: 'GetResponse', webhook: 'Anderes Tool (Webhook)'
            };
            var current = c.provider || 'mailjet';

            var opts = Object.keys(providers).map(function (k) {
                return '<option value="' + esc(k) + '"' + (k === current ? ' selected' : '') + '>' + esc(providers[k]) + '</option>';
            }).join('');

            var statusBadge = '';
            if (c.configured) {
                var map = {
                    active: '<span class="badge badge-success" style="font-size:11px;">verbunden</span>',
                    error:  '<span class="badge badge-danger" style="font-size:11px;">Fehler</span>',
                    paused: '<span class="badge badge-neutral" style="font-size:11px;">pausiert</span>'
                };
                statusBadge = map[c.status] || '';
            }

            var body = document.getElementById('lsync-body');
            body.innerHTML =
                // Anbieter-Auswahl
                '<div class="card" style="margin-bottom:14px;"><div class="card-body" style="padding:16px;">' +
                  '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">' +
                    '<label class="form-label" style="margin:0;">E-Mail-Tool</label>' + statusBadge +
                  '</div>' +
                  '<select class="form-input" id="lsync-provider">' + opts + '</select>' +
                  '<p id="lsync-hint" style="font-size:12px;color:var(--text-muted);margin:8px 0 0;"></p>' +
                '</div></div>' +

                // Zugangsdaten
                '<div class="card" style="margin-bottom:14px;"><div class="card-body" style="padding:16px;">' +
                  '<h3 style="font-size:15px;margin:0 0 12px;">Zugangsdaten</h3>' +
                  '<div id="lsync-fields"></div>' +
                  '<div id="lsync-list-wrap" style="display:none;margin-top:12px;">' +
                    '<label class="form-label">Zielliste</label>' +
                    '<select class="form-input" id="lsync-list"><option value="">\u2013 zuerst speichern & testen \u2013</option></select>' +
                    '<div id="lsync-list-msg" style="font-size:12px;margin:6px 0 0;color:var(--text-muted);">Neue Leads landen in dieser Liste.</div>' +
                    '<div style="margin-top:10px;">' +
                      '<label class="form-label" style="font-size:12px;">\u2026 oder Listen-ID direkt eingeben</label>' +
                      '<div style="display:flex;gap:8px;">' +
                        '<input class="form-input" id="lsync-list-manual" inputmode="numeric" placeholder="z.B. 10642656" style="flex:1;">' +
                        '<button class="btn btn-secondary btn-sm" id="lsync-list-reload" type="button" style="white-space:nowrap;">Listen laden</button>' +
                      '</div>' +
                      '<p style="font-size:11px;color:var(--text-muted);margin:6px 0 0;">Bei KlickTipp ist das die ID des Opt-In-Prozesses.</p>' +
                    '</div>' +
                  '</div>' +

                  // Tag fuer Webinar-Anmeldungen
                  '<div id="lsync-tag-wrap" style="display:none;margin-top:16px;padding-top:14px;border-top:1px solid var(--border,#e5e7eb);">' +
                    '<label class="form-label">Tag f\u00fcr Webinar-Anmeldungen</label>' +
                    '<select class="form-input" id="lsync-tag"><option value="">\u2013 kein Tag \u2013</option></select>' +
                    '<div style="display:flex;gap:8px;margin-top:8px;">' +
                      '<input class="form-input" id="lsync-tag-manual" inputmode="numeric" placeholder="oder Tag-ID eintragen" style="flex:1;">' +
                    '</div>' +
                    '<p style="font-size:11px;color:var(--text-muted);margin:6px 0 0;">Jede Webinar-Anmeldung wird mit diesem Tag \u00fcbertragen \u2013 damit startet deine Automation.</p>' +
                  '</div>' +

                  '<div style="display:flex;gap:10px;margin-top:16px;flex-wrap:wrap;">' +
                    '<button class="btn btn-primary" id="lsync-save" style="flex:1;min-width:130px;">\u{1F4BE} Speichern</button>' +
                    '<button class="btn btn-secondary" id="lsync-test" style="flex:1;min-width:130px;">\u{1F50C} Verbindung testen</button>' +
                  '</div>' +
                  '<div id="lsync-testmsg" style="margin-top:10px;font-size:13px;"></div>' +
                '</div></div>' +

                // Webhook-URL
                '<div class="card" style="margin-bottom:14px;"><div class="card-body" style="padding:16px;">' +
                  '<h3 style="font-size:15px;margin:0 0 10px;">DM Champ verbinden</h3>' +
                  (c.inbound_url
                    ? '<label class="form-label">Diese URL in DM Champ als Webhook eintragen</label>' +
                      '<div style="display:flex;gap:8px;align-items:stretch;">' +
                        '<input class="form-input" id="lsync-url" readonly value="' + esc(c.inbound_url) + '" style="flex:1;font-family:ui-monospace,monospace;font-size:12px;">' +
                        '<button class="btn btn-secondary" id="lsync-copy" style="white-space:nowrap;">Kopieren</button>' +
                      '</div>' +
                      '<p style="font-size:12px;color:var(--text-muted);margin:10px 0 0;">DM Champ \u2192 Einstellungen \u2192 Integrationen \u2192 Webhooks \u2192 <b>+ Webhook hinzuf\u00fcgen</b>. Tag-basiert ausl\u00f6sen und \u201eZusammenfassung generieren\u201c aktivieren. Webinar-Anmeldungen laufen unabh\u00e4ngig davon automatisch \u00fcber diese Verbindung.</p>'
                    : '<p style="font-size:13px;color:var(--text-muted);margin:0;">Sobald du oben gespeichert hast, erscheint hier deine pers\u00f6nliche Webhook-URL zum Kopieren.</p>'
                  ) +
                '</div></div>' +

                // Loeschen
                (c.configured
                  ? '<div style="text-align:center;margin-top:6px;"><button class="btn btn-ghost btn-sm" id="lsync-del" style="color:#B91C1C;">Verbindung entfernen</button></div>'
                  : '');

            renderFields();
            bind();
        }

        function renderFields() {
            var f = fields();
            var c = state.cfg || {};
            var wrap = document.getElementById('lsync-fields');
            if (!wrap) return;

            var html = '';
            if (f.key) {
                html += '<div class="form-group">' +
                    '<label class="form-label">' + esc(f.key) + (c.has_key ? ' <span style="color:#16a34a;font-size:12px;">(gesetzt \u2713)</span>' : '') + '</label>' +
                    '<input class="form-input" id="lsync-key" type="text" autocomplete="off" placeholder="' + (c.has_key ? 'unver\u00e4ndert lassen' : 'eintragen') + '"></div>';
            }
            if (f.secret) {
                var inpType = (f.secretType === 'password') ? 'password' : 'text';
                var ph = c.has_api_url ? 'unver\u00e4ndert lassen' : (f.secretType === 'url' ? 'https://\u2026' : 'eintragen');
                html += '<div class="form-group">' +
                    '<label class="form-label">' + esc(f.secret) + (c.has_api_url ? ' <span style="color:#16a34a;font-size:12px;">(gesetzt \u2713)</span>' : '') + '</label>' +
                    '<input class="form-input" id="lsync-secret" type="' + inpType + '" autocomplete="new-password" inputmode="' + (f.secretType === 'url' ? 'url' : 'text') + '" placeholder="' + ph + '"></div>';
            }
            if (getProvider() === 'webhook') {
                html += '<div class="form-group">' +
                    '<label class="form-label">Ziel-URL (https)</label>' +
                    '<input class="form-input" id="lsync-fallback" type="text" inputmode="url" placeholder="https://\u2026" value="' + esc(c.fallback_url || '') + '"></div>';
            }
            wrap.innerHTML = html;

            var hint = document.getElementById('lsync-hint');
            if (hint) hint.textContent = f.hint;

            var listWrap = document.getElementById('lsync-list-wrap');
            if (listWrap) listWrap.style.display = f.list ? '' : 'none';

            var tagWrap = document.getElementById('lsync-tag-wrap');
            if (tagWrap) tagWrap.style.display = f.tags ? '' : 'none';

            // Manuelles ID-Feld mit gespeichertem Wert vorbelegen.
            var manual = document.getElementById('lsync-list-manual');
            if (manual && c.list_id) manual.value = c.list_id;

            var savedTag = (c.tag_map && c.tag_map.webinar_signup) ? String(c.tag_map.webinar_signup) : '';
            var tagManual = document.getElementById('lsync-tag-manual');
            if (tagManual && savedTag) tagManual.value = savedTag;

            // Wenn schon konfiguriert & Liste unterstuetzt -> Listen laden (best effort).
            if ((f.list || f.tags) && c.configured && getProvider() === c.provider) loadLists(c.list_id, savedTag);
        }

        async function loadLists(selected, selectedTag) {
            var sel = document.getElementById('lsync-list');
            var msg = document.getElementById('lsync-list-msg');
            var res = null;
            try {
                res = await API.get('/admin/esp/lists');
            } catch (e) {
                if (sel) sel.innerHTML = '<option value="">\u2013 Listen konnten nicht geladen werden \u2013</option>';
                if (msg) msg.innerHTML = '<span style="color:#B91C1C;">Abruf fehlgeschlagen \u2013 nutze die manuelle Eingabe unten.</span>';
                return;
            }

            var lists = (res && res.lists) || [];
            if (sel) {
                if (!lists.length) {
                    sel.innerHTML = '<option value="">\u2013 keine Listen gefunden \u2013</option>';
                    if (msg) {
                        if (res && res.error) {
                            msg.innerHTML = '<span style="color:#B91C1C;">' + esc(res.error) + '</span> \u2013 nutze die manuelle Eingabe unten.';
                        } else {
                            msg.textContent = 'Keine Listen gefunden. Trage die Listen-ID unten manuell ein.';
                        }
                    }
                } else {
                    sel.innerHTML = '<option value="">\u2013 Liste w\u00e4hlen \u2013</option>' + lists.map(function (l) {
                        var s = (String(l.id) === String(selected)) ? ' selected' : '';
                        return '<option value="' + esc(l.id) + '"' + s + '>' + esc(l.name) + ' (' + esc(l.id) + ')</option>';
                    }).join('');
                    if (msg) msg.textContent = lists.length + ' Liste(n) geladen. Neue Leads landen in der gew\u00e4hlten Liste.';
                }
            }

            state.tags = (res && res.tags) || [];
            renderTagOptions(selectedTag);
        }

        function renderTagOptions(selectedTag) {
            var sel = document.getElementById('lsync-tag');
            if (!sel) return;
            if (!state.tags.length) {
                sel.innerHTML = '<option value="">\u2013 keine Tags geladen \u2013</option>';
                return;
            }
            sel.innerHTML = '<option value="">\u2013 kein Tag \u2013</option>' + state.tags.map(function (t) {
                var s = (String(t.id) === String(selectedTag || '')) ? ' selected' : '';
                return '<option value="' + esc(t.id) + '"' + s + '>' + esc(t.name) + ' (' + esc(t.id) + ')</option>';
            }).join('');
        }

        // Ermittelt die gewaehlte Listen-ID: Dropdown hat Vorrang, sonst manuelles Feld.
        function selectedListId() {
            var sel = document.getElementById('lsync-list');
            if (sel && sel.value) return sel.value;
            var manual = document.getElementById('lsync-list-manual');
            if (manual && manual.value.trim() !== '') return manual.value.trim();
            return '';
        }

        function selectedTagId() {
            var sel = document.getElementById('lsync-tag');
            if (sel && sel.value) return sel.value;
            var manual = document.getElementById('lsync-tag-manual');
            if (manual && manual.value.trim() !== '') return manual.value.trim();
            return '';
        }

        function collectPayload() {
            var provider = getProvider();
            var payload = { provider: provider };
            var key = document.getElementById('lsync-key');
            var secret = document.getElementById('lsync-secret');
            var fallback = document.getElementById('lsync-fallback');
            if (key && key.value.trim() !== '') payload.api_key = key.value.trim();
            if (secret && secret.value.trim() !== '') payload.api_url = secret.value.trim();
            if (fallback) payload.fallback_url = fallback.value.trim();
            var lid = selectedListId();
            if (lid) payload.list_id = lid;

            // Bestehende Zuordnungen (z.B. DM-Champ-Events) erhalten.
            var map = {};
            var cur = (state.cfg && state.cfg.tag_map) || {};
            Object.keys(cur).forEach(function (k) { map[k] = cur[k]; });
            if (fields().tags) {
                var tid = selectedTagId();
                if (tid) map.webinar_signup = tid;
                else delete map.webinar_signup;
            }
            payload.tag_map = map;
            return payload;
        }

        function bind() {
            var provSel = document.getElementById('lsync-provider');
            if (provSel) provSel.addEventListener('change', function () {
                document.getElementById('lsync-testmsg').innerHTML = '';
                renderFields();
            });

            var saveBtn = document.getElementById('lsync-save');
            if (saveBtn) saveBtn.addEventListener('click', async function () {
                var f = fields();
                var payload = collectPayload();

                // Minimal-Validierung im Frontend (Backend prueft nochmal).
                if (getProvider() === 'webhook') {
                    if (!/^https:\/\/.+/i.test(payload.fallback_url || '')) { Toast.error('Bitte eine g\u00fcltige https-URL angeben.'); return; }
                } else if (f.key && !state.cfg.has_key && !payload.api_key) {
                    Toast.error('Bitte ' + f.key + ' eintragen.'); return;
                }
                if (f.secret && f.secretType !== 'url' && !state.cfg.has_api_url && !payload.api_url) {
                    Toast.error('Bitte auch ' + f.secret + ' eintragen.'); return;
                }

                this.disabled = true; this.textContent = 'Speichere\u2026';
                var res = await API.post('/admin/esp', payload);
                this.disabled = false; this.textContent = '\u{1F4BE} Speichern';
                if (res) {
                    Toast.success('Gespeichert.');
                    await load();          // neu laden -> Webhook-URL + "gesetzt"-Marker
                }
            });

            var testBtn = document.getElementById('lsync-test');
            if (testBtn) testBtn.addEventListener('click', async function () {
                var msg = document.getElementById('lsync-testmsg');
                this.disabled = true; this.textContent = 'Teste\u2026';
                var res = await API.post('/admin/esp/test', {});
                this.disabled = false; this.textContent = '\u{1F50C} Verbindung testen';
                if (res && res.ok) {
                    msg.innerHTML = '<span style="color:#16a34a;">\u2713 ' + esc(res.message || 'Verbunden') + '</span>';
                    if (fields().list || fields().tags) loadLists(selectedListId(), selectedTagId());
                } else {
                    msg.innerHTML = '<span style="color:#B91C1C;">\u2717 ' + esc((res && res.message) || 'Verbindung fehlgeschlagen') + '</span>';
                }
            });

            var reloadBtn = document.getElementById('lsync-list-reload');
            if (reloadBtn) reloadBtn.addEventListener('click', async function () {
                this.disabled = true; var old = this.textContent; this.textContent = 'L\u00e4dt\u2026';
                await loadLists(selectedListId() || (state.cfg && state.cfg.list_id), selectedTagId());
                this.disabled = false; this.textContent = old;
            });

            var copyBtn = document.getElementById('lsync-copy');
            if (copyBtn) copyBtn.addEventListener('click', function () {
                var inp = document.getElementById('lsync-url');
                if (!inp) return;
                inp.select();
                try {
                    if (navigator.clipboard) navigator.clipboard.writeText(inp.value);
                    else document.execCommand('copy');
                    Toast.success('URL kopiert.');
                } catch (e) { Toast.error('Kopieren nicht m\u00f6glich \u2013 bitte manuell markieren.'); }
            });

            var delBtn = document.getElementById('lsync-del');
            if (delBtn) delBtn.addEventListener('click', async function () {
                if (!confirm('Verbindung wirklich entfernen? Die Webhook-URL wird ung\u00fcltig.')) return;
                this.disabled = true;
                var res = await API.del('/admin/esp');
                if (res !== null) { Toast.success('Entfernt.'); await load(); }
                else this.disabled = false;
            });
        }

        async function load() {
            try {
                var cfg = await API.get('/admin/esp');
                state.cfg = cfg || {};
            } catch (e) {
                state.cfg = {};
            }
            render();
        }

        load();
    }

    function register() {
        if (typeof Router === 'undefined' || !Router.add) { setTimeout(register, 100); return; }
        Router.add('/admin/lead-sync', PageAdminLeadSync, { auth: true, admin: true });
    }
    register();

    console.log('[Admin-Lead-Sync] v1.2 geladen');
})();
