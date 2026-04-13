/**
 * glulando — Admin Credits Redirect v2.0
 * v2.0: Abo-Modell — Admin braucht keine Credits-Seite mehr.
 *       SuperAdmin wird weiterhin zu /superadmin/credits geleitet.
 *       Admins werden auf /admin/home redirected.
 */

if (typeof Router !== 'undefined') {
    Router.add('/admin/credits', async function(_, el) {
        /* SuperAdmin -> spezielle Credits-Verwaltung */
        if (State.user?.role === 'superadmin') {
            Router.navigate('/superadmin/credits', true);
            return;
        }
        /* Admin -> zurueck zu Home (Abo-Modell, keine Credits) */
        Router.navigate('/admin/home', true);
    }, { auth: true, admin: true });
}
