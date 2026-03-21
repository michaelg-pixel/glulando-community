/**
 * glulando — Admin Home Chips Patch v1.1
 * v1.1: KEY auf v3 (passend zu Onboarding v2.0)
 * v1.0: Entfernt redundante Admin-Chips, Onboarding-Key bump
 */
(function(){
    if(typeof BubbleAgent==='undefined') return;

    // --- Admin-Chips entfernen ---
    BubbleAgent.renderHomeChips = function(){
        var el = document.getElementById('ba-home-chips');
        if(!el) return;
        var role = State.user?.role;

        if(role === 'admin' || role === 'superadmin'){
            el.innerHTML = '';
            el.style.display = 'none';
            return;
        }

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

    // --- Onboarding KEY sync (v3 = neue umfassende Tour) ---
    if(typeof BubbleOnboarding !== 'undefined'){
        BubbleOnboarding.KEY = 'ba_onboarded_v3';
    }
})();
