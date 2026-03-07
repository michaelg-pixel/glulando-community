/**
 * Boot-Fix: Re-resolve für spät registrierte Public-Routes
 * Muss als letztes Script geladen werden.
 */
(function() {
    if (!State.token && !State.user) {
        const path = location.pathname;
        if (Router.routes[path] && Router.routes[path].auth === false) {
            Router.resolve();
        }
    }
})();
