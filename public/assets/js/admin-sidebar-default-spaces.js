/**
 * admin-sidebar-default-spaces.js — Default-Pin für /admin/spaces v1.0
 * Stellt sicher, dass "Spaces" immer in der Admin-Auto-Pin-Sidebar erscheint,
 * auch ohne dass der Admin die Seite vorher besucht hat.
 */
(function () {
    var DEFAULT_ROUTE = '/admin/spaces';
    var FLAG_KEY = 'gl_default_pin_spaces_v1';

    var _boot = setInterval(function () {
        if (typeof State === 'undefined' || !State.user) return;
        if (typeof SidebarAutoPin === 'undefined') return;
        clearInterval(_boot);

        var role = State.user.role;
        if (role !== 'admin' && role !== 'superadmin') return;

        // Nur einmal pro Browser/User automatisch pinnen
        if (localStorage.getItem(FLAG_KEY) === '1') return;

        if (!SidebarAutoPin.isPinned(DEFAULT_ROUTE)) {
            // auto=false damit es nicht als "auto" Badge erscheint
            // und der User es bewusst entfernen kann
            var added = SidebarAutoPin.addPin(DEFAULT_ROUTE, false);
            if (added) {
                localStorage.setItem(FLAG_KEY, '1');
                // Sidebar neu rendern wenn vorhanden
                if (typeof SidebarAutoPin.renderNav === 'function') {
                    setTimeout(function () { SidebarAutoPin.renderNav(); }, 300);
                }
            }
        } else {
            localStorage.setItem(FLAG_KEY, '1');
        }
    }, 100);
})();
