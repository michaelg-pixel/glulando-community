/**
 * glulando — Branding Upload Fix v1.0
 * Fixes: d?.error → d?.message, adds try-catch for non-JSON responses
 * 20260324-v001
 */
(function(){
  document.addEventListener('click', function(e){
    const btn = e.target.closest('.br-upload');
    if (!btn) return;
    // Only on branding page
    if (!document.querySelector('.br-tab[data-tab="design"]')) return;

    e.stopImmediatePropagation();

    const field = btn.dataset.field;
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.accept = 'image/*';

    inp.onchange = async () => {
      const file = inp.files[0];
      if (!file) return;

      // Client-side size check
      if (file.size > 5 * 1024 * 1024) {
        Toast.error('Max. 5 MB erlaubt');
        return;
      }

      const fd = new FormData();
      fd.append('file', file);
      fd.append('purpose', 'branding');
      btn.disabled = true;
      btn.textContent = '...';

      try {
        const res = await fetch(API.base + '/admin/upload/image', {
          method: 'POST',
          headers: { 'Authorization': 'Bearer ' + State.token },
          body: fd
        });

        let d;
        try { d = await res.json(); } catch (_) {
          btn.disabled = false;
          btn.textContent = 'Upload';
          Toast.error('Server-Fehler (HTTP ' + res.status + ')');
          return;
        }

        btn.disabled = false;
        btn.textContent = 'Upload';

        if (d?.data?.url) {
          let target;
          if (field === 'loginbg') target = 'br-loginbg';
          else if (field === 'pb-image') target = 'pb-image-url';
          else target = 'br-' + field;

          const el = document.getElementById(target);
          if (el) {
            el.value = d.data.url;
            el.dispatchEvent(new Event('input', { bubbles: true }));
          }

          // Show thumbnail for logo
          if (field === 'logo') {
            const existing = btn.closest('.form-group')?.querySelector('.br-logo-thumb');
            if (existing) existing.src = d.data.url;
            else {
              const img = document.createElement('img');
              img.className = 'br-logo-thumb';
              img.src = d.data.url;
              img.style.cssText = 'max-height:40px;border-radius:6px;margin-top:6px;display:block;';
              btn.closest('.form-group')?.appendChild(img);
            }
          }

          Toast.success('Hochgeladen!');
        } else {
          Toast.error(d?.message || 'Upload fehlgeschlagen');
        }
      } catch (err) {
        btn.disabled = false;
        btn.textContent = 'Upload';
        Toast.error('Upload-Fehler: ' + (err.message || 'Netzwerkfehler'));
      }
    };

    inp.click();
  }, true); // capture phase — fires before original handler
})();
