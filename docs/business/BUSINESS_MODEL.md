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
- 7 Tage kostenlos testen (Trial)
- Trägt eigene API-Keys ein (Anleitung mit Screenshots)
- Zahlt monatliches Abo (€49 / €97 / €197)
- Nutzt alle KI-Features über seine eigenen API-Keys
- Verkauft eigene Produkte und behält 100% des Erlöses

### Member (Endkunde des Coaches)
- Tritt der Community kostenlos bei
- Konsumiert Content (Kurse, Webinare)
- Nutzt KI-Coach (läuft über API-Key des Admins)

---

## 7-Tage-Trial

```
Admin registriert sich kostenlos.
→ 7 Tage alle Features des gewählten Plans testen.
→ Eigene API-Keys eintragen (Anleitung mit Screenshots inklusive).
→ Nach 7 Tagen: Abo starten oder Community wird pausiert.
```

**Warum API-Keys kein Problem sind:**
Zielgruppe kennt Digistore24, FunnelCockpit, Mentio — sind tech-affin genug.
Eine Anleitung mit 3 Screenshots reicht (OpenAI → API Keys → Create → kopieren).

**Datenschutz-Argument:**
> *„Deine Daten bleiben zwischen dir und OpenAI. Wir sehen deine Inhalte nicht."*
Starkes DSGVO-Argument — kein EU AI Act Risiko für Michael.

---

## Monatspläne & Feature-Matrix

| Feature | Starter €49 | Pro €97 | Business €197 |
|---|---|---|---|
| Community Feed + Member-Management | ✅ | ✅ | ✅ |
| KI-Coach für Members | ✅ | ✅ | ✅ |
| Videokurse (Bunny Hosting) | ✅ 10 GB | ✅ 50 GB | ✅ Unlimited |
| Webinar-System (Evergreen) | ✅ | ✅ | ✅ |
| VSL (Video Sales Letter) | ✅ | ✅ | ✅ |
| Landing Pages / Funnel Builder | ✅ 1 Funnel | ✅ 10 Funnels | ✅ Unlimited |
| Email-Automation | ✅ | ✅ | ✅ |
| Eigene API-Keys (OpenAI, Gemini etc.) | ✅ | ✅ | ✅ |
| SmartBooking (Calendly-Alternative) | ❌ | ✅ | ✅ |
| ContentFlow (Content-Kalender) | ❌ | ✅ | ✅ |
| SmartCRM (Lead-Pipeline) | ❌ | ✅ | ✅ |
| Custom Domain (eigene Domain) | ❌ | ✅ 2x | ✅ Unlimited |
| Voice Clone (KI-Stimme des Coachs) | ❌ | ✅ | ✅ |
| RAG Wissensdatenbank | ❌ | ✅ | ✅ |
| Support-System (KI-Tickets) | ❌ | ✅ | ✅ |
| Affiliate-System | ❌ | ✅ | ✅ |
| Erweiterte Analytics | ❌ | ✅ | ✅ |
| KI-Telefonie | ❌ | ❌ | ✅ |
| Auto-Pilot Mode (KI baut Business auf) | ❌ | ❌ | ✅ |
| White-Label (kein Glulando-Branding) | ❌ | ❌ | ✅ |

---

## Kosten & Marge

| Kostenblock | Monatlich |
|---|---|
| Hetzner VPS | ~€20 |
| Cloudflare | ~€5 |
| Bunny.net (bei 100 Admins) | ~€500–600 |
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
  500 Members → €150–300/Monat (fix, kein KI-Coach)
  Kein Funnel Builder, kein Webinar, kein CRM

FunnelCockpit:
  Kein Community-Feature, keine Members, kein KI-Coach

Glulando Pro €97/Monat:
  Community + Kurse + Webinar + CRM + Booking + Funnel
  + KI-Coach für Members (eigene API-Keys)
  → Alles in einem. Günstiger als Kajabi allein.
```

---

## Umsatzprojektion

| Szenario | Admins | Netto/Monat | Netto/Jahr |
|---|---|---|---|
| Konservativ | 100 | ~€7.000 | ~€84.000 |
| Realistisch | 500 | ~€35.000 | ~€420.000 |
| Optimistisch | 1.000 | ~€70.000 | ~€840.000 |

---

## Zahlungsabwicklung

- **Digistore24** → Start (Affiliate-Netzwerk, MwSt. automatisch, einfacher Setup)
- **Stripe** → Mittelfristig ergänzen (günstigere Gebühren ~1,5% für Direktzahler)

---

## Inaktivitäts-Regel

```
60 Tage kein Login des Admins → freundliche Erinnerung
90 Tage kein aktives Abo → Community wird automatisch pausiert
Admin reaktiviert durch Abo-Neustart
```
