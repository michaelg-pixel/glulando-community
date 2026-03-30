# Glulando Cron-Setup — CloudPanel

## Alle 4 Crontabs einrichten (CloudPanel → Server → Cron Jobs)

```bash
# MINUTELY — Auto-Reply, Fake Members, Push Queue, Habit Reminders
* * * * * /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-minutely.php >> /var/log/glulando-cron-minutely.log 2>&1

# HOURLY — AutoPost, Booking-Reminders, Behavioral Engine, Funnels, Sessions
0 * * * * /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-hourly.php >> /var/log/glulando-cron-hourly.log 2>&1

# DAILY (03:00) — Cleanup, Briefings, Telephony-DSGVO, Funnel-Analyse
0 3 * * * /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-daily.php >> /var/log/glulando-cron-daily.log 2>&1

# WEEKLY (Montag 04:00) — AutoPost-Autopilot, Stripe Fees, Reports
0 4 * * 1 /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-weekly.php >> /var/log/glulando-cron-weekly.log 2>&1
```

## Was jeder Cron macht

### Minutely
- Community Auto-Reply Queue (KI-Kommentare)
- Fake Member Activity (Posts/Kommentare/Reactions)
- Smart Push Queue
- Habit Reminders
- Scheduled Messages

### Hourly
- Community AutoPost (geplante Posts)
- Booking-Erinnerungen
- Behavioral Engine (Nudges bei Inaktivität)
- Funnel Traffic Billing
- Coaching Sessions aktivieren

### Daily
- Morning Briefings generieren
- DSGVO: Recordings/Transkripte löschen
- DB Cleanup (alte Queue-Einträge)
- fal.ai Balance Check
- Funnel-Analyse

### Weekly
- AutoPost-Autopilot Neuanalyse
- Stripe Payout Fees
- Performance Learning (Qdrant)
- Weekly Reports
