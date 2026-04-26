<?php
/**
 * Pain & Solution Daten — pro Feature
 * Format: 'slug' => ['pains'=>[[emoji,title,desc],...], 'solutions'=>[[emoji,title,desc],...]]
 * Wird in feature.php zusätzlich zu feature-data.php geladen.
 */
return [
  'community-feed' => [
    'pains'=>[['😴','Stille im Feed','50 Members aber niemand postet — wirkt verlassen.'],['🌙','Posts versanden nachts','Ohne Reaktionen verlieren Members das Interesse.'],['📉','Members werden lautlos inaktiv','Niemand merkt, wer 14 Tage offline ist.']],
    'solutions'=>[['⚡','Live wie Social Media','Echtzeit-Feed mit Likes, Kommentaren, @mentions.'],['🔔','Sofort-Push aufs Handy','Bei jeder neuen Reaktion direkt benachrichtigt.'],['💬','KI antwortet auch nachts','Niemand bleibt mit seiner Frage allein.']],
  ],
  'mitgliederbereich' => [
    'pains'=>[['🤷','Du weißt nicht, wer kaufbereit ist','Bauchgefühl entscheidet — Verkäufe gehen verloren.'],['😶','Inaktive verschwinden unbemerkt','Du merkst Kündigungen erst, wenn Stripe sie meldet.'],['📋','Excel-Listen explodieren','Bei 100+ Members ist manuelle Verwaltung unmöglich.']],
    'solutions'=>[['🎯','KI-Lead-Scoring','Sieh sofort: wer ist kaufbereit, wer braucht Push.'],['🚨','Auto-Alert bei Inaktivität','14 Tage offline → automatisches Re-Engagement.'],['⚙️','Bulk-Aktionen mit 1 Klick','Sperren, einladen, upgraden — gleich für 50.']],
  ],
  'multi-community' => [
    'pains'=>[['🔁','Mehrere Plattformen verwalten','Verschiedene Tools für verschiedene Nischen — Chaos.'],['💸','Mehrfach-Kosten pro Community','Pro Nische ein neues Tool-Abo — Kosten explodieren.'],['📦','Daten in Silos','Members können nicht zwischen Communities wechseln.']],
    'solutions'=>[['🏗️','Beliebig viele Communities','Ein Account, unbegrenzt Communities pro Nische.'],['💰','Eine Lizenz für alle','Egal wie viele — kein Mehrkost-Aufschlag.'],['🔄','Schneller Switcher','Wechsel zwischen Communities mit einem Klick.']],
  ],
  'branding-domain' => [
    'pains'=>[['🏷️','Fremdes Logo auf deiner Plattform','Members sehen das Logo des Anbieters — nicht deins.'],['🌐','Hässliche Standard-URL','plattform.fremd.de/u/abc123 — wirkt billig.'],['🎨','Keine Markenkonsistenz','Sieht aus wie generisches SaaS.']],
    'solutions'=>[['✨','White-Label sofort','Members sehen nur dein Logo, nie Glulando.'],['🔗','Eigene Domain mit SSL','community.deinemarke.de — premium-Feeling.'],['🎨','Volles Theme-Setup','Logo, Farbe, Schrift — deine Marke, dein Stil.']],
  ],
  'video-hosting' => [
    'pains'=>[['📺','YouTube zeigt fremde Videos','Nach deinem Kurs schlägt YT Konkurrenten vor.'],['🐌','Videos buffern bei langsamem Netz','Members verlieren Geduld und brechen ab.'],['🔓','Video-Klau ist easy','Source-Link kopieren — und Kurs ist auf YouTube.']],
    'solutions'=>[['🚀','Bunny.net CDN weltweit','Videos starten in unter 100ms — egal wo.'],['🎯','Adaptive Bitrate','Auto-Anpassung an Internetverbindung.'],['🔒','Domain-Lock','Videos funktionieren nur auf deiner Plattform.']],
  ],
  'push-benachrichtigungen' => [
    'pains'=>[['📭','E-Mails landen im Spam','Wichtige Updates kommen nicht an.'],['💸','OneSignal & Firebase kosten extra','Drittanbieter fressen dein Budget.'],['🇪🇺','DSGVO-Drama mit US-Anbietern','Daten gehen über USA — Aufsicht schaut zu.']],
    'solutions'=>[['🔔','Direkt aufs Handy','Push erreicht Members in Sekunden.'],['🆓','Eigener VAPID-Key','Kein Drittanbieter, keine Extra-Kosten.'],['🇩🇪','100% DSGVO','Server in Deutschland, kein Drittland-Transfer.']],
  ],
  'dsgvo' => [
    'pains'=>[['⚖️','Abmahn-Risiko','Aufsichtsbehörden werden bei AI-Tools aggressiv.'],['📜','EU AI Act ab August 2026','Wer nicht ready ist, riskiert Bußgelder.'],['🇺🇸','US-Server für AI-Daten','OpenAI, ElevenLabs — alles über US-Cloud.']],
    'solutions'=>[['🇩🇪','Server in Deutschland','Hostinger Frankfurt — alles innerhalb der EU.'],['📋','AVV mit allen AI-Anbietern','Auftragsverarbeitungs-Verträge sind vorbereitet.'],['✅','EU AI Act Article 50 ready','Transparenz-Hinweise bereits implementiert.']],
  ],
  'auto-reply' => [
    'pains'=>[['🌙','Member fragt um 2 Uhr nachts','Du schläfst — er wartet bis morgen.'],['🔁','100× dieselbe Frage täglich','Dein Tag besteht aus Antwort-Copy-Paste.'],['🏖️','Im Urlaub steht alles still','Eine Woche weg = Community brennt aus.']],
    'solutions'=>[['🤖','KI antwortet 24/7','In Sekunden, in deinem Stil, mit deinem Wissen.'],['⏱️','Konfigurierbare Verzögerung','1–30 Min — wirkt natürlich statt roboterhaft.'],['🚨','Eskalation nur wenn nötig','Du bekommst nur Tickets, die DICH brauchen.']],
  ],
  'community-autopost' => [
    'pains'=>[['🤔','Was soll ich heute posten?','Tägliches Brainstorming kostet Zeit und Nerven.'],['📅','Posting-Frequenz schwankt','Mal 5 Posts, dann 3 Wochen Stille.'],['🏖️','Urlaub = Posting-Stop','Im Urlaub bleibt der Feed leer.']],
    'solutions'=>[['📝','KI postet automatisch','Wöchentlich relevante Themen aus deinem RAG-Wissen.'],['🗓️','Frei wählbare Frequenz','Einmal einstellen — KI hält sich daran.'],['🌴','Funktioniert auch im Urlaub','Posts kommen pünktlich, egal wo du bist.']],
  ],
  'community-seeding' => [
    'pains'=>[['🏚️','Leere Community wirkt tot','Wer reinkommt, denkt: ist hier irgendwer?'],['🐣','Erste Members trauen sich nicht','Niemand will der Erste sein, der postet.'],['📉','Social Proof fehlt komplett','Ohne sichtbare Aktivität keine Conversions.']],
    'solutions'=>[['👥','Realistische Personas','KI-Members posten und kommentieren wie echte.'],['🌍','Länderspezifische Sprache','Lokaler Slang statt generischem AI-Deutsch.'],['⏰','Cron-basierte Aktivität','Posts kommen zu realistischen Tageszeiten.']],
  ],
  'spaces' => [
    'pains'=>[['🌪️','Alles in einem Feed','Kursteilnehmer und freie Members vermischen sich.'],['🔓','Keine Premium-Trennung','Premium-Inhalte sind nicht klar abgegrenzt.'],['📚','Kein Drip-Content möglich','Member sehen alles auf einmal.']],
    'solutions'=>[['🗂️','Spaces wie Discord-Channels','Pro Thema oder Tarif eigener Channel.'],['💎','Free / Paid / Drip','Mische Free-Spaces mit Bezahl-Bereichen.'],['⏳','Drip-Content mit Timing','Inhalte werden Tag für Tag freigegeben.']],
  ],
  'daily-brief' => [
    'pains'=>[['👀','Du verlierst den Überblick','Bei 100+ Members weißt du nicht mehr, was los ist.'],['📊','Excel-Hölle für KPIs','Jeden Morgen Daten zusammensuchen — nervig.'],['🤷','Welcher Member braucht Hilfe?','Bauchgefühl — oft den Falschen erwischt.']],
    'solutions'=>[['📨','Tägliches KI-Briefing','Push und E-Mail mit allen Erkenntnissen.'],['🎯','Konkrete Handlungsempfehlungen','Schreib heute Sarah an — keine vagen Tipps.'],['🚨','Risiko-Members früh erkennen','KI markiert wer churn-gefährdet ist.']],
  ],
  'ki-support' => [
    'pains'=>[['📥','Ticket-Stau bei Wachstum','100 neue Members = 100 neue Fragen pro Woche.'],['😩','Members warten Tage auf Antwort','Frust steigt, Refunds steigen.'],['🔁','Standard-Fragen 100×','Wie starte ich? — jede Woche, immer wieder.']],
    'solutions'=>[['⚡','Antwort in Sekunden','KI bearbeitet 90% aller Tickets sofort.'],['🧠','Lernt aus deinem RAG-Wissen','Antwortet auf Basis deiner Kurse und FAQ.'],['📊','Klassifizierung & Priorisierung','Wichtige Tickets zuerst, kritische zu dir.']],
  ],
  'onboarding-flow' => [
    'pains'=>[['😶','Neue Members verloren','30% verlassen die Community in 7 Tagen.'],['🤷','Wo soll ich starten?','Member meldet sich an — und weiß nicht weiter.'],['📉','Niedrige Aktivierung','60% nutzen nie ihre Plattform-Features.']],
    'solutions'=>[['🚀','5-Minuten-Wizard','Neue Members sind sofort aktiviert.'],['🗺️','Persönlicher 90-Tage-Plan','Basierend auf Zielen und Erfahrungslevel.'],['🤝','Erstes Engagement automatisch','KI führt zum ersten Post, Buddy, Kurs.']],
  ],
  'analytics' => [
    'pains'=>[['📊','Excel-Hölle für Reports','Daten exportieren, formatieren, präsentieren — Stunden.'],['🤷','Zahlen ohne Interpretation','30% Engagement-Rate — gut oder schlecht?'],['❓','Welcher Hebel zieht?','Du weißt nicht, was funktioniert.']],
    'solutions'=>[['📈','Live-Dashboards','Engagement, Retention, Revenue — auf einen Blick.'],['🤖','KI-Insights mit Empfehlungen','Diese Mail-Sequenz hat 30% bessere Öffnungsrate.'],['📄','PDF/CSV-Export','Für Steuerberater, Beirat oder Investoren.']],
  ],
  'buddy-system' => [
    'pains'=>[['👤','Members sind allein','Jeder kämpft für sich — keine Verbindlichkeit.'],['📉','Niedrige Retention','Ohne Accountability brechen Members früh ab.'],['🤝','Networking funktioniert nicht von allein','Members kennen sich nicht.']],
    'solutions'=>[['🎯','KI-Matching nach Zielen','Members mit ähnlichen Zielen finden zusammen.'],['📅','Wöchentliche Check-ins','Buddys halten sich gegenseitig zur Stange.'],['🔥','3× höhere Retention','Members mit Buddy bleiben deutlich länger.']],
  ],
  'gamification' => [
    'pains'=>[['😴','Members nutzen nur einmal','Kein Anreiz zum Wiederkommen.'],['📉','Engagement nimmt ab','Nach 30 Tagen logt sich keiner mehr ein.'],['🎁','Weiterempfehlungen passieren nicht','Members empfehlen aktiv niemand weiter.']],
    'solutions'=>[['🏆','XP, Level, Badges','Sammle Punkte für jede Aktion — klar sichtbar.'],['🔥','Streak-Mechanik','Tägliche Aktivität wird belohnt.'],['👥','Empfehlungs-Belohnung','3 Freunde holen → Premium-Bonus.']],
  ],
  'leaderboard' => [
    'pains'=>[['🤷','Niemand sieht, wer aktiv ist','Aktive Members bekommen keine Anerkennung.'],['😴','Keine Wettbewerbs-Energie','Engagement bleibt flach ohne Vergleichbarkeit.'],['📉','FOMO fehlt','Members kennen die Top-Performer nicht.']],
    'solutions'=>[['🥇','Top 10 der Woche','Wöchentliches Ranking nach XP.'],['🔄','Reset jeden Montag','Jeder bekommt eine neue Chance auf Platz 1.'],['🔔','Push bei Top-3-Position','Members werden gefeiert — fühlt sich gut an.']],
  ],
  'ki-coach' => [
    'pains'=>[['🌙','Nachts um 2 fragt jemand','Du schläfst — er bekommt keine Hilfe.'],['🔁','Standard-Fragen blockieren dich','Du kannst kein echtes Coaching mehr machen.'],['🧠','Members fühlen sich nicht gesehen','Bei 200+ Members verlierst du den Überblick.']],
    'solutions'=>[['⚡','Antwort in Sekunden, 24/7','Member bekommt Hilfe — egal welche Uhrzeit.'],['🎯','Trainiert auf deine Inhalte','Antwortet aus deinen PDFs, Videos, Skripten.'],['💾','Erinnert sich an jeden Member','Auch nach 6 Monaten weiß die KI noch alles.']],
  ],
  'ki-kurs-autopilot' => [
    'pains'=>[['⏰','Kurs aufnehmen kostet Wochen','Skript, Aufnahme, Schnitt, Upload — Monate vergehen.'],['💸','Studio & Equipment teuer','Kamera, Licht, Mikrofon — pro Kurs neu.'],['🌍','Mehrsprachigkeit unbezahlbar','Kurs auf Englisch nochmal aufnehmen? Vergiss es.']],
    'solutions'=>[['🚀','Kurs in unter 30 Minuten','Thema rein — fertige Videos raus.'],['🎙️','TTS statt Studio','Voice-Clone klingt wie du, ohne Kamera-Stress.'],['🌐','Multi-Sprache mit 1 Klick','Selber Kurs in DE, EN, ES — KI generiert alles.']],
  ],
  'ki-funnel-wizard' => [
    'pains'=>[['😵','Funnel-Bauen ist komplex','Texte, Sequenzen, A/B-Tests — wo anfangen?'],['📚','Copywriting kostet Tage','Salespage, E-Mails, Telefon-Script — alles selbst.'],['🤔','Beste Funnel-Struktur unklar','Webinar oder VSL? Lead-Magnet oder direkt?']],
    'solutions'=>[['💬','Chat-Wizard fragt alles ab','5 Minuten Gespräch — fertig ist der Funnel.'],['✍️','Texte vom Wizard generiert','Copy für alle Seiten KI-geschrieben in deinem Stil.'],['🎯','Best-Practice-Struktur','KI weiß: für deine Nische funktioniert Funnel-Typ X.']],
  ],
  'voice-clone' => [
    'pains'=>[['🤖','TTS klingt nach Roboter','Members merken sofort: das ist KI.'],['🎙️','Eigene Aufnahmen kosten Stunden','Für jede Antwort selber ins Mikrofon sprechen.'],['📞','Telefonie unmöglich ohne Stimme','Members rufen an — und hören Standard-Stimme?']],
    'solutions'=>[['🎯','3 Min Audio reichen','Lade kurz hoch — KI lernt deine Stimme.'],['🌍','Multi-Sprache automatisch','Du sprichst Deutsch — KI klont auch Englisch.'],['📞','Telefonie in deiner Stimme','Members rufen an — und hören dich.']],
  ],
  'ki-telefonie' => [
    'pains'=>[['📞','Lead-Calls kosten Stunden','Kalt-Akquise per Telefon — kein Coach hat Zeit.'],['🚫','No-Shows nach Webinar','50% kommen nicht — niemand ruft sie an.'],['💸','Call-Center ist teuer','Externe Sales-Agents bringen wenig ROI.']],
    'solutions'=>[['🤖','KI ruft an — in deiner Stimme','Voice-Clone führt das Gespräch — du nicht.'],['📲','Members können KI anrufen','Quick-Q&A jederzeit — wie eine Hotline.'],['📊','Transkript & Zusammenfassung','Pro Call ein Report mit Next-Action.']],
  ],
  'ki-webinar-generator' => [
    'pains'=>[['🎬','Webinar produzieren ist aufwändig','Skript, Slides, Aufnahme, Schnitt — 40+ Stunden.'],['📅','Live-Webinare binden Zeit','Jede Woche live? Kein Skalieren möglich.'],['💬','Fake-Chat-Plan ist Fummelei','Manuell Chat-Nachrichten timen.']],
    'solutions'=>[['🚀','Webinar in 1 Stunde fertig','Thema rein → Skript, Slides, Voice — alles KI.'],['♾️','Evergreen 24/7','Läuft automatisch ohne dich — skaliert ins Unendliche.'],['🎭','Fake-Chat automatisch','KI plant realistische Chat-Nachrichten zur Sekunde.']],
  ],
  'funnel-builder' => [
    'pains'=>[['🛠️','7 verschiedene Tools','Salespage hier, E-Mail dort, Webinar woanders.'],['🔌','Integrationen brechen ständig','Webhooks fallen aus, Daten gehen verloren.'],['💸','5+ Abos pro Monat','ClickFunnels, Mailchimp, Calendly — alles addiert sich.']],
    'solutions'=>[['🎨','Alles in einem Canvas','Salespage, E-Mail, Webinar, Telefonie — 19 Node-Typen.'],['🔗','Native Verbindungen','Keine Webhooks — alles innerhalb von Glulando.'],['💰','Eine Lizenz für alles','Statt 5 Abos: ein Lifetime-Deal.']],
  ],
  'landing-page-builder' => [
    'pains'=>[['😵','Page-Tools sind komplex','Stunden für eine simple Salespage.'],['📱','Mobile-Optimierung leidet','Auf dem Handy sieht alles kaputt aus.'],['✍️','Copy-Schreiben ist die Hürde','Was schreibe ich in den Hero-Bereich?']],
    'solutions'=>[['🎨','Drag & Drop, 18+ Elemente','Hero, Testimonials, FAQ — fertig in 30 Min.'],['📱','Mobile-first by default','Sieht auf jedem Gerät automatisch top aus.'],['🤖','KI-Texte mit 1 Klick','Headline, Bullets, CTA — KI schreibt in deinem Stil.']],
  ],
  'smartcrm' => [
    'pains'=>[['🤷','Heiße Leads übersehen','Bei 100+ Leads weißt du nicht, wer kaufen will.'],['😶','Follow-up vergessen','Lead nach 3 Tagen unbeantwortet — verloren.'],['📊','Pipeline-Chaos','Wo steht welcher Lead? Excel hilft nicht.']],
    'solutions'=>[['🎯','KI-Lead-Scoring','Sieh sofort: wer ist kaufbereit, wer nicht.'],['🤖','Auto-Follow-up','Mail & WhatsApp werden automatisch versendet.'],['📈','Pipeline-Stages','Lead → Qualified → Demo → Customer — klare Sicht.']],
  ],
  'contentflow' => [
    'pains'=>[['💭','Writer-Block jeden Tag','Was poste ich heute auf Instagram, LinkedIn, TikTok?'],['🔁','Content für 5 Plattformen','Hashtags, Caption-Anpassung — manuelle Arbeit.'],['📅','Kein Content-Plan','Postings sind sporadisch und unstrukturiert.']],
    'solutions'=>[['💡','10–30 Ideen pro Monat','KI generiert nischenrelevanten Content für dich.'],['♻️','Repurposing in 5+ Formate','1 Idee → Post für Instagram, TikTok, LinkedIn, X.'],['📅','Plan für 30 Tage','Vollständiger Kalender — KI plant, du postest.']],
  ],
  'evergreen-webinare' => [
    'pains'=>[['📅','Live-Webinare binden Zeit','Jede Woche live verkaufen? Kein Skalieren möglich.'],['⚖️','Rechtssicherheit unklar','Live-Stream mit Aufnahme — riskant.'],['😴','Replay-Pages konvertieren schlecht','Nachträglich anschauen ist nicht dasselbe.']],
    'solutions'=>[['♾️','24/7 läuft das Webinar','Members können jederzeit teilnehmen — automatisch.'],['⚖️','3 rechtssichere Modi','Aufzeichnung / JIT / Live-ähnlich — sauber.'],['🎯','CTA-Stempel zur Sekunde','Verkauf-CTAs erscheinen automatisch beim Pitch.']],
  ],
  'affiliate-programm' => [
    'pains'=>[['🤷','Eigenes Affiliate-Tool aufbauen','Tracking, Auszahlung, Promo — Riesenaufwand.'],['💸','Last-Cookie ist unfair','Erster macht die Arbeit, Letzter kassiert.'],['📚','Werbetexte fehlen','Affiliates wissen nicht, wie sie verkaufen sollen.']],
    'solutions'=>[['💰','30% Provision · Lifetime','Auf Hauptkauf + alle 4 Upsells — automatisch.'],['🎯','First-ID-Tracking','Wer den Lead bringt, kassiert — fair und klar.'],['📦','Promo-Material inklusive','KI-generierte Werbetexte, Banner, Vorlagen.']],
  ],
];
