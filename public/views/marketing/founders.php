<?php
$meta=['title'=>'Founders-Liste — Sichere dir den Lifetime-Deal · Glulando','description'=>'Beim Glulando-Launch am 11. Juni 2026 um 20:00 Uhr öffnen wir 100 Founders-Slots zum exklusiven Lifetime-Preis. Trag dich auf die Liste ein und sei als Erster dabei.','canonical'=>'https://glulando.de/founders','active'=>'founders'];
require __DIR__.'/_layout-start.php';
?>
<style>
  .fnd-hero{padding:70px 0 30px;position:relative}
  .fnd-form-sec{padding:30px 0 60px}
  .fnd-form-card{max-width:560px;margin:0 auto;padding:32px;background:#fff;box-shadow:var(--shadow-strong)}
  .fnd-slot{max-width:560px;margin:36px auto 0;background:#fff;border:2px solid var(--gold);border-radius:16px;padding:22px 24px;box-shadow:0 12px 32px -8px rgba(232,201,122,.45)}
  .fnd-sec{padding:60px 0}
  .fnd-checkbox{display:flex;gap:10px;align-items:flex-start;margin-bottom:16px}
  .fnd-checkbox input[type=checkbox]{width:18px;height:18px;flex-shrink:0;margin-top:2px;accent-color:var(--gold);cursor:pointer}
  .fnd-checkbox label{font-size:13px;color:var(--mute);line-height:1.5;cursor:pointer}
  .fnd-checkbox label a{color:var(--ink);text-decoration:underline}
  @media(max-width:640px){
    .fnd-hero{padding:44px 0 16px}
    .fnd-form-sec{padding:20px 0 40px}
    .fnd-form-card{padding:22px 18px}
    .fnd-slot{padding:18px 16px;margin-top:28px;border-radius:14px}
    .fnd-sec{padding:40px 0}
  }
</style>
<!-- HERO -->
<section class="fnd-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2">
    <div style="max-width:780px;margin:0 auto;text-align:center">
      <span class="eyebrow" data-reveal><span class="dot"></span>Limitiert auf 100 Founders · Nur einmal verfügbar</span>
      <h1 data-reveal data-reveal-delay="1">Werde <span class="gold-grad">Founder</span>.<br>Sichere dir den Lifetime-Deal.</h1>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Am 11. Juni 2026 um 20:00 Uhr öffnen wir Glulando offiziell. Die ersten 100 Founders bekommen einen einmaligen Lifetime-Preis — bevor das reguläre Abo startet.</p>
    </div>

    <!-- SLOT COUNTER -->
    <div data-reveal data-reveal-delay="3" id="slotBox" class="fnd-slot">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;flex-wrap:wrap;gap:8px">
        <div style="font-size:11px;font-weight:800;color:#8a6a1f;letter-spacing:1.2px;text-transform:uppercase">Founders-Slots</div>
        <div style="font-size:13px;color:var(--mute);font-weight:600">Live · aktualisiert sich automatisch</div>
      </div>
      <div style="display:flex;align-items:baseline;gap:8px;margin-bottom:12px">
        <div style="font-size:36px;font-weight:900;color:var(--ink);letter-spacing:-.02em" id="slotsRemaining">—</div>
        <div style="font-size:14px;color:var(--mute);font-weight:600">/ <span id="slotsCap">100</span> verbleibend</div>
      </div>
      <div style="height:8px;background:var(--surface);border-radius:999px;overflow:hidden">
        <div id="slotsBar" style="height:100%;width:0%;background:linear-gradient(90deg,var(--gold),var(--gold-2));transition:width .8s ease"></div>
      </div>
    </div>
  </div>
</section>

<!-- EMAIL CAPTURE -->
<section class="fnd-form-sec">
  <div class="container">
    <div data-reveal class="card fnd-form-card">
      <div id="formIntro">
        <div class="chip chip-gold mb-12">Trag dich ein</div>
        <h2 style="font-size:1.4rem;margin-bottom:6px">Sichere dir deinen Founders-Slot</h2>
        <p style="color:var(--mute);font-size:14.5px;margin-bottom:22px">Am Launch-Tag bekommst du als Erster eine Email mit dem Lifetime-Angebot. Vorher: Behind-the-Scenes-Updates und Coach-Insights.</p>
      </div>

      <form id="waitlistForm" novalidate>
        <div style="margin-bottom:14px">
          <label style="display:block;font-size:12px;font-weight:700;color:var(--mute);margin-bottom:6px;letter-spacing:.3px;text-transform:uppercase">Name (optional)</label>
          <input type="text" id="fName" placeholder="Max" autocomplete="given-name" maxlength="120" style="width:100%;padding:13px 14px;background:var(--surface);border:1px solid var(--border-2);border-radius:10px;color:var(--ink);font-size:16px;outline:none;transition:border-color .15s" onfocus="this.style.borderColor='var(--gold)'" onblur="this.style.borderColor='var(--border-2)'">
        </div>
        <div style="margin-bottom:16px">
          <label style="display:block;font-size:12px;font-weight:700;color:var(--mute);margin-bottom:6px;letter-spacing:.3px;text-transform:uppercase">E-Mail-Adresse *</label>
          <input type="email" id="fEmail" placeholder="max@beispiel.de" autocomplete="email" required maxlength="255" style="width:100%;padding:13px 14px;background:var(--surface);border:1px solid var(--border-2);border-radius:10px;color:var(--ink);font-size:16px;outline:none;transition:border-color .15s" onfocus="this.style.borderColor='var(--gold)'" onblur="this.style.borderColor='var(--border-2)'">
        </div>

        <!-- DSGVO-Checkbox -->
        <div class="fnd-checkbox">
          <input type="checkbox" id="fConsent" required>
          <label for="fConsent">Ich stimme zu, dass Glulando meine E-Mail-Adresse zur Zusendung von Launch-Informationen und Behind-the-Scenes-Updates verwendet. Die <a href="/legal/datenschutz" target="_blank">Datenschutzerklärung</a> und <a href="/legal/agb" target="_blank">AGB</a> habe ich gelesen. Abmeldung jederzeit möglich. *</label>
        </div>

        <div id="formError" style="display:none;background:#fee;border:1px solid #fcc;color:#a01a1a;padding:10px 14px;border-radius:8px;font-size:13px;margin-bottom:12px"></div>
        <button type="submit" id="submitBtn" class="btn btn-primary" style="width:100%;padding:15px;font-size:15px">Founders-Slot reservieren →</button>
        <p style="text-align:center;color:var(--dim);font-size:11.5px;margin-top:14px;line-height:1.5">Du erhältst eine Bestätigungsmail (Double-Opt-in). Kein Spam.</p>
      </form>

      <div id="formSuccess" style="display:none;text-align:center;padding:8px 0">
        <div style="width:64px;height:64px;border-radius:50%;background:var(--gold);display:grid;place-items:center;margin:0 auto 16px;font-size:32px;font-weight:900;color:var(--ink)">✓</div>
        <h3 style="margin-bottom:8px">Du bist drin!</h3>
        <p style="color:var(--mute);font-size:14px;margin-bottom:8px" id="successMsg">Bitte bestätige deine E-Mail über den Link, den wir dir gerade geschickt haben.</p>
        <p id="positionMsg" style="color:#8a6a1f;font-size:13px;font-weight:700;margin-bottom:18px"></p>

        <!-- Push Opt-in -->
        <div id="pushOptIn" style="background:var(--gold-bg);border:1px solid var(--gold);border-radius:12px;padding:18px;margin:18px 0;text-align:left">
          <div style="display:flex;gap:12px;align-items:flex-start;margin-bottom:12px">
            <div style="font-size:24px;flex-shrink:0">🔔</div>
            <div>
              <div style="font-weight:700;font-size:14.5px;color:var(--ink);margin-bottom:4px">Verpasse den Launch nicht</div>
              <div style="font-size:13px;color:var(--mute);line-height:1.5">Aktiviere Push-Benachrichtigungen — am 11.06.2026 um 20:00 Uhr bist du der Erste, der's erfährt. Und bei jedem neuen Behind-the-Scenes-Video.</div>
            </div>
          </div>
          <button id="pushBtn" class="btn btn-primary" style="width:100%;padding:12px;font-size:14px">🔔 Push aktivieren</button>
          <button id="pushSkip" style="width:100%;background:none;border:none;color:var(--mute);font-size:12px;margin-top:8px;cursor:pointer">Später</button>
        </div>

        <div id="pushDone" style="display:none;background:#e8f5ec;border:1px solid #a8d8be;color:#1a8c63;padding:14px;border-radius:10px;font-size:13px;font-weight:600;margin-bottom:18px">✓ Push aktiviert — wir melden uns!</div>

        <a href="https://community.glulando.de/register" class="btn btn-secondary" style="display:inline-block">Jetzt auch zur Free-Community →</a>
      </div>
    </div>
  </div>
</section>

<!-- WIE FUNKTIONIERT'S -->
<section class="fnd-sec" style="background:var(--surface)">
  <div class="container">
    <div class="text-center mb-40" style="max-width:680px;margin:0 auto 40px">
      <span class="chip chip-gold mb-12" data-reveal>Die Strategie</span>
      <h2 data-reveal data-reveal-delay="1">Abo oder Lifetime — beides ist fair.</h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:18px auto 0">Beim Launch-Tag öffnen wir nur den Lifetime-Deal. Das reguläre Abo startet einige Wochen später. Hier ist warum — und wie du davon profitierst.</p>
    </div>
    <div class="grid grid-2" style="max-width:920px;margin:0 auto">
      <div class="card" data-reveal style="background:#fff">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg></div>
        <h3>Lifetime-Deal (Founders)</h3>
        <p style="color:var(--mute);font-size:14.5px;margin-bottom:14px">Einmalige Investition. Du sicherst dir das Heute-Bundle für immer. Bei zukünftigen Modulen bekommst du als Founder einen Treuepreis (399€ statt 599€) im 7-Tage-Fenster.</p>
        <ul class="checks" style="font-size:13.5px"><li>Einmalzahlung — kein monatliches Abo</li><li>Heute-Funktionen lebenslang</li><li>Treuepreis-Recht auf neue Module</li><li>Founders-Status in der Community</li><li>Direkter Einfluss auf Roadmap</li></ul>
      </div>
      <div class="card" data-reveal data-reveal-delay="1" style="background:#fff">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
        <h3>Reguläres Abo (später)</h3>
        <p style="color:var(--mute);font-size:14.5px;margin-bottom:14px">Startet einige Wochen nach dem Launch. Monatlich kündbar. Du bekommst alle zukünftigen Module automatisch und ohne Aufpreis — Rundum-sorglos.</p>
        <ul class="checks" style="font-size:13.5px"><li>Monatlich oder jährlich zahlen</li><li>Alle Module immer inklusive</li><li>Kein Aufpreis für Updates</li><li>Niedrige Einstiegshürde</li><li>Jederzeit kündbar</li></ul>
      </div>
    </div>
    <p style="text-align:center;margin-top:32px;color:var(--mute);font-size:14px;max-width:700px;margin-left:auto;margin-right:auto">Beide Wege sind <strong style="color:var(--ink)">fair und legitim</strong>. Lifetime = einmal investieren mit Treuepreis-Vorteil. Abo = entspannt monatlich zahlen mit allen Updates inklusive. Du entscheidest.</p>
  </div>
</section>

<!-- WHAT YOU GET -->
<section class="fnd-sec">
  <div class="container">
    <div class="text-center mb-40"><span class="chip chip-gold mb-12" data-reveal>Vor dem Launch</span><h2 data-reveal data-reveal-delay="1">Was du auf der Founders-Liste bekommst</h2></div>
    <div class="grid grid-3" style="max-width:1000px;margin:0 auto">
      <div class="card" data-reveal>
        <div style="width:36px;height:36px;border-radius:8px;background:var(--gold-bg);border:1px solid var(--gold);display:grid;place-items:center;font-weight:900;color:#8a6a1f;margin-bottom:14px">1</div>
        <h3 style="font-size:17px">Behind-the-Scenes-Videos</h3>
        <p style="color:var(--mute);font-size:14px">Wöchentliche Einblicke in die Entwicklung — Features, Architektur, echte Probleme & Lösungen.</p>
      </div>
      <div class="card" data-reveal data-reveal-delay="1">
        <div style="width:36px;height:36px;border-radius:8px;background:var(--gold-bg);border:1px solid var(--gold);display:grid;place-items:center;font-weight:900;color:#8a6a1f;margin-bottom:14px">2</div>
        <h3 style="font-size:17px">Bevorzugter Launch-Zugang</h3>
        <p style="color:var(--mute);font-size:14px">Am 11.06.2026 um 20:00 Uhr bekommst du eine Email + Push, sobald die Founders-Slots verfügbar sind.</p>
      </div>
      <div class="card" data-reveal data-reveal-delay="2">
        <div style="width:36px;height:36px;border-radius:8px;background:var(--gold-bg);border:1px solid var(--gold);display:grid;place-items:center;font-weight:900;color:#8a6a1f;margin-bottom:14px">3</div>
        <h3 style="font-size:17px">Roadmap-Mitsprache</h3>
        <p style="color:var(--mute);font-size:14px">Founder-Umfragen entscheiden mit, welche Features als nächstes priorisiert werden. Du gestaltest mit.</p>
      </div>
    </div>
  </div>
</section>

<!-- FAQ -->
<section class="fnd-sec" style="background:var(--surface)">
  <div class="container" style="max-width:760px">
    <div class="text-center mb-40"><span class="chip chip-gold mb-12" data-reveal>FAQ</span><h2 data-reveal data-reveal-delay="1">Häufige Fragen</h2></div>
    <?php foreach([
      ['Was kostet der Founders-Lifetime-Deal?','Den exakten Preis veröffentlichen wir am Launch-Tag. Er liegt einmalig im niedrigen dreistelligen Bereich und ist deutlich günstiger als 24 Monate Abo. Founders bekommen den Lifetime-Status zum besten Preis, der je angeboten wird.'],
      ['Warum öffnet ihr beim Launch nur Lifetime, kein Abo?','Wir starten mit einem fokussierten Founders-Window. Das Abo startet wenige Wochen später. So können wir uns am Launch-Tag voll auf die ersten 100 Founders konzentrieren und Service-Qualität sichern.'],
      ['Was ist mit zukünftigen Modulen (Webinar, Voice-Clone, etc.)?','Founders-Lifetime enthält das Heute-Bundle. Neue Module (alle 3 Monate) sind separate Add-ons — Founders bekommen sie aber im 7-Tage-Fenster zum Treuepreis (z.B. 399€ statt 599€), bevor der Vollpreis aktiv wird.'],
      ['Kann ich später vom Abo zum Founders-Status wechseln?','Nein — Founders-Status bekommst du nur am Launch-Tag. Nach Schließung des Slots kann sich niemand mehr nachträglich einkaufen, egal zu welchem Preis. Echte Knappheit, keine Marketing-Lüge.'],
      ['Was passiert mit meinen Daten bis zum Launch?','Wir speichern deine Email + Name in einem DSGVO-konformen System (Server in Deutschland). Du bekommst Behind-the-Scenes-Videos und die Launch-Notification. Kein Spam, jederzeit abbestellbar.'],
      ['Bekomme ich auch Push-Benachrichtigungen?','Ja, optional — direkt nach deinem Eintrag fragen wir dich, ob du Push aktivieren willst. So bekommst du Launch-Reminder direkt aufs Handy.'],
      ['Was wenn alle 100 Slots schon weg sind, bevor ich auf der Liste bin?','Solange du auf der Liste bist und am Launch-Tag schnell bist, hast du Vorrang gegenüber Nicht-Listenmitgliedern. Erst kommen Founders-Listenmitglieder dran, dann öffnen wir öffentlich (falls noch Slots übrig).'],
    ] as $i=>$faq): ?>
    <details data-reveal data-reveal-delay="<?=min($i,4)?>" style="background:#fff;border:1px solid var(--border);border-radius:var(--r-sm);margin-bottom:10px;padding:18px 20px;cursor:pointer"><summary style="font-weight:700;font-size:15px;list-style:none;display:flex;justify-content:space-between;align-items:center;color:var(--ink);gap:12px"><?=$faq[0]?><span style="color:var(--gold-2);font-size:24px;transition:transform .2s;font-weight:300;flex-shrink:0">+</span></summary><p style="color:var(--mute);font-size:14.5px;margin-top:12px;line-height:1.7"><?=$faq[1]?></p></details>
    <?php endforeach; ?>
  </div>
</section>

<!-- FINAL CTA -->
<section class="fnd-sec" style="text-align:center;background:linear-gradient(135deg,var(--gold-bg),#fff)">
  <div class="container">
    <h2 data-reveal>Sei Founder. Sei dabei.</h2>
    <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 32px">100 Slots. Einmalig. Am 11. Juni 2026 um 20:00 Uhr.</p>
    <div data-reveal data-reveal-delay="2"><a href="#waitlistForm" onclick="document.getElementById('fEmail').focus();return false" class="btn btn-primary">Founders-Slot reservieren →</a></div>
  </div>
</section>

<script>
// Slot-Counter laden
fetch('/api/v1/marketing/founders-stats').then(r=>r.json()).then(d=>{
  if(!d||!d.success)return;
  const data=d.data||d;
  document.getElementById('slotsRemaining').textContent=data.remaining;
  document.getElementById('slotsCap').textContent=data.cap;
  document.getElementById('slotsBar').style.width=data.percent+'%';
}).catch(()=>{document.getElementById('slotsRemaining').textContent='100';});

// FAQ Toggle
document.querySelectorAll('details').forEach(d=>d.addEventListener('toggle',()=>{const s=d.querySelector('summary span');if(s)s.style.transform=d.open?'rotate(45deg)':'rotate(0)'}));

// Form Submit
let savedEmail='';
document.getElementById('waitlistForm').addEventListener('submit',async e=>{
  e.preventDefault();
  const name=document.getElementById('fName').value.trim();
  const email=document.getElementById('fEmail').value.trim();
  const consent=document.getElementById('fConsent').checked;
  const errBox=document.getElementById('formError');
  const btn=document.getElementById('submitBtn');
  errBox.style.display='none';
  if(!email||!email.includes('@')){errBox.textContent='Bitte gib eine g\u00fcltige E-Mail ein.';errBox.style.display='block';return;}
  if(!consent){errBox.textContent='Bitte stimme der Datenschutzerkl\u00e4rung und den AGB zu.';errBox.style.display='block';return;}
  btn.disabled=true;btn.textContent='Wird gesendet\u2026';
  try{
    const r=await fetch('/api/v1/marketing/waitlist',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({name,email,utm_source:new URLSearchParams(location.search).get('utm_source')||''})});
    const d=await r.json();
    if(!d.success){errBox.textContent=(d.message||d.error||'Etwas ist schiefgelaufen.');errBox.style.display='block';btn.disabled=false;btn.textContent='Founders-Slot reservieren \u2192';return;}
    savedEmail=email;
    document.getElementById('formIntro').style.display='none';
    document.getElementById('waitlistForm').style.display='none';
    document.getElementById('formSuccess').style.display='block';
    if(d.data&&d.data.position){document.getElementById('positionMsg').textContent='Du bist auf Position #'+d.data.position+' der Founders-Liste.';}
    if(!('serviceWorker' in navigator)||!('PushManager' in window)||Notification.permission==='denied'){
      document.getElementById('pushOptIn').style.display='none';
    }
  }catch(err){errBox.textContent='Verbindungsfehler. Bitte versuche es erneut.';errBox.style.display='block';btn.disabled=false;btn.textContent='Founders-Slot reservieren \u2192';}
});

// Push Opt-in
document.getElementById('pushBtn').addEventListener('click',async ()=>{
  const btn=document.getElementById('pushBtn');
  btn.disabled=true;btn.textContent='\u23f3 Aktiviere\u2026';
  const ok=await GlAnonPush.subscribe(savedEmail);
  if(ok){
    document.getElementById('pushOptIn').style.display='none';
    document.getElementById('pushDone').style.display='block';
  }else{
    btn.disabled=false;btn.textContent='\uD83D\uDD14 Push aktivieren';
    alert('Push konnte nicht aktiviert werden. Pr\u00fcfe deine Browser-Einstellungen.');
  }
});
document.getElementById('pushSkip').addEventListener('click',()=>{document.getElementById('pushOptIn').style.display='none'});
</script>
<?php require __DIR__.'/_layout-end.php'; ?>
