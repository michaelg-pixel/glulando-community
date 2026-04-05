#!/bin/bash
# glulando.de — Cron Setup Script v2.0
# Bereinigt ALLE alten glulando-Crons und setzt die korrekten ein.
# Ausfuehren: bash /home/glulando/htdocs/glulando.de/cli/setup-crons.sh

LOGDIR="/var/log/glulando"
BASE="/home/glulando/htdocs/glulando.de"
PHP="/usr/bin/php8.5"

mkdir -p "$LOGDIR"

# ALLE bestehenden glulando-Crons entfernen (clean slate)
crontab -l 2>/dev/null | grep -v "glulando" | grep -v "^#.*glulando" | grep -v "^$" > /tmp/crontab_clean.txt 2>/dev/null

# Saubere Crons setzen (KEINE Duplikate)
cat >> /tmp/crontab_clean.txt << EOF

# === glulando.de — Cron Jobs (v2.0) ===
# Backup (taeglich 03:30)
30 3 * * * $BASE/scripts/backup.sh >> $LOGDIR/backup.log 2>&1

# Log-Rotation (monatlich)
0 0 1 * * find $LOGDIR -name "*.log" -size +50M -exec truncate -s 0 {} \;

# === HAUPT-CRONS (CLI Entry Points mit Lock-File-Schutz) ===
* * * * *  $PHP $BASE/cli/cron-minutely.php >> $LOGDIR/cron.log 2>&1
0 * * * *  $PHP $BASE/cli/cron-hourly.php >> $LOGDIR/cron.log 2>&1
0 6 * * *  $PHP $BASE/cli/cron-daily.php >> $LOGDIR/cron.log 2>&1
0 5 * * 1  $PHP $BASE/cli/cron-weekly.php >> $LOGDIR/cron.log 2>&1

# === Briefings (KI-Coach) ===
0 6 * * *  $PHP $BASE/scripts/generate-briefing.php --type=morning >> $LOGDIR/briefing.log 2>&1
0 13 * * * $PHP $BASE/scripts/generate-briefing.php --type=midday >> $LOGDIR/briefing.log 2>&1
0 19 * * * $PHP $BASE/scripts/generate-briefing.php --type=evening >> $LOGDIR/briefing.log 2>&1

# === Auto-Tasks (KI-Agent) ===
5 6 * * *  $PHP $BASE/scripts/generate-auto-tasks.php >> $LOGDIR/auto-tasks.log 2>&1
EOF

crontab /tmp/crontab_clean.txt
rm /tmp/crontab_clean.txt

echo ""
echo "=== glulando.de Crons installiert (v2.0) ==="
echo ""
crontab -l | grep -v "^$"
echo ""
echo "Logs: $LOGDIR"
echo ""
echo "Wichtig: Die CLI Entry Points (cli/cron-*.php) rufen"
echo "intern run.php auf + Growth Features (Winback, Emails,"
echo "Challenges, Funnel-Autopilot, Affiliate-Recruiter)."
echo ""
