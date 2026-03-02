# 📦 ERGÄNZUNG — DeepSeek Provider + Erweiterte Email-Autoresponder
**Betrifft:** UMSETZUNG_GLULANDO_V3-1.md, MASTER_UPDATE.md, API_INTEGRATIONS.md, TECH_STACK.md, CREDITS.md

---

## ERGÄNZUNG A — DeepSeek als KI-Provider

### Einordnung im Multi-Provider-System

```
TEXT / CHAT / REASONING — Aktualisierte Provider-Liste:

├── Google Gemini       → gemini-2.0-flash / gemini-1.5-pro / gemini-2.5-pro
├── Anthropic Claude    → claude-sonnet-4 / claude-haiku / claude-opus
├── OpenAI              → gpt-4o / gpt-4o-mini / o1 / o3-mini
├── DeepSeek            → deepseek-v3 / deepseek-r1          ← NEU
├── Mistral             → mistral-large / mistral-small
├── Groq                → llama-3 / mixtral (sehr schnell, günstig)
└── Ollama              → lokale Modelle (optional, für Profis)
```

### DeepSeek Modelle im Detail

```
DeepSeek-V3 (Chat / Content / Coaching):
├── Stärken: Sehr günstig, gute Qualität für Deutsch
├── Kosten: ~$0,27 / 1M Input Tokens, ~$1,10 / 1M Output Tokens
├── Ideal für: Coaching-Chat, Content-Erstellung, Email-Texte
├── Tool Calling: Ja — kompatibel mit Business Navigator
├── Kontext: 64K Tokens
└── Besonderheit: Preis-Leistung fast unschlagbar

DeepSeek-R1 (Reasoning / Analyse / Planung):
├── Stärken: Tiefes Reasoning, Chain-of-Thought sichtbar
├── Kosten: ~$0,55 / 1M Input Tokens, ~$2,19 / 1M Output Tokens
├── Ideal für: Business-Analyse, 90-Tage-Plan-Erstellung, Nischen-Recherche
├── Tool Calling: Ja (mit Einschränkungen bei komplexen Chains)
├── Kontext: 64K Tokens
└── Besonderheit: Zeigt Denkprozess — gut für transparente Empfehlungen
```

### Kosten-Vergleich (aktualisiert)

```
Kosten pro 1M Input-Tokens — alle Chat/Reasoning Provider:

├── DeepSeek-V3:       ~$0,27   ← günstigster mit guter Qualität
├── Gemini 2.0 Flash:  ~$0,075  ← günstigster insgesamt (aber limitiert)
├── Groq (Llama-3):    ~$0,06   ← schnellster, aber weniger intelligent
├── GPT-4o-mini:       ~$0,15
├── DeepSeek-R1:       ~$0,55   ← günstigstes Reasoning-Modell
├── Claude Haiku:      ~$0,25
├── Mistral Large:     ~$2,00
├── Claude Sonnet:     ~$3,00
├── GPT-4o:            ~$2,50
└── Claude Opus:       ~$15,00

Empfehlung nach Einsatzzweck:
├── Massen-Coaching (hohes Volumen):  Gemini Flash ODER DeepSeek-V3
├── Qualitäts-Coaching:               Claude Sonnet ODER GPT-4o
├── Business-Analyse / Reasoning:     DeepSeek-R1 ODER Claude Sonnet
├── Budget-Option:                    DeepSeek-V3 (bestes Preis-Leistungs-Verhältnis)
└── Schnellste Antworten:             Groq (Llama-3)
```

### Provider-Auswahl im Admin-Dashboard (aktualisiert)

```
KI-Einstellungen (7B.10) — erweiterte Dropdown-Auswahl:

┌─────────────────────────┬──────────────────────────────────┐
│ Funktion                │ Wählbarer Provider               │
├─────────────────────────┼──────────────────────────────────┤
│ Coaching-Agent          │ [Gemini Flash ▾]                 │
│                         │  Gemini Flash / Pro / Ultra      │
│                         │  Claude Haiku / Sonnet / Opus    │
│                         │  GPT-4o-mini / GPT-4o            │
│                         │  DeepSeek-V3 / DeepSeek-R1  ← NEU│
│                         │  Mistral Small / Large           │
│                         │  Groq Llama-3 / Mixtral          │
├─────────────────────────┼──────────────────────────────────┤
│ Business Navigator      │ [Gemini Flash ▾]                 │
│                         │  (gleiche Auswahl wie oben)      │
├─────────────────────────┼──────────────────────────────────┤
│ Content-Erstellung      │ [Gemini Flash ▾]                 │
│                         │  (gleiche Auswahl wie oben)      │
├─────────────────────────┼──────────────────────────────────┤
│ Support-Agent           │ [Gemini Flash ▾]                 │
│                         │  (gleiche Auswahl wie oben)      │
└─────────────────────────┴──────────────────────────────────┘
```

### API-Key Einstellungen (7B.4) — Erweiterung

```
🤖 KI Text-APIs (alle optional, je nach gewähltem Provider):
├── Gemini API Key         (Google AI Studio) ← Standard-Empfehlung
├── Claude API Key         (Anthropic)
├── OpenAI API Key         (GPT + DALL-E + Whisper + TTS)
├── DeepSeek API Key       (DeepSeek)              ← NEU
├── Mistral API Key        (Mistral AI)
└── Groq API Key           (Llama, Mixtral — sehr günstig)
```

### DeepSeek — Empfohlene Zuständigkeiten

```
COACHING-AGENT:
  ✅ DeepSeek-V3 als Budget-Alternative zu Gemini Flash
  → Fast gleiche Qualität, etwas günstiger bei Output-Tokens
  → Besonders gut für deutschsprachiges Coaching
  → Empfehlung: Wenn Admin maximale Kosteneffizienz will

BUSINESS NAVIGATOR:
  ✅ DeepSeek-R1 als Budget-Reasoning-Alternative
  → Günstiger als Claude Sonnet für Analyse-Tasks
  → Zeigt Denkprozess — User sieht warum KI so entscheidet
  → Einschränkung: Komplexe Multi-Tool-Chains besser mit Claude

CONTENT-ERSTELLUNG:
  ✅ DeepSeek-V3 für Standard-Texte
  → Skripte, Emails, Salespages, Beschreibungen
  → Für Premium-Qualität weiterhin Claude Sonnet empfehlen

SUPPORT-AGENT:
  ✅ DeepSeek-V3 als günstigste Option
  → Für Support-Chats mehr als ausreichend
  → Schnelle Antworten, niedriger Preis
```

### DSGVO-Hinweis für DeepSeek

```
⚠️ WICHTIGER HINWEIS FÜR DACH-MARKT:

DeepSeek ist ein chinesischer Anbieter (Hangzhou, China).
Das hat Implikationen für den DACH-Markt:

1. Datenverarbeitung:
   ├── DeepSeek API verarbeitet Daten auf chinesischen Servern
   ├── Kein EU-Rechenzentrum verfügbar (Stand: Q1 2026)
   └── Vergleichbar mit US-Anbietern bzgl. Drittlandtransfer

2. Empfehlung für Kunden-Admin:
   ├── Im Admin-Dashboard: Info-Icon neben DeepSeek
   ├── Tooltip: "Chinesischer Anbieter — Datenverarbeitung
   │            außerhalb der EU. Prüfe ob für deine
   │            Datenschutzerklärung relevant."
   └── Kein Blocking — Admin entscheidet selbst

3. Technische Maßnahme:
   ├── Keine personenbezogenen Daten im Prompt senden
   ├── System-Prompt enthält: "Speichere keine User-Daten"
   └── Audit-Log: welcher Provider für welchen Chat genutzt

4. Alternative für datenschutzsensible Admins:
   └── Gemini Flash oder Mistral (EU-basiert) empfehlen
```

### DB-Erweiterung

```sql
-- ai_provider_configs erhält neue Provider-Option
-- Keine Schema-Änderung nötig — 'deepseek' wird als neuer
-- Wert im provider VARCHAR(50) Feld eingetragen

-- Beispiel-Einträge:
INSERT INTO ai_provider_configs (webapp_id, function_key, provider, model, active)
VALUES
(1, 'coaching_agent', 'deepseek', 'deepseek-v3', TRUE),
(1, 'business_navigator', 'deepseek', 'deepseek-r1', TRUE),
(1, 'content_creation', 'deepseek', 'deepseek-v3', TRUE);

-- webapp_api_configs benötigt neue Spalte:
ALTER TABLE webapp_api_configs
    ADD COLUMN deepseek_api_key VARCHAR(255) NULL;
```

### Backend-Integration (PHP)

```php
// Neuer Provider in der AI-Router-Klasse
class AIProviderRouter {
    
    private const PROVIDERS = [
        'gemini'   => GeminiProvider::class,
        'claude'   => ClaudeProvider::class,
        'openai'   => OpenAIProvider::class,
        'deepseek' => DeepSeekProvider::class,    // ← NEU
        'mistral'  => MistralProvider::class,
        'groq'     => GroqProvider::class,
    ];
    
    public function route(string $functionKey, int $webappId): AIProvider {
        $config = DB::selectOne(
            "SELECT provider, model, api_key_ref 
             FROM ai_provider_configs 
             WHERE webapp_id = ? AND function_key = ? AND active = 1",
            [$webappId, $functionKey]
        );
        
        $providerClass = self::PROVIDERS[$config->provider];
        return new $providerClass($config->model, $this->getApiKey($webappId, $config));
    }
}

// DeepSeek Provider — OpenAI-kompatible API
class DeepSeekProvider implements AIProvider {
    
    private string $baseUrl = 'https://api.deepseek.com/v1';
    
    public function chat(array $messages, array $tools = []): string {
        // DeepSeek nutzt OpenAI-kompatibles Format
        return $this->request('/chat/completions', [
            'model'    => $this->model, // 'deepseek-chat' oder 'deepseek-reasoner'
            'messages' => $messages,
            'tools'    => $tools,
            'stream'   => false,
        ]);
    }
    
    // DeepSeek API ist OpenAI-kompatibel
    // → gleiche Request/Response-Struktur
    // → Tool Calling funktioniert identisch
    // → Streaming unterstützt
}
```

### Credit-Anpassung für DeepSeek

```
Da DeepSeek günstiger ist als die meisten Provider,
passen sich die Credits automatisch an:

Credit-Berechnung bleibt identisch:
1 Credit = €0,09 — API-Kosten immer gedeckt + Marge

DeepSeek-V3 Coaching-Chat (ca. 2000 Tokens):
├── API-Kosten: ~€0,002
├── Credits: 1 (Minimum)
└── Marge: ~€0,088 (98%) ← sehr profitabel für Admin

DeepSeek-R1 Business-Analyse (ca. 5000 Tokens):
├── API-Kosten: ~€0,012
├── Credits: 1 (Minimum)
└── Marge: ~€0,078 (87%)

Vergleich — gleicher Task, verschiedene Provider:
┌──────────────────┬──────────┬─────────┬────────┐
│ 90-Tage-Plan     │ API-Kost.│ Credits │ Marge  │
├──────────────────┼──────────┼─────────┼────────┤
│ DeepSeek-R1      │ ~€0,03   │ 1       │ 96%    │
│ Gemini Flash     │ ~€0,01   │ 1       │ 98%    │
│ Claude Sonnet    │ ~€0,15   │ 2       │ 17%    │
│ GPT-4o           │ ~€0,12   │ 2       │ 33%    │
└──────────────────┴──────────┴─────────┴────────┘
```

---

## ERGÄNZUNG B — Erweiterte Email-Autoresponder-Liste

### Aktualisierte Anbieter-Auswahl (7B.4 + 7B.6)

```
📧 Email Autoresponder — Vollständige Provider-Liste:

DACH-MARKT (Primär-Empfehlungen):
├── Klick-Tipp          ← Marktführer DACH, Tag-basiert
│   ├── API: REST API v2
│   ├── Features: Tags, Automations, SmartLinks
│   ├── Besonderheit: Sehr beliebt bei deutschen Online-Unternehmern
│   └── Trigger-Words: "klicktipp", "klick-tipp"
│
├── Quentn               ← NEU — sehr beliebt bei Coaches
│   ├── API: REST API
│   ├── Features: Visueller Campaign Builder, CRM integriert
│   ├── Besonderheit: Deutsche Firma, DSGVO-nativ, Funnel-Builder
│   └── Trigger-Words: "quentn"
│
├── CleverReach           ← NEU — deutscher Klassiker
│   ├── API: REST API v3
│   ├── Features: Automations, Segmentierung, A/B-Testing
│   ├── Besonderheit: Server in Deutschland, TÜV-zertifiziert
│   └── Trigger-Words: "cleverreach"
│
├── rapidmail             ← NEU — Made in Germany
│   ├── API: REST API
│   ├── Features: Newsletter, Automations, Templates
│   ├── Besonderheit: Freiburg, rein deutsch, DSGVO-Vorreiter
│   └── Trigger-Words: "rapidmail"
│
└── Sendinblue / Brevo    ← bereits vorhanden
    ├── API: REST API v3
    ├── Features: Email + SMS + Chat, Automations
    ├── Besonderheit: EU-Server, günstig, All-in-One
    └── Trigger-Words: "sendinblue", "brevo"

INTERNATIONAL (gängige Anbieter):
├── ActiveCampaign        ← bereits vorhanden
│   ├── API: REST API v3
│   ├── Features: CRM + Email, mächtige Automations
│   ├── Besonderheit: Bestes Automation-Tool am Markt
│   └── Trigger-Words: "activecampaign"
│
├── GetResponse           ← bereits vorhanden
│   ├── API: REST API v3
│   ├── Features: Email, Webinare, Landing Pages, Automations
│   ├── Besonderheit: Webinar-Integration (passt zu glulando!)
│   └── Trigger-Words: "getresponse"
│
├── Mailchimp             ← bereits vorhanden
│   ├── API: Marketing API v3
│   ├── Features: Email, Automations, E-Commerce
│   ├── Besonderheit: Bekanntester Anbieter weltweit
│   └── Trigger-Words: "mailchimp"
│
├── ConvertKit / Kit      ← NEU — Creator Economy
│   ├── API: REST API v4
│   ├── Features: Tags, Visual Automations, Landing Pages
│   ├── Besonderheit: #1 bei Content Creators, Newsletter-Monetarisierung
│   └── Trigger-Words: "convertkit", "kit"
│
├── AWeber                ← NEU — Klassiker
│   ├── API: REST API v2
│   ├── Features: Autoresponder, Tags, Segmentierung
│   ├── Besonderheit: Ältester Email-Marketing-Anbieter, sehr stabil
│   └── Trigger-Words: "aweber"
│
├── MailerLite            ← NEU — günstige Alternative
│   ├── API: REST API v2
│   ├── Features: Automations, Landing Pages, Websites
│   ├── Besonderheit: Sehr günstig, EU-Firma (Litauen), DSGVO
│   └── Trigger-Words: "mailerlite"
│
├── Drip                  ← NEU — E-Commerce fokussiert
│   ├── API: REST API v3
│   ├── Features: E-Commerce Automations, Segmentierung
│   ├── Besonderheit: Ideal für Shops + digitale Produkte
│   └── Trigger-Words: "drip"
│
├── Beehiiv               ← NEU — Newsletter-Monetarisierung
│   ├── API: REST API
│   ├── Features: Newsletter, Referral-System, Ad-Network
│   ├── Besonderheit: Newsletter als Business-Modell
│   └── Trigger-Words: "beehiiv"
│
├── HubSpot               ← NEU — Enterprise Marketing
│   ├── API: REST API v3
│   ├── Features: CRM, Email, Automations, Pipelines
│   ├── Besonderheit: All-in-One Marketing-Suite
│   └── Trigger-Words: "hubspot"
│
├── Moosend               ← NEU — Budget-Option
│   ├── API: REST API
│   ├── Features: Automations, Segmentierung, Reporting
│   ├── Besonderheit: Sehr günstig, gehört zu Sitecore
│   └── Trigger-Words: "moosend"
│
├── Mailgun               ← bereits vorhanden (transaktional)
│   ├── API: REST API v3
│   ├── Features: Transaktionale Emails, API-first
│   ├── Besonderheit: Eher für Entwickler / transaktional
│   └── Trigger-Words: "mailgun"
│
└── Custom (eigene API)   ← bereits vorhanden
    ├── API: Beliebige REST API URL
    ├── Features: Vom Admin manuell konfiguriert
    ├── Besonderheit: Jeder Anbieter mit REST-API nutzbar
    └── Trigger-Words: "custom", "eigene api", "andere"
```

### Admin-Dashboard UI — Anbieter-Auswahl (aktualisiert)

```
┌──────────────────────────────────────────────────────────────┐
│ 📧 Email-Autoresponder Einstellungen                        │
│                                                              │
│ Anbieter auswählen:                                         │
│ ┌──────────────────────────────────────────────────────────┐ │
│ │ 🇩🇪 DACH-MARKT (empfohlen):                              │ │
│ │  ○ Klick-Tipp        Tag-basiert, Marktführer DACH      │ │
│ │  ○ Quentn            Visueller Builder, CRM integriert  │ │
│ │  ○ CleverReach        TÜV-zertifiziert, Server in DE    │ │
│ │  ○ rapidmail          Made in Germany, DSGVO-Vorreiter  │ │
│ │  ○ Brevo (Sendinblue) EU-Server, Email + SMS + Chat     │ │
│ │                                                          │ │
│ │ 🌍 INTERNATIONAL:                                        │ │
│ │  ○ ActiveCampaign    Beste Automations am Markt         │ │
│ │  ○ GetResponse        Email + Webinar Integration       │ │
│ │  ○ Mailchimp          Bekanntester Anbieter weltweit    │ │
│ │  ○ ConvertKit / Kit   #1 bei Content Creators           │ │
│ │  ○ AWeber             Klassiker, sehr stabil            │ │
│ │  ○ MailerLite         Günstig, EU-Firma (Litauen)       │ │
│ │  ○ Drip               E-Commerce fokussiert             │ │
│ │  ○ Beehiiv            Newsletter-Monetarisierung        │ │
│ │  ○ HubSpot            Enterprise Marketing-Suite        │ │
│ │  ○ Moosend            Budget-Option                     │ │
│ │                                                          │ │
│ │ ⚙️ SONSTIGE:                                             │ │
│ │  ○ Mailgun            Transaktionale Emails (API-first) │ │
│ │  ○ Custom             Eigene API-URL eintragen          │ │
│ └──────────────────────────────────────────────────────────┘ │
│                                                              │
│ API-Key:  [ ●●●●●●●●●●●●●●●●●●●●●●●●●●●●●●●●    ]  [Test] │
│ API-URL:  [ https://api.klick-tipp.com              ] (auto)│
│                                                              │
│ ───────────────────────────────────────────────────────────  │
│                                                              │
│ 📋 Listen-Zuordnung:                                        │
│                                                              │
│ Bei Registrierung:     [ Willkommens-Liste           ▾ ]    │
│ Bei Kauf (Digistore24):[ Käufer-Liste                ▾ ]    │
│ Premium-Mitglieder:    [ VIP-Liste                   ▾ ]    │
│ Webinar-Registrierung: [ Webinar-Interessenten       ▾ ]  ← NEU│
│ Webinar-Teilnehmer:    [ Webinar-Teilnehmer          ▾ ]  ← NEU│
│ Webinar-No-Show:       [ Webinar-NoShow-Followup     ▾ ]  ← NEU│
│ Kurs-Abschluss:        [ Kurs-Absolventen            ▾ ]  ← NEU│
│                                                              │
│ ☑ Double-Opt-in aktivieren (DSGVO-Pflicht)                  │
│                                                              │
│ [Speichern]   [Verbindung testen]                           │
└──────────────────────────────────────────────────────────────┘
```

### Erweiterte Listen-Zuordnung für Webinare

```
Neue automatische Tagging/Listen-Zuweisungen:

WEBINAR-LIFECYCLE:
├── webinar_registered     → User hat sich für Webinar angemeldet
│   → Aktion: Tag/Liste "Webinar-Interessenten" setzen
│   → Email-Sequenz: Erinnerung 24h + 1h + 15min vorher
│
├── webinar_attended       → User war beim Webinar dabei
│   → Aktion: Tag/Liste "Webinar-Teilnehmer" setzen
│   → Email-Sequenz: Follow-up mit Angebot + Replay-Link
│
├── webinar_no_show        → User hat sich angemeldet aber nicht teilgenommen
│   → Aktion: Tag/Liste "Webinar-NoShow" setzen
│   → Email-Sequenz: "Du hast es verpasst" + Replay-Einladung
│
├── webinar_bought         → User hat nach Webinar gekauft
│   → Aktion: Aus Webinar-Listen entfernen → in Käufer-Liste
│   → Email-Sequenz: Onboarding für Käufer
│
└── webinar_replay_watched → User hat Replay angesehen
    → Aktion: Tag "Replay-Viewer" setzen
    → Email-Sequenz: Letzter CTA + Deadline

KURS-LIFECYCLE:
├── course_enrolled        → User ist im Kurs eingeschrieben
├── course_progress_50     → User ist bei 50%
├── course_completed       → User hat Kurs abgeschlossen
└── course_inactive_7d     → User war 7 Tage nicht aktiv
    → Re-Engagement-Email automatisch

ALLGEMEIN:
├── signup                 → Registrierung
├── purchase               → Kauf (Digistore24/Stripe)
├── upgrade                → Plan-Upgrade
├── churn_risk             → Inaktivität erkannt (7+ Tage)
└── referral_signup        → Via Affiliate-Link registriert
```

### Unified Email-Provider Interface (PHP Backend)

```php
// Einheitliches Interface für alle Email-Provider
interface EmailProviderInterface {
    
    // Subscriber Management
    public function addSubscriber(string $email, string $name, array $tags = []): bool;
    public function removeSubscriber(string $email): bool;
    public function addTag(string $email, string $tag): bool;
    public function removeTag(string $email, string $tag): bool;
    
    // Listen Management
    public function addToList(string $email, string $listId): bool;
    public function removeFromList(string $email, string $listId): bool;
    public function getLists(): array;
    
    // Automations
    public function triggerAutomation(string $email, string $automationId): bool;
    
    // Sequenzen (für KI-Agent)
    public function createSequence(string $name, array $emails): string;
    public function getSequences(): array;
}

// Provider-spezifische Implementierungen
class KlickTippProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl = 'https://api.klick-tipp.com';
    // ... KlickTipp nutzt Tags statt Listen
    // addToList() mapped intern auf addTag()
}

class QuentnProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl; // System-URL vom Kunden
    // ... Quentn nutzt Tags + Kampagnen
}

class CleverReachProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl = 'https://rest.cleverreach.com/v3';
    // ... CleverReach nutzt Gruppen + Tags
}

class ActiveCampaignProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl; // Account-spezifische URL
    // ... AC nutzt Listen + Tags + Automations
}

class ConvertKitProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl = 'https://api.convertkit.com/v4';
    // ... Kit nutzt Tags + Sequences
}

class MailchimpProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $dataCenter; // aus API-Key extrahiert
    // ... Mailchimp nutzt Audiences + Tags
}

class GetResponseProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl = 'https://api.getresponse.com/v3';
    // ... GetResponse nutzt Campaigns + Tags
}

class MailerLiteProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl = 'https://connect.mailerlite.com/api';
    // ... MailerLite nutzt Groups + Segments
}

class AWeberProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl = 'https://api.aweber.com/1.0';
    // ... AWeber nutzt Lists + Tags
}

class BrevoProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl = 'https://api.brevo.com/v3';
    // ... Brevo nutzt Contacts + Lists + Attributes
}

class DripProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $accountId;
    private string $baseUrl = 'https://api.getdrip.com/v2';
    // ... Drip nutzt Tags + Events + Workflows
}

class BeehiivProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $publicationId;
    private string $baseUrl = 'https://api.beehiiv.com/v2';
    // ... Beehiiv nutzt Subscriptions + Tags
}

class HubSpotProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl = 'https://api.hubapi.com';
    // ... HubSpot nutzt Contacts + Lists + Workflows
}

class MoosendProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl = 'https://api.moosend.com/v3';
    // ... Moosend nutzt Mailing Lists + Segments
}

class RapidmailProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $baseUrl = 'https://apiv3.rapidmail.de';
    // ... rapidmail nutzt Empfängerlisten + Tags
}

class CustomEmailProvider implements EmailProviderInterface {
    private string $apiKey;
    private string $customUrl;
    // ... generischer REST-Client
    // Admin definiert Endpoints manuell oder KI analysiert API-Docs
}

// Provider Factory
class EmailProviderFactory {
    
    public static function create(string $provider, array $config): EmailProviderInterface {
        return match($provider) {
            'klicktipp'       => new KlickTippProvider($config),
            'quentn'          => new QuentnProvider($config),
            'cleverreach'     => new CleverReachProvider($config),
            'rapidmail'       => new RapidmailProvider($config),
            'brevo'           => new BrevoProvider($config),
            'activecampaign'  => new ActiveCampaignProvider($config),
            'getresponse'     => new GetResponseProvider($config),
            'mailchimp'       => new MailchimpProvider($config),
            'convertkit'      => new ConvertKitProvider($config),
            'aweber'          => new AWeberProvider($config),
            'mailerlite'      => new MailerLiteProvider($config),
            'drip'            => new DripProvider($config),
            'beehiiv'         => new BeehiivProvider($config),
            'hubspot'         => new HubSpotProvider($config),
            'moosend'         => new MoosendProvider($config),
            'mailgun'         => new MailgunProvider($config),
            'custom'          => new CustomEmailProvider($config),
            default           => throw new \InvalidArgumentException("Unknown provider: $provider"),
        };
    }
}
```

### KI-Agent Email-Tools (Tool Calling Erweiterung)

```
Erweiterte Tools für den KI-Agent:

├── create_email_sequence(type, niche, product, count)
│   → KI schreibt komplette Email-Serie
│   → type: 'welcome', 'webinar_pre', 'webinar_post',
│           'webinar_noshow', 'sales', 'nurture',
│           'cart_abandon', 'onboarding', 'reengagement'
│
├── push_sequence_to_autoresponder(sequence_id)
│   → Wenn API konfiguriert: direkt anlegen
│   → Wenn nicht: Texte als Download liefern
│
├── add_subscriber_to_list(email, list_type)
│   → Subscriber automatisch der richtigen Liste zuordnen
│   → list_type mapped auf konfigurierte Listen-IDs
│
├── tag_subscriber(email, tag)
│   → Tag setzen (z.B. 'webinar_attended', 'course_completed')
│
├── create_webinar_email_flow(webinar_id)
│   → Kompletten Email-Flow für Webinar erstellen:
│   → Registrierungs-Bestätigung
│   → Erinnerung 24h vorher
│   → Erinnerung 1h vorher
│   → Erinnerung 15min vorher ("Es geht gleich los!")
│   → Follow-up nach Webinar (für Teilnehmer)
│   → "Du hast es verpasst" (für No-Shows)
│   → Replay-Einladung (für alle)
│   → Letzter CTA mit Deadline
│
└── analyze_email_performance(list_id, period)
    → Open-Rates, Click-Rates, Unsubscribes analysieren
    → KI gibt Optimierungsvorschläge
```

### Wie es für den Admin aussieht — Komplett-Beispiel

```
Admin: "Erstelle mir ein Webinar zum Thema Mindset-Coaching 
        mit komplettem Email-Funnel"

KI-Agent:
"Perfekt! Ich erstelle dir folgendes Paket:

1. ✅ Webinar-Registrierungsseite (2 Credits)
2. ✅ Webinar-Skript 30 Min (2 Credits)  
3. ✅ Voice-Over mit ElevenLabs (28 Credits)
4. ✅ Video-Render (3 Credits)
5. ✅ Email-Sequenz — 8 Emails (2 Credits)

Gesamt: 37 Credits

Dein Autoresponder: Klick-Tipp ✅ verbunden

Die 8 Emails im Detail:
├── Email 1: Registrierungs-Bestätigung + Termin
├── Email 2: Erinnerung 24h vorher + Workbook
├── Email 3: Erinnerung 1h vorher
├── Email 4: 'Es geht los!' — 15 Min vorher
├── Email 5: Follow-up für Teilnehmer + Angebot
├── Email 6: 'Du hast es verpasst' + Replay-Link
├── Email 7: Replay-Erinnerung + Social Proof
├── Email 8: Letzter CTA + Deadline

Ich lege die Emails direkt in deinem Klick-Tipp an
und setze die passenden Tags automatisch.

Soll ich loslegen?"
```

---

## DB-Erweiterung für Email-Provider (komplett)

```sql
-- Erweiterte Enum für Email-Provider
-- (wird in webapp_api_configs gespeichert)

-- Neue Spalten für Provider-spezifische Konfiguration:
ALTER TABLE webapp_api_configs
    ADD COLUMN email_provider ENUM(
        'klicktipp', 'quentn', 'cleverreach', 'rapidmail',
        'brevo', 'activecampaign', 'getresponse', 'mailchimp',
        'convertkit', 'aweber', 'mailerlite', 'drip',
        'beehiiv', 'hubspot', 'moosend', 'mailgun', 'custom'
    ) NULL,
    ADD COLUMN email_api_key VARCHAR(255) NULL,
    ADD COLUMN email_api_url VARCHAR(500) NULL,
    ADD COLUMN email_account_id VARCHAR(100) NULL;

-- Listen-Zuordnungen pro WebApp
CREATE TABLE webapp_email_list_mappings (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id BIGINT NOT NULL,
    event_type VARCHAR(100) NOT NULL,
    -- 'signup', 'purchase', 'upgrade', 'webinar_registered',
    -- 'webinar_attended', 'webinar_no_show', 'webinar_bought',
    -- 'course_enrolled', 'course_completed', 'course_inactive',
    -- 'churn_risk', 'referral_signup'
    list_id VARCHAR(255),           -- Provider-spezifische Listen-ID
    tag_name VARCHAR(255),          -- Tag (für tag-basierte Systeme)
    automation_id VARCHAR(255),     -- Automation-ID (optional)
    double_optin BOOLEAN DEFAULT TRUE,
    active BOOLEAN DEFAULT TRUE,
    UNIQUE KEY uq_webapp_event (webapp_id, event_type)
);

-- Email-Sequenzen die der KI-Agent erstellt hat
CREATE TABLE ai_email_sequences (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id BIGINT NOT NULL,
    created_by_plan_id BIGINT NULL,  -- FK zu business_plans (wenn via 90-Tage-Plan)
    sequence_type VARCHAR(100),
    sequence_name VARCHAR(255),
    emails_json JSON,               -- Array der einzelnen Emails
    pushed_to_provider BOOLEAN DEFAULT FALSE,
    provider_sequence_id VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT NOW()
);
```

---

## Zusammenfassung der Änderungen

```
NEUE DATEIEN / ERGÄNZUNGEN:

1. TECH_STACK.md:
   + DeepSeek unter "KI Text / Chat / Reasoning" ergänzen
   + DeepSeek-V3 und DeepSeek-R1 mit Kosten + Einsatz

2. UMSETZUNG_GLULANDO_V3-1.md:
   + DeepSeek in Provider-Liste (7B.4 API-Schlüssel)
   + DeepSeek in KI-Einstellungen (7B.10)
   + Erweiterte Email-Provider-Liste (7B.4 + 7B.6)
   + Neue Email-Listen-Zuordnungen für Webinar-Lifecycle
   + DSGVO-Hinweis für DeepSeek

3. API_INTEGRATIONS.md:
   + DeepSeek unter TEXT/CHAT Kategorie
   + DACH-Email-Provider in eigener Kategorie

4. CREDITS.md:
   + DeepSeek Credit-Berechnung (identisch zu Gemini, da ähnlich günstig)

5. MASTER_UPDATE.md:
   + DeepSeek als Provider-Option erwähnen
   + webapp_api_configs: + deepseek_api_key Spalte
   + Email-Provider ENUM erweitern

6. NEUE DB-TABELLEN:
   + webapp_email_list_mappings (Event → Liste/Tag Zuordnung)
   + ai_email_sequences (KI-generierte Email-Serien)
   + ALTER webapp_api_configs (neue Spalten)
```