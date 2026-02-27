# 💎 Credit-System — Vollständige Dokumentation

## Grundprinzip

Credits decken die echten API-Kosten aller KI-intensiven Aktionen.
Das System gilt auf zwei Ebenen:

```
EBENE 1 — WebApp-Credits (Kunden-Admin):
  Der Kunden-Admin kauft Credits von glulando.
  Diese Credits werden für alle Generierungen, KI-Aktionen und externe
  APIs innerhalb seiner WebApp verbraucht.
  → Das ist das Geschäft zwischen glulando und dem Kunden-Admin.

EBENE 2 — Member-Credits (End-User innerhalb einer WebApp):
  Der Kunden-Admin (z.B. jemand der €199/M zahlt) kann seinen eigenen
  Members ebenfalls Credits anbieten — das ist sein eigenes Geschäft
  mit seinen Kunden.
  → glulando ist daran NICHT beteiligt (kein Revenue-Share, keine
    Abwicklung, keine Provision).
  → glulando stellt nur die technische Infrastruktur bereit.
  → Verkauf, Abrechnung und Support laufen ausschließlich zwischen
    dem Kunden-Admin und seinen Members.
  → Starkes Verkaufsargument für Kunden-Admins: eigene Einnahmequelle
    zusätzlich zur Community.
```

**Was KEINE Credits kostet (läuft über Abo):**
- Community Feed (Posts, Likes, Kommentare)
- Kurse & Webinare ansehen
- KI-Coaching-Chat (Basis-Nutzung, bis 20 Nachrichten/Tag)
- Dashboard, Profil, Einstellungen

**Alles was generiert, rendert oder externe APIs nutzt → kostet Credits.**

## 1-Credit-Wert

```
1 Credit = €0,09 — API-Kosten immer gedeckt + Marge
```

## 💳 Zusatz-Credits kaufen

| Paket  | Credits | Preis  | Pro Credit |
|--------|---------|--------|------------|
| Small  | 100     | €12    | €0,12      |
| Medium | 300     | €27    | €0,09      |
| Large  | 1000    | €75    | €0,075     |
| XL     | 3000    | €189   | €0,063     |

Credits verfallen nie.

---

## 🖼️ Bild-Generierung via Replicate

| Modell              | API-Kosten | Credits | Marge     |
|---------------------|------------|---------|-----------|
| FLUX 1.1 Pro        | ~€0,03     | 1 Cr    | +€0,06 ✅ |
| Imagen 4 (Google)   | ~€0,04     | 1 Cr    | +€0,05 ✅ |
| Ideogram v3         | ~€0,06     | 1 Cr    | +€0,03 ✅ |

---

## 🎬 Video-Generierung via Replicate

| Modell / Qualität        | API-Kosten  | Credits | Marge     |
|--------------------------|-------------|---------|-----------|
| Wan 2.2 — 480p           | ~€0,05      | 5 Cr    | +€0,30 ✅ |
| Wan 2.2 — 720p           | ~€0,10      | 8 Cr    | +€0,42 ✅ |
| Kling Video 3.0          | ~€0,12      | 10 Cr   | +€0,42 ✅ |
| Veo 3 (Google, premium)  | ~€0,25      | 15 Cr   | +€0,60 ✅ |

---

## 🧑‍💻 Avatar / LipSync via Replicate

| Modell               | API-Kosten  | Credits | Marge     |
|----------------------|-------------|---------|-----------|
| lipsync-2-pro        | ~€0,05/Clip | 5 Cr    | +€0,30 ✅ |
| omni-human           | ~€0,08/Clip | 7 Cr    | +€0,35 ✅ |
| kling-lip-sync       | ~€0,06/Clip | 6 Cr    | +€0,31 ✅ |

---

## 🎙️ Voice / TTS

| Anbieter                   | API-Kosten    | Credits  | Marge     | Empfehlung               |
|----------------------------|---------------|----------|-----------|--------------------------|
| ElevenLabs (Voice Clone)   | ~€0,30/Min    | 5 Cr     | +€0,15 ✅ | #1 — eigene Stimme       |
| Minimax Speech 2.8 HD (Replicate) | ~€0,02/Min | 1 Cr  | +€0,07 ✅ | Standard-TTS, günstig    |
| OpenAI TTS                 | ~€0,015/Min   | 1 Cr     | +€0,075✅ | Mittelklasse             |
| Google TTS                 | ~€0,004/Min   | 1 Cr     | +€0,086✅ | Günstigster Fallback     |

---

## 📦 Komplett-Pakete (Provider-Wahl)

| Paket                        | ElevenLabs | Replicate TTS | Ersparnis |
|------------------------------|------------|---------------|-----------|
| Kurs-Kapitel komplett (10min)| 12 Cr      | 7 Cr          | 5 Cr      |
| VSL komplett (10min)         | 10 Cr      | 5 Cr          | 5 Cr      |
| Webinar komplett (30min)     | 36 Cr      | 13 Cr         | 23 Cr     |
| Avatar-Erklärvideo (480p)    | –          | 8 Cr          | –         |
| Avatar-Erklärvideo (720p)    | –          | 11 Cr         | –         |

---

## 🔄 Provider-Wahl UI (vor jeder Generierung)

```
+----------------------------------------------------------+
|  Provider wählen — Video 480p                            |
|                                                          |
|  o  Wan 2.2 (480p)    Standard, günstig        5 Cr     |
|  *  Wan 2.2 (720p)    HD-Qualität              8 Cr     |
|  o  Kling 3.0         Hochwertig              10 Cr     |
|                                                          |
|  Dein Guthaben: 84 Credits                               |
|  [Jetzt generieren]    [30-Sek Vorschau — kostenlos]    |
+----------------------------------------------------------+
```

---

## 🔑 Replicate Key — Kunden-Admin Optionen

```
Option A — Plattform-Key (glulando übernimmt):
├── Kein eigener Key nötig
├── Credits werden über glulando-Account abgerechnet
└── Kunden-Admin zahlt Credits → glulando zahlt Replicate

Option B — Eigener Replicate-Key (r8_...):
├── Kunden-Admin trägt eigenen Key ein
├── Bezahlt direkt bei Replicate (günstiger pro Unit)
├── Credit-Marge geht 100% an den Kunden-Admin
└── Empfehlung für Admins mit hohem Media-Volumen
```
