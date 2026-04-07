/**
 * member-pages-bunny-fix.js v1.0
 * Fix 1: Layout.hideShell/showShell Guard
 * Fix 2: glVideoEmbed() — Bunny iframe.mediadelivery.net Support
 */
(function() {
    // Fix 1: Layout-Guard — hideShell/showShell sicher machen
    if (typeof Layout !== 'undefined') {
        if (!Layout.hideShell) Layout.hideShell = function() { document.getElementById('shell')?.classList.add('hidden'); document.getElementById('sidebar')?.classList.add('hidden'); };
        if (!Layout.showShell) Layout.showShell = function() { document.getElementById('shell')?.classList.remove('hidden'); document.getElementById('sidebar')?.classList.remove('hidden'); };
    }

    // Fix 2: glVideoEmbed() mit Bunny-Support ueberschreiben
    window.glVideoEmbed = function(url, id) {
        id = id || 'glVideoPlayer';
        if (!url) return '<div style="width:100%;height:46vh;background:#111;display:flex;align-items:center;justify-content:center;color:#555;font-size:14px;">Kein Video verfuegbar</div>';

        // Bunny.net Embed-URL → iframe
        if (url.indexOf('iframe.mediadelivery.net') !== -1 || url.indexOf('mediadelivery.net/embed') !== -1) {
            return '<iframe id="' + id + '" src="' + url + '?autoplay=false&preload=true" loading="lazy" style="border:none;width:100%;height:100%;position:absolute;top:0;left:0;" allow="accelerometer;gyroscope;autoplay;encrypted-media;picture-in-picture" allowfullscreen></iframe>';
        }

        // Vimeo
        var vimeoMatch = url.match(/vimeo\.com\/(?:video\/)?(\d+)/);
        if (vimeoMatch) return '<iframe id="' + id + '" src="https://player.vimeo.com/video/' + vimeoMatch[1] + '?autoplay=0" allow="autoplay;fullscreen;picture-in-picture" allowfullscreen></iframe>';

        // YouTube
        var ytMatch = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]+)/);
        if (ytMatch) return '<iframe id="' + id + '" src="https://www.youtube-nocookie.com/embed/' + ytMatch[1] + '" allow="autoplay;fullscreen;picture-in-picture" allowfullscreen></iframe>';

        // Fallback: HTML5 Video
        return '<video id="' + id + '" playsinline controls src="' + url + '" style="width:100%;height:46vh;display:block;background:#000;"></video>';
    };
})();
