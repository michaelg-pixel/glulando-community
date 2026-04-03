#!/bin/bash
# glulando.de — Cron Setup Script
# Einmal ausfuehren: bash /home/glulando/htdocs/glulando.de/cli/setup-crons.sh

LOGDIR="/home/glulando/logs"
BASE="/home/glulando/htdocs/glulando.de/cli"
PHP="/usr/bin/php"

mkdir -p "$LOGDIR"

# Bestehende glulando-Crons entfernen
crontab -l 2>/dev/null | grep -v "glulando.de/cli" > /tmp/crontab_clean.txt

# Neue Crons hinzufuegen
cat >> /tmp/crontab_clean.txt << EOF
# === glulando.de Crons ===
* * * * * $PHP $BASE/cron-minutely.php >> $LOGDIR/cron-minutely.log 2>&1
0 * * * * $PHP $BASE/cron-hourly.php >> $LOGDIR/cron-hourly.log 2>&1
0 3 * * * $PHP $BASE/cron-daily.php >> $LOGDIR/cron-daily.log 2>&1
0 4 * * 1 $PHP $BASE/cron-weekly.php >> $LOGDIR/cron-weekly.log 2>&1
EOF

crontab /tmp/crontab_clean.txt
rm /tmp/crontab_clean.txt

echo "Crons installiert:"
crontab -l | grep glulando
echo "Logs: $LOGDIR"
