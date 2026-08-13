/**
 * superadmin-partners-leads-patch.js v1.1 (13.08.2026)
 *
 * Zweck: Auf /superadmin/partners standen bisher nur Klicks und der
 * total_signups-Counter aus affiliate_preregistrations. Der Counter laeuft
 * auseinander (er wird nur im Signup-Hook erhoeht, nicht bei nachtraeglicher
 * Verankerung). Dieser Patch blendet stattdessen LIVE gezaehlte Werte ein:
 *
 *   Leads      = webinar_registrations mit ds24_aff  (Workshop-Anmeldungen)
 *   Mitglieder = users.referral_digistore_id         (First-Touch, dauerhaft)
 *
 * v1.1: + Auffaelligkeits-Hinweis pro Partner. Die Klick-Kennzahlen liegen
 *   seit SuperAdminPartnerController v1.5 in der Listenantwort
 *   (clicks_total, unique_ips, clicks_24h). Zwei Signale werden markiert:
 *     - viele Klicks von genau einer IP  -> Eigenklicks / Bot
 *     - ungewoehnlicher Klick-Spike 24 h -> plotzliche Traffic-Quelle
 *   Der Hinweis ist bewusst nur ein Hinweis, keine Sperre — bewertet wird
 *   von Hand ueber das Klick-Log im Detail-Dialog.
 *
 * Quellen: GET /api/v1/superadmin/partner-leads (Ds24ReferralController::leads)
 *          GET /api/v1/superadmin/partners      (Klick-Kennzahlen)
 *
 * Additiv: superadmin-partners.js wird nicht angefasst. Der Patch beobachtet
 * das DOM und reichert nach jedem Render an (Filter, Suche und Resize rendern
 * neu). Faellt eine Quelle aus, bleibt der jeweilige Teil unveraendert.
 *
 * Hinweis: Die Kennzahlen werden ungefiltert geladen (erste 50 Partner).
 * Bei mehr als 50 Partnern fehlt der Hinweis auf Folgeseiten — dort hilft
 * weiterhin das Klick-Log im Detail-Dialog.
 */
(function () {
  'use strict';

  var ROUTE = '/superadmin/partners';
  var MARK = 'plxDone';
  var leadMap = null;    // { dsid_lower: {leads, confirmed, members} }
  var riskMap = null;    // { dsid_lower: {clicks, uips, h24} }
  var loading = false;
  var timer = null;
  var observer = null;

  // Schwellen fuer den Auffaelligkeits-Hinweis
  var MIN_CLICKS_FOR_IP_FLAG = 5;
  var SPIKE_24H = 25;

  function onRoute() {
    return location.pathname.indexOf(ROUTE) === 0;
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /** Beide Datenquellen holen (einmal pro Seitenaufruf). */
  function fetchData() {
    if ((leadMap && riskMap) || loading) return Promise.resolve(leadMap);
    if (typeof API === 'undefined' || !API.get) return Promise.resolve(null);
    loading = true;

    var pLeads = Promise.resolve(API.get('/superadmin/partner-leads'))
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
        leadMap = map;
      })
      .catch(function () { leadMap = leadMap || {}; });

    var pRisk = Promise.resolve(API.get('/superadmin/partners'))
      .then(function (data) {
        var map = {};
        var list = (data && data.partners) || [];
        for (var i = 0; i < list.length; i++) {
          var p = list[i];
          if (!p || !p.digistore_id) continue;
          map[String(p.digistore_id).toLowerCase()] = {
            clicks: parseInt(p.clicks_total, 10) || 0,
            uips: parseInt(p.unique_ips, 10) || 0,
            h24: parseInt(p.clicks_24h, 10) || 0
          };
        }
        riskMap = map;
      })
      .catch(function () { riskMap = riskMap || {}; });

    return Promise.all([pLeads, pRisk])
      .then(function () { loading = false; return leadMap; });
  }

  function leadsOf(dsid) {
    if (!leadMap || !dsid) return null;
    return leadMap[String(dsid).trim().toLowerCase()] || { leads: 0, confirmed: 0, members: 0 };
  }

  /**
   * Liefert einen Hinweistext oder null. Bewusst konservativ: lieber einen
   * Hinweis zu wenig als einen Partner faelschlich unter Verdacht stellen.
   */
  function riskOf(dsid) {
    if (!riskMap || !dsid) return null;
    var r = riskMap[String(dsid).trim().toLowerCase()];
    if (!r) return null;
    if (r.clicks >= MIN_CLICKS_FOR_IP_FLAG && r.uips <= 1) {
      return r.clicks + ' Klicks von nur einer IP-Adresse';
    }
    if (r.h24 >= SPIKE_24H) {
      return r.h24 + ' Klicks in den letzten 24 Stunden';
    }
    return null;
  }

  function badge(note) {
    if (!note) return '';
    return '<div style="color:var(--warning,#f59e0b);font-size:0.7rem;margin-top:2px" title="' +
      esc(note) + ' — im Klick-Log pr\u00fcfen">\u26A0 auff\u00e4llig</div>';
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
      var dsid = dsidFrom(row);
      var s = leadsOf(dsid);
      if (!s) continue;

      var strong = td.querySelector('strong');
      var clicks = strong ? (parseInt(strong.textContent, 10) || 0) : 0;

      td.innerHTML =
        '<div><strong>' + clicks + '</strong> <span class="text-muted">Klicks</span></div>' +
        '<div class="text-muted">' + s.leads + ' Leads &middot; ' + s.members + ' Mitgl.</div>' +
        '<div class="text-muted" style="font-size:0.7rem">CR ' + rate(s.leads, clicks) + '</div>' +
        badge(riskOf(dsid));
      td.dataset[MARK] = '1';
    }
  }

  /** Mobile: Kennzahlen-Zeile in der Karte ersetzen. */
  function enrichCards() {
    var cards = document.querySelectorAll('#pa-area .pa-mcard');
    for (var i = 0; i < cards.length; i++) {
      var card = cards[i];
      if (card.dataset[MARK] === '1') continue;
      var dsid = dsidFrom(card);
      var s = leadsOf(dsid);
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

      var note = riskOf(dsid);
      if (note) {
        var warn = document.createElement('div');
        warn.style.cssText = 'color:var(--warning,#f59e0b);font-size:0.72rem;margin-bottom:8px';
        warn.textContent = '\u26A0 auff\u00e4llig: ' + note;
        target.parentNode.insertBefore(warn, target.nextSibling);
      }
      card.dataset[MARK] = '1';
    }
  }

  /**
   * KPI-Leiste: "Signups" ist der unzuverlaessige Counter — durch die echte
   * Lead-Summe ersetzen und eine Mitglieder-Kachel daneben stellen.
   */
  function enrichStats() {
    var box = document.getElementById('pa-stats');
    if (!box || box.dataset[MARK] === '1' || !leadMap) return;
    var grid = box.querySelector('.kpi-grid');
    if (!grid) return;

    var leads = 0, members = 0;
    for (var k in leadMap) {
      if (!Object.prototype.hasOwnProperty.call(leadMap, k)) continue;
      leads += leadMap[k].leads;
      members += leadMap[k].members;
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
    fetchData().then(function (map) {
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
      leadMap = null; riskMap = null; // beim Verlassen verwerfen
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
