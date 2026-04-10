/**
 * glulando.de — Community Bridge Hint Fix v1.0
 * FIX: "Ansehen" Link auf ContentFlow-Seite zeigt auf /dashboard statt /community
 */
(function() {
    // Override HINTS nach dem Bridge-Script
    const check = setInterval(() => {
        const hint = document.getElementById('acb-hint');
        if (!hint) return;
        const link = hint.querySelector('.acb-hint-link');
        if (!link) return;

        // Nur auf /admin/content fixen
        if (location.pathname === '/admin/content' || location.pathname === '/admin/contentflow') {
            link.onclick = function(e) {
                e.preventDefault();
                e.stopPropagation();
                Router.navigate('/dashboard');
            };
        }
    }, 500);

    // Stop checking after 5s
    setTimeout(() => clearInterval(check), 5000);
})();
