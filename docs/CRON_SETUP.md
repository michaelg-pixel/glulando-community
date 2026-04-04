# Glulando Cron-Setup — CloudPanel

> Stand: 05. April 2026

## Alle 4 Crontabs einrichten (CloudPanel → Server → Cron Jobs)

```bash
# MINUTELY — Auto-Reply, Fake Members, Push Queue, Community Push
* * * * * /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-minutely.php >> /var/log/glulando-cron-minutely.log 2>&1

# HOURLY — AutoPost, Booking, Behavioral, Premium Space Content
0 * * * * /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-hourly.php >> /var/log/glulando-cron-hourly.log 2>&1

# DAILY (03:00) — Cleanup, Briefings, DSGVO, Autonomer Space-Creator
0 3 * * * /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-daily.php >> /var/log/glulando-cron-daily.log 2>&1

# WEEKLY (Montag 04:00) — AutoPost-Autopilot, Stripe Fees, Reports
0 4 * * 1 /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-weekly.php >> /var/log/glulando-cron-weekly.log 2>&1
```

## Was jeder Cron macht

### Minutely (cron-minutely.php v1.2)
- Community Auto-Reply Queue (KI-Kommentare)
- Fake Member Activity (Posts/Kommentare/Reactions)
- Smart Push Queue (Streak, Inaktivitaet, Kurs-Nudge)
- Habit Reminders
- Scheduled Messages
- Sales Signal Detector + Follow-Ups
- GC Lifecycle (Auto-Start, Auto-Pitch, Auto-End)
- Course Generation Queue
- **NEU: CommunityPushService** — Coach-Posts, Gamification-Punkte, Reactions, Space-Posts Push

### Hourly (cron-hourly.php v1.5)
- Community AutoPost (geplante Posts)
- Booking-Erinnerungen
- Behavioral Engine (Nudges bei Inaktivitaet)
- Funnel Traffic Billing
- Coaching Sessions aktivieren
- Onboarding-Sequenz
- Feed-Reactions (Fake Members)
- Autopilot (Feed-Posts, Reports, Budget)
- **NEU: PremiumSpaceContentEngine** — KI-Text-Posts + Video-Reels fuer Paid Spaces

### Daily (cron-daily.php v1.1)
- Morning Briefings generieren
- DSGVO: Recordings/Transkripte loeschen
- DB Cleanup (alte Queue-Eintraege, Logs)
- fal.ai Balance Check
- Funnel-Analyse
- GC-Autopilot (Gruppencoachings erstellen)
- **NEU: AutonomousSpaceCreator** — KI erkennt Themen-Chancen und erstellt Paid Spaces autonom

### Weekly
- AutoPost-Autopilot Neuanalyse
- Stripe Payout Fees
- Performance Learning (Qdrant)
- Weekly Reports

## Push-System Uebersicht

| Trigger | Push-Typ | Frequenz | Service |
|---------|----------|----------|---------|
| Coach postet im Feed | coach_post | minutely | CommunityPushService |
| Punkte verdient | points_earned | minutely | CommunityPushService |
| Reaction auf Post | reaction | minutely | CommunityPushService |
| Neuer Space-Post | space_post | minutely | SpaceNotificationService |
| Space-Teaser (Upsell) | space_teaser | max 1x/Woche | SpaceNotificationService |
| Kommentar auf Post | direkt | sofort | CommentNotificationService |
| Antwort auf Kommentar | direkt | sofort | CommentNotificationService |
| Streak-Warnung | streak_warning | bei Gefahr | SmartPushService |
| Inaktivitaet | inactivity | nach 3/7/14 Tagen | SmartPushService |
| Kurs-Fortschritt | course_continue | bei Pause | SmartPushService |
| Neuer Kurs/Webinar | direkt | bei Publish | ContentNotificationService |
| Daily Quiz | daily_quiz | taeglich 12:00 | MicroContentEngine |
| Daily Nugget | daily_nugget | taeglich 08:00 | MicroContentEngine |

## Lock-Files

Jeder Cron hat ein Lock-File das Parallel-Ausfuehrung verhindert:
- `/tmp/glulando_cron_minutely.lock` (Timeout: 120s)
- `/tmp/glulando_cron_hourly.lock` (Timeout: 3000s)
- `/tmp/glulando_cron_daily.lock` (Timeout: 7200s)
