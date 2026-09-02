/**
 * superadmin-partners-leads-patch.js v2.0 (02.09.2026)
 *
 * Zweck: Auf /superadmin/partners zeigte die Performance-Spalte bisher nur
 * "Signups" — also Community-Accounts mit verankerter Partnerkennung. Ein
 * Partner, der Workshop-Leads liefert, aus denen kein dauerhafter Account
 * wird, stand dort bei 0. Die Spalte zeigt jetzt beides getrennt:
 *
 *   Leads      = webinar_registrations mit ds24_aff  (Workshop-Anmeldungen)
 *   Mitglieder = users.referral_digistore_id         (First-Touch, dauerhaft)
 *
 * v2.0: Nur noch EINE Datenquelle — GET /api/v1/superadmin/partners liefert
 *   seit SuperAdminPartnerController v1.7 total_leads, total_signups und die
 *   Klick-Kennzahlen in einer Antwort. Der zweite Call auf /partner-leads
 *   entfaellt; damit auch die Race-Condition zwischen beiden Antworten, die
 *   den Patch bisher stumm scheitern liess (leadMap blieb null, die Zellen
 *   wurden nie angefasst).
 *   Kein MutationObserver mehr — ein Intervall mit Guard-Flag reicht und
 *   kostet keine CPU bei grossen Re-Renders.
 *   KPI-Guard laeuft ueber die eigene Kachel-ID: loadStats() ersetzt das
 *   innerHTML von #pa-stats, ein dataset am Container haette die
 *   Anreicherung nach dem ersten Reload dauerhaft blockiert.
 *
 * v1.1: Auffaelligkeits-Hinweis pro Partner (viele Klicks von einer IP,
 *   Klick-Spike in 24 h). Bewusst nur ein Hinweis, keine Sperre.
 *
 * Additiv: superadmin-partners.js wird nicht angefasst.
 */
(function () {
  'use strict';

  var ROUTE = '/superadmin/partners';
  var MARK = 'plxDone';
  var KPI_ID = 'pa-kpi-members';
  var map = null;        // { dsid_lower: {clicks, uips, h24, leads, members} }
  var loading = false;
  var ticker = null;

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

  function fetchData() {
    if (map || loading) return Promise.resolve(map);
    if (typeof API === 'undefined' || !API.get) return Promise.resolve(null);
    loading = true;

    return Promise.resolve(API.get('/superadmin/partners'))
      .then(function (data) {
        var m = {};
        var list = (data && data.partners) || [];
        for (var i = 0; i < list.length; i++) {
          var p = list[i];
          if (!p || !p.digistore_id) continue;
          m[String(p.digistore_id).trim().toLowerCase()] = {
            clicks: parseInt(p.clicks_total, 10) || parseInt(p.total_clicks, 10) || 0,
            uips: parseInt(p.unique_ips, 10) || 0,
            h24: parseInt(p.clicks_24h, 10) || 0,
            leads: parseInt(p.total_leads, 10) || 0,
            members: parseInt(p.total_signups, 10) || 0
          };
        }
        map = m;
        return map;
      })
      .catch(function () { return null; })
      .then(function (r) { loading = false; return r; });
  }

  function statsOf(dsid) {
    if (!map || !dsid) return null;
    return map[String(dsid).trim().toLowerCase()] || null;
  }

  /** Konservativ: lieber ein Hinweis zu wenig als ein Partner unter Verdacht. */
  function riskOf(s) {
    if (!s) return null;
    if (s.clicks >= MIN_CLICKS_FOR_IP_FLAG && s.uips <= 1) {
      return s.clicks + ' Klicks von nur einer IP-Adresse';
    }
    if (s.h24 >= SPIKE_24H) {
      return s.h24 + ' Klicks in den letzten 24 Stunden';
    }
    return null;
  }

  function badge(note) {
    if (!note) return '';
    return '<div style="color:var(--warning,#f59e0b);font-size:0.7rem;margin-top:2px" title="' +
      esc(note) + ' \u2014 im Klick-Log pr\u00fcfen">\u26A0 auff\u00e4llig</div>';
  }

  /** DS-ID steht im ersten <code>-Element der Zeile bzw. Karte. */
  function dsidFrom(node) {
    var code = node.querySelector('code');
    return code ? code.textContent.trim() : '';
  }

  function rate(leads, clicks) {
    if (!clicks) return '\u2014';
    return ((leads / clicks) * 100).toFixed(0) + '%';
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

      td.innerHTML =
        '<div><strong>' + s.clicks + '</strong> <span class="text-muted">Klicks</span></div>' +
        '<div class="text-muted">' + s.leads + ' Leads &middot; ' + s.members + ' Mitgl.</div>' +
        '<div class="text-muted" style="font-size:0.7rem">CR ' + rate(s.leads, s.clicks) + '</div>' +
        badge(riskOf(s));
      td.dataset[MARK] = '1';
    }
  }

  /** Mobile: Kennzahlen-Zeile in der Karte ersetzen (am Klick-Emoji erkannt). */
  function enrichCards() {
    var cards = document.querySelectorAll('#pa-area .pa-mcard');
    for (var i = 0; i < cards.length; i++) {
      var card = cards[i];
      if (card.dataset[MARK] === '1') continue;
      var s = statsOf(dsidFrom(card));
      if (!s) continue;

      var target = null;
      var divs = card.querySelectorAll('div');
      for (var j = 0; j < divs.length; j++) {
        if (divs[j].textContent.indexOf('\uD83D\uDC46') !== -1 && divs[j].children.length) {
          target = divs[j];
          break;
        }
      }
      if (!target) { card.dataset[MARK] = '1'; continue; }

      target.innerHTML =
        '<span>\uD83D\uDC46 ' + s.clicks + '</span>' +
        '<span>\uD83C\uDFAF ' + s.leads + ' Leads</span>' +
        '<span>\uD83D\uDC64 ' + s.members + ' Mitgl.</span>' +
        '<span>\uD83D\uDCC8 ' + rate(s.leads, s.clicks) + '</span>';

      var note = riskOf(s);
      if (note) {
        var warn = document.createElement('div');
        warn.style.cssText = 'color:var(--warning,#f59e0b);font-size:0.72rem;margin-bottom:8px';
        warn.textContent = '\u26A0 auff\u00e4llig: ' + note;
        target.parentNode.insertBefore(warn, target.nextSibling);
      }
      card.dataset[MARK] = '1';
    }
  }

  /** KPI-Leiste: "Signups" in "Leads" umbenennen + Mitglieder-Kachel ergaenzen. */
  function enrichStats() {
    var box = document.getElementById('pa-stats');
    if (!box || !map) return;
    // Guard ueber die eigene Kachel, nicht ueber ein dataset am Container:
    // loadStats() ersetzt das innerHTML, das dataset am #pa-stats bleibt aber
    // bestehen — die Anreicherung waere danach dauerhaft blockiert.
    if (document.getElementById(KPI_ID)) return;
    var grid = box.querySelector('.kpi-grid');
    if (!grid) return;

    var leads = 0, members = 0;
    for (var k in map) {
      if (!Object.prototype.hasOwnProperty.call(map, k)) continue;
      leads += map[k].leads;
      members += map[k].members;
    }

    var cards = grid.querySelectorAll('.kpi-card');
    for (var i = 0; i < cards.length; i++) {
      var label = cards[i].querySelector('.kpi-label');
      if (!label || label.textContent.trim() !== 'Signups') continue;
      label.textContent = 'Leads';
      var val = cards[i].querySelector('.kpi-value');
      if (val) val.textContent = String(leads);
      cards[i].title = 'Workshop-Anmeldungen mit Partnerkennung (live gez\u00e4hlt)';
      break;
    }

    var extra = document.createElement('div');
    extra.id = KPI_ID;
    extra.className = 'card kpi-card';
    extra.title = 'Accounts mit dauerhaft verankerter Partnerkennung';
    extra.innerHTML = '<div class="kpi-label">Mitglieder</div>' +
      '<div class="kpi-value" style="color:var(--primary,#3b82f6)">' + esc(String(members)) + '</div>';
    grid.appendChild(extra);
  }

  function apply() {
    if (!onRoute()) return;
    fetchData().then(function (m) {
      if (!m) return;
      enrichStats();
      enrichRows();
      enrichCards();
    });
  }

  /**
   * Kein MutationObserver: die Liste rendert bei Suche, Filter und Resize neu.
   * Ein Intervall mit Guard-Flag pro Element ist billiger und kann die Seite
   * nicht blockieren.
   */
  function tick() {
    if (!onRoute()) {
      map = null;
      return;
    }
    apply();
  }

  if (!ticker) ticker = setInterval(tick, 800);

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', tick);
  } else {
    tick();
  }
})();
