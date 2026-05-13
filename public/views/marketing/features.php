<?php
$meta=['title'=>'Features — Alle Funktionen von Glulando im Überblick','description'=>'KI-Coach, Community-Feed, KI-Verkaufsmaschine, AutoPost, Daily-Brief, KI-Support, Multi-Community. Alle Features für deine eigene Online-Community ab Launch 11.06.2026.','canonical'=>'https://glulando.de/features','active'=>'features'];
require __DIR__.'/_layout-start.php';

function fcard($slug,$icon,$title,$desc,$status='live',$badges=[],$launchInfo=''){
  $statusLabel=['live'=>'Live','beta'=>'Beta','soon'=>'Geplant','q4_2026'=>'Geplant','q1_2027'=>'Geplant','q2_2027'=>'Geplant','q3_2027'=>'Geplant','q4_2027'=>'Geplant','plan'=>'Geplant'][$status] ?? 'Live';
  $statusText=$launchInfo ?: (['live'=>'Sofort verfügbar bei Launch','beta'=>'Verfügbar · in Verbesserung','soon'=>'In Planung','q4_2026'=>'In Planung','q1_2027'=>'In Planung','q2_2027'=>'In Planung','q3_2027'=>'In Planung','q4_2027'=>'In Planung','plan'=>'In Planung'][$status] ?? '');
  $cssStatus = in_array($status,['q4_2026','q1_2027','q2_2027','q3_2027','q4_2027']) ? 'plan' : $status;
  $href = $slug === 'ki-coach' ? '/ki-coach' : '/features/'.htmlspecialchars($slug);
  echo '<a class="card" href="'.$href.'" data-reveal style="text-decoration:none;display:block;cursor:pointer">';
  echo '<div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px;gap:8px"><div class="card-icon" style="margin-bottom:0">'.$icon.'</div><span class="status '.$cssStatus.'">'.$statusLabel.'</span></div>';
  echo '<h3 style="font-size:18px">'.htmlspecialchars($title).' →</h3>';
  echo '<p style="color:var(--mute);font-size:14px;margin-bottom:14px">'.$desc.'</p>';
  if($badges){echo '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px">';foreach($badges as $b)echo '<span class="chip" style="font-size:11px">'.htmlspecialchars($b).'</span>';echo '</div>';}
  if($status!=='live' && $status!=='beta')echo '<div style="font-size:12px;color:var(--mute);font-style:italic;margin-top:8px">↗ '.$statusText.'</div>';
  echo '</a>';
}
?>
<style>
  .feat-hero{padding:80px 0 30px;position:relative}
  .feat-launch-sec{padding:50px 0}
  .feat-roadmap-line{position:absolute;left:24px;top:8px;bottom:8px;width:2px;background:linear-gradient(to bottom,var(--gold),var(--border));border-radius:2px}
  .feat-roadmap-item{position:relative;padding-left:60px;padding-bottom:32px}
  .feat-roadmap-dot{position:absolute;left:14px;top:4px;width:22px;height:22px;border-radius:50%;background:#fff;border:3px solid var(--gold)}
  @media(max-width:768px){
    .feat-hero{padding:48px 0 16px}
    .feat-launch-sec{padding:36px 0}
  }
  @media(max-width:560px){
    .feat-hero{padding:36px 0 12px}
    .feat-launch-sec{padding:28px 0}
    .feat-roadmap-line{left:14px}
    .feat-roadmap-item{padding-left:42px;padding-bottom:24px}
    .feat-roadmap-dot{left:4px;width:18px;height:18px;border-width:2.5px}
  }
</style>
<section class="feat-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;text-align:center;max-width:780px;margin:0 auto">
    <span class="eyebrow" data-reveal><span class="dot"></span>Alle Features im Überblick</span>
    <h1 data-reveal data-reveal-delay="1">Eine Plattform. <span class="gold-grad">Alles was du brauchst.</span></h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:24px auto 0">Von der ersten Community bis zur vollautomatischen KI-Verkaufsmaschine — Glulando vereint alle Tools, die sonst in 7 verschiedenen Abos verteilt sind.</p>
  </div>
</section>

<section style="padding:30px 0">
  <div class="container">
    <div data-reveal class="card" style="max-width:920px;margin:0 auto;background:linear-gradient(135deg,var(--gold-bg),#fff);border-color:var(--gold);padding:28px">
      <div style="display:flex;gap:20px;align-items:center;flex-wrap:wrap">
        <div style="flex-shrink:0;display:flex;gap:6px;flex-wrap:wrap"><span class="status live">Live ab Launch</span><span class="status soon">Geplant</span><span class="status plan">Spätere Launches</span></div>
        <div style="flex:1;min-width:240px;font-size:14.5px;color:var(--mute);line-height:1.6"><strong style="color:var(--ink)">Volle Transparenz:</strong> Jedes Feature trägt einen Status. <strong style="color:var(--ink)">Alle 3 Monate</strong> launchen wir ein neues Modul. Klicke auf eine Karte für Details.</div>
      </div>
    </div>
  </div>
</section>

<!-- LAUNCH #1 — Genesis (11.06.2026) -->
<section class="feat-launch-sec">
  <div class="container">
    <div class="text-center mb-40" style="max-width:680px;margin:0 auto 40px"><span class="chip chip-gold mb-12" data-reveal>Launch #1 · Genesis · 11.06.2026</span><h2 data-reveal data-reveal-delay="1">Die Basis deiner Community</h2></div>
    <div class="grid grid-3">
      <?php
      fcard('community-feed','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="7" r="4"/><path d="M3 21v-2a4 4 0 014-4h4a4 4 0 014 4v2"/></svg>','Community-Feed','WhatsApp-ähnlicher Live-Feed mit Posts, Likes, Kommentaren, @mentions und Push-Benachrichtigungen.','live',['Posts','Likes','@mentions']);
      fcard('mitgliederbereich','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="7" r="4"/><path d="M5 21v-2a4 4 0 014-4h6a4 4 0 014 4v2"/></svg>','Mitgliederbereich','Verwalte Members, setze Level (free/member/premium), sperre oder lade ein. KI-Lead-Scoring inklusive.','live');
      fcard('multi-community','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>','Unlimitierte Communities','Erstelle beliebig viele Communities — eigene Subdomain, eigenes Branding, eigener KI-Coach. Perfekt auch für Agenturen.','live',['Multi-Tenant']);
      fcard('branding-domain','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18z"/></svg>','Branding & Custom Domain','Eigene Subdomain (deins.glulando.de) oder Custom-Domain mit SSL. Logo, Primärfarbe, White-Label.','live',['Wildcard SSL','CNAME']);
      fcard('push-benachrichtigungen','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/></svg>','Push-Benachrichtigungen','Eigener VAPID-Key, kein OneSignal/Firebase. Pro WebApp eigene Push — DSGVO-konform.','live');
      fcard('dsgvo','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>','DSGVO & Datenschutz','Server in Deutschland, AVV-Verträge mit allen AI-Anbietern, EU AI Act Article 50 ready (Aug 2026).','live');
      fcard('ki-coach','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M8 12l2 2 5-5"/></svg>','KI-Coach','Beantwortet Member-Fragen, postet aktiv im Feed und führt neue Members durch dein System. Multi-Provider: Gemini, OpenAI, Anthropic.','live',['Multi-LLM','24/7']);
      fcard('ki-verkaufsmaschine','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>','KI-Verkaufsmaschine','KI-Experten empfehlen automatisch Digistore24-Produkte im Feed — mit deiner Affiliate-ID oder deinen eigenen DS24-Produkten. 24/7 verkaufen ohne manuellen Aufwand.','live',['DS24 Affiliate','Eigene Produkte','Auto-Posts']);
      fcard('ki-kurs-autopilot','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>','KI-Kurs-Autopilot','Skript → TTS → Video-Render via FFmpeg → Upload. Komplette Module mit Lektionen automatisch erstellen.','live',['FFmpeg','TTS','Module']);
      fcard('auto-reply','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.4 8.4 0 11-16 .8L3 21l8.7-2"/></svg>','Auto-Reply','KI antwortet auf Posts und Kommentare automatisch — mit konfigurierbarer Verzögerung für natürliches Wirken.','live');
      fcard('community-autopost','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3h18v18H3z"/><path d="M3 9h18M9 21V9"/><circle cx="15" cy="15" r="1.5" fill="currentColor"/></svg>','Community-AutoPost','KI postet automatisch im Feed (1×/Woche, Mo–Fr, konfigurierbarer Slot). Kein leerer Feed mehr — Community bleibt aktiv ohne tägliches Posten.','live',['Cron','KI-Posts']);
      fcard('community-seeding','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>','Community-Seeding','Fake-Members mit Personas, Sprachvarianten, Cron-basierter Aktivität. Niemand sieht eine leere Community.','live');
      fcard('spaces','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>','Spaces (Paid/Free)','Thematische Channels mit Drip-Content, Paywall oder Free-Access. KI-Auto-Reply pro Space konfigurierbar.','live');
      fcard('daily-brief','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/></svg>','Tägliche KI-Analyse','Jeden Morgen ein KI-Bericht: Was passiert in deiner Community, welche Members brauchen Aufmerksamkeit, welche Posts performen.','live',['Daily Brief']);
      fcard('ki-support','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.4 8.4 0 11-16 .8L3 21l8.7-2A8.4 8.4 0 0021 11.5z"/><circle cx="9" cy="11" r=".8" fill="currentColor"/><circle cx="13" cy="11" r=".8" fill="currentColor"/><circle cx="17" cy="11" r=".8" fill="currentColor"/></svg>','KI-Support-System','Support-Tickets werden 24/7 von der KI beantwortet. Eskalation an dich nur bei kritischen Fällen — du hast die Kontrolle.','live',['24/7','Tickets']);
      fcard('onboarding-flow','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>','Onboarding-Flow','KI-Wizard führt neue Members in 5 Min durchs Setup. Persönlicher 90-Tage-Plan, Erst-Engagement, direkter Mehrwert ab Sekunde 1.','live');
      fcard('analytics','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>','Analytics','Dashboards für Engagement, Retention, Revenue und Member-Aktivität. KI-Insights mit konkreten Handlungs-Empfehlungen.','live');
      fcard('gamification','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9H4.5a2.5 2.5 0 010-5H6m12 0h1.5a2.5 2.5 0 010 5H18M4 22h16M18 2H6v7a6 6 0 0012 0V2z"/></svg>','Gamification & Empfehlung','XP, Level, Badges, Streaks. Members empfehlen Members, schalten so Premium-Inhalte frei.','live');
      ?>
    </div>
  </div>
</section>

<!-- LAUNCH #2 — Sales & Video -->
<section class="feat-launch-sec" style="background:var(--surface)">
  <div class="container">
    <div class="text-center mb-40" style="max-width:680px;margin:0 auto 40px"><span class="chip chip-gold mb-12" data-reveal>Launch #2 · Sales & Video</span><h2 data-reveal data-reveal-delay="1">VSL & Webinare mit KI</h2></div>
    <div class="grid grid-3">
      <?php
      fcard('ki-webinar-generator','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>','KI-Webinar-Generator','Skript → Slides → Voice-Over → Evergreen-Video. Inkl. Fake-Chat-Plan, Scarcity, Reminder-Mails.','soon');
      fcard('evergreen-webinare','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>','Evergreen-Webinare','3 rechtssichere Modi: Aufzeichnung · Just-in-Time · Live-ähnlich. Mit Chat-Plan, Replay-Page.','soon',['DSGVO','Replay']);
      fcard('videokurse','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>','Videokurse anbieten','Eigene Kurse mit Modulen & Lektionen. Videos via YouTube/Vimeo/Loom-URL — kein eigenes Hosting. PDFs, Stripe-Checkout, Punkte-Einlösung.','soon',['Module','Stripe','Freemium']);
      ?>
    </div>
  </div>
</section>

<!-- LAUNCH #3 — Builder Suite -->
<section class="feat-launch-sec">
  <div class="container">
    <div class="text-center mb-40" style="max-width:680px;margin:0 auto 40px"><span class="chip chip-gold mb-12" data-reveal>Launch #3 · Builder Suite</span><h2 data-reveal data-reveal-delay="1">Funnels & Landing-Pages mit KI</h2></div>
    <div class="grid grid-3">
      <?php
      fcard('landing-page-builder','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/></svg>','Landing-Page-Builder','Drag & Drop, 18+ Elemente, KI-Texte, mobile-first. Salespage, Opt-in, VSL, Danke-Seite.','q4_2026');
      fcard('funnel-builder','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18l-7 8v6l-4-2v-4z"/></svg>','Funnel-Builder 3.0','Canvas-Editor mit 19 Node-Typen. A/B-Splits, Email-Sequenzen, Versionshistorie, Templates.','q4_2026');
      fcard('ki-funnel-wizard','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>','KI-Funnel-Wizard','Chat-basierter Wizard erstellt komplette Funnel inkl. Texte, A/B-Splits, Email-Sequenzen.','q4_2026');
      ?>
    </div>
  </div>
</section>

<!-- LAUNCH #4 — Voice & Content -->
<section class="feat-launch-sec" style="background:var(--surface)">
  <div class="container">
    <div class="text-center mb-40" style="max-width:680px;margin:0 auto 40px"><span class="chip chip-gold mb-12" data-reveal>Launch #4 · Voice & Content</span><h2 data-reveal data-reveal-delay="1">Stimme & Reichweite</h2></div>
    <div class="grid grid-3">
      <?php
      fcard('ki-telefonie','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.13.96.36 1.9.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0122 16.92z"/></svg>','KI-Telefonie','Retell AI / Vapi / Bland. KI ruft Members an oder umgekehrt — in deiner geklonten Stimme.','q1_2027');
      fcard('contentflow','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>','ContentFlow','KI generiert 10–30 Content-Ideen, Captions, Hashtags, Repurposing-Pakete pro Plattform.','q1_2027');
      ?>
    </div>
  </div>
</section>

<!-- LAUNCH #5–8 — Spätere Launches (kompakt) -->
<section class="feat-launch-sec">
  <div class="container">
    <div class="text-center mb-40" style="max-width:680px;margin:0 auto 40px"><span class="chip chip-gold mb-12" data-reveal>Launch #5–#8</span><h2 data-reveal data-reveal-delay="1">Spätere Module</h2></div>
    <div class="grid grid-3">
      <?php
      fcard('voice-clone','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1a3 3 0 00-3 3v8a3 3 0 006 0V4a3 3 0 00-3-3zM19 10v2a7 7 0 01-14 0v-2M12 19v4M8 23h8"/></svg>','Voice-Clone','3 Min deiner Stimme reichen. ElevenLabs / Cartesia. KI-Coach antwortet hörbar in deiner Stimme.','q3_2027',['ElevenLabs','Cartesia']);
      fcard('buddy-system','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M5 21v-2a4 4 0 014-4h6a4 4 0 014 4v2"/></svg>','Buddy-System','Automatisches Member-Matching nach Interessen, Zielen und Aktivität.','q2_2027');
      fcard('smartcrm','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>','SmartCRM & Funnel AI','Pipeline mit KI-Lead-Scoring, Behavioral Intelligence, Done-For-You Funnel AI.','q4_2027');
      fcard('leaderboard','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>','Leaderboard','Wöchentliches Ranking nach XP. Erzeugt FOMO und freundlichen Wettbewerb.','q2_2027');
      fcard('affiliate-programm','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M16 8l-8 8M8 8l8 8"/></svg>','Affiliate-System','30% Provision, First-ID-Tracking, automatische Auszahlung via Digistore24.','q4_2027',['30%','Lifetime']);
      ?>
    </div>
  </div>
</section>

<!-- LAUNCH-ROADMAP -->
<section style="padding:70px 0;background:var(--surface)">
  <div class="container">
    <div class="text-center mb-60" style="max-width:740px;margin:0 auto 50px">
      <span class="chip chip-gold mb-12" data-reveal>Launch-Kalender</span>
      <h2 data-reveal data-reveal-delay="1">8 Launches. Alle 3 Monate.</h2>
      <p class="lead" data-reveal data-reveal-delay="2" style="margin:18px auto 0">Plattform launcht am 11. Juni 2026. Danach alle 3 Monate ein neuer Modul-Launch.</p>
    </div>
    <div data-reveal style="max-width:880px;margin:0 auto;position:relative">
      <div class="feat-roadmap-line"></div>
      <?php
      $launches = [
        ['11.06.2026','Launch #1 — Genesis','live',[
          'Community mit KI-Coach',
          'KI-Verkaufsmaschine — automatisch DS24-Produkte verkaufen (Affiliate + eigene)',
          'KI-Coach, der 24/7 deine Community belebt',
          'Video-Kurse erstellen mit KI',
          'Onboarding-Flow',
          'Support-System mit KI — arbeitet 24/7 für dich',
          'Tägliche Analyse, was in deiner Community passiert',
          'Tägliche Push-Nachrichten für dich und deine Members',
          'Community-AutoPost — KI postet automatisch im Feed',
          'KI-Experten mit deinem Wissen',
          'Unlimitierte KI-Communities erstellen',
          'Analytics',
          'Gamification & internes Empfehlungsprogramm',
          'Lifetime-Zugang statt Abo',
        ]],
        ['','Launch #2 — Sales & Video','soon',[
          'VSL-Builder mit KI — in 5 Minuten fertiger VSL',
          'Webinare mit KI plus KI-Chatbot',
          'Videokurse anbieten — eigene Kurse mit Modulen, Lektionen & Stripe-Checkout',
        ]],
        ['','Launch #3 — Builder Suite','plan',[
          'Landing-Page-Builder mit KI-Funktionen',
          'Funnel-Builder 3.0 mit vielen KI-Funktionen',
        ]],
        ['','Launch #4 — Voice & Content','plan',[
          'KI-Telefonie',
          'ContentFlow',
        ]],
        ['','Launch #5 — Coaching Power','plan',[
          '1:1-Coaching',
          'Gruppen-Coaching mit KI & Voice-Cloning',
          'Buddy-System',
        ]],
        ['','Launch #6 — Autopilot','plan',[
          'KI-Avatar Studio',
          'Auto-Pilot Mode',
          'Coach-Voice-Clone-System',
          'Premium-Coach-Profil',
        ]],
        ['','Launch #7 — Growth Engine','plan',[
          'Done-For-You Funnel AI',
          'Affiliate-System',
          'Push-Nachrichten KI-System',
          'Launch-Content-System',
        ]],
        ['','Launch #8 — Finale','plan',[
          'Webinar Reels-Autopilot',
          'Member-Landing-Pages',
        ]],
      ];
      foreach($launches as $i=>$l): $st=$l[2]; $stLabel=['live'=>'Live','soon'=>'In 3 Mo','plan'=>'Geplant'][$st]; ?>
      <div class="feat-roadmap-item">
        <div class="feat-roadmap-dot" style="box-shadow:0 0 0 4px <?= $st==='live'?'rgba(232,201,122,.35)':'transparent' ?>"></div>
        <div style="display:flex;gap:10px;align-items:center;margin-bottom:6px;flex-wrap:wrap">
          <?php if($l[0]): ?><span style="font-size:12.5px;color:var(--mute);font-weight:600;letter-spacing:.5px"><?= $l[0] ?></span><?php endif; ?>
          <span class="status <?= $st ?>"><?= $stLabel ?></span>
        </div>
        <h3 style="font-size:17px;margin-bottom:10px"><?= $l[1] ?></h3>
        <ul style="list-style:none;display:flex;flex-direction:column;gap:6px;margin:0;padding:0">
          <?php foreach($l[3] as $item): ?>
          <li style="display:flex;gap:8px;align-items:flex-start;font-size:13.5px;color:var(--mute);line-height:1.55"><span style="color:var(--gold-2);flex-shrink:0;font-weight:900;margin-top:1px">›</span><span><?= htmlspecialchars($item) ?></span></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- FINAL CTA -->
<section style="padding:80px 0;background:linear-gradient(135deg,var(--gold-bg),#fff);text-align:center">
  <div class="container">
    <h2 data-reveal>Sei beim Launch dabei.</h2>
    <p class="lead" data-reveal data-reveal-delay="1" style="margin:18px auto 32px">Tritt der Insider-Community kostenlos bei. Strategien, Kurse, Launches — alles inklusive.</p>
    <div data-reveal data-reveal-delay="2"><a href="https://community.glulando.de/register" class="btn btn-primary">Jetzt kostenlos beitreten →</a></div>
    <p data-reveal data-reveal-delay="3" style="color:var(--mute);font-size:12.5px;margin-top:24px">Du willst lieber auf den Lifetime-Deal beim Launch warten? <a href="/founders" style="color:#8a6a1f;font-weight:600;text-decoration:underline">Auf die Founders-Liste →</a></p>
  </div>
</section>
<?php require __DIR__.'/_layout-end.php'; ?>
