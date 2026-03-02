# Quiz-System — Feature-Dokumentation

## Übersicht
Vollständiges Quiz-System für Videokurse mit KI-Generierung, Fortschritts-Gates und Detail-Statistiken.

## Fragetypen
| Typ | Beschreibung | Auto-Bewertung |
|-----|-------------|----------------|
| single_choice | 4 Optionen, 1 richtig | ✅ |
| multiple_choice | 4 Optionen, 2-3 richtig (exakte Übereinstimmung) | ✅ |
| true_false | Wahr/Falsch | ✅ |
| freetext | Freitext (zukünftig KI-Bewertung) | ❌ |

## Datenbank-Schema (4 Tabellen)

### quizzes
| Spalte | Typ | Beschreibung |
|--------|-----|-------------|
| id | INT PK | |
| webapp_id | INT FK | Tenant |
| course_id | INT FK | Zugehöriger Kurs |
| video_id | VARCHAR NULL | Optional: Kapitel-Quiz |
| title | VARCHAR(255) | Quiz-Titel |
| description | TEXT NULL | Beschreibung |
| pass_percentage | INT DEFAULT 70 | Bestehensgrenze |
| max_attempts | INT DEFAULT 0 | 0 = unbegrenzt |
| time_limit_minutes | INT DEFAULT 0 | 0 = kein Limit |
| shuffle_questions | BOOLEAN | Fragen mischen |
| shuffle_answers | BOOLEAN | Antworten mischen |
| show_correct_answers | BOOLEAN | Nach Abgabe zeigen |
| is_gate | BOOLEAN | Fortschritts-Gate |
| status | ENUM(draft,published) | |
| generated_by | ENUM(manual,ai,mixed) | Herkunft |
| question_count | INT | Auto-Update |
| created_by | INT FK | |

### quiz_questions
| Spalte | Typ |
|--------|-----|
| id | INT PK |
| quiz_id | INT FK |
| type | ENUM(single_choice,multiple_choice,true_false,freetext) |
| question_text | TEXT |
| explanation | TEXT NULL |
| image_url | VARCHAR NULL |
| video_timestamp | INT NULL |
| sort_order | INT |
| points | INT DEFAULT 1 |
| is_active | BOOLEAN DEFAULT 1 |

### quiz_answers
| Spalte | Typ |
|--------|-----|
| id | INT PK |
| question_id | INT FK |
| answer_text | TEXT |
| is_correct | BOOLEAN |
| sort_order | INT |

### quiz_attempts
| Spalte | Typ |
|--------|-----|
| id | INT PK |
| quiz_id | INT FK |
| user_id | INT FK |
| webapp_id | INT FK |
| score | INT |
| max_score | INT |
| percentage | DECIMAL(5,2) |
| passed | BOOLEAN |
| started_at | DATETIME |
| completed_at | DATETIME |
| time_spent_seconds | INT |
| answers_json | JSON |
| attempt_number | INT |

## API-Endpunkte (19)

### Member (AUTH)
| Methode | Pfad | Beschreibung |
|---------|------|-------------|
| GET | /quizzes/course/{courseId} | Alle Quizze eines Kurses |
| GET | /quizzes/{id} | Quiz laden (ohne is_correct) |
| POST | /quizzes/{id}/start | Versuch starten |
| POST | /quizzes/{id}/submit | Antworten abgeben |
| GET | /quizzes/{id}/attempts | Eigene Versuche |
| GET | /quizzes/{id}/gate-status | Gate-Status prüfen |

### Admin (AUTH + ADMIN)
| Methode | Pfad | Beschreibung |
|---------|------|-------------|
| GET | /admin/quizzes | Alle Quizze (optional ?course_id=X) |
| GET | /admin/quizzes/{id} | Quiz mit Fragen + Antworten |
| POST | /admin/quizzes | Neues Quiz erstellen |
| PATCH | /admin/quizzes/{id} | Quiz-Einstellungen ändern |
| DELETE | /admin/quizzes/{id} | Quiz löschen (cascade) |
| PATCH | /admin/quizzes/{id}/publish | Status toggle |
| POST | /admin/quizzes/{id}/questions | Frage hinzufügen |
| PATCH | /admin/questions/{id} | Frage bearbeiten |
| DELETE | /admin/questions/{id} | Frage löschen |
| PATCH | /admin/quizzes/{id}/questions/reorder | Reihenfolge |
| POST | /admin/quizzes/{id}/generate | KI-Generierung (1 Credit) |
| POST | /admin/quizzes/{id}/import | KI-Fragen übernehmen |
| GET | /admin/quizzes/{id}/stats | Statistiken |

## Credit-Kosten
| Feature | Credits | Provider |
|---------|---------|----------|
| course_quiz_generate | 1 | gemini, claude |

## Frontend-Dateien

### Admin (admin-quizzes.js)
- **PageAdminQuizzes**: Quiz-Übersicht mit Kurs-Filter, Status-Toggle, Lösch-Funktion
- **openQuizCreateDialog**: Neues Quiz erstellen (Kurs wählen, Video optional, Einstellungen)
- **openQuizEditor**: 3-Tab-Editor (Fragen / KI-Generierung / Einstellungen)
- **openQuestionEditor**: Modal für Frage erstellen/bearbeiten mit Antwort-Builder
- **renderAiResults**: KI-generierte Fragen anzeigen + selektiv importieren
- **openQuizStats**: Statistik-Modal (Versuche, ⌀ Score, Bestanden-Rate, häufig falsche Fragen)

### Member (member-quiz.js)
- **loadCourseQuizzes**: Widget unter der Lektions-Liste in der Kurs-Detailseite
- **PageQuiz (/quiz/:id)**: Start-Bildschirm mit Quiz-Info + Versuchs-Historie
- **startQuizFlow**: Frage-für-Frage Navigation, Timer, Fortschrittsbalken
- **showQuizResult**: Ergebnis mit Score-Ring, Detail-Feedback, Retry-Button
- **showQuizHistory**: Modal mit bisherigen Versuchen

### Integration
- **member-pages.js**: Kurs-Detail ruft `loadCourseQuizzes()` auf
- **sidebar-patches.js v10**: Quiz-Link in Admin-Sidebar
- **app.php v42**: Neue Scripts eingebunden

## Fortschritts-Gate
Wenn `is_gate = true`:
- Member muss Quiz bestehen, bevor nächstes Kapitel freigeschaltet wird
- `course_progress.quiz_passed` wird bei Bestehen auf `true` gesetzt
- Gate-Status per `/quizzes/{id}/gate-status` abfragbar

## KI-Generierung (Gemini)
- Admin wählt Anzahl (5-15) und Schwierigkeit (easy/medium/hard)
- Kostet 1 Credit pro Generierung
- Gemini analysiert Kurs-/Video-Kontext
- Generiert JSON mit Fragen + Antworten + Erklärungen
- Verteilung: 50% Single Choice, 25% True/False, 25% Multiple Choice
- Admin kann selektiv Fragen übernehmen
