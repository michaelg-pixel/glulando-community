# Webinar-Modul (SuperAdmin) — Glulando Lite

**Stand:** 25.06.2026
**Branch:** `glulando-lite`
**Scope:** Evergreen-Webinar-System für den SuperAdmin-Tenant (i.d.R. `webapp_id = 1`).
Verkaufs-/Funnel-Webinar mit KI-Coach-Chat, einbettbarem Anmeldeformular und Splittest.

---

## 1. Überblick

Ein vollständiges Evergreen-Webinar-System mit drei öffentlichen Berührungspunkten und einem SuperAdmin-Backend:

1. **Anmeldung** — einbettbares Formular (`webinar-embed.js`) auf eigenen/fremden Landeseiten oder die interne Anmeldeseite. E-Mail-Weg **oder** WhatsApp-Weg (DMChamp), Splittest-fähig.
2. **Webinarraum** — Vollbild-Player (MP4/YouTube/Bunny/Vimeo) mit Live-Sync, Warteraum, Fake-Chats, CTA-Einblendung und KI-Coach-Chat.
3. **KI-Chat** — Teilnehmer stellen Fragen, ein KI-Coach antwortet in Persona (DSGVO-konforme Provider-Chain, EU-AI-Act-Badge).
4. **SuperAdmin** — CRUD, Terminplanung (pro-Tag-Slots + JIT), Fake-Chats, Splittest-Auswertung.

Design durchgängig **mobil-first**, DACH/Deutsch (Du-Form).

---

## 2. Datenmodell (relevante Tabellen)

### `webinars` (Kern)
Wichtige Felder:

| Feld | Typ | Zweck |
|---|---|---|
| `id`, `webapp_id` | bigint | Tenant-Zuordnung |
| `title`, `description`, `slug` | varchar/text | Inhalt + URL-Slug |
| `video_url`, `duration_minutes` | varchar/int | Player-Quelle + Länge |
| `status` | enum(`upcoming`,`live`,`ended`) | Soft-Delete = `ended` |
| `type` | enum(`live`,`evergreen`,`replay`) | i.d.R. `evergreen` |
| `chat_enabled` | tinyint | KI-Chat an/aus |
| `evergreen_schedule` | **json** | Terminplan (siehe §4) |
| `registration_required` | tinyint | Raum nur mit gültigem Reg-Token |
| `replay_available` | tinyint | Replay-Route erlaubt |
| `moderator_name`, `moderator_image_url` | varchar | Coach-Persona |
| `offer_title`, `offer_price`, `offer_url` | varchar/decimal | Angebot (CTA/KI-Hinweis) |
| `cta_timestamp`, `cta_text`, `cta_button_text`, `cta_url`, `cta_urgency_text`, `cta_expires_after` | div. | CTA-Einblendung im Player |
| `fake_viewer_count`, `fake_viewer_growth` | int/float | Zuschauer-Counter |
| `whatsapp_optin_url` | varchar | DMChamp-Link (WhatsApp-Weg) |
| `waiting_slides` | text(json) | Warteraum-Slideshow (URL-Array) |
| `seats_total`, `seats_sold`, `seats_display`, `scarcity_text`, `countdown_expires_at` | div. | Verknappung |

### `webinar_scripts` (Wissensbasis für KI-Chat)
`webinar_id` (UNI), `script_outline` (json), `script_text` (longtext), `pipeline_log`.
→ `script_text` ist die **Wissensbasis** des KI-Coachs (1:1 pro Webinar, kein RAG).

### `webinar_registrations` (Anmeldungen + Splittest)
`webinar_id`, `webapp_id`, `name`, `email`, `optin_token`, `token_expires_at`,
`confirmed`, `selected_date`, `selected_time`, `variant`, `newsletter_optin`,
`source` (`email` | `whatsapp_click`), `attended`.

### `webinar_fake_chats` (zeitgesteuerte Chats)
`webinar_id`, `webapp_id`, `name`, `message`, `show_at_second`
(negativer Wert = Warteraum vor Start).

### `webinar_chat_log` (KI-Chat-Log + Rate-Limit-Quelle)
`webinar_id`, `ip`, `question`, `answer(2000)`, `created_at`.

> Kein DB-Schema-Change nötig — alle Tabellen existieren bereits.

---

## 3. Komponenten / Dateien

### Controller
| Datei | Zweck |
|---|---|
| `src/controllers/SuperAdminWebinarController.php` | CRUD + Schedule-Bau + Splittest-Stats + Fake-Chats (SuperAdmin, Auth) |
| `src/controllers/WebinarEmbedController.php` | Public Anmelde-API (config / register / wa-click), CORS offen |
| `src/controllers/WebinarFunnelController.php` | SSR-Webinarraum (`/webinarraum/{slug}/live|replay|danke`) |
| `src/controllers/WebinarChatController.php` | Public KI-Chat-Endpoint (Rate-Limit + KI-Antwort) |

### Routen
| Datei | Mount |
|---|---|
| `src/routes/routes-superadmin-webinars.php` | `/api/v1/superadmin/webinars` (Auth + SuperAdmin) |
| `src/routes/routes-webinar-embed.php` | `/api/v1/webinar-embed/{slug}` (public) |
| `src/routes/routes-webinar-chat.php` | `/api/v1/webinar-chat/{id}` (public) |
| Webinarraum-Routen | `/webinarraum/{slug}/...` (Dispatch in `public/index.php`, Alias `/w/{slug}`) |

### Views (SSR)
`public/views/webinarraum.php`, `public/views/webinar-danke.php`.

### Frontend-JS
| Datei | Zweck |
|---|---|
| `public/assets/js/webinar-embed.js` | Anmeldeformular (mobil, grün-CTA, `gl-we-`-Prefix) |
| `public/assets/js/webinar-room.js` | Player-Sync, Fake-Chat-Timing, KI-Chat-UI, CTA, Counter |
| `public/assets/js/superadmin-webinars.js` | SuperAdmin-Editor (Liste/Anlegen/Bearbeiten) |

### CSS
`public/assets/css/webinar-landing.css`.

### Services (genutzt)
`AiService` (KI-Antwort + Provider-Chain), `AiKeyResolver` (Tenant-Keys),
`WebinarEmailService` (Bestätigungsmail), `AutoresponderService` (Newsletter-Opt-in).

---

## 4. Terminplanung (Schedule)

Gespeichert als JSON in `webinars.evergreen_schedule`. Gebaut von
`SuperAdminWebinarController::buildScheduleJson()`.

```json
{
  "slots": { "mon": ["18:00","20:00"], "tue": ["19:00"], "sat": ["10:00"] },
  "show_days_ahead": 2,
  "jit": { "enabled": false, "interval": 15 },
  "days":  ["mon","tue","sat"],
  "times": ["10:00","18:00","19:00","20:00"]
}
```

- **`slots`** — pro Wochentag eigene Uhrzeiten (bevorzugt).
- **`show_days_ahead`** — wie viele Tage im Voraus das Anmeldeformular Termine zeigt (0–7).
- **`jit`** — „Just in time": nächster Start in X Minuten (`interval`, min. 5).
- **`days` / `times`** — abgeleitete Union zur **Abwärtskompatibilität** (altes Embed-/Room-JS).

### Eingabe-Felder (Editor → API)
- bevorzugt: `schedule_slots` = `{mon:[...],...}` + `show_days_ahead` + `jit_enabled` / `jit_interval`
- Fallback: `schedule_days[]` + `schedule_times[]` (global → wird auf Slots expandiert)

### Slot-Berechnung
- **Anmeldeformular:** `WebinarEmbedController::buildSlots()` — liest `slots`, respektiert `show_days_ahead`, expandiert JIT, Fallback „Sofort starten". Begrenzt auf 12 Slots.
- **Webinarraum (Live-Sync):** `webinar-room.js → slotInfo()` — findet aktuellen/nächsten Slot, blockt Seek, hält Player synchron (MP4: `seeking`-Event; YouTube: 5-s-Resync; Toleranz 30 s).

---

## 5. Anmelde-Flow (Embed)

### Einbinden auf beliebiger Seite
```html
<div id="gl-webinar"
     data-webinar="SLUG"
     data-variant="A"
     data-mode="both"
     data-api="community.glulando.de"></div>
<script src="https://community.glulando.de/assets/js/webinar-embed.js" defer></script>
```
- `data-mode`: `both` | `email` | `whatsapp` (Default vom Server: `both`, wenn WA-URL gesetzt, sonst `email`).
- `data-variant`: Splittest-Kennung (A/B…).

### API
| Methode | Pfad | Zweck |
|---|---|---|
| GET | `/api/v1/webinar-embed/{slug}` | Config: Titel, Slots, WA-URL, mode |
| POST | `/api/v1/webinar-embed/{slug}/register` | E-Mail-Anmeldung → Raum-Link |
| POST | `/api/v1/webinar-embed/{slug}/wa-click` | WhatsApp-Klick-Tracking |

### E-Mail-Weg
1. Formular: Termin-Select + Name + E-Mail + Datenschutz-Pflicht-Checkbox + optionaler Newsletter-Opt-in.
2. `register()` speichert in `webinar_registrations` (`source='email'`, `confirmed=1`, `optin_token`, 30 Tage gültig).
3. **Sofort** Raum-Link zurück: `https://{subdomain}.glulando.de/webinarraum/{slug}/live?reg={token}`.
4. **Hintergrund:** Bestätigungsmail (`WebinarEmailService::onConfirm`).
5. **Newsletter nur bei Opt-in:** `consent_log`-Eintrag (DSGVO) + `AutoresponderService::subscribe` — getrennt vom Webinar-Zugang.

### WhatsApp-Weg
`wa-click()` protokolliert den Klick als Lead-Signal (`source='whatsapp_click'`), dann öffnet das JS den DMChamp-Link (hängt `?text=` an, wenn nicht vorhanden).

### Compliance
- Datenschutz-Checkbox Pflicht (422 ohne Zustimmung).
- Double-Opt-in-Pfad für Newsletter über `consent_log` + Autoresponder.
- EU-AI-Act-Hinweis im Raum (KI-Badge).

---

## 6. Webinarraum

Routen (SSR, `X-Robots-Tag: noindex`):
- `/webinarraum/{slug}/live` — Vollbild-Raum. Optionaler `?reg={token}` markiert `attended=1`. Bei `registration_required=1` ohne gültigen Token → Redirect zur Anmeldung.
- `/webinarraum/{slug}/replay` — frei spulbar (nur wenn `replay_available=1`).
- `/webinarraum/{slug}/danke` — Danke-Seite (`thank_you_config`).

Der Room rendert `webinarraum.php` mit `webinar-room.js` und bekommt:
`$scheduleVar` (komplettes Schedule-JSON für Live-Sync), `$fakeChatsVar`,
`$regVar`, `$modeVar` (`live`/`replay`).

Player-Features: Live-Sync + Seek-Block, Warteraum-Slideshow, Pre-Start-Fake-Chats (negative `show_at_second`), Viewer-Counter, CTA-Einblendung mit Ablauf-Timer, iOS-Autoplay-Join-Overlay.

---

## 7. KI-Coach-Chat

### Endpoint
`POST /api/v1/webinar-chat/{id}` — Body `{ message, name }`. **Public** (kein Auth).

### Ablauf (`WebinarChatController::send`)
1. Webinar prüfen (existiert, `status != 'ended'`, `chat_enabled = 1`).
2. **Rate-Limit** pro IP + Webinar:
   - min. **15 s** Abstand zwischen Fragen,
   - max. **30 Fragen/Tag**,
   - max. **500 Zeichen** pro Frage.
3. **KI-Antwort** (`generateAnswer`):
   - Modell via `AiService::resolveModel($wid, 'coaching')`.
   - **Persona** (`buildPersona`) aus `moderator_name`, `title`, `description`, `offer_*`.
   - **Teilnehmer-Name** (`cleanName`): nur Vorname, Injection-Zeichen entfernt, max 40 Zeichen, Platzhalter („Du"/„Gast") ignoriert → personalisierte Ansprache.
   - **Transkript-Kontext** (`loadScript`): `webinar_scripts.script_text`, auf 3000 Zeichen gekürzt, als Wissensbasis im Prompt.
   - **Kurz-Historie** (`buildHistory`): letzte bis zu 4 Q&A derselben IP (chronologisch, Fallback-Antworten ausgeschlossen).
   - `AiService::chat(system, messages, model, wid, temp=0.7, maxTokens=320)`.
4. Antwort wird in `webinar_chat_log` geloggt (defensiv).
5. Response: `{ reply, coach_name, ai_generated: true }`.

### Provider-Chain (`AiService`)
Tenant-Keys über `AiKeyResolver`. DSGVO-Reihenfolge im Fallback:
**Claude → OpenAI → DeepSeek → Groq → Mistral → Gemini**
(Claude/OpenAI haben automatischen DPA; Gemini Free-Tier ist nicht DSGVO-konform — nur Tenant-eigene Paid-Keys).
Default-Modell: `claude-haiku-4-5-20251001`. Gemini 2.5: `thinkingBudget=0` gegen Truncation.

### Guardrails (System-Prompt)
- Deutsch, Du-Form, 2–4 Sätze, on-topic, kein Markdown.
- Keine erfundenen Fakten/Zahlen/Garantien, kein Erfolgsversprechen.
- Keine medizinische/rechtliche/Anlage-/Steuerberatung → Verweis an Fachleute.
- Antwortet bevorzugt aus dem Webinar-Skript; was dort fehlt, wird nicht erfunden.

### EU-AI-Act
`ai_generated: true` + 🤖-KI-Badge im Room-JS (`addMsg(..., 'ai')`).

### Fail-safe
Jeder KI-Fehler (kein Key, Timeout, Provider down) → freundlicher Fallback
(„Danke für deine Frage! Der Coach geht gleich darauf ein."). Der Chat bricht nie,
keine 500er an öffentliche Teilnehmer.

---

## 8. SuperAdmin-Backend

Mount: `/api/v1/superadmin/webinars` (Auth + `RoleMiddleware::superadmin`).
Statische Sub-Routen **vor** `{id}`-Wildcards (Capture-Konflikt vermeiden).

| Methode | Pfad | Aktion |
|---|---|---|
| GET | `/` | Liste (+ Reg-Zähler email/WA) |
| POST | `/` | anlegen |
| GET | `/{id}` | Detail |
| PATCH | `/{id}` | aktualisieren |
| DELETE | `/{id}` | löschen (soft → `status=ended`) |
| GET | `/{id}/stats` | Splittest-Auswertung |
| GET | `/{id}/chats` | Fake-Chats auflisten |
| POST | `/{id}/chats` | Fake-Chat anlegen |
| DELETE | `/{id}/chats/{cid}` | Fake-Chat löschen |

- **Tenant-Auflösung:** `$GLOBALS['webapp_id']`, Fallback erste aktive Webapp.
- **Slug:** Umlaut-Mapping + eindeutig pro Tenant (`-2`, `-3`…).
- **Uploads:** über bestehende `/api/v1/upload/*`-Endpoints; gespeichert werden nur URLs.

### Splittest-Auswertung (`stats`)
Pro `variant`: Anmeldungen (`source=email`), Teilnahmen (`attended=1`),
WhatsApp-Klicks, Show-up-Rate. Plus Totals inkl. Newsletter-Opt-ins.

---

## 9. Datenflüsse (kompakt)

**Anmeldung → Raum:**
```
Landeseite (embed.js)
  → GET  /webinar-embed/{slug}        (Slots)
  → POST /webinar-embed/{slug}/register
      → webinar_registrations (token)
      → Raum-Link zurück + Bestätigungsmail (BG)
  → /webinarraum/{slug}/live?reg=token  (attended=1)
```

**KI-Chat:**
```
Raum (room.js)
  → POST /webinar-chat/{id} {message,name}
      → Rate-Limit (IP+Webinar)
      → Persona + Name + script_text + Historie
      → AiService.chat() (DSGVO-Chain)
      → webinar_chat_log
  → {reply, coach_name, ai_generated:true}  → 🤖-Badge
```

---

## 10. Deploy

```bash
cd /home/glulando/htdocs/glulando.de && git pull origin glulando-lite
# PHP-Änderungen (Controller):
sudo systemctl restart php8.5-fpm
# Nur JS/CSS:
# Cloudflare "Purge Everything" + Hard-Refresh
```
- Keine neue Klasse → **kein** `composer dump-autoload` nötig.
- Kein DB-Schema-Change.

---

## 11. Versionsstand der Bausteine

| Komponente | Version | Letzter relevanter Stand |
|---|---|---|
| `SuperAdminWebinarController` | v1.1 | pro-Tag-Slots + `show_days_ahead` |
| `WebinarEmbedController` | v1.1 | `buildSlots()` nutzt Slots + `show_days_ahead` (Fallback days/times) |
| `WebinarChatController` | v1.2 | echte KI-Antwort + Teilnehmer-Name + Transkript-Kontext |
| `WebinarFunnelController` | v1.0 | SSR-Raum (live/replay/danke) |
| `webinar-room.js` | v1.4 | pro-Tag-Slots, Wartemusik entfernt |
| `webinar-embed.js` | v1.0 | server-getriebenes Anmeldeformular |

---

## 12. Offene Punkte / Ideen

- **Skript-Pflege im Editor:** `webinar_scripts.script_text` aktuell über Pipeline/DB; ein UI-Feld im SuperAdmin-Editor würde den KI-Kontext direkt pflegbar machen.
- **Transkript statt Skript:** bei vorhandenem echten Transkript (z. B. aus Video) als zusätzliche/alternative Wissensbasis.
- **Coach-Avatar im Chat:** `moderator_image_url` neben KI-Antworten anzeigen.
- **Chat-Moderation:** auffällige Fragen im SuperAdmin sichtbar machen (Log existiert bereits).
