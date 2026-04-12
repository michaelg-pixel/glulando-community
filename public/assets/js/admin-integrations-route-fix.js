/**
 * admin-integrations-route-fix.js — Route-Fix v1.0
 * FIX: Route /admin/integrations war faelschlich auf superadmin: true
 * gesetzt. Admins (Coaches) brauchen Zugriff auf ihre eigenen API-Keys.
 * Spaetere Router.add() Calls ueberschreiben fruehere.
 */
Router.add('/admin/integrations', PageAdminIntegrations, { auth: true, admin: true });
Router.add('/superadmin/integrations', function(_, el) { Router.navigate('/admin/integrations', true); }, { auth: true, admin: true });
