/**
 * glulando — Admin Home Revenue Real v1.0
 *
 * Ersetzt die fake "Umsatz"-Kachel (purchase_30d * 0.09 = Schaetzwert aus
 * altem Credit-System) durch echten DS24-Affiliate-Provisions-Umsatz aus
 * affiliate_sales-Tabelle (commission_total, 30 Tage).
 *
 * Quelle: GET /admin/affiliate-sales/summary?days=30
 *   → totals.commission_total (approved + paid)
 *   → totals.commission_pending (informativ als Sublabel)
 *
 * Solange affiliate_sales leer ist, zeigt es 0.00 EUR — das ist ehrlich,
 * weil bisher noch keine DS24-Affiliate-Sales angefallen sind.
 *
 * Laeuft NUR auf /admin/home und ist defensiv: bei API-Fehler greift der
 * Fallback aus admin-home.js (zeigt 0.00 EUR).
 */
(function () {
  if (typeof API === 'undefined') return;

  var ONLY_PATH = '/admin/home';
  var EUR = '\u20AC';
  var _lastLoaded = 0;

  function fmt(n) {
    n = Number(n) || 0;
    return n.toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  async function loadRealRevenue() {
    if (location.pathname !== ONLY_PATH) return;

    var card = document.getElementById('as-revenue');
    if (!card) return;

    var valEl = card.querySelector('.ask-sv');
    var subEl = card.querySelector('.ask-ss');
    if (!valEl || !subEl) return;

    // Anti-Race: zu schnelle Reloads ignorieren
    var now = Date.now();
    if (now - _lastLoaded < 1000) return;
    _lastLoaded = now;

    try {
      var d = await API.get('/admin/affiliate-sales/summary?days=30');
      if (!d || !d.totals) return;

      var paid = Number(d.totals.commission_total) || 0;
      var pending = Number(d.totals.commission_pending) || 0;
      var count = Number(d.totals.count) || 0;

      valEl.textContent = fmt(paid) + EUR;
      valEl.style.color = '#22c55e';

      // Sublabel zeigt Kontext: Affiliate · X Sales · Y pending
      if (count === 0) {
        subEl.textContent = 'Affiliate · 30 Tage';
      } else if (pending > 0) {
        subEl.textContent = count + ' Sales · ' + fmt(pending) + EUR + ' offen';
      } else {
        subEl.textContent = count + ' Sales · 30 Tage';
      }

      // Label-Anpassung (statt "Umsatz" → "Affiliate-Umsatz")
      var labelEl = card.querySelector('.ask-sl');
      if (labelEl && labelEl.textContent.trim() === 'Umsatz') {
        labelEl.textContent = 'Affiliate';
      }
    } catch (e) {
      // Silently fall back to whatever admin-home.js setzte
      // (im Worst-Case sieht der User die alte 0.00 EUR Anzeige)
    }
  }

  function maybeLoad() {
    if (location.pathname !== ONLY_PATH) return;
    // Warten bis Kachel im DOM ist (admin-home.js rendert sie)
    var tries = 0;
    var iv = setInterval(function () {
      tries++;
      if (document.getElementById('as-revenue')) {
        clearInterval(iv);
        loadRealRevenue();
      } else if (tries > 50) {
        clearInterval(iv); // 5s max
      }
    }, 100);
  }

  // Initial bei Page-Load
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', maybeLoad);
  } else {
    maybeLoad();
  }

  // Bei Router-Navigation auf /admin/home
  if (typeof Router !== 'undefined' && Router && typeof Router.onNavigate === 'function') {
    Router.onNavigate(function (path) {
      if (path === ONLY_PATH) setTimeout(maybeLoad, 200);
    });
  } else {
    // Fallback: popstate
    window.addEventListener('popstate', function () {
      if (location.pathname === ONLY_PATH) setTimeout(maybeLoad, 200);
    });
  }

  // Defensiv: wenn admin-home.js die Kachel spaeter ueberschreibt (loadDashData
  // wird nochmal aufgerufen), korrigieren wir nach. 5s Intervall reicht.
  setInterval(function () {
    if (location.pathname !== ONLY_PATH) return;
    var card = document.getElementById('as-revenue');
    if (!card) return;
    var valEl = card.querySelector('.ask-sv');
    if (!valEl) return;
    // Erkennung: enthaelt Euro-Zeichen und ist kein Skeleton ('--')
    if (valEl.textContent.indexOf(EUR) !== -1 && valEl.textContent.indexOf('--') === -1) {
      // Pruefe ob unsere Sub-Label-Erkennung schon greift
      var subEl = card.querySelector('.ask-ss');
      if (subEl && subEl.textContent.indexOf('Affiliate') === -1 && subEl.textContent.indexOf('Sales') === -1) {
        loadRealRevenue();
      }
    }
  }, 5000);
})();
