# 🧩 Quiz-System — Feature-Dokumentation

## Übersicht

Admins können Quizze für Videokurse erstellen — manuell oder per KI-Generierung.
Quizze sind optional pro Kapitel und können als Fortschritts-Gate dienen.

## Datenbank

4 neue Tabellen: `quizzes`, `quiz_questions`, `quiz_answers`, `quiz_attempts`
Migration: `migrations/009_quiz_system.sql`

## API-Endpunkte

### Admin (auth + admin required)

| Method | Endpoint | Beschreibung |
|--------|----------|-------------|
| GET | `/admin/quizzes?course_id=X` | Alle Quizze (optional nach Kurs filtern) |
| GET | `/admin/quizzes/{id}` | Quiz mit Fragen + Antworten |
| POST | `/admin/quizzes` | Neues Quiz erstellen |
| PATCH | `/admin/quizzes/{id}` | Quiz-Einstellungen ändern |
| DELETE | `/admin/quizzes/{id}` | Quiz löschen (cascade) |
| PATCH | `/admin/quizzes/{id}/publish` | Veröffentlichen/Entwurf |
| POST | `/admin/quizzes/{id}/questions` | Frage hinzufügen |
| PATCH | `/admin/questions/{id}` | Frage bearbeiten |
| DELETE | `/admin/questions/{id}` | Frage löschen |
| PATCH | `/admin/quizzes/{id}/questions/reorder` | Reihenfolge ändern |
| POST | `/admin/quizzes/{id}/generate` | KI-Fragen generieren (1 Credit) |
| POST | `/admin/quizzes/{id}/import` | KI-Fragen übernehmen |
| GET | `/admin/quizzes/{id}/stats` | Quiz-Statistiken |

### Member (auth required)

| Method | Endpoint | Beschreibung |
|--------|----------|-------------|
| GET | `/quizzes/course/{courseId}` | Alle publizierten Quizze eines Kurses |
| GET | `/quizzes/{id}` | Quiz laden (ohne is_correct) |
| POST | `/quizzes/{id}/start` | Versuch starten |
| POST | `/quizzes/{id}/submit` | Versuch einreichen + Auswertung |
| GET | `/quizzes/{id}/attempts` | Eigene Versuche |
| GET | `/quizzes/{id}/gate-status` | Gate-Status prüfen |

## Credits

- `course_quiz_generate`: 1 Credit pro KI-Generierung
- Manuelles Erstellen: kostenlos

## Controller

Datei: `src/controllers/QuizController.php`

## Fragetypen

- `single_choice` — 4 Optionen, 1 richtig
- `multiple_choice` — 4 Optionen, 2-3 richtig
- `true_false` — Wahr/Falsch
- `freetext` — Freitext (keine Auto-Bewertung)

## Fortschritts-Gate

Wenn `is_gate = true`: Nächstes Kapitel erst nach Bestehen freigeschaltet.
`course_progress.quiz_passed` wird bei Bestehen auf `1` gesetzt.
