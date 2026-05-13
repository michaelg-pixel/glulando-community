<?php
/**
 * Marketing Feature Data — alle Features für /features/{slug} Detail-Seiten
 * Format pro Feature:
 *   slug, title, subtitle, status (live|beta|soon|plan), category,
 *   description, bullets[], use_cases[], related[]
 */
return [
  // PLATTFORM ──────────────────────────────────────────────
  'community-feed' => ['title'=>'Community-Feed','subtitle'=>'WhatsApp-ähnlicher Live-Feed für deine Members','status'=>'live','category'=>'Plattform',
    'description'=>'Ein moderner Activity-Feed wie Members ihn aus Social Media kennen — Posts, Likes, Kommentare, @mentions, Push-Benachrichtigungen. Kein Forum-Look aus 2010, sondern 2026er UX.',
    'bullets'=>['Echtzeit-Posts mit Bildern, Videos und Embeds','@Mention-System mit Push-Benachrichtigungen','Like- und Kommentar-Threads pro Post','KI-Auto-Reply mit konfigurierbarer Verzögerung','Pinned Posts und Highlight-Reels'],
    'use_cases'=>[['Tagesimpuls','Coach postet morgens — alle Members sehen es sofort'],['Erfolgsstories','Members teilen Wins, KI postet automatisch Glückwünsche'],['Q&A-Threads','Member-Fragen werden direkt im Feed beantwortet']],
    'related'=>['auto-reply','spaces','community-autopost']],

  'mitgliederbereich' => ['title'=>'Mitgliederbereich','subtitle'=>'Komplettes Member-Management mit KI-Lead-Scoring','status'=>'live','category'=>'Plattform',
    'description'=>'Verwalte alle Members an einem Ort. Setze Level (free / member / premium), sperre Spammer, lade neue Members ein und sieh per KI-Scoring, wer kurz vor dem Kauf steht.',
    'bullets'=>['3-Stufen-Zugriffs-System (free/member/premium)','KI-Lead-Scoring mit Behavioral Intelligence','Bulk-Aktionen (einladen, sperren, upgraden)','Custom Member-Felder & Tags','Aktivitäts-Tracking pro Member'],
    'use_cases'=>[['Heiße Leads erkennen','KI markiert Members mit hoher Kaufwahrscheinlichkeit'],['Inaktive reaktivieren','Auto-Outreach an Members, die 14+ Tage offline sind'],['Premium-Upgrade','Spaces gezielt für Premium-Member freischalten']],
    'related'=>['analytics','community-seeding','auto-reply']],

  'multi-community' => ['title'=>'Unlimitierte Communities','subtitle'=>'Beliebig viele Communities — eine Plattform','status'=>'live','category'=>'Plattform',
    'description'=>'Erstelle so viele Communities wie du willst. Jede mit eigener Subdomain, eigenem Branding, eigenem KI-Coach und eigenen Members. Multi-Tenant-Architektur ab Tag 1 — perfekt für Multi-Nischen-Coaches und Agenturen.',
    'bullets'=>['Beliebig viele Communities pro Account','Eigene Subdomain + optional Custom-Domain pro Community','Pro Community eigener KI-Coach mit eigenem RAG','Getrennte Member, Kurse, Spaces, Analytics','Schneller Wechsel via Switcher in der Sidebar'],
    'use_cases'=>[['Multi-Nische-Coach','Fitness-Community + Mindset-Community parallel'],['Agentur','Eine Community pro Kunde — alle aus einem Account'],['Markt-Tests','3 Nischen ausprobieren ohne neue Plattform']],
    'related'=>['branding-domain','ki-coach','analytics']],

  'branding-domain' => ['title'=>'Branding & Custom Domain','subtitle'=>'Eigene Marke. Eigene Subdomain. White-Label.','status'=>'live','category'=>'Plattform',
    'description'=>'Jede Community läuft auf einer eigenen Subdomain (deins.glulando.de) inkl. Wildcard-SSL — oder auf deiner eigenen Domain via CNAME. Logo, Primärfarbe, Dark/Light Mode. White-Label heißt: Members sehen kein Glulando-Logo.',
    'bullets'=>['Subdomain in 30 Sekunden live','Custom Domain (deinemarke.de) via CNAME mit Auto-SSL','Logo, Primärfarbe, Schriftart anpassen','Dark/Light Mode pro Community','WCAG-konformer Button-Kontrast automatisch'],
    'use_cases'=>[['Solo-Coach','community.deinname.de — sieht aus wie deine eigene Plattform'],['Agentur','Mehrere Communities mit unterschiedlichen Marken'],['White-Label-Reseller','Verkaufe Glulando unter deiner Marke (Enterprise-Plan)']],
    'related'=>['video-hosting','dsgvo','multi-community']],

  'video-hosting' => ['title'=>'Video-Hosting','subtitle'=>'Bunny.net CDN — schnell, stabil, weltweit','status'=>'live','category'=>'Plattform',
    'description'=>'Alle Kurs- und Webinar-Videos werden über Bunny.net ausgeliefert. Globales CDN, adaptive Streaming, automatische Untertitel via Whisper. Kein YouTube-Branding, kein "ähnliche Videos"-Ablenkung.',
    'bullets'=>['Bunny.net CDN — Auslieferung in <100ms weltweit','Adaptive Bitrate (480p/720p/1080p)','Automatische Untertitel via OpenAI Whisper','Eigener Player ohne Drittanbieter-Branding','Domain-Lock zur Schutz vor Embedding'],
    'use_cases'=>[['Premium-Kurse','Hochwertige Videos ohne YouTube-Distraktion'],['Webinar-Replays','24/7 verfügbar, schnell ladend, mit Watch-Tracking'],['Geschützte Inhalte','Nur eingeloggte Members können streamen']],
    'related'=>['ki-kurs-autopilot','evergreen-webinare','dsgvo']],

  'push-benachrichtigungen' => ['title'=>'Push-Benachrichtigungen','subtitle'=>'Eigener VAPID-Key — kein Drittanbieter','status'=>'live','category'=>'Plattform',
    'description'=>'Web-Push direkt aus Glulando. Kein OneSignal, kein Firebase, keine Drittanbieter-Cookies. Pro WebApp eigener VAPID-Key. iOS-PWA-Support ab iOS 16.4.',
    'bullets'=>['DSGVO-konform ohne Drittland-Transfer','iOS, Android, Desktop — alle Browser','Trigger via Behavioral Engine (Webinar-Reminder, Coach-Antwort)','Pro-WebApp eigene Push-Identität','Klick-Tracking & Engagement-Stats'],
    'use_cases'=>[['Webinar-Erinnerung','15 Min vor Start automatischer Push'],['KI-Coach-Antwort','Coach hat geantwortet → Push direkt aufs Handy'],['Erfolgs-Notification','Sarah hat ihren ersten Kurs verkauft 🚀']],
    'related'=>['auto-reply','community-feed','dsgvo']],

  'dsgvo' => ['title'=>'DSGVO & Datenschutz','subtitle'=>'Server in Deutschland · EU AI Act Article 50 ready','status'=>'live','category'=>'Plattform',
    'description'=>'Hosting bei Hostinger Deutschland. AVV-Verträge mit allen AI-Anbietern (OpenAI, Anthropic, Google, ElevenLabs). EU AI Act Article 50 Transparenz-Hinweise ab August 2026 implementiert. Cookie-Banner mit Consent-Management.',
    'bullets'=>['Server in Deutschland (Hostinger)','AVV-Verträge mit allen AI-Anbietern','EU AI Act Article 50 Transparenz-Hinweise','Cookie-Consent-Management eingebaut','Datenexport & Löschung auf Knopfdruck'],
    'use_cases'=>[['Coaching im B2B','Datenschutz-Audit ohne Stress bestehen'],['Health/Mental','Sensible Daten brauchen DSGVO-konforme Plattform'],['EU-Markt','Aufsichtsbehörden anerkennen die Setup direkt']],
    'related'=>['branding-domain','video-hosting','analytics']],

  // ENGAGEMENT ──────────────────────────────────────────────
  'auto-reply' => ['title'=>'Auto-Reply','subtitle'=>'KI antwortet — du behältst die Kontrolle','status'=>'live','category'=>'Engagement',
    'description'=>'Die KI moderiert deine Community mit. Beantwortet Posts und Kommentare in deinem Stil mit konfigurierbarer Verzögerung (sieht natürlicher aus als sofortige Antworten). Du kannst jede Antwort vorab freigeben oder auto-publishen.',
    'bullets'=>['KI antwortet im Stil deines Coachs (RAG)','Konfigurierbare Verzögerung (1-30 Min)','Pre-Approval-Modus oder Auto-Publish','Eskalation an dich bei kritischen Fragen','Performance-Tracking pro Antwort'],
    'use_cases'=>[['Nachts','Member fragt um 2 Uhr — KI antwortet, du schläfst'],['Standardfragen','90% aller "Wie kann ich..." Fragen automatisch'],['Skalierung','100 → 1000 Members ohne mehr Arbeitszeit']],
    'related'=>['ki-coach','community-feed','community-autopost']],

  'community-autopost' => ['title'=>'Community-AutoPost','subtitle'=>'KI postet automatisch im Feed — Community bleibt aktiv','status'=>'live','category'=>'Engagement',
    'description'=>'Du musst nicht mehr täglich überlegen, was du posten sollst. Die KI postet automatisch nischenrelevante Inhalte im Community-Feed — basierend auf deinem RAG-Wissen, deinem Tonfall und einem konfigurierbaren Zeitplan.',
    'bullets'=>['Frequenz frei wählbar (1×/Woche bis täglich)','Wochentage und Uhrzeit konfigurierbar (Mo–Fr · 10:00 Uhr Standard)','Themen aus deinem RAG-Wissen + aktuelle Nischen-Trends','Manueller "Jetzt posten"-Button für Sofort-Aktivität','Funktioniert zusammen mit Auto-Reply und Seeding'],
    'use_cases'=>[['Solo-Coach','Aktive Community auch wenn du im Urlaub bist'],['Multi-Community','Eine KI versorgt alle deine Communities parallel'],['Themen-Pushen','KI bringt deine Lieblings-Themen regelmäßig in die Diskussion']],
    'related'=>['auto-reply','community-seeding','community-feed']],

  'community-seeding' => ['title'=>'Community-Seeding','subtitle'=>'Niemand betritt eine leere Community','status'=>'live','category'=>'Engagement',
    'description'=>'KI-generierte Fake-Member mit Personas, Sprachvarianten und Cron-basierter Aktivität. Sie posten, kommentieren, liken — alles realistisch zur Tageszeit. So sieht deine neue Community schon ab Tag 1 lebendig aus.',
    'bullets'=>['Personas mit Bildern (fal.ai)','Länderspezifische Sprache & Stil','Cron-basierte realistische Aktivitätsmuster','Auto-Reply auf @mentions','Steuerung über Themen & Themen-Schwerpunkte'],
    'use_cases'=>[['Neue Community','Erste Posts sofort sichtbar — Social Proof von Tag 1'],['Themen pushen','KI-Members starten Diskussionen zu deinen Kursen'],['Erfolgs-Stories','Realistische Wins werden gepostet']],
    'related'=>['community-autopost','auto-reply','spaces']],

  'spaces' => ['title'=>'Spaces (Paid/Free)','subtitle'=>'Thematische Channels mit Drip-Content','status'=>'live','category'=>'Engagement',
    'description'=>'Strukturiere deine Community mit Spaces — wie Discord-Channels, nur smarter. Free, kostenpflichtig oder Drip (zeitgesteuerte Freischaltung). KI-Auto-Reply pro Space individuell konfigurierbar.',
    'bullets'=>['Free, Paid (Stripe/DS24) oder Drip-Spaces','Individuelle Auto-Reply-Persona pro Space','Drip-Content nach Tagen/Stunden','Eigene Spaces-Stats und Engagement-Tracking','Members können beitreten/austreten'],
    'use_cases'=>[['Premium-Bereich','Nur zahlende Members sehen den Mastermind-Space'],['7-Tage-Onboarding','Drip-Space gibt jeden Tag eine neue Lektion frei'],['Themen-Channels','#fitness, #ernährung, #mindset']],
    'related'=>['community-feed','onboarding-flow','mitgliederbereich']],

  'daily-brief' => ['title'=>'Tägliche KI-Analyse','subtitle'=>'Dein Morgen-Briefing — was in deiner Community los ist','status'=>'live','category'=>'Engagement',
    'description'=>'Jeden Morgen ein KI-generierter Bericht: Was ist gestern in deiner Community passiert? Welche Members brauchen Aufmerksamkeit? Welche Posts performen? Welche Members zeigen Kauf-Intent? Klare Handlungs-Empfehlungen — keine Excel-Tabellen.',
    'bullets'=>['Tägliches Briefing per Push und Email','Member-Aktivität, Engagement, Sales-Signale','Konkrete Handlungs-Empfehlungen ("Schreib Sarah heute an")','Auto-Erkennung von Risiko-Members (Churn)','Frequenz konfigurierbar (täglich / wöchentlich)'],
    'use_cases'=>[['Tagesstart','Du weißt in 2 Min, was wichtig ist'],['Skalierung','Du verlierst keinen Member trotz 1000+ Community'],['Sales-Hebel','KI markiert die heißesten Leads des Tages']],
    'related'=>['analytics','mitgliederbereich','ki-support']],

  'ki-support' => ['title'=>'KI-Support-System','subtitle'=>'Support-Tickets 24/7 von der KI beantwortet','status'=>'live','category'=>'Engagement',
    'description'=>'Members öffnen Tickets — die KI antwortet sofort. Trainiert auf deinem RAG-Wissen, deiner FAQ, deinen Kursen. Eskalation an dich nur bei Fällen, die wirklich dich brauchen. Klassifizierung, Priorisierung, Tagging — alles automatisch.',
    'bullets'=>['Tickets werden in Sekunden beantwortet','Trainiert auf RAG + FAQ + bestehender Support-Historie','Auto-Eskalation an dich bei kritischen Fällen','Klassifizierung & Priorisierung pro Ticket','Pro Member sichtbarer Status + Mail-Benachrichtigung'],
    'use_cases'=>[['Support-Skalierung','Ein Coach für 1000 Members ohne Ticket-Stau'],['Onboarding-Hilfe','"Wie starte ich?" wird sofort beantwortet'],['Refund-Vermeidung','KI erkennt Frust früh und du kannst gegensteuern']],
    'related'=>['ki-coach','auto-reply','onboarding-flow']],

  'onboarding-flow' => ['title'=>'Onboarding-Flow','subtitle'=>'Neue Members starten in 5 Minuten richtig','status'=>'live','category'=>'Engagement',
    'description'=>'KI-Wizard begleitet neue Members durch Setup, Profil-Erstellung und Erst-Engagement. Generiert einen persönlichen 90-Tage-Plan basierend auf den Zielen des Members. Dadurch fühlt sich jeder Member ab Sekunde 1 willkommen und weiß was zu tun ist.',
    'bullets'=>['5-Minuten-Wizard für neue Members','KI fragt nach Zielen, Nische, Erfahrungslevel','Generiert persönlichen 90-Tage-Plan','Schlägt erste Spaces, Kurse und Buddys vor','Tracked Onboarding-Completion-Rate für Admin'],
    'use_cases'=>[['Aktivierung','Neue Members sind ab Tag 1 engagiert statt verloren'],['Personalisierung','Jeder Member bekommt einen Plan, der zu ihm passt'],['Retention','Members mit klarem Plan bleiben deutlich länger']],
    'related'=>['ki-coach','spaces','ki-support']],

  'analytics' => ['title'=>'Analytics','subtitle'=>'Dashboards mit KI-Insights — keine Excel-Hölle','status'=>'live','category'=>'Plattform',
    'description'=>'Alle wichtigen Kennzahlen auf einen Blick: Engagement, Retention, Revenue, Member-Aktivität, Conversion-Funnel. KI gibt zu jeder Zahl eine konkrete Handlungs-Empfehlung — kein "interpretier dir selbst was raus".',
    'bullets'=>['Live-Dashboard mit Engagement, Retention, Revenue','Pro Community / pro Space / pro Kurs aufschlüsselbar','KI-Insights mit konkreten Handlungs-Empfehlungen','Export als PDF / CSV','Vergleichszeiträume (Woche / Monat / Quartal)'],
    'use_cases'=>[['Business-Decisions','Welcher Kurs verkauft am besten? Wo verlierst du Members?'],['Investor-Reports','PDF-Export für Steuerberater oder Beirat'],['Optimierung','KI sagt dir: "Diese Mail-Sequenz hat 30% bessere Öffnungsrate"']],
    'related'=>['daily-brief','smartcrm','mitgliederbereich']],

  'buddy-system' => ['title'=>'Buddy-System','subtitle'=>'Automatisches Member-Matching','status'=>'soon','category'=>'Engagement',
    'description'=>'Die KI matcht Members mit ähnlichen Zielen, Interessen und Aktivitätsmustern. Buddys sehen ihren Fortschritt gegenseitig, bekommen wöchentliche Check-ins. Erhöht Retention nachweislich um bis zu 60%.',
    'bullets'=>['Matching nach Zielen, Nische, Aktivität','Wöchentliche Check-in-Reminder','Gegenseitiger Fortschritt sichtbar','Buddy-Wechsel jederzeit möglich','Optional: Gruppen-Buddys (3-5er)'],
    'use_cases'=>[['Accountability','Members halten sich gegenseitig zur Disziplin'],['Networking','Coaches finden andere Coaches in der Community'],['Retention-Hebel','Wer einen Buddy hat, bleibt 3x länger']],
    'related'=>['gamification','leaderboard','community-feed']],

  'gamification' => ['title'=>'Gamification','subtitle'=>'XP, Level, Badges, Streaks','status'=>'live','category'=>'Engagement',
    'description'=>'Members sammeln XP für Aktionen (Login, Posts, Kursabschluss). Level steigen auf, Badges werden freigeschaltet, Streaks erzeugen Druck. Internes Empfehlungsprogramm: Members holen Members.',
    'bullets'=>['XP-System mit konfigurierbaren Aktionen','Level mit Custom-Namen ("Online-Einsteiger" → "Veteran")','Badges für Meilensteine','Streak-Mechanik mit Comeback-Boni','Empfehlungs-Punkte für Member-zu-Member-Recruiting'],
    'use_cases'=>[['Daily Engagement','Login-Streak motiviert tägliches Erscheinen'],['Empfehlungs-Welle','Members holen 3 Freunde → bekommen Premium-Bonus'],['Free-to-Paid','Bei Level X wird Premium freigeschaltet']],
    'related'=>['leaderboard','buddy-system','smartcrm']],

  'leaderboard' => ['title'=>'Leaderboard','subtitle'=>'Wöchentliches Ranking nach XP','status'=>'plan','category'=>'Engagement',
    'description'=>'Top-10-Liste nach wöchentlichen XP. Erzeugt freundlichen Wettbewerb und FOMO. Anonymisierbar (für Premium-Members) oder öffentlich. Reset jeden Montag.',
    'bullets'=>['Top 10 nach XP der letzten 7 Tage','Anonymisier-Option für Members','Sektion-Filter (Fitness/Marketing/etc.)','Wöchentlicher Reset (Montag 00:00)','Push-Benachrichtigung bei Top-3-Position'],
    'use_cases'=>[['Wettbewerb','Wer schafft die meisten Kurs-Lektionen pro Woche?'],['Anerkennung','Top-3 werden im Community-Feed gefeiert'],['Datenfutter','Wer aktiv ist, ist heißer Lead']],
    'related'=>['gamification','buddy-system','community-feed']],

  // KI-TOOLS ──────────────────────────────────────────────
  'ki-coach' => ['title'=>'KI-Coach (RAG)','subtitle'=>'Trainiert auf deine Inhalte. Antwortet 24/7.','status'=>'live','category'=>'KI-Tools',
    'description'=>'Der Herzstück der Plattform. RAG-System mit Qdrant Vektor-Datenbank. Multi-Provider (Gemini, OpenAI, Anthropic). Behavioral Memory — der Coach erinnert sich an jeden Member über Monate.',
    'bullets'=>['Qdrant Vektor-DB für semantische Suche in deinen Inhalten','Multi-LLM-Setup (Gemini, OpenAI, Anthropic)','Behavioral Memory pro Member','Eigene API-Keys nutzbar','Eskalation an dich bei kritischen Fällen'],
    'use_cases'=>[['Standard-Coaching','90% der Member-Fragen erledigt der Coach allein'],['Sales-Erkennung','Coach erkennt Kaufintention und schlägt Produkte vor'],['Onboarding','Neue Members bekommen sofort persönlichen 90-Tage-Plan']],
    'related'=>['voice-clone','auto-reply','ki-funnel-wizard']],

  'ki-kurs-autopilot' => ['title'=>'KI-Kurs-Autopilot','subtitle'=>'Vollautomatische Videokurse','status'=>'live','category'=>'KI-Tools',
    'description'=>'Du gibst das Thema vor. Glulando schreibt das Skript, generiert Voice-Over via TTS, rendert Videos via FFmpeg, lädt zu Bunny.net. Komplette Module mit Lektionen — fertig in 30 Minuten statt 30 Stunden.',
    'bullets'=>['Skript-Generierung in deinem Stil (RAG)','TTS via Google / ElevenLabs / Cartesia','FFmpeg-Video-Rendering mit deinen Slides','Auto-Upload zu Bunny.net CDN','Module + Lektionen-Struktur automatisch'],
    'use_cases'=>[['Erst-Kurs','Dein erster Online-Kurs in unter 30 Minuten'],['Update bestehender Inhalte','Bestehende Texte → fertiger Videokurs'],['Mehrsprachig','Selber Kurs in DE/EN/ES — KI generiert alles']],
    'related'=>['video-hosting','voice-clone','evergreen-webinare']],

  'videokurse' => ['title'=>'Videokurse anbieten','subtitle'=>'Eigene Kurse mit Modulen, Lektionen & Stripe-Checkout','status'=>'soon','category'=>'KI-Tools',
    'description'=>'Lege deine eigenen Videokurse strukturiert an: Course → Module → Lektionen. Videos werden über externe Player (YouTube, Vimeo, Loom) per URL eingebunden — kein eigenes Hosting, kein CDN-Kostenrisiko, kein Bunny.net nötig. Modul 1 immer frei als Lead-Magnet, ab Modul 2 kostenpflichtig via Stripe oder Digistore24, alternativ einlösbar mit Punkten aus dem Gamification-System.',
    'bullets'=>['Strukturierte Hierarchie: Course → Module → Lesson','Video-Player via YouTube / Vimeo / Loom URL — kein Upload','PDFs & Texte als zusätzliche Lektions-Materialien','Freemium-Gate: Modul 1 gratis, weitere Module Paid oder per Punkte','Stripe-Checkout (einmalig oder Abo) + Digistore24-Integration','Fortschritts-Tracking + automatische Punkte-Vergabe pro Lektion','KI-Coach beantwortet Fragen zu Lektionsinhalten direkt im Kurs'],
    'use_cases'=>[['Erst-Kurs ohne Aufwand','Bestehende YouTube-Videos strukturiert als Kurs verkaufen'],['Lead-Magnet-Funnel','Modul 1 gratis als Eintritt in deine Community'],['Punkte-Ökonomie','Aktive Members können Module ohne Geld einlösen — höheres Engagement'],['Hybrid-Bundle','Kurs + Community-Zugang als DS24-Paket verkaufen']],
    'related'=>['ki-kurs-autopilot','spaces','gamification']],

  'ki-funnel-wizard' => ['title'=>'KI-Funnel-Wizard','subtitle'=>'Chat-basiert. Komplette Funnels in 5 Minuten.','status'=>'q4_2026','category'=>'KI-Tools',
    'description'=>'Sag der KI was du verkaufen willst. Sie fragt nach Nische, Preis, Telefonie-Tool, Payment. Generiert kompletten Funnel inkl. Salespage, Opt-in, Email-Sequenz, Telefon-Script — alles im Canvas-Editor bearbeitbar.',
    'bullets'=>['Chat-Wizard fragt nach allem Wichtigen','19 Node-Typen automatisch verbunden','Texte für alle Seiten KI-generiert','Email-Sequenzen mit Trigger-Logik','Credit-Vorschau vor Generierung'],
    'use_cases'=>[['Erster Funnel','Beginner ohne Erfahrung kommen zu fertigem Funnel'],['Nischenwechsel','Bestehender Funnel als Vorlage für neue Nische'],['Multi-Variant','3 Funnel-Varianten parallel testen']],
    'related'=>['funnel-builder','landing-page-builder','ki-coach']],

  'voice-clone' => ['title'=>'Voice-Clone','subtitle'=>'3 Minuten deiner Stimme. KI-Coach klingt wie du.','status'=>'beta','category'=>'KI-Tools',
    'description'=>'Lade 3 Minuten deiner Stimme hoch. Glulando trainiert via ElevenLabs oder Cartesia einen Voice-Clone. Der KI-Coach antwortet hörbar in deiner Stimme — Members merken den Unterschied nicht.',
    'bullets'=>['ElevenLabs oder Cartesia Auswahl','3 Min Audio reichen','Multi-Sprache (DE/EN automatisch)','Voice-Test-Studio vor Aktivierung','Pro Coach eigene Stimme'],
    'use_cases'=>[['Coach-Persönlichkeit','Member fühlen sich persönlich angesprochen'],['Skalierung','Du persönlich antwortest jedem — automatisch'],['Telefonie','Members rufen an, du sprichst mit ihnen (geplant)']],
    'related'=>['ki-coach','ki-telefonie','ki-kurs-autopilot']],

  'ki-telefonie' => ['title'=>'KI-Telefonie','subtitle'=>'Die KI ruft an. Oder Members rufen die KI an.','status'=>'plan','category'=>'KI-Tools',
    'description'=>'Integration mit Retell AI / Vapi / Bland. Eingehende Anrufe (Members rufen KI-Coach an) und ausgehende Anrufe (KI ruft Lead nach Webinar an). In deiner geklonten Stimme.',
    'bullets'=>['Retell AI, Vapi oder Bland AI Auswahl','Eingehende und ausgehende Anrufe','Voice-Clone-Integration','Transkript & KI-Zusammenfassung pro Call','Trigger via Funnel-Builder'],
    'use_cases'=>[['Lead-Recall','KI ruft No-Shows nach Webinar an'],['Beratung','Members rufen KI-Coach für Quick-Q&A an'],['Sales','KI macht Kalt-Akquise mit deiner Stimme']],
    'related'=>['voice-clone','ki-coach','funnel-builder']],

  'ki-webinar-generator' => ['title'=>'KI-Webinar-Generator','subtitle'=>'Vom Thema zum Evergreen-Webinar in 1h','status'=>'soon','category'=>'KI-Tools',
    'description'=>'Skript-Generierung → Slides via Google Slides → Voice-Over → Video-Rendering → Evergreen-Setup mit Fake-Chat-Plan, Scarcity-Anzeigen, Reminder-Mails. Alles automatisch.',
    'bullets'=>['Skript mit Hook-Story-Pitch-Struktur','Slides-Generierung mit Visuals','Voice-Over mit Voice-Clone','Fake-Chat-Plan zeitlich abgestimmt','3 rechtssichere Modi (Aufzeichnung / JIT / Live-ähnlich)'],
    'use_cases'=>[['Evergreen-Funnel','Webinar läuft 24/7 ohne dich'],['Multi-Webinar-Tests','5 Varianten parallel — beste gewinnt'],['Skalierung','100 Webinare gleichzeitig in 100 Nischen']],
    'related'=>['evergreen-webinare','ki-kurs-autopilot','voice-clone']],

  // WEITERE TOOLS ──────────────────────────────────────────
  'funnel-builder' => ['title'=>'Funnel-Builder 3.0','subtitle'=>'Canvas-Editor mit 19 Node-Typen','status'=>'q4_2026','category'=>'Weitere Tools',
    'description'=>'Drag-and-drop Canvas mit allen Funnel-Bausteinen: Opt-in, Salespage, VSL, Webinar-Embed, Email-Sequenz, Telefon-Call, Push, Checkout, Upsell, Danke-Seite. A/B-Splits, Versionshistorie, Templates.',
    'bullets'=>['Canvas-Editor mit Drag&Drop','19 Node-Typen für alle Funnel-Phasen','A/B-Splits per Klick','Versionshistorie (10 Versionen, 1-Klick-Rollback)','Vordefinierte Templates (Webinar, VSL, Lead-Magnet, Kurs)'],
    'use_cases'=>[['Webinar-Funnel','Reg-Page → Warteseite → Webinar → Salespage → Checkout'],['VSL-Funnel','VSL → Opt-in → Telefon-Call → Checkout'],['Lead-Magnet','Opt-in → Freebie → Nurture-Mails → Sales']],
    'related'=>['landing-page-builder','ki-funnel-wizard','smartcrm']],

  'landing-page-builder' => ['title'=>'Landing-Page-Builder','subtitle'=>'Drag & Drop. 18+ Elemente. Mobile-first.','status'=>'q4_2026','category'=>'Weitere Tools',
    'description'=>'Salespage, Opt-in, VSL, Danke-Seite — alles in einem Editor. KI-Texte mit einem Klick. Pre-built-Sections, Element-Bibliothek, Custom-CSS für Profis. Mobile-first by default.',
    'bullets'=>['18+ Element-Typen (Hero, Testimonials, FAQ, Countdown, etc.)','KI-Text-Generierung pro Section','Mobile-first Responsive Design','Custom-CSS für Power-User','Live-Preview & 1-Klick-Publishing'],
    'use_cases'=>[['Salespage','Hero → Pain → Solution → Pricing → Garantie → CTA'],['Opt-in','Headline + Freebie + Email-Feld → Drei-Bullet-Wert'],['VSL','Video → CTA → Garantie + Testimonials']],
    'related'=>['funnel-builder','ki-funnel-wizard','community-seeding']],

  'smartcrm' => ['title'=>'SmartCRM','subtitle'=>'Lead-Pipeline mit KI-Scoring','status'=>'q4_2027','category'=>'Weitere Tools',
    'description'=>'Pipeline-Ansicht (Lead → Qualified → Demo → Customer), KI-Lead-Scoring, automatische Email- & WhatsApp-Follow-ups. Behavioral Intelligence: KI erkennt, wer kaufen will.',
    'bullets'=>['Pipeline-Stages konfigurierbar','KI-Lead-Scoring nach Behavioral Data','Auto-Follow-up Email & WhatsApp','Aktivitäts-Timeline pro Lead','Integration mit Funnel-Builder'],
    'use_cases'=>[['Heiße Leads','KI markiert: "Sarah ist bereit für Pitch"'],['Re-Engagement','Inaktive Leads bekommen automatisches Nudge'],['Closing','Sales-KI führt durch Final-Pitch']],
    'related'=>['mitgliederbereich','funnel-builder','ki-coach']],

  'contentflow' => ['title'=>'ContentFlow','subtitle'=>'KI-Content-Kalender für Social Media','status'=>'plan','category'=>'Weitere Tools',
    'description'=>'10–30 Content-Ideen pro Monat, Captions, Hashtags, Repurposing-Pakete (Instagram → TikTok → LinkedIn). Auto-Posting via Buffer/Later (geplant).',
    'bullets'=>['10-30 Content-Ideen/Monat','Captions + Hashtags pro Plattform','Repurposing in 5+ Formate','Visual-Generierung via fal.ai','Auto-Posting (geplant Q2 2027)'],
    'use_cases'=>[['Solo-Creator','Nie wieder Writer-Block'],['Agentur','Content für 10 Kunden parallel'],['Multi-Plattform','1 Idee → 5 Formate']],
    'related'=>['ki-coach','community-seeding','smartcrm']],

  'evergreen-webinare' => ['title'=>'Evergreen-Webinare','subtitle'=>'3 rechtssichere Modi · Mentortools-Style','status'=>'soon','category'=>'Weitere Tools',
    'description'=>'Aufzeichnung (rechtssicher offline) · Just-in-Time (Member wählt Slot) · Live-ähnlich (mit Fake-Chat). CTA-Stempel, Scarcity-Anzeigen, Replay-Page, Reminder-Mails.',
    'bullets'=>['3 Modi: Aufzeichnung / JIT / Live-ähnlich','Fake-Chat-Plan zeitgesteuert','CTA-Stempel zur exakten Sekunde','Replay-Page mit eigener Logik','Reminder-Mails (24h, 1h, 5min vor Start)'],
    'use_cases'=>[['Coaching-Pitch','Webinar als Vorverkauf für Hochpreis-Coaching'],['Kurs-Launch','Live-ähnliches Erlebnis mit Scarcity'],['Lead-Magnet','Webinar als Funnel-Eintrittspunkt']],
    'related'=>['ki-webinar-generator','funnel-builder','smartcrm']],

  'affiliate-programm' => ['title'=>'Affiliate-Programm','subtitle'=>'30% Provision · Lifetime · First-ID-Tracking','status'=>'q4_2027','category'=>'Weitere Tools',
    'description'=>'30% auf Hauptkauf + alle Upsells. First-ID-Tracking statt Last-Cookie. Auszahlung via Digistore24 — automatisch. Werbematerial inkl. KI-generierter Texte.',
    'bullets'=>['30% Provision auf Kauf + 4 Upsells','First-ID statt Last-Cookie (faires Tracking)','Auszahlung via Digistore24','Promo-Material + KI-Werbetexte','Pro Affiliate eigenes Dashboard'],
    'use_cases'=>[['Empfehlungsmarketing','Coach empfiehlt anderen Coaches'],['Influencer-Deals','Streamer & YouTuber als Vertriebskanal'],['Member-zu-Affiliate','Aktive Members werden zu Werbern']],
    'related'=>['smartcrm','funnel-builder','community-feed']],
];
