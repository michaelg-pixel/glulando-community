/**
 * glulando.de — Content Multi-Upload Patch v1.0
 * Erweitert ContentRepurpose um Multi-File Upload
 * Mehrere Bilder → automatisch Carousel erkennen
 * REGEL: < 300 Zeilen
 */

(function() {
    if (!window.ContentRepurpose) return;

    const origShowUpload = window.ContentRepurpose._showUpload.bind(window.ContentRepurpose);
    const origHandleFiles = window.ContentRepurpose._handleFiles.bind(window.ContentRepurpose);

    window.ContentRepurpose._files = [];
    window.ContentRepurpose._previewUrls = [];

    window.ContentRepurpose._showUpload = function() {
        origShowUpload();
        // Enable multiple file selection
        const inp = document.getElementById('crp-file');
        if (inp) inp.setAttribute('multiple', 'multiple');
    };

    window.ContentRepurpose._handleFiles = function(fileList) {
        const files = Array.from(fileList);
        const maxSize = 100 * 1024 * 1024;

        // Single file → original flow
        if (files.length === 1) {
            this._files = [files[0]];
            origHandleFiles(fileList);
            return;
        }

        // Multi-file → check all are images
        const allImages = files.every(f => f.type.startsWith('image'));
        if (!allImages) {
            Toast.error('Multi-Upload nur f\u00fcr Bilder. Videos einzeln hochladen.');
            return;
        }
        if (files.length > 10) {
            Toast.error('Max 10 Bilder');
            return;
        }

        const oversized = files.find(f => f.size > maxSize);
        if (oversized) { Toast.error('Max 100MB pro Datei'); return; }

        this._files = files;
        this._previewUrls = files.map(f => URL.createObjectURL(f));

        const prev = document.getElementById('crp-preview');
        prev.style.display = 'block';

        const thumbs = this._previewUrls.map((url, i) => `
            <div style="position:relative;width:72px;height:72px;flex-shrink:0;">
                <img src="${url}" style="width:100%;height:100%;object-fit:cover;border-radius:8px;">
                <div style="position:absolute;bottom:2px;right:2px;background:rgba(0,0,0,.6);color:#fff;border-radius:4px;padding:1px 5px;font-size:10px;">${i+1}</div>
            </div>`).join('');

        const totalMB = (files.reduce((s, f) => s + f.size, 0) / 1024 / 1024).toFixed(1);

        prev.innerHTML = `
        <div style="background:var(--bg-secondary);border-radius:10px;padding:12px;">
            <div class="flex gap-2 mb-2" style="overflow-x:auto;padding-bottom:4px;">${thumbs}</div>
            <div class="flex justify-between items-center">
                <div><div class="font-semibold text-sm">\uD83D\uDCDA ${files.length} Bilder \u2022 ${totalMB} MB</div>
                <div class="text-xs" style="color:var(--success);">\u2192 Wird automatisch als Carousel erkannt</div></div>
                <button class="btn btn-ghost btn-sm" onclick="ContentRepurpose._clearFiles()">\uD83D\uDDD1\uFE0F</button>
            </div>
        </div>`;

        document.getElementById('crp-drop').style.display = 'none';
        document.getElementById('crp-analyze-wrap').style.display = 'block';
    };

    window.ContentRepurpose._clearFiles = function() {
        this._files = [];
        this._previewUrls.forEach(u => URL.revokeObjectURL(u));
        this._previewUrls = [];
        this._clearFile();
    };

    // Override analyze for multi-upload
    const origDoAnalyze = window.ContentRepurpose._doAnalyze.bind(window.ContentRepurpose);

    window.ContentRepurpose._doAnalyze = async function() {
        if (!this._files || this._files.length <= 1) {
            return origDoAnalyze();
        }

        // Multi-file carousel flow
        const btn = document.getElementById('crp-analyze');
        const prog = document.getElementById('crp-progress');
        const progTxt = document.getElementById('crp-prog-text');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        prog.style.display = 'block';

        // Upload all files
        const uploadedUrls = [];
        for (let i = 0; i < this._files.length; i++) {
            progTxt.textContent = `\u2B06\uFE0F Bild ${i+1}/${this._files.length} wird hochgeladen...`;
            const fd = new FormData();
            fd.append('file', this._files[i]);
            fd.append('purpose', 'repurpose');

            try {
                const uploadRes = await fetch('/api/v1/admin/upload/media', {
                    method: 'POST', body: fd,
                    headers: { 'Authorization': 'Bearer ' + (State.token || localStorage.getItem('token')) }
                });
                const upload = await uploadRes.json();
                if (upload?.url) uploadedUrls.push(upload.url);
            } catch (err) {
                console.error('Upload error:', err);
            }
        }

        if (uploadedUrls.length < 2) {
            Toast.error('Upload fehlgeschlagen');
            btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI analysieren lassen (1 Cr)';
            prog.style.display = 'none';
            return;
        }

        // KI-Analyse
        progTxt.textContent = '\uD83E\uDDE0 KI analysiert ' + uploadedUrls.length + ' Bilder...';
        const analysis = await API.post('/admin/content/repurpose/analyze', {
            media_url: uploadedUrls[0],
            media_type: 'image',
            filename: this._files[0].name,
            multi_urls: uploadedUrls
        });

        prog.style.display = 'none';
        if (!analysis?.suggestions) {
            Toast.error('Analyse fehlgeschlagen');
            btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI analysieren lassen (1 Cr)';
            return;
        }

        // Force carousel as first suggestion
        this._analysis = {
            ...analysis,
            media_url: uploadedUrls[0],
            media_type: 'image',
            multi_urls: uploadedUrls,
        };

        // Add carousel-specific suggestion at top
        if (!this._analysis.suggestions.find(s => s.action === 'multi_carousel')) {
            this._analysis.suggestions.unshift({
                action: 'multi_carousel',
                icon: '\uD83D\uDCDA',
                title: 'Carousel aus ' + uploadedUrls.length + ' Bildern',
                description: 'Alle hochgeladenen Bilder als Carousel-Post mit KI-Caption und Hashtags',
                format: '1080x1080 (1:1)',
                credits: 2,
            });
        }

        this._showOptions();
    };
})();
