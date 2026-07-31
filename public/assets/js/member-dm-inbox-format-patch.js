/**
 * member-dm-inbox-format-patch.js v1.0
 *
 * Fix fuer member-dm-inbox-popup.js: msgHtml() rendert den Inhalt nur mit
 * esc() -> Zeilenumbrueche gehen verloren (Textwand) und URLs sind nicht
 * klickbar. Betrifft u.a. die Sales-DMs aus SalesChatRoomService.
 *
 * Additiv (kein Eingriff in die Ursprungsdatei):
 *  - MutationObserver auf .gl-ib-bub
 *  - \n\n -> Absatz, \n -> <br>
 *  - URLs werden zu Links, letzter Link zusaetzlich als CTA-Button
 *  - Mobile-first, Dark-Mode-kompatibel
 */
(function () {
  if (window.__glDmFmtLoaded) return;
  window.__glDmFmtLoaded = true;

  var st = document.createElement('style');
  st.textContent = [
    '.gl-ib-bub{overflow-wrap:anywhere}',
    '.gl-ib-bub .gl-p{margin:0 0 9px}',
    '.gl-ib-bub .gl-p:last-child{margin-bottom:0}',
    '.gl-ib-bub a{color:#0369a1;text-decoration:underline;word-break:break-all}',
    '.gl-ib-mine .gl-ib-bub a{color:#eafff7}',
    '.gl-ib-cta{display:block;margin-top:10px;padding:11px 14px;border-radius:12px;',
    'background:#00a884;color:#fff!important;font-weight:600;font-size:14px;',
    'text-align:center;text-decoration:none!important;line-height:1.2}',
    '.gl-ib-mine .gl-ib-cta{background:#0b6b57}',
    '.dark .gl-ib-other .gl-ib-bub a{color:#7dd3fc}'
  ].join('');
  document.head.appendChild(st);

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  var URL_RE = /(https?:\/\/[^\s<]+[^\s<.,;:!?)\]}"'])/g;

  function ctaLabel(url) {
    if (/digistore24|checkout|\/kaufen/i.test(url)) return 'Jetzt ansehen';
    if (/\/courses?\//i.test(url)) return 'Zum Kurs';
    return 'Link oeffnen';
  }

  function build(raw) {
    var txt = String(raw || '').trim();
    if (!txt) return '';

    var urls = txt.match(URL_RE) || [];
    var cta = urls.length ? urls[urls.length - 1] : '';

    var blocks = txt.split(/\n{2,}/);
    var html = blocks.map(function (b) {
      var body = esc(b.trim()).replace(/\n/g, '<br>');
      body = body.replace(URL_RE, function (u) {
        // u stammt aus bereits escaptem Text -> kein erneutes esc() (Doppel-Escaping)
        return '<a href="' + u + '" target="_blank" rel="noopener nofollow">' + u + '</a>';
      });
      return '<div class="gl-p">' + body + '</div>';
    }).join('');

    if (cta) {
      html += '<a class="gl-ib-cta" href="' + esc(cta) + '" target="_blank" rel="noopener nofollow">' +
        ctaLabel(cta) + '</a>';
    }
    return html;
  }

  function apply(bub) {
    if (!bub || bub.dataset.glfmt === '1') return;
    var raw = bub.textContent || '';
    bub.dataset.glfmt = '1';
    if (!raw.trim()) return;
    // Nur formatieren wenn es etwas zu tun gibt (Umbruch oder URL)
    if (raw.indexOf('\n') === -1 && !URL_RE.test(raw)) { URL_RE.lastIndex = 0; return; }
    URL_RE.lastIndex = 0;
    try { bub.innerHTML = build(raw); } catch (e) { /* fail-silent */ }
  }

  function scan(root) {
    if (!root || root.nodeType !== 1) return;
    if (root.classList && root.classList.contains('gl-ib-bub')) apply(root);
    var list = root.querySelectorAll ? root.querySelectorAll('.gl-ib-bub') : [];
    for (var i = 0; i < list.length; i++) apply(list[i]);
  }

  var obs = new MutationObserver(function (muts) {
    for (var i = 0; i < muts.length; i++) {
      var added = muts[i].addedNodes;
      for (var j = 0; j < added.length; j++) scan(added[j]);
    }
  });

  function boot() {
    scan(document.body);
    obs.observe(document.body, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
