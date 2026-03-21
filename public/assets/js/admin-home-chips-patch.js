/**
 * glulando — Admin Home Chips Patch v1.0
 * Entfernt die redundanten Quick-Chips (Webinar, Kurs, Analytics, Members)
 * fuer Admins auf der Bubble-Home — das Widget/Pin-System ersetzt diese.
 * Fuer Members bleiben die Chips erhalten.
 * + Onboarding-Key bumpen damit Tour erneut angezeigt wird.
 */
(function(){
    if(typeof BubbleAgent==='undefined') return;

    // --- Admin-Chips entfernen ---
    BubbleAgent.renderHomeChips = function(){
        var el = document.getElementById('ba-home-chips');
        if(!el) return;
        var role = State.user?.role;

        // Admins: keine Chips — Widgets + Pin-System reicht
        if(role === 'admin' || role === 'superadmin'){
            el.innerHTML = '';
            el.style.display = 'none';
            return;
        }

        // Members: Chips beibehalten
        var chips = [
            {icon:'&#128218;', label:'Kurse',       msg:'Zeig mir meine Kurse'},
            {icon:'&#128101;', label:'Community',    msg:'Community &ouml;ffnen'},
            {icon:'&#128200;', label:'Fortschritt',  msg:'Wie ist mein Fortschritt?'},
            {icon:'&#128161;', label:'Tipp',         msg:'Gib mir einen Tipp'}
        ];
        el.style.display = '';
        el.innerHTML = chips.map(function(c){
            return '<button class="ba-chip" data-msg="' + H.esc(c.msg) + '">' + c.icon + ' ' + c.label + '</button>';
        }).join('');
    };

    // --- Onboarding-Tour Key bumpen (v1 -> v2) damit Tour erneut laeuft ---
    if(typeof BubbleOnboarding !== 'undefined'){
        BubbleOnboarding.KEY = 'ba_onboarded_v2';
    }
})();
