<?php
/**
 * glulando.de — Tool Template Catalog v1.0
 * 40 Tool-Templates in 8 Nischen
 * 80% statisch (HTML/JS + DB-Storage), 20% KI-powered
 * 
 * Jedes Template enthaelt:
 * - id: Eindeutiger Bezeichner
 * - title: Anzeigename
 * - description: Was das Tool tut
 * - category: Nischen-Kategorie
 * - tool_type: 'static' oder 'ki_powered'
 * - prompt_hint: KI-Generierungs-Hinweis (was der KI-Generator beachten soll)
 * - data_keys: Welche Keys das Tool in tool_user_data speichert
 * - credits: Generierungskosten
 * - niche_keywords: Fuer Auto-Vorschlag bei Kurserstellung
 */

return [

    // ═══════════════════════════════════════════════════
    // FITNESS & ABNEHMEN (8 Tools: 6 static, 2 KI)
    // ═══════════════════════════════════════════════════

    [
        'id' => 'calorie_tracker',
        'title' => 'Kalorien-Tracker',
        'description' => 'Taegliche Kalorien + Makros erfassen mit Wochenverlauf-Chart',
        'category' => 'fitness',
        'tool_type' => 'static',
        'prompt_hint' => 'Erstelle einen Kalorien-Tracker mit Eingabefeldern fuer Mahlzeiten (Fruehstueck, Mittag, Abend, Snacks). Jede Mahlzeit hat Kalorien + Protein + Kohlenhydrate + Fett. Tagesansicht + 7-Tage-Verlauf als Balkendiagramm. Kalorienziel einstellbar. Fortschrittsbalken fuer den Tag.',
        'data_keys' => ['daily_log', 'calorie_goal', 'settings'],
        'credits' => 3,
        'niche_keywords' => ['abnehmen', 'kalorien', 'ernaehrung', 'diaet', 'gewicht'],
    ],
    [
        'id' => 'weight_tracker',
        'title' => 'Gewichtsverlauf-Tracker',
        'description' => 'Gewicht taeglich eintragen mit Linien-Graph und Meilenstein-Badges',
        'category' => 'fitness',
        'tool_type' => 'static',
        'prompt_hint' => 'Gewichts-Tracker mit Datums-Eingabe + Gewicht in kg. Linien-Chart der letzten 30 Tage. Startgewicht + Zielgewicht einstellbar. Meilenstein-Badges bei -2kg, -5kg, -10kg. Differenz zum Start anzeigen. Trend-Pfeil (steigend/fallend).',
        'data_keys' => ['weight_entries', 'goal_weight', 'start_weight'],
        'credits' => 3,
        'niche_keywords' => ['abnehmen', 'gewicht', 'koerper', 'waage'],
    ],
    [
        'id' => 'water_tracker',
        'title' => 'Wasser-Tracker',
        'description' => 'Taeglich Wasseraufnahme tracken mit visuellem Fuellstand',
        'category' => 'fitness',
        'tool_type' => 'static',
        'prompt_hint' => 'Wasser-Tracker mit Buttons fuer +250ml, +500ml. Visueller Fuellstand als Glas/Flasche Animation. Tagesziel basierend auf Koerpergewicht berechnen. 7-Tage-Historie. Streak-Zaehler fuer aufeinanderfolgende Tage mit erreichtem Ziel.',
        'data_keys' => ['water_log', 'daily_goal_ml', 'body_weight'],
        'credits' => 3,
        'niche_keywords' => ['wasser', 'trinken', 'hydration', 'gesundheit'],
    ],
    [
        'id' => 'meal_prep_planner',
        'title' => 'Meal-Prep Wochenplaner',
        'description' => 'Wochenplan mit Rezepten und automatischer Einkaufsliste',
        'category' => 'fitness',
        'tool_type' => 'static',
        'prompt_hint' => 'Wochenplaner Mo-So mit 3 Mahlzeiten pro Tag. Drag-Drop oder Auswahl aus gespeicherten Rezepten. Automatische Einkaufsliste die alle Zutaten zusammenfasst. Kalorien-Summe pro Tag. Druckansicht fuer die Einkaufsliste.',
        'data_keys' => ['weekly_plan', 'saved_recipes', 'shopping_list'],
        'credits' => 3,
        'niche_keywords' => ['meal prep', 'kochen', 'rezepte', 'ernaehrungsplan'],
    ],
    [
        'id' => 'body_measurement_tracker',
        'title' => 'Koerpermasze-Tracker',
        'description' => 'Brust, Taille, Hufte, Arme messen und Vergleichstabelle',
        'category' => 'fitness',
        'tool_type' => 'static',
        'prompt_hint' => 'Koerpermasze eingeben: Brust, Taille, Hufte, Oberarm, Oberschenkel. Datumsstempel pro Eintrag. Vergleichstabelle Start vs. Aktuell. Visuelles Koerper-Diagramm mit farblicher Markierung wo Veraenderung stattfand.',
        'data_keys' => ['measurements', 'initial_measurements'],
        'credits' => 3,
        'niche_keywords' => ['koerper', 'masse', 'umfang', 'transformation'],
    ],
    [
        'id' => 'fitness_challenge',
        'title' => '30-Tage Challenge-Board',
        'description' => 'Taegliche Aufgaben abhaken mit Streak-Zaehler und Badges',
        'category' => 'fitness',
        'tool_type' => 'static',
        'prompt_hint' => '30-Tage Grid mit taeglich einer Aufgabe. Checkboxen zum Abhaken. Streak-Counter. Badges nach 7, 14, 21, 30 Tagen. Konfetti-Animation bei Meilenstein. Fortschrittsbalken. Challenge-Name und Startdatum konfigurierbar.',
        'data_keys' => ['challenge_progress', 'challenge_config', 'streak'],
        'credits' => 3,
        'niche_keywords' => ['challenge', 'fitness', '30 tage', 'habit', 'sport'],
    ],
    [
        'id' => 'nutrition_analyzer',
        'title' => 'KI-Ernaehrungsberater',
        'description' => 'Mahlzeit beschreiben → KI analysiert Naehrwerte und gibt Tipps',
        'category' => 'fitness',
        'tool_type' => 'ki_powered',
        'prompt_hint' => 'Eingabefeld fuer Freitext-Beschreibung der Mahlzeit. KI analysiert geschaetzte Kalorien + Makros. Bewertung auf Skala 1-10. Verbesserungsvorschlaege. Ergebnisse werden in Historie gespeichert. Wochenuebersicht der Bewertungen.',
        'data_keys' => ['meal_analyses', 'analysis_history'],
        'credits' => 5,
        'niche_keywords' => ['ernaehrung', 'analyse', 'naehrwerte', 'essen'],
    ],
    [
        'id' => 'workout_generator',
        'title' => 'KI-Trainingsplan-Generator',
        'description' => 'Ziel + Level eingeben → KI erstellt personalisierten Trainingsplan',
        'category' => 'fitness',
        'tool_type' => 'ki_powered',
        'prompt_hint' => 'Formular: Ziel (Abnehmen/Muskelaufbau/Ausdauer), Level (Anfaenger/Mittel/Fortgeschritten), verfuegbare Tage, Equipment. KI generiert Wochenplan mit Uebungen, Saetzen, Wiederholungen. Plan als Tabelle + Druckversion.',
        'data_keys' => ['training_plan', 'user_profile', 'plan_history'],
        'credits' => 5,
        'niche_keywords' => ['training', 'sport', 'gym', 'workout', 'plan'],
    ],

    // ═══════════════════════════════════════════════════
    // BUSINESS & GRUENDUNG (6 Tools: 5 static, 1 KI)
    // ═══════════════════════════════════════════════════

    [
        'id' => 'revenue_calculator',
        'title' => 'Umsatz-Ziel Rechner',
        'description' => 'Wie viele Kunden fuer X Euro pro Monat?',
        'category' => 'business',
        'tool_type' => 'static',
        'prompt_hint' => 'Eingabe: Monatliches Umsatzziel, Produktpreis, Conversion-Rate. Berechnet: Benoetigte Leads, Kunden, Traffic. Visuelles Funnel-Diagramm. Slider fuer Szenarien (optimistisch/realistisch/pessimistisch).',
        'data_keys' => ['revenue_scenarios'],
        'credits' => 3,
        'niche_keywords' => ['umsatz', 'business', 'kunden', 'revenue', 'einnahmen'],
    ],
    [
        'id' => 'cashflow_planner',
        'title' => 'Cashflow-Planer',
        'description' => 'Monatliche Einnahmen/Ausgaben mit 12-Monats-Projektion',
        'category' => 'business',
        'tool_type' => 'static',
        'prompt_hint' => 'Tabelle fuer monatliche Einnahmen (Kategorien) und Ausgaben. Automatische Summe + Saldo. 12-Monats-Projektion als Balkendiagramm. Break-Even Markierung. Export-Button als CSV.',
        'data_keys' => ['monthly_data', 'categories'],
        'credits' => 3,
        'niche_keywords' => ['cashflow', 'finanzen', 'ausgaben', 'einnahmen', 'geld'],
    ],
    [
        'id' => 'pricing_simulator',
        'title' => 'Preis-Simulator',
        'description' => 'Verschiedene Preispunkte vergleichen mit Break-Even-Analyse',
        'category' => 'business',
        'tool_type' => 'static',
        'prompt_hint' => 'Eingabe: Fixkosten, variable Kosten pro Kunde, 3 Preispunkte. Vergleichstabelle: Je Preis zeigen wie viele Kunden fuer Break-Even noetig. Visueller Vergleich als Chart. Margen-Berechnung in Prozent.',
        'data_keys' => ['pricing_scenarios', 'cost_structure'],
        'credits' => 3,
        'niche_keywords' => ['preis', 'pricing', 'angebot', 'kalkulation'],
    ],
    [
        'id' => 'weekly_action_tracker',
        'title' => 'Woechentlicher Aktions-Tracker',
        'description' => 'Aufgaben pro Woche tracken mit Streak und Erfolgquote',
        'category' => 'business',
        'tool_type' => 'static',
        'prompt_hint' => 'Wochenuebersicht Mo-Fr mit konfigurierbaren Aufgaben (z.B. 5 Kaltakquise-Calls, 3 Social Media Posts). Checkboxen. Wochenerfolgquote in Prozent. Streak-Zaehler. 4-Wochen-Verlauf als Mini-Chart.',
        'data_keys' => ['weekly_tasks', 'task_config', 'history'],
        'credits' => 3,
        'niche_keywords' => ['aufgaben', 'produktivitaet', 'woche', 'planen', 'action'],
    ],
    [
        'id' => 'launch_countdown',
        'title' => 'Launch-Countdown Planer',
        'description' => 'Rueckwaerts vom Launch-Datum planen mit Aufgaben pro Woche',
        'category' => 'business',
        'tool_type' => 'static',
        'prompt_hint' => 'Launch-Datum eingeben. Automatisch 8 Wochen rueckwaerts. Pro Woche vordefinierte + eigene Aufgaben. Timeline-Ansicht. Fortschrittsbalken. Countdown-Timer. Ampel-Status pro Woche (rot/gelb/gruen).',
        'data_keys' => ['launch_date', 'weekly_tasks', 'progress'],
        'credits' => 3,
        'niche_keywords' => ['launch', 'start', 'produkt', 'vorbereitung'],
    ],
    [
        'id' => 'business_validator',
        'title' => 'KI Business-Ideen-Validator',
        'description' => 'Geschaeftsidee beschreiben → KI bewertet in 8 Kategorien',
        'category' => 'business',
        'tool_type' => 'ki_powered',
        'prompt_hint' => 'Textarea fuer Geschaeftsidee. KI bewertet: Marktgroesse, Wettbewerb, Skalierbarkeit, Einzigartigkeit, Monetarisierung, Zeitaufwand, Risiko, Potenzial. Spider-Chart mit 8 Achsen. Zusammenfassung + Top-3-Empfehlungen.',
        'data_keys' => ['idea_analyses', 'saved_ideas'],
        'credits' => 5,
        'niche_keywords' => ['business idee', 'gruendung', 'startup', 'validierung'],
    ],

    // ═══════════════════════════════════════════════════
    // MINDSET & PERSOENLICHKEIT (5 Tools: 4 static, 1 KI)
    // ═══════════════════════════════════════════════════

    [
        'id' => 'gratitude_journal',
        'title' => 'Dankbarkeits-Tagebuch',
        'description' => 'Taeglich 3 Dinge notieren wofuer du dankbar bist',
        'category' => 'mindset',
        'tool_type' => 'static',
        'prompt_hint' => '3 Eingabefelder pro Tag. Datum automatisch. Historische Ansicht als Timeline. Streak-Zaehler. Woertliche-Wolke aus haeufigsten Begriffen. Inspirations-Zitat des Tages (fest eingebaut, 30 Zitate rotierend).',
        'data_keys' => ['journal_entries', 'streak'],
        'credits' => 3,
        'niche_keywords' => ['dankbarkeit', 'journal', 'tagebuch', 'mindset'],
    ],
    [
        'id' => 'habit_tracker_66',
        'title' => '66-Tage Habit-Tracker',
        'description' => 'Gewohnheiten aufbauen mit Heatmap und Streak-Visualisierung',
        'category' => 'mindset',
        'tool_type' => 'static',
        'prompt_hint' => 'Bis zu 5 Gewohnheiten konfigurierbar. 66-Tage Grid (wissenschaftlich bewiesen fuer Gewohnheitsbildung). Heatmap-Visualisierung (gruen = erledigt). Streak pro Gewohnheit. Erfolgsquote in Prozent. Motivations-Badge bei 21, 42, 66 Tagen.',
        'data_keys' => ['habits', 'habit_log', 'streaks'],
        'credits' => 3,
        'niche_keywords' => ['gewohnheit', 'habit', 'routine', 'disziplin'],
    ],
    [
        'id' => 'life_wheel',
        'title' => 'Lebensrad Assessment',
        'description' => '8 Lebensbereiche bewerten mit Radar-Chart',
        'category' => 'mindset',
        'tool_type' => 'static',
        'prompt_hint' => '8 Bereiche: Gesundheit, Beziehungen, Karriere, Finanzen, Persoenlichkeit, Freizeit, Umfeld, Sinn. Je 1-10 Slider. Radar/Spider-Chart. Vergleich: Erstbewertung vs. Aktuell. Top-3-Entwicklungsbereiche hervorheben.',
        'data_keys' => ['assessments', 'initial_assessment'],
        'credits' => 3,
        'niche_keywords' => ['lebensrad', 'balance', 'lebensbereiche', 'zufriedenheit'],
    ],
    [
        'id' => 'goal_setter_smart',
        'title' => 'SMART-Ziel Planer',
        'description' => 'Ziele SMART formulieren und Fortschritt tracken',
        'category' => 'mindset',
        'tool_type' => 'static',
        'prompt_hint' => 'Formular mit 5 SMART-Feldern: Spezifisch, Messbar, Attraktiv, Realistisch, Terminiert. Bis zu 5 Ziele gleichzeitig. Fortschrittsbalken pro Ziel. Meilenstein-Checkpoints. Visueller Dashboard mit allen Zielen auf einen Blick.',
        'data_keys' => ['goals', 'milestones', 'progress'],
        'credits' => 3,
        'niche_keywords' => ['ziel', 'smart', 'planung', 'fokus', 'vision'],
    ],
    [
        'id' => 'journal_ai_insights',
        'title' => 'KI-Journaling mit Muster-Erkennung',
        'description' => 'Tagebuch schreiben → KI erkennt Muster ueber Wochen',
        'category' => 'mindset',
        'tool_type' => 'ki_powered',
        'prompt_hint' => 'Freies Textfeld fuer taeglichen Eintrag. KI analysiert Stimmung (1-10 Score). Nach 7+ Eintraegen: Muster-Analyse ("Du bist montags oft gestresst"). Stimmungs-Trend-Chart. KI-Empfehlungen basierend auf Mustern. Alles privat und verschluesselt.',
        'data_keys' => ['journal_entries', 'mood_scores', 'ai_insights'],
        'credits' => 5,
        'niche_keywords' => ['journal', 'reflexion', 'stimmung', 'muster', 'achtsamkeit'],
    ],

    // ═══════════════════════════════════════════════════
    // SOCIAL MEDIA & MARKETING (5 Tools: 3 static, 2 KI)
    // ═══════════════════════════════════════════════════

    [
        'id' => 'content_calendar',
        'title' => 'Social Media Redaktionsplan',
        'description' => 'Monatskalender mit Plattformen, Themen und Status',
        'category' => 'marketing',
        'tool_type' => 'static',
        'prompt_hint' => 'Kalenderansicht (Monat). Pro Tag: Plattform-Icon (IG/YT/TT/LI), Thema, Status (Idee/In Arbeit/Geplant/Veroeffentlicht). Farbcodierung nach Status. Drag-Drop zum Verschieben. Wochenansicht und Listenansicht.',
        'data_keys' => ['calendar_entries', 'platforms', 'view_mode'],
        'credits' => 3,
        'niche_keywords' => ['content', 'social media', 'redaktionsplan', 'kalender', 'posting'],
    ],
    [
        'id' => 'engagement_calculator',
        'title' => 'Engagement-Rate Rechner',
        'description' => 'Follower + Likes + Comments → Engagement-Rate mit Bewertung',
        'category' => 'marketing',
        'tool_type' => 'static',
        'prompt_hint' => 'Eingabe: Plattform, Follower-Zahl, durchschnittliche Likes, Kommentare, Shares. Berechnet Engagement-Rate. Einordnung: Schlecht/Durchschnitt/Gut/Excellent mit farblicher Markierung. Branchen-Benchmark-Vergleich.',
        'data_keys' => ['calculations', 'saved_accounts'],
        'credits' => 3,
        'niche_keywords' => ['engagement', 'follower', 'instagram', 'social media', 'reichweite'],
    ],
    [
        'id' => 'hashtag_manager',
        'title' => 'Hashtag-Sammlungs-Manager',
        'description' => 'Hashtag-Sets erstellen, speichern und schnell kopieren',
        'category' => 'marketing',
        'tool_type' => 'static',
        'prompt_hint' => 'Hashtag-Sets anlegen (z.B. "Fitness Montag", "Rezepte"). Pro Set bis zu 30 Hashtags. Ein-Klick-Kopieren. Hashtag-Counter. Kategorisierung. Suche ueber alle Sets. Import aus Komma-separierter Liste.',
        'data_keys' => ['hashtag_sets'],
        'credits' => 3,
        'niche_keywords' => ['hashtag', 'instagram', 'tiktok', 'reichweite'],
    ],
    [
        'id' => 'content_idea_generator',
        'title' => 'KI Content-Ideen Generator',
        'description' => 'Nische eingeben → 20 Content-Ideen mit Hook + Format',
        'category' => 'marketing',
        'tool_type' => 'ki_powered',
        'prompt_hint' => 'Eingabe: Nische + Zielgruppe + Plattform. KI generiert 20 Ideen mit: Hook-Satz, Format (Reel/Carousel/Story/Post), geschaetzte Reichweite. Speichern-Funktion. Ideen-Bibliothek mit "Verwendet"-Markierung.',
        'data_keys' => ['generated_ideas', 'used_ideas', 'saved_ideas'],
        'credits' => 5,
        'niche_keywords' => ['content ideen', 'kreativitaet', 'social media', 'inspiration'],
    ],
    [
        'id' => 'caption_writer',
        'title' => 'KI Caption-Schreiber',
        'description' => 'Thema eingeben → 3 Caption-Varianten mit Emojis und CTA',
        'category' => 'marketing',
        'tool_type' => 'ki_powered',
        'prompt_hint' => 'Eingabe: Thema + Plattform + Tonalitaet (professionell/locker/provokant). KI generiert 3 Varianten mit Emojis, Hashtags und Call-to-Action. Ein-Klick-Kopieren. Historie der generierten Captions.',
        'data_keys' => ['caption_history'],
        'credits' => 5,
        'niche_keywords' => ['caption', 'text', 'beschreibung', 'posting'],
    ],

    // ═══════════════════════════════════════════════════
    // FINANZEN & INVESTIEREN (4 Tools: 3 static, 1 KI)
    // ═══════════════════════════════════════════════════

    [
        'id' => 'budget_planner',
        'title' => '50/30/20 Budget-Planer',
        'description' => 'Einkommen eingeben → Budget nach der 50/30/20 Regel',
        'category' => 'finanzen',
        'tool_type' => 'static',
        'prompt_hint' => 'Netto-Einkommen eingeben. Automatische Aufteilung: 50% Beduerfnisse, 30% Wuensche, 20% Sparen. Unterkategorien pro Bereich. Kreis-Diagramm. Ist vs. Soll Vergleich wenn tatsaechliche Ausgaben eingetragen werden.',
        'data_keys' => ['income', 'actual_expenses', 'month_data'],
        'credits' => 3,
        'niche_keywords' => ['budget', 'geld', 'sparen', 'finanzen', 'haushalt'],
    ],
    [
        'id' => 'compound_interest',
        'title' => 'Zinseszins-Rechner',
        'description' => 'Sparrate + Zinssatz → Vermoegensaufbau ueber X Jahre visualisiert',
        'category' => 'finanzen',
        'tool_type' => 'static',
        'prompt_hint' => 'Eingabe: Startkapital, monatliche Sparrate, Zinssatz, Laufzeit in Jahren. Berechnung mit Zinseszins. Wachstums-Chart (Einzahlungen vs. Zinsertraege farblich getrennt). Vergleich verschiedener Szenarien nebeneinander.',
        'data_keys' => ['scenarios'],
        'credits' => 3,
        'niche_keywords' => ['zinseszins', 'investieren', 'sparen', 'vermoegen', 'etf'],
    ],
    [
        'id' => 'expense_tracker',
        'title' => 'Ausgaben-Tracker',
        'description' => 'Taegliche Ausgaben kategorisieren mit Monatsauswertung',
        'category' => 'finanzen',
        'tool_type' => 'static',
        'prompt_hint' => 'Schnell-Eingabe: Betrag + Kategorie (Essen, Transport, Freizeit, Shopping, Wohnen, Sonstiges). Tages-/Wochen-/Monatsansicht. Kreis-Diagramm pro Kategorie. Top-3-Ausgabenkategorien. Budget-Limit pro Kategorie mit Warnung.',
        'data_keys' => ['expenses', 'category_budgets', 'month'],
        'credits' => 3,
        'niche_keywords' => ['ausgaben', 'geld', 'sparen', 'tracker', 'finanzen'],
    ],
    [
        'id' => 'finance_advisor_ai',
        'title' => 'KI Finanz-Tipp-Geber',
        'description' => 'Finanzielle Situation beschreiben → personalisierte Spar-Tipps',
        'category' => 'finanzen',
        'tool_type' => 'ki_powered',
        'prompt_hint' => 'Formular: Einkommen, feste Ausgaben, Sparziel, Schulden. KI analysiert und gibt 5 konkrete Spar-Tipps. Priorisiert nach Einsparpotenzial. Disclaimer: Keine Finanzberatung. Tipps speicherbar und abgehakt markierbar.',
        'data_keys' => ['financial_profile', 'tip_history', 'completed_tips'],
        'credits' => 5,
        'niche_keywords' => ['finanzen', 'sparen', 'tipps', 'optimierung'],
    ],

    // ═══════════════════════════════════════════════════
    // KREATIVITAET & DESIGN (4 Tools: 3 static, 1 KI)
    // ═══════════════════════════════════════════════════

    [
        'id' => 'color_palette_saver',
        'title' => 'Farbpaletten-Sammlung',
        'description' => 'Farbpaletten erstellen, speichern und HEX-Codes kopieren',
        'category' => 'kreativ',
        'tool_type' => 'static',
        'prompt_hint' => 'Color-Picker fuer 5 Farben pro Palette. Palette benennen. Vorschau auf verschiedenen Hintergruenden. HEX/RGB/HSL Werte. Ein-Klick-Kopieren. Bibliothek aller gespeicherten Paletten. 10 vordefinierte Trend-Paletten als Inspiration.',
        'data_keys' => ['palettes'],
        'credits' => 3,
        'niche_keywords' => ['farbe', 'design', 'branding', 'palette', 'kreativ'],
    ],
    [
        'id' => 'project_portfolio',
        'title' => 'Kreativ-Portfolio Builder',
        'description' => 'Projekte mit Bildern und Beschreibung als Portfolio aufbauen',
        'category' => 'kreativ',
        'tool_type' => 'static',
        'prompt_hint' => 'Projekt-Karten mit: Titel, Beschreibung, Bild-URL, Kategorie-Tag, Datum. Grid-Ansicht mit Filter nach Kategorie. Reihenfolge aenderbar. Oeffentliche Ansicht generierbar als Mini-Portfolio-Seite.',
        'data_keys' => ['projects', 'categories'],
        'credits' => 3,
        'niche_keywords' => ['portfolio', 'projekte', 'kreativ', 'design', 'kunst'],
    ],
    [
        'id' => 'inspiration_board',
        'title' => 'Inspirations-Board',
        'description' => 'Ideen, Bilder und Notizen als visuelles Moodboard sammeln',
        'category' => 'kreativ',
        'tool_type' => 'static',
        'prompt_hint' => 'Karten-basiertes Board. Karte erstellen: Text, Bild-URL, Farbe, Tags. Masonry-Grid Layout. Filter nach Tags. Drag-Drop Sortierung. Verschiedene Board-Groessen. Fullscreen-Ansicht fuer Praesentationen.',
        'data_keys' => ['boards', 'cards'],
        'credits' => 3,
        'niche_keywords' => ['inspiration', 'moodboard', 'ideen', 'kreativ', 'sammlung'],
    ],
    [
        'id' => 'design_feedback_ai',
        'title' => 'KI Design-Feedback',
        'description' => 'Design beschreiben → KI gibt Verbesserungsvorschlaege',
        'category' => 'kreativ',
        'tool_type' => 'ki_powered',
        'prompt_hint' => 'Eingabe: Design-Beschreibung oder Bild-URL + Kontext (Zielgruppe, Zweck). KI bewertet: Visuelles Gleichgewicht, Farbharmonie, Typografie, Lesbarkeit, Call-to-Action Staerke. 5 konkrete Verbesserungsvorschlaege. Score 1-10.',
        'data_keys' => ['feedback_history'],
        'credits' => 5,
        'niche_keywords' => ['design', 'feedback', 'verbesserung', 'gestaltung'],
    ],

    // ═══════════════════════════════════════════════════
    // GESUNDHEIT & WOHLBEFINDEN (4 Tools: 3 static, 1 KI)
    // ═══════════════════════════════════════════════════

    [
        'id' => 'sleep_optimizer',
        'title' => 'Schlaf-Optimierer',
        'description' => 'Schlafenszeit tracken → Schlafzyklen + optimale Einschlafzeit',
        'category' => 'gesundheit',
        'tool_type' => 'static',
        'prompt_hint' => 'Eingabe: Einschlafzeit + Aufwachzeit. Berechnet Schlafzyklen (je 90 Min). Empfiehlt optimale Einschlafzeit. 7-Tage-Trend Chart. Schlaf-Score (Dauer + Konsistenz). Tipps fuer besseren Schlaf (statisch, 10 Tipps rotierend).',
        'data_keys' => ['sleep_log', 'preferences'],
        'credits' => 3,
        'niche_keywords' => ['schlaf', 'erholung', 'gesundheit', 'routine'],
    ],
    [
        'id' => 'meditation_tracker',
        'title' => 'Meditations-Tracker',
        'description' => 'Minuten tracken mit wachsendem Baum und Meilensteinen',
        'category' => 'gesundheit',
        'tool_type' => 'static',
        'prompt_hint' => 'Timer-Funktion (Meditation starten/stoppen). Oder manuell Minuten eintragen. Gesamtminuten-Zaehler. Visueller Baum der mit Minuten "waechst" (CSS-Animation, 5 Stufen). Meilensteine: 100/500/1000/5000 Min. Streak-Zaehler.',
        'data_keys' => ['meditation_log', 'total_minutes', 'streak'],
        'credits' => 3,
        'niche_keywords' => ['meditation', 'achtsamkeit', 'ruhe', 'mindfulness'],
    ],
    [
        'id' => 'mood_tracker',
        'title' => 'Stimmungs-Barometer',
        'description' => 'Taegliche Stimmung mit Emoji-Skala und Wochen-Trend',
        'category' => 'gesundheit',
        'tool_type' => 'static',
        'prompt_hint' => '5 Emoji-Buttons fuer Stimmung (1-5). Optionale Notiz. Tageszeit (Morgen/Mittag/Abend). 7-Tage und 30-Tage Trend als Linien-Chart. Durchschnitt pro Wochentag. Haeufigste Stimmung hervorheben.',
        'data_keys' => ['mood_entries', 'notes'],
        'credits' => 3,
        'niche_keywords' => ['stimmung', 'gefuehle', 'wohlbefinden', 'mental health'],
    ],
    [
        'id' => 'symptom_pattern_ai',
        'title' => 'KI Symptom-Muster-Erkennung',
        'description' => 'Symptome taeglich tracken → KI erkennt Zusammenhaenge',
        'category' => 'gesundheit',
        'tool_type' => 'ki_powered',
        'prompt_hint' => 'Taegliches Check-in: Schlaf (1-10), Energie (1-10), Kopfschmerz (ja/nein), Verdauung (1-10), Stimmung (1-10), Bewegung (Min). Nach 14+ Eintraegen: KI analysiert Korrelationen. Z.B. "An Tagen mit <6h Schlaf 3x haeufiger Kopfschmerz". Disclaimer: Kein Ersatz fuer aerztliche Diagnose.',
        'data_keys' => ['daily_checkins', 'ai_patterns'],
        'credits' => 5,
        'niche_keywords' => ['symptome', 'gesundheit', 'muster', 'koerper', 'tracking'],
    ],

    // ═══════════════════════════════════════════════════
    // LERNEN & PRODUKTIVITAET (4 Tools: 3 static, 1 KI)
    // ═══════════════════════════════════════════════════

    [
        'id' => 'pomodoro_focus',
        'title' => 'Fokus-Timer (Pomodoro)',
        'description' => '25-Min Fokus-Bloecke mit Pausen und Tages-Statistik',
        'category' => 'produktivitaet',
        'tool_type' => 'static',
        'prompt_hint' => 'Timer: 25 Min Fokus → 5 Min Pause → nach 4 Runden 15 Min Pause. Visueller Countdown-Kreis. Sound bei Ende. Tages-Zaehler (Pomodoros geschafft). Wochen-Statistik. Aufgabe pro Pomodoro eintragen optional. Zeiten konfigurierbar.',
        'data_keys' => ['pomodoro_log', 'settings', 'daily_count'],
        'credits' => 3,
        'niche_keywords' => ['pomodoro', 'fokus', 'konzentration', 'timer', 'produktiv'],
    ],
    [
        'id' => 'eisenhower_matrix',
        'title' => 'Eisenhower-Matrix Planer',
        'description' => 'Aufgaben in Wichtig/Dringend-Matrix einordnen',
        'category' => 'produktivitaet',
        'tool_type' => 'static',
        'prompt_hint' => '4-Quadranten Layout: Wichtig+Dringend (SOFORT), Wichtig+Nicht-Dringend (PLANEN), Nicht-Wichtig+Dringend (DELEGIEREN), Nicht-Wichtig+Nicht-Dringend (ELIMINIEREN). Drag-Drop zwischen Quadranten. Checkboxen zum Abhaken. Farbcodierung.',
        'data_keys' => ['tasks', 'completed'],
        'credits' => 3,
        'niche_keywords' => ['eisenhower', 'prioritaeten', 'matrix', 'aufgaben', 'zeitmanagement'],
    ],
    [
        'id' => 'weekly_planner',
        'title' => 'Zeitblock-Wochenplaner',
        'description' => 'Woche visuell in Zeitbloecke einteilen mit Farbkategorien',
        'category' => 'produktivitaet',
        'tool_type' => 'static',
        'prompt_hint' => 'Wochenansicht Mo-So, 6-22 Uhr in 30-Min-Bloecken. Zeitbloecke anlegen mit Titel + Farbe (Arbeit/Sport/Freizeit/Lernen/Admin). Drag zum Verlaengern. Vorlagen speichern. Kopiere letzte Woche. Gesamt-Stunden pro Kategorie anzeigen.',
        'data_keys' => ['weekly_blocks', 'templates', 'categories'],
        'credits' => 3,
        'niche_keywords' => ['zeitplan', 'woche', 'bloecke', 'kalender', 'routine'],
    ],
    [
        'id' => 'flashcard_ai',
        'title' => 'KI-Lernkarten Generator',
        'description' => 'Kursinhalt eingeben → KI erstellt Lernkarten mit Spaced Repetition',
        'category' => 'produktivitaet',
        'tool_type' => 'ki_powered',
        'prompt_hint' => 'Eingabe: Thema oder Text. KI generiert Frage-Antwort-Karten. Karten durchgehen mit Flip-Animation. Spaced Repetition: Karten die falsch beantwortet werden kommen haeufiger. Fortschritt pro Kartensatz. Score-System.',
        'data_keys' => ['card_decks', 'review_schedule', 'scores'],
        'credits' => 5,
        'niche_keywords' => ['lernen', 'lernkarten', 'flashcards', 'wissen', 'bildung'],
    ],
];
