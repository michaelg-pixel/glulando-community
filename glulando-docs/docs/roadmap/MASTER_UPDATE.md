# 🔄 MASTER UPDATE — glulando.de
*Stand: Februar 2026 — Ergänzungen & Korrekturen zur bestehenden Dokumentation*

---

## 📌 WIE DIESES DOKUMENT FUNKTIONIERT

Bei Konflikten gilt: **MASTER_UPDATE.md hat Vorrang.**

---

# 🔴 TEIL 1 — KORREKTUREN

## KORREKTUR 1 — E-Mail Provider
**Falsch:** Mailgun → **Korrekt:** Mailjet

## KORREKTUR 2 — Credit-Preise (korrigiert)
| Paket  | Credits | Preis  |
|--------|---------|--------|
| Small  | 100     | €12    |
| Medium | 300     | €27    |
| Large  | 1000    | €75    |
| XL     | 3000    | €189   |

## KORREKTUR 3 — tenant_id vs. webapp_id
- `tenant_id` = der KUNDE (Person)
- `webapp_id` = die WEBAPP (Community/Produkt)
- Alle Feature-Tabellen nutzen `webapp_id`

## KORREKTUR 4 — Custom Domain SSL
Kunden-eigene Domains brauchen Einzel-Zertifikate via acme.sh (nicht Wildcard).

## KORREKTUR 5 — Webinar-Modi (Rechtssicherheit DACH)
- MODUS 1: Aufzeichnung
- MODUS 2: Just-in-Time Session (Standard — alle X Stunden neu)
- MODUS 3: Live-ähnliches Erlebnis (mit Disclaimer)

---

# 🟡 TEIL 2 — NEUE FEATURES

## ERGÄNZUNG 1 — Kernphilosophie
Glulando ist KEIN Kurs-Tool — es ist ein universeller Online-Business-Builder.

## ERGÄNZUNG 2 — Google TTS (dritte Voice-Option)
| Feature       | ElevenLabs | OpenAI TTS | Google TTS |
|---------------|------------|------------|------------|
| 10 Min Voice  | 6 Credits  | 3 Credits  | 1 Credit   |
| 30 Min Voice  | 28 Credits | 8 Credits  | 4 Credits  |

## ERGÄNZUNG 3 — Behavioral AI Engine
KI reagiert automatisch auf Nutzerverhalten (Video abgebrochen, inaktiv, etc.)

## ERGÄNZUNG 4 — KI Coach Memory
Persistentes Gedächtnis über Sessions (coach_memory Tabelle)

## ERGÄNZUNG 5 — Web Push (eigener VAPID-Key)
Kein Drittanbieter, DSGVO-konform, kostenlos

## ERGÄNZUNG 6 — Onboarding-Flow
KI-geführt, max. 3 Fragen, Quick Win in 15 Minuten

## ERGÄNZUNG 10 — Free Credits
10 Gratis-Credits bei Registrierung als Acquisition-Tool

---

# 🎯 TEIL 5 — PRIORITÄTEN

1. Mailjet einbauen
2. tenant_id → webapp_id Konflikt lösen
3. Onboarding-Flow implementieren
4. Coach Memory Tabelle
5. Behavioral AI Engine
6. Google TTS
7. Web Push VAPID
8. Credit-Preise korrigieren
