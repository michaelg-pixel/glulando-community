<?php
/**
 * setup.php v1.0 — DS24 Post-Purchase Setup Page (Lite)
 * Nach DS24-Kauf: User landet hier mit ?token=...
 * Sammelt Daten und startet Provisioning.
 *
 * Flow: Form -> POST /api/v1/setup/start -> Polling /api/v1/setup/status -> Redirect zu Subdomain
 */
$token = htmlspecialchars($_GET['token'] ?? '', ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>Community erstellen — Glulando</title>
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%23e8c97a'/%3E%3Ctext x='32' y='44' font-family='system-ui' font-size='34' font-weight='900' fill='%230f0f0f' text-anchor='middle'%3Eg%3C/text%3E%3C/svg%3E">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--bg:#fafaf7;--ink:#0f0f0f;--mute:#666;--gold:#e8c97a;--gold-2:#d4b766;--gold-bg:#fdf8ec;--accent:#1a8c63;--err:#c84a1a;--border:#e2dfd6;--r:12px}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--ink);line-height:1.5;min-height:100vh;min-height:100dvh;display:flex;flex-direction:column}
.topbar{padding:18px 24px;display:flex;align-items:center;gap:10px;font-weight:800;font-size:18px;letter-spacing:-.02em}
.logo-mark{width:32px;height:32px;border-radius:9px;background:var(--gold);display:grid;place-items:center;font-weight:900;font-size:18px;box-shadow:0 4px 12px -4px rgba(232,201,122,.6)}
main{flex:1;display:flex;align-items:flex-start;justify-content:center;padding:20px 16px 60px}
.card{width:100%;max-width:520px;background:#fff;border:1px solid var(--border);border-radius:var(--r);padding:28px 24px;box-shadow:0 12px 40px -16px rgba(15,15,15,.08)}
.eyebrow{display:inline-flex;align-items:center;gap:8px;padding:5px 12px;border-radius:999px;background:var(--gold-bg);border:1px solid var(--gold);color:#8a6a1f;font-size:12px;font-weight:600;margin-bottom:14px}
.eyebrow .dot{width:6px;height:6px;border-radius:50%;background:var(--accent);box-shadow:0 0 0 3px rgba(26,140,99,.18)}
h1{font-size:clamp(1.5rem,4.5vw,1.85rem);font-weight:800;letter-spacing:-.02em;line-height:1.2;margin-bottom:8px}
.lead{color:var(--mute);font-size:14.5px;margin-bottom:24px}
.field{margin-bottom:16px}
.field label{display:block;font-size:13px;font-weight:600;color:var(--ink);margin-bottom:6px}
.field .hint{font-size:12px;color:var(--mute);margin-top:4px;line-height:1.4}
.field input,.field select{width:100%;padding:12px 14px;font:inherit;font-size:15px;border:1.5px solid var(--border);border-radius:10px;background:#fff;color:var(--ink);transition:border-color .15s,box-shadow .15s;-webkit-appearance:none;appearance:none}
.field input:focus,.field select:focus{outline:none;border-color:var(--gold);box-shadow:0 0 0 3px rgba(232,201,122,.25)}
.field.err input,.field.err select{border-color:var(--err)}
.field .msg{font-size:12px;margin-top:4px;font-weight:500;display:none}
.field.err .msg{display:block;color:var(--err)}
.field.ok .msg{display:block;color:var(--accent)}
.subdomain-row{display:flex;align-items:center;gap:0}
.subdomain-row input{border-top-right-radius:0;border-bottom-right-radius:0;flex:1;min-width:0}
.subdomain-row .suffix{padding:12px 14px;background:var(--gold-bg);border:1.5px solid var(--border);border-left:none;border-top-right-radius:10px;border-bottom-right-radius:10px;font-size:15px;color:#8a6a1f;font-weight:600;white-space:nowrap}
.consent{display:flex;align-items:flex-start;gap:10px;margin:18px 0 22px;font-size:13px;color:var(--mute);line-height:1.45}
.consent input{margin-top:3px;flex-shrink:0;width:18px;height:18px;accent-color:var(--gold-2)}
.consent a{color:var(--ink);text-decoration:underline}
.btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:15px 20px;border-radius:10px;font-weight:700;font-size:15px;background:var(--gold);color:var(--ink);border:none;cursor:pointer;transition:transform .15s,box-shadow .15s,opacity .15s;box-shadow:0 8px 24px -8px rgba(232,201,122,.6)}
.btn:hover:not(:disabled){background:var(--gold-2);transform:translateY(-1px);box-shadow:0 12px 32px -8px rgba(232,201,122,.8)}
.btn:active:not(:disabled){transform:translateY(0)}
.btn:disabled{opacity:.5;cursor:not-allowed;box-shadow:none}
.spin{width:16px;height:16px;border:2px solid currentColor;border-top-color:transparent;border-radius:50%;animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
.banner-err{background:#fef0eb;border:1px solid #f4c5b3;color:#8a3a14;padding:12px 14px;border-radius:10px;font-size:13.5px;margin-bottom:18px;display:none}
.banner-err.on{display:block}
.no-token{text-align:center;padding:40px 20px;color:var(--mute)}
.no-token h2{color:var(--ink);margin-bottom:10px;font-size:1.3rem}
/* Provisioning Overlay */
.overlay{position:fixed;inset:0;background:rgba(15,15,15,.94);z-index:100;display:none;align-items:center;justify-content:center;padding:24px;backdrop-filter:blur(8px)}
.overlay.on{display:flex}
.overlay-card{background:#fff;border-radius:16px;padding:28px 24px;max-width:440px;width:100%;text-align:center}
.overlay h3{font-size:1.3rem;margin-bottom:8px}
.overlay-sub{color:var(--mute);font-size:14px;margin-bottom:22px}
.steps{text-align:left;margin-bottom:18px}
.step{display:flex;align-items:center;gap:10px;padding:9px 0;font-size:14px;color:var(--mute);transition:color .2s}
.step.done{color:var(--accent)}
.step.active{color:var(--ink);font-weight:600}
.step .icon{width:20px;height:20px;border-radius:50%;background:var(--border);display:grid;place-items:center;flex-shrink:0;font-size:11px;color:#fff;font-weight:700}
.step.done .icon{background:var(--accent)}
.step.active .icon{background:var(--gold);color:var(--ink)}
.step.active .icon::before{content:"";width:10px;height:10px;border:2px solid currentColor;border-top-color:transparent;border-radius:50%;animation:spin .8s linear infinite}
.step.active .icon{background:var(--gold)}
.step.active .icon::before{display:block}
@media(max-width:480px){.card{padding:22px 18px}.topbar{padding:14px 18px}}
</style>
</head>
<body>
<header class="topbar"><span class="logo-mark">g</span><span>glulando</span></header>
<main>
<?php if (!$token): ?>
<div class="card no-token">
  <h2>🔒 Setup-Link ungültig</h2>
  <p>Bitte rufe den Setup-Link aus deiner Bestätigungs-Mail auf, um deine Community zu erstellen.</p>
</div>
<?php else: ?>
<div class="card">
  <span class="eyebrow"><span class="dot"></span>Zahlung erfolgreich</span>
  <h1>Erstelle deine Community</h1>
  <p class="lead">In 60 Sekunden hast du eine fertige KI-Community mit 10 Experten, Branding und 30 Tagen Posts.</p>

  <div class="banner-err" id="banner"></div>

  <form id="setupForm" autocomplete="on" novalidate>
    <input type="hidden" name="token" value="<?= $token ?>">

    <div class="field" id="f-name">
      <label for="name">Vor- &amp; Nachname</label>
      <input type="text" id="name" name="name" required minlength="2" autocomplete="name" inputmode="text">
      <div class="msg"></div>
    </div>

    <div class="field" id="f-email">
      <label for="email">E-Mail</label>
      <input type="email" id="email" name="email" required autocomplete="email" inputmode="email">
      <div class="msg"></div>
    </div>

    <div class="field" id="f-pw">
      <label for="password">Passwort wählen <span class="hint" style="display:inline">(min. 8 Zeichen)</span></label>
      <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
      <div class="msg"></div>
    </div>

    <div class="field" id="f-niche">
      <label for="niche">Nische deiner Community</label>
      <input type="text" id="niche" name="niche" required minlength="2" placeholder="z.B. Yoga, Online-Marketing, Fitness …" inputmode="text">
      <div class="msg"></div>
    </div>

    <div class="field" id="f-dsid">
      <label for="ds24_id">Deine Digistore24-ID</label>
      <input type="text" id="ds24_id" name="ds24_id" required pattern="[a-zA-Z0-9_\-]{3,40}" placeholder="z.B. dein-name" inputmode="text">
      <div class="hint">Wo finde ich das? <a href="https://www.digistore24.com/account" target="_blank" rel="noopener" style="color:var(--ink)">Digistore24 → Konto</a></div>
      <div class="msg"></div>
    </div>

    <div class="field" id="f-sub">
      <label for="subdomain">Wunsch-Subdomain</label>
      <div class="subdomain-row">
        <input type="text" id="subdomain" name="subdomain" required pattern="[a-z0-9\-]{3,32}" placeholder="meine-community" inputmode="text" autocapitalize="none" autocorrect="off" spellcheck="false">
        <span class="suffix">.glulando.de</span>
      </div>
      <div class="msg"></div>
    </div>

    <label class="consent">
      <input type="checkbox" id="consent" required>
      <span>Ich akzeptiere die <a href="/agb" target="_blank">AGB</a> und <a href="/datenschutz" target="_blank">Datenschutzbestimmungen</a>.</span>
    </label>

    <button type="submit" class="btn" id="submitBtn">Community jetzt erstellen</button>
  </form>
</div>

<div class="overlay" id="overlay" role="dialog" aria-live="polite">
  <div class="overlay-card">
    <h3>Deine Community wird erstellt</h3>
    <p class="overlay-sub">Das dauert nur ~30 Sekunden — bitte schließe das Fenster nicht.</p>
    <div class="steps">
      <div class="step" data-step="db"><span class="icon">1</span><span>Community wird angelegt</span></div>
      <div class="step" data-step="branding"><span class="icon">2</span><span>Branding wird generiert</span></div>
      <div class="step" data-step="experts"><span class="icon">3</span><span>10 KI-Experten + KI-Coach werden geboren</span></div>
      <div class="step" data-step="affiliate"><span class="icon">4</span><span>Affiliate-Produkte werden geladen</span></div>
      <div class="step" data-step="posts"><span class="icon">5</span><span>30 Tage Posts werden vorbereitet</span></div>
    </div>
  </div>
</div>

<script>
(function(){
  const form=document.getElementById('setupForm');
  const banner=document.getElementById('banner');
  const submitBtn=document.getElementById('submitBtn');
  const subInput=document.getElementById('subdomain');
  const subField=document.getElementById('f-sub');
  const overlay=document.getElementById('overlay');

  function setField(id,ok,msg){
    const f=document.getElementById(id);
    f.classList.remove('ok','err');
    if(ok===true)f.classList.add('ok');
    else if(ok===false)f.classList.add('err');
    f.querySelector('.msg').textContent=msg||'';
  }

  /* Live Subdomain-Check (debounced) */
  let subTimer=null;
  subInput.addEventListener('input',function(){
    clearTimeout(subTimer);
    const v=subInput.value.trim().toLowerCase();
    subInput.value=v.replace(/[^a-z0-9\-]/g,'');
    if(subInput.value.length<3){setField('f-sub',null,'');return;}
    setField('f-sub',null,'Prüfe Verfügbarkeit …');
    subTimer=setTimeout(async()=>{
      try{
        const r=await fetch('/api/v1/auth/check-subdomain?subdomain='+encodeURIComponent(subInput.value));
        const j=await r.json();
        if(j.success&&j.data&&j.data.available)setField('f-sub',true,'✓ verfügbar');
        else setField('f-sub',false,'Subdomain ist bereits vergeben');
      }catch(e){setField('f-sub',null,'');}
    },350);
  });

  function showError(msg){
    banner.textContent=msg;
    banner.classList.add('on');
    window.scrollTo({top:0,behavior:'smooth'});
  }

  form.addEventListener('submit',async function(e){
    e.preventDefault();
    banner.classList.remove('on');
    if(!form.checkValidity()){form.reportValidity();return;}
    if(subField.classList.contains('err')){showError('Bitte wähle eine verfügbare Subdomain.');return;}
    if(!document.getElementById('consent').checked){showError('Bitte akzeptiere AGB und Datenschutz.');return;}

    submitBtn.disabled=true;
    submitBtn.innerHTML='<span class="spin"></span> Wird erstellt …';

    const fd=new FormData(form);
    const payload=Object.fromEntries(fd.entries());

    try{
      const r=await fetch('/api/v1/setup/start',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)});
      const j=await r.json();
      if(!j.success){
        showError(j.message||'Fehler beim Erstellen der Community.');
        submitBtn.disabled=false;
        submitBtn.textContent='Community jetzt erstellen';
        return;
      }
      overlay.classList.add('on');
      pollStatus(j.data.job_id);
    }catch(err){
      showError('Verbindungsfehler. Bitte versuche es erneut.');
      submitBtn.disabled=false;
      submitBtn.textContent='Community jetzt erstellen';
    }
  });

  async function pollStatus(jobId){
    const order=['db','branding','experts','affiliate','posts'];
    let tries=0;
    const interval=setInterval(async()=>{
      tries++;
      try{
        const r=await fetch('/api/v1/setup/status/'+encodeURIComponent(jobId));
        const j=await r.json();
        if(!j.success){clearInterval(interval);showError(j.message||'Fehler beim Provisioning.');return;}
        const d=j.data;
        order.forEach(k=>{
          const el=document.querySelector('.step[data-step="'+k+'"]');
          if(!el)return;
          el.classList.remove('active','done');
          if(d.completed&&d.completed.includes(k))el.classList.add('done');
          else if(d.current===k)el.classList.add('active');
        });
        if(d.status==='done'&&d.redirect_url){
          clearInterval(interval);
          setTimeout(()=>{window.location.href=d.redirect_url;},800);
        }else if(d.status==='error'){
          clearInterval(interval);
          showError(d.error||'Provisioning fehlgeschlagen.');
        }
      }catch(e){
        if(tries>60){clearInterval(interval);showError('Zeitüberschreitung. Bitte Support kontaktieren.');}
      }
    },2000);
  }
})();
</script>
<?php endif; ?>
</main>
</body>
</html>
