# Kurs-Hinweis vor Kursstart (Gesundheits-Disclaimer)

Einmaliges Pflicht-Pop-up beim ersten Aufruf eines Kurses. Rechtlich eine
**Kenntnisnahme** (Aufklärung / Haftungsabgrenzung), kein Consent nach Art. 9
DSGVO — beim Videokurs werden keine Gesundheitsdaten verarbeitet.
Abgrenzung: Erfolgs-Tagebuch = echte Einwilligung Art. 9 (widerrufbar).

## Status

Voll mandantenfähig. Kein Hardcode auf `webapp_id=1`.
Pro Kurs schaltbar, damit White-Label-Tenants ohne Gesundheitsbezug nicht
betroffen sind.

## Datenmodell

`courses`:

| Spalte | Typ | Default | Bedeutung |
|---|---|---|---|
| `disclaimer_required` | tinyint(1) | 0 | Gate an/aus |
| `disclaimer_text` | text | NULL | leer = Standardtext aus Controller |
| `disclaimer_version` | varchar(20) | 1.0 | Bump bei Textänderung |

Nachweis in `consent_log`:
`consent_type='course_disclaimer'`, `ref_id`=Kurs-ID,
`ref_label`=Kurstitel (Momentaufnahme, bleibt nach Rename/Delete gültig),
`version`, `action='accepted'`, `ip_address`, `user_agent`.

## Komponenten

| Ebene | Datei |
|---|---|
| Member-API | `src/controllers/CourseDisclaimerController.php` |
| Admin-API | `src/controllers/AdminCourseDisclaimerController.php` |
| Admin-UI | `public/assets/js/admin-course-disclaimer-toggle-patch.js` |
| Member-UI | `public/assets/js/member-course-disclaimer-patch.js` |

### Endpoints

```
GET  /api/v1/courses/{slug}/disclaimer          Status + Text
POST /api/v1/courses/{slug}/disclaimer/accept   Kenntnisnahme
GET  /api/v1/admin/courses/{id}/disclaimer      Status + default_text + accept_count
PUT  /api/v1/admin/courses/{id}/disclaimer      { required: 0|1, text: string }
```

Alle Queries sind `webapp_id`-gescoped.

## Admin-Bedienung

Kurse → Kurs bearbeiten → Button **⚕️ Hinweis** (neben „💳 Abrechnung",
Anker `#ce-billing`) → Schalter aktivieren → Speichern.
Textfeld leer lassen = geprüfter Standardtext (max. 5.000 Zeichen bei
eigenem Text; Zeilen mit `- ` werden als Liste gerendert).

## Versionierung

Ändert der Admin den Text, bumpt `AdminCourseDisclaimerController::bump()`
die Version (`1.0 → 1.1`, `1.9 → 2.0`). `CourseDisclaimerController::accepted()`
prüft die Version mit → alle Mitglieder bestätigen erneut.
Ohne Bump wäre eine alte Bestätigung fälschlich für neuen Inhalt gültig.
Das Modal warnt vorher, wenn bereits Bestätigungen existieren.

## Admin-Doku im Produkt

Help-Center-Artikel `kurs-hinweis-gesundheit` (Kategorie `community`,
`help_articles` ID 13). Wird von der KI-Bubble per RAG mitgelesen.

## Empfehlung

Für jeden Kurs mit Ernährungs-, Trainings- oder Gesundheitsempfehlungen
aktivieren (HWG/UWG — unerlaubte Heilversprechen).
