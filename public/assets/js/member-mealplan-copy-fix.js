/**
 * member-mealplan-copy-fix.js v1.0 (30.07.2026)
 *
 * Fix + UX fuer "Teilen" / "Kopieren" unter dem Wochenplan
 * (member-mealplan.js v1.3):
 *
 *  - Bisher: navigator.clipboard ohne Fallback und ohne .catch(). Schlug der
 *    Aufruf fehl (kein Secure-Context, Browser-Policy, Berechtigung), passierte
 *    NICHTS — kein Text kopiert, keine Meldung. Fuer den Nutzer "geht nicht".
 *  - Jetzt: Clipboard-API -> execCommand-Fallback -> Notfall-Overlay mit
 *    markiertem Text zum manuellen Kopieren.
 *  - Rueckmeldung direkt am Button ("Kopiert!"), unabhaengig von Toast.
 *  - Hinweiszeile erklaert, WOHIN kopiert wird (Zwischenablage -> WhatsApp,
 *    Notizen, E-Mail).
 *  - Der Text wird aus dem gerenderten DOM gebaut -> funktioniert auch, wenn
 *    ein anderer Patch den Plan nachtraeglich rendert.
 *
 * Rein additiv. Kein MutationObserver (Projekt-Regel): Interval-Scan + WeakSet.
 */
(function () {
'use strict';

if (document.getElementById('gl-mpc-css')) return;
var css = document.createElement('style'); css.id = 'gl-mpc-css';
css.textContent =
  '.gl-mpc-hint{margin-top:8px;font-size:11px;color:#6b7280;line-height:1.5;text-align:center}'+
  '.gl-mpc-ov{position:fixed;inset:0;z-index:10050;background:rgba(0,0,0,.55);display:flex;align-items:center;justify-content:center;padding:16px}'+
  '.gl-mpc-card{background:#fff;color:#111;border-radius:14px;padding:14px;width:100%;max-width:520px}'+
  '.gl-mpc-card h4{margin:0 0 8px;font-size:14px;font-weight:800}'+
  '.gl-mpc-card textarea{width:100%;height:180px;border:1px solid #d1d5db;border-radius:10px;padding:8px;font-size:12px;font-family:inherit;color:#111;background:#fff}'+
  '.gl-mpc-card button{width:100%;min-height:44px;margin-top:10px;border:none;border-radius:10px;background:#059669;color:#fff;font-weight:700;font-size:13px;cursor:pointer}';
document.head.appendChild(css);

var _acts = new WeakSet();

function toast(m, err){
    if (typeof Toast === 'undefined') return;
    if (err && Toast.error) Toast.error(m); else if (Toast.success) Toast.success(m);
}
function txt(el){ return el ? (el.textContent || '').replace(/\s+/g, ' ').trim() : ''; }

/* ── Plan-Text aus dem gerenderten DOM ────────────────────────── */
function buildText(result){
    var lines = [];
    var head = document.querySelector('.gl-mp-sheet .gl-mp-top h3');
    if (head) lines.push(txt(head).replace(/^[^\wÄÖÜäöü]+/, ''), '');

    result.querySelectorAll('.gl-mp-day').forEach(function (d) {
        lines.push(txt(d.querySelector('h4')) + ':');
        d.querySelectorAll('.gl-mp-meal').forEach(function (row) {
            var sp = row.querySelectorAll('span');
            var slot = txt(sp[0]), name = txt(sp[1]);
            if (name) lines.push('  ' + slot + ': ' + name);
        });
        var sum = txt(d.querySelector('.gl-mp-sum'));
        if (sum) lines.push('  = ' + sum);
        lines.push('');
    });

    var prep = result.querySelector('.gl-mp-prep');
    if (prep) {
        lines.push(txt(prep.querySelector('h4')));
        prep.querySelectorAll('.gl-mp-item').forEach(function (it) {
            var sp = it.querySelectorAll('span');
            lines.push('- ' + txt(sp[0]) + (sp[1] ? ' -> ' + txt(sp[1]) : ''));
        });
        lines.push('');
    }

    var shop = result.querySelector('.gl-mp-shop');
    if (shop) {
        lines.push(txt(shop.querySelector('h4')));
        Array.prototype.forEach.call(shop.children, function (el) {
            if (el.classList.contains('gl-mp-cat')) { lines.push('', txt(el) + ':'); return; }
            if (el.classList.contains('gl-mp-item')) {
                var sp = el.querySelectorAll('span');
                lines.push('- ' + txt(sp[0]) + ' ' + txt(sp[1]));
            }
        });
        lines.push('');
    }

    var tip = result.querySelector('.gl-mp-info');
    if (tip) lines.push(txt(tip));

    return lines.join('\n').replace(/\n{3,}/g, '\n\n').trim();
}

/* ── Kopieren mit Fallback-Kette ──────────────────────────────── */
function legacyCopy(t){
    try {
        var ta = document.createElement('textarea');
        ta.value = t;
        ta.setAttribute('readonly', '');
        ta.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;opacity:0';
        document.body.appendChild(ta);
        ta.select();
        if (ta.setSelectionRange) ta.setSelectionRange(0, t.length);
        var ok = document.execCommand('copy');
        ta.remove();
        return !!ok;
    } catch (e) { return false; }
}

function manualCopy(t){
    var ov = document.createElement('div');
    ov.className = 'gl-mpc-ov';
    ov.innerHTML = '<div class="gl-mpc-card"><h4>Text markieren und kopieren</h4>'+
        '<textarea readonly></textarea><button type="button">Schließen</button></div>';
    document.body.appendChild(ov);
    var ta = ov.querySelector('textarea');
    ta.value = t;
    ta.focus(); ta.select();
    ov.querySelector('button').addEventListener('click', function(){ ov.remove(); });
    ov.addEventListener('click', function (e) { if (e.target === ov) ov.remove(); });
}

function copyText(t){
    return new Promise(function (resolve) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(t).then(
                function(){ resolve(true); },
                function(){ resolve(legacyCopy(t)); }
            );
        } else {
            resolve(legacyCopy(t));
        }
    });
}

function flash(btn, label){
    var old = btn.getAttribute('data-label') || btn.textContent;
    btn.setAttribute('data-label', old);
    btn.textContent = label;
    setTimeout(function(){ btn.textContent = btn.getAttribute('data-label') || old; }, 2000);
}

function doCopy(btn, result){
    var t = buildText(result);
    if (!t) { toast('Kein Plan zum Kopieren gefunden.', true); return; }
    copyText(t).then(function (ok) {
        if (ok) { flash(btn, '✓ Kopiert!'); toast('✓ In die Zwischenablage kopiert'); }
        else manualCopy(t);
    });
}

/* ── Buttons neu verdrahten (alte Listener via clone entfernen) ─ */
function patchActs(acts){
    var result = acts.closest('.gl-mp-result') || acts.parentNode;
    if (!result) return;

    var oldCopy = acts.querySelector('.gl-mp-copy');
    if (oldCopy) {
        var c = oldCopy.cloneNode(false);
        c.className = oldCopy.className;
        c.type = 'button';
        c.textContent = '📋 Text kopieren';
        oldCopy.parentNode.replaceChild(c, oldCopy);
        c.addEventListener('click', function(){ doCopy(c, result); });
    }

    var oldShare = acts.querySelector('.gl-mp-share');
    if (oldShare) {
        var s = oldShare.cloneNode(false);
        s.className = oldShare.className;
        s.type = 'button';
        s.textContent = '📤 Teilen';
        oldShare.parentNode.replaceChild(s, oldShare);
        s.addEventListener('click', function () {
            var t = buildText(result);
            if (!t) { toast('Kein Plan zum Teilen gefunden.', true); return; }
            if (navigator.share) {
                navigator.share({ title: 'Mein Wochenplan', text: t }).catch(function(){});
            } else {
                doCopy(s, result);
            }
        });
    }

    if (!acts.nextElementSibling || !acts.nextElementSibling.classList.contains('gl-mpc-hint')) {
        var hint = document.createElement('div');
        hint.className = 'gl-mpc-hint';
        hint.textContent = 'Kopiert Plan + Einkaufsliste als Text in die Zwischenablage — danach z.B. in WhatsApp, Notizen oder E-Mail einfügen.';
        acts.parentNode.insertBefore(hint, acts.nextSibling);
    }
}

function scan(){
    document.querySelectorAll('.gl-mp-acts').forEach(function (acts) {
        if (_acts.has(acts)) return;
        _acts.add(acts);
        try { patchActs(acts); } catch (e) { console.warn('[gl-mpc]', e); }
    });
}

setInterval(scan, 1000);

console.log('[gl-mealplan-copy-fix] v1.0 ready');
})();
