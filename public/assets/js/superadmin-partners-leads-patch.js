/**
 * superadmin-partners-leads-patch.js v1.0 (13.08.2026)
 *
 * Zweck: Auf /superadmin/partners standen bisher nur Klicks und der
 * total_signups-Counter aus affiliate_preregistrations. Der Counter laeuft
 * auseinander (er wird nur im Signup-Hook erhoeht, nicht bei nachtraeglicher
 * Verankerung). Dieser Patch blendet stattdessen LIVE gezaehlte Werte ein:
 *
 *   Leads      = webinar_registrations mit ds24_aff  (Workshop-Anmeldungen)
 *   Mitglieder = users.referral_digistore_id         (First-Touch, dauerhaft)
 *
 * Quelle: GET /api/v1/superadmin/partner-leads (Ds24ReferralController::leads)
 *
 * Additiv: superadmin-partners.js wird nicht angefasst. Der Patch beobachtet
 * das DOM und reichert nach jedem Render an (Filter, Suche und Resize rendern
 * neu). Faellt der Endpoint aus, bleibt die Seite unveraendert.
 */
(function () {
  'use strict';

  var ROUTE = '/superadmin/partners';
  var MARK = 'plxDone';
  var cache = null;      // { dsid_lower: {leads, confirmed, members} }
  var loading = false;
  var timer = null;
  var observer = null;

  function onRoute() {
    return location.pathname.indexOf(ROUTE) === 0;
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /** Leads-Map holen (einmal pro Seitenaufruf, danach aus dem Cache). */
  function fetchLeads() {
    if (cache || loading) return Promise.resolve(cache);
    if (typeof API === 'undefined' || !API.get) return Promise.resolve(null);
    loading = true;
    return Promise.resolve(API.get('/superadmin/partner-leads'))
      .then(function (data) {
        var map = {};
        var list = (data && data.partners) || [];
        for (var i = 0; i < list.length; i++) {
          var p = list[i];
          if (!p || !p.aff) continue;
          map[String(p.aff).toLowerCase()] = {
            leads: parseInt(p.leads, 10) || 0,
            confirmed: parseInt(p.confirmed, 10) || 0,
            members: parseInt(p.members, 10) || 0
          };
        }
        cache = map;
        return cache;
      })
      .catch(function () { return null; })
      .then(function (r) { loading = false; return r; });
  }

  function statsOf(dsid) {
    if (!cache || !dsid) return null;
    return cache[String(dsid).trim().toLowerCase()] || { leads: 0, confirmed: 0, members: 0 };
  }

  /** DS-ID aus einer Zeile/Karte lesen — sie steht im ersten <code>-Element. */
  function dsidFrom(node) {
    var code = node.querySelector('code');
    return code ? code.textContent.trim() : '';
  }

  function rate(leads, clicks) {
    if (!clicks) return '\u2014';
    return ((leads / clicks) * 100).toFixed(1) + '%';
  }

  /** Desktop: Performance-Zelle neu schreiben. */
  function enrichRows() {
    var cells = document.querySelectorAll('#pa-area td.pa-perf');
    for (var i = 0; i < cells.length; i++) {
      var td = cells[i];
      if (td.dataset[MARK] === '1') continue;
      var row = td.closest('tr');
      if (!row) continue;
      var s = statsOf(dsidFrom(row));
      if (!s) continue;

      var strong = td.querySelector('strong');
      var clicks = strong ? (parseInt(strong.textContent, 10) || 0) : 0;

      td.innerHTML =
        '<div><strong>' + clicks + '</strong> <span class="text-muted">Klicks</span></div>' +
        '<div class="text-muted">' + s.leads + ' Leads &middot; ' + s.members + ' Mitgl.</div>' +
        '<div class="text-muted" style="font-size:0.7rem">CR ' + rate(s.leads, clicks) + '</div>';
      td.dataset[MARK] = '1';
    }
  }

  /** Mobile: Kennzahlen-Zeile in der Karte ersetzen. */
  function enrichCards() {
    var cards = document.querySelectorAll('#pa-area .pa-mcard');
    for (var i = 0; i < cards.length; i++) {
      var card = cards[i];
      if (card.dataset[MARK] === '1') continue;
      var s = statsOf(dsidFrom(card));
      if (!s) continue;

      // Die Zeile mit den Zaehlern erkennt man am Klick-Emoji.
      var target = null;
      var divs = card.querySelectorAll('div');
      for (var j = 0; j < divs.length; j++) {
        if (divs[j].textContent.indexOf('\uD83D\uDC46') !== -1 && divs[j].children.length) {
          target = divs[j];
          break;
        }
      }
      if (!target) { card.dataset[MARK] = '1'; continue; }

      var m = target.textContent.match(/\d+/);
      var clicks = m ? (parseInt(m[0], 10) || 0) : 0;

      target.innerHTML =
        '<span>\uD83D\uDC46 ' + clicks + ' Klicks</span>' +
        '<span>\uD83C\uDFAF ' + s.leads + ' Leads</span>' +
        '<span>\uD83D\uDC64 ' + s.members + ' Mitgl.</span>' +
        '<span>\uD83D\uDCC8 ' + rate(s.leads, clicks) + '</span>';
      card.dataset[MARK] = '1';
    }
  }

  /**
   * KPI-Leiste: "Signups" ist der unzuverlaessige Counter — durch die echte
   * Lead-Summe ersetzen und eine Mitglieder-Kachel daneben stellen.
   */
  function enrichStats() {
    var box = document.getElementById('pa-stats');
    if (!box || box.dataset[MARK] === '1' || !cache) return;
    var grid = box.querySelector('.kpi-grid');
    if (!grid) return;

    var leads = 0, members = 0;
    for (var k in cache) {
      if (!Object.prototype.hasOwnProperty.call(cache, k)) continue;
      leads += cache[k].leads;
      members += cache[k].members;
    }

    var cards = grid.querySelectorAll('.kpi-card');
    for (var i = 0; i < cards.length; i++) {
      var label = cards[i].querySelector('.kpi-label');
      if (!label || label.textContent.trim() !== 'Signups') continue;
      label.textContent = 'Leads';
      var val = cards[i].querySelector('.kpi-value');
      if (val) val.textContent = String(leads);
      cards[i].title = 'Workshop-Anmeldungen mit Partnerkennung (live gezaehlt)';
      break;
    }

    var extra = document.createElement('div');
    extra.className = 'card kpi-card';
    extra.title = 'Accounts mit dauerhaft verankerter Partnerkennung';
    extra.innerHTML = '<div class="kpi-label">Mitglieder</div>' +
      '<div class="kpi-value" style="color:var(--primary,#3b82f6)">' + esc(String(members)) + '</div>';
    grid.appendChild(extra);

    box.dataset[MARK] = '1';
  }

  function apply() {
    if (!onRoute()) return;
    fetchLeads().then(function (map) {
      if (!map) return;
      enrichStats();
      enrichRows();
      enrichCards();
    });
  }

  function schedule() {
    clearTimeout(timer);
    timer = setTimeout(apply, 120);
  }

  function watch() {
    if (!onRoute()) {
      cache = null; // beim Verlassen verwerfen, damit die Zahlen frisch bleiben
      if (observer) { observer.disconnect(); observer = null; }
      return;
    }
    if (observer) return;
    var root = document.getElementById('app') || document.body;
    try {
      observer = new MutationObserver(schedule);
      observer.observe(root, { childList: true, subtree: true });
    } catch (e) { /* ohne Observer greifen die Timer unten */ }
    schedule();
    setTimeout(apply, 600);
    setTimeout(apply, 1500);
  }

  if (window.Router && Router.afterEach) Router.afterEach(watch);
  window.addEventListener('popstate', watch);

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', watch);
  } else {
    watch();
  }
})();
