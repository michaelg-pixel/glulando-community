# 🔌 Dynamisches API-Integrations-System
*Stand: Februar 2026 — Ergänzung zur bestehenden Dokumentation*

---

## 📌 Grundprinzip

Jeder — SuperAdmin (Michael) und Kunden-Admin — kann beliebige externe API-Anbieter
hinzufügen. Die KI berechnet automatisch die Credit-Kosten und die KI-Agents
bekommen die neuen Fähigkeiten **sofort und selbständig** eingebaut.

```
SUPERADMIN fügt Anbieter hinzu (Plattform-weit):
→ Neue Fähigkeit steht ALLEN Kunden zur Verfügung (wenn aktiviert)

KUNDEN-ADMIN fügt eigenen Anbieter hinzu (nur seine WebApp):
→ Neue Fähigkeit steht NUR seinen Members zur Verfügung
→ Er zahlt direkt beim API-Anbieter mit seinem eigenen Key
→ Er verdient die Marge über sein Credit-System
```

---

## 🧠 Kernidee: Selbst-erweiternde KI-Agents

Wenn ein neuer API-Anbieter hinzugefügt wird, passiert folgendes automatisch:

```
1. Admin trägt Anbieter ein (Name, API-Key, Endpunkt, Kosten)
2. KI analysiert die API → erkennt: "Was kann diese API?"
3. System generiert automatisch:
   ├── Tool-Definition für den KI-Agent
   ├── System-Prompt Erweiterung ("Du kannst jetzt X")
   ├── Credit-Berechnung (Kosten → Credits → Marge)
   └── UI-Eintrag im Member-Dashboard ("Neu: Avatar-Videos")
4. KI-Agent hat die neue Fähigkeit — ohne Code-Änderung
```

---

## 👑 SUPERADMIN — Neuen Anbieter hinzufügen

*Erreichbar unter: glulando.de/superadmin/api-integrations*

### Schritt 1 — Anbieter eingeben

```
┌─────────────────────────────────────────────────────────────┐
│ ➕ Neuen API-Anbieter hinzufügen                            │
│                                                             │
│ Anbieter-Name:     [ Replicate                           ]  │
│ Kategorie:         [ Multi ▾ ] (Bild/Video/Audio/Avatar)   │
│ API-Dokumentation: [ https://replicate.com/docs         ]  │
│                                                             │
│ [Weiter →]                                                  │
└─────────────────────────────────────────────────────────────┘
```

### Schritt 2 — KI analysiert automatisch

```
┌─────────────────────────────────────────────────────────────┐
│ 🤖 KI analysiert Replicate API...                          │
│                                                             │
│ ✅ Erkannte Funktionen:                                     │
│   ├── Bild generieren (FLUX 1.1 Pro)     → ~€0,03/Bild     │
│   ├── Video generieren (Wan 2.2 480p)    → ~€0,05/Video    │
│   ├── Video generieren (Wan 2.2 720p)    → ~€0,10/Video    │
│   ├── Avatar LipSync (lipsync-2-pro)     → ~€0,05/Video    │
│   └── Voice/TTS (Minimax Speech 2.8 HD)  → ~€0,02/Min      │
│                                                             │
│ ✅ Erkannte Eingaben:  Text, Prompt, Audio, Bild            │
│ ✅ Erkannte Ausgaben:  Bild-URL, MP4-URL, Audio-URL         │
│ ✅ Geeignet für Agents: Coach, Sales, Content               │
└─────────────────────────────────────────────────────────────┘
```

### Schritt 3 — Credit-Kalkulation (KI schlägt vor)

```
┌─────────────────────────────────────────────────────────────┐
│ 💎 Credit-Kalkulation — Replicate                          │
│                                                             │
│ Deine Mindestmarge:  [20%] ← einstellbar im SuperAdmin     │
│                                                             │
│ ┌──────────────────────┬──────────┬────────┬─────────────┐ │
│ │ Funktion             │ API-Kost.│Credits │ Deine Marge │ │
│ ├──────────────────────┼──────────┼────────┼─────────────┤ │
│ │ Bild (FLUX 1.1 Pro)  │  €0,03   │   1 Cr │   +€0,06 ✅ │ │
│ │ Video 480p (Wan 2.2) │  €0,05   │   5 Cr │   +€0,30 ✅ │ │
│ │ Video 720p (Wan 2.2) │  €0,10   │   8 Cr │   +€0,42 ✅ │ │
│ │ Avatar LipSync       │  €0,05   │   5 Cr │   +€0,30 ✅ │ │
│ │ Voice/TTS (Minimax)  │  €0,02   │   8 Cr │   +€0,50 ✅ │ │
│ └──────────────────────┴──────────┴────────┴─────────────┘ │
│                                                             │
│ ℹ️ 1 Credit = €0,069 — Credits immer aufgerundet           │
│ ℹ️ Marge kann manuell angepasst werden                     │
│                                                             │
│ Credits manuell anpassen: [ ] ← optional                   │
│                                                             │
│ [Speichern & aktivieren]  [Zurück]                         │
└─────────────────────────────────────────────────────────────┘
```

### Schritt 4 — Agent-Konfiguration

```
┌─────────────────────────────────────────────────────────────┐
│ 🤖 Welche Agents sollen Replicate nutzen können?           │
│                                                             │
│ [✅] Coach-Agent       → Erklärvideo, Avatar-Video          │
│ [✅] Content-Agent     → Bilder für Salespages, Videos      │
│ [  ] Support-Agent    → nicht sinnvoll                     │
│ [✅] Sales-Agent       → VSL + Avatar-Video automatisch    │
│ [✅] Business Navigator → Video/Bild-Erstellung als Task    │
│                                                             │
│ Aktivierung:                                               │
│ [✅] Sofort aktiv für alle Kunden-Admins                   │
│ [ ] Nur auf Anfrage (manuell freischalten)                 │
│                                                             │
│ [Fertigstellen]                                            │
└─────────────────────────────────────────────────────────────┘
```

### Schritt 5 — Bestätigung

```
✅ Replicate wurde erfolgreich integriert!

Automatisch passiert:
├── Tool-Definition erstellt → Coach/Content/Sales-Agent kann Replicate nutzen
├── System-Prompt aller betroffenen Agents aktualisiert
├── Credit-Tabelle erweitert (5 neue Einträge)
├── Kunden-Admin Dashboard: "Neu: Bilder, Videos & Avatare mit Replicate"
└── API-Key-Feld im Kunden-Admin freigeschaltet (Format: r8_...)
```

---

## ⚙️ KUNDEN-ADMIN — Eigene API-Anbieter hinzufügen

*Erreichbar unter: {subdomain}.glulando.de/admin/api-integrations*

### Übersicht vorhandener Integrationen

```
┌──────────────────────────────────────────────────────────────┐
│ 🔌 Meine API-Integrationen                                  │
│                                                              │
│ Plattform-Integrationen (von glulando bereitgestellt):      │
│ ┌──────────────┬───────────┬──────────────────────────────┐  │
│ │ Claude / Gem.│ [Aktiv ✅]│ Plattform-Key (kein Eintrag) │  │
│ │ ElevenLabs   │ [Aktiv ✅]│ [Eigener Key eintragen →]    │  │
│ │ Replicate    │ [Aktiv ✅]│ [Eigener Key eintragen →]    │  │
│ │ HeyGen       │ [Inaktiv ]│ [Key eintragen um zu nutzen] │  │
│ └──────────────┴───────────┴──────────────────────────────┘  │
│                                                              │
│ Meine eigenen Integrationen:                                │
│ ┌──────────────┬───────────┬──────────────────────────────┐  │
│ │ Synthesia    │ [Aktiv ✅]│ ●●●●●●●●●●●● [Bearbeiten]    │  │
│ └──────────────┴───────────┴──────────────────────────────┘  │
│                                                              │
│ [+ Eigenen Anbieter hinzufügen]                             │
└──────────────────────────────────────────────────────────────┘
```

### Eigenen Anbieter hinzufügen (Kunden-Admin)

```
┌──────────────────────────────────────────────────────────────┐
│ ➕ Eigene API-Integration                                   │
│                                                              │
│ Anbieter-Name:      [ Synthesia                          ]  │
│ API-Key:            [ sk-xxxxxxxxxxxxxxxxxxxx            ]  │
│ API-Dokumentation:  [ https://docs.synthesia.io/...    ]  │
│                     (optional — hilft der KI beim Einrichten)│
│                                                              │
│ [KI analysieren lassen →]                                   │
│                                                             │
│ ─── oder manuell eingeben ────────────────────────────────  │
│                                                              │
│ Was kann dieser Dienst?  [Presenter-Videos mit KI-Avatar ]  │
│ Kosten pro Aktion:       [€ 1,50 ] pro [ Minute      ▾ ]   │
│                                                              │
│ [Speichern]                                                  │
└──────────────────────────────────────────────────────────────┘
```

### Credit-Kalkulation für Kunden-Admin

```
┌──────────────────────────────────────────────────────────────┐
│ 💎 Wie viele Credits verlangst du von deinen Members?       │
│                                                              │
│ Synthesia — Presenter-Video (1 Min)                         │
│                                                              │
│ Deine API-Kosten:     €1,50 / Min                           │
│ Minimum (kein Verlust): 17 Credits (= €1,53)                │
│                                                              │
│ Dein Credit-Preis: [ 22 ] Credits     ← du entscheidest    │
│                                                              │
│ Deine Einnahme:    €1,98 / Video                            │
│ Deine Marge:       +€0,48 (+32%) ✅                        │
│                                                              │
│ ⚠️ Unter 17 Credits ist nicht möglich (Schutz vor Verlust)  │
│                                                              │
│ [Speichern & für Members aktivieren]                        │
└──────────────────────────────────────────────────────────────┘
```

---

## 🤖 Wie KI-Agents neue Fähigkeiten automatisch bekommen

### Technischer Ablauf (PHP Backend)

```php
// Wird ausgelöst wenn neuer Anbieter gespeichert wird
class AgentCapabilityUpdater {

    public function onNewIntegration(int $webappId, array $integration): void {
        
        // 1. Tool-Definition generieren (via Claude API)
        $toolDefinition = $this->generateToolDefinition($integration);
        
        // 2. In DB speichern
        DB::insert("INSERT INTO agent_tools 
            (webapp_id, provider_name, tool_name, tool_definition, active) 
            VALUES (?, ?, ?, ?, 1)",
            [$webappId, $integration['name'], $toolDefinition['name'], 
             json_encode($toolDefinition)]
        );
        
        // 3. System-Prompt Cache für betroffene Agents invalidieren
        $this->invalidateAgentPromptCache($webappId, $integration['agents']);
        
        // 4. Beim nächsten Chat-Start: Agent bekommt automatisch neue Tools
    }
    
    private function generateToolDefinition(array $integration): array {
        // KI generiert die Tool-Definition basierend auf API-Beschreibung
        $response = ClaudeAPI::complete([
            'system' => 'Du bist ein Tool-Builder. Erstelle eine JSON Tool-Definition 
                         für diese API-Integration. Format: Anthropic Tool-Calling Schema.',
            'user'   => "API: {$integration['name']}\n
                         Beschreibung: {$integration['description']}\n
                         Endpoint: {$integration['endpoint']}\n
                         Kosten: {$integration['cost_per_unit']} / {$integration['unit']}"
        ]);
        
        return json_decode($response, true);
    }
}
```

### Dynamischer System-Prompt (pro Agent, pro WebApp)

```php
class AgentSystemPromptBuilder {

    public function build(int $webappId, string $agentType): string {
        
        // Basis-Prompt des Agents
        $prompt = $this->getBasePrompt($agentType);
        
        // Aktive Integrationen für diese WebApp laden
        $integrations = DB::select(
            "SELECT * FROM agent_tools 
             WHERE webapp_id = ? AND agent_type LIKE ? AND active = 1",
            [$webappId, "%{$agentType}%"]
        );
        
        // Fähigkeiten dynamisch anhängen
        if (!empty($integrations)) {
            $prompt .= "\n\n## Deine zusätzlichen Fähigkeiten:\n";
            
            foreach ($integrations as $tool) {
                $prompt .= "- **{$tool['provider_name']}**: {$tool['description']}\n";
                $prompt .= "  Nutze das Tool '{$tool['tool_name']}' wenn der User {$tool['trigger_condition']}\n";
            }
            
            $prompt .= "\nNutze diese Fähigkeiten proaktiv wenn sie zum Kontext passen.";
        }
        
        return $prompt;
    }
}
```

### Ergebnis für den Member (Coaching-Chat)

```
Member: "Ich brauche ein kurzes Erklärvideo für meine Salespage"

KI-Agent (mit Replicate aktiv):
"Super! Ich kann dir direkt ein KI-Avatar-Video erstellen. 
Gib mir einfach:
  1. Den Text / das Skript (oder ich schreibe es für dich)
  2. Ein Foto von dir (oder ich nutze einen Stock-Avatar)
  
Das Video kostet 5 Credits (480p) oder 8 Credits (720p).
Du hast aktuell 84 Credits — soll ich direkt loslegen?"

→ Member sagt "Ja"
→ KI schreibt Skript, generiert Audio via Minimax, LipSync via lipsync-2-pro
→ Fertiges MP4 wird geliefert
→ Credits werden automatisch abgezogen
```

---

## 🗄️ Datenbank-Schema

```sql
-- Globale API-Anbieter (SuperAdmin definiert)
CREATE TABLE platform_api_providers (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    name            VARCHAR(100) NOT NULL,       -- "Replicate"
    category        VARCHAR(50),                  -- "multi", "video", "audio", "image", "text"
    description     TEXT,
    docs_url        VARCHAR(500),
    active          BOOLEAN DEFAULT TRUE,
    created_at      TIMESTAMP DEFAULT NOW()
);

-- Funktionen pro Anbieter (KI analysiert und befüllt automatisch)
CREATE TABLE provider_functions (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    provider_id     BIGINT NOT NULL,
    function_key    VARCHAR(100),                 -- "video_480p"
    function_name   VARCHAR(200),                 -- "Video 480p (Wan 2.2)"
    description     TEXT,
    api_cost        DECIMAL(10,4),                -- 0.0500
    cost_unit       VARCHAR(50),                  -- "per_video", "per_minute", "per_call"
    credits_default INT,                          -- vom System vorgeschlagen
    trigger_words   TEXT,                         -- wann sollte Agent dieses Tool nutzen
    tool_definition JSON,                         -- Anthropic Tool-Calling Schema
    active          BOOLEAN DEFAULT TRUE
);

-- Pro WebApp: Welche Anbieter sind aktiv + eigene API-Keys
CREATE TABLE webapp_api_integrations (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    provider_id     BIGINT NULL,                  -- NULL = eigener Anbieter
    custom_name     VARCHAR(100),                  -- nur bei eigenem Anbieter
    api_key_enc     TEXT,                         -- verschlüsselt (AES-256)
    api_endpoint    VARCHAR(500),
    active          BOOLEAN DEFAULT TRUE,
    added_at        TIMESTAMP DEFAULT NOW(),
    UNIQUE KEY uq_webapp_provider (webapp_id, provider_id)
);

-- Angepasste Credit-Preise pro WebApp (Kunden-Admin überschreibt Defaults)
CREATE TABLE webapp_api_credit_costs (
    webapp_id       BIGINT NOT NULL,
    function_id     BIGINT NOT NULL,
    credits         INT NOT NULL,                 -- Kunden-Admin legt fest
    PRIMARY KEY (webapp_id, function_id)
);

-- Welche Agent-Typen sollen welche Tools bekommen
CREATE TABLE provider_agent_mapping (
    provider_id     BIGINT NOT NULL,
    agent_type      ENUM('coach', 'content', 'sales', 'support', 'navigator') NOT NULL,
    PRIMARY KEY (provider_id, agent_type)
);
```

---

## 📋 Unterstützte Kategorien und Beispiel-Anbieter

```
TEXT / CHAT:
├── Claude, Gemini, GPT-4o, Mistral, Groq

BILD-GENERIERUNG:
├── DALL-E 3, Midjourney API, Stable Diffusion, Ideogram, Flux
├── Replicate → FLUX 1.1 Pro (günstiger als DALL-E 3, ~$0.03/Bild)

AVATAR / PRESENTER-VIDEOS:
├── HeyGen ← für Stock-Avatare + 175 Sprachen-Dubbing
├── Synthesia
├── D-ID (Talking Photo)
├── Colossyan
├── Replicate → sync/lipsync-2-pro + bytedance/omni-human (pay-per-use, kein Abo)

KI-FILM / VIDEO-GENERIERUNG:
├── Runway ML (Gen-3)
├── Kling AI
├── Sora (OpenAI)
├── Luma Dream Machine
├── Pika Labs
├── Replicate → Wan 2.2 (~$0.05–0.10/Video), Veo 3, Kling Video 3.0

UNIFIED MEDIA API (mehrere Kategorien, ein Key):
├── Replicate ← Empfehlung #1 für Plattform-Integration
│   ├── 600+ Modelle über einen einzigen API-Key (r8_...)
│   ├── Bilder: FLUX 1.1 Pro (~$0.03), Imagen 4, Ideogram v3
│   ├── Videos: Wan 2.2 (~$0.05–0.10), Veo 3, Kling 3.0
│   ├── Avatar/LipSync: lipsync-2-pro, omni-human, kling-lip-sync
│   ├── Voice/TTS: Minimax Speech 2.8 HD (ElevenLabs-Alternative)
│   ├── STT: Whisper (identisch zu OpenAI)
│   └── Video-Processing: Topaz Upscale, Background Removal
│   💡 Kein Monatsabo — reines Pay-per-Use (Auto-Reload konfigurierbar)

VOICE / TTS:
├── ElevenLabs (Voice Cloning) ← weiterhin #1 für eigene Stimme
├── Replicate → Minimax Speech 2.8 HD (für Standard-TTS, günstiger)
├── OpenAI TTS
├── PlayHT
├── Murf.ai

MUSIK / AUDIO:
├── Suno AI (Musik generieren)
├── Udio

3D / WEITERE:
├── Meshy (3D-Objekte aus Text)
└── Beliebige Custom-API (manuell eintragen)
```

---

## 💡 Prioritäts-Roadmap Integration

```
Phase 7B (Kunden-Admin Dashboard):
├── ✅ Plattform-Anbieter Verwaltung (SuperAdmin)
├── ✅ Kunden-Admin: eigene API-Keys eintragen
├── ✅ KI-Analyse der API → automatische Tool-Definition
├── ✅ Credit-Kalkulation mit Marge-Schutz
├── ✅ Dynamischer System-Prompt für Agents
└── ✅ Replicate als erste Plattform-Integration (ein Key für alle Medien)
    ├── Bilder: FLUX 1.1 Pro
    ├── Videos: Wan 2.2 (480p/720p)
    ├── Avatar/LipSync: lipsync-2-pro
    └── Voice/TTS: Minimax Speech 2.8 HD

Phase 9+ (Add-Ons):
├── HeyGen — optional für Kunden die Stock-Avatare oder Dubbing brauchen
├── Runway ML / Kling für hochwertige Film-Generierung
└── Suno für Musik in Videos / Webinaren
```

---

## 🔐 Sicherheit

```
API-Keys:
├── Werden AES-256 verschlüsselt gespeichert
├── Niemals im Frontend sichtbar (nur ●●●●●●●●)
├── Niemals in Logs geschrieben
└── Nur server-seitig entschlüsselt bei API-Calls

Marge-Schutz:
├── System lässt Credits unter Selbstkosten NICHT zu
├── Warnung bei Marge < 15%
└── Automatische Warnung bei API-Preiserhöhung

Missbrauchsschutz:
├── Rate-Limiting pro Member pro Tag
├── Credit-Check VOR jeder API-Anfrage
└── Webhook-Validierung bei externen Callbacks
```
