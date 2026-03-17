/**
 * sidebar-label-edit.js v4 — JEDEN Menuepunkt umbenennen
 * Admin sieht Stift bei Hover auf jedem Sidebar-Link
 * Member sieht die Custom-Labels
 * Speichert in webapp_settings key='sidebar_labels'
 */
(function() {
    var _labels = null;
    var _loaded = false;
    var _loading = false;

    function loadLabels(cb) {
        if (_loaded) return cb(_labels);
        if (_loading) return setTimeout(function() { loadLabels(cb); }, 200);
        _loading = true;
        var isA = State.user && (State.user.role === 'admin' || State.user.role === 'superadmin');
        var url = API.base + (isA ? '/admin/settings/sidebar-labels' : '/webapp/branding');
        fetch(url, {
            headers: { 'Authorization': 'Bearer ' + State.token, 'Accept': 'application/json' }
        }).then(function(r) { return r.json(); }).then(function(d) {
            var data = d.data || d;
            _labels = isA ? (data.labels || {}) : (data.sidebar_labels || {});
            _loaded = true; _loading = false;
            cb(_labels);
        }).catch(function() { _labels = {}; _loaded = true; _loading = false; cb(_labels); });
    }

    function saveLabels(labels) {
        _labels = labels;
        fetch(API.base + '/admin/settings/sidebar-labels', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + State.token },
            body: JSON.stringify({ labels: labels })
        }).then(function() {
            if (typeof Toast !== 'undefined') Toast.success('Gespeichert!');
        }).catch(function() {});
    }

    function linkKey(a) {
        var href = a.getAttribute('href') || '';
        return href.replace(/[^a-zA-Z0-9]/g, '_').replace(/^_+|_+$/g, '').toLowerCase();
    }

    function getLinkText(a) {
        // Text nach dem Icon-Span
        var t = '';
        for (var i = 0; i < a.childNodes.length; i++) {
            var n = a.childNodes[i];
            if (n.nodeType === 3) t += n.textContent;
        }
        return t.trim();
    }

    function setLinkText(a, text) {
        for (var i = 0; i < a.childNodes.length; i++) {
            var n = a.childNodes[i];
            if (n.nodeType === 3 && n.textContent.trim()) {
                n.textContent = ' ' + text;
                return;
            }
        }
        // Fallback: Text-Node anhaengen
        a.appendChild(document.createTextNode(' ' + text));
    }

    function patchLinks() {
        var nav = document.querySelector('.sidebar-nav');
        if (!nav || !State.user) return;

        var isA = State.user.role === 'admin' || State.user.role === 'superadmin';
        var links = nav.querySelectorAll('a[data-link]');
        if (!links.length) return;

        loadLabels(function(labels) {
            links.forEach(function(a) {
                if (a.getAttribute('data-le4')) return;
                a.setAttribute('data-le4', '1');

                var key = linkKey(a);
                if (!key) return;

                var origText = getLinkText(a);
                if (!origText) return;

                // Custom Label anwenden
                if (labels[key]) {
                    setLinkText(a, labels[key]);
                }

                if (!isA) return;

                // Stift-Button erstellen
                var pen = document.createElement('span');
                pen.className = 'le-pen';
                pen.textContent = '\u270F';
                pen.title = 'Umbenennen';
                pen.style.cssText = 'position:absolute;right:8px;top:50%;transform:translateY(-50%);font-size:11px;opacity:0;transition:opacity .15s;cursor:pointer;z-index:2;color:rgba(255,255,255,0.6);';

                // Link braucht position:relative
                a.style.position = 'relative';
                a.appendChild(pen);

                a.addEventListener('mouseenter', function() { pen.style.opacity = '1'; });
                a.addEventListener('mouseleave', function() { pen.style.opacity = '0'; });

                pen.addEventListener('click', function(e) {
                    e.stopPropagation();
                    e.preventDefault();

                    var cur = getLinkText(a);
                    var neu = prompt('Neuer Name:', cur);
                    if (neu === null || !neu.trim() || neu.trim() === cur) return;
                    neu = neu.trim().substring(0, 30);

                    setLinkText(a, neu);

                    if (neu === origText) {
                        delete labels[key];
                    } else {
                        labels[key] = neu;
                    }
                    saveLabels(labels);
                });
            });

            // Auch sidebar-section Ueberschriften patchen
            var secs = nav.querySelectorAll('.sidebar-section');
            secs.forEach(function(sec) {
                if (sec.getAttribute('data-le4')) return;
                sec.setAttribute('data-le4', '1');

                var sp = sec.querySelector('span');
                if (!sp) return;

                var textNode = null, origText = '';
                for (var i = 0; i < sp.childNodes.length; i++) {
                    var n = sp.childNodes[i];
                    if (n.nodeType === 3 && n.textContent.trim()) {
                        textNode = n; origText = n.textContent.trim(); break;
                    }
                }
                if (!textNode) return;

                var key = 'sec_' + origText.replace(/[^a-zA-Z0-9]/g, '').toLowerCase();
                if (labels[key]) textNode.textContent = ' ' + labels[key];

                if (!isA) return;

                var pen = document.createElement('span');
                pen.className = 'le-pen';
                pen.textContent = '\u270F';
                pen.title = 'Umbenennen';
                pen.style.cssText = 'font-size:11px;opacity:0;transition:opacity .15s;cursor:pointer;margin-left:auto;color:rgba(255,255,255,0.5);';

                sec.style.cssText += ';display:flex;align-items:center;';
                sec.appendChild(pen);

                sec.addEventListener('mouseenter', function() { pen.style.opacity = '1'; });
                sec.addEventListener('mouseleave', function() { pen.style.opacity = '0'; });

                pen.addEventListener('click', function(e) {
                    e.stopPropagation();
                    var cur = textNode.textContent.trim();
                    var neu = prompt('Neuer Name:', cur);
                    if (neu === null || !neu.trim() || neu.trim() === cur) return;
                    neu = neu.trim().substring(0, 30);
                    textNode.textContent = ' ' + neu;
                    if (neu === origText) { delete labels[key]; } else { labels[key] = neu; }
                    saveLabels(labels);
                });
            });
        });
    }

    // Regelmaessig pruefen
    setInterval(patchLinks, 2000);
    setTimeout(patchLinks, 1000);
    setTimeout(patchLinks, 2500);
})();
