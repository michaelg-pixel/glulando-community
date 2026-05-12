<?php
/**
 * Public Testimonials Page v1.0
 * Standalone-View — wird via /testimonials von index.php geladen.
 * Mobile-first, nutzt Marketing-Layout (Header + Footer + Cookie-Banner).
 */
$db = \Glulando\Core\Database::getInstance();

// Erklär-Video URL & Text aus platform_settings holen (im SuperAdmin pflegbar)
$videoUrlRow  = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'testimonials_explainer_video_url'");
$videoTextRow = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'testimonials_explainer_text'");
$videoUrl  = trim($videoUrlRow->value ?? '');
$videoText = trim($videoTextRow->value ?? '');

// YouTube/Vimeo Embed-URL umwandeln
$embedUrl = '';
if ($videoUrl) {
  if (preg_match('#youtube\.com/watch\?v=([\w-]+)#', $videoUrl, $m) || preg_match('#youtu\.be/([\w-]+)#', $videoUrl, $m)) {
    $embedUrl = 'https://www.youtube.com/embed/' . $m[1];
  } elseif (preg_match('#vimeo\.com/(\d+)#', $videoUrl, $m)) {
    $embedUrl = 'https://player.vimeo.com/video/' . $m[1];
  } elseif (preg_match('#(bunnycdn|bunny\.net|wistia|loom)#', $videoUrl)) {
    $embedUrl = $videoUrl;
  }
}

$meta = [
  'title'       => 'Testimonial geben &middot; Glulando',
  'description' => 'Teile deine Erfahrung mit Glulando und erhalte einen Lifetime-Account geschenkt.',
  'canonical'   => 'https://glulando.de/testimonials',
  'active'      => '',
];
require __DIR__ . '/marketing/_layout-start.php';
?>

<style>
.tm-hero{padding:60px 0 30px;text-align:center}
.tm-hero h1{margin-bottom:14px}
.tm-hero .lead{margin:0 auto 24px}
.tm-video-wrap{max-width:760px;margin:0 auto 30px;border-radius:16px;overflow:hidden;background:var(--surface);aspect-ratio:16/9;border:1px solid var(--border)}
.tm-video-wrap iframe{width:100%;height:100%;border:0;display:block}
.tm-video-placeholder{display:flex;align-items:center;justify-content:center;height:100%;color:var(--mute);font-size:14px;text-align:center;padding:20px}

.tm-scripts{max-width:820px;margin:0 auto 30px}
.tm-script{background:#fff;border:1px solid var(--border);border-radius:12px;margin-bottom:10px;overflow:hidden}
.tm-script summary{padding:16px 20px;cursor:pointer;font-weight:600;font-size:15px;color:var(--ink);list-style:none;display:flex;justify-content:space-between;align-items:center;gap:10px}
.tm-script summary::-webkit-details-marker{display:none}
.tm-script summary::after{content:"+";color:var(--gold-2);font-size:22px;font-weight:300;flex-shrink:0}
.tm-script[open] summary::after{content:"−"}
.tm-script .tm-script-body{padding:0 20px 18px;font-size:14.5px;line-height:1.7;color:var(--ink-2);white-space:pre-line}
.tm-script .tm-script-body strong{color:#8a6a1f}

.tm-form-wrap{max-width:680px;margin:0 auto;background:#fff;border:1px solid var(--border);border-radius:18px;padding:30px;box-shadow:var(--shadow)}
.tm-form-wrap h2{font-size:1.6rem;margin-bottom:8px}
.tm-form-wrap .tm-sub{color:var(--mute);font-size:14.5px;margin-bottom:24px}
.tm-field{margin-bottom:16px}
.tm-field label{display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:var(--ink-2)}
.tm-field input[type=text],.tm-field input[type=email],.tm-field input[type=tel],.tm-field input[type=url],.tm-field select,.tm-field textarea{width:100%;padding:12px 14px;border:1px solid var(--border-2);border-radius:10px;font-size:15px;font-family:inherit;background:#fff;color:var(--ink);transition:border-color .15s}
.tm-field input:focus,.tm-field select:focus,.tm-field textarea:focus{outline:none;border-color:var(--gold-2)}
.tm-field textarea{min-height:80px;resize:vertical}
.tm-field-row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
@media(max-width:540px){.tm-field-row{grid-template-columns:1fr}}

.tm-tabs{display:flex;gap:6px;background:var(--surface);padding:4px;border-radius:10px;margin-bottom:10px}
.tm-tab{flex:1;padding:9px 10px;border-radius:7px;text-align:center;font-size:13px;font-weight:600;cursor:pointer;color:var(--mute);transition:all .15s}
.tm-tab.active{background:#fff;color:var(--ink);box-shadow:0 1px 3px rgba(0,0,0,.06)}

.tm-upload-zone{border:2px dashed var(--border-2);border-radius:12px;padding:24px;text-align:center;background:var(--bg-2);cursor:pointer;transition:all .15s}
.tm-upload-zone:hover,.tm-upload-zone.drag{border-color:var(--gold);background:var(--gold-bg)}
.tm-upload-zone svg{width:36px;height:36px;color:var(--gold-2);margin:0 auto 10px}
.tm-upload-zone .tm-up-title{font-weight:600;font-size:15px;color:var(--ink);margin-bottom:4px}
.tm-upload-zone .tm-up-hint{font-size:12.5px;color:var(--mute)}
.tm-upload-file{display:none;align-items:center;gap:10px;padding:12px 14px;background:#fff;border:1px solid var(--border);border-radius:10px;margin-top:10px;font-size:13.5px}
.tm-upload-file.show{display:flex}
.tm-upload-file .tm-up-name{flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--ink)}
.tm-upload-file .tm-up-rm{color:#c44;cursor:pointer;font-weight:600}
.tm-progress{display:none;width:100%;height:8px;background:var(--surface);border-radius:4px;margin-top:10px;overflow:hidden}
.tm-progress.show{display:block}
.tm-progress-bar{height:100%;background:var(--gold);width:0%;transition:width .15s}
.tm-progress-text{font-size:12px;color:var(--mute);margin-top:6px;text-align:center}

.tm-consent{display:flex;gap:12px;align-items:flex-start;padding:14px;background:var(--gold-bg);border:1px solid var(--gold);border-radius:12px;margin:20px 0;font-size:13.5px;line-height:1.55;color:var(--ink-2)}
.tm-consent input{margin-top:2px;width:18px;height:18px;flex-shrink:0;accent-color:var(--gold-2);cursor:pointer}
.tm-consent label{cursor:pointer}

.tm-submit{width:100%;padding:16px;background:var(--gold);color:var(--ink);border:none;border-radius:12px;font-size:16px;font-weight:700;cursor:pointer;transition:all .2s}
.tm-submit:hover:not(:disabled){background:var(--gold-2);transform:translateY(-1px)}
.tm-submit:disabled{opacity:.5;cursor:not-allowed}

.tm-success{display:none;text-align:center;padding:30px 20px;background:#e8f5ec;border:1px solid #a8d8be;border-radius:14px;color:#1a6c47;font-size:15px}
.tm-success.show{display:block}
.tm-success .tm-suc-icon{width:54px;height:54px;border-radius:50%;background:#1a8c63;color:#fff;display:grid;place-items:center;margin:0 auto 14px;font-size:28px}
.tm-error{color:#c44;font-size:13.5px;margin-top:10px;display:none}
.tm-error.show{display:block}
</style>

<section class="tm-hero">
  <div class="container">
    <span class="eyebrow"><span class="dot"></span>Teile deine Erfahrung</span>
    <h1>Gib uns dein <span class="gold-grad">Testimonial</span></h1>
    <p class="lead"><?= htmlspecialchars($videoText ?: 'Drehe ein kurzes ehrliches Video und teile deine Erfahrung mit Glulando.') ?></p>
  </div>
</section>

<section style="padding:0 0 60px">
  <div class="container">
    <?php if ($embedUrl): ?>
      <div class="tm-video-wrap" data-reveal>
        <iframe src="<?= htmlspecialchars($embedUrl) ?>" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen loading="lazy"></iframe>
      </div>
    <?php endif; ?>

    <div class="tm-scripts" data-reveal>
      <h2 style="text-align:center;font-size:1.4rem;margin-bottom:8px">5 Vorlagen für dein Video</h2>
      <p style="text-align:center;color:var(--mute);font-size:14px;margin-bottom:18px">Wähle eine Vorlage, die zu dir passt – oder kombiniere Elemente daraus. Wichtig: Erwähne <strong>Glulando</strong> und sprich frei.</p>
      <?php require __DIR__ . '/_testimonials-scripts.php'; ?>
    </div>

    <div class="tm-form-wrap" id="tmFormWrap" data-reveal>
      <h2>Dein Testimonial einreichen</h2>
      <p class="tm-sub">Pflichtfelder sind mit * markiert. Nach Eingang melden wir uns persönlich bei dir.</p>

      <form id="tmForm" enctype="multipart/form-data">
        <div class="tm-field-row">
          <div class="tm-field">
            <label for="tmName">Name *</label>
            <input type="text" id="tmName" name="name" required maxlength="150" autocomplete="name">
          </div>
          <div class="tm-field">
            <label for="tmEmail">E-Mail *</label>
            <input type="email" id="tmEmail" name="email" required maxlength="255" autocomplete="email">
          </div>
        </div>
        <div class="tm-field-row">
          <div class="tm-field">
            <label for="tmPhone">Telefon (optional)</label>
            <input type="tel" id="tmPhone" name="phone" maxlength="50" autocomplete="tel">
          </div>
          <div class="tm-field">
            <label for="tmCity">Stadt (optional)</label>
            <input type="text" id="tmCity" name="city" maxlength="120">
          </div>
        </div>
        <div class="tm-field">
          <label for="tmScript">Welche Vorlage nutzt du? (optional)</label>
          <select id="tmScript" name="selected_script">
            <option value="">— bitte wählen —</option>
            <option value="1">Vorlage 1 — Einsteiger ohne Vorkenntnisse</option>
            <option value="2">Vorlage 2 — Coach / Experte</option>
            <option value="3">Vorlage 3 — Online-Marketer</option>
            <option value="4">Vorlage 4 — Skeptiker</option>
            <option value="5">Vorlage 5 — Vielbeschäftigte</option>
          </select>
        </div>

        <div class="tm-field">
          <label>Dein Video *</label>
          <div class="tm-tabs">
            <div class="tm-tab active" data-tab="upload">📤 Direkt hochladen</div>
            <div class="tm-tab" data-tab="url">🔗 Link einfügen</div>
          </div>

          <div id="tmTabUpload">
            <div class="tm-upload-zone" id="tmDropZone">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
              <div class="tm-up-title">Video auswählen oder hierher ziehen</div>
              <div class="tm-up-hint">MP4, MOV, WEBM &middot; max. 200 MB</div>
              <input type="file" id="tmFile" accept="video/mp4,video/quicktime,video/webm,video/x-m4v" style="display:none">
            </div>
            <div class="tm-upload-file" id="tmFileBox">
              <span>📹</span>
              <span class="tm-up-name" id="tmFileName"></span>
              <span class="tm-up-rm" id="tmFileRm">Entfernen</span>
            </div>
            <div class="tm-progress" id="tmProgress"><div class="tm-progress-bar" id="tmProgressBar"></div></div>
            <div class="tm-progress-text" id="tmProgressText"></div>
          </div>

          <div id="tmTabUrl" style="display:none">
            <input type="url" id="tmVideoUrl" name="video_url" placeholder="https://youtu.be/... oder https://vimeo.com/... oder Bunny / Wistia / Loom / Drive">
          </div>
        </div>

        <div class="tm-field">
          <label for="tmMessage">Möchtest du uns noch etwas mitteilen? (optional)</label>
          <textarea id="tmMessage" name="message" maxlength="2000"></textarea>
        </div>

        <div class="tm-consent">
          <input type="checkbox" id="tmConsent" name="consent_advertising" required>
          <label for="tmConsent"><strong>Ich bin damit einverstanden,</strong> dass mein Video, mein Vor- und Nachname sowie meine Stadt von Glulando (Michael Gluska) zeitlich unbefristet, weltweit und in allen Medien (Website, Social Media, Werbeanzeigen, Verkaufsseiten, Newsletter) zu Werbe- und Marketingzwecken verwendet werden dürfen. Diese Einwilligung kann ich jederzeit per E-Mail an <a href="mailto:info@glulando.de" style="color:#8a6a1f;font-weight:600">info@glulando.de</a> mit Wirkung für die Zukunft widerrufen.</label>
        </div>

        <button type="submit" class="tm-submit" id="tmSubmit">Testimonial einreichen</button>
        <div class="tm-error" id="tmError"></div>
      </form>

      <div class="tm-success" id="tmSuccess">
        <div class="tm-suc-icon">✓</div>
        <h3 style="font-size:1.3rem;margin-bottom:6px;color:#1a6c47">Danke für dein Testimonial!</h3>
        <p>Wir haben deine Einreichung erhalten und melden uns innerhalb der nächsten 24 Stunden persönlich bei dir, um deinen Lifetime-Account einzurichten.</p>
      </div>
    </div>
  </div>
</section>

<script>
(function(){
  const $=(s)=>document.querySelector(s);
  let mode='upload',file=null;

  // Tabs
  document.querySelectorAll('.tm-tab').forEach(t=>t.addEventListener('click',()=>{
    document.querySelectorAll('.tm-tab').forEach(x=>x.classList.remove('active'));
    t.classList.add('active');mode=t.dataset.tab;
    $('#tmTabUpload').style.display=mode==='upload'?'block':'none';
    $('#tmTabUrl').style.display=mode==='url'?'block':'none';
  }));

  // Drag & Drop + File-Input
  const dz=$('#tmDropZone'),fi=$('#tmFile'),fb=$('#tmFileBox'),fn=$('#tmFileName');
  dz.addEventListener('click',()=>fi.click());
  ['dragover','dragenter'].forEach(e=>dz.addEventListener(e,(ev)=>{ev.preventDefault();dz.classList.add('drag')}));
  ['dragleave','drop'].forEach(e=>dz.addEventListener(e,(ev)=>{ev.preventDefault();dz.classList.remove('drag')}));
  dz.addEventListener('drop',(e)=>{if(e.dataTransfer.files[0])setFile(e.dataTransfer.files[0])});
  fi.addEventListener('change',()=>{if(fi.files[0])setFile(fi.files[0])});
  $('#tmFileRm').addEventListener('click',()=>{file=null;fi.value='';fb.classList.remove('show')});
  function setFile(f){
    if(f.size>200*1024*1024){alert('Datei zu groß. Max 200 MB. Nutze die Link-Option für größere Videos.');return}
    file=f;fn.textContent=f.name+' ('+(f.size/1024/1024).toFixed(1)+' MB)';fb.classList.add('show');
  }

  // Submit
  $('#tmForm').addEventListener('submit',(e)=>{
    e.preventDefault();
    const err=$('#tmError');err.classList.remove('show');
    if(!$('#tmConsent').checked){err.textContent='Bitte die Einwilligung zur Werbenutzung bestätigen.';err.classList.add('show');return}
    if(mode==='upload'&&!file){err.textContent='Bitte ein Video auswählen oder zur Link-Option wechseln.';err.classList.add('show');return}
    if(mode==='url'&&!$('#tmVideoUrl').value.trim()){err.textContent='Bitte einen Video-Link einfügen oder Datei hochladen.';err.classList.add('show');return}

    const btn=$('#tmSubmit');btn.disabled=true;btn.textContent='Wird übertragen…';
    const fd=new FormData();
    ['name','email','phone','city','message'].forEach(k=>fd.append(k,$('#tm'+k.charAt(0).toUpperCase()+k.slice(1)).value));
    fd.append('selected_script',$('#tmScript').value);
    fd.append('consent_advertising','1');
    fd.append('consent_text',$('.tm-consent label').innerText);
    if(mode==='upload'){fd.append('video',file)}else{fd.append('video_url',$('#tmVideoUrl').value)}

    const xhr=new XMLHttpRequest();
    xhr.open('POST','/api/v1/testimonials/submit');
    if(mode==='upload'){
      const pr=$('#tmProgress'),bar=$('#tmProgressBar'),txt=$('#tmProgressText');pr.classList.add('show');
      xhr.upload.addEventListener('progress',(ev)=>{
        if(ev.lengthComputable){const pct=Math.round(ev.loaded/ev.total*100);bar.style.width=pct+'%';txt.textContent=pct+'% übertragen ('+(ev.loaded/1024/1024).toFixed(1)+' / '+(ev.total/1024/1024).toFixed(1)+' MB)'}
      });
    }
    xhr.onload=()=>{
      btn.disabled=false;btn.textContent='Testimonial einreichen';
      try{const r=JSON.parse(xhr.responseText);
        if(r.success){$('#tmForm').style.display='none';$('#tmSuccess').classList.add('show');window.scrollTo({top:$('#tmFormWrap').offsetTop-40,behavior:'smooth'})}
        else{err.textContent=r.message||'Fehler beim Übertragen.';err.classList.add('show')}
      }catch(_){err.textContent='Server-Fehler. Bitte später erneut versuchen.';err.classList.add('show')}
    };
    xhr.onerror=()=>{btn.disabled=false;btn.textContent='Testimonial einreichen';err.textContent='Verbindungsfehler. Bitte erneut versuchen.';err.classList.add('show')};
    xhr.send(fd);
  });
})();
</script>

<?php require __DIR__ . '/marketing/_layout-end.php'; ?>
