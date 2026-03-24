/**
 * glulando — Bubble Branding Fix v1.0
 * Dauerhafte Loesung: loadCoach liest ALLE Felder in einem API-Call,
 * avatarInner zeigt Branding-Bild im Bubble-Kreis.
 * Ersetzt die fragile Patch-Kette aus bubble-branding-patch.js TEIL 2.
 * 20260324-v001
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// loadCoach komplett ersetzen — EIN API-Call, ALLE Felder
BubbleAgent.loadCoach = async function(){
    try {
        var r = await API.get('/bubble/config');
        if(!r) return;
        if(r.coach_name) this.coach.name = r.coach_name;
        if(r.avatar_url) this.coach.avatar = r.avatar_url;
        if(r.primary_color) this.coach.color = r.primary_color;
        if(r.chat_color) this.coach.chatColor = r.chat_color;
        // Branding-Bild: explizites Feld hat Vorrang, Fallback auf Logo
        if(r.branding_image) this.coach.brandingImage = r.branding_image;
        else if(r.logo_url) this.coach.brandingImage = r.logo_url;
        // Initialen berechnen
        if(this.coach.name){
            var p = this.coach.name.trim().split(/\s+/);
            this.coach.initials = p.length > 1
                ? (p[0][0] + p[p.length-1][0]).toUpperCase()
                : p[0].substring(0,2).toUpperCase();
        }
    } catch(_){}
};

// avatarInner komplett ersetzen — Branding-Bild als Prio 2
BubbleAgent.avatarInner = function(){
    var ini = H.esc(this.coach.initials || 'KI');
    var onerr = ' onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'"';
    var imgStyle = 'width:100%;height:100%;object-fit:cover;border-radius:50%';
    var hiddenIni = '<div class="ba-initials" style="display:none">' + ini + '</div>';
    // 1) Coach-Avatar (Foto) — hoechste Prioritaet
    if(this.coach.avatar){
        return '<img src="' + H.esc(this.coach.avatar) + '" style="' + imgStyle + '"' + onerr + '/>' + hiddenIni;
    }
    // 2) Branding-Bild im Kreis
    if(this.coach.brandingImage){
        return '<img src="' + H.esc(this.coach.brandingImage) + '" style="' + imgStyle + '"' + onerr + '/>' + hiddenIni;
    }
    // 3) Fallback: Initialen oder SVG-Icon
    if(this.coach.initials && this.coach.initials !== 'KI'){
        return '<div class="ba-initials">' + ini + '</div>';
    }
    return '<div class="ba-initials"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="50%" height="50%"><path d="M12 2a7 7 0 00-7 7c0 3 2 5 4 6v3h6v-3c2-1 4-3 4-6a7 7 0 00-7-7z"/><path d="M9 21h6" stroke-linecap="round"/></svg></div>';
};

})();
