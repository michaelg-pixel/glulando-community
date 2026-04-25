<?php
$meta=['title'=>'Preise — Glulando-Pläne ab 69€/Monat','description'=>'Starter 69€, Pro 99€, Business 149€, Enterprise 199€/Monat. Alle Pläne mit 7 Tagen kostenfreier Testphase. Keine Einrichtungsgebühr, jederzeit kündbar.','canonical'=>'https://glulando.de/preise','active'=>'pricing'];
require __DIR__.'/_layout-start.php';
?>
<section style="padding:80px 0 30px;position:relative">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;text-align:center;max-width:780px;margin:0 auto">
    <span class="eyebrow" data-reveal><span class="dot"></span>7 Tage kostenfrei testen · Lifetime-Upgrades inklusive</span>
    <h1 data-reveal data-reveal-delay="1">Einfache Preise. <span class="gold-grad">Alle Features inklusive.</span></h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Keine versteckten Gebühren. Keine Setup-Kosten. Jederzeit kündbar. Alle zukünftigen Launches automatisch in deinem Plan.</p>
    <div data-reveal data-reveal-delay="3" style="display:inline-flex;background:#fff;border:1px solid var(--border);border-radius:999px;padding:4px;margin-top:28px">
      <button id="bMonthly" style="padding:8px 18px;border-radius:999px;background:var(--gold);color:var(--ink);font-weight:700;font-size:13.5px">Monatlich</button>
      <button id="bYearly" style="padding:8px 18px;border-radius:999px;color:var(--mute);font-weight:600;font-size:13.5px">Jährlich <span style="color:var(--accent);font-size:11px;margin-left:4px">−20%</span></button>
    </div>
  </div>
</section>

<!-- PLANS GRID -->
<section style="padding:30px 0 60px">
  <div class="container">
    <div class="grid grid-4" style="gap:18px;align-items:stretch">
      <!-- FREE -->
      <div class="card" data-reveal>
        <div style="font-size:13px;color:var(--mute);font-weight:700;margin-bottom:6px">Free Member</div>
        <div style="font-size:36px;font-weight:900;letter-spacing:-.02em;line-height:1">0 €</div>
        <div style="font-size:13px;color:var(--dim);margin-bottom:16px">für immer kostenlos</div>
        <p style="color:var(--mute);font-size:13.5px;margin-bottom:18px">Tritt der Glulando-Insider-Community bei und nutze KI-Features.</p>
        <ul class="checks" style="font-size:13.5px;margin-bottom:20px"><li>Insider-Community-Zugang</li><li>10 Gratis-Credits</li><li>5 KI-Nachrichten/Tag</li><li>Kurse & Webinare ansehen</li></ul>
        <a href="https://community.glulando.de/register" class="btn btn-secondary" style="width:100%;font-size:14px;padding:11px">Beitreten</a>
      </div>
      <!-- STARTER (FOKUS) -->
      <div class="card" data-reveal data-reveal-delay="1" style="border:2px solid var(--gold);position:relative;transform:translateY(-8px);background:linear-gradient(180deg,#fff,var(--gold-bg))">
        <div style="position:absolute;top:-12px;left:50%;transform:translateX(-50%);background:var(--gold);color:var(--ink);padding:5px 14px;border-radius:999px;font-size:11px;font-weight:800;white-space:nowrap;letter-spacing:.3px">★ BELIEBTESTER</div>
        <div style="font-size:13px;color:#8a6a1f;font-weight:700;margin-bottom:6px">Starter</div>
        <div style="font-size:36px;font-weight:900;letter-spacing:-.02em;line-height:1" data-price="69">69 €</div>
        <div style="font-size:13px;color:var(--dim);margin-bottom:16px"><span data-period>pro Monat</span></div>
        <p style="color:var(--mute);font-size:13.5px;margin-bottom:18px">Eigene Community auf deiner Subdomain — alles drin.</p>
        <ul class="checks" style="font-size:13.5px;margin-bottom:20px"><li>Eigene Subdomain + SSL</li><li>KI-Coach mit deinem Wissen</li><li>300 Credits/Monat</li><li>Kurse, Webinare, Funnel</li><li>Bis 500 Members</li></ul>
        <a href="https://app.glulando.de/signup?plan=starter" class="btn btn-primary" style="width:100%;font-size:14px;padding:11px">7 Tage testen</a>
      </div>
      <!-- PRO -->
      <div class="card" data-reveal data-reveal-delay="2">
        <div style="font-size:13px;color:var(--mute);font-weight:700;margin-bottom:6px">Pro</div>
        <div style="font-size:36px;font-weight:900;letter-spacing:-.02em;line-height:1" data-price="99">99 €</div>
        <div style="font-size:13px;color:var(--dim);margin-bottom:16px"><span data-period>pro Monat</span></div>
        <p style="color:var(--mute);font-size:13.5px;margin-bottom:18px">Mehr Power, mehr Members, mehr Automatisierung.</p>
        <ul class="checks" style="font-size:13.5px;margin-bottom:20px"><li>Alles aus Starter</li><li>700 Credits/Monat</li><li>Bis 2.000 Members</li><li>SmartCRM + KI-Telefonie</li><li>Voice-Clone (ElevenLabs)</li></ul>
        <a href="https://app.glulando.de/signup?plan=pro" class="btn btn-secondary" style="width:100%;font-size:14px;padding:11px">Pro starten</a>
      </div>
      <!-- BUSINESS -->
      <div class="card" data-reveal data-reveal-delay="3">
        <div style="font-size:13px;color:var(--mute);font-weight:700;margin-bottom:6px">Business</div>
        <div style="font-size:36px;font-weight:900;letter-spacing:-.02em;line-height:1" data-price="149">149 €</div>
        <div style="font-size:13px;color:var(--dim);margin-bottom:16px"><span data-period>pro Monat</span></div>
        <p style="color:var(--mute);font-size:13.5px;margin-bottom:18px">Skalieren mit Custom-Domain & White-Label.</p>
        <ul class="checks" style="font-size:13.5px;margin-bottom:20px"><li>Alles aus Pro</li><li>1.500 Credits/Monat</li><li>Custom-Domain inkl. SSL</li><li>White-Label (kein Branding)</li><li>Unlimited Members</li></ul>
        <a href="https://app.glulando.de/signup?plan=business" class="btn btn-secondary" style="width:100%;font-size:14px;padding:11px">Business starten</a>
      </div>
    </div>
    <p style="text-align:center;margin-top:32px;color:var(--mute);font-size:14px">Brauchst du mehr? <a href="https://app.glulando.de/signup?plan=enterprise" style="color:#8a6a1f;font-weight:700">Enterprise-Plan ab 199 €/M →</a></p>
  </div>
</section>

<!-- LIFETIME PROMISE BANNER -->
<section style="padding:0 0 60px">
  <div class="container">
    <div class="card" data-reveal style="max-width:880px;margin:0 auto;background:linear-gradient(135deg,var(--gold-bg),#fff);border-color:var(--gold);padding:28px;display:flex;gap:20px;align-items:center;flex-wrap:wrap">
      <div style="width:54px;height:54px;background:var(--gold);border-radius:12px;display:grid;place-items:center;flex-shrink:0"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#0f0f0f" stroke-width="2.5"><path d="M12 2l3 7h7l-5.5 4 2 7L12 16l-6.5 4 2-7L2 9h7z"/></svg></div>
      <div style="flex:1;min-width:240px">
        <h3 style="font-size:1.2rem;margin-bottom:4px">Was du heute kaufst — bekommt für immer alle Updates.</h3>
        <p style="color:var(--mute);font-size:14.5px">8 Launches alle 3 Monate. Voice-Clone, KI-Telefonie, Avatar-Studio, Auto-Pilot, Member-Landing-Pages — alles inklusive sobald live. Kein Aufpreis.</p>
      </div>
    </div>
  </div>
</section>

<!-- COMPARISON -->
<section style="padding:60px 0;background:var(--surface)">
  <div class="container">
    <div class="text-center mb-40"><span class="chip chip-gold mb-12" data-reveal>Vergleich</span><h2 data-reveal data-reveal-delay="1">Glulando vs. die anderen</h2></div>
    <div data-reveal style="overflow-x:auto;background:#fff;border:1px solid var(--border);border-radius:14px;padding:8px"><table style="width:100%;border-collapse:separate;border-spacing:0;min-width:680px;font-size:14px">
      <thead><tr><th style="text-align:left;padding:16px 14px;color:var(--mute);font-weight:600;font-size:13px"></th><th style="padding:16px 14px;background:var(--gold-bg);border-radius:8px 8px 0 0;font-weight:800;color:#8a6a1f">Glulando</th><th style="padding:16px 14px;color:var(--mute);font-weight:600">Kajabi</th><th style="padding:16px 14px;color:var(--mute);font-weight:600">Mentortools</th><th style="padding:16px 14px;color:var(--mute);font-weight:600">FunnelCockpit</th></tr></thead>
      <tbody>
        <?php foreach([
          ['Preis ab','69 €/M','149 $/M','49 €/M','67 €/M'],
          ['KI-Coach (eigenes Wissen)','✅','—','—','—'],
          ['Voice-Clone','✅','—','—','—'],
          ['Community-Feed','✅','✅','✅','—'],
          ['Funnel-Builder','✅','✅','—','✅'],
          ['Webinare (Evergreen)','✅','—','—','—'],
          ['Custom-Domain inkl. SSL','✅','✅','✅','✅'],
          ['DSGVO + Server in EU','✅','—','✅','✅'],
          ['Eigene API-Keys nutzbar','✅','—','—','—'],
          ['Alle Features inklusive Updates','✅','—','—','—'],
        ] as $row): ?>
        <tr><td style="padding:14px 14px;border-bottom:1px solid var(--border);color:var(--ink-2);font-weight:500"><?=$row[0]?></td><td style="padding:14px 14px;border-bottom:1px solid var(--border);background:var(--gold-bg);font-weight:700;color:var(--ink)"><?=$row[1]?></td><td style="padding:14px 14px;border-bottom:1px solid var(--border);color:var(--mute)"><?=$row[2]?></td><td style="padding:14px 14px;border-bottom:1px solid var(--border);color:var(--mute)"><?=$row[3]?></td><td style="padding:14px 14px;border-bottom:1px solid var(--border);color:var(--mute)"><?=$row[4]?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</section>

<!-- FAQ -->
<section style="padding:60px 0">
  <div class="container" style="max-width:760px">
    <div class="text-center mb-40"><span class="chip chip-gold mb-12" data-reveal>FAQ</span><h2 data-reveal data-reveal-delay="1">Häufige Fragen</h2></div>
    <?php foreach([
      ['Bekomme ich neue Features auch nach dem Kauf?','Ja — und das ist garantiert. Alle 3 Monate launchen wir neue Funktionen. Wer einen aktiven Plan hat, bekommt jedes Update automatisch und ohne Aufpreis. Lifetime-Upgrades, solange dein Abo läuft.'],
      ['Was passiert mit Features, die noch in Entwicklung sind?','Auf der Features-Seite siehst du den Status jedes Features (Live, Beta, Q3 2026, Geplant). Die Roadmap ist transparent. Sobald ein Feature live geht, ist es automatisch in deinem bestehenden Plan enthalten.'],
      ['Kann ich jederzeit kündigen?','Ja. Alle Pläne sind monatlich kündbar — keine Mindestlaufzeit, keine Vertragsbindung. Du behältst Zugang bis zum Ende der bezahlten Periode.'],
      ['Was passiert nach den 7 Tagen?','Du wirst automatisch in den gewählten Plan überführt. Wenn du vorher kündigst, fallen keine Kosten an. Wir erinnern dich 24h vorher per E-Mail.'],
      ['Kann ich meine eigenen API-Keys nutzen?','Ja. Glulando unterstützt eigene Keys für OpenAI, Anthropic, Gemini, ElevenLabs, Cartesia, fal.ai und mehr. So zahlst du nur das, was du wirklich verbrauchst.'],
      ['Sind meine Daten DSGVO-konform?','Server in Deutschland (Hostinger/Hetzner), AVV-Verträge mit allen AI-Anbietern. EU AI Act Article 50 wird ab August 2026 vollständig unterstützt.'],
      ['Was sind Credits?','Credits zahlen Premium-KI-Features (Bild-Generierung, Video-Rendering, Voice-Clone). Jeder Plan hat ein monatliches Inklusiv-Kontingent. Zukauf jederzeit möglich.'],
      ['Kann ich von Kajabi/Mentortools wechseln?','Ja. Wir bieten kostenlosen Migrations-Service ab Pro-Plan. Member, Kurse und Inhalte werden übernommen.'],
    ] as $i=>$faq): ?>
    <details data-reveal data-reveal-delay="<?=min($i,4)?>" style="background:#fff;border:1px solid var(--border);border-radius:var(--r-sm);margin-bottom:10px;padding:18px 20px;cursor:pointer"><summary style="font-weight:700;font-size:15px;list-style:none;display:flex;justify-content:space-between;align-items:center;color:var(--ink)"><?=$faq[0]?><span style="color:var(--gold-2);font-size:24px;transition:transform .2s;font-weight:300">+</span></summary><p style="color:var(--mute);font-size:14.5px;margin-top:12px;line-height:1.7"><?=$faq[1]?></p></details>
    <?php endforeach; ?>
  </div>
</section>

<section style="padding:60px 0;text-align:center;background:linear-gradient(135deg,var(--gold-bg),#fff)">
  <div class="container"><h2 data-reveal>Noch Fragen?</h2><p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 32px">Schreib uns oder buche eine 15-min Demo.</p>
  <div data-reveal data-reveal-delay="2" style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap"><a href="https://app.glulando.de/signup?plan=starter" class="btn btn-primary">Pro starten — 69 €/M</a><a href="/demo" class="btn btn-secondary">Demo buchen</a></div></div>
</section>

<script>
const bM=document.getElementById('bMonthly'),bY=document.getElementById('bYearly');
function setBilling(yearly){
  document.querySelectorAll('[data-price]').forEach(el=>{const m=parseInt(el.dataset.price);el.textContent=(yearly?Math.round(m*0.8):m)+' €';});
  document.querySelectorAll('[data-period]').forEach(el=>el.textContent=yearly?'pro Monat (jährl. abger.)':'pro Monat');
  if(yearly){bY.style.background='var(--gold)';bY.style.color='var(--ink)';bY.style.fontWeight='700';bM.style.background='';bM.style.color='var(--mute)';bM.style.fontWeight='600';}
  else{bM.style.background='var(--gold)';bM.style.color='var(--ink)';bM.style.fontWeight='700';bY.style.background='';bY.style.color='var(--mute)';bY.style.fontWeight='600';}
}
bM.onclick=()=>setBilling(false);bY.onclick=()=>setBilling(true);
document.querySelectorAll('details').forEach(d=>d.addEventListener('toggle',()=>{const s=d.querySelector('summary span');if(s)s.style.transform=d.open?'rotate(45deg)':'rotate(0)'}));
</script>
<?php require __DIR__.'/_layout-end.php'; ?>
