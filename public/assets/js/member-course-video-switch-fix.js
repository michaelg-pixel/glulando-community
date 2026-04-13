/**
 * member-course-video-switch-fix.js v1.0
 * FIX: Video-Wechsel bricht wenn ein Video keine URL hat.
 * glVideoEmbed('') liefert ein <div> statt <iframe>,
 * danach findet querySelector('video, iframe') nichts mehr.
 * Loesung: Immer das erste Kind vor der Topbar ersetzen.
 */
(function() {
    // Warte bis der Course Player existiert
    function patch() {
        var items = document.querySelectorAll('.gl-sidebar-item');
        if (!items.length) return;

        items.forEach(function(item) {
            // Alten Listener entfernen (Clone-Trick)
            var clone = item.cloneNode(true);
            item.parentNode.replaceChild(clone, item);

            clone.addEventListener('click', function() {
                var wrap = document.querySelector('.gl-video-wrap');
                if (!wrap) return;

                // Alle Sidebar-Items deaktivieren
                document.querySelectorAll('.gl-sidebar-item').forEach(function(s) {
                    s.classList.remove('active');
                    var dot = s.querySelector('.dot');
                    if (dot) dot.remove();
                });
                clone.classList.add('active');
                clone.insertAdjacentHTML('afterbegin', '<span class="dot"></span>');

                var url = clone.dataset.url || '';
                var vId = clone.dataset.id || '';
                var title = clone.dataset.title || '';

                // FIX: Erstes Element vor der Topbar finden (video, iframe ODER div)
                var topbar = wrap.querySelector('.gl-video-topbar');
                var current = null;
                for (var i = 0; i < wrap.children.length; i++) {
                    if (wrap.children[i] !== topbar) { current = wrap.children[i]; break; }
                }

                if (current && typeof glVideoEmbed === 'function') {
                    var html = glVideoEmbed(url, 'glVideoPlayer');
                    var tmp = document.createElement('div');
                    tmp.innerHTML = html;
                    if (tmp.firstElementChild) {
                        current.replaceWith(tmp.firstElementChild);
                    }
                }

                // Titel + Dataset aktualisieren
                var tEl = document.getElementById('glLessonTitle');
                var root = document.getElementById('gl-course-player');
                if (tEl) tEl.textContent = title;
                if (root) {
                    root.dataset.videoId = vId;
                    root.dataset.videoUrl = url;
                    root.dataset.title = title;
                }
            });
        });

        // Next-Button neu binden
        var nextBtn = document.getElementById('glNextBtn');
        if (nextBtn) {
            var newNext = nextBtn.cloneNode(true);
            nextBtn.parentNode.replaceChild(newNext, nextBtn);
            newNext.addEventListener('click', function() {
                var active = document.querySelector('.gl-sidebar-item.active');
                var next = active ? active.nextElementSibling : null;
                if (next && next.classList.contains('gl-sidebar-item')) next.click();
            });
        }
    }

    // Patch ausfuehren sobald Player existiert
    var _checkCount = 0;
    var _check = setInterval(function() {
        if (document.getElementById('gl-course-player')) { clearInterval(_check); patch(); }
        if (++_checkCount > 50) clearInterval(_check);
    }, 300);

    // Auch bei SPA-Navigation
    var _origResolve = Router.resolve;
    if (_origResolve) {
        Router.resolve = async function() {
            await _origResolve.apply(this, arguments);
            if (location.pathname.match(/^\/courses\/\d+$/)) {
                setTimeout(patch, 500);
            }
        };
    }
})();
