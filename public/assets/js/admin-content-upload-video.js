/**
 * glulando.de — Content Upload Video Patch v1.2
 * Extends ContentRepurpose to accept video uploads (MP4, MOV, WEBM)
 * Works with ContentVideoText for animated text overlay on videos
 */

(function() {
    if (!window.ContentRepurpose) return;

    const origOpen = window.ContentRepurpose.open.bind(window.ContentRepurpose);

    window.ContentRepurpose.open = function() {
        origOpen();

        setTimeout(() => {
            const inp = document.getElementById('crp-file');
            if (inp) inp.setAttribute('accept', 'image/*,video/mp4,video/webm,video/quicktime,video/x-m4v');

            const ov = document.getElementById('crp-ov');
            if (ov) {
                const sub = ov.querySelector('.text-xs.text-muted');
                if (sub && sub.textContent.includes('Bild hochladen')) {
                    sub.textContent = 'Bild oder Video hochladen \u2192 Text + Animation';
                }
            }

            const drop = document.getElementById('crp-drop');
            if (drop) {
                const hint = drop.querySelector('.text-xs');
                if (hint) hint.textContent = 'PNG, JPG, WEBP, MP4, MOV, WEBM \u2022 max 100MB';
                const title = drop.querySelector('[style*="font-size:16px"]');
                if (title) title.textContent = 'Bild oder Video hochladen';
                const icon = drop.querySelector('[style*="font-size:40px"]');
                if (icon) icon.textContent = '\uD83D\uDCF7';
            }
        }, 50);
    };

    window.ContentRepurpose._onFile = function(file) {
        if (file.size > 100 * 1024 * 1024) { Toast.error('Max 100MB'); return; }

        const isImage = file.type.startsWith('image');
        const isVideo = file.type.startsWith('video') ||
            /\.(mp4|mov|webm|m4v)$/i.test(file.name);

        if (!isImage && !isVideo) {
            Toast.error('Nur Bilder oder Videos (MP4, MOV, WEBM)');
            return;
        }

        this._file = file;
        this._previewUrl = URL.createObjectURL(file);
        document.getElementById('crp-ov')?.remove();

        if (isVideo && window.ContentVideoText) {
            // Blob URLs have no extension — call video editor directly
            ContentVideoText.open(this._previewUrl);
        } else if (window.ContentTextEditor) {
            window.ContentTextEditor.open(this._previewUrl);
        } else {
            Toast.error('Text-Editor nicht geladen');
        }
    };
})();
