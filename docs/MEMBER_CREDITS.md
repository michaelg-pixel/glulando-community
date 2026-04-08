# 💎 Member-Credits — Dokumentation

## Kernprinzip (Final)

```
Admin zahlt monatliches Abo (€49 / €97 / €197).
Admin trägt seine eigenen API-Keys ein.
KI-Kosten für Members laufen über die API-Keys des Admins.
Member zahlt NIE direkt für KI.
```

---

## Was für Members immer kostenlos ist

| Feature | Kosten |
|---|---|
| Community Feed (Posts, Likes, Kommentare) | kostenlos |
| Kurse & Webinare ansehen | kostenlos |
| KI-Agent Chat (bis 5 Nachrichten/Tag) | kostenlos |
| Dashboard, Profil, Einstellungen | kostenlos |
| Buddy System Matching | kostenlos |
| Support-Tickets | kostenlos |

---

## KI-Chat Regelung

```
Bis 5 Nachrichten/Tag pro Member  → kostenlos
Ab 6. Nachricht                   → läuft über API-Key des Admins
                                    → Member merkt nichts davon
                                    → Kosten trägt Admin direkt via eigener API
```

---

## KI-Features (laufen über Admin API-Key)

| Feature | Bemerkung |
|---|---|
| KI-Begrüßung neuer Members | Admin aktiviert/deaktiviert |
| KI-Navigation (pulsierende Bubble) | Admin aktiviert/deaktiviert |
| KI-Presence (Erinnerungen, Check-ins) | Admin aktiviert/deaktiviert |
| KI-Kommentare auf Posts | Admin aktiviert/deaktiviert |
| KI-Zusammenfassung nach Video | Admin aktiviert/deaktiviert |
| Zertifikat generieren (PDF) | automatisch nach Kursabschluss |
| Personalisierter Lernplan | auf Anfrage des Members |

Admin kann alle KI-Features einzeln ein/ausschalten:
```
Admin → Einstellungen → KI für meine Community:

KI-Begrüßung neuer Members    [OFF] ←→ [ON]
KI-Navigation (Bubble)        [OFF] ←→ [ON]
KI-Chat für Members           [OFF] ←→ [ON]
KI-Presence (Erinnerungen)    [OFF] ←→ [ON]
```

---

## Zwei Admin-Typen

**Typ A — Nur Plattform**
KI deaktiviert. Zahlt nur Monatsbeitrag.
Klassische Community ohne KI-Features.

**Typ B — KI-First Community**
Alle KI-Features aktiv. Eigene API-Keys hinterlegt.
Members werden persönlich durch die Community geführt —
in der Stimme des Coaches, 24/7.

---

## Optionales Member-Credit-System (Admin-Entscheidung)

Der Admin kann zusätzlich ein eigenes Member-Credit-System aktivieren,
wenn er seinen Members direkten Zugang zu erweiterten KI-Features verkaufen will:

```
[ ] Member-Credit-System aktivieren

Wenn aktiviert:
  Startguthaben für neue Members:  [__] Credits
  Monatliche Gutschrift:           [__] Credits
  Member kann Credits nachkaufen:  [Ja / Nein]
```

**Option A — Credits inklusive im Mitgliedspreis**
Admin trägt KI-Kosten selbst. Members zahlen nichts extra.

**Option B — Member kauft Credits nach**
Admin aktiviert Member-Checkout.
Admin setzt eigene Preise.
Checkout läuft über Stripe des Admins.

---

## Empfehlungs-Bonus (Referral)

Ein Admin bekommt **30 Tage kostenlos** gutgeschrieben, wenn er einen neuen
zahlenden Admin auf die Plattform bringt.

```
Flow:
  Admin A teilt seinen Referral-Link
  → Admin B registriert sich über diesen Link
  → Admin B startet ein bezahltes Abo
  → Admin A bekommt automatisch 30 Tage kostenlos gutgeschrieben
```

---

## Zusammenfassung Verantwortlichkeiten

| Wer | Was |
|---|---|
| Michael | Verkauft Abo (€49/97/197). Keine API-Kosten. |
| Admin | Zahlt Abo. Trägt eigene API-Keys ein. Trägt eigene KI-Kosten. |
| Member | Nutzt KI kostenlos bis Freigrenze. Sieht nie glulando.de direkt. |
