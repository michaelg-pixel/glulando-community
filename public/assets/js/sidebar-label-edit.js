/**
 * sidebar-label-edit.js v3 — Sidebar-Kategorien umbenennen
 * Zeigt Stift SOFORT (ohne API-Call), Labels werden lazy geladen
 */
(function() {
    console.log('[LBL] sidebar-label-edit v3 loaded');

    var _labels = null;

    function labelKey(t) {
        return t.replace(/[^a-zA-Z0-9]/g, '').toLowerCase().substring(0, 30);
    }

    function fetchLabels(cb) {
        if (_labels) return cb(_labels);
        var isA = State.user && (State.user.role === 'admin' || State.user.role === 'superadmin');
        var url = isA ? '/admin/settings/sidebar-labels' : '/webapp/branding';
        fetch(API.base + url, {
            headers: { 'Authorization': 'Bearer ' + State.token, 'Accept': 'application/json' }
        }).then(function(r) { return r.json(); }).then(function(d) {
            var data = d.data || d;
            _labels = isA ? (data.labels || {}) : (data.sidebar_labels || {});
            cb(_labels);
        }).catch(function() { _labels = {}; cb(_labels); });
    }

    function patch() {
        var nav = document.querySelector('.sidebar-nav');
        if (!nav || !State.user) return;
        var isA = State.user.role === 'admin' || State.user.role === 'superadmin';
        var secs = nav.querySelectorAll('.sidebar-section');
        if (!secs.length) return;

        secs.forEach(function(sec) {
            if (sec.getAttribute('data-le')) return;
            sec.setAttribute('data-le', '1');

            // Text-Knoten finden
            var sp = sec.querySelector('span');
            if (!sp) { console.log('[LBL] no span in section'); return; }

            var textNode = null;
            var origText = '';
            for (var i = 0; i < sp.childNodes.length; i++) {
                var n = sp.childNodes[i];
                if (n.nodeType === 3 && n.textContent.trim()) {
                    textNode = n;
                    origText = n.textContent.trim();
                    break;
                }
            }
            if (!textNode) { console.log('[LBL] no text node in span, innerHTML:', sp.innerHTML.substring(0, 80)); return; }

            var key = labelKey(origText);
            console.log('[LBL] found section:', origText, 'key:', key);

            // Labels laden und anwenden
            fetchLabels(function(labels) {
                if (labels[key]) {
                    textNode.textContent = ' ' + labels[key];
                }
            });

            if (!isA) return;

            // STIFT ERSTELLEN — Direkt, ohne async
            var pencil = document.createElement('button');
            pencil.type = 'button';
            pencil.textContent = '\u270F\uFE0F';
            pencil.title = 'Kategorie umbenennen';
            pencil.setAttribute('style',
                'all:unset;cursor:pointer;font-size:12px;margin-left:6px;opacity:0.5;display:inline;vertical-align:middle;'
            );

            sp.appendChild(document.createTextNode(' '));
            sp.appendChild(pencil);
            console.log('[LBL] pencil added for:', origText);

            pencil.onclick = function(e) {
                e.stopPropagation();
                e.preventDefault();
                var cur = textNode.textContent.trim();
                var neu = prompt('Neuer Name fuer "' + cur + '":', cur);
                if (neu === null || neu.trim() === '' || neu.trim() === cur) return;
                neu = neu.trim().substring(0, 30);
                textNode.textContent = ' ' + neu;

                // Speichern
                fetchLabels(function(labels) {
                    if (neu === origText) {
                        delete labels[key];
                    } else {
                        labels[key] = neu;
                    }
                    fetch(API.base + '/admin/settings/sidebar-labels', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Authorization': 'Bearer ' + State.token
                        },
                        body: JSON.stringify({ labels: labels })
                    }).then(function() {
                        if (typeof Toast !== 'undefined') Toast.success('Gespeichert!');
                    }).catch(function() {
                        if (typeof Toast !== 'undefined') Toast.error('Fehler beim Speichern');
                    });
                });
            };
        });
    }

    setInterval(patch, 2000);
    // Auch frueh starten
    setTimeout(patch, 800);
    setTimeout(patch, 1500);
})();
