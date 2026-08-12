/**
 * glulando.de — Webinar-Embed v1.4
 * Einbettbares Anmeldeformular fuer eigene Landeseiten.
 *
 * v1.4 (12.08.2026): SPLITTEST ohne zweite Landeseite. Bisher kam die
 *   Variante ausschliesslich aus data-variant im HTML — ein echter A/B-Test
 *   haette also zwei Seitenkopien erzwungen (doppelte Pflege, Duplicate
 *   Content, und jede Aenderung muss doppelt gemacht werden). Jetzt liest
 *   das Embed die Variante zusaetzlich aus der URL (?v=A / ?variant=B).
 *   Damit reicht EINE Seite: in Meta bekommt jede Anzeigengruppe denselben
 *   Link mit anderem ?v=-Wert. Die Variante wird in sessionStorage gemerkt,
 *   damit sie einen Reload oder internen Klick ueberlebt — sonst kippen
 *   Anmeldungen in die "(ohne)"-Zeile der Auswertung und der Test ist wertlos.
 *   Werte werden hart normalisiert (A–Z, 0–9, max. 8 Zeichen), damit ueber
 *   den Query-String nichts Fremdes in die Statistik geschrieben wird.
 *
 * v1.3 (11.08.2026): FIX veraltete Termine ("naechster Start um 10:00 Uhr",
 *   obwohl JIT auf 5 Minuten steht). Die Config-Antwort mit der Slot-Liste
 *   wurde per GET ohne Cache-Header geholt — Cloudflare, Browser-Cache und
 *   Proxies durften sie damit beliebig lange aufbewahren. Slots sind aber
 *   sekundengenau zeitabhaengig: eine gecachte Antwort zeigt Termine, die
 *   laengst vorbei sind, und der Teilnehmer landet im Raum auf dem
 *   Countdown zum naechsten Tag. Jetzt: Cache-Buster (?_=timestamp) plus
 *   cache:'no-store' — die Antwort ist damit auf keiner Ebene cachebar.
 *
 * v1.2 (10.08.2026): FIX Datenschutz-Link. Der Link in der Pflicht-Checkbox
 *   war relativ (/legal/datenschutz). Da das Formular per Embed auf fremden
 *   Domains und auf Tenant-Subdomains (z.B. lars-fitness.glulando.de) laeuft,
 *   loeste der Browser ihn gegen den falschen Host auf -> 404. Jetzt absolut
 *   auf https://glulando.de/legal/datenschutz. Rechtlich zwingend: die
 *   Einwilligung ist ohne erreichbare Datenschutzerklaerung nicht wirksam.
 *
 * v1.1 (06.08.2026): TRANSPARENZ (DSGVO Art. 13). Die Anmeldung legt seit
 *   WebinarEmbedController v1.3 automatisch einen Community-Zugang an
 *   (WsfLeadOnboardService) — das stand bisher nirgends im Formular. Ein
 *   Konto, das jemand nicht bewusst angelegt hat, ist weder zulaessig noch
 *   fair. Die Datenschutz-Checkbox benennt das jetzt ausdruecklich, und der
 *   Fusszeilen-Hinweis nennt Passwortfreiheit + Abmeldemoeglichkeit.
 *
 * Einbinden:
 *   <div id="gl-webinar" data-webinar="slug" data-variant="A" data-mode="both"></div>
 *   <script src="https://community.glulando.de/assets/js/webinar-embed.js" defer></script>
 *
 * data-Attribute:
 *   data-webinar  (Pflicht) Webinar-Slug
 *   data-variant  (optional) Splittest-Variante, z.B. "A" / "B" — Fallback,
 *                 wenn in der URL kein ?v= steht
 *   data-mode     (optional) "both" | "email" | "whatsapp" (default: vom Server)
 *   data-api      (optional) API-Basis-Host (default: community.glulando.de)
 *
 * Splittest-Nutzung:
 *   https://deine-seite.de/workshop?v=A   → Variante A
 *   https://deine-seite.de/workshop?v=B   → Variante B
 *
 * Glulando-Look: hell, Gruen-CTA (#10b981), dezent. Prefix gl-we- (kollisionsfrei).
 */
(function () {
  'use strict';

  var mount = document.getElementById('gl-webinar');
  if (!mount) return;

  // v1.2: Zentrale Konstante — Datenschutzerklaerung liegt immer auf der
  // Hauptdomain, nie auf der Embed-/Tenant-Domain.
  var PRIVACY_URL = 'https://glulando.de/legal/datenschutz';

  var slug    = mount.getAttribute('data-webinar') || '';
  var variant = resolveVariant(mount.getAttribute('data-variant') || '');
  var modeOverride = mount.getAttribute('data-mode') || '';
  var apiHost = mount.getAttribute('data-api') || 'community.glulando.de';
  var API = 'https://' + apiHost + '/api/v1/webinar-embed/' + encodeURIComponent(slug);

  if (!slug) { mount.innerHTML = '<p style="color:#b91c1c">Webinar-Slug fehlt (data-webinar).</p>'; return; }

  injectStyles();
  mount.innerHTML = '<div class="gl-we-box"><div class="gl-we-load">Lädt …</div></div>';

  // v1.3: Cache-Buster + no-store. Die Slot-Liste ist zeitabhaengig und darf
  // weder im Browser noch am Cloudflare-Edge zwischengespeichert werden.
  fetch(API + '?_=' + Date.now(), { cache: 'no-store' })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (!res || !res.success) { return fail('Webinar nicht gefunden.'); }
      render(res.data);
    })
    .catch(function () { fail('Verbindung fehlgeschlagen.'); });

  /**
   * v1.4: Variante bestimmen. Reihenfolge bewusst so:
   *   1. URL (?v= / ?variant=) — die Ads-Quelle gewinnt immer, sonst koennte
   *      ein alter sessionStorage-Wert einen frischen Klick verfaelschen.
   *   2. sessionStorage — haelt die Variante ueber Reload/interne Klicks.
   *   3. data-variant — statischer Fallback aus dem HTML.
   */
  function resolveVariant(fallback) {
    var key = 'gl-we-v-' + slug;
    var v = '';
    try {
      var q = new URLSearchParams(window.location.search);
      v = cleanVariant(q.get('v') || q.get('variant') || '');
    } catch (e) {}
    if (!v) { try { v = cleanVariant(sessionStorage.getItem(key) || ''); } catch (e) {} }
    if (!v) { v = cleanVariant(fallback); }
    if (v) { try { sessionStorage.setItem(key, v); } catch (e) {} }
    return v;
  }

  // Nur A–Z / 0–9 / - / _, max. 8 Zeichen. Der Query-String ist Nutzereingabe
  // und darf die Splittest-Statistik nicht mit Freitext zumuellen.
  function cleanVariant(s) {
    return String(s == null ? '' : s).toUpperCase().replace(/[^A-Z0-9_-]/g, '').slice(0, 8);
  }

  function fail(msg) {
    mount.innerHTML = '<div class="gl-we-box"><p class="gl-we-err">' + esc(msg) + '</p></div>';
  }

  function render(d) {
    var mode = modeOverride || d.mode || 'both';
    var showEmail = mode === 'both' || mode === 'email';
    var showWa = (mode === 'both' || mode === 'whatsapp') && d.whatsapp_url;

    var slotOpts = (d.slots || []).map(function (s, i) {
      return '<option value="' + i + '" data-date="' + esc(s.date) + '" data-time="' + esc(s.time) + '">' + esc(s.label) + '</option>';
    }).join('');

    var html = '<div class="gl-we-box">';
    html += '<div class="gl-we-head">' + esc(d.title) + '</div>';
    if (d.subtitle) html += '<div class="gl-we-sub">' + esc(d.subtitle) + '</div>';

    html += '<label class="gl-we-lbl">Wähle deinen Termin</label>';
    html += '<select class="gl-we-select" id="gl-we-slot">' + slotOpts + '</select>';

    if (showEmail) {
      html += '<input class="gl-we-inp" id="gl-we-name" type="text" placeholder="Dein Name" autocomplete="name">';
      html += '<input class="gl-we-inp" id="gl-we-email" type="email" placeholder="Deine E-Mail-Adresse" autocomplete="email">';
      // v1.1: Der Community-Zugang wird hier ausdruecklich benannt — er
      // entsteht mit der Anmeldung und darf keine Ueberraschung sein.
      // v1.2: absolute URL, damit der Link auf jeder Einbettungsdomain traegt.
      html += '<label class="gl-we-check"><input type="checkbox" id="gl-we-ds"> <span>Ich stimme der '
            + '<a href="' + PRIVACY_URL + '" target="_blank" rel="noopener">Datenschutzerklärung</a> zu. '
            + 'Mit der Anmeldung wird mein kostenloser Community-Zugang erstellt, über den der Workshop stattfindet. *</span></label>';
      html += '<label class="gl-we-check"><input type="checkbox" id="gl-we-nl"> <span>' + esc(d.newsletter_label || 'Ja, ich möchte zusätzlich den Newsletter erhalten.') + '</span></label>';
      html += '<button class="gl-we-btn" id="gl-we-submit">Jetzt kostenlos anmelden →</button>';
      html += '<div class="gl-we-msg" id="gl-we-msg"></div>';
    }

    if (showEmail && showWa) {
      html += '<div class="gl-we-or"><span>oder</span></div>';
    }

    if (showWa) {
      html += '<button class="gl-we-wa" id="gl-we-wa">📱 Per WhatsApp anmelden</button>';
    }

    html += '<div class="gl-we-foot">🔒 Kostenlos · Kein Passwort nötig · Jederzeit abmeldbar</div>';
    html += '</div>';
    mount.innerHTML = html;

    if (showEmail) {
      document.getElementById('gl-we-submit').addEventListener('click', submit);
    }
    if (showWa) {
      document.getElementById('gl-we-wa').addEventListener('click', function () { waJoin(d.whatsapp_url); });
    }
  }

  function selectedSlot() {
    var sel = document.getElementById('gl-we-slot');
    if (!sel) return { date: '', time: '' };
    var opt = sel.options[sel.selectedIndex];
    return { date: opt ? opt.getAttribute('data-date') : '', time: opt ? opt.getAttribute('data-time') : '' };
  }

  function submit() {
    var btn = document.getElementById('gl-we-submit');
    var msg = document.getElementById('gl-we-msg');
    var name = (document.getElementById('gl-we-name').value || '').trim();
    var email = (document.getElementById('gl-we-email').value || '').trim();
    var ds = document.getElementById('gl-we-ds').checked;
    var nl = document.getElementById('gl-we-nl').checked;
    var slot = selectedSlot();

    msg.className = 'gl-we-msg';
    if (!name) { return showMsg(msg, 'Bitte gib deinen Namen ein.', true); }
    if (!email || email.indexOf('@') < 1) { return showMsg(msg, 'Bitte gib eine gültige E-Mail ein.', true); }
    if (!ds) { return showMsg(msg, 'Bitte stimme dem Datenschutz zu.', true); }

    btn.disabled = true; btn.textContent = 'Wird angemeldet …';

    fetch(API + '/register', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        name: name, email: email, date: slot.date, time: slot.time,
        variant: variant, datenschutz: ds ? 1 : 0, newsletter: nl ? 1 : 0
      })
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (res && res.success && res.data && res.data.room_url) {
        showMsg(msg, 'Anmeldung erfolgreich! Du wirst weitergeleitet …', false);
        setTimeout(function () { window.location.href = res.data.room_url; }, 800);
      } else {
        btn.disabled = false; btn.textContent = 'Jetzt kostenlos anmelden →';
        showMsg(msg, (res && res.message) || 'Etwas ist schiefgelaufen.', true);
      }
    }).catch(function () {
      btn.disabled = false; btn.textContent = 'Jetzt kostenlos anmelden →';
      showMsg(msg, 'Verbindung fehlgeschlagen. Bitte erneut versuchen.', true);
    });
  }

  function waJoin(waUrl) {
    var slot = selectedSlot();
    // Klick tracken (Splittest), dann WhatsApp oeffnen.
    try {
      fetch(API + '/wa-click', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ variant: variant }), keepalive: true
      });
    } catch (e) {}
    var sep = waUrl.indexOf('?') === -1 ? '?' : '&';
    var txt = encodeURIComponent('Ich möchte mich für das Webinar anmelden' + (slot.date ? ' (' + slot.date + ' ' + slot.time + ')' : ''));
    // Wenn der DMChamp-Link schon ?text= enthaelt, nicht doppelt anhaengen.
    var target = waUrl.indexOf('text=') === -1 ? (waUrl + sep + 'text=' + txt) : waUrl;
    window.open(target, '_blank');
  }

  function showMsg(el, text, isErr) {
    el.textContent = text;
    el.className = 'gl-we-msg ' + (isErr ? 'gl-we-msg-err' : 'gl-we-msg-ok');
  }

  function esc(s) {
    var p = document.createElement('span'); p.textContent = s == null ? '' : String(s);
    return p.innerHTML;
  }

  function injectStyles() {
    if (document.getElementById('gl-we-css')) return;
    var css = document.createElement('style');
    css.id = 'gl-we-css';
    css.textContent =
      '.gl-we-box{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;max-width:440px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:24px;box-shadow:0 8px 30px -12px rgba(0,0,0,.15);box-sizing:border-box}' +
      '.gl-we-box *{box-sizing:border-box}' +
      '.gl-we-load{text-align:center;color:#9ca3af;padding:20px}' +
      '.gl-we-err{color:#b91c1c;text-align:center;margin:0}' +
      '.gl-we-head{font-size:19px;font-weight:800;color:#111827;line-height:1.3;margin-bottom:4px}' +
      '.gl-we-sub{font-size:13.5px;color:#6b7280;line-height:1.5;margin-bottom:18px}' +
      '.gl-we-lbl{display:block;font-size:12px;font-weight:700;color:#374151;text-transform:uppercase;letter-spacing:.4px;margin:14px 0 6px}' +
      '.gl-we-select,.gl-we-inp{width:100%;border:1px solid #d1d5db;border-radius:10px;padding:13px 14px;font-size:15px;color:#111827;background:#fff;margin-bottom:10px;outline:none;transition:border-color .15s}' +
      '.gl-we-select:focus,.gl-we-inp:focus{border-color:#10b981;box-shadow:0 0 0 3px rgba(16,185,129,.12)}' +
      '.gl-we-select{appearance:none;background-image:url("data:image/svg+xml;charset=US-ASCII,%3Csvg%20width%3D%2712%27%20height%3D%278%27%20viewBox%3D%270%200%2012%208%27%20xmlns%3D%27http%3A//www.w3.org/2000/svg%27%3E%3Cpath%20d%3D%27M1%201l5%205%205-5%27%20stroke%3D%27%236b7280%27%20stroke-width%3D%272%27%20fill%3D%27none%27%20stroke-linecap%3D%27round%27/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center}' +
      '.gl-we-check{display:flex;align-items:flex-start;gap:9px;font-size:12.5px;color:#4b5563;line-height:1.45;margin:8px 0;cursor:pointer}' +
      '.gl-we-check input{margin-top:2px;flex-shrink:0;width:16px;height:16px;accent-color:#10b981;cursor:pointer}' +
      '.gl-we-check a{color:#10b981;text-decoration:underline}' +
      '.gl-we-btn{width:100%;background:linear-gradient(135deg,#1a8c63,#10b981);color:#fff;border:0;border-radius:12px;padding:15px;font-size:16px;font-weight:800;cursor:pointer;margin-top:12px;box-shadow:0 6px 18px -6px rgba(16,185,129,.55);transition:transform .15s,box-shadow .15s}' +
      '.gl-we-btn:hover{transform:translateY(-1px);box-shadow:0 10px 24px -6px rgba(16,185,129,.65)}' +
      '.gl-we-btn:disabled{opacity:.65;cursor:default;transform:none}' +
      '.gl-we-or{display:flex;align-items:center;text-align:center;color:#9ca3af;font-size:12px;margin:16px 0}' +
      '.gl-we-or::before,.gl-we-or::after{content:"";flex:1;height:1px;background:#e5e7eb}' +
      '.gl-we-or span{padding:0 12px}' +
      '.gl-we-wa{width:100%;background:#25d366;color:#fff;border:0;border-radius:12px;padding:14px;font-size:15px;font-weight:700;cursor:pointer;transition:filter .15s}' +
      '.gl-we-wa:hover{filter:brightness(.95)}' +
      '.gl-we-msg{font-size:13px;margin-top:10px;text-align:center;min-height:0}' +
      '.gl-we-msg-err{color:#b91c1c}' +
      '.gl-we-msg-ok{color:#059669;font-weight:600}' +
      '.gl-we-foot{text-align:center;font-size:11.5px;color:#9ca3af;margin-top:14px}';
    document.head.appendChild(css);
  }
})();
