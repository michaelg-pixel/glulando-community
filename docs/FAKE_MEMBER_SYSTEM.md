# Fake Member System — Dokumentation

> Stand: 28.03.2026 | Version: v4.1 | Erstellt in Session 3+4

## Übersicht

Das Fake-Member-System erzeugt KI-gesteuerte Phantom-Nutzer in Admin-Communities. Diese posten, kommentieren, reagieren und interagieren mit echten Membern — so wirkt die Community von Tag 1 lebendig. Der Admin steuert alles über das Dashboard unter "Community Seeding".

---

## Architektur

### Dateien

| Datei | Version | Zweck |
|---|---|---|
| `src/controllers/FakeMemberController.php` | v2.4 | CRUD, Generierung, Wave-Onboarding, Config API |
| `src/services/FakeMemberCronService.php` | v4.1 | Minutely Cron: Posts, Kommentare, Reactions, Pacing |
| `src/services/FakeMemberMentionService.php` | v1.2 | @mention-Erkennung + Antwort in Character |
| `src/services/FakeMemberExpertReplyService.php` | v1.2 | Experten antworten auf Fachfragen |
| `src/services/FakeMemberImageService.php` | v1.0 | KI-Bildgenerierung für Posts (fal.ai Flux) |
| `src/services/CommentNotificationService.php` | v1.0 | Push + In-App Notifications bei Kommentaren |
| `src/services/SpaceAutoReplyService.php` | v1.8 | Coach-KI-Antworten (verbesserte Prompts) |
| `src/cron/autoreply-queue-v3.php` | v3.4 | Queue-Verarbeitung für Coach-Replies |
| `public/assets/js/admin-fake-members.js` | v4.6 | Admin-UI: Toggle, Generierung, KI-Bilder |

### DB-Tabellen

| Tabelle | Wichtige Spalten |
|---|---|
| `fake_community_members` | id, webapp_id, display_name, avatar_url, persona_type, bio, writing_style, interests, activity_level, preferred_time, is_active, join_after, last_activity_at |
| `fake_member_activities` | fake_member_id, activity_type (post/comment/reaction), target_post_id, content |
| `community_ai_config` | fake_members_enabled, fake_members_count, fake_members_auto_retire, fake_members_retire_threshold, fake_members_min_active, fake_members_ai_images |
| `credit_costs` | feature_key='fake_member_generate' (1 Credit), feature_key='fake_member_image' (2 Credits) |

---

## Features (28.03.2026 implementiert)

### 1. Duplikat-Schutz (v3.7)

**Problem:** Fake Member kommentierten 2x auf demselben Post (gleiche Sekunde), weil ExpertReplyService + regulärer Cron gleichzeitig liefen.

**Lösung:** 3-Ebenen Duplikat-Guard:
1. `findCommentablePost()` — filtert Posts wo Member schon kommentiert hat
2. `findMatchingExpert()` — überspringt Experten die schon auf dem Post sind
3. `insertComment()` — finaler `SELECT id FROM comments WHERE post_id=? AND fake_member_id=?` direkt vor INSERT

Gilt in allen Services: CronService, ExpertReplyService, MentionService.

### 2. @mention-System (v1.2)

Echte User können Fake Member per @Name ansprechen. Der Fake Member antwortet in Character als Reply.

**Matching-Varianten:**
- `@MarkusKlein` → matched (ohne Leerzeichen)
- `@Markus Klein` → matched (mit Leerzeichen)
- `@Markus` → matched (nur Vorname)
- `@markus` → matched (case-insensitive)

**Ablauf:**
```
User kommentiert: "@MarkusKlein was meinst du?"
→ Nächster Cron (< 1 Min)
→ MentionService scannt letzte 30 Min
→ Findet @MarkusKlein → prüft Duplikat
→ Markus antwortet: "Guter Punkt! Ich sehe das ähnlich..."
```

### 3. Expert-Reply-System (v1.2)

Wenn ein Member eine Frage zu Tools/Strategien stellt, springt automatisch ein Experten-Fake-Member ein, dessen Bio/Interests zum Thema passen.

**Keyword-Matching:**
```
Emma fragt: "Welche Tools nutzt du?"
→ Keywords: "tools", "nutzt"
→ Bio/Interests-Matching:
   Markus Klein: "KI, Online Marketing" → Score 7 (expert+3)
   Tim Richter: "YouTube, KI, Marketing" → Score 7 (expert+3)
→ Zufällige Auswahl aus Top 3
→ Markus antwortet: "Ich nutz Canva und CapCut — mega!"
```

**Safeguards:**
- Max 2 Expert-Replies pro Cron-Run
- Frage muss min. 5 Min alt sein
- Expert muss 10 Min Cooldown haben
- Experte kann nicht 2x auf demselben Post

### 4. Kürzere Kommentare (v3.5+)

**Vorher:** Alle Kommentare 150-400 Zeichen, kein einziger kurzer.

**Nachher:**
| Typ | Ultra-kurz | Ein Satz | 1-2 Sätze |
|---|---|---|---|
| Kommentare | 40% (5-10 Worte) | 30% (max 15 Worte) | 30% |
| Replies | 50% (3-6 Worte) | 30% (max 10 Worte) | 20% |

Prompt enthält Beispiele: "Geht mir genauso!", "Mega!", "Kenne ich!", "Sehe ich auch so!"

### 5. Coach-KI verbessert (v1.8)

**Vorher:** Immer "Hey [Name]! 😊" + 3-4 lange Sätze.

**Nachher:**
- Variierte Anfänge — manchmal direkt inhaltlich, manchmal Name, manchmal ohne
- Max 3 Sätze, weniger ist besser
- max_tokens=300 (statt 512), temp=0.8 (statt 0.7)
- Explizit im Prompt: "NICHT immer Hey Name!"
- Beispiele: "Guter Punkt! Probier mal...", "Das kenn ich — bei mir hat X geholfen."

### 6. Realistische Pausen (v4.0)

**Tageslimits pro Member:**
| Activity Level | Max Posts | Max Kommentare | Max Gesamt |
|---|---|---|---|
| high | 2 | 3 | 6 |
| medium | 1 | 2 | 4 |
| low | 1 | 1 | 2 |

**Cooldowns:**
| Level | Vorher | Nachher |
|---|---|---|
| high | 15 Min | 45 Min |
| medium | 15 Min | 60 Min |
| low | 15 Min | 90 Min |

**Ruhetage:** ~20% der Member machen an jedem Tag gar nichts (deterministisch per `crc32(id + dayOfYear)`).

**Fallback:** Post-Limit erreicht → kommentiert stattdessen. Kommentar-Limit → gibt Reaction. Alles voll → nichts mehr.

### 7. Wave-Onboarding (v2.3)

Neue Fake Member kommen nicht alle gleichzeitig, sondern in Wellen über 5-7 Tage.

**Wellenverteilung (bei 10 Membern):**
| Welle | Zeitpunkt | Anteil | Anzahl |
|---|---|---|---|
| 1 | Sofort | 30% | 3 ("Gründungsmitglieder") |
| 2 | 12-28h | 20% | 2 |
| 3 | 1-2 Tage | 20% | 2 |
| 4 | 2-4 Tage | 15% | 2 |
| 5 | 4-7 Tage | 15% | 1 ("Nachzügler") |

**DB:** `join_after DATETIME` Spalte in `fake_community_members`. Hourly Cron aktiviert Member wenn Zeitpunkt erreicht (max 3/Stunde).

**API:** `POST /admin/fake-members/generate` mit `staggered: true` (default) oder `false` für sofortige Aktivierung.

### 8. KI-Bilder in Posts (v4.1)

Fake Member können automatisch KI-generierte Bilder in ihren Posts haben.

**Ablauf:**
```
Cron: Tom postet über "Mein Homeoffice-Setup..."
→ FakeMemberImageService prüft:
  ✅ fake_members_ai_images = 1 (Admin aktiviert)
  ✅ fal.ai Key vorhanden
  ✅ Zufall: 18 ≤ 25 → Bild!
  ✅ Keyword "homeoffice" matched
  ✅ Credits vorhanden
→ fal.ai Flux Schnell generiert Bild
→ Download nach /uploads/{wid}/fm_xxx.jpg
→ Post mit media_url + media_type='image'
→ 2 Credits abgezogen
```

**Kosten & Marge:**
| | Betrag |
|---|---|
| Admin zahlt | 2 Credits = €0,18 |
| API-Kosten (fal.ai Flux Schnell) | €0,01 |
| **Marge** | **€0,17 (94,4%)** |

**Voraussetzungen:**
1. Admin aktiviert Toggle "KI-Bilder in Posts" in Community Seeding
2. fal.ai API Key unter Admin → Integrationen eingetragen
3. Credits im Admin-Pool vorhanden

**Topic-Matching:** Bild wird nur generiert wenn Post-Text Keywords enthält wie: erfolg, tool, workspace, screenshot, strategy, instagram, youtube, homeoffice, motivation, tipp, etc.

**Prompt-Stil per Persona:**
- expert → "professional workspace, clean desk, modern tech"
- motivator → "bright, uplifting, sunrise, positive energy"
- newbie → "cozy home office, laptop, coffee, learning"
- storyteller → "warm, personal, lifestyle photo style"

### 9. Push-Notifications (v1.0)

**Vorher:** Kein echtes Mitglied bekam eine Benachrichtigung wenn jemand kommentierte.

**Nachher:** Alle 6 Kommentar-Quellen senden jetzt In-App + Push:

| Quelle | Service | Wer wird benachrichtigt |
|---|---|---|
| Echter User kommentiert | CommentController v1.7 | Post-Autor + Parent-Kommentar-Autor |
| Fake-Member kommentiert | FakeMemberCronService v3.9 | Post-Autor (echte User) |
| Fake-Member @mention | FakeMemberMentionService v1.2 | User der @mentioned hat |
| Experte antwortet | FakeMemberExpertReplyService v1.2 | Frage-Steller |
| Coach antwortet (Post) | SpaceAutoReplyService v1.8 | Post-Autor |
| Coach antwortet (Kommentar) | autoreply-queue-v3 v3.4 | Kommentar-Autor + Post-Autor |

**Safeguards:**
- Deduplizierung: Gleicher Typ + Post innerhalb 5 Min → nur 1 Notification
- Fake-Member-Posts bekommen KEINE Notification
- Admin bekommt KEINE Notification bei eigenen Kommentaren
- Push: `tag: "comment-{postId}"` → pro Post gruppiert

### 10. Avatare (v2.2+)

**Keine echten Menschenfotos mehr.** randomuser.me komplett entfernt.

**Avatar-Mix:**
- 55% realistische DiceBear (6 Styles: notionists-neutral, avataaars-neutral, personas, etc.)
- 25% fun DiceBear (glass, big-smile, bottts-neutral, shapes)
- 20% Initialen (bunte Hintergründe)

KI-generierte Gesichter (fal.ai) sind im Code vorbereitet, aber nicht aktiv.

---

## Cron-Ablauf

### Minutely (run.php)
```
1. FakeMemberMentionService::handleMentions()      → @mentions beantworten
2. FakeMemberExpertReplyService::handleExpertReplies() → Fachfragen matchen
3. Seed new members (wenn join_after erreicht)
4. canAct() Check (Cooldown + Tageslimit + Ruhetag)
5. Pick random active member → post/comment/reaction
6. Wenn Post → FakeMemberImageService::maybeGenerateImage() (25% Chance)
```

### Hourly (runHourlyMaintenance)
```
1. activateScheduledMembers() → Wave-Onboarding (max 3/Stunde)
2. autoRetireGradual() → Fake-Member ausblenden wenn echte Member kommen
```

---

## Admin-Einstellungen (API)

### GET /admin/fake-members/config
```json
{
  "fake_members_enabled": 1,
  "fake_members_count": 25,
  "fake_members_auto_retire": 1,
  "fake_members_retire_threshold": 10,
  "fake_members_min_active": 5,
  "fake_members_ai_images": 0,
  "credit_cost_per_member": 1,
  "credit_cost_per_image": 2,
  "fal_key_available": false
}
```

### POST /admin/fake-members/config
Alle Felder optional, nur gesetzte werden aktualisiert.

### POST /admin/fake-members/generate
```json
{ "count": 10, "staggered": true }
```
Response enthält `active_now` + `scheduled` Counts.

---

## Credit-Kosten

| Feature Key | Credits | API-Kosten | Marge |
|---|---|---|---|
| `fake_member_generate` | 1 (€0,09) | €0,00 | 100% |
| `fake_member_image` | 2 (€0,18) | €0,01 | 94,4% |

Sichtbar und editierbar im SuperAdmin unter `/superadmin/credit-costs` (Kategorie "Media").

---

## DB-Änderungen (28.03.2026)

```sql
ALTER TABLE fake_community_members ADD COLUMN join_after DATETIME DEFAULT NULL;
ALTER TABLE community_ai_config ADD COLUMN fake_members_ai_images TINYINT(1) DEFAULT 0;
INSERT INTO credit_costs (feature_key, category, credits_required, api_cost_eur, ...) 
  VALUES ('fake_member_image', 'media', 2, 0.01, ...);
```

---

## Bekannte Einschränkungen

1. **Alte Kommentare** — Posts/Kommentare die vor den Prompt-Verbesserungen erstellt wurden, haben noch den alten "Hey Name! 😊" Stil + lange Texte. Neue werden kürzer und natürlicher.

2. **fal.ai Key** — KI-Bilder funktionieren nur wenn der Admin einen fal.ai Key unter Integrationen eingetragen hat. Ohne Key wird der Toggle ausgegraut.

3. **Keine echten Uploads** — Fake Member können keine echten Bilder "hochladen". Die KI-Bilder werden server-seitig generiert und per `media_url` ins POST geschrieben.

4. **Gleiche Experten-Empfehlungen** — Wenn zwei Experten die gleichen Keywords in Bio/Interests haben, können sie ähnliche Tool-Empfehlungen geben (z.B. beide "Canva + TubeBuddy"). Der Duplikat-Guard verhindert aber, dass beide auf denselben Post antworten.

5. **Cron muss aktiv sein** — Alle Features benötigen den minutely + hourly Cron in CloudPanel.
