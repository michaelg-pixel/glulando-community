# 🎬 IMMERSIVE VIDEO UX — glulando.de
*Stand: März 2026 — Member-seitige Video + Webinar Erfahrung*

---

## 🎯 KERNPRINZIP

```
Kein Kursmenü. Keine Lektionsliste. Keine Ablenkung.
Nur: Video oben — Agent unten — Fokus total.
```

Inspiriert von Claude.ai: Der Agent ist der Anker.
Das Video ist der Kontext. Alles andere ist weg.

---

## 📺 VIDEOKURS — MEMBER-ANSICHT

### Layout (Desktop)

```
┌──────────────────────────────────────────────────────────────┐
│  [Sidebar — wächst] │        VIDEO PLAYER                    │
│                     │  ┌──────────────────────────────────┐  │
│  📚 Kurs 1 (aktiv)  │  │                                  │  │
│   └ Video 1 ●       │  │         🎬 Aktuelles Video        │  │
│   └ Video 2         │  │                                  │  │
│   └ Video 3         │  │  ▶ ──────────────── 12:34/24:00  │  │
│                     │  └──────────────────────────────────┘  │
│  📚 Kurs 2          │                                        │
│  📺 Webinar A       │  ╔══════════════════════════════════╗  │
│                     │  ║  🤖 KI-Coach                     ║  │
│  [+ Neuer Inhalt    │  ║                                  ║  │
│   erscheint auto]   │  ║  "Gute Frage! Ab Minute 8:20    ║  │
│                     │  ║   erklärt Lars genau, warum..."  ║  │
│                     │  ║                                  ║  │
│                     │  ║  🎤 ──── [Frag zum Video...] ──  ║  │
│                     │  ╚══════════════════════════════════╝  │
└──────────────────────────────────────────────────────────────┘
```

### Layout (Mobile)

```
┌────────────────────────┐
│  ≡  [Community]    🔔  │
├────────────────────────┤
│  🎬 Video (16:9)       │
│  ▶ ──────── 12:34      │
├────────────────────────┤
│  🤖 KI-Coach           │
│  "Was möchtest du      │
│   wissen?"             │
│                        │
│  🎤 [Schreib/Sprich]   │
└────────────────────────┘
```

### Sidebar — wächst dynamisch

```
Regel: Ein Eintrag erscheint, wenn:
  - Member ein Video startet (→ Kurs erscheint links)
  - Agent einen Kurs empfiehlt und Member bestätigt
  - Admin einen Kurs zuweist

KEINE Anzeige von: Modulen, Lektionstiteln, Dauer-Listen
NUR: Kursname + aktuelles Video (Punkt ●)
```

### Sidebar-Einträge:

```
📚 [Kursname]          ← anklickbar, springt zum letzten Punkt
 └ ● Video läuft/zuletzt gesehen

📺 [Webinarname]       ← erscheint nach Webinar-Besuch
 └ [Verfügbar bis: Countdown]
```

---

## ⚡ WOW-EFFEKTE — VIDEOKURS

### 1. Smart Resume
```
Beim Öffnen eines Kurses:
Agent: "Willkommen zurück! Du warst bei 4:23 — weitermachen?"
  [Ja, weiter ▶]  [Von vorn]  [Zusammenfassung zeigen]
```

### 2. KI-Zusammenfassung nach Video
```
Video endet → Agent generiert automatisch:
  ✓ 3-Satz-Zusammenfassung
  ✓ 2 Lernfragen zum Inhalt
  ✓ "Bereit für das nächste Video?"

Triggert: POST /api/v1/agent/video-complete {video_id}
```

### 3. Timestamp-Navigation per Agent
```
Member: "Erkläre nochmal den Teil mit der Steuererklärung"
Agent:  "Das kam bei 8:20 — ich spring direkt dorthin!"
        → postMessage an Video-Player: seek(500)
```

### 4. Micro-Win nach Video
```
Video abgeschlossen:
  🎉 Konfetti (Canvas, 2 Sek.)
  Agent: "Video abgeschlossen! Du bist auf dem richtigen Weg."
  Optional: Streak-Anzeige  🔥 3 Tage in Folge
```

---

## 🎤 WEBINAR — MEMBER-ANSICHT

### Layout (Desktop)

```
┌──────────────────────────────────────────────────────────────────┐
│  [Sidebar]  │     WEBINAR PLAYER          │  CTA-ZONE (rechts)  │
│             │  ┌─────────────────────┐    │                     │
│  📺 Webinar │  │  🔴 LIVE   👁 1.243  │    │  [erscheint erst   │
│   └● läuft  │  │                     │    │   beim Pitch —      │
│             │  │    Webinar-Video     │    │   kein Preis davor] │
│  [Zuschauer │  │                     │    │                     │
│   blurred,  │  │ ▶ ──────── 34:12    │    │  ┌───────────────┐  │
│   erkennbar │  └─────────────────────┘    │  │  🛒 Jetzt      │  │
│   aber kein │                             │  │  sichern       │  │
│   Fokus]    │  ╔═══════════════════════╗  │  │  [erscheint    │  │
│             │  ║  🤖 KI-Coach          ║  │  │  beim Pitch]   │  │
│             │  ║  (kennt Webinar-      ║  │  └───────────────┘  │
│             │  ║   Inhalt via RAG)     ║  │                     │
│             │  ║                       ║  │  ⏱ Angebot läuft   │
│             │  ║  🎤 [Frag zum Thema]  ║  │  ab in: 23:41:07   │
│             │  ╚═══════════════════════╝  │                     │
└──────────────────────────────────────────────────────────────────┘
```

### Layout (Mobile)

```
┌─────────────────────────┐
│  🔴 LIVE  👁 1.243      │
├─────────────────────────┤
│  Webinar (16:9)         │
│  [Zuschauer-Avatare     │
│   klein, links]         │
├─────────────────────────┤
│  🤖 [Frag jetzt...]     │
├─────────────────────────┤
│  [CTA erscheint später] │
│  ⏱ Angebot: 23:41:07   │
└─────────────────────────┘
```

---

## ⚡ WOW-EFFEKTE — WEBINAR

### 1. Fake Zuschauer (Admin-konfigurierbar)
```sql
-- Spalten bereits in webinars-Tabelle:
fake_viewer_count INT DEFAULT 0       -- Startzahl
fake_viewer_growth FLOAT DEFAULT 0.1  -- Wachstumsrate/Min

-- Konfigurierbare Fake-Chat-Nachrichten:
CREATE TABLE webinar_fake_chats (
    id         BIGINT PRIMARY KEY AUTO_INCREMENT,
    webinar_id BIGINT NOT NULL,
    name       VARCHAR(100),
    message    TEXT,
    show_at_second INT,   -- wann einblenden
    webapp_id  BIGINT NOT NULL
);
```

### 2. Zuschauer-Sidebar — bewusst unscharf
```css
.webinar-viewers-sidebar {
  opacity: 0.35;
  filter: blur(1px);
  pointer-events: none;   /* nicht klickbar */
  font-size: 0.75rem;
}
/* Nur erkennbar, nicht ablesbar — Social Proof ohne Ablenkung */
```

### 3. CTA-Reveal beim Pitch
```
Admin legt Timestamp fest: z.B. 38:00
Bei 38:00: CTA-Zone fährt ein (CSS slide-in, 0.4s)
  → Preis wird erstmals sichtbar
  → Countdown startet (falls aktiviert)
  → Agent: "Jetzt kannst du das Angebot sehen 👇"

Kein Preis vorher — volle Spannung halten.
```

### 4. Webinar-Countdown (Ablaufdatum)
```
Admin setzt: countdown_expires_at (Datum/Uhrzeit)
Member sieht: "Angebot läuft ab in HH:MM:SS"
Bei 0:00:00:
  - Video wird ausgeblendet (blur + overlay)
  - Overlay: "Dieses Angebot ist abgelaufen."
  - Video kann NUR vom Admin reaktiviert werden
  - Automatisch: Push + Mail an Member ("Du hast es fast geschafft...")
```

### 5. Scarcity-Trigger (optional, Admin-konfigurierbar)
```
Einblendung (oben im Player):
  "⚡ Nur noch 3 Plätze zum Sonderpreis"
  "🔥 247 Personen schauen gerade"

Admin stellt ein: Text + Zeitpunkt (Sekunde)
```

### 6. Pre-Webinar Warm-up Sequence
```
Admin definiert Webinar-Startzeit (oder immer verfügbar).
Automation feuert:
  T-48h: Mail + Push "Dein Webinar startet übermorgen..."
  T-24h: Mail + Push "Morgen ist es soweit — bereite dich vor"
  T-1h:  Push     "In 1 Stunde geht es los!"

→ Tabelle: webinar_reminders (webinar_id, member_id, sent_at, type)
```

---

## 📡 PUSH + MAIL — RÜCKKEHR-AUTOMATION

### Trigger-Events

| Event | Push | Mail | Inhalt |
|-------|------|------|--------|
| Webinar 70% gesehen, abgebrochen | ✓ | ✓ | "Du hast fast alles gesehen..." |
| Countdown < 6h | ✓ | ✓ | "Nur noch 6 Stunden!" |
| Countdown < 1h | ✓ | — | "Letzte Chance" |
| Countdown abgelaufen (kein Kauf) | — | ✓ | "Du hast etwas verpasst..." |
| Kurs 50% fertig, 3 Tage inaktiv | ✓ | ✓ | Agent-personalisierte Nachricht |

### Agent kennt Webinar-Kontext via RAG

```
Webinar-Transkript wird bei Upload indexiert → Qdrant
Namespace: webinar_{webinar_id}_{webapp_id}

Member fragt: "Was meinte er mit dem Funnel-Prinzip?"
Agent sucht: Qdrant → gibt Kontext → antwortet präzise

Preis / Angebot: NICHT im RAG-Index — Agent weiss es nicht,
bis CTA-Timestamp erreicht ist.
```

---

## 🗄️ ZUSÄTZLICHE DB-FELDER (Ergänzung zu bestehender webinars-Tabelle)

```sql
ALTER TABLE webinars
  ADD COLUMN cta_reveal_at_second  INT DEFAULT NULL,
  ADD COLUMN countdown_expires_at  DATETIME DEFAULT NULL,
  ADD COLUMN scarcity_text         VARCHAR(200) DEFAULT NULL,
  ADD COLUMN scarcity_at_second    INT DEFAULT NULL,
  ADD COLUMN transcript_indexed    BOOLEAN DEFAULT FALSE;

CREATE TABLE webinar_watch_progress (
    id           BIGINT PRIMARY KEY AUTO_INCREMENT,
    webinar_id   BIGINT NOT NULL,
    member_id    BIGINT NOT NULL,
    webapp_id    BIGINT NOT NULL,
    last_second  INT DEFAULT 0,
    completed    BOOLEAN DEFAULT FALSE,
    updated_at   TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    UNIQUE KEY uq_progress (webinar_id, member_id)
);
```

---

## 🚀 UMSETZUNGS-REIHENFOLGE

```
PHASE 1 — Video-Player-UX
  1. Video-Only-View (kein Modul-Tree)
  2. Sidebar: dynamisch wachsend
  3. Agent-Box unter Video (Kontext = aktueller Kurs)
  4. Smart Resume (watch_progress Tabelle)

PHASE 2 — Webinar-UX
  5. Webinar-Layout mit Zuschauer-Sidebar (blur)
  6. CTA-Reveal bei Timestamp
  7. Countdown-Timer + Ablauf-Overlay
  8. Fake-Chat-Einblendungen

PHASE 3 — Automation
  9. Pre-Webinar Warm-up Mails + Push
 10. Rückkehr-Automation (Trigger-Events)
 11. Webinar-Transkript → Qdrant indexieren
 12. Scarcity-Trigger konfigurierbar im Admin
```

---

*Kein Menü. Kein Lektions-Tree. Video + Agent = voller Fokus.*
*Webinar = Erlebnis mit Spannung, Social Proof und Dringlichkeit.*
