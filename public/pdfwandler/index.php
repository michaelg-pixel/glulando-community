<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#1E40AF">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="PDF Wandler">
<meta name="description" content="Kostenloser PDF Wandler: Bilder & Fotos in PDF umwandeln, PDFs zusammenführen, Seiten extrahieren und PDFs komprimieren — direkt im Browser, ohne Upload.">
<title>PDF Wandler — Bild zu PDF, zusammenführen, komprimieren | glulando</title>
<link rel="manifest" href="/pdfwandler/manifest.json">
<link rel="apple-touch-icon" href="/assets/icons/icon-192.png">
<link rel="canonical" href="https://glulando.de/pdfwandler/">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<!-- jsPDF (Bild→PDF) · pdf-lib (zusammenführen/Seiten/komprimieren) · pdf.js (Rendern/Bilder) -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf-lib/1.17.1/pdf-lib.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<style>
  :root {
    --bg: #0F172A; --surface: #1E293B; --card: #243044; --border: #334155;
    --accent: #3B82F6; --accent2: #1E40AF; --ok: #22C55E; --warn: #F59E0B; --danger: #EF4444;
    --text: #F1F5F9; --muted: #94A3B8; --grad: linear-gradient(135deg, #3B82F6 0%, #1E40AF 100%);
  }
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; -webkit-tap-highlight-color: transparent; }
  html { -webkit-text-size-adjust: 100%; }
  body { background: var(--bg); color: var(--text); font-family: 'DM Sans', -apple-system, sans-serif; min-height: 100vh; padding-bottom: env(safe-area-inset-bottom); }

  header { position: sticky; top: 0; z-index: 50; background: rgba(15,23,42,0.96); backdrop-filter: blur(14px); border-bottom: 1px solid var(--border); padding: calc(env(safe-area-inset-top) + 14px) 20px 14px; display: flex; align-items: center; gap: 12px; }
  .logo-dot { width: 34px; height: 34px; border-radius: 10px; background: var(--grad); display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }
  .h-title { font-size: 18px; font-weight: 700; }
  .h-sub { font-size: 12px; color: var(--muted); }

  .tabs { display: flex; gap: 4px; padding: 12px 12px 0; max-width: 760px; margin: 0 auto; overflow-x: auto; -webkit-overflow-scrolling: touch; scrollbar-width: none; }
  .tabs::-webkit-scrollbar { display: none; }
  .tab { flex: 1 0 auto; min-width: 78px; padding: 11px 6px; border-radius: 12px 12px 0 0; border: none; cursor: pointer; font-family: inherit; font-size: 12px; font-weight: 600; background: transparent; color: var(--muted); transition: all .2s; display: flex; flex-direction: column; align-items: center; gap: 4px; }
  .tab .ic { font-size: 19px; }
  .tab.active { background: var(--card); color: var(--accent); }

  main { max-width: 760px; margin: 0 auto; padding: 16px; }
  .panel { display: none; }
  .panel.active { display: block; animation: fade .25s ease; }
  @keyframes fade { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }

  .card { background: var(--card); border: 1px solid var(--border); border-radius: 16px; padding: 20px; margin-bottom: 16px; }
  .card h2 { font-size: 17px; margin-bottom: 6px; }
  .card p.desc { font-size: 13px; color: var(--muted); margin-bottom: 16px; line-height: 1.5; }

  .drop { border: 2px dashed var(--border); border-radius: 14px; padding: 32px 20px; text-align: center; cursor: pointer; transition: all .2s; background: var(--surface); }
  .drop:active, .drop.over { border-color: var(--accent); background: rgba(59,130,246,0.08); }
  .drop .big { font-size: 40px; margin-bottom: 10px; }
  .drop .t { font-size: 15px; font-weight: 600; margin-bottom: 4px; }
  .drop .s { font-size: 12px; color: var(--muted); }

  .btn-row { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 14px; }
  .btn { flex: 1; min-width: 130px; padding: 14px 18px; border-radius: 12px; border: none; cursor: pointer; font-family: inherit; font-size: 15px; font-weight: 600; transition: all .2s; display: flex; align-items: center; justify-content: center; gap: 8px; }
  .btn:active { transform: scale(0.97); }
  .btn-primary { background: var(--grad); color: #fff; }
  .btn-primary:disabled { opacity: 0.4; cursor: not-allowed; }
  .btn-ghost { background: var(--surface); border: 1px solid var(--border); color: var(--text); }
  .btn-cam { background: linear-gradient(135deg, var(--ok), #15803d); color: #fff; }

  .thumbs { display: grid; grid-template-columns: repeat(auto-fill, minmax(92px, 1fr)); gap: 10px; margin-top: 16px; }
  .thumb { position: relative; border-radius: 10px; overflow: hidden; border: 1px solid var(--border); aspect-ratio: 3/4; background: var(--surface); }
  .thumb img, .thumb canvas { width: 100%; height: 100%; object-fit: cover; display: block; }
  .thumb .num { position: absolute; top: 4px; left: 4px; background: rgba(0,0,0,0.7); color: #fff; font-size: 11px; font-weight: 700; min-width: 20px; height: 20px; padding: 0 5px; border-radius: 10px; display: flex; align-items: center; justify-content: center; }
  .thumb .del { position: absolute; top: 4px; right: 4px; background: var(--danger); color: #fff; border: none; width: 22px; height: 22px; border-radius: 50%; font-size: 13px; cursor: pointer; display: flex; align-items: center; justify-content: center; line-height: 1; }
  .thumb .mv { position: absolute; bottom: 4px; width: 24px; height: 24px; border-radius: 6px; background: rgba(0,0,0,0.7); color: #fff; border: none; font-size: 13px; cursor: pointer; }
  .thumb .mv.l { left: 4px; } .thumb .mv.r { right: 4px; }
  .thumb.sel { outline: 3px solid var(--accent); outline-offset: -3px; }
  .thumb .chk { position: absolute; bottom: 4px; left: 50%; transform: translateX(-50%); background: var(--accent); color:#fff; font-size: 11px; padding: 2px 8px; border-radius: 8px; display:none; }
  .thumb.sel .chk { display: block; }
  .pdf-thumb { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; aspect-ratio: 3/4; padding: 8px; }
  .pdf-thumb .pic { font-size: 30px; }
  .pdf-thumb .nm { font-size: 10px; color: var(--muted); text-align: center; word-break: break-word; line-height: 1.2; }
  .pdf-thumb .meta { font-size: 10px; color: var(--accent); }

  .opt-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 16px; }
  .opt.full { grid-column: 1/-1; }
  .opt label { display: block; font-size: 12px; color: var(--muted); margin-bottom: 6px; }
  select, input[type=text] { width: 100%; padding: 11px 12px; border-radius: 10px; background: var(--surface); border: 1px solid var(--border); color: var(--text); font-family: inherit; font-size: 14px; outline: none; }
  select:focus, input:focus { border-color: var(--accent); }

  .hint { font-size: 12px; color: var(--muted); margin-top: 12px; line-height: 1.5; display: flex; gap: 8px; }
  .hint .i { flex-shrink: 0; }
  .result-box { margin-top: 14px; padding: 14px; border-radius: 12px; background: var(--surface); border: 1px solid var(--border); font-size: 13px; display: none; }
  .result-box.show { display: block; }
  .result-box b { color: var(--ok); }

  .toast { position: fixed; bottom: calc(env(safe-area-inset-bottom) + 20px); left: 50%; transform: translateX(-50%) translateY(90px); background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 13px 22px; font-size: 14px; font-weight: 500; z-index: 99; max-width: 90%; transition: transform .3s; text-align: center; box-shadow: 0 8px 24px rgba(0,0,0,0.4); }
  .toast.show { transform: translateX(-50%) translateY(0); }
  .toast.ok { border-color: var(--ok); color: var(--ok); }
  .toast.warn { border-color: var(--warn); color: var(--warn); }
  .toast.err { border-color: var(--danger); color: var(--danger); }

  .install { background: var(--grad); border-radius: 14px; padding: 16px; margin-bottom: 16px; display: none; align-items: center; gap: 12px; }
  .install.show { display: flex; }
  .install .txt { flex: 1; font-size: 13px; line-height: 1.4; }
  .install .txt b { font-size: 14px; }
  .install button { background: #fff; color: var(--accent2); border: none; padding: 10px 16px; border-radius: 10px; font-weight: 700; font-size: 13px; cursor: pointer; font-family: inherit; white-space: nowrap; }
  .install .x { background: transparent; color: #fff; font-size: 18px; padding: 4px 8px; }

  .spin { display: inline-block; width: 16px; height: 16px; border: 2px solid rgba(255,255,255,0.3); border-top-color: #fff; border-radius: 50%; animation: rot 0.7s linear infinite; }
  @keyframes rot { to { transform: rotate(360deg); } }

  footer { text-align: center; padding: 24px 16px calc(env(safe-area-inset-bottom) + 24px); font-size: 12px; color: var(--muted); }
  footer a { color: var(--accent); text-decoration: none; }
</style>
</head>
<body>

<header>
  <div class="logo-dot">📄</div>
  <div>
    <div class="h-title">PDF Wandler</div>
    <div class="h-sub">Bild→PDF · zusammenführen · Seiten · komprimieren</div>
  </div>
</header>

<div class="tabs">
  <button class="tab active" data-panel="img" onclick="showPanel('img')"><span class="ic">🖼️</span>Bild → PDF</button>
  <button class="tab" data-panel="merge" onclick="showPanel('merge')"><span class="ic">🔗</span>Zusammen­führen</button>
  <button class="tab" data-panel="pages" onclick="showPanel('pages')"><span class="ic">📑</span>Seiten</button>
  <button class="tab" data-panel="compress" onclick="showPanel('compress')"><span class="ic">🗜️</span>Komprimieren</button>
</div>

<main>

  <div class="install" id="install-banner">
    <div class="txt"><b>App installieren</b><br>Auf dem Startbildschirm speichern für schnellen Zugriff.</div>
    <button onclick="doInstall()">Installieren</button>
    <button class="x" onclick="document.getElementById('install-banner').classList.remove('show')">✕</button>
  </div>

  <!-- ============ BILD → PDF ============ -->
  <div class="panel active" id="panel-img">
    <div class="card">
      <h2>Bilder in PDF umwandeln</h2>
      <p class="desc">Fotos aus der Galerie wählen, direkt mit der Kamera aufnehmen oder hierher ziehen. Mit Raster-Option mehrere Bilder pro Seite (spart Papier). Läuft komplett auf deinem Gerät — kein Upload.</p>

      <div class="drop" id="img-drop" onclick="document.getElementById('img-input').click()">
        <div class="big">🖼️</div>
        <div class="t">Bilder auswählen</div>
        <div class="s">JPG, PNG, WebP, HEIC · Tippen oder hierher ziehen</div>
      </div>
      <input type="file" id="img-input" accept="image/*" multiple style="display:none" onchange="addImages(this.files)">
      <input type="file" id="cam-input" accept="image/*" capture="environment" style="display:none" onchange="addImages(this.files)">

      <div class="btn-row">
        <button class="btn btn-cam" onclick="document.getElementById('cam-input').click()">📷 Foto aufnehmen</button>
        <button class="btn btn-ghost" onclick="document.getElementById('img-input').click()">➕ Mehr hinzufügen</button>
      </div>

      <div class="thumbs" id="img-thumbs"></div>

      <div class="opt-grid" id="img-opts" style="display:none">
        <div class="opt">
          <label>Bilder pro Seite (Raster)</label>
          <select id="opt-grid">
            <option value="1" selected>1 pro Seite</option>
            <option value="2">2 pro Seite</option>
            <option value="4">4 pro Seite</option>
            <option value="6">6 pro Seite</option>
          </select>
        </div>
        <div class="opt">
          <label>Seitenformat</label>
          <select id="opt-format">
            <option value="a4">A4</option>
            <option value="letter">US Letter</option>
            <option value="fit">An Bild anpassen (nur 1/Seite)</option>
          </select>
        </div>
        <div class="opt">
          <label>Ausrichtung</label>
          <select id="opt-orient">
            <option value="auto">Automatisch</option>
            <option value="p">Hochformat</option>
            <option value="l">Querformat</option>
          </select>
        </div>
        <div class="opt">
          <label>Rand</label>
          <select id="opt-margin">
            <option value="0">Kein Rand</option>
            <option value="10" selected>Klein (10mm)</option>
            <option value="20">Mittel (20mm)</option>
          </select>
        </div>
        <div class="opt">
          <label>Qualität</label>
          <select id="opt-quality">
            <option value="0.92" selected>Hoch</option>
            <option value="0.75">Mittel (kleiner)</option>
            <option value="0.6">Niedrig (kleinste Datei)</option>
          </select>
        </div>
        <div class="opt full">
          <label>Dateiname</label>
          <input type="text" id="opt-name" placeholder="mein-dokument" value="dokument">
        </div>
      </div>

      <div class="btn-row" id="img-actions" style="display:none">
        <button class="btn btn-ghost" onclick="clearImages()">🗑 Leeren</button>
        <button class="btn btn-primary" id="btn-make-pdf" onclick="makePdf()">📥 PDF erstellen & herunterladen</button>
      </div>

      <div class="hint"><span class="i">💡</span><span>Reihenfolge mit ◀ ▶ ändern. Bei Raster werden mehrere Bilder gleichmäßig auf einer Seite angeordnet.</span></div>
    </div>
  </div>

  <!-- ============ PDF ZUSAMMENFÜHREN ============ -->
  <div class="panel" id="panel-merge">
    <div class="card">
      <h2>Mehrere PDFs zu einem zusammenführen</h2>
      <p class="desc">Zwei oder mehr PDFs wählen. Sie werden in der angezeigten Reihenfolge zu einer Datei verbunden. Komplett offline auf deinem Gerät.</p>

      <div class="drop" id="pdf-drop" onclick="document.getElementById('pdf-input').click()">
        <div class="big">🔗</div>
        <div class="t">PDF-Dateien auswählen</div>
        <div class="s">Mehrere PDFs · Tippen oder hierher ziehen</div>
      </div>
      <input type="file" id="pdf-input" accept="application/pdf" multiple style="display:none" onchange="addPdfs(this.files)">

      <div class="thumbs" id="pdf-thumbs"></div>

      <div class="opt-grid" id="pdf-opts" style="display:none">
        <div class="opt full">
          <label>Dateiname</label>
          <input type="text" id="merge-name" placeholder="zusammengefuehrt" value="zusammengefuehrt">
        </div>
      </div>

      <div class="btn-row" id="pdf-actions" style="display:none">
        <button class="btn btn-ghost" onclick="clearPdfs()">🗑 Leeren</button>
        <button class="btn btn-primary" id="btn-merge" onclick="mergePdfs()">📥 Zusammenführen & herunterladen</button>
      </div>

      <div class="hint"><span class="i">💡</span><span>Reihenfolge mit ◀ ▶ ändern. Die Dateien werden von oben nach unten verbunden.</span></div>
    </div>
  </div>

  <!-- ============ SEITEN VERWALTEN ============ -->
  <div class="panel" id="panel-pages">
    <div class="card">
      <h2>Seiten verwalten & extrahieren</h2>
      <p class="desc">Ein PDF laden. Jede Seite wird als Vorschau angezeigt. Seiten antippen zum Markieren, dann als neues PDF speichern, einzeln als Bild exportieren oder löschen. Reihenfolge per ◀ ▶ ändern.</p>

      <div class="drop" id="pages-drop" onclick="document.getElementById('pages-input').click()">
        <div class="big">📑</div>
        <div class="t">PDF auswählen</div>
        <div class="s">Ein PDF · Tippen oder hierher ziehen</div>
      </div>
      <input type="file" id="pages-input" accept="application/pdf" style="display:none" onchange="loadPagesPdf(this.files)">

      <div id="pages-loading" style="display:none;text-align:center;padding:20px;color:var(--muted)"><span class="spin" style="border-top-color:var(--accent)"></span> Lade Seiten…</div>

      <div class="btn-row" id="pages-select-actions" style="display:none">
        <button class="btn btn-ghost" onclick="selectAllPages(true)">Alle wählen</button>
        <button class="btn btn-ghost" onclick="selectAllPages(false)">Auswahl aufheben</button>
      </div>

      <div class="thumbs" id="pages-thumbs"></div>

      <div class="opt-grid" id="pages-opts" style="display:none">
        <div class="opt full">
          <label>Dateiname</label>
          <input type="text" id="pages-name" placeholder="seiten" value="seiten">
        </div>
      </div>

      <div class="btn-row" id="pages-actions" style="display:none">
        <button class="btn btn-ghost" onclick="deleteSelectedPages()">🗑 Markierte löschen</button>
        <button class="btn btn-ghost" onclick="exportPagesAsImages()">🖼️ Als Bilder (ZIP)</button>
        <button class="btn btn-primary" onclick="savePagesPdf()">📥 Als PDF speichern</button>
      </div>

      <div class="hint"><span class="i">💡</span><span>Ohne Markierung wird das ganze (neu sortierte) PDF gespeichert. Mit Markierung nur die gewählten Seiten.</span></div>
    </div>
  </div>

  <!-- ============ KOMPRIMIEREN ============ -->
  <div class="panel" id="panel-compress">
    <div class="card">
      <h2>PDF komprimieren</h2>
      <p class="desc">Verkleinert die Dateigröße, indem die Seiten neu als Bild gerendert werden — ideal für gescannte Dokumente und Fotos. Reine Text-PDFs lassen sich so meist nur wenig verkleinern.</p>

      <div class="drop" id="comp-drop" onclick="document.getElementById('comp-input').click()">
        <div class="big">🗜️</div>
        <div class="t">PDF auswählen</div>
        <div class="s">Ein PDF · Tippen oder hierher ziehen</div>
      </div>
      <input type="file" id="comp-input" accept="application/pdf" style="display:none" onchange="loadCompressPdf(this.files)">

      <div class="opt-grid" id="comp-opts" style="display:none">
        <div class="opt">
          <label>Komprimierungsgrad</label>
          <select id="comp-level">
            <option value="strong">Stark (kleinste Datei)</option>
            <option value="medium" selected>Mittel (empfohlen)</option>
            <option value="light">Leicht (beste Qualität)</option>
          </select>
        </div>
        <div class="opt">
          <label>Dateiname</label>
          <input type="text" id="comp-name" placeholder="komprimiert" value="komprimiert">
        </div>
      </div>

      <div class="result-box" id="comp-result"></div>

      <div class="btn-row" id="comp-actions" style="display:none">
        <button class="btn btn-ghost" onclick="clearCompress()">🗑 Leeren</button>
        <button class="btn btn-primary" id="btn-compress" onclick="compressPdf()">📥 Komprimieren & herunterladen</button>
      </div>

      <div class="hint"><span class="i">💡</span><span>Tipp: „Stark" eignet sich super für Foto-Scans, die du per Mail verschicken willst.</span></div>
    </div>
  </div>

</main>

<footer>
  Läuft komplett in deinem Browser · keine Daten verlassen dein Gerät<br>
  Ein kostenloses Tool von <a href="https://glulando.de">glulando.de</a>
</footer>

<div class="toast" id="toast"></div>

<script>
const { jsPDF } = window.jspdf;
if (window.pdfjsLib) pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

// ==================== STATE ====================
let images = [];   // { dataUrl, name, w, h }
let pdfs = [];     // { bytes, name }
let pages = [];    // { canvasDataUrl, srcDoc(pdf-lib doc), srcIndex, w, h, selected }
let pagesSrcName = 'seiten';
let compFile = null; // { bytes, name, size }

// ==================== HELPERS ====================
function showToast(msg, type='ok', ms=3000){ const t=document.getElementById('toast'); t.textContent=msg; t.className='toast '+type+' show'; clearTimeout(t._timer); t._timer=setTimeout(()=>t.classList.remove('show'),ms); }
function showPanel(name){ document.querySelectorAll('.panel').forEach(p=>p.classList.remove('active')); document.querySelectorAll('.tab').forEach(t=>t.classList.remove('active')); document.getElementById('panel-'+name).classList.add('active'); document.querySelector('.tab[data-panel="'+name+'"]').classList.add('active'); }
function esc(s){ const d=document.createElement('div'); d.textContent=String(s); return d.innerHTML; }
function sanitizeName(n){ return (n||'datei').trim().replace(/[^a-zA-Z0-9._\- äöüÄÖÜß]/g,'').replace(/\s+/g,'-') || 'datei'; }
function fmtSize(b){ if(b<1024)return b+' B'; if(b<1048576)return (b/1024).toFixed(0)+' KB'; return (b/1048576).toFixed(2)+' MB'; }
function downloadBytes(bytes, filename, mime='application/pdf'){ const blob=new Blob([bytes],{type:mime}); const url=URL.createObjectURL(blob); const a=document.createElement('a'); a.href=url; a.download=filename; document.body.appendChild(a); a.click(); document.body.removeChild(a); setTimeout(()=>URL.revokeObjectURL(url),1500); }
function dataUrlToUint8(dataUrl){ const b=atob(dataUrl.split(',')[1]); const u=new Uint8Array(b.length); for(let i=0;i<b.length;i++)u[i]=b.charCodeAt(i); return u; }

// ==================== BILD → PDF ====================
function readImage(file){ return new Promise((res,rej)=>{ const r=new FileReader(); r.onload=e=>{ const img=new Image(); img.onload=()=>res({dataUrl:e.target.result,name:file.name,w:img.naturalWidth,h:img.naturalHeight}); img.onerror=()=>rej(new Error('Bild unlesbar: '+file.name)); img.src=e.target.result; }; r.onerror=()=>rej(new Error('Lesefehler: '+file.name)); r.readAsDataURL(file); }); }

async function addImages(fileList){
  const files=Array.from(fileList).filter(f=>f.type.startsWith('image/'));
  if(!files.length){ showToast('Keine gültigen Bilder gewählt','warn'); return; }
  let added=0;
  for(const f of files){ try{ images.push(await readImage(f)); added++; }catch(e){ showToast(e.message,'err'); } }
  document.getElementById('img-input').value=''; document.getElementById('cam-input').value='';
  renderImgThumbs();
  if(added) showToast(added+(added===1?' Bild':' Bilder')+' hinzugefügt','ok');
}
function renderImgThumbs(){
  const c=document.getElementById('img-thumbs'); c.innerHTML='';
  images.forEach((im,i)=>{ const d=document.createElement('div'); d.className='thumb';
    d.innerHTML='<img src="'+im.dataUrl+'" alt="">'+'<div class="num">'+(i+1)+'</div>'+
      '<button class="del" onclick="removeImg('+i+')">✕</button>'+
      (i>0?'<button class="mv l" onclick="moveImg('+i+',-1)">◀</button>':'')+
      (i<images.length-1?'<button class="mv r" onclick="moveImg('+i+',1)">▶</button>':'');
    c.appendChild(d); });
  const has=images.length>0;
  document.getElementById('img-opts').style.display=has?'grid':'none';
  document.getElementById('img-actions').style.display=has?'flex':'none';
}
function removeImg(i){ images.splice(i,1); renderImgThumbs(); }
function moveImg(i,dir){ const j=i+dir; if(j<0||j>=images.length)return; [images[i],images[j]]=[images[j],images[i]]; renderImgThumbs(); }
function clearImages(){ images=[]; renderImgThumbs(); showToast('Geleert','warn'); }

function compress(im,quality){
  const MAX=2000; let {w,h}=im;
  if(Math.max(w,h)>MAX){ const s=MAX/Math.max(w,h); w=Math.round(w*s); h=Math.round(h*s); }
  const canvas=document.createElement('canvas'); canvas.width=w; canvas.height=h;
  const ctx=canvas.getContext('2d'); ctx.fillStyle='#fff'; ctx.fillRect(0,0,w,h);
  const tmp=new Image(); tmp.src=im.dataUrl; ctx.drawImage(tmp,0,0,w,h);
  return { jpeg:canvas.toDataURL('image/jpeg',quality), jw:w, jh:h };
}

async function makePdf(){
  if(!images.length){ showToast('Bitte zuerst Bilder hinzufügen','warn'); return; }
  const btn=document.getElementById('btn-make-pdf'); const orig=btn.innerHTML;
  btn.disabled=true; btn.innerHTML='<span class="spin"></span> Erstelle PDF…';
  await new Promise(r=>setTimeout(r,50));
  try{
    const perPage=parseInt(document.getElementById('opt-grid').value,10);
    const format=document.getElementById('opt-format').value;
    const orientOpt=document.getElementById('opt-orient').value;
    const margin=parseFloat(document.getElementById('opt-margin').value);
    const quality=parseFloat(document.getElementById('opt-quality').value);
    const fname=sanitizeName(document.getElementById('opt-name').value)+'.pdf';

    if(perPage===1){ makePdfSingle(format,orientOpt,margin,quality,fname); }
    else { makePdfGrid(perPage,format==='fit'?'a4':format,orientOpt,margin,quality,fname); }
    showToast('✓ PDF erstellt: '+fname,'ok');
  }catch(e){ console.error(e); showToast('Fehler beim Erstellen des PDF','err'); }
  finally{ btn.disabled=false; btn.innerHTML=orig; }
}

function makePdfSingle(format,orientOpt,margin,quality,fname){
  let pdf=null;
  for(let i=0;i<images.length;i++){
    const im=images[i]; const landscape=im.w>im.h;
    let orient=orientOpt==='auto'?(landscape?'l':'p'):orientOpt;
    const {jpeg,jw,jh}=compress(im,quality);
    if(format==='fit'){
      const wpt=jw*0.75, hpt=jh*0.75; orient=wpt>hpt?'l':'p';
      if(i===0) pdf=new jsPDF({orientation:orient,unit:'pt',format:[wpt,hpt]});
      else pdf.addPage([wpt,hpt],orient);
      pdf.addImage(jpeg,'JPEG',0,0,wpt,hpt);
    } else {
      if(i===0) pdf=new jsPDF({orientation:orient,unit:'mm',format});
      else pdf.addPage(format,orient);
      const pw=pdf.internal.pageSize.getWidth(), ph=pdf.internal.pageSize.getHeight();
      const aw=pw-margin*2, ah=ph-margin*2, ratio=Math.min(aw/jw,ah/jh);
      const dw=jw*ratio, dh=jh*ratio; pdf.addImage(jpeg,'JPEG',(pw-dw)/2,(ph-dh)/2,dw,dh);
    }
  }
  pdf.save(fname);
}

// Raster: mehrere Bilder pro Seite
function makePdfGrid(perPage,format,orientOpt,margin,quality,fname){
  // Spalten/Zeilen-Layout je perPage
  const layouts={2:[1,2],4:[2,2],6:[2,3]}; // [cols,rows]
  let orient=orientOpt==='auto'?(perPage===2?'l':'p'):orientOpt;
  const pdf=new jsPDF({orientation:orient,unit:'mm',format});
  const pw=pdf.internal.pageSize.getWidth(), ph=pdf.internal.pageSize.getHeight();
  const [cols,rows]=layouts[perPage]||[2,2];
  const gap=4;
  const cellW=(pw-margin*2-gap*(cols-1))/cols;
  const cellH=(ph-margin*2-gap*(rows-1))/rows;
  let slot=0;
  images.forEach((im,idx)=>{
    if(slot>0 && slot%perPage===0){ pdf.addPage(format,orient); }
    const posInPage=slot%perPage;
    const col=posInPage%cols, row=Math.floor(posInPage/cols);
    const cx=margin+col*(cellW+gap), cy=margin+row*(cellH+gap);
    const {jpeg,jw,jh}=compress(im,quality);
    const ratio=Math.min(cellW/jw,cellH/jh);
    const dw=jw*ratio, dh=jh*ratio;
    const x=cx+(cellW-dw)/2, y=cy+(cellH-dh)/2;
    pdf.addImage(jpeg,'JPEG',x,y,dw,dh);
    slot++;
  });
  pdf.save(fname);
}

// ==================== PDF ZUSAMMENFÜHREN ====================
async function addPdfs(fileList){
  const files=Array.from(fileList).filter(f=>f.type==='application/pdf'||f.name.toLowerCase().endsWith('.pdf'));
  if(!files.length){ showToast('Keine PDF-Dateien gewählt','warn'); return; }
  for(const f of files){ try{ pdfs.push({bytes:new Uint8Array(await f.arrayBuffer()),name:f.name}); }catch(e){ showToast('Fehler beim Lesen: '+f.name,'err'); } }
  document.getElementById('pdf-input').value=''; renderPdfThumbs();
  showToast(files.length+' PDF hinzugefügt','ok');
}
function renderPdfThumbs(){
  const c=document.getElementById('pdf-thumbs'); c.innerHTML='';
  pdfs.forEach((p,i)=>{ const d=document.createElement('div'); d.className='thumb pdf-thumb';
    d.innerHTML='<div class="num">'+(i+1)+'</div>'+'<button class="del" onclick="removePdf('+i+')">✕</button>'+
      '<div class="pic">📄</div>'+'<div class="nm">'+esc(p.name)+'</div>'+
      (i>0?'<button class="mv l" onclick="movePdf('+i+',-1)">◀</button>':'')+
      (i<pdfs.length-1?'<button class="mv r" onclick="movePdf('+i+',1)">▶</button>':'');
    c.appendChild(d); });
  const has=pdfs.length>0;
  document.getElementById('pdf-opts').style.display=has?'grid':'none';
  document.getElementById('pdf-actions').style.display=has?'flex':'none';
}
function removePdf(i){ pdfs.splice(i,1); renderPdfThumbs(); }
function movePdf(i,dir){ const j=i+dir; if(j<0||j>=pdfs.length)return; [pdfs[i],pdfs[j]]=[pdfs[j],pdfs[i]]; renderPdfThumbs(); }
function clearPdfs(){ pdfs=[]; renderPdfThumbs(); showToast('Geleert','warn'); }

async function mergePdfs(){
  if(pdfs.length<2){ showToast('Bitte mindestens 2 PDFs wählen','warn'); return; }
  const btn=document.getElementById('btn-merge'); const orig=btn.innerHTML;
  btn.disabled=true; btn.innerHTML='<span class="spin"></span> Führe zusammen…';
  await new Promise(r=>setTimeout(r,50));
  try{
    const {PDFDocument}=PDFLib; const out=await PDFDocument.create();
    for(const p of pdfs){ const src=await PDFDocument.load(p.bytes,{ignoreEncryption:true}); const cp=await out.copyPages(src,src.getPageIndices()); cp.forEach(pg=>out.addPage(pg)); }
    const bytes=await out.save();
    downloadBytes(bytes,sanitizeName(document.getElementById('merge-name').value)+'.pdf');
    showToast('✓ Zusammengeführt','ok');
  }catch(e){ console.error(e); showToast('Fehler — evtl. ist ein PDF passwortgeschützt','err',4000); }
  finally{ btn.disabled=false; btn.innerHTML=orig; }
}

// ==================== SEITEN VERWALTEN ====================
async function loadPagesPdf(fileList){
  const f=fileList[0]; if(!f)return;
  pagesSrcName=sanitizeName(f.name.replace(/\.pdf$/i,''));
  document.getElementById('pages-name').value=pagesSrcName;
  document.getElementById('pages-input').value='';
  document.getElementById('pages-loading').style.display='block';
  document.getElementById('pages-thumbs').innerHTML='';
  pages=[];
  try{
    const bytes=new Uint8Array(await f.arrayBuffer());
    const doc=await pdfjsLib.getDocument({data:bytes.slice(0)}).promise;
    for(let n=1;n<=doc.numPages;n++){
      const page=await doc.getPage(n);
      const vp=page.getViewport({scale:1});
      const scale=Math.min(1.2, 900/Math.max(vp.width,vp.height));
      const sv=page.getViewport({scale});
      const canvas=document.createElement('canvas'); canvas.width=sv.width; canvas.height=sv.height;
      await page.render({canvasContext:canvas.getContext('2d'),viewport:sv}).promise;
      pages.push({ dataUrl:canvas.toDataURL('image/jpeg',0.8), srcIndex:n-1, selected:false });
    }
    window._pagesSrcBytes=bytes; // für pdf-lib Reconstruction
    renderPagesThumbs();
    showToast(doc.numPages+' Seiten geladen','ok');
  }catch(e){ console.error(e); showToast('PDF konnte nicht geladen werden','err'); }
  finally{ document.getElementById('pages-loading').style.display='none'; }
}
function renderPagesThumbs(){
  const c=document.getElementById('pages-thumbs'); c.innerHTML='';
  pages.forEach((pg,i)=>{ const d=document.createElement('div'); d.className='thumb'+(pg.selected?' sel':'');
    d.innerHTML='<img src="'+pg.dataUrl+'" alt="">'+'<div class="num">'+(i+1)+'</div>'+
      '<div class="chk">✓</div>'+
      (i>0?'<button class="mv l" onclick="event.stopPropagation();movePage('+i+',-1)">◀</button>':'')+
      (i<pages.length-1?'<button class="mv r" onclick="event.stopPropagation();movePage('+i+',1)">▶</button>':'');
    d.onclick=()=>{ pages[i].selected=!pages[i].selected; renderPagesThumbs(); };
    c.appendChild(d); });
  const has=pages.length>0;
  document.getElementById('pages-select-actions').style.display=has?'flex':'none';
  document.getElementById('pages-opts').style.display=has?'grid':'none';
  document.getElementById('pages-actions').style.display=has?'flex':'none';
}
function movePage(i,dir){ const j=i+dir; if(j<0||j>=pages.length)return; [pages[i],pages[j]]=[pages[j],pages[i]]; renderPagesThumbs(); }
function selectAllPages(v){ pages.forEach(p=>p.selected=v); renderPagesThumbs(); }
function deleteSelectedPages(){
  const before=pages.length; pages=pages.filter(p=>!p.selected);
  if(pages.length===before){ showToast('Keine Seiten markiert','warn'); return; }
  renderPagesThumbs(); showToast((before-pages.length)+' Seiten gelöscht','ok');
}
async function savePagesPdf(){
  if(!pages.length){ showToast('Keine Seiten vorhanden','warn'); return; }
  const sel=pages.filter(p=>p.selected);
  const useList=sel.length?sel:pages; // ohne Auswahl: alle (in aktueller Reihenfolge)
  try{
    const {PDFDocument}=PDFLib;
    const src=await PDFDocument.load(window._pagesSrcBytes,{ignoreEncryption:true});
    const out=await PDFDocument.create();
    const idx=useList.map(p=>p.srcIndex);
    const cp=await out.copyPages(src,idx);
    cp.forEach(pg=>out.addPage(pg));
    const bytes=await out.save();
    downloadBytes(bytes,sanitizeName(document.getElementById('pages-name').value)+'.pdf');
    showToast('✓ PDF gespeichert ('+useList.length+' Seiten)','ok');
  }catch(e){ console.error(e); showToast('Fehler beim Speichern','err'); }
}
function exportPagesAsImages(){
  const sel=pages.filter(p=>p.selected); const useList=sel.length?sel:pages;
  if(!useList.length){ showToast('Keine Seiten','warn'); return; }
  // Einzelne Bilder herunterladen (ohne externe ZIP-Lib, nacheinander)
  useList.forEach((pg,k)=>{ setTimeout(()=>{ downloadBytes(dataUrlToUint8(pg.dataUrl), pagesSrcName+'-seite-'+(pages.indexOf(pg)+1)+'.jpg','image/jpeg'); }, k*300); });
  showToast(useList.length+' Bild(er) werden heruntergeladen','ok');
}

// ==================== KOMPRIMIEREN ====================
async function loadCompressPdf(fileList){
  const f=fileList[0]; if(!f)return;
  document.getElementById('comp-input').value='';
  try{
    const bytes=new Uint8Array(await f.arrayBuffer());
    compFile={ bytes, name:sanitizeName(f.name.replace(/\.pdf$/i,'')), size:f.size };
    document.getElementById('comp-name').value=compFile.name+'-klein';
    document.getElementById('comp-opts').style.display='grid';
    document.getElementById('comp-actions').style.display='flex';
    const rb=document.getElementById('comp-result'); rb.className='result-box show';
    rb.innerHTML='Geladen: <b style="color:var(--text)">'+esc(f.name)+'</b> · '+fmtSize(f.size);
  }catch(e){ console.error(e); showToast('PDF konnte nicht geladen werden','err'); }
}
function clearCompress(){ compFile=null; document.getElementById('comp-opts').style.display='none'; document.getElementById('comp-actions').style.display='none'; document.getElementById('comp-result').className='result-box'; showToast('Geleert','warn'); }

async function compressPdf(){
  if(!compFile){ showToast('Bitte zuerst ein PDF laden','warn'); return; }
  const btn=document.getElementById('btn-compress'); const orig=btn.innerHTML;
  btn.disabled=true; btn.innerHTML='<span class="spin"></span> Komprimiere…';
  await new Promise(r=>setTimeout(r,50));
  try{
    const level=document.getElementById('comp-level').value;
    const cfg={ strong:{scale:1.0,q:0.5}, medium:{scale:1.3,q:0.65}, light:{scale:1.7,q:0.8} }[level];
    const {PDFDocument}=PDFLib;
    const doc=await pdfjsLib.getDocument({data:compFile.bytes.slice(0)}).promise;
    const out=await PDFDocument.create();
    for(let n=1;n<=doc.numPages;n++){
      const page=await doc.getPage(n);
      const vp=page.getViewport({scale:cfg.scale});
      const canvas=document.createElement('canvas'); canvas.width=vp.width; canvas.height=vp.height;
      const ctx=canvas.getContext('2d'); ctx.fillStyle='#fff'; ctx.fillRect(0,0,vp.width,vp.height);
      await page.render({canvasContext:ctx,viewport:vp}).promise;
      const jpeg=canvas.toDataURL('image/jpeg',cfg.q);
      const img=await out.embedJpg(jpeg);
      const pg=out.addPage([vp.width,vp.height]);
      pg.drawImage(img,{x:0,y:0,width:vp.width,height:vp.height});
    }
    const bytes=await out.save();
    const newSize=bytes.byteLength;
    const fname=sanitizeName(document.getElementById('comp-name').value)+'.pdf';
    downloadBytes(bytes,fname);
    const saved=compFile.size>0?Math.max(0,Math.round((1-newSize/compFile.size)*100)):0;
    const rb=document.getElementById('comp-result'); rb.className='result-box show';
    rb.innerHTML='Vorher: '+fmtSize(compFile.size)+' → Nachher: <b>'+fmtSize(newSize)+'</b>'+(saved>0?' · '+saved+'% kleiner ✓':' (keine Reduktion möglich — wohl reines Text-PDF)');
    showToast('✓ Komprimiert: '+fname,'ok');
  }catch(e){ console.error(e); showToast('Fehler beim Komprimieren','err'); }
  finally{ btn.disabled=false; btn.innerHTML=orig; }
}

// ==================== DRAG & DROP ====================
function setupDrop(dropId,handler){ const el=document.getElementById(dropId); ['dragenter','dragover'].forEach(ev=>el.addEventListener(ev,e=>{e.preventDefault();el.classList.add('over');})); ['dragleave','drop'].forEach(ev=>el.addEventListener(ev,e=>{e.preventDefault();el.classList.remove('over');})); el.addEventListener('drop',e=>{ if(e.dataTransfer.files.length) handler(e.dataTransfer.files); }); }
setupDrop('img-drop',addImages);
setupDrop('pdf-drop',addPdfs);
setupDrop('pages-drop',loadPagesPdf);
setupDrop('comp-drop',loadCompressPdf);

// ==================== PWA INSTALL ====================
let deferredPrompt=null;
window.addEventListener('beforeinstallprompt',e=>{ e.preventDefault(); deferredPrompt=e; if(!window.matchMedia('(display-mode: standalone)').matches){ document.getElementById('install-banner').classList.add('show'); } });
async function doInstall(){ if(!deferredPrompt){ showToast('Über das Browser-Menü „Zum Startbildschirm hinzufügen" installieren','warn',5000); return; } deferredPrompt.prompt(); await deferredPrompt.userChoice; deferredPrompt=null; document.getElementById('install-banner').classList.remove('show'); }
const isIOS=/iphone|ipad|ipod/i.test(navigator.userAgent);
const standalone=window.navigator.standalone||window.matchMedia('(display-mode: standalone)').matches;
if(isIOS && !standalone){ const b=document.getElementById('install-banner'); b.querySelector('.txt').innerHTML='<b>Auf iPhone speichern</b><br>Teilen-Symbol tippen → „Zum Home-Bildschirm".'; b.querySelector('button:not(.x)').style.display='none'; b.classList.add('show'); }

if('serviceWorker' in navigator){ navigator.serviceWorker.register('/pdfwandler/sw.js').catch(()=>{}); }
</script>
</body>
</html>
