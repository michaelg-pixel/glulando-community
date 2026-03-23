# KI-Community Intelligence — 8 Features

> Stand: 23.03.2026 | Status: Implementiert (Backend + Frontend + Cron)

---

## Grundprinzip

**Alles was die KI automatisch in der Community postet, muss vom Admin freigegeben werden.**
Admin-Benachrichtigungen laufen ueber `community_ki_notifications` mit Approval-Flow.

---

## 1. KI-Community Digest (woechentlich)

Personalisierte Zusammenfassung fuer jedes Member: Top-Posts der Woche, Kursabschluesse, Community-Aktivitaet.

- **Trigger:** Cron oder manuell via API
- **Route (Member):** `GET /api/v1/community-intel/digest`
- **Credits:** 0 (reine Datenaggreation)

## 2. KI-moderierte Challenges

Admin nennt Thema → KI generiert Tagesaufgaben → Admin gibt frei → Members nehmen teil.

- **Admin:** `POST /api/v1/admin/community-intel/challenges` (KI generiert)
- **Admin:** `POST .../challenges/{id}/approve` (Freigabe)
- **Member:** `GET /api/v1/community-intel/challenges` (aktive Challenges)
- **Member:** `POST .../challenges/{id}/join` + `.../complete-day`
- **Credits:** 3-5 pro Challenge-Erstellung (KI-Text)

## 3. Smart Community FAQ

KI scannt Posts mit Fragezeichen + beste Antworten → automatische FAQ-Datenbank.

- **Admin:** `POST .../faq/build` (manuell triggern)
- **Member:** `GET /api/v1/community-intel/faq/search?q=...`
- **Cron:** Taeglich automatisch
- **Credits:** 0

## 4. Community Health Score

Score 0-100: Engagement-Trend, aktive Members, Churn-Risiko, automatische Empfehlungen.

- **Admin:** `GET /api/v1/admin/community-intel/health`
- **Admin:** `GET .../health/history` (30-Tage Verlauf)
- **Cron:** Taeglich berechnet

## 5. KI-Icebreaker / Conversation Starter

KI generiert Diskussionsimpulse basierend auf Kurs-Themen → Admin gibt frei → wird gepostet.

- **Admin:** `POST .../icebreakers/generate` (KI erstellt)
- **Admin:** `POST .../icebreakers/{id}/approve` (Freigabe)
- **Cron:** Woechentlich generiert, taeglich geprueft ob genehmigt
- **Credits:** 1 pro Icebreaker (KI-Text)

## 6. Peer-Review-System

Member reicht Arbeit ein → Community gibt Sterne + Feedback → KI fasst zusammen.

- **Member:** `POST /api/v1/community-intel/peer-reviews` (einreichen)
- **Member:** `POST .../peer-reviews/{id}/feedback` (bewerten)
- **KI-Zusammenfassung:** Automatisch ab 3 Feedbacks
- **Credits:** 2 pro KI-Zusammenfassung

## 7. KI-Spotlights (monatlich)

KI waehlt aktivstes Member → Vorschlag an Admin → Admin gibt frei → Community-Post.

- **Admin:** `POST .../spotlights/generate`
- **Cron:** Monatlich automatisch
- **Credits:** 1-2 (KI-Analyse)

## 8. Adaptive Lernpfade

KI analysiert welche Kurs-Reihenfolge bei erfolgreichen Members am besten funktioniert.

- **Admin:** `POST .../learning-paths/analyze` (manuell)
- **Member:** `GET /api/v1/community-intel/recommended-course`
- **Cron:** Woechentlich aktualisiert
- **Credits:** 0 (reine Datenanalyse)

---

## Admin-Notification-Flow

```
KI erstellt Aktion → community_ki_notifications (requires_approval=1)
→ Admin sieht im Dashboard unter /admin/community-intelligence
→ Admin klickt "Freigeben" oder "Ablehnen"
→ Erst nach Freigabe wird gepostet/aktiviert
```

## Cron-Integration

```bash
# Taeglich (Health Score, FAQ, Icebreaker/Spotlight posten wenn genehmigt)
php src/cron/community-intelligence-cron.php daily

# Woechentlich (Lernpfade, Icebreaker generieren)
php src/cron/community-intelligence-cron.php weekly

# Monatlich (Spotlight generieren)
php src/cron/community-intelligence-cron.php monthly
```

## Frontend-Routes

| Route | Rolle | Beschreibung |
|-------|-------|--------------|
| `/admin/community-intelligence` | Admin | Dashboard mit allen 8 Features |
| `/challenges` | Member | Aktive Challenges + Teilnahme |
| `/community-faq` | Member | FAQ-Suche |
| `/peer-reviews` | Member | Reviews einreichen + bewerten |

## DB-Tabellen

`community_challenges`, `community_challenge_participants`, `community_faq`,
`community_peer_reviews`, `community_peer_feedbacks`, `community_spotlights`,
`community_icebreakers`, `community_health_scores`, `community_learning_paths`,
`community_digest_log`, `community_ki_notifications`
