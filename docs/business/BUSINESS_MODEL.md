# 💡 Glulando Geschäftsmodell — Finales Konzept (April 2026)

## Grundprinzip

Glulando ist eine **All-in-One KI-Plattform** für Online-Unternehmer und Coaches.
Admin zahlt ein monatliches Abo — je nach Plan unterschiedliche Features.
**Admins bringen ihre eigenen API-Keys mit** (OpenAI, Gemini etc.) → keine API-Kosten für Michael.

---

## Die drei Rollen

### SuperAdmin (Michael)
- Verwaltet die Plattform
- Verdient am monatlichen Abo der Admins
- Keine API-Kosten, da Admin eigene Keys nutzt

### Admin (Coach / Online-Unternehmer)
- Registriert sich, wählt Plan, trägt eigene API-Keys ein
- Zahlt monatliches Abo (€49 / €97 / €197)
- Nutzt alle KI-Features über seine eigenen API-Keys
- Kann eigene Produkte verkaufen und behält 100% des Erlöses

### Member (Endkunde des Coaches)
- Tritt der Community kostenlos bei
- Konsumiert Content des Coaches (Kurse, Webinare)
- Nutzt KI-Coach (aus dem API-Pool des Admins)

---

## Monatspläne

| Plan | Preis | Zielgruppe |
|---|---|---|
| **Starter** | €49/Monat | Einsteiger, erste Community |
| **Pro** | €97/Monat | Wachsende Coaches mit mehr Features |
| **Business** | €197/Monat | Profis, voller Funktionsumfang |

### Feature-Verteilung

| Feature | Starter | Pro | Business |
|---|---|---|---|
| Community + Member-Management | ✅ | ✅ | ✅ |
| KI-Coach für Members | ✅ | ✅ | ✅ |
| Videokurse (Bunny Hosting) | 10 GB | 50 GB | Unlimited |
| Eigene API-Keys eintragen | ✅ | ✅ | ✅ |
| Funnel Builder + Landingpages | 1 Funnel | 10 Funnels | Unlimited |
| Webinar-System (Evergreen) | ❌ | ✅ | ✅ |
| SmartCRM | ❌ | ✅ | ✅ |
| KI-Telefonie | ❌ | ❌ | ✅ |
| SmartBooking (Calendly-Alternative) | ❌ | ✅ | ✅ |
| ContentFlow | ❌ | ✅ | ✅ |
| Custom Domain | ❌ | ✅ | ✅ |
| White-Label (kein Glulando-Branding) | ❌ | ❌ | ✅ |

---

## 7-Tage-Trial

```
Admin registriert sich kostenlos.
→ 7 Tage alle Features des gewählten Plans testen.
→ Eigene API-Keys eintragen (Anleitung mit Screenshots inklusive).
→ Nach 7 Tagen: Abo starten oder Community wird pausiert.
```

**Warum API-Keys kein Problem sind:**
Zielgruppe kennt Digistore24, FunnelCockpit, Mentio — sind tech-affin.
Eine Anleitung mit 3 Screenshots reicht (OpenAI: Konto → API Keys → Create → kopieren).

---

## Warum eigene API-Keys ein Verkaufsargument sind

```
"Deine Daten bleiben zwischen dir und OpenAI.
 Kein Dritter (auch nicht wir) sieht deine Inhalte."
```

Starkes DSGVO- und Vertrauensargument — gerade im DACH-Markt.
Kein EU AI Act Risiko für Michael. Keine DSGVO-Pflichten für KI-Verarbeitung.

---

## Kosten & Marge

| Kostenblock | Monatlich |
|---|---|
| Hetzner VPS | ~€20 |
| Cloudflare | ~€5 |
| Bunny.net (pro 100 Admins) | ~€500–600 |
| Digistore24 Gebühren (~8,9%) | variabel |

### Was netto ankommt (nach Digistore + Bunny)

| Plan | Brutto | −Digistore | −Bunny ca. | **Netto** |
|---|---|---|---|---|
| Starter €49 | €49 | −€4,36 | −€6 | **~€38** |
| Pro €97 | €97 | −€8,63 | −€12 | **~€76** |
| Business €197 | €197 | −€17,52 | −€20 | **~€159** |

### Projektion bei 100 Admins (Mischung)

```
50× Starter:   50 × €38  = €1.900/Monat
30× Pro:       30 × €76  = €2.280/Monat
20× Business:  20 × €159 = €3.180/Monat
→ Gesamt: ~€7.360/Monat netto bei 100 Admins
```

---

## Warum Coaches sich darauf einlassen

```
Kajabi / Teachable:
  500 Members → €150–300/Monat (fix, egal was)
  Kein KI-Coach für Members
  Kein Funnel Builder
  Kein Webinar-System

Glulando Pro (€97/Monat):
  Community + Kurse + Webinar + CRM + Booking + Funnel
  KI-Coach für Members inklusive (eigene API-Keys)
  → Alles in einem. Deutlich günstiger.
```

---

## Umsatzprojektion

| Szenario | Admins | Umsatz/Monat (netto) | Umsatz/Jahr |
|---|---|---|---|
| Konservativ | 100 | ~€7.000 | ~€84.000 |
| Realistisch | 500 | ~€35.000 | ~€420.000 |
| Optimistisch | 1.000 | ~€70.000 | ~€840.000 |

---

## Inaktivitäts-Regel

```
60 Tage kein Login des Admins → freundliche Erinnerung
90 Tage kein aktives Abo → Community wird automatisch pausiert
Admin kann jederzeit reaktivieren durch Abo-Neustart
```

---

## Zahlungsabwicklung

- **Digistore24** → Start (Affiliate-Netzwerk, MwSt. automatisch)
- **Stripe** → Mittelfristig ergänzen (günstigere Gebühren für Direktzahler)
