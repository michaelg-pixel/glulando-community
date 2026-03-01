# Tenant 0 Plan — glulando eigene Community

## Strategie
- Tenant 1 = glulando's eigene Community unter **app.glulando.de**
- Dog-Fooding: Platform-Owner nutzt eigenes Produkt
- Live-Showcase für Sales-Demos
- flenski-Migration: 1000 Members direkt integrierbar

## Phase A: Database ✅ (28.02.2026)
- Tenant 1: "Glulando Community", plan=enterprise, status=active
- WebApp 1: "Glulando KI Community", subdomain=**app**, 999.999 Credits
- 15 Feature-Flags alle aktiviert

## Phase B: Router ✅ (28.02.2026)
- SuperAdmin hat implizite Admin-Rechte auf eigenem Tenant
- Kein Special-Case Code für tenant_id=1
- Nutzt bestehende Role-Checks

## Phase C: 3-Ebenen-Sidebar ✅ (28.02.2026)
- ⚡ PLATTFORM: SuperAdmin-only (12 Links)
- 🛡️ COMMUNITY ADMIN: Block 7B (11 Links)
- 🏠 COMMUNITY: Member-View (10 Links)

## Phase D: Admin Settings + Dashboard ✅ (01.03.2026)

### Admin Settings (/admin/settings) — NEU
5 Tabs mit vollständiger Konfiguration:
- **🤖 KI-Agent**: Name, Persona, Provider (Gemini/Claude/GPT), Modell, Temperatur, Max-Tokens, Wissensbasis, Skills
- **🔑 API-Keys**: Gemini, Claude, OpenAI, ElevenLabs, Bunny.net, Stripe — eigene Keys, eigene Kontrolle
- **🎨 Branding**: Community-Name, Beschreibung, Nische, Primärfarbe, Logo-URL mit Live-Vorschau
- **🔔 Benachrichtigungen**: Neues Mitglied, Support-Ticket, Credits niedrig, Wöchentlicher Report
- **💰 Credit-Preise**: Preis pro Credit für Members, Gratis-Credits, Kostenübersicht pro Aktion

### Smart Booking (/admin/booking) — NEU
- Termin-Typen erstellen (Name, Dauer, Credits-Kosten)
- Anstehende Termine verwalten
- Buchungs-Links kopieren
- Termine absagen

### SuperAdmin Dashboard v2 — NEU
- **Klar getrennt**: 👑 Kunden-Admins (zahlen dir) vs 👥 Abo-Members (zahlen den Admins)
- 3 Tabs: Admins-Tabelle | Members nach WebApp | Aktivität + Plan-Verteilung
- Farbkodierte KPIs mit Borders
- Schnellzugriff inkl. "Eigene KI konfigurieren"

## Alle Admin-Seiten Komplett
| Route | Seite | Status |
|---|---|---|
| /admin | Dashboard | ✅ |
| /admin/members | Mitglieder | ✅ |
| /admin/courses | Kurse verwalten | ✅ |
| /admin/webinars | Webinare | ✅ |
| /admin/vsls | VSLs | ✅ |
| /admin/analytics | Analytics | ✅ |
| /admin/support | Support-Tickets | ✅ |
| /admin/domains | Custom Domains | ✅ |
| /admin/legal | Rechtliches | ✅ |
| /admin/settings | **KI-Agent + Settings** | ✅ NEU |
| /admin/booking | **Smart Booking** | ✅ NEU |

## Nächste Schritte
1. `git pull` auf Production
2. SuperAdmin Login → alle Tabs testen
3. KI-Agent konfigurieren (Persona, Gemini Key)
4. Ersten Kurs + Webinar erstellen
5. flenski-Members einladen (Phase 2)

## Commits
- 356f553: feat: Tenant 0 — SuperAdmin 3-Ebenen-Sidebar
- c3e3b79: chore: Cache-Bust v2.1.0 Tenant 0
- 59b540d: docs: Tenant 0 Plan — Phase A+B+C
- c8c28b7: feat: Admin Settings (KI-Agent, API-Keys, Branding) + Smart Booking
- b9905d1: feat: SuperAdmin Dashboard v2 — Admins vs Members getrennt
- b6079d7: chore: Cache-Bust v2.2.0
