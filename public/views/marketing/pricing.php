<?php
$meta=['title'=>'Preise — 69€/Monat. Alles inklusive.','description'=>'Ein Plan, ein Preis: 69€/Monat oder 759€/Jahr (1 Monat geschenkt). Eigene Subdomain, KI-Coach, alle Features inklusive. 7 Tage kostenfrei testen.','canonical'=>'https://glulando.de/preise','active'=>'pricing'];
require __DIR__.'/_layout-start.php';
?>
<section style="padding:80px 0 30px;position:relative">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;text-align:center;max-width:780px;margin:0 auto">
    <span class="eyebrow" data-reveal><span class="dot"></span>Founders-Preis · Lifetime-Upgrades inklusive</span>
    <h1 data-reveal data-reveal-delay="1">Ein Plan. Ein Preis. <span class="gold-grad">Alles drin.</span></h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Keine Pakete, kein "Pro vs. Business"-Verwirrspiel. Du bekommst alle Funktionen — und alle zukünftigen Features automatisch dazu.</p>
  </div>
</section>

<!-- ONE PLAN BIG CARD -->
<section style="padding:30px 0 60px">
  <div class="container">
    <div class="card" data-reveal style="max-width:880px;margin:0 auto;border:2px solid var(--gold);background:linear-gradient(180deg,#fff,var(--gold-bg));padding:48px 40px;position:relative;overflow:hidden;box-shadow:var(--shadow-strong)">
      <div style="position:absolute;top:-30px;right:-30px;width:200px;height:200px;border-radius:50%;background:radial-gradient(circle,var(--gold-bg-strong),transparent 70%);pointer-events:none"></div>
      <div style="display:flex;gap:8px;margin-bottom:18px;flex-wrap:wrap"><span class="chip chip-gold">★ FOUNDERS-PREIS</span><span class="chip">Aktiv bis Q3 2026</span></div>

      <h2 style="font-size:1.6rem;margin-bottom:6px">Glulando Founders-Plan</h2>
      <p style="color:var(--mute);font-size:15px;margin-bottom:32px">Alle Features. Eigene Subdomain. KI-Coach mit deinem Wissen.</p>

      <!-- Toggle -->
      <div style="display:inline-flex;background:#fff;border:1px solid var(--border);border-radius:999px;padding:4px;margin-bottom:24px">
        <button id="bMonthly" style="padding:8px 18px;border-radius:999px;background:var(--gold);color:var(--ink);font-weight:700;font-size:13.5px">Monatlich</button>
        <button id="bYearly" style="padding:8px 18px;border-radius:999px;color:var(--mute);font-weight:600;font-size:13.5px">Jährlich <span style="color:var(--accent);font-size:11px;margin-left:4px;font-weight:700">−1 Monat geschenkt</span></button>
      </div>

      <!-- Price -->
      <div id="priceBlock" style="display:flex;align-items:baseline;gap:10px;margin-bottom:8px;flex-wrap:wrap">
        <div style="font-size:64px;font-weight:900;letter-spacing:-.03em;line-height:1" id="priceMain">69 €</div>
        <div style="font-size:18px;color:var(--mute);font-weight:500" id="pricePeriod">/ Monat</div>
      </div>
      <p id="priceNote" style="color:var(--mute);font-size:14px;margin-bottom:32px">Monatlich abgerechnet · jederzeit kündbar</p>

      <!-- Features grid -->
      <div class="grid grid-2" style="gap:24px;margin-bottom:32px">
        <ul class="checks" style="font-size:14.5px"><li>Eigene Subdomain mit Wildcard-SSL</li><li>KI-Coach mit deinem Wissen (RAG)</li><li>Voice-Clone (ElevenLabs / Cartesia)</li><li>Komplette Funnel-Builder Suite</li><li>Landing-Page-Builder mit KI-Texten</li><li>Evergreen-Webinare (3 Modi)</li><li>SmartCRM mit KI-Lead-Scoring</li></ul>
        <ul class="checks" style="font-size:14.5px"><li>KI-Kurs-Autopilot (Skript→Video→CDN)</li><li>Community-Feed + Spaces</li><li>Push-Benachrichtigungen (eigener VAPID)</li><li>Bunny.net Video-CDN inklusive</li><li>Bis 500 Members · 300 Credits/Monat</li><li>DSGVO-konform · Server in Deutschland</li><li><strong style="color:#8a6a1f">Alle zukünftigen Features inklusive</strong></li></ul>
      </div>

      <a href="https://app.glulando.de/signup?plan=starter" class="btn btn-primary" style="width:100%;padding:16px;font-size:16px">7 Tage kostenfrei testen → Founders-Preis sichern</a>
      <p style="color:var(--mute);font-size:12.5px;margin-top:14px;text-align:center">Keine Kreditkarte. Keine Setup-Gebühr. Jederzeit kündbar.</p>
    </div>

    <!-- Free Tier Card -->
    <div data-reveal data-reveal-delay="1" style="max-width:880px;margin:24px auto 0;background:#fff;border:1px solid var(--border);border-radius:14px;padding:24px 28px;display:flex;gap:18px;align-items:center;flex-wrap:wrap">
      <div style="flex:1;min-width:240px">
        <div class="chip mb-12">Kostenlos · Member</div>
        <h3 style="font-size:18px;margin-bottom:4px">Lieber erstmal reinschauen?</h3>
        <p style="color:var(--mute);font-size:14px">Tritt der Glulando-Insider-Community bei. Free, mit 10 Gratis-Credits, KI-Coach-Zugang, allen Kursen & Webinaren.</p>
      </div>
      <a href="https://community.glulando.de/register" class="btn btn-secondary">Kostenlos beitreten</a>
    </div>
  </div>
</section>

<!-- FOUNDERS LOCK PROMISE -->
<section style="padding:60px 0;background:var(--surface)">
  <div class="container">
    <div class="text-center mb-40" style="max-width:740px;margin:0 auto 40px"><span class="chip chip-gold mb-12" data-reveal>Founders-Versprechen</span><h2 data-reveal data-reveal-delay="1">Dein Preis bleibt. Auch wenn der Listenpreis steigt.</h2></div>
    <div class="grid grid-3" style="max-width:1000px;margin:0 auto">
      <div class="card" data-reveal style="background:#fff">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg></div>
        <h3>Preis-Lock auf Lebenszeit</h3>
        <p style="color:var(--mute);font-size:14.5px">Wer jetzt einsteigt, zahlt 69€ — auch wenn wir nach Launch #2 (Q3 2026) den Listenpreis auf 89€ erhöhen. Du bleibst bei deinem Founders-Preis. Garantiert, schriftlich.</p>
      </div>
      <div class="card" data-reveal data-reveal-delay="1" style="background:#fff">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3 7h7l-5.5 4 2 7L12 16l-6.5 4 2-7L2 9h7z"/></svg></div>
        <h3>Founders-Status</h3>
        <p style="color:var(--mute);font-size:14.5px">Sichtbares Founders-Badge in der Community. Exklusive Founders-Q&As mit dem Gründer. Direkter Einfluss auf Roadmap-Prioritäten.</p>
      </div>
      <div class="card" data-reveal data-reveal-delay="2" style="background:#fff">
        <div class="card-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></div>
        <h3>Lifetime-Upgrades</h3>
        <p style="color:var(--mute);font-size:14.5px">Alle 8 Launches der nächsten 2 Jahre — automatisch in deinem Plan. Voice-Clone, KI-Telefonie, Avatar-Studio, alles. Kein Aufpreis. Solange dein Abo läuft.</p>
      </div>
    </div>
  </div>
</section>

<!-- COMPARISON -->
<section style="padding:60px 0">
  <div class="container">
    <div class="text-center mb-40"><span class="chip chip-gold mb-12" data-reveal>Vergleich</span><h2 data-reveal data-reveal-delay="1">Glulando vs. die anderen</h2></div>
    <div data-reveal style="overflow-x:auto;background:#fff;border:1px solid var(--border);border-radius:14px;padding:8px"><table style="width:100%;border-collapse:separate;border-spacing:0;min-width:680px;font-size:14px">
      <thead><tr><th style="text-align:left;padding:16px 14px;color:var(--mute);font-weight:600;font-size:13px"></th><th style="padding:16px 14px;background:var(--gold-bg);border-radius:8px 8px 0 0;font-weight:800;color:#8a6a1f">Glulando</th><th style="padding:16px 14px;color:var(--mute);font-weight:600">Kajabi</th><th style="padding:16px 14px;color:var(--mute);font-weight:600">Mentortools</th><th style="padding:16px 14px;color:var(--mute);font-weight:600">FunnelCockpit</th></tr></thead>
      <tbody>
        <?php foreach([
          ['Preis','69 €/M','149 $/M','49 €/M','67 €/M'],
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
<section style="padding:60px 0;background:var(--surface)">
  <div class="container" style="max-width:760px">
    <div class="text-center mb-40"><span class="chip chip-gold mb-12" data-reveal>FAQ</span><h2 data-reveal data-reveal-delay="1">Häufige Fragen</h2></div>
    <?php foreach([
      ['Was ist der Founders-Preis?','69€/M ist unser Founders-Preis für Frühentschlossene. Nach Launch #2 (Q3 2026) erhöhen wir den Listenpreis auf 89€/M. Wer vorher einsteigt, behält 69€ — solange dein Abo läuft. Schriftlich garantiert in den AGB.'],
      ['Bekomme ich neue Features auch nach dem Kauf?','Ja — und das ist garantiert. Alle 3 Monate launchen wir neue Funktionen (8 Launches in 2 Jahren). Wer einen aktiven Plan hat, bekommt jedes Update automatisch und ohne Aufpreis.'],
      ['Was bedeutet "1 Monat geschenkt" beim Jahresplan?','Statt 12 × 69€ = 828€ zahlst du nur 759€ pro Jahr. Effektiv zahlst du nur 11 Monate und bekommst den 12. Monat geschenkt.'],
      ['Was passiert mit Features, die noch in Entwicklung sind?','Auf den Feature-Seiten siehst du den Status (Live, Beta, Q3 2026, Geplant). Die Roadmap ist transparent. Sobald ein Feature live geht, ist es automatisch in deinem Plan enthalten.'],
      ['Kann ich jederzeit kündigen?','Ja. Monatlich kündbar — keine Mindestlaufzeit. Du behältst Zugang bis zum Ende der bezahlten Periode. Bei Wieder-Eintritt nach Q3 2026 gilt der dann aktuelle Listenpreis.'],
      ['Was passiert nach den 7 Tagen?','Du wirst automatisch in den Plan überführt. Wenn du vorher kündigst, fallen keine Kosten an. Wir erinnern dich 24h vorher per E-Mail.'],
      ['Kann ich meine eigenen API-Keys nutzen?','Ja. Glulando unterstützt eigene Keys für OpenAI, Anthropic, Gemini, ElevenLabs, Cartesia, fal.ai und mehr. Spart Credits.'],
      ['Sind meine Daten DSGVO-konform?','Server in Deutschland (Hostinger), AVV-Verträge mit allen AI-Anbietern. EU AI Act Article 50 wird ab August 2026 vollständig unterstützt.'],
      ['Kann ich von Kajabi/Mentortools wechseln?','Ja. Wir bieten kostenlosen Migrations-Service. Member, Kurse und Inhalte werden übernommen.'],
    ] as $i=>$faq): ?>
    <details data-reveal data-reveal-delay="<?=min($i,4)?>" style="background:#fff;border:1px solid var(--border);border-radius:var(--r-sm);margin-bottom:10px;padding:18px 20px;cursor:pointer"><summary style="font-weight:700;font-size:15px;list-style:none;display:flex;justify-content:space-between;align-items:center;color:var(--ink)"><?=$faq[0]?><span style="color:var(--gold-2);font-size:24px;transition:transform .2s;font-weight:300">+</span></summary><p style="color:var(--mute);font-size:14.5px;margin-top:12px;line-height:1.7"><?=$faq[1]?></p></details>
    <?php endforeach; ?>
  </div>
</section>

<section style="padding:60px 0;text-align:center;background:linear-gradient(135deg,var(--gold-bg),#fff)">
  <div class="container"><h2 data-reveal>Bereit, Founder zu werden?</h2><p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 32px">7 Tage kostenfrei testen. Founders-Preis sichern bevor er weg ist.</p>
  <div data-reveal data-reveal-delay="2" style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap"><a href="https://app.glulando.de/signup?plan=starter" class="btn btn-primary">Founders-Preis sichern — 69 €/M</a><a href="/demo" class="btn btn-secondary">Demo ansehen</a></div></div>
</section>

<script>
const bM=document.getElementById('bMonthly'),bY=document.getElementById('bYearly'),pMain=document.getElementById('priceMain'),pPeriod=document.getElementById('pricePeriod'),pNote=document.getElementById('priceNote');
function setBilling(yearly){
  if(yearly){pMain.textContent='759 €';pPeriod.textContent='/ Jahr';pNote.innerHTML='Entspricht <strong>63 €/Monat</strong> · 1 Monat geschenkt · jederzeit kündbar';bY.style.background='var(--gold)';bY.style.color='var(--ink)';bY.style.fontWeight='700';bM.style.background='';bM.style.color='var(--mute)';bM.style.fontWeight='600';}
  else{pMain.textContent='69 €';pPeriod.textContent='/ Monat';pNote.textContent='Monatlich abgerechnet · jederzeit kündbar';bM.style.background='var(--gold)';bM.style.color='var(--ink)';bM.style.fontWeight='700';bY.style.background='';bY.style.color='var(--mute)';bY.style.fontWeight='600';}
}
bM.onclick=()=>setBilling(false);bY.onclick=()=>setBilling(true);
document.querySelectorAll('details').forEach(d=>d.addEventListener('toggle',()=>{const s=d.querySelector('summary span');if(s)s.style.transform=d.open?'rotate(45deg)':'rotate(0)'}));
</script>
<?php require __DIR__.'/_layout-end.php'; ?>
