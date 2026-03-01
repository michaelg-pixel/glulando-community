# 🔄 Database Migrations

## Uebersicht

| Nr. | Datei | Beschreibung | Tabellen |
|-----|-------|-------------|----------|
| 007 | `007_chat_images_coaching.sql` | Chat-Upload, Post-Pin, 1:1 Coaching | coaching_sessions, coaching_messages |
| 008 | `008_group_coaching.sql` | Gruppen-Coaching Live-Sessions | group_coaching_rooms, group_coaching_participants, group_coaching_messages, group_coaching_voice_queue, group_coaching_hand_raises, group_coaching_summaries |

## Ausfuehren (manuell auf Server)

```bash
cd /var/www/html
mysql -u root glulando < migrations/008_group_coaching.sql
```

## Migration 008 — Gruppen-Coaching (6 Tabellen)

- `group_coaching_rooms` — Raum-Konfiguration (KI-Provider, Voice, Moderation-Modus, Teilnehmerlimit)
- `group_coaching_participants` — Aktive Teilnehmer mit Status (active/hand_raised/muted/kicked)
- `group_coaching_messages` — Chat-History (User + AI) mit Voice-URL, RAG-Chunks, Kontext-Snapshot
- `group_coaching_voice_queue` — TTS-Job-Queue (queued/processing/completed/failed)
- `group_coaching_hand_raises` — Wortmelde-Queue mit Position und Frage-Vorschau
- `group_coaching_summaries` — Auto-generierte Session-Zusammenfassungen

## Gesamt-DB-Status

52 + 6 = **58 Tabellen** in Produktion.

Alle Migrations in: `/migrations/`
