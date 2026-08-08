<?php
/**
 * glulando — Standalone Zugangs-Seite v2.4
 * Keine SPA, kein 500-Script-Overhead. Laedt in Millisekunden.
 *
 * v2.4 08.08.2026: + Rechts-Footer (Impressum / Datenschutz / AGB /
 *   Widerruf) ueber LegalLinksHelper. Diese Seite ist die Login-Seite
 *   JEDER Community — Diensteanbieter ist also der jeweilige Admin, nicht
 *   die Plattform (§ 5 DDG). Die Links zeigen auf die relativen /legal/…-
 *   Routen, die LegalPageController nach $GLOBALS['webapp_id'] aufloest;
 *   verlinkt wird nur, was der Betreiber tatsaechlich veroeffentlicht hat.
 *   Der Consent-Satz ueber dem Button verlinkte bisher hart /legal/agb —
 *   auf einer Community ohne eigene AGB lief das in einen 404. Jetzt wird
 *   dort nur noch Text ohne Link ausgegeben.
 *   Kein Cookie-Banner noetig: hier laufen ausschliesslich technisch
 *   notwendige Cookies (Cloudflare Bot-Schutz, Session), die nach
 *   § 25 Abs. 2 TDDDG einwilligungsfrei sind.
 *
 * v2.3 07.08.2026: + Link "Mit Passwort anmelden" (-> /login?pw=1).
 *   Seit auth-magic-link-patch.js v1.1 leitet /login auf diese Seite um,
 *   damit der Abmelden-Button nicht wieder im Passwort-Formular landet.
 *   Ohne diesen Link kaeme niemand mehr an den klassischen Login — weder
 *   Admins noch Member, die sich ein Passwort gesetzt haben.
 *
 * v2.2 07.08.2026: FIX "Sicherheitspruefung fehlgeschlagen". TURNSTILE_SECRET_KEY
 *   ist in der .env gesetzt, also verlangt MagicLinkController einen gueltigen
 *   Turnstile-Token — diese Seite hat aber nie ein Widget gerendert, es kam
 *   folglich NIE ein Token an -> jeder Absendeversuch endete in 403.
 *   Jetzt wird das Widget explizit gerendert (render=explicit + onload), der
 *   Token beim Absenden mitgeschickt und nach jedem Fehlversuch zurueckgesetzt
 *   (Turnstile-Tokens sind einmalig). Ohne konfigurierten Site-Key bleibt die
 *   Seite unveraendert — dann prueft auch das Backend nicht.
 *
 * v2.1 07.08.2026: + Einladungs-Hinweis. Kommt der Besucher ueber den
 *   Empfehlungslink eines Mitglieds (?ref_code=…), steht das jetzt sichtbar
 *   ueber dem Feld. Ohne diesen Anker wirkt ein nacktes E-Mail-Feld nach dem
 *   Klick auf eine persoenliche Empfehlung wie ein Abbruch der Reise.
 *
 * v2.0 07.08.2026: MAGIC LINK. Die Seite kann jetzt drei Dinge:
 *   1. ?token=…  -> Token einloesen (Erstbestaetigung ODER passwortloser
 *      Login). Beides ueber /api/v1/auth/magic/verify — der Endpoint
 *      erkennt selbst, ob ein magic_links- oder ein Double-Opt-in-Token
 *      vorliegt, und delegiert im zweiten Fall an den bisherigen Pfad.
 *      Die alten Bestaetigungslinks funktionieren damit unveraendert.
 *   2. ohne Token -> ein Feld (E-Mail), Button "Zugang schicken". Keine
 *      Checkboxen: AGB/Datenschutz + KI-Hinweis stehen als Inline-Satz
 *      ueber dem Button, der Nachweis wird serverseitig protokolliert.
 *   3. Code-Eingabe (6 Stellen) als Alternative zum Klick — noetig, weil
 *      Gmail/Instagram Links im eigenen Webview oeffnen und die Session
 *      dort statt im Standardbrowser landet.
 *   Ausserdem: "10 Willkommens-Credits" entfernt (Credits sind retired,
 *   der Text war schlicht falsch).
 *
 * v1.1 12.06.2026: + redirect_to-Auswertung (Plugin-Kurs -> Player).
 *       Nur In-App-Pfade (mit "/" Prefix, ohne "//") -> kein Open-Redirect.
 * v1.0: Initial.
 */

// Branding aus aktuellem Tenant
$brandColor = '#6366f1';
$brandName = 'Community';
$logoUrl = '';
$wid = (int)($GLOBALS['webapp_id'] ?? 0);
try {
    $db = \Glulando\Core\Database::getInstance();
    if ($wid) {
        $b = $db->queryOne("SELECT name, logo_url, primary_color FROM webapps WHERE id = ?", [$wid]);
        if ($b) {
            $brandName = $b->name ?: $brandName;
            $logoUrl = $b->logo_url ?: '';
            $brandColor = $b->primary_color ?: $brandColor;
        }
    }
} catch (\Throwable $e) {}

// v2.4: Pflichtlinks des jeweiligen Community-Betreibers (aus legal_pages).
$legalHtml = '';
$urlAgb = '';
$urlDs  = '';
try {
    $legalHtml = \Glulando\Helpers\LegalLinksHelper::html($wid);
    $urlAgb    = \Glulando\Helpers\LegalLinksHelper::url($wid, 'agb');
    $urlDs     = \Glulando\Helpers\LegalLinksHelper::url($wid, 'datenschutz');
} catch (\Throwable $e) {}

// v2.2: Turnstile nur einbinden, wenn wirklich konfiguriert. isEnabled()
// haengt am SECRET (Backend prueft dann), siteKey() am oeffentlichen Key.
$turnstileKey = '';
try {
    if (\Glulando\Services\TurnstileVerifier::isEnabled()) {
        $turnstileKey = \Glulando\Services\TurnstileVerifier::siteKey();
    }
} catch (\Throwable $e) {}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Zugang — <?= htmlspecialchars($brandName) ?></title>
<link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
<?php if ($turnstileKey): ?>
<script>
/* Stub MUSS vor dem async geladenen Cloudflare-Script stehen: sonst kann der
   onload-Callback feuern, bevor das Hauptscript im Body glTsInit definiert
   hat — das Widget wuerde dann nie gerendert. */
window.glTsInit = function(){ window.__glTsReady = 1; if (window.__glTsMount) window.__glTsMount(); };
</script>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&amp;onload=glTsInit" async defer></script>
<?php endif; ?>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px;color:#1e293b}
.card{max-width:440px;width:100%;background:#fff;border-radius:20px;box-shadow:0 25px 60px rgba(0,0,0,.3);overflow:hidden;animation:slide .4s cubic-bezier(.16,1,.3,1)}
@keyframes slide{from{transform:translateY(20px);opacity:0}to{transform:none;opacity:1}}
.hdr{background:linear-gradient(135deg,<?= $brandColor ?>,<?= $brandColor ?>cc);padding:28px 24px;text-align:center;color:#fff}
.hdr-logo{width:56px;height:56px;border-radius:14px;object-fit:cover;margin:0 auto 12px;display:block;border:2px solid rgba(255,255,255,.3)}
.hdr-ico{font-size:44px;margin-bottom:10px;line-height:1}
.hdr h1{font-size:21px;font-weight:700;margin:0}
.body{padding:28px 24px;text-align:center}
.spinner{width:42px;height:42px;border:3px solid #e2e8f0;border-top-color:<?= $brandColor ?>;border-radius:50%;animation:spin .8s linear infinite;margin:0 auto 16px}
@keyframes spin{to{transform:rotate(360deg)}}
.body p{color:#64748b;font-size:14px;line-height:1.6;margin-bottom:12px}
.body h2{font-size:19px;margin-bottom:8px;color:#1e293b}
.field{width:100%;padding:15px 16px;font-size:16px;border:1.5px solid #e2e8f0;border-radius:12px;outline:none;transition:border-color .2s;-webkit-appearance:none}
.field:focus{border-color:<?= $brandColor ?>}
.field.code{text-align:center;font-family:monospace;font-size:26px;letter-spacing:8px;font-weight:700}
.hint{font-size:12px;line-height:1.5;color:#94a3b8;margin:14px 0 0}
.hint a{color:#64748b}
.invite{background:#f5f3ff;border:1.5px solid #ddd6fe;border-radius:12px;padding:12px 14px;font-size:13px;color:#5b21b6;margin-bottom:16px;line-height:1.5}
.ok{background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:12px;padding:14px;font-size:13px;color:#166534;margin-top:16px;text-align:left}
.coursebox{background:#eef2ff;border:1.5px solid #c7d2fe;border-radius:12px;padding:14px;font-size:13px;color:#3730a3;margin-top:16px}
.err{background:#fef2f2;border:1.5px solid #fecaca;border-radius:12px;padding:14px;font-size:13px;color:#991b1b;margin:16px 0;text-align:left}
.btn{display:block;width:100%;background:<?= $brandColor ?>;color:#fff;border:none;border-radius:12px;padding:15px 24px;font-size:16px;font-weight:600;cursor:pointer;margin-top:14px;text-decoration:none;transition:transform .15s,opacity .15s}
.btn:active{transform:scale(.98)}
.btn:disabled{opacity:.55;cursor:not-allowed}
.link{display:inline-block;margin-top:16px;color:<?= $brandColor ?>;font-size:13px;text-decoration:none;cursor:pointer;background:none;border:none;font-family:inherit}
.ftr{text-align:center;padding:16px 24px 18px;font-size:12px;color:#94a3b8;border-top:1px solid #f1f5f9;line-height:1.5}
.ftr-legal{display:block;margin-top:8px}
.ftr-legal a{display:inline-block;color:#94a3b8;text-decoration:none;padding:4px 2px}
.ftr-legal a:hover{color:#64748b;text-decoration:underline}
.ts{margin-top:14px;display:flex;justify-content:center;min-height:0}
.hp{position:absolute;left:-9999px;width:1px;height:1px;opacity:0}
</style>
</head>
<body>
<div class="card">
  <div class="hdr" id="hdr">
    <?php if ($logoUrl): ?>
      <img class="hdr-logo" src="<?= htmlspecialchars($logoUrl) ?>" alt="">
    <?php else: ?>
      <div class="hdr-ico">&#9993;&#65039;</div>
    <?php endif; ?>
    <h1 id="hdr-title">Dein Zugang</h1>
  </div>
  <div class="body" id="body">
    <div class="spinner"></div>
    <p>Einen Moment&hellip;</p>
  </div>
  <div class="ftr">
    &#128274; <?= htmlspecialchars($brandName) ?>
    <?php if ($legalHtml): ?><span class="ftr-legal"><?= $legalHtml ?></span><?php endif; ?>
  </div>
</div>

<script>
(function(){
  var BRAND = <?= json_encode($brandName, JSON_UNESCAPED_UNICODE) ?>;
  var TS_KEY = <?= json_encode($turnstileKey) ?>;
  var L_AGB = <?= json_encode($urlAgb) ?>;
  var L_DS = <?= json_encode($urlDs) ?>;
  var tsToken = '';
  var tsWidget = null;
  var p = new URLSearchParams(location.search);
  var token = p.get('token') || '';
  var email = p.get('email') || '';
  var body = document.getElementById('body');
  var hdr = document.getElementById('hdr');

  function esc(s){ var d=document.createElement('div'); d.textContent = s||''; return d.innerHTML; }

  // Backend liefert Umlaute als HTML-Entities (&#xFC;). Sauber dekodieren
  // statt strippen — sonst wird aus "ungueltig" ein "ungltig".
  // textarea.innerHTML fuehrt nichts aus; Ausgabe geht danach durch esc().
  function dec(s){ var d=document.createElement('textarea'); d.innerHTML = s||''; return d.value; }

  // Nur verlinken, wenn der Betreiber das Dokument veroeffentlicht hat —
  // sonst liefe der Klick in einen 404 (LegalPageController).
  function legalRef(url, label){
    return url ? '<a href="' + esc(url) + '" target="_blank" rel="noopener">' + label + '</a>' : label;
  }

  // ─── Turnstile (nur wenn konfiguriert) ───
  // Explizites Rendern, weil das Formular per JS nachgebaut wird und das
  // Auto-Rendering von Cloudflare dann nichts mehr findet.
  function mountTurnstile(){
    if (!TS_KEY) return;
    var el = document.getElementById('ts');
    if (!el || !window.turnstile || el.getAttribute('data-mounted')) return;
    el.setAttribute('data-mounted', '1');
    try {
      tsWidget = window.turnstile.render(el, {
        sitekey: TS_KEY,
        callback: function(t){ tsToken = t || ''; },
        'expired-callback': function(){ tsToken = ''; },
        'error-callback': function(){ tsToken = ''; }
      });
    } catch (e) { /* Widget optional — Backend entscheidet */ }
  }

  function resetTurnstile(){
    tsToken = '';
    if (tsWidget !== null && window.turnstile) {
      try { window.turnstile.reset(tsWidget); } catch (e) {}
    }
  }

  // Der Stub im <head> hat glTsInit bereits definiert. Hier nur die
  // Mount-Funktion nachreichen — und sofort mounten, falls Cloudflare
  // schon fertig geladen war.
  window.__glTsMount = mountTurnstile;
  if (window.__glTsReady) mountTurnstile();

  function setHdr(icon, title){
    hdr.innerHTML = '<div class="hdr-ico">'+icon+'</div><h1>'+esc(title)+'</h1>';
  }

  // Nur sichere In-App-Pfade erlauben (kein Open-Redirect).
  function safeTarget(t){
    if (!t || typeof t !== 'string') return '/dashboard';
    if (t.charAt(0) !== '/' || t.charAt(1) === '/') return '/dashboard';
    if (t.indexOf('\\') !== -1) return '/dashboard';
    return t;
  }

  function saveSession(d){
    try { if (d.access_token) localStorage.setItem('gl_token', d.access_token); } catch(e){}
    try { if (d.refresh_token) localStorage.setItem('gl_refresh', d.refresh_token); } catch(e){}
    try { localStorage.setItem('gl_reg_gate_done', '1'); } catch(e){}
  }

  function post(url, payload){
    return fetch(url, {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      credentials: 'include',
      body: JSON.stringify(payload)
    }).then(function(r){
      return r.json().then(function(d){ return {ok:r.ok, status:r.status, data:d}; });
    });
  }

  // ─── 1. Token vorhanden -> direkt einloesen ───
  if (token && token.length >= 32) {
    redeem({token: token});
    return;
  }

  // ─── 2. Kein Token -> Zugang anfordern ───
  showRequestForm();

  function redeem(payload){
    post('/api/v1/auth/magic/verify', payload)
    .then(function(res){
      var d = (res.data && res.data.data) || {};
      if (res.ok && (d.access_token || d.verified)) {
        saveSession(d);
        var target = safeTarget(d.redirect_to);
        var toCourse = target.indexOf('/courses/') === 0;

        setHdr('&#127881;', 'Du bist drin!');
        var inner = '<h2>Willkommen bei ' + esc(BRAND) + '!</h2>';
        if (toCourse) {
          inner += '<p>Dein Kurs wird gestartet&hellip;</p>' +
            '<div class="coursebox">&#127909; Dein Video-Kurs ist freigeschaltet &mdash; der Player &ouml;ffnet sich gleich.</div>';
        } else {
          inner += '<p>Du wirst weitergeleitet&hellip;</p><div class="spinner"></div>';
        }
        body.innerHTML = inner;
        setTimeout(function(){ location.href = target; }, 1200);
      } else {
        var msg = (res.data && res.data.message)
          ? dec(res.data.message)
          : 'Dieser Link ist ung\u00FCltig oder abgelaufen.';
        showRequestForm(msg);
      }
    })
    .catch(function(){ showRequestForm('Netzwerkfehler. Bitte versuche es erneut.'); });
  }

  function showRequestForm(errMsg){
    var invited = !!(p.get('ref_code') || p.get('ref'));
    setHdr(invited ? '&#127881;' : '&#128273;', invited ? 'Du bist eingeladen' : 'Dein Zugang');
    var html = '';
    if (errMsg) html += '<div class="err">' + esc(errMsg) + '</div>';
    if (invited && !errMsg) {
      html += '<div class="invite">&#128231; <strong>Ein Mitglied hat dich eingeladen.</strong><br>' +
              'Trag nur deine E-Mail ein &mdash; mehr brauchst du nicht.</div>';
    }
    html +=
      '<p>Gib deine E-Mail-Adresse ein &mdash; wir schicken dir einen Link. Kein Passwort n&ouml;tig.</p>' +
      '<input class="field" type="email" id="em" inputmode="email" autocomplete="email" ' +
        'autocapitalize="off" spellcheck="false" placeholder="deine@email.de" value="' + esc(email) + '">' +
      '<input class="hp" type="text" id="hp" tabindex="-1" autocomplete="off" aria-hidden="true">' +
      (TS_KEY ? '<div class="ts" id="ts"></div>' : '') +
      '<button class="btn" id="go">Zugang schicken</button>' +
      '<p class="hint">In dieser Community sind KI-Experten aktiv; KI-Beitr&auml;ge sind mit &#129302; gekennzeichnet. ' +
      'Mit dem Fortfahren akzeptierst du ' + legalRef(L_AGB, 'AGB') + ' und ' +
      legalRef(L_DS, 'Datenschutz') + '.</p>' +
      '<button class="link" id="hascode">Ich habe schon einen Code</button>' +
      '<div style="margin-top:10px"><a class="link" href="/login?pw=1" ' +
        'style="font-size:12px;opacity:.75">Mit Passwort anmelden</a></div>';
    body.innerHTML = html;

    mountTurnstile();

    var inp = document.getElementById('em');
    var btn = document.getElementById('go');
    document.getElementById('hascode').addEventListener('click', function(){ showCodeForm(inp.value); });
    inp.addEventListener('keydown', function(e){ if (e.key === 'Enter') btn.click(); });
    if (!email) setTimeout(function(){ try{ inp.focus(); }catch(e){} }, 250);

    btn.addEventListener('click', function(){
      var v = (inp.value || '').trim();
      if (v.indexOf('@') < 1 || v.indexOf('.') < 0) {
        inp.style.borderColor = '#ef4444';
        inp.focus();
        return;
      }
      // Turnstile laeuft noch (Managed Mode braucht meist unter 1 Sekunde).
      // Ohne Token wuerde das Backend mit 403 antworten.
      if (TS_KEY && !tsToken) {
        btn.disabled = true;
        btn.textContent = 'Sicherheitspr\u00FCfung l\u00E4uft\u2026';
        var tries = 0;
        var wait = setInterval(function(){
          tries++;
          if (tsToken) { clearInterval(wait); btn.disabled = false; btn.textContent = 'Zugang schicken'; btn.click(); }
          else if (tries > 20) { clearInterval(wait); btn.disabled = false; btn.textContent = 'Erneut versuchen'; }
        }, 400);
        return;
      }

      btn.disabled = true;
      btn.textContent = 'Wird gesendet\u2026';

      var payload = {email: v, _hp: document.getElementById('hp').value};
      if (tsToken) payload.turnstile_token = tsToken;
      ['utm_source','utm_medium','utm_campaign','ref_code'].forEach(function(k){
        var val = p.get(k) || (k === 'ref_code' ? p.get('ref') : null);
        if (val) payload[k] = val;
      });

      post('/api/v1/auth/magic', payload)
      .then(function(res){
        if (res.ok) { showSent(v); return; }
        var d = res.data || {};
        if (d.errors && d.errors.paid_community && d.errors.buy_url) {
          showPaid(d.message, d.errors.buy_url);
          return;
        }
        resetTurnstile();
        btn.disabled = false;
        btn.textContent = 'Zugang schicken';
        var box = document.createElement('div');
        box.className = 'err';
        box.textContent = d.message ? dec(d.message) : 'Da ist etwas schiefgelaufen.';
        body.insertBefore(box, body.firstChild);
      })
      .catch(function(){
        resetTurnstile();
        btn.disabled = false;
        btn.textContent = 'Erneut versuchen';
      });
    });
  }

  function showSent(mail){
    setHdr('&#128231;', 'Schau in dein Postfach');
    body.innerHTML =
      '<h2>Link unterwegs</h2>' +
      '<p>Wir haben dir eine E-Mail an <strong>' + esc(mail) + '</strong> geschickt. ' +
      'Klicke auf den Button darin &mdash; das war\'s.</p>' +
      '<div class="ok">&#128161; Nichts angekommen? Schau im <strong>Spam-Ordner</strong> nach. ' +
      'Der Link ist 30 Minuten g&uuml;ltig.</div>' +
      '<button class="btn" id="entercode">Code aus der E-Mail eingeben</button>' +
      '<button class="link" id="again">Andere E-Mail verwenden</button>';
    document.getElementById('entercode').addEventListener('click', function(){ showCodeForm(mail); });
    document.getElementById('again').addEventListener('click', function(){ email = ''; showRequestForm(); });
  }

  function showCodeForm(mail){
    setHdr('&#128290;', 'Code eingeben');
    body.innerHTML =
      '<p>Gib den 6-stelligen Code aus der E-Mail ein.</p>' +
      '<input class="field" type="email" id="cem" inputmode="email" autocomplete="email" ' +
        'autocapitalize="off" spellcheck="false" placeholder="deine@email.de" value="' + esc(mail || '') + '">' +
      '<input class="field code" type="text" id="cd" inputmode="numeric" pattern="[0-9]*" ' +
        'maxlength="6" autocomplete="one-time-code" placeholder="000000" style="margin-top:10px">' +
      '<button class="btn" id="cgo">Einloggen</button>' +
      '<button class="link" id="back">Zur&uuml;ck</button>';

    var cem = document.getElementById('cem');
    var cd = document.getElementById('cd');
    var cgo = document.getElementById('cgo');

    cd.addEventListener('input', function(){
      cd.value = cd.value.replace(/\D/g, '').slice(0, 6);
      if (cd.value.length === 6) cgo.click();
    });
    cd.addEventListener('keydown', function(e){ if (e.key === 'Enter') cgo.click(); });
    setTimeout(function(){ try{ (mail ? cd : cem).focus(); }catch(e){} }, 250);

    document.getElementById('back').addEventListener('click', function(){ showRequestForm(); });

    cgo.addEventListener('click', function(){
      var code = (cd.value || '').trim();
      var m = (cem.value || '').trim();
      if (code.length !== 6 || m.indexOf('@') < 1) {
        (code.length !== 6 ? cd : cem).style.borderColor = '#ef4444';
        return;
      }
      cgo.disabled = true;
      cgo.textContent = 'Pr\u00FCfe\u2026';
      post('/api/v1/auth/magic/verify', {code: code, email: m})
      .then(function(res){
        var d = (res.data && res.data.data) || {};
        if (res.ok && d.access_token) {
          saveSession(d);
          setHdr('&#127881;', 'Du bist drin!');
          body.innerHTML = '<h2>Willkommen!</h2><p>Du wirst weitergeleitet&hellip;</p><div class="spinner"></div>';
          setTimeout(function(){ location.href = safeTarget(d.redirect_to); }, 1000);
        } else {
          cgo.disabled = false;
          cgo.textContent = 'Einloggen';
          cd.value = '';
          cd.style.borderColor = '#ef4444';
          var box = document.createElement('div');
          box.className = 'err';
          box.textContent = (res.data && res.data.message)
            ? dec(res.data.message)
            : 'Code stimmt nicht.';
          body.insertBefore(box, body.firstChild);
        }
      })
      .catch(function(){
        cgo.disabled = false;
        cgo.textContent = 'Erneut versuchen';
      });
    });
  }

  function showPaid(msg, buyUrl){
    setHdr('&#128274;', 'Kostenpflichtige Community');
    body.innerHTML =
      '<p>' + esc(dec(msg)) + '</p>' +
      '<a class="btn" href="' + esc(buyUrl) + '">Jetzt Zugang sichern</a>' +
      '<button class="link" id="again2">Zur&uuml;ck</button>';
    document.getElementById('again2').addEventListener('click', function(){ showRequestForm(); });
  }
})();
</script>
</body>
</html>
