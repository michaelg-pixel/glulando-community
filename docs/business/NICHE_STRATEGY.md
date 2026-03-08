# 🎯 Nischen-Strategie — Branchen-basierte Member-Oberfläche

## Grundprinzip

Der Admin wählt bei der Registrierung seine Nische.
Die Plattform konfiguriert automatisch welche Features
für Members sichtbar und nutzbar sind.

**Nicht der Member entscheidet was er sieht —
der Coach entscheidet das durch seine Nischenwahl.**

---

## Nischen-Auswahl beim Admin-Onboarding

```
Schritt 1 — "Was ist deine Nische?"

  🏋️ Fitness & Sport
  🥗 Ernährung & Gesundheit
  💼 Business & Online Marketing
  🧘 Mindfulness & Persönlichkeitsentwicklung
  📱 Social Media & Content Creation
  💰 Finanzen & Investieren
  ✏️ Eigene Nische (freies Textfeld)
```

---

## Member-Oberfläche nach Nische

### 🏋️ Fitness & Sport

```
SICHTBAR für Member:
  ✅ KI-Coach (persönliche Trainingspläne)
  ✅ Videokurse des Coaches ansehen
  ✅ Webinare besuchen
  ✅ Gruppencoaching-Räume
  ✅ 1:1 Coaching buchen
  ✅ Community Feed

AUSGEBLENDET:
  ❌ Kurse erstellen
  ❌ Webinar produzieren
  ❌ VSL Generator
  ❌ Business-Tools
```

### 🥗 Ernährung & Gesundheit

```
SICHTBAR:
  ✅ KI-Coach (Ernährungspläne, Rezepte)
  ✅ Videokurse
  ✅ Webinare
  ✅ Community Feed

AUSGEBLENDET:
  ❌ Alle Creator-Tools
```

### 💼 Business & Online Marketing

```
SICHTBAR:
  ✅ KI-Coach (Business-Strategie, Marketing)
  ✅ Videokurse
  ✅ Webinare
  ✅ VSL Generator (optional durch Admin aktivierbar)
  ✅ Mini-Kurs erstellen (optional durch Admin aktivierbar)
  ✅ ContentFlow
  ✅ Community Feed

BEGRÜNDUNG:
  Members in dieser Nische wollen oft selbst Content erstellen
  und ihr eigenes Business aufbauen — Creator-Tools sind hier sinnvoll
```

### 🧘 Mindfulness & Persönlichkeitsentwicklung

```
SICHTBAR:
  ✅ KI-Coach (Reflexion, Meditation, Tagebuch-Analyse)
  ✅ Videokurse
  ✅ Webinare
  ✅ Gruppencoaching
  ✅ Community Feed

AUSGEBLENDET:
  ❌ Business- und Creator-Tools
```

---

## Credit-intensive Features pro Nische

Features die in der jeweiligen Nische täglich Credits verbrauchen
und damit den Haupt-Umsatz treiben.

### 🏋️ Fitness

| Feature | Credits | Nutzungsfrequenz |
|---|---|---|
| Persönlicher Trainingsplan erstellen | 3 | wöchentlich |
| Plan anpassen (KI analysiert Fortschritt) | 2 | wöchentlich |
| Fortschrittsanalyse mit KI-Feedback | 2 | wöchentlich |
| Körperfoto → KI-Analyse | 5 | monatlich |
| 12-Wochen Wettkampf-Vorbereitung | 8 | einmalig |
| Fragen zur Videolektion | 1-2 | pro Lektion |

### 🥗 Ernährung & Gesundheit

| Feature | Credits | Nutzungsfrequenz |
|---|---|---|
| Wochenernährungsplan (7 Tage) | 4 | wöchentlich |
| Einkaufsliste generieren | 1 | wöchentlich |
| Rezept aus Kühlschrankinhalt | 2 | täglich möglich |
| Kalorien-Analyse per Foto | 3 | täglich möglich |
| Allergie-angepasster Plan | 4 | wöchentlich |

**Stärkstes Nische für tägliche Credits** —
Members können täglich Rezepte und Pläne generieren.

### 💼 Business & Online Marketing

| Feature | Credits | Nutzungsfrequenz |
|---|---|---|
| Nischen-Analyse | 3 | einmalig |
| YouTube-Skript | 4 | wöchentlich |
| Etsy-Listing komplett | 3 | wöchentlich |
| Instagram Monatsplan | 3 | monatlich |
| Salespage generieren | 2 | bei Bedarf |

### 🧘 Mindfulness & Persönlichkeitsentwicklung

| Feature | Credits | Nutzungsfrequenz |
|---|---|---|
| Persönliche Morgenroutine erstellen | 3 | einmalig |
| Geführte Meditation generieren | 5 | wöchentlich |
| Tagebuch-Analyse (KI liest Einträge) | 4 | wöchentlich |
| 90-Tage Mindset-Plan | 8 | einmalig |
| Wöchentlicher Reflection-Report | 2 | wöchentlich |

**Besonders stark:** Tagebuch-Funktion.
Member schreibt täglich → KI analysiert Muster → kostet Credits →
hochpersönlich und praktisch unkündbar.

---

## Technische Umsetzung

```
webapps.niche → steuert Member-Frontend-Module

Mapping in member-pages.js:
  fitness       → zeigt: KI, Kurse, Webinare, Gruppen, Booking
  nutrition     → zeigt: KI, Kurse, Webinare, Feed
  business      → zeigt: KI, Kurse, Webinare, Creator-Tools, ContentFlow
  mindfulness   → zeigt: KI, Kurse, Webinare, Gruppen, Feed
  social_media  → zeigt: KI, Kurse, Webinare, ContentFlow
  finance       → zeigt: KI, Kurse, Webinare, Feed
  default       → zeigt: KI, Kurse, Webinare, Feed
```

---

## Nischen-Prompt Integration

Jede Nische hat einen eigenen System-Prompt für den KI-Coach.
Implementiert in: `src/services/NichePromptService.php`

Prompt-Schichten:
```
1. Base-Prompt       → Rolle + App-Name
2. Nischen-Prompt    → Zielgruppe, Erstfragen, Grenzen  ← NichePromptService
3. Custom Skills     → Admin-definierte Regeln
4. Agent-Tools       → aktive Integrationen
5. Coach Memory      → persistentes Gedächtnis des Members
6. RAG-Kontext       → Wissensdatenbank des Coaches
```
