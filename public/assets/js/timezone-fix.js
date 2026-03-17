/**
 * glulando — Timezone Fix Patch v1.0
 * Fix: H.ago() behandelt DB-Datumsstrings als UTC statt Lokalzeit
 * MySQL speichert UTC, aber "2026-03-17 14:59:10" wird von JS als Lokalzeit geparst
 */
(function(){
    const origAgo = H.ago.bind(H);

    H.ago = function(date) {
        if (!date) return '-';
        // Wenn kein Z/Offset am Ende, als UTC behandeln
        let d = String(date);
        if (d.length >= 19 && !d.endsWith('Z') && !/[+-]\d{2}:\d{2}$/.test(d)) {
            d = d.replace(' ', 'T') + 'Z';
        }
        const s = Math.floor((Date.now() - new Date(d)) / 1000);
        if (s < 0) return 'gerade eben';
        if (s < 60) return 'gerade eben';
        if (s < 3600) return Math.floor(s / 60) + ' Min.';
        if (s < 86400) return Math.floor(s / 3600) + ' Std.';
        if (s < 604800) return Math.floor(s / 86400) + ' Tage';
        return new Date(d).toLocaleDateString('de-DE');
    };
})();
