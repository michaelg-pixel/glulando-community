/**
 * member-push-optin-guard-patch.js v1.0 (23.07.2026)
 *
 * BUGFIX: Ueber einen Empfehlungslink geworbene Member bekamen "Push
 * aktiviert +X Punkte", obwohl sie die Push-Checkbox im Registrierungs-
 * formular NICHT gesetzt hatten. Der Soft-Ask-Banner erschien nie.
 *
 * Ursache:
 *   member-push-reward-patch.js v1.1 entscheidet allein anhand von
 *   Notification.permission === 'granted'. Die Permission haengt aber an
 *   der ORIGIN (community.glulando.de), nicht am User. Hatte der Browser
 *   die Community-URL frueher schon einmal offen (z.B. beim Klick auf den
 *   Ref-Link) und Push erlaubt, stand die Permission fuer den frisch
 *   registrierten Member bereits auf 'granted'
 *     -> autoAwardTick() feuerte sofort /push/reward-optin
 *     -> Punkte trotz fehlendem Opt-in
 *     -> Banner wurde unterdrueckt, weil Permission != 'default'
 *   Beim DS24-Kauf trat das nicht auf, weil dort die Origin-Permission
 *   frisch auf 'default' stand.
 *
 * Fix (rein additiv, kein Eingriff in die Basisdatei):
 *   1) Auto-Award wird geblockt, solange der User kein serverseitiges
 *      push_optin hat UND keine aktive Subscription existiert. Der
 *      Award-Pfad ueber den Banner-Klick bleibt unveraendert erlaubt.
 *   2) Ist die Permission 'granted', aber es existiert KEINE Subscription,
 *      wird der Soft-Ask-Banner wieder freigegeben (Flag zuruecksetzen),
 *      damit der Member die Aktivierung bewusst bestaetigen kann.
 *
 * Laedt NACH member-push-reward-patch.js.
 */
(function () {
'use strict';

if (!('Notification' in window)) return;
if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;

var LS_PREFIX = 'gl_push_reward_done_';
var LS_ASKED  = 'gl_push_asked';
var _guardDone = false;

function userId() {
    try {
        return (typeof State !== 'undefined' && State.user && State.user.id)
            ? State.user.id : 0;
    } catch (e) { return 0; }
}

function isMember() {
    try {
        return typeof State !== 'undefined' && State.user &&
            (State.user.role === 'member' || State.user.role === 'free');
    } catch (e) { return false; }
}

/** Aktive Push-Subscription im Browser? */
async function hasLocalSubscription() {
    try {
        var reg = await navigator.serviceWorker.getRegistration('/');
        if (!reg) return false;
        var sub = await reg.pushManager.getSubscription();
        return !!sub;
    } catch (e) { return false; }
}

/**
 * Blockt den Auto-Award, indem der localStorage-Guard von
 * member-push-reward-patch.js vorsorglich gesetzt wird. Der Banner-Klick-
 * Pfad (watchYesClick -> pollThenAward) ignoriert diesen Guard bewusst,
 * bleibt also funktionsfaehig.
 */
function blockAutoAward(uid) {
    try { localStorage.setItem(LS_PREFIX + uid, '1'); } catch (e) {}
}

/** Gibt den Soft-Ask-Banner wieder frei. */
function reopenSoftAsk() {
    try { localStorage.removeItem(LS_ASKED); } catch (e) {}
}

async function runGuard() {
    if (_guardDone) return;
    if (!isMember()) return;

    var uid = userId();
    if (!uid) return;

    _guardDone = true;

    var hasSub = await hasLocalSubscription();

    // Fall A: Permission granted, aber KEINE Subscription
    //   -> User hat Push nie bewusst fuer diesen Account aktiviert.
    //      Auto-Award blocken, Banner wieder anbieten.
    if (Notification.permission === 'granted' && !hasSub) {
        blockAutoAward(uid);
        reopenSoftAsk();
        return;
    }

    // Fall B: Keine Permission -> nichts zu tun, Banner laeuft normal.
    if (Notification.permission !== 'granted') return;

    // Fall C: Permission granted UND Subscription vorhanden.
    //   Serverseitig gegenpruefen: nur wenn der Member ein echtes
    //   push_optin hat, darf der Auto-Award laufen. Sonst blocken —
    //   die Subscription kann aus einer fremden/aelteren Session der
    //   gleichen Origin stammen.
    try {
        if (typeof API === 'undefined' || !API.get) return;
        var r = await API.get('/push/optin-status');
        // Endpoint (noch) nicht vorhanden -> konservativ nichts blocken,
        // damit bestehende, korrekte Opt-ins weiter Punkte bekommen.
        if (!r || typeof r.opted_in === 'undefined') return;
        if (!r.opted_in) blockAutoAward(uid);
    } catch (e) { /* fail-silent */ }
}

// State.user ist beim Boot evtl. noch nicht da -> kurz pollen.
var tries = 0;
var t = setInterval(function () {
    tries++;
    if (tries > 40 || _guardDone) { clearInterval(t); return; }
    if (userId()) { clearInterval(t); runGuard(); }
}, 400);

window.__glPushOptinGuard = '1.0';
})();
