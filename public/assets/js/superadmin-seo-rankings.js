/**
 * superadmin-seo-rankings.js — v1.1 (24.05.2026)
 *
 * SuperAdmin-Seite "SEO-Rankings": echte Search-Console-Auswertung der
 * /ratgeber/-Seiten. Zeitraum Woche/Monat/Jahr, Kennzahlen mit Trend zur
 * Vorperiode, Verlaufs-Charts (inline-SVG, dependency-frei) und Keyword-Liste.
 *
 * Daten kommen aus GET /api/v1/superadmin/seo/rankings?period=…
 * (SeoRankingAdminController → Tabelle seo_rankings, befuellt vom Daily-Cron).
 *
 * v1.1 24.05.2026: + GSC-Anbindungs-Badge (gruen/gelb/rot) ganz oben — zeigt,
 *      ob Search Console verbunden ist, sodass der leere Zustand als "warten"
 *      (verbunden, noch keine Daten) vs. "kaputt" (Service-Account fehlt)
 *      erkennbar ist. Quelle: GET /seo/rankings/status.
 *
 * Eigene Route /superadmin/seo-rankings (Patch-File, kein Eingriff in
 * superadmin-seo.js). Mobil-optimiert: Card-Rows statt Tabelle.
 */
async function PageSuperAdminSeoRankings(_, el) {
  Layout.setTitle('SEO-Rankings');
  let period = 'month';

  el.innerHTML = `
  <h1 class="page-title" style="margin:0 0 4px">SEO-Rankings</h1>
  <p class="text-sm text-muted mb-4">Echte Google-Daten deiner Ratgeber-Seiten: Position, Klicks und Impressionen pro Keyword. Quelle: Search Console (taeglich aktualisiert).</p>

  <div id="rk-status" class="mb-4"></div>

  <div class="flex gap-2 mb-4" id="rk-period" role="tablist">
    <button class="btn btn-secondary btn-sm" data-p="week">Woche</button>
    <button class="btn btn-primary btn-sm" data-p="month">Monat</button>
    <button class="btn btn-secondary btn-sm" data-p="year">Jahr</button>
  </div>

  <div id="rk-body">
    <div class="skeleton" style="height:120px;border-radius:12px;margin-bottom:12px"></div>
    <div class="skeleton" style="height:160px;border-radius:12px"></div>
  </div>
  `;

  const periodBtns = el.querySelectorAll('#rk-period button');
  periodBtns.forEach(b => b.onclick = () => {
    period = b.dataset.p;
    periodBtns.forEach(x => x.className = 'btn btn-sm ' + (x.dataset.p === period ? 'btn-primary' : 'btn-secondary'));
    load();
  });

  // ── Helfer ──
  const fmt = n => (n == null ? '–' : new Intl.NumberFormat('de-DE').format(n));
  const esc = s => (window.H && H.esc) ? H.esc(s) : String(s ?? '');

  // GSC-Anbindungs-Badge: beantwortet "warten vs. kaputt".
  async function statusBadge() {
    const box = document.getElementById('rk-status');
    if (!box) return;
    let s;
    try { s = await API.get('/superadmin/seo/rankings/status'); } catch (e) { s = null; }
    if (!s) { box.innerHTML = ''; return; }

    let color, bg, icon, title, hint;
    if (!s.env_present) {
      color = '#B91C1C'; bg = '#FEF2F2'; icon = '🔴';
      title = 'Search Console nicht verbunden';
      hint = 'In der <code>.env</code> fehlt <code>GOOGLE_INDEXING_SA_JSON</code>. Ohne den Service-Account werden nie Ranking-Daten geladen — der leere Zustand bleibt dann dauerhaft.';
    } else if (!s.auth_ok) {
      color = '#B45309'; bg = '#FFFBEB'; icon = '🟡';
      title = 'Service-Account hinterlegt, aber Authentifizierung fehlgeschlagen';
      hint = 'Pruefe das JSON und ob der Service-Account in der Search Console fuer <strong>' + esc(s.site_url) + '</strong> als Nutzer freigegeben ist.';
    } else {
      color = '#047857'; bg = '#ECFDF5'; icon = '🟢';
      title = 'Search Console verbunden';
      hint = s.last_snapshot
        ? ('Property <strong>' + esc(s.site_url) + '</strong> · letzter Abgleich ' + esc(s.last_snapshot) + ' · ' + fmt(s.rows || 0) + ' Datenpunkte.')
        : ('Property <strong>' + esc(s.site_url) + '</strong> · noch keine Daten — das ist nach Veroeffentlichung normal (Tage bis Wochen). Du wartest nur auf Google.');
    }
    box.innerHTML = `<div style="display:flex;gap:10px;align-items:flex-start;background:${bg};border:1px solid ${color}33;border-radius:10px;padding:10px 12px">
      <span style="font-size:16px;line-height:1.3">${icon}</span>
      <div style="min-width:0">
        <div style="font-weight:600;color:${color};font-size:14px">${title}</div>
        <div class="text-sm text-muted" style="margin-top:2px">${hint}</div>
      </div>
    </div>`;
  }

  // Trend-Chip. goodUp=true → groesser ist besser. forPosition → kleiner ist besser.
  function trend(delta, opts = {}) {
    if (delta == null) return '<span class="text-sm text-muted">neu</span>';
    const pos = opts.forPosition ? delta > 0 : delta > 0; // position-delta ist bereits "prev-cur" (>0 = verbessert)
    if (delta === 0) return '<span class="text-sm text-muted">±0</span>';
    const good = pos;
    const arrow = delta > 0 ? '▲' : '▼';
    const col = good ? '#10B981' : '#EF4444';
    const v = opts.forPosition ? Math.abs(delta).toFixed(1) : fmt(Math.abs(delta));
    return `<span class="text-sm" style="color:${col};font-weight:600">${arrow} ${v}</span>`;
  }

  // Mini-SVG-Sparkline. values: Zahlen (null erlaubt). invert: kleiner=oben.
  function spark(values, color, invert) {
    const pts = values.map((v, i) => [i, v]).filter(p => p[1] != null);
    if (pts.length < 2) return '<div class="text-sm text-muted" style="padding:20px 0;text-align:center">zu wenig Daten</div>';
    const xs = pts.map(p => p[0]), ys = pts.map(p => p[1]);
    const minX = Math.min(...xs), maxX = Math.max(...xs);
    let minY = Math.min(...ys), maxY = Math.max(...ys);
    if (minY === maxY) { minY -= 1; maxY += 1; }
    const W = 300, Hh = 70, pad = 6;
    const sx = i => pad + (W - 2 * pad) * (i - minX) / (maxX - minX || 1);
    const sy = v => {
      const t = (v - minY) / (maxY - minY);
      const tt = invert ? t : 1 - t;
      return pad + (Hh - 2 * pad) * tt;
    };
    const d = pts.map((p, i) => `${i ? 'L' : 'M'}${sx(p[0]).toFixed(1)},${sy(p[1]).toFixed(1)}`).join(' ');
    const last = pts[pts.length - 1];
    return `<svg viewBox="0 0 ${W} ${Hh}" style="width:100%;height:70px" preserveAspectRatio="none">
      <path d="${d}" fill="none" stroke="${color}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
      <circle cx="${sx(last[0]).toFixed(1)}" cy="${sy(last[1]).toFixed(1)}" r="3" fill="${color}"/>
    </svg>`;
  }

  function statCard(label, value, tr) {
    return `<div class="card" style="flex:1;min-width:130px"><div class="card-body" style="padding:12px 14px">
      <div class="text-sm text-muted">${label}</div>
      <div style="font-size:22px;font-weight:700;line-height:1.2">${value}</div>
      <div style="margin-top:2px">${tr || ''}</div>
    </div></div>`;
  }

  function chartCard(title, values, color, invert, lastLabel) {
    return `<div class="card" style="flex:1;min-width:240px"><div class="card-body" style="padding:12px 14px">
      <div class="flex justify-between items-center mb-1"><span class="text-sm font-semibold">${title}</span><span class="text-sm text-muted">${lastLabel || ''}</span></div>
      ${spark(values, color, invert)}
    </div></div>`;
  }

  function kwRow(k) {
    const posCol = k.position <= 3 ? '#10B981' : (k.position <= 10 ? '#F59E0B' : '#94A3B8');
    const url = k.silo && k.slug ? `https://glulando.de/ratgeber/${esc(k.silo)}/${esc(k.slug)}` : k.url;
    const link = url ? `<a href="${esc(url)}" target="_blank" rel="noopener" class="text-sm" title="Seite oeffnen">↗</a>` : '';
    return `<div class="card" style="margin-bottom:8px"><div class="card-body" style="display:flex;align-items:center;gap:10px;padding:10px 12px">
      <div style="text-align:center;min-width:46px">
        <div style="font-size:18px;font-weight:700;color:${posCol}">${k.position.toFixed(1)}</div>
        <div style="font-size:10px;color:#94A3B8">Pos</div>
      </div>
      <div style="flex:1;min-width:0">
        <div class="font-semibold text-sm truncate">${esc(k.keyword)} ${link}</div>
        <div class="text-sm text-muted truncate">${k.silo ? '[' + esc(k.silo) + '] ' : ''}${fmt(k.clicks)} Klicks · ${fmt(k.impressions)} Impr · ${k.ctr}% CTR${k.is_new ? ' · <span style="color:#6366F1">neu</span>' : ''}</div>
      </div>
      <div style="text-align:right;min-width:54px">${trend(k.pos_delta, { forPosition: true })}</div>
    </div></div>`;
  }

  function emptyState() {
    return `<div class="card"><div class="card-body" style="text-align:center;padding:32px 16px">
      <div style="font-size:32px;margin-bottom:8px">📊</div>
      <h3 class="font-semibold mb-1">Noch keine Ranking-Daten</h3>
      <p class="text-sm text-muted" style="max-width:420px;margin:0 auto">Google sammelt Daten erst, sobald deine Ratgeber-Seiten indexiert sind und in der Suche erscheinen. Das dauert nach Veroeffentlichung meist einige Tage bis Wochen. Schau dann wieder vorbei — die Tabelle fuellt sich automatisch.</p>
    </div></div>`;
  }

  async function load() {
    const box = document.getElementById('rk-body');
    box.innerHTML = '<div class="skeleton" style="height:120px;border-radius:12px;margin-bottom:12px"></div><div class="skeleton" style="height:160px;border-radius:12px"></div>';
    const d = await API.get('/superadmin/seo/rankings?period=' + period);
    if (!d) { box.innerHTML = '<p class="text-sm text-muted">Konnte Daten nicht laden.</p>'; return; }

    const t = d.totals || {}, tp = d.totals_prev || {};
    const series = d.series || [];
    const kws = d.keywords || [];

    if (!series.length && !kws.length) { box.innerHTML = emptyState(); return; }

    const posDelta = (tp.position != null && t.position != null) ? Math.round((tp.position - t.position) * 10) / 10 : null;

    box.innerHTML = `
      <div class="flex gap-3 flex-wrap mb-4">
        ${statCard('Klicks', fmt(t.clicks), trend(tp.clicks != null ? t.clicks - tp.clicks : null))}
        ${statCard('Impressionen', fmt(t.impressions), trend(tp.impressions != null ? t.impressions - tp.impressions : null))}
        ${statCard('Ø Position', t.position != null ? t.position.toFixed(1) : '–', trend(posDelta, { forPosition: true }))}
        ${statCard('Keywords', fmt(t.keywords), null)}
      </div>
      <div class="flex gap-3 flex-wrap mb-4">
        ${chartCard('Impressionen', series.map(s => s.impressions), '#6366F1', false, series.length ? fmt(series[series.length - 1].impressions) : '')}
        ${chartCard('Klicks', series.map(s => s.clicks), '#10B981', false, series.length ? fmt(series[series.length - 1].clicks) : '')}
        ${chartCard('Ø Position', series.map(s => s.position), '#F59E0B', true, series.length && series[series.length - 1].position != null ? series[series.length - 1].position.toFixed(1) : '')}
      </div>
      <div class="card"><div class="card-body">
        <h3 class="font-semibold mb-1">Keywords <span class="text-sm text-muted">· ${kws.length} mit Daten</span></h3>
        <p class="text-sm text-muted mb-3">Sortiert nach Impressionen. Position-Pfeil = Veraenderung zur Vorperiode (▲ = verbessert).</p>
        <div id="rk-kw">${kws.length ? kws.map(kwRow).join('') : '<p class="text-sm text-muted">Im gewaehlten Zeitraum noch keine Keyword-Daten.</p>'}</div>
      </div></div>
    `;
  }

  statusBadge();
  load();
}

Router.add('/superadmin/seo-rankings', PageSuperAdminSeoRankings, { auth: true, superadmin: true });
