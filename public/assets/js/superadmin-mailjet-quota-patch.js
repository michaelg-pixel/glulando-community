/**
 * glulando SuperAdmin — Mailjet-Kontingent v1.0 (18.08.2026)
 *
 * Additiver Patch: haengt oberhalb der Key-Verwaltung auf /superadmin/mailjet
 * eine Verbrauchsanzeige ein (Ist-Verbrauch des Monats, Prognose Monatsende,
 * bereits eingeplante Funnel-/Kampagnen-Mails).
 *
 * Endpoint: GET/PATCH /api/v1/superadmin/mailjet/quota
 * Kein MutationObserver — setInterval mit Guard-Flag (CPU-Schutz).
 */
(function () {
  var BUSY = false;

  function n(v) { return (v === null || v === undefined) ? '—' : Number(v).toLocaleString('de-DE'); }

  function colors(level) {
    if (level === 'danger') return { bg: '#DC2626', soft: 'rgba(220,38,38,0.10)', txt: 'Kontingent reicht nicht' };
    if (level === 'warn')   return { bg: '#D97706', soft: 'rgba(217,119,6,0.10)', txt: 'Wird knapp' };
    return { bg: '#059669', soft: 'rgba(5,150,105,0.10)', txt: 'Alles im gruenen Bereich' };
  }

  function render(box, d) {
    var c = colors(d.level);
    var pct = d.percent === null ? 0 : Math.min(100, d.percent);
    var fc = d.forecast === null ? null : d.forecast;
    var over = (fc !== null && d.quota > 0) ? fc - d.quota : 0;

    box.innerHTML =
      '<style>' +
      '.mq-kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:14px}' +
      '@media(max-width:520px){.mq-kpis{grid-template-columns:1fr 1fr}}' +
      '.mq-kpi{background:rgba(0,0,0,0.03);border-radius:10px;padding:10px 12px;min-width:0}' +
      '.mq-kpi b{display:block;font-size:18px;line-height:1.2;word-break:break-word}' +
      '.mq-kpi span{font-size:11px;opacity:.7;display:block;margin-top:2px}' +
      '.mq-bar{height:10px;border-radius:6px;background:rgba(0,0,0,0.08);overflow:hidden;margin-top:12px}' +
      '.mq-bar i{display:block;height:100%;border-radius:6px}' +
      '.mq-foot{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:14px}' +
      '.mq-foot input{width:110px}' +
      '@media(max-width:520px){.mq-foot .btn,.mq-foot input{flex:1;min-width:110px}}' +
      '</style>' +
      '<div class="card mb-4"><div class="card-body">' +
        '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">' +
          '<span style="font-size:24px">📊</span>' +
          '<div style="flex:1;min-width:150px">' +
            '<div class="font-semibold text-lg">Kontingent diesen Monat</div>' +
            '<div class="text-sm text-muted">Stand ' + (d.updated_at || '') + ' · Tag ' + d.day + '/' + d.days_total + '</div>' +
          '</div>' +
          '<span class="badge" style="background:' + c.bg + ';color:#fff">' + c.txt + '</span>' +
        '</div>' +

        (d.error ? '<div style="background:rgba(217,119,6,0.10);border-radius:8px;padding:10px 12px;margin-top:12px;font-size:13px">⚠ ' + d.error + '</div>' : '') +

        '<div class="mq-bar"><i style="width:' + pct + '%;background:' + c.bg + '"></i></div>' +
        '<div style="font-size:13px;margin-top:6px">' +
          '<strong>' + n(d.sent) + '</strong> von ' + n(d.quota) + ' Mails' +
          (d.percent !== null ? ' (' + d.percent + ' %)' : '') +
        '</div>' +

        '<div class="mq-kpis">' +
          '<div class="mq-kpi"><b>' + n(d.remaining) + '</b><span>noch frei</span></div>' +
          '<div class="mq-kpi"><b>' + n(fc) + '</b><span>Prognose Monatsende</span></div>' +
          '<div class="mq-kpi"><b>' + n(d.planned && d.planned.total) + '</b><span>fest eingeplant</span></div>' +
        '</div>' +

        '<div class="text-xs text-muted" style="margin-top:8px">' +
          'Eingeplant: ' + n(d.planned && d.planned.wsf) + ' Workshop-Funnel · ' +
          n(d.planned && d.planned.wlc) + ' Lead-Kampagnen' +
        '</div>' +

        (over > 0
          ? '<div style="background:' + c.soft + ';border-radius:8px;padding:10px 12px;margin-top:12px;font-size:13px;line-height:1.5">' +
            'Bei gleichbleibendem Tempo fehlen zum Monatsende rund <strong>' + n(over) + '</strong> Mails. ' +
            'Lead-Kampagnen drosseln oder Mailjet-Tarif hochstufen.</div>'
          : '') +

        '<div class="mq-foot">' +
          '<input type="number" class="form-input" id="mq-quota" value="' + d.quota + '" min="100" step="100">' +
          '<button class="btn btn-secondary" id="mq-save">Kontingent speichern</button>' +
          '<button class="btn btn-secondary" id="mq-refresh">🔄 Aktualisieren</button>' +
        '</div>' +
      '</div></div>';

    var save = document.getElementById('mq-save');
    if (save) save.addEventListener('click', async function () {
      var v = parseInt(document.getElementById('mq-quota').value, 10);
      if (!v || v < 100) { if (window.Toast) Toast.error('Ungueltiger Wert.'); return; }
      save.disabled = true;
      try {
        await API.patch('/superadmin/mailjet/quota', { monthly_quota: v });
        if (window.Toast) Toast.success('Gespeichert.');
        load(box, false);
      } catch (e) { if (window.Toast) Toast.error('Fehler beim Speichern.'); }
      save.disabled = false;
    });

    var ref = document.getElementById('mq-refresh');
    if (ref) ref.addEventListener('click', function () { load(box, true); });
  }

  async function load(box, fresh) {
    box.innerHTML = '<div class="skeleton" style="height:230px;border-radius:12px;margin-bottom:16px"></div>';
    try {
      var res = await API.get('/superadmin/mailjet/quota' + (fresh ? '?refresh=1' : ''));
      var d = (res && res.data) ? res.data : res;
      if (!d || typeof d.quota === 'undefined') throw new Error('leer');
      render(box, d);
    } catch (e) {
      box.innerHTML = '<div class="card mb-4"><div class="card-body text-sm text-muted">' +
        'Kontingent-Daten konnten nicht geladen werden.</div></div>';
    }
  }

  function tick() {
    if (BUSY) return;
    var wrap = document.getElementById('sa-mj-wrap');
    if (!wrap || document.getElementById('mq-box')) return;
    if (!wrap.querySelector('.card')) return; // Seite noch im Skeleton

    BUSY = true;
    var box = document.createElement('div');
    box.id = 'mq-box';
    wrap.insertBefore(box, wrap.firstChild);
    load(box, false).finally(function () { BUSY = false; });
  }

  setInterval(tick, 700);
})();
