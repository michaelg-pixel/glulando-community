/**
 * glulando — Magic-Link Auth Patch v1.3
 * 18.08.2026
 *
 * v1.3 18.08.2026: MutationObserver ENTFERNT. boot() beobachtete
 *   document.body mit { childList: true, subtree: true } — bei jedem
 *   DOM-Update der SPA feuerte der Callback, und der Callback selbst
 *   ruft injectLoginOption() auf, das wiederum ins DOM schreibt. Auf
 *   /register und /login lief das bei JEDEM Besucher mit; bei einer
 *   nachladenden Seite reicht das fuer eine spuerbare CPU-Last bis hin
 *   zum Einfrieren auf schwachen Mobilgeraeten. Genau das Muster, das
 *   in diesem Projekt bereits einmal zum Freeze gefuehrt hat.
 *   Ersetzt durch: setInterval alle 400 ms, Guard-Flag gegen
 *   Ueberlappung, Selbstabschaltung sobald der Button gesetzt ist bzw.
 *   nach 20 s. Gleiche Wirkung (SPA rendert die Auth-Seite nach), aber
 *   feste, kalkulierbare Last statt DOM-getriebener Kaskade.
 *   Verhalten nach aussen unveraendert.
 *
 * v1.2.1 Bug-Check vor Deploy:
 *   - "/ratgeberXYZ" wurde als Ratgeber-Seite gewertet (indexOf-Prefix ohne
 *     Slash). Jetzt exakter Abgleich auf "/ratgeber" bzw. "/ratgeber/".
 *   - Subdomains (community./app./tenant.glulando.de) sind die App selbst,
 *     keine Traffic-Quelle -> werden verworfen. Nur die nackte glulando.de
 *     ist die Marketing-/SEO-Domain und damit auswertbar.
 *   - Marketing-Seiten ausserhalb des Ratgebers (z.B. /preise) fielen
 *     komplett raus. Sie werden jetzt als source=website erfasst.
 *
 * v1.2: HERKUNFT. Bisher wurden nur utm_*-Parameter weitergereicht, die
 *   bereits in der URL standen. Organischer SEO-Traffic hat aber keine
 *   utm_*-Parameter — ein Besucher, der von einer Ratgeber-Seite oder aus
 *   Google kommt, landete deshalb mit signup_utm_source = NULL in der
 *   Datenbank. Ergebnis: bei 137 Ratgeber-Seiten war nicht feststellbar,
 *   welche davon tatsaechlich Mitglieder bringt.
 *
 *   Jetzt wird beim Sprung /register -> /verify-email die Herkunft aus
 *   document.referrer abgeleitet und als utm_source/medium/campaign
 *   angehaengt. Genau diese drei Felder liest verify-email.php bereits aus
 *   und schickt sie an POST /api/v1/auth/magic; MagicLinkService schreibt
 *   sie unveraendert nach users.signup_utm_*. Es ist also KEINE Aenderung
 *   an der Auth-Seite, am Controller oder am Schema noetig.
 *
 *   Echte utm_*-Parameter aus der URL haben immer Vorrang — eine bezahlte
 *   Kampagne wird nicht vom Referrer ueberschrieben.
 *
 *   Bewusst NICHT gespeichert: kein Cookie, kein localStorage, keine
 *   wiedererkennbare Kennung. Uebergeben wird nur die Herkunftsseite des
 *   laufenden Klicks — damit bleibt der Vorgang einwilligungsfrei
 *   (§ 25 Abs. 2 TDDDG) und der Cookie-Banner unberuehrt.
 *
 * v1.1: /login leitet ebenfalls auf /verify-email. Grund: der Abmelden-
 *   Button in der Community schickt den Member auf /login — also zurueck
 *   ins Passwort-Formular, obwohl er nie ein Passwort gesetzt hat.
 *   Der Passwort-Login bleibt erreichbar ueber /login?pw=1.
 *
 * Additiv, kein Umbau bestehender Dateien:
 *
 *  1. /register  -> Weiterleitung auf /verify-email (Ein-Feld-Zugang,
 *     keine Checkboxen). Query-Parameter (ref, utm_*) werden mitgenommen,
 *     damit Affiliate- und Kampagnen-Tracking nicht abreisst.
 *
 *  2. /login     -> Weiterleitung auf /verify-email, ausser bei ?pw=1.
 *     Auf /login?pw=1 zusaetzlich der Button "Ohne Passwort einloggen".
 *
 * Rueckbau: Zeile aus scripts.json entfernen. Keine Seiteneffekte.
 */
(function () {
  'use strict';

  var TARGET = '/verify-email';
  var KEEP = ['ref', 'ref_code', 'utm_source', 'utm_medium', 'utm_campaign', 'email'];

  // Suchmaschinen -> medium "organic", alles andere -> "referral".
  var SEARCH = /google|bing|duckduckgo|ecosia|yahoo|startpage|qwant|brave|search\./i;

  // v1.3: Poll-Steuerung statt MutationObserver.
  var POLL_MS = 400;
  var POLL_MAX_MS = 20000;

  /**
   * v1.2: Herkunft aus document.referrer.
   * Rueckgabe: {} wenn keine verwertbare Quelle vorliegt (Direktaufruf,
   * interner Sprung innerhalb der App). Lieber nichts schreiben als eine
   * Quelle erfinden, die spaeter falsch ausgewertet wird.
   */
  function attribution() {
    var out = {};
    var r = document.referrer || '';
    if (!r) return out;

    var host = '', pth = '';
    try {
      var u = new URL(r);
      host = (u.hostname || '').replace(/^www\./i, '');
      pth = u.pathname || '/';
    } catch (e) {
      return out;
    }
    if (!host) return out;

    if (/(^|\.)glulando\.de$/i.test(host)) {
      // Nur die nackte glulando.de ist die Marketing-/SEO-Domain. Alle
      // Subdomains (community., app., Tenant-Subdomains) sind die App
      // selbst — ein Sprung von dort ist keine Traffic-Quelle und wuerde
      // die Auswertung nur verwaessern.
      if (host.toLowerCase() !== 'glulando.de') return out;
      var isRat = (pth === '/ratgeber' || pth.indexOf('/ratgeber/') === 0);
      out.utm_source = isRat ? 'ratgeber' : 'website';
      out.utm_medium = isRat ? 'seo' : 'internal';
      out.utm_campaign = pth.slice(0, 100);
      return out;
    }

    out.utm_source = host.slice(0, 100);
    out.utm_medium = SEARCH.test(host) ? 'organic' : 'referral';
    // Pfad nur wenn aussagekraeftig — "/" sagt nichts.
    if (pth && pth !== '/') out.utm_campaign = pth.slice(0, 100);
    return out;
  }

  function carryParams() {
    var src = new URLSearchParams(location.search);
    var out = new URLSearchParams();
    KEEP.forEach(function (k) {
      var v = src.get(k);
      if (v) out.set(k === 'ref' ? 'ref_code' : k, v);
    });

    // Echte Kampagnen-Parameter haben Vorrang; nur wenn keine da sind,
    // wird die Herkunft aus dem Referrer ergaenzt.
    if (!out.get('utm_source')) {
      try {
        var a = attribution();
        Object.keys(a).forEach(function (k) { out.set(k, a[k]); });
      } catch (e) { /* Attribution darf die Anmeldung nie blockieren */ }
    }

    var q = out.toString();
    return TARGET + (q ? '?' + q : '');
  }

  function path() {
    return (location.pathname || '').replace(/\/+$/, '') || '/';
  }

  // ─── 1. /register und /login umleiten ───
  function wantsPassword() {
    var q = new URLSearchParams(location.search);
    return q.get('pw') === '1';
  }

  function maybeRedirect() {
    var p = path();

    // app.glulando.de ist die Admin-Oberflaeche (Signup + Login fuer
    // Community-Kaeufer) — dort bleibt alles unveraendert.
    if (location.hostname === 'app.glulando.de') return false;

    if (p === '/register' || p === '/signup') {
      location.replace(carryParams());
      return true;
    }

    // v1.1: /login -> Zugangsseite, ausser der Passwort-Weg ist explizit
    // angefragt (?pw=1). Ohne das landet jeder Abmelde-Vorgang wieder im
    // Passwort-Formular.
    if (p === '/login' && !wantsPassword()) {
      location.replace(carryParams());
      return true;
    }

    return false;
  }

  if (maybeRedirect()) return;

  // ─── 2. /login um passwortlose Option ergaenzen ───
  var injected = false;

  function injectLoginOption() {
    if (injected) return;
    // Nur auf dem bewusst angesteuerten Passwort-Login (/login?pw=1) —
    // ohne ?pw=1 wurde oben bereits umgeleitet.
    if (path() !== '/login') return;

    // Anker: das Passwort-Feld. Ohne Formular kein Sinn.
    var pw = document.querySelector('input[type="password"]');
    if (!pw) return;

    var form = pw.closest('form') || pw.parentElement;
    if (!form || document.getElementById('gl-magic-cta')) return;

    var wrap = document.createElement('div');
    wrap.id = 'gl-magic-cta';
    wrap.style.cssText = 'margin-top:18px;text-align:center;';

    var sep = document.createElement('div');
    sep.textContent = 'oder';
    sep.style.cssText = 'font-size:12px;color:#94a3b8;margin-bottom:12px;';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.textContent = 'Ohne Passwort einloggen';
    btn.style.cssText = [
      'display:block', 'width:100%', 'padding:14px 20px', 'font-size:15px',
      'font-weight:600', 'cursor:pointer', 'border-radius:12px',
      'border:1.5px solid #cbd5e1', 'background:#fff', 'color:#334155',
      'font-family:inherit', '-webkit-appearance:none'
    ].join(';');

    btn.addEventListener('click', function () {
      var mail = '';
      var em = document.querySelector('input[type="email"]')
            || document.querySelector('input[name="email"]');
      if (em && em.value && em.value.indexOf('@') > 0) mail = em.value.trim();
      var url = TARGET + (mail ? '?email=' + encodeURIComponent(mail) : '');
      location.href = url;
    });

    wrap.appendChild(sep);
    wrap.appendChild(btn);
    form.appendChild(wrap);
    injected = true;
  }

  // ─── 3. SPA-Nachlauf: fester Takt statt DOM-Beobachtung (v1.3) ───
  //
  // Die SPA rendert die Auth-Seite erst nach dem Skript-Start, deshalb
  // muss nachgefasst werden. Ein Intervall kostet 50 Pruefungen in 20 s
  // und haelt an, sobald der Button steht — ein subtree-Observer dagegen
  // feuert bei jeder DOM-Aenderung der gesamten App.
  var pollTimer = null;
  var pollBusy = false;

  function stopPoll() {
    if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
  }

  function startPoll() {
    stopPoll();
    var started = Date.now();
    pollTimer = setInterval(function () {
      // Guard: eine laufende Pruefung nie ueberholen.
      if (pollBusy) return;
      pollBusy = true;
      try {
        if (maybeRedirect()) { stopPoll(); return; }
        injectLoginOption();
        if (injected || (Date.now() - started) > POLL_MAX_MS) stopPoll();
      } catch (e) {
        // Ein Fehler darf nicht dauerhaft weiterticken.
        stopPoll();
      } finally {
        pollBusy = false;
      }
    }, POLL_MS);
  }

  function boot() {
    injectLoginOption();
    if (!injected) startPoll();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

  // SPA-Navigation (History-API) abfangen
  ['pushState', 'replaceState'].forEach(function (m) {
    var orig = history[m];
    if (typeof orig !== 'function') return;
    history[m] = function () {
      var r = orig.apply(this, arguments);
      setTimeout(function () {
        injected = false;
        if (!maybeRedirect()) { injectLoginOption(); if (!injected) startPoll(); }
      }, 60);
      return r;
    };
  });
  window.addEventListener('popstate', function () {
    setTimeout(function () {
      injected = false;
      if (!maybeRedirect()) { injectLoginOption(); if (!injected) startPoll(); }
    }, 60);
  });
})();
