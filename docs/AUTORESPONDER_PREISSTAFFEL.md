# Autoresponder – Preisstaffel & Kostenrechnung

**Stand:** 25.08.2026 | **Ergänzung zu:** `AUTORESPONDER_SES_KONZEPT.md`
**Status:** Konzept
**Ersetzt:** Fassung August 2026 (Free-Tier, Doppelgrenze, Hermes getrennt)

---

## 1. Grundmodell

| Produkt | Preis | Enthält |
|---|---|---|
| **Autoresponder** | ab 0 € | Kontakte, Tags, Sequenzen, Automationen, DOI, DS24-Webhooks |
| **Hermes (KI-Agent)** | **49,90 €/Monat, immer** | Eigenständiges Abo, unabhängig vom Kontaktvolumen |

**Hermes ist nicht im Free-Tier enthalten.** Er kostet in jeder Stufe dasselbe –
auch für Nutzer, die den Autoresponder kostenlos betreiben. Begründung: Hermes
verursacht Token-Kosten je aktivem Nutzer, unabhängig von der Listengröße. Ein
Free-Nutzer mit Hermes wäre dauerhaft defizitär.

---

## 2. Preisstaffel Autoresponder (netto/Monat)

| Kontakte | Preis | Mails/Monat inkl. | SES-Kosten¹ |
|---|---|---|---|
| **0–500** | **0 €** | **2.500** | ~0,40 € |
| 501–2.000 | 19,90 € | 20.000 | ~1,50 € |
| 2.001–5.000 | 39,90 € | 50.000 | ~3,70 € |
| 5.001–15.000 | 59,90 € | 130.000 | ~11 € |
| 15.001–50.000 | 99,90 € | 420.000 | ~37 € |
| über 50.000 | individuell klären | – | – |

¹ Annahme 8 Mails/Kontakt/Monat, SES-Richtwert 0,10 $/1.000 Mails.
**Vor Launch aktuellen SES-Preis verifizieren.**

### Zwei Grenzen, nicht eine

Eine reine Kontaktgrenze begrenzt die Kosten nicht. 500 Kontakte mit einer Mail
pro Tag sind 15.000 Mails im Monat – das Dreifache der Kalkulation. Deshalb gilt
je Stufe **Kontakte UND Versandkontingent**.

Bei Überschreitung des Mailkontingents: Versand pausiert, Hinweis im UI,
Angebot zum Stufenwechsel. **Nicht still verwerfen.**

### Regeln

- Erste Stufe greift erst bei 501 Kontakten – spät genug, dass der Kunde bis
  dahin Ergebnisse sieht und die Erhöhung als Erfolgssignal liest
- **Nie hart sperren** bei Stufenwechsel – ankündigen, automatisch umstellen
- Ab 50.000 Kontakten persönliches Gespräch statt Tabellenstufe
- Export der Kontakte offensiv anbieten (DSGVO Art. 20 gilt ohnehin)

---

## 3. Free-Tier: Bedingungen

Der Free-Tier ist kein abgespecktes Produkt, sondern ein volles mit Grenzen.
Enthalten sind Kontakte, Tags, Sequenzen, Automationen, DS24-Webhooks.

**Pflichten ab der ersten Mail – auch kostenlos:**

| Anforderung | Grund |
|---|---|
| **Eigene Domain mit DKIM/SPF verifiziert** | Beschwerden landen auf der Domain des Versenders, nicht auf deiner. Gleichzeitig die wirksamste Missbrauchsbremse: wer eine Domain verifiziert, legt keinen Wegwerf-Account an |
| **Eigener SES-Tenant** | AWS pausiert im Ernstfall nur den Verursacher, nicht das Konto |
| **Keine gemeinsame Absenderidentität** | Ein Free-Konto darf nie unter `glulando.de` senden |
| **Double-Opt-in verpflichtend** | Kein Import fremder Listen, keine Ausnahme |

### Warum das nicht optional ist

Kostenlose Konten sind strukturell die mit den schlechtesten Listen und der
geringsten Bindung. Ein Free-Nutzer, der Beschwerden produziert, kostet nicht
40 Cent Versandkosten – er kostet Reputation, die auch zahlende Kunden und den
eigenen Versand trifft.

> Das teuerste am Free-Tier ist nie der Versand. Es ist der eine Nutzer, dessen
> Liste das Konto in Mitleidenschaft zieht.

---

## 4. Marktvergleich (netto)

| Anbieter | Einstieg | Bei ~5.000 Kontakten | API/DS24 |
|---|---|---|---|
| KlickTipp Standard | 30 €/Monat, bis 2.500 | Premium 50 €, bis 5.000 | 1 DS24-Produkt in Standard |
| Quentn Lite | 39 €/Monat | Basic 79 €/Monat | Voller API-Zugriff erst ab Pro (100 €/Monat) |
| **Glulando Autoresponder** | **0 €, bis 500** | **39,90 €** | **unbegrenzt, in jeder Stufe** |

**Bekanntes Marktproblem (Quentn):** Ohne Pro-Tarif ist DS24-Integration nur
eingeschränkt oder über Zapier (+20–50 €/Monat) möglich. Das wird als versteckte
Kostenfalle wahrgenommen und ist ein realer Wechselgrund.

**Differenzierung:** Digistore24-Webhooks unbegrenzt, in jeder Preisstufe –
kostet technisch nichts. Schutz nicht über Mengenbegrenzung, sondern über
**Ereignisrate je Tenant** am Webhook-Endpoint (analog `mail_rate_limits`).

---

## 5. Kostenrechnung je Stufe

**Annahmen:** mittleres Volumen der Stufe, DS24-Gebühr ≈ 7,9 % + 1 €.

### Autoresponder ohne Affiliate

| Kontakte | Preis | DS24 | SES | Kosten | **Marge** |
|---|---|---|---|---|---|
| 0–500 | 0 € | – | 0,40 € | 0,40 € | **−0,40 €** |
| 501–2.000 | 19,90 € | 2,57 € | 1,50 € | 4,07 € | **15,83 €** |
| 2.001–5.000 | 39,90 € | 4,15 € | 3,70 € | 7,85 € | **32,05 €** |
| 5.001–15.000 | 59,90 € | 5,73 € | 11,00 € | 16,73 € | **43,17 €** |
| 15.001–50.000 | 99,90 € | 8,89 € | 37,00 € | 45,89 € | **54,01 €** |

### Mit 30 % Affiliate-Provision

| Kontakte | Marge ohne | Provision | **Marge mit** |
|---|---|---|---|
| 501–2.000 | 15,83 € | 5,97 € | **9,86 €** |
| 2.001–5.000 | 32,05 € | 11,97 € | **20,08 €** |
| 5.001–15.000 | 43,17 € | 17,97 € | **25,20 €** |
| 15.001–50.000 | 54,01 € | 29,97 € | **24,04 €** |

### Hermes separat

| Position | Betrag |
|---|---|
| Einnahme netto | 49,90 € |
| DS24-Gebühr | −4,94 € |
| Token-Kosten | −0,10 € |
| **Marge** | **≈ 44,86 €** |

Mit 30 % Affiliate: ≈ 29,89 €.

---

## 6. Einordnung

- **Free-Tier ist ein Akquisekanal, kein Verlustgeschäft** – 40 Cent je Konto
  sind günstiger als jeder Anzeigenklick. Voraussetzung ist, dass die Grenzen
  greifen und die Domain-Pflicht durchgesetzt wird
- **Der Upsell entsteht durch den Erfolg des Kunden**, nicht durch eine
  Verkaufsseite. Wer 500 Kontakte überschreitet, hat den Wert bereits erlebt.
  Das ist der stärkste Mechanismus im gesamten Modell
- **Optin-Pilot-Pfad ist geschlossen:** Optin Pilot erzeugt Leads → Free-Autoresponder
  nimmt sie auf → ab 500 Kontakten Staffel → Hermes als eigenständiger Upsell
- Größte absolute Marge: Stufe 15.001–50.000. Realistisch bewegt sich der
  Großteil in den ersten beiden kostenpflichtigen Stufen
- Hermes trägt sich unabhängig vom Autoresponder – auch bei einem Kunden, der
  den Autoresponder dauerhaft kostenlos betreibt

---

## 7. Offene Punkte

- [ ] Aktuellen SES-Preis vor Launch verifizieren
- [ ] Mailkontingente je Stufe technisch durchsetzen (`usage_monthly`)
- [ ] Rate-Limit-Wert für DS24-Webhook-Endpoint festlegen
- [ ] Verhalten bei Überschreitung: Pause + Hinweis, Formulierung festlegen
- [ ] Ab wann Free-Konten ohne Versand automatisch stillgelegt werden (Kosten
      entstehen nur durch Speicher, aber tote Konten verwässern Kennzahlen)
- [ ] Vergleichstabelle gegen KlickTipp/Quentn in die Sales-Page übernehmen
