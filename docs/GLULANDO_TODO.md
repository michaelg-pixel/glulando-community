# GLULANDO — Vollstaendige TODO-Liste
## Stand: 03. April 2026

> Letztes Update: **Bug-Fixes + Kurs-Pipeline Upgrade** (03.04.2026)

---

## SEIT LETZTEM UPDATE ERLEDIGT (03.04.2026)

### Login-Blocker gefixt
- `routes-gc-autopilot.php` nutzte String-Format `"$gc@method"` statt `[Class::class, 'method']`
- Crashte den Router bei JEDEM Request → Login unmoeglich

### Admin Home: 3 Bugs gefixt (v4.1)
- **BUG-1 Umsatz:** `purchase_30d * 0.09` statt `usage_30d * 0.09` (Frontend + Widgets)
- **BUG-2 Voice:** Fake-Timer durch echte `SpeechRecognition` API (de-DE) ersetzt
- **BUG-4 Community-Switch:** CustomEvent wird jetzt dispatcht → `admin-home-community-switch.js` reagiert

### Niche-Finder CSS Redesign (v2.0)
- Light-first Design mit expliziten `body.dark` Selektoren
- Vorher: `@media (prefers-color-scheme: dark)` wurde ignoriert → immer dunkel

### Kurs-Pipeline v1.5: Language + Untertitel + Enhanced Video
- **Language:** Pipeline-Prompt ist jetzt dynamisch DE/EN, durchgereicht von Niche-Finder → Queue → Pipeline
- **Untertitel:** `SrtGeneratorService` generiert SRT aus Skripten, `BunnyService::addCaptions()` laedt sie hoch
- **Enhanced Video:** `EnhancedVideoRenderer` entscheidet automatisch:
  - Visuelles Thema + PEXELS_API_KEY → Stock-Video B-Roll
  - fal.ai Key → 3 KI-Bilder mit Ken Burns (Zoom/Pan)
  - Fallback → Standbild (wie bisher)
- Neuer Service: `PexelsService` (kostenlose Stock-Videos)

### Dateien (03.04.2026)
- PHP Neu (3): `SrtGeneratorService.php`, `PexelsService.php`, `EnhancedVideoRenderer.php`
- PHP Aktualisiert (3): `CourseGeneratorPipeline.php` v1.5, `CourseGenerationQueueHandler.php` v1.5, `routes-gc-autopilot.php`
- JS Aktualisiert (1): `admin-home.js` v4.1
- CSS Aktualisiert (1): `niche-finder.css` v2.0
- app.php: CSS v158
- scripts.json: v924 → v925

---

## BUG-REPORT: Gefundene Bugs in neuem Code (03.04.2026)

### BUG-A: EnhancedVideoRenderer — FFmpeg Input-Index Mismatch (HOCH)
**Datei:** `EnhancedVideoRenderer.php` → `renderMultiSlide()`
**Problem:** Loop nutzt PHP-Array-Index `$i` fuer FFmpeg Input-Referenz `[{$i}:v]`. Wenn ein Bild in der Mitte fehlt (file_exists false → continue), stimmen die Indices nicht mehr. FFmpeg bekommt z.B. Input 0,1 aber Filter referenziert `[0:v]` und `[2:v]`.
**Fix:** Separaten Counter `$inputIdx` einfuehren statt `$i`.

### BUG-B: Kurs-Massenproduktion — 1 Kurs pro Cron-Run (MITTEL)
**Datei:** `CourseGenerationQueueHandler.php` → `run()`
**Problem:** `if ($running->cnt >= 1) return;` → maximal 1 Kurs gleichzeitig. Bei 100 Kursen × ~5 Min = **8+ Stunden** sequentiell.
**Fix:** Parallelitaet auf 2-3 erhoehen oder Worker-Pool mit Background-Prozessen.

### BUG-C: 3 fal.ai Bilder pro Lektion = hohe Kosten (MITTEL)
**Datei:** `CourseGeneratorPipeline.php` → `generateChapterImages()`
**Problem:** 100 Kurse × 5 Lektionen × 3 Bilder = 1500 fal.ai API-Calls. Kostet ca. $15-30 je nach Modell.
**Fix:** Konfigurierbar machen: Admin waehlt zwischen 1 Bild (guenstig) und 3 Bilder (Ken Burns).

### BUG-D: Pexels API ohne Rate-Limiting (NIEDRIG)
**Datei:** `PexelsService.php`
**Problem:** Bei 500 Lektionen koennte Pexels rate-limiten. Kein `sleep()` zwischen Calls.
**Fix:** `usleep(200000)` zwischen Suchen einfuegen.

---

## VORHER ERLEDIGT (27.03.2026)

### Admin Home Bug-Audit — Backend-Fixes
- KI-9: Credit-Tracking bei Intelligence ✅
- KI-10: Smart Focus basierend auf Anomalien ✅
- KI-11: Gestern-Hinweis bei altem Briefing ✅
- KI-12: COALESCE fuer NULL Credits ✅
- BUG-3: queryOne statt query ✅
- BUG-5/6: #ah-wave + 100ms Interval entfernt ✅

### Mobile Admin + AutoPost KI-Autopilot (27.03)
- Sidebar-Backdrop Fix, neue Rail-Navigation
- AutoPost-Box Mobile optimiert, KI-Autopilot Feature

---

## KRITISCH — Muss vor Launch gefixt werden

### 1. Auth und Token-System — Refresh-Mismatch
**Problem:** Backend liest Refresh-Token aus HttpOnly-Cookie, Frontend sendet per POST-Body aus localStorage.
**Loesung:** Frontend auf Cookie umstellen — fetch mit `credentials: 'include'`.

### 2. SuperAdmin Route-Absicherung
**Problem:** Kein separates `superadmin`-Flag im Router — jeder Admin kann auf `/superadmin/*` zugreifen.
**Loesung:** `{ superadmin: true }` Flag + Pruefung in `Router.resolve()`.

### 3. Stripe Setup (Launch-Blocker!)
`STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`, Webhook registrieren.

### 4. DSGVO: DPAs mit KI-Providern
Keine Auftragsverarbeitungsvertraege mit Google (Gemini), OpenAI, Anthropic.

---

## OFFENE BUGS (Prioritaet)

| # | Bug | Datei | Prioritaet |
|---|-----|-------|-----------|
| A | FFmpeg Index-Mismatch Multi-Slide | EnhancedVideoRenderer.php | HOCH |
| B | 1 Kurs/Cron-Run → 8h fuer 100 Kurse | CourseGenerationQueueHandler.php | MITTEL |
| C | 3 fal.ai Bilder/Lektion = teuer | CourseGeneratorPipeline.php | MITTEL |
| D | Pexels ohne Rate-Limit | PexelsService.php | NIEDRIG |
| E | BUG-7 Doppelter Skeleton CSS | admin-home.js + greeting-patch | NIEDRIG |
| F | BUG-8 Cleanup Interval Race Condition | admin-home.js (300ms setInterval) | NIEDRIG |

---

## DSGVO-MASSNAHMEN

| # | Massnahme | Status |
|---|-----------|--------|
| 1 | PromptAnonymizerService (PII) | Erledigt |
| 2 | DPA Google (Gemini) | TODO |
| 3 | DPA OpenAI | TODO |
| 4 | DPA Anthropic (Claude) | TODO |
| 5 | Datenschutzerklaerung KI-Hinweis | TODO |
| 6 | Consent-Banner Chat | TODO |

---

## FEHLENDE SEITEN

| # | Seite | Status |
|---|-------|--------|
| 1 | /superadmin/webapps | TODO |
| 2 | /superadmin/audit | TODO |
| 3 | /superadmin/domains | TODO |
| 4 | /admin/analytics | TODO |
| 5 | /admin/domains | TODO |
| 6 | /member/affiliate | TODO |

---

## SERVER und DEPLOYMENT

| # | Aufgabe | Status |
|---|---------|--------|
| 1 | Stripe Setup (.env + Webhook) | Launch-Blocker |
| 2 | PEXELS_API_KEY in .env setzen | TODO (kostenlos) |
| 3 | Cronjobs einrichten (CloudPanel) | TODO |
| 4 | Monitoring (UptimeRobot) | TODO |
| 5 | SSL Wildcard | ERLEDIGT |

---

## NACH LAUNCH

| # | Feature | Prioritaet |
|---|---------|-----------|
| 1 | Kurs-Preview vor Produktion | Q2 |
| 2 | Avatar-Videos (MuseTalk + RunPod) | Q3 |
| 3 | Live Avatar 1:1 (Tavus CVI) | Q4 |
| 4 | Remotion Video-Generierung | Q2 |
| 5 | Funnel-Marktplatz | Q2 |
| 6 | Custom Domains (White-Label) | Q3 |
| 7 | Ad Analytics (Google Ads OAuth) | Q2 |
| 8 | Parallele Kursproduktion (Worker-Pool) | Q2 |
| 9 | Kurs-Video Qualitaets-Score | Q2 |

---

## ZUSAMMENFASSUNG (Stand 03.04.2026)

| Kategorie | Gesamt | Erledigt | Offen |
|-----------|--------|----------|-------|
| Kritische Fixes | 4 | 0 | 4 |
| Offene Bugs | 6 | 0 | 6 |
| DSGVO-Massnahmen | 6 | 1 | 5 |
| Fehlende Seiten | 6 | 0 | 6 |
| Server/Deployment | 5 | 1 | 4 |
| Nach Launch | 9 | 0 | 9 |
| **GESAMT** | **36** | **2** | **34** |
