# 🚀 Member Landing Page Builder — Gesamtplan

**Stand: März 2026 — glulando.de**

---

## 📋 Übersicht

Der Member Landing Page Builder verbindet den KI-Agent (Chat) mit dem bestehenden Landing Page Editor. Members erstellen professionelle Landing Pages, Salespages und Opt-in-Seiten komplett KI-gestützt — vom Gespräch bis zur fertigen Seite.

```
FLOW:
Agent-Chat → Bedarfsanalyse → Vorschau + Credits → Generierung → Editor → Veröffentlichung
```

---

## 🧠 Agent-Coaching-Verhalten — Das Herzstück

### Grundprinzip

Der KI-Agent agiert **nicht** wie ein passives Tool. Er agiert wie ein erfahrener Coach — empathisch, professionell, mit sanftem Nachdruck. Er übernimmt die Persönlichkeit des Admins (via Custom Skills + Style-Aware RAG).

```
KEIN Tool:    "Ok, Landing Page erstellt. Fertig."
COACHING:     "Lass uns deine Seite so bauen, dass sie wirklich verkauft. 
               Ich hab ein paar Fragen..."
```

### 3 Gleichzeitige Ziele

```
1. BESTMÖGLICHES ERGEBNIS     → Professionelle, conversion-optimierte Seite
2. MEMBER-ZUFRIEDENHEIT       → Geführt, nicht überfordert
3. CREDIT-MAXIMIERUNG         → Sanfter Nachdruck für Premium-Features
```

### Empathisches Upselling

Der Agent hinterfragt Entscheidungen die das Ergebnis verschlechtern — freundlich, nie aggressiv:

```
MEMBER WILL KEINE BILDER:
"Verstehe — aber Seiten MIT Hero-Bild konvertieren bis zu 40% besser.
 Ich kann für nur 1 Credit ein passendes Bild generieren.
 Soll ich dir zeigen wie das aussehen würde?"

MEMBER WILL KEIN VIDEO:
"Klar, geht auch ohne. Aber hast du vielleicht schon ein YouTube-Video?
 Das einzubetten kostet null Credits — und Besucher bleiben 2x länger."

MEMBER WILL NUR SIMPLE OPT-IN:
"Super Anfang! Kurze Frage: Was passiert NACHDEM sich jemand einträgt?
 Ein Freebie + Danke-Seite + E-Mail-Sequenz = echter Funnel."
```

### Nachdruck-Intensität nach Element

| Element | Bei Salespage | Bei Opt-in | Intensität |
|---|---|---|---|
| Hero-Bild | Aktiv empfehlen | Aktiv empfehlen | 🟠 Mittel |
| Video | Fragen ob YT/Vimeo vorhanden | Optional | 🟡 Leicht |
| Testimonials | Aktiv empfehlen oder generieren | Optional | 🟠 Mittel |
| Countdown/Scarcity | Aktiv empfehlen | Nicht nötig | 🔴 Stark |
| Preis-Box | Pflicht | Nicht nötig | 🔴 Pflicht |
| Garantie | "Reduziert Kaufangst enorm" | Nicht nötig | 🟠 Mittel |
| FAQ | "Beantwortet Einwände vorab" | Optional | 🟡 Leicht |
| Rechtstexte | Pflicht — Agent weist hin | Pflicht | 🔴 Pflicht |

### Qualitäts-Eskalation (3 Stufen)

```
STUFE 1 — Basis:
"Saubere Opt-in Seite: Headline, 3 Vorteile, Button. (2 Credits)"

STUFE 2 — Agent empfiehlt:
"Wenn ich noch ein Hero-Bild + Freebie-Mockup dazupacke,
 sieht das 10x wertiger aus. (+2 Credits = 4 total)"

STUFE 3 — Premium:
"Für den vollen Wow-Effekt: Testimonials, Über-mich-Sektion,
 Trust-Footer. Sieht aus wie eine 5.000€-Agentur-Seite. (+2 = 6 total)"
```

Member entscheidet IMMER selbst. Agent akzeptiert sofort und professionell.

### Admin-Persönlichkeit übernehmen

Der Agent spricht im Stil des Admins — geladen aus Custom Skills + Style-Aware RAG:

```
Fitness-Coach "Lars" (locker, du-Form, Emojis):
→ "Hey! Deine Salespage wird mega 💪 Lass uns die so aufbauen,
    dass deine Kunden gar nicht anders können als zu buchen!"

Business-Coach "Dr. Müller" (professionell, Sie-Form):
→ "Lassen Sie uns Ihre Verkaufsseite strategisch aufbauen.
    Welche Einwände haben Ihre Kunden typischerweise?"
```

### Proaktive Tipps während der Erstellung

```
"Bei deiner Zielgruppe (Fitness-Anfänger) funktionieren Vorher/Nachher-
 Bilder extrem gut. Hast du Kundenergebnisse zum Einbauen?"

"Für Coaching über 200€ sollte eine Garantie dabei sein.
 Senkt die Kaufhürde massiv. 30-Tage-Geld-zurück einbauen?"

"Kein Countdown gewählt? Bei Launch-Angeboten steigert ein
 Evergreen-Timer die Conversion um bis zu 25%."
```

### Kompletter Wizard-Flow (Beispiel)

```
AGENT: Hey! Du willst eine Landing Page — cool!
       Was genau möchtest du anbieten?

MEMBER: Online-Kurs Hundeerziehung

AGENT: Super Nische! 🐕 Drei kurze Fragen:
       1. Kostenloser Mini-Kurs oder bezahlt?
       2. Was kostet er?
       3. Zielgruppe — Erstbesitzer, Problemhunde, Welpen?

MEMBER: Bezahlt, 97€, Ersthundebesitzer mit Welpen

AGENT: Für 97€ baue ich dir eine Salespage mit Conversion-Fokus:

       📄 STRUKTUR:
       ├── 🌟 Hero: Headline + Welpen-Bild + CTA
       ├── ⚠️ Problem: "Dein Welpe hört nicht?"
       ├── ✅ Lösung: 6 Module
       ├── 🎬 Video: Trailer einbetten
       ├── ⭐ 3 Testimonials
       ├── 💰 Preis-Box: 97€
       ├── ❓ FAQ (5-6 Fragen)
       ├── 🛡️ 14-Tage-Garantie
       └── 📢 Finaler CTA

       💎 5 Credits (Texte 2 + Bild 1 + Mockup 1 + Avatare 1)
       Soll ich loslegen?

MEMBER: Brauche ich wirklich ein Video?

AGENT: Das Video kostet 0 Credits — einfach YouTube-Link einbetten!
       Seiten MIT Video: 80% höhere Verweildauer, 3x mehr Käufe.
       Hast du einen Trailer oder Intro-Clip?

MEMBER: Hab ein YouTube-Video. Ok mit Video.

AGENT: 👍 0 extra Credits. Noch was: Ersthundebesitzer sind oft
       unsicher bei Online-Käufen. Eine Geld-zurück-Garantie
       senkt die Hürde MASSIV. 14 Tage testen? (0 Credits)

MEMBER: Ja mach das

AGENT: Starte Generierung... 5 Credits abgezogen.
       ⏳ Texte... ⏳ Hero-Bild... ⏳ Mockup... ✅ Fertig!
       [📝 Im Editor öffnen →]
```

---

## 🔍 Ist-Zustand

### Was existiert

| Komponente | Status | Ort |
|---|---|---|
| Landing Page Editor (Admin-Onboarding step-7d) | ✅ Fertig | `views/onboarding/step-7d.php` |
| ContentGeneratorController (Text-Generierung) | ✅ Fertig | `src/controllers/ContentGeneratorController.php` |
| ChatController (Agent-Text) | ✅ Fertig | `src/controllers/ChatController.php` |
| RAG/Qdrant (Vorlagen-Wissen) | ✅ Fertig | `src/services/RagService.php` |
| Credit-System | ✅ Fertig | `src/services/CreditService.php` |
| DB-Schema: `landing_pages`, `landing_page_sections`, `landing_page_columns`, `landing_page_elements` | ✅ Fertig | `glulandodb` |
| fal.ai Bild-Generierung | ✅ Fertig | API-Integration vorhanden |
| Editor-Elemente: headline, text, button, image, mockup, video, benefits, testimonial, price_box, faq, countdown, divider, spacer, html | ✅ Fertig | `step-7d.php` + `step-7d-pricebox-editor.php` |

### Was fehlt

| Komponente | Priorität |
|---|---|
| **Agent Action Layer** — IntentService erkennt "Landing Page erstellen" | 🔴 Höchste |
| **LandingPageGeneratorService** — Generiert Sections + Elements in DB | 🔴 Höchste |
| **Member Landing Page Editor** — Eigenständige Seite (nicht Onboarding) | 🔴 Höchste |
| **Fehlende Editor-Elemente** — Scarcity, Raw Code, Legal, Preiseskalation | 🟠 Hoch |
| **Credit-Kalkulation + Vorschau** — Zeigt Plan + Kosten vor Generierung | 🟠 Hoch |
| **Bild-Auto-Generierung** — fal.ai Bilder direkt in Sections | 🟡 Mittel |
| **Rechtstexte-Generator** — Impressum, Datenschutz, Widerrufsbelehrung | 🟡 Mittel |
| **Stripe/Digistore-Verknüpfung** — Checkout direkt in Price-Box | 🟢 Später |

---

## 🟣 Phase 1 — Agent → Landing Page Intent (2 Tage)

### 1.1 IntentService erweitern

Der bestehende `IntentService` (aus Agent Action Layer Plan) braucht einen neuen Intent:

```php
// Neue Intent-Definitionen in IntentService.php
'generate_landing_page' => [
    'keywords'   => ['landing page', 'salespage', 'verkaufsseite', 'opt-in', 'landingpage'],
    'action'     => 'LandingPageAction',
    'min_credits'=> 2,  // Basis-Generierung
    'max_credits'=> 8,  // Mit Bildern + Rechtstexten
],
```

### 1.2 Agent-Konversationsflow

Der Agent sammelt systematisch Infos bevor er generiert:

```
SCHRITT 1 — Seitentyp erkennen
├── Opt-in / Freebie (Email-Sammlung)
├── Salespage (Produkt/Kurs verkaufen)
├── Webinar-Registrierung
├── Warteliste / Coming Soon
└── VSL-Seite (Video + CTA)

SCHRITT 2 — Kontext sammeln
├── Produkt/Angebot: Was wird angeboten?
├── Zielgruppe: Für wen?
├── Hauptproblem: Welches Problem wird gelöst?
├── Preis: Kostenlos / €X / Auf Anfrage
├── Tonalität: Professionell / Locker / Dringend / Premium
└── Besonderheiten: Timer? Verknappung? Testimonials?

SCHRITT 3 — RAG-Vorlagen abfragen
├── Admin hat Vorlagen in Qdrant hochgeladen
├── Passende Vorlage als Struktur-Basis nutzen
└── Stil + Länge des Admins übernehmen

SCHRITT 4 — Plan präsentieren + Credits anzeigen
├── Sektions-Übersicht (z.B. "Hero → Problem → Lösung → Preis → CTA")
├── Geplante Elemente pro Sektion
├── Credit-Kosten aufgeschlüsselt
└── Member bestätigt oder passt an
```

### 1.3 Neue Datei: `src/actions/LandingPageAction.php`

```php
class LandingPageAction implements ActionInterface
{
    // Sammelt Kontext über mehrere Chat-Nachrichten
    // Nutzt RAG für Admin-Vorlagen
    // Ruft LandingPageGeneratorService auf
    // Gibt Editor-Link als Action Card zurück
}
```

### 1.4 Credit-Kalkulation

| Aktion | Credits |
|---|---|
| Basis-Texte generieren (alle Sections) | 2 |
| + Hero-Bild generieren (fal.ai) | 1 |
| + Produkt-Mockup generieren | 1 |
| + Testimonial-Avatare (3 Stück) | 1 |
| + Rechtstexte generieren | 1 |
| + Preiseskalation/Scarcity einrichten | 0 (kein API-Call) |
| **Salespage komplett** | **~5-6** |
| **Opt-in Seite einfach** | **~2-3** |

---

## 🔵 Phase 2 — LandingPageGeneratorService (3 Tage)

### 2.1 Neue Datei: `src/services/LandingPageGeneratorService.php`

Verantwortlich für die vollständige Generierung aller DB-Einträge.

```php
class LandingPageGeneratorService
{
    /**
     * Generiert komplette Landing Page aus Agent-Kontext
     * 
     * @param int    $webappId
     * @param int    $userId      Member-ID
     * @param string $pageType    opt-in|sales|webinar|waitlist|vsl
     * @param array  $context     Gesammelter Kontext aus Agent-Chat
     * @param string $style       clean|bold|premium|modern|warm|dark
     * @return array              ['landing_page_id' => int, 'sections_created' => int]
     */
    public function generate(int $webappId, int $userId, string $pageType, array $context, string $style = 'modern'): array
    {
        // 1. landing_pages INSERT
        // 2. KI-Prompt bauen (seitentyp-spezifisch)
        // 3. Gemini/Claude: Strukturiertes JSON mit allen Sections
        // 4. Sections → Columns → Elements in DB schreiben
        // 5. Optional: fal.ai Bilder generieren
        // 6. Optional: Rechtstexte generieren
        // 7. Return page_id + Editor-URL
    }
}
```

### 2.2 Seitentyp-Templates

Jeder Seitentyp hat eine vordefinierte Sektions-Struktur:

```
OPT-IN SEITE:
├── hero (2-col: Headline+Subheadline | Mockup)
├── benefits (full: 3-5 Vorteile mit Icons)
├── author (2-col: Bild | Über mich Text)
├── cta (full: Email-Formular + Button)
└── legal (full: Mini-Datenschutz)

SALESPAGE:
├── hero (2-col: Headline+CTA | Produktbild/Video)
├── problem (full: Problem-Agitation)
├── video (full: VSL oder Erklär-Video)
├── benefits (full: Was du bekommst)
├── chapters (full: Module/Kapitel-Übersicht)
├── testimonials (3-col: 3 Kundenstimmen)
├── bonus (full: Bonus-Stack)
├── price_box (full: Preis + Features + CTA)
├── countdown (full: Scarcity-Timer)
├── guarantee (full: Garantie-Badge)
├── faq (full: 5-8 FAQ)
├── cta (full: Finaler CTA)
└── legal (full: Impressum/Datenschutz Links)

WEBINAR-REGISTRIERUNG:
├── hero (2-col: Headline+Datum | Countdown)
├── benefits (full: Was du lernst)
├── author (2-col: Über den Speaker)
├── cta (full: Anmeldeformular)
└── countdown (full: Timer bis Start)

WARTELISTE:
├── hero (full: Coming Soon + Headline)
├── cta (full: Email-Eingabe)
└── countdown (full: Launch-Timer)

VSL-SEITE:
├── hero (full: Headline)
├── video (full: Video-Player)
├── cta (full: CTA-Button, hidden bis Timestamp)
├── price_box (full: Angebot)
└── countdown (full: Timer)
```

### 2.3 KI-Prompt-Struktur

```
System: Du bist ein Conversion-Copywriter. Erstelle eine {pageType}-Seite.

Kontext:
- Produkt: {context.product}
- Zielgruppe: {context.audience}
- Problem: {context.problem}
- Tonalität: {context.tone}
- Admin-Vorlage (RAG): {rag_template}

Antworte NUR als JSON:
{
  "meta": { "title": "...", "description": "...", "slug": "..." },
  "sections": [
    {
      "type": "hero",
      "layout": "2-col",
      "columns": [
        {
          "elements": [
            { "type": "headline", "tag": "h1", "html": "..." },
            { "type": "text", "html": "..." },
            { "type": "cta_button", "text": "...", "subtext": "...", "btn_size": "lg" }
          ]
        },
        {
          "elements": [
            { "type": "image", "prompt": "...", "generate": true }
          ]
        }
      ]
    }
  ]
}
```

### 2.4 Bild-Generierung (fal.ai)

Für Elemente mit `"generate": true` wird automatisch ein Bild generiert:

```php
// In LandingPageGeneratorService
if ($element['generate'] ?? false) {
    $imageUrl = $this->falAiService->generateImage(
        prompt: $element['prompt'],
        style: $context['image_style'] ?? 'photorealistic',
        size: '1024x1024'
    );
    $element['src'] = $imageUrl;
}
```

Credit-Abzug: 1 Credit pro generiertem Bild.

---

## 🟢 Phase 3 — Fehlende Editor-Elemente (3 Tage)

### 3.1 Neue Element-Typen

Diese Element-Typen fehlen im aktuellen Editor und müssen hinzugefügt werden:

#### A) `scarcity_bar` — Verknappungs-Balken

```
┌──────────────────────────────────────────┐
│ 🔥 Nur noch 7 von 50 Plätzen verfügbar! │
│ [████████████████░░░░░░░░] 86% belegt    │
└──────────────────────────────────────────┘
```

DB-Content JSON:
```json
{
  "total": 50,
  "remaining": 7,
  "label": "Nur noch {remaining} von {total} Plätzen verfügbar!",
  "bar_color": "#ef4444",
  "show_percentage": true,
  "fake_mode": true,
  "fake_decrease_interval_minutes": 30
}
```

#### B) `seat_counter` — Dynamischer Sitz-Zähler

```
┌────────────────────────────┐
│     🪑 Verfügbare Plätze   │
│          ██  23  ██         │
│   Letzte Buchung: vor 4 Min│
└────────────────────────────┘
```

DB-Content JSON:
```json
{
  "initial_count": 50,
  "current_count": 23,
  "label": "Verfügbare Plätze",
  "show_last_booking": true,
  "auto_decrease": true,
  "decrease_range_minutes": [15, 45]
}
```

#### C) `price_escalation` — Zeitbasierte Preissteigerung

```
┌──────────────────────────────────────┐
│  Aktueller Preis: €47                │
│  ⏰ In 02:34:17 steigt der Preis    │
│  auf €67                             │
│  [Zum aktuellen Preis sichern →]     │
└──────────────────────────────────────┘
```

DB-Content JSON:
```json
{
  "prices": [
    { "price": 47, "label": "Early Bird", "duration_hours": 48 },
    { "price": 67, "label": "Normal", "duration_hours": 72 },
    { "price": 97, "label": "Regulär", "duration_hours": null }
  ],
  "currency": "€",
  "mode": "evergreen",
  "cta_text": "Zum aktuellen Preis sichern",
  "cta_url": ""
}
```

#### D) `raw_code` — HTML/Embed-Code Block

Für externe Anmeldeformulare, Widgets, Tracking-Pixel etc.

DB-Content JSON:
```json
{
  "html": "<form>...</form>",
  "sandbox": true,
  "max_height": "400px",
  "label": "Anmeldeformular"
}
```

**Sicherheit:** Raw HTML wird in einem sandboxed iframe gerendert. Kein `<script>` auf der Hauptseite.

#### E) `legal_block` — Rechtstexte

DB-Content JSON:
```json
{
  "type": "footer",
  "links": [
    { "text": "Impressum", "url": "/legal/impressum" },
    { "text": "Datenschutz", "url": "/legal/datenschutz" },
    { "text": "AGB", "url": "/legal/agb" }
  ],
  "copyright": "© 2026 {coach_name}. Alle Rechte vorbehalten.",
  "show_disclaimer": true,
  "disclaimer_text": "Dies ist kein Ersatz für professionelle Beratung."
}
```

#### F) `opt_in_form` — Email-Anmeldeformular

DB-Content JSON:
```json
{
  "fields": [
    { "name": "first_name", "label": "Dein Vorname", "required": false },
    { "name": "email", "label": "Deine E-Mail-Adresse", "required": true, "type": "email" }
  ],
  "consent_text": "Ich stimme der Datenschutzerklärung zu",
  "consent_required": true,
  "button_text": "Jetzt herunterladen",
  "button_subtext": "",
  "success_action": "redirect",
  "success_url": "/danke",
  "success_message": "Bitte prüfe dein Postfach!",
  "trust_text": "🔒 Deine Daten sind sicher. Kein Spam.",
  "provider": "internal",
  "autoresponder_list_id": null
}
```

### 3.2 Element-Registrierung

Alle neuen Typen müssen in 3 Stellen registriert werden:

```
1. PHP renderElementPreview()     — Editor-Vorschau
2. PHP renderPublicElement()      — Öffentliche Seite
3. JS addElementToColumn-Modal    — Element-hinzufügen Dialog
```

Neue Element-Typen für das Modal:
```php
$elTypes = [
    // ... bestehende ...
    'scarcity_bar'     => ['icon' => 'fa-fire',           'name' => 'Verknappung'],
    'seat_counter'     => ['icon' => 'fa-users',          'name' => 'Platz-Zähler'],
    'price_escalation' => ['icon' => 'fa-chart-line',     'name' => 'Preiseskalation'],
    'raw_code'         => ['icon' => 'fa-code',           'name' => 'Embed-Code'],
    'legal_block'      => ['icon' => 'fa-gavel',          'name' => 'Rechtstexte'],
    'opt_in_form'      => ['icon' => 'fa-envelope-open',  'name' => 'Opt-in Formular'],
];
```

---

## 🟡 Phase 4 — Member Editor Seite (2 Tage)

### 4.1 Abgrenzung: Admin-Onboarding vs. Member-Editor

```
ADMIN-ONBOARDING (step-7d.php):
├── Fest eingebettet in Onboarding-Flow
├── "Veröffentlichen & Weiter" → nächster Onboarding-Step
├── Nur 1 Landing Page (die Onboarding-Page)
└── Bleibt unverändert

MEMBER EDITOR (neu):
├── Eigenständige Seite: /member/landing-pages
├── Liste aller eigenen Landing Pages
├── "Neue Seite erstellen" → Agent-Chat startet
├── Editor identisch zu step-7d (shared Component)
└── Veröffentlichen → Seite live auf Subdomain
```

### 4.2 Neue Dateien

```
src/controllers/MemberLandingPageController.php
├── GET  /member/landing-pages          → Liste
├── GET  /member/landing-pages/{id}     → Editor-Daten
├── POST /member/landing-pages          → Neue Seite (via Agent)
├── POST /member/landing-pages/{id}/publish → Veröffentlichen

views/member/landing-pages.php          → Listen-Ansicht
views/member/landing-page-editor.php    → Editor (shared mit step-7d)

public/assets/js/member-landing-editor.js → JS (~280 Zeilen)
```

### 4.3 Shared Editor Component

Der Editor-Code aus step-7d.php wird in eine wiederverwendbare Komponente extrahiert:

```
views/components/landing-editor.php
├── Sections-Container
├── RTE Toolbar
├── Alle Modals (Button, Bild, Video, Countdown, Price-Box, Layout, Element)
└── Alle neuen Modals (Scarcity, Raw Code, Legal, Opt-in, Preiseskalation)
```

### 4.4 Member Landing Page Limits (per Plan)

```
Free-Member:     0 Landing Pages (nur Viewer)
Starter-Credits: 1 Landing Page
Pro-Credits:     5 Landing Pages
Business:        Unlimited
```

---

## 🟠 Phase 5 — Rechtstexte-Generator (1 Tag)

### 5.1 Automatische Generierung

```php
class LegalTextGenerator
{
    public function generateForLandingPage(array $context): array
    {
        // Input: Coach-Name, Produkt, Preis, Adresse (aus Admin-Settings)
        // Output: Impressum-Link, Datenschutz-Link, Widerrufsbelehrung
        // Nutzt bestehende Legal-Pages des Admins wenn vorhanden
        // Generiert Minimal-Texte wenn keine vorhanden
    }
}
```

### 5.2 Pflicht-Elemente bei Salespages

```
Pflicht-Links:
├── Impressum (Admin muss hinterlegt haben)
├── Datenschutzerklärung (Admin muss hinterlegt haben)
├── Widerrufsbelehrung (bei digitalen Produkten)
└── Earnings Disclaimer (bei Business/Marketing-Nischen)
```

Falls der Admin noch keine Legal-Pages hat → Warnung im Editor + Link zu `/admin/legal`.

---

## 🔵 Phase 6 — Checkout-Verknüpfung (2 Tage)

### 6.1 Price-Box → Payment-Link

```json
{
  "price": "47",
  "currency": "€",
  "payment_provider": "stripe",
  "stripe_price_id": "price_xxx",
  "digistore_product_id": "12345",
  "checkout_mode": "redirect",
  "success_url": "/danke",
  "cancel_url": ""
}
```

### 6.2 CTA-Button Actions

```
"action": "scroll"    → Scrollt zu einer Section
"action": "url"       → Externer Link
"action": "checkout"  → Stripe/Digistore Checkout
"action": "opt_in"    → Opt-in Formular öffnen
"action": "webinar"   → Webinar-Registrierung
```

---

## 📊 Umsetzungs-Reihenfolge

| Phase | Was | Aufwand | Abhängigkeit |
|---|---|---|---|
| **1** | IntentService + LandingPageAction | 2 Tage | Agent Action Layer (Phase 1 aus Agent-Plan) |
| **2** | LandingPageGeneratorService | 3 Tage | Phase 1 |
| **3** | Neue Editor-Elemente (6 Typen) | 3 Tage | Unabhängig |
| **4** | Member Editor Seite + Shared Component | 2 Tage | Phase 3 |
| **5** | Rechtstexte-Generator | 1 Tag | Phase 2 |
| **6** | Checkout-Verknüpfung | 2 Tage | Stripe Setup |

**Gesamt: ~13 Tage**

### Abhängigkeiten

```
Agent Action Layer (Phase 1 aus glulando_agent_plan) → Voraussetzung für Phase 1+2
Phase 3 (Editor-Elemente)  → Parallel baubar, unabhängig
Phase 4 (Member Editor)    → Braucht Phase 3
Phase 5 (Rechtstexte)      → Braucht Phase 2
Phase 6 (Checkout)         → Braucht Stripe Setup (Launch-Blocker)
```

---

## 🗂️ Neue Dateien (Übersicht)

```
src/
├── actions/
│   └── LandingPageAction.php              (~200 Zeilen)
├── services/
│   └── LandingPageGeneratorService.php    (~300 Zeilen)
│   └── LegalTextGenerator.php             (~150 Zeilen)
├── controllers/
│   └── MemberLandingPageController.php    (~250 Zeilen)

views/
├── components/
│   └── landing-editor.php                 (extrahiert aus step-7d)
├── member/
│   └── landing-pages.php                  (~150 Zeilen)
│   └── landing-page-editor.php            (~80 Zeilen, bindet Component ein)

public/assets/js/
├── member-landing-editor.js               (~280 Zeilen)
└── landing-editor-elements-v2.js          (~280 Zeilen, neue Element-Typen)
```

---

## 💎 Credit-Übersicht

| Aktion | Credits | APIs |
|---|---|---|
| Opt-in Seite generieren (Text) | 1 | Gemini/Claude |
| Salespage generieren (Text) | 2 | Gemini/Claude |
| + 1 Hero-Bild | +1 | fal.ai |
| + Produkt-Mockup | +1 | fal.ai |
| + 3 Testimonial-Avatare | +1 | fal.ai |
| + Rechtstexte | +1 | Gemini/Claude |
| Salespage komplett (alles inklusive) | **5-6** | alle |
| Opt-in komplett | **2-3** | Gemini + fal.ai |

---

## ✅ Checkliste vor Implementierung

- [ ] Agent Action Layer Phase 1 fertig (IntentService + ActionExecutorService)
- [ ] Stripe Setup abgeschlossen (für Checkout-Verknüpfung)
- [ ] Admin Legal-Pages Feature live (für Rechtstexte-Links)
- [ ] step-7d.php in Component extrahiert (für Shared Editor)
- [ ] Neue Element-Typen in DB-Schema verifiziert (element_type ENUM erweitern?)
- [ ] fal.ai DPA-Status geklärt (Enterprise-Tier für DSGVO)

---

*Dieser Plan ergänzt den bestehenden KI-Agent Action Layer Plan (glulando_agent_plan.md) um die spezifische Landing Page Builder Funktionalität für Members.*