/**
 * superadmin-partner-leads-patch.js v1.0 (13.08.2026)
 *
 * Ergaenzt die bestehende Seite /superadmin/affiliates um die Karte
 * "Leads pro DS24-Partner". Additiv: superadmin-affiliates.js wird nicht
 * angefasst, die Karte wird nach dem Rendern vor #aff-rewards eingehaengt.
 *
 * Datenquelle: GET /api/v1/superadmin/partner-leads
 *   - Leads  = Zeilen in webinar_registrations mit ds24_aff
 *   - Member = User mit referral_digistore_id (First Touch, ueberlebt Cookies)
 * Die beiden Zahlen koennen bewusst auseinanderlaufen, siehe Controller.
 */
(function () {
  'use strict';

  var BOX_ID = 'aff-ds24-leads';
  var busy = false;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function fmtDate(s) {
    if (!s) return '—';
    var d = String(s).replace(' ', 'T');
    var t = new Date(/Z$|[+-]\d{2}:\d{2}$/.test(d) ? d : d + 'Z');
    return isNaN(t.getTime()) ? '—' : t.toLocaleDateString('de-DE');
  }

  function rows(list) {
    if (!list.length) {
      return '<div class="text-sm text-muted" style="padding:8px 0">Noch keine Anmeldung mit Partnerkennung.</div>';
    }
    var isMobile = window.innerWidth < 768;

    if (isMobile) {
      return '<div class="flex flex-col gap-2">' + list.map(function (p) {
        return '<div style="border:1px solid var(--border,#e5e7eb);border-radius:8px;padding:10px">'
          + '<div class="flex justify-between items-center mb-1">'
          + '<code class="text-sm font-semibold">' + esc(p.aff) + '</code>'
          + '<span class="text-xs text-muted">' + fmtDate(p.last_lead) + '</span></div>'
          + '<div class="flex gap-3 text-xs text-muted">'
          + '<span>' + p.leads + ' Leads</span>'
          + '<span>' + p.confirmed + ' bestätigt</span>'
          + '<span>' + p.members + ' Mitglieder</span>'
          + '</div></div>';
      }).join('') + '</div>';
    }

    return '<div class="table-wrap"><table>'
      + '<thead><tr><th>Partner (DS24-ID)</th>'
      + '<th style="text-align:center">Leads</th>'
      + '<th style="text-align:center">Bestätigt</th>'
      + '<th style="text-align:center">Teilgenommen</th>'
      + '<th style="text-align:center">Mitglieder</th>'
      + '<th style="text-align:right">Letzter Lead</th></tr></thead><tbody>'
      + list.map(function (p) {
        return '<tr>'
          + '<td><code class="text-xs" style="background:var(--bg-secondary);padding:2px 6px;border-radius:4px">' + esc(p.aff) + '</code></td>'
          + '<td class="text-sm text-center font-semibold">' + p.leads + '</td>'
          + '<td class="text-sm text-center">' + p.confirmed + '</td>'
          + '<td class="text-sm text-center">' + p.attended + '</td>'
          + '<td class="text-sm text-center">' + p.members + '</td>'
          + '<td class="text-sm text-right text-muted">' + fmtDate(p.last_lead) + '</td>'
          + '</tr>';
      }).join('')
      + '</tbody></table></div>';
  }

  function render(box, data) {
    var list = (data && data.partners) || [];
    var t = (data && data.totals) || { partners: 0, leads: 0, members: 0 };

    box.innerHTML = '<div class="card" style="border-left:3px solid var(--primary)">'
      + '<div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px">'
      + '<h3 style="margin:0;font-size:0.95rem">🔗 Leads pro DS24-Partner</h3>'
      + '<span class="text-xs text-muted">' + t.partners + ' Partner · ' + t.leads + ' Leads · ' + t.members + ' Mitglieder</span>'
      + '</div>'
      + '<p class="text-xs text-muted mb-3">Zuordnung aus dem Promolink, bei der Workshop-Anmeldung dauerhaft gespeichert. '
      + '„Mitglieder" zählt die fest verknüpften Accounts — die überleben auch gelöschte Cookies.</p>'
      + rows(list)
      + '</div>';
  }

  function load() {
    if (busy) return;
    var anchor = document.getElementById('aff-rewards');
    if (!anchor || document.getElementById(BOX_ID)) return;
    if (typeof API === 'undefined' || !API.get) return;

    busy = true;
    var box = document.createElement('div');
    box.id = BOX_ID;
    box.className = 'mb-4';
    box.innerHTML = '<div class="skeleton" style="height:120px;border-radius:12px"></div>';
    anchor.parentNode.insertBefore(box, anchor);

    Promise.resolve(API.get('/superadmin/partner-leads'))
      .then(function (data) { render(box, data); })
      .catch(function () { box.remove(); })
      .then(function () { busy = false; });
  }

  function schedule() {
    if (location.pathname.indexOf('/superadmin/affiliates') !== 0) return;
    setTimeout(load, 350);
    setTimeout(load, 1200);
  }

  if (window.Router && Router.afterEach) Router.afterEach(schedule);
  window.addEventListener('popstate', schedule);

  var lastPath = location.pathname;
  try {
    new MutationObserver(function () {
      if (location.pathname !== lastPath) { lastPath = location.pathname; schedule(); }
    }).observe(document.documentElement, { childList: true, subtree: true });
  } catch (e) {}

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', schedule);
  else schedule();
})();
